<?php

namespace App\Services\Attendance;

use App\Models\AttendanceSession;
use App\Models\CheckInReview;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Quản lý yêu cầu giảng viên xác nhận thủ công.
 *
 * Dùng khi điểm danh tự động KHÔNG đạt:
 *  - GPS: vị trí không đủ chính xác hoặc ngoài vùng điểm danh.
 *  - Face: khuôn mặt không khớp quá N lần (N cấu hình ở tổ chức).
 *
 * Vòng đời:
 *  1. Thành viên đồng ý -> tạo review ở trạng thái `pending`.
 *  2. Giảng viên xem (ảnh mặt + 2 điểm vị trí) -> approve / reject.
 *  3. Khi approve -> ghi bản ghi điểm danh (present/late) cho thành viên.
 */
class CheckInReviewService
{
    public function __construct(
        protected AttendanceCheckInService $checkIn,
    ) {}

    /**
     * Tạo yêu cầu xác nhận cho lỗi vị trí.
     *
     * @param  array<string, mixed>  $payload  Dữ liệu vị trí gửi lên.
     * @param  array<string, mixed>  $result   Kết quả kiểm tra vị trí.
     * @return array{ok: bool, message: string, code: string, review: ?CheckInReview}
     */
    public function requestGpsReview(
        Organization $organization,
        AttendanceSession $session,
        OrganizationMember $member,
        array $payload,
        array $result,
        ?string $note = null,
    ): array {
        // Đã có yêu cầu đang chờ cho phiên này -> không tạo trùng.
        $existing = $this->pendingReview($session, $member, CheckInReview::REASON_GPS);

        if ($existing !== null) {
            return [
                'ok' => true,
                'message' => 'Yêu cầu xác nhận đã được gửi — giảng viên sẽ kiểm tra giúp bạn.',
                'code' => 'ALREADY_REQUESTED',
                'review' => $existing,
            ];
        }

        $review = CheckInReview::query()->create([
            'organization_id' => $organization->getKey(),
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'record_id' => $this->recordId($session, $member),
            'reason_type' => CheckInReview::REASON_GPS,
            'status' => CheckInReview::STATUS_PENDING,
            'gps_code' => $result['code'] ?? null,
            'latitude' => $payload['latitude'] ?? null,
            'longitude' => $payload['longitude'] ?? null,
            'accuracy_m' => isset($payload['accuracy']) ? (int) round((float) $payload['accuracy']) : null,
            'distance_m' => $result['distance_m'] ?? null,
            'note' => $note,
        ]);

        return [
            'ok' => true,
            'message' => 'Đã gửi yêu cầu — giảng viên sẽ kiểm tra vị trí của bạn.',
            'code' => 'OK',
            'review' => $review,
        ];
    }

    /**
     * Tạo yêu cầu xác nhận cho lỗi khuôn mặt.
     *
     * @param  string|null  $faceImage  Ảnh base64 đã chụp (lưu trên disk private).
     */
    public function requestFaceReview(
        Organization $organization,
        AttendanceSession $session,
        OrganizationMember $member,
        ?string $faceImage = null,
        ?float $similarity = null,
        int $attempts = 0,
        ?string $note = null,
    ): array {
        $existing = $this->pendingReview($session, $member, CheckInReview::REASON_FACE);

        if ($existing !== null) {
            return [
                'ok' => true,
                'message' => 'Yêu cầu đã được gửi — giảng viên sẽ kiểm tra ảnh của bạn.',
                'code' => 'ALREADY_REQUESTED',
                'review' => $existing,
            ];
        }

        $imagePath = $this->storeFaceImage($organization, $faceImage);

        $review = CheckInReview::query()->create([
            'organization_id' => $organization->getKey(),
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'record_id' => $this->recordId($session, $member),
            'reason_type' => CheckInReview::REASON_FACE,
            'status' => CheckInReview::STATUS_PENDING,
            'face_image_path' => $imagePath,
            'face_similarity' => $similarity,
            'face_attempts' => $attempts,
            'note' => $note,
        ]);

        return [
            'ok' => true,
            'message' => 'Đã gửi yêu cầu — giảng viên sẽ xem ảnh và xác nhận giúp bạn.',
            'code' => 'OK',
            'review' => $review,
        ];
    }

    /**
     * Giảng viên xác nhận yêu cầu.
     *
     * @return array{ok: bool, message: string, code: string, review: ?CheckInReview}
     */
    public function review(
        Organization $organization,
        CheckInReview $review,
        User $reviewer,
        bool $approve,
        ?string $note = null,
    ): array {
        if (! $review->isPending()) {
            return [
                'ok' => false,
                'message' => 'Yêu cầu này đã được xử lý.',
                'code' => 'ALREADY_REVIEWED',
                'review' => $review,
            ];
        }

        $session = $review->session;
        $member = $review->member;

        if ($session === null || $member === null) {
            return [
                'ok' => false,
                'message' => 'Không tìm thấy phiên hoặc thành viên của yêu cầu.',
                'code' => 'NOT_FOUND',
                'review' => $review,
            ];
        }

        // Duyệt -> ghi bản ghi điểm danh cho thành viên.
        if ($approve) {
            // Phương thức ghi vào bản ghi = phương thức mà yêu cầu phát
            // sinh (gps / face). Nếu phiên không cho phép phương thức đó thì
            // dùng phương thức đầu tiên mà phiên cho phép.
            $method = in_array($review->reason_type, $session->allowed_methods, true)
                ? $review->reason_type
                : ($session->allowed_methods[0] ?? 'manual');

            $written = $this->checkIn->markPresent($session, $member, $method, [
                'source' => 'instructor',
                'note' => 'Giảng viên xác nhận thủ công: '.($note ?: $review->reason_type),
                'metadata' => [
                    'review_id' => $review->getKey(),
                    'reason_type' => $review->reason_type,
                    'reviewed_by' => $reviewer->getKey(),
                    'distance_m' => $review->distance_m,
                    'face_similarity' => $review->face_similarity,
                ],
                'face_similarity' => $review->face_similarity,
                'distance_m' => $review->distance_m,
            ]);

            if (! $written['ok']) {
                return [
                    'ok' => false,
                    'message' => $written['message'],
                    'code' => $written['code'],
                    'review' => $review,
                ];
            }

            $review->forceFill([
                'status' => CheckInReview::STATUS_APPROVED,
                'reviewed_by' => $reviewer->getKey(),
                'review_note' => $note,
                'reviewed_at' => now(),
                'record_id' => $written['record']?->getKey() ?? $review->record_id,
            ])->save();
        } else {
            $review->forceFill([
                'status' => CheckInReview::STATUS_REJECTED,
                'reviewed_by' => $reviewer->getKey(),
                'review_note' => $note,
                'reviewed_at' => now(),
            ])->save();
        }

        return [
            'ok' => true,
            'message' => $approve
                ? 'Đã xác nhận điểm danh cho '.$member->full_name.'.'
                : 'Đã từ chối yêu cầu của '.$member->full_name.'.',
            'code' => 'OK',
            'review' => $review->fresh(),
        ];
    }

    /**
     * Yêu cầu đang chờ của một thành viên trong phiên (theo loại lý do).
     */
    public function pendingReview(
        AttendanceSession $session,
        OrganizationMember $member,
        ?string $reasonType = null,
    ): ?CheckInReview {
        return CheckInReview::query()
            ->where('session_id', $session->getKey())
            ->where('member_id', $member->getKey())
            ->where('status', CheckInReview::STATUS_PENDING)
            ->when($reasonType !== null, fn ($query) => $query->where('reason_type', $reasonType))
            ->latest('id')
            ->first();
    }

    /**
     * Tất cả yêu cầu đang chờ của một phiên (giảng viên xem).
     */
    public function pendingForSession(AttendanceSession $session)
    {
        return CheckInReview::query()
            ->with(['member', 'reviewer'])
            ->where('session_id', $session->getKey())
            ->where('status', CheckInReview::STATUS_PENDING)
            ->orderBy('created_at')
            ->get();
    }

    /**
     * Số yêu cầu đang chờ của một phiên.
     */
    public function pendingCountForSession(AttendanceSession $session): int
    {
        return CheckInReview::query()
            ->where('session_id', $session->getKey())
            ->where('status', CheckInReview::STATUS_PENDING)
            ->count();
    }

    /**
     * Bản ghi hiện có của thành viên trong phiên (nếu có).
     */
    protected function recordId(AttendanceSession $session, OrganizationMember $member): ?int
    {
        return $session->records()
            ->where('member_id', $member->getKey())
            ->value('id');
    }

    /**
     * Lưu ảnh chụp khuôn mặt lên disk private.
     *
     * Ảnh là dữ liệu sinh trắc học nhạy cảm nên KHÔNG lưu public.
     */
    protected function storeFaceImage(Organization $organization, ?string $base64): ?string
    {
        if (blank($base64)) {
            return null;
        }

        try {
            $binary = $this->decodeImage($base64);
        } catch (\Throwable $e) {
            return null;
        }

        if ($binary === null) {
            return null;
        }

        $path = sprintf(
            'check-in-reviews/%d/%d-%s.jpg',
            (int) $organization->getKey(),
            (int) now()->getTimestampMs(),
            bin2hex(random_bytes(6))
        );

        Storage::disk('local')->put($path, $binary);

        return $path;
    }

    /**
     * Giải mã ảnh base64 (có hoặc không có data-uri prefix).
     */
    protected function decodeImage(string $base64): ?string
    {
        $payload = $base64;

        if (str_contains($payload, ',')) {
            $payload = substr($payload, strpos($payload, ',') + 1);
        }

        $binary = base64_decode($payload, true);

        if ($binary === false || $binary === '') {
            return null;
        }

        return $binary;
    }
}
