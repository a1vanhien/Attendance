<?php

namespace App\Services\Attendance;

use App\Events\RecordCheckedIn;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordLog;
use App\Models\AttendanceSession;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Services\Biometric\FaceVerificationService;
use App\Services\Subscription\QuotaService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
/**
 * Quy trình điểm danh (Giai đoạn 3).
 *
 * Nguyên tắc:
 * - Idempotent: điểm danh lại cùng một phiên không tạo bản ghi mới, chỉ
 * ghi log thay đổi nếu trạng thái thực sự đổi.
 * - Luôn ghi log vào `attendance_record_logs` cho mọi thay đổi trạng thái.
 * - Điểm danh thủ công bắt buộc có lý do.
*/
class AttendanceCheckInService
{
    /**
     * Số khung hình kiểm tra sống tối thiểu khi điểm danh bằng khuôn mặt.
     *
     * 20 frame @ 250ms ≈ 5 giây — đủ để bắt được cú chớm mắt. Thiếu liveness
     * thì hệ thống không thể phân biệt người thật với ảnh in / video.
    */
    public const MIN_LIVENESS_FRAMES = 20;

    public function __construct(
        protected GpsVerificationService $gps,
    ) {}

    /**
     * Điểm danh bằng vị trí GPS (GĐ5).
     *
     * @param  array<string, mixed>  $payload  latitude, longitude, accuracy, timestamp, is_mocked, is_emulator
     * @return array{ok: bool, message: string, code: string, record: ?AttendanceRecord, distance_m: ?int, accuracy_m: ?int}
    */
    public function checkInWithGps(AttendanceSession $session, OrganizationMember $member, array $payload): array
    {
        if (! in_array('gps', $session->allowed_methods, true)) {
            return $this->failGps('Phiên này không cho phép điểm danh bằng GPS.', 'METHOD_NOT_ALLOWED');
        }

        if ((int) $member->organization_id !== (int) $session->organization_id) {
            return $this->failGps('Thành viên không thuộc tổ chức của phiên điểm danh.', 'TENANT_MISMATCH');
        }

        $target = $this->sessionTarget($session);

        $result = $this->gps->verifyPosition(
            $payload,
            $target,
        );

        // Luôn lưu lại kết quả kiểm tra vị trí (kể cả khi bị từ chối) để
        // phục vụ truy vết & phát hiện gian lận.
        $this->gps->logCheck(
            (int) $session->organization_id,
            (int) $session->getKey(),
            (int) $member->getKey(),
            $payload,
            $result,
        );

        if (! $result['ok']) {
            return [
                'ok' => false,
                'message' => $result['message'],
                'code' => $result['code'],
                'record' => null,
                'distance_m' => $result['distance_m'],
                'accuracy_m' => $result['accuracy_m'],
            ];
        }

        $checkIn = $this->markPresent($session, $member, 'gps', [
            'distance_m' => $result['distance_m'],
            'metadata' => [
                'accuracy_m' => $result['accuracy_m'],
                'target_latitude' => $target['latitude'] ?? null,
                'target_longitude' => $target['longitude'] ?? null,
            ],
        ]);

        if (! $checkIn['ok']) {
            return $checkIn + ['distance_m' => $result['distance_m'], 'accuracy_m' => $result['accuracy_m']];
        }

        return [
            'ok' => true,
            'message' => $checkIn['message'],
            'code' => 'OK',
            'record' => $checkIn['record'],
            'distance_m' => $result['distance_m'],
            'accuracy_m' => $result['accuracy_m'],
        ];
    }

    /**
     * Vùng điểm danh riêng của phiên (nếu phiên có toạ độ chọn trên bản đồ).
     *
     * @return array{latitude:float, longitude:float, radius_m:int, name:string}|null
    */
    protected function sessionTarget(AttendanceSession $session): ?array
    {
        if ($session->gps_latitude === null || $session->gps_longitude === null) {
            return null;
        }

        return [
            'latitude' => (float) $session->gps_latitude,
            'longitude' => (float) $session->gps_longitude,
            'radius_m' => (int) $session->gps_radius_m,
            'name' => (string) $session->title,
            // Ngưỡng độ chính xác cho vùng riêng của phiên: cho phép tới bằng
            // bán kính (vị trí có thể nằm ở rìa vùng) nhưng không vượt quá
            // 250m. Nếu không, GPS điện thoại trong nhà (accuracy ~100-200m) sẽ
            // bị từ chối dù người dùng đang đúng vị trí.
            'max_accuracy_m' => (int) min(
                max(
                    (int) config('attendance.geofence.max_accuracy_m', 50),
                    (int) $session->gps_radius_m,
                ),
                250,
            ),
        ];
    }

    /**
     * Điểm danh hợp nhất — chạy   tất cả   các bước mà phiên yêu cầu.
     *
     * Đây là luồng chính của thành viên: bấm một nút "Điểm danh", hệ thống
     * tự kiểm tra khuôn mặt, vị trí (GPS) theo đúng yêu cầu của phiên, rồi
     * mới ghi   một   bản ghi điểm danh.
     *
     * Thứ tự kiểm tra:   khuôn mặt → GPS  .
     * - Nếu một bước thất bại -> dừng ngay, không ghi bản ghi.
     * - Nếu tất cả đạt -> ghi một bản ghi với `method` = bước cuối cùng
     * đạt (để tương thích) và `methods` = danh sách đầy đủ.
     *
     * Lý do khuôn mặt chạy trước: khi vị trí không đạt, hệ thống hỏi thành
     * viên "vị trí chưa đạt, bạn vẫn muốn điểm danh không?". Lúc đó phải biết
     * khuôn mặt ĐÃ khớp hay chưa để hiển thị đúng tình hình — nếu kiểm tra
     * GPS trước và fail thì server dừng luôn, thành viên chưa từng được nhận
     * diện khuôn mặt.
     *
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, message: string, code: string, record: ?AttendanceRecord, methods: array<int, string>, failed_step: ?string}
    */
    public function checkInComposite(
        Organization $organization,
        AttendanceSession $session,
        OrganizationMember $member,
        array $payload,
    ): array {
        $allowed = $session->allowed_methods;

        $completed = [];
        $metrics = [];
        $lastResult = null;

        // ==================================================== ĐÃ ĐIỂM DANH RỒI
        // Mỗi phiên chỉ ghi nhận   một lần   cho mỗi thành viên. Nếu đã có
        // bản ghi hợp lệ (present / late / excused) thì chặn ngay, không ghi
        // đè.
        if ($this->hasCheckedIn($session, $member)) {
            return $this->failComposite(
                'Bạn đã điểm danh phiên này rồi.',
                'ALREADY_CHECKED_IN',
                null,
                $completed,
            );
        }

        // ==================================================== BƯỚC MÃ QR
        //
        // Phiên bật phương thức QR: token đã được controller xác thực trước
        // (chữ ký HMAC + còn hạn + đúng phiên) nên bước này coi như đạt.
        // Token KHÔNG bị khoá sau lần dùng đầu → nhiều người cùng quét được
        // trong khoảng thời gian hiệu lực của mã.
        if (in_array('qr', $allowed, true)) {
            $completed[] = 'qr';
            $lastResult = ['ok' => true, 'message' => 'Mã QR hợp lệ.'];
        }

        // ==================================================== BƯỚC KHUÔN MẶT (TRƯỚC)
        //
        // Thứ tự: KHUÔN MẶT → GPS.
        //
        // Lý do: khi phiên cần cả hai, ta phải biết khuôn mặt có khớp hay
        // không TRƯỚC khi hỏi thành viên về vị trí. Nếu kiểm tra GPS trước
        // và GPS fail, server dừng luôn -> thành viên chưa bao giờ được nhận
        // diện khuôn mặt, nên không thể báo "mặt đã khớp" trong popup.
        //
        // Kiểm tra sống (liveness) vẫn bắt buộc khi dùng phương thức mặt.
        if (in_array('face', $allowed, true)) {
            $image = $payload['image'] ?? null;

            if ($image === null) {
                return $this->failComposite(
                    'Phiên này yêu cầu xác minh khuôn mặt. Hãy chụp ảnh vào khung hình.',
                    'FACE_REQUIRED',
                    'face',
                    $completed,
                );
            }

            // Liveness BẮT BUỘC khi phiên dùng phương thức khuôn mặt.
            //
            // Không có liveness thì ảnh in / video phát lại sẽ khớp similarity
            // rất cao và bị chấp nhận nhầm. Việc kiểm tra này đặt ở đây (thay
            // vì ở controller) vì controller không biết phiên này có bật
            // phương thức mặt hay không.
            //
            // Thử thách QUAY HƯỚNG là nguồn liveness thay thế: server tự đo
            // góc quay từ 5 mốc SCRFD, so với chuỗi hướng ngẫu nhiên mà
            // chính server cấp — ảnh in / video quay trước không thể có.
            // Vì vậy chỉ cần MỘT trong hai nguồn — ảnh quay hướng HOẶC chuỗi
            // 20 frame đếm chớm mắt.
            $livenessFrames = $payload['liveness_frames'] ?? [];
            $directionFrames = $payload['direction_frames'] ?? [];
            $directions = $payload['directions'] ?? [];
            $neutralPose = $payload['neutral_pose'] ?? null;

            $hasGestureEvidence = $directionFrames !== [] && $directions !== [];

            if (! $hasGestureEvidence && count($livenessFrames) < self::MIN_LIVENESS_FRAMES) {
                return $this->failComposite(
                    'Cần thực hiện kiểm tra sống trước khi điểm danh bằng khuôn mặt. '
                    .'Hãy nhìn camera và chớm mắt.',
                    'LIVENESS_REQUIRED',
                    'face',
                    $completed,
                );
            }

            $face = app(FaceVerificationService::class)->verify(
                $organization,
                $member,
                $image,
                $livenessFrames,
                isset($payload['liveness_nonce']) ? (string) $payload['liveness_nonce'] : null,
                // Lớp quay hướng: ảnh theo hướng + chuỗi hướng server cấp.
                $directionFrames,
                $directions,
                // Tư thế trung tính — mốc so sánh góc quay.
                is_array($neutralPose) ? $neutralPose : null,
            );

            if (! $face['ok']) {
                return $this->failComposite($face['message'], $face['code'], 'face', $completed, $face);
            }

            $completed[] = 'face';
            $lastResult = $face;
            $metrics['face_similarity'] = $face['similarity'] ?? null;
            $metrics['liveness_passed'] = $face['liveness_passed'] ?? null;
        }

        // ---------------------------------------------------------- Bước GPS
        if (in_array('gps', $allowed, true)) {
            $latitude = $payload['latitude'] ?? null;
            $longitude = $payload['longitude'] ?? null;

            if ($latitude === null || $longitude === null) {
                return $this->failComposite(
                    'Phiên này yêu cầu kiểm tra vị trí GPS. Hãy bật định vị rồi thử lại.',
                    'GPS_REQUIRED',
                    'gps',
                    $completed,
                );
            }

            // Chỉ XÁC MINH vị trí — chưa ghi bản ghi. Bản ghi sẽ được ghi
            // một lần duy nhất sau khi mọi bước đều đạt.
            $gps = $this->gps->verifyPosition(
                $payload,
                $this->sessionTarget($session),
            );

            // Luôn lưu lại kết quả kiểm tra vị trí (kể cả khi bị từ chối).
            $this->gps->logCheck(
                (int) $session->organization_id,
                (int) $session->getKey(),
                (int) $member->getKey(),
                $payload,
                $gps,
            );

            if (! $gps['ok']) {
                // Khuôn mặt (nếu có) ĐÃ được xác minh thành công trước đó ->
                // gửi kèm thông tin để client biết chắc chắn mặt đã khớp.
                $extra = $gps;

                if (in_array('face', $completed, true)) {
                    $extra['similarity'] = $metrics['face_similarity'] ?? null;
                    $extra['liveness_passed'] = $metrics['liveness_passed'] ?? null;
                    $extra['face_matched'] = true;
                } else {
                    $extra['face_matched'] = false;
                }

                return $this->failComposite($gps['message'], $gps['code'], 'gps', $completed, $extra);
            }

            $completed[] = 'gps';
            $metrics['distance_m'] = $gps['distance_m'] ?? null;
        }

        if ($completed === []) {
            // Phiên không bật phương thức tự điểm danh nào (chỉ điểm danh
            // thủ công) -> thành viên không thể tự điểm danh.
            return $this->failComposite(
                'Phiên này không bật phương thức tự điểm danh nào.',
                'NO_METHOD',
                null,
                [],
            );
        }
        // Ghi một bản ghi duy nhất sau khi mọi bước đều đạt.
        $primary = $completed[count($completed) - 1];

        $written = $this->markPresent($session, $member, $primary, [
            'note' => 'Điểm danh hợp nhất: '.implode(' + ', array_map(
                fn (string $m): string => match ($m) {
                    'gps' => 'GPS',
                    'face' => 'khuôn mặt',
                    'qr' => 'mã QR',
                    default => $m,
                },
                $completed,
            )).'.',
            'metadata' => [
                'methods' => $completed,
                'source_methods' => $completed,
            ],
            'face_similarity' => $metrics['face_similarity'] ?? null,
            'liveness_passed' => $metrics['liveness_passed'] ?? null,
            'distance_m' => $metrics['distance_m'] ?? null,
        ]);

        if (! $written['ok']) {
            return $this->failComposite($written['message'], $written['code'], null, $completed);
        }

        $record = $written['record'];

        // GĐ9 (C-05): cột `attendance_records.methods` (CSV chết — 100% NULL
        // trên dữ liệu thật) đã bị xoá. Danh sách phương thức đã được lưu
        // trong `metadata.methods` / `metadata.source_methods` ở trên, nên không
        // cần ghi thêm cột CSV nữa.

        return [
            'ok' => true,
            'message' => $written['message'],
            'code' => 'OK',
            'record' => $record,
            'methods' => $completed,
            'failed_step' => null,
            'distance_m' => $metrics['distance_m'] ?? null,
            'similarity' => $metrics['face_similarity'] ?? null,
            'liveness_passed' => $metrics['liveness_passed'] ?? null,
        ];
    }

    /**
     * Kết quả thất bại của luồng điểm danh hợp nhất.
     *
     * @param  array<int, string>  $completed
     * @return array{ok: bool, message: string, code: string, record: null, methods: array<int, string>, failed_step: ?string}
    */
    protected function failComposite(
        string $message,
        string $code,
        ?string $failedStep,
        array $completed = [],
        array $extra = [],
    ): array {
        return [
            'ok' => false,
            'message' => $message,
            'code' => $code,
            'record' => null,
            'methods' => $completed,
            'failed_step' => $failedStep,
            'distance_m' => $extra['distance_m'] ?? null,
            'similarity' => $extra['similarity'] ?? null,
            'liveness_passed' => $extra['liveness_passed'] ?? null,
            // Khuôn mặt đã khớp hay chưa — client dùng để hiển thị trong
            // popup hỏi "vị trí chưa đạt" (người dùng cần biết mặt đã OK).
            'face_matched' => (bool) ($extra['face_matched'] ?? false),
        ];
    }

    /**
     * Điểm danh thủ công bởi giảng viên / quản trị viên.
     *
     * @param  array<string, mixed>  $options
     * @return array{ok: bool, message: string, code: string, record: ?AttendanceRecord}
    */
    public function markManually(AttendanceSession $session, OrganizationMember $member, string $status, ?string $reason, ?User $actor = null, array $options = []): array
    {
        if ((int) $member->organization_id !== (int) $session->organization_id) {
            return $this->fail('Thành viên không thuộc tổ chức của phiên điểm danh.', 'TENANT_MISMATCH');
        }

        if (config('attendance.manual.require_reason', true) && ($reason === null || trim($reason) === '')) {
            return $this->fail('Vui lòng nhập lý do điểm danh thủ công.', 'REASON_REQUIRED');
        }

        $allowed = ['present', 'late', 'absent', 'excused'];
        $status = strtolower(trim($status));

        if (! in_array($status, $allowed, true)) {
            return $this->fail('Trạng thái điểm danh không hợp lệ.', 'INVALID_STATUS');
        }

        $record = $this->writeRecord($session, $member, $status, 'manual', [
            'source' => $actor !== null ? 'instructor' : 'auto',
            'note' => $reason,
            'metadata' => $options['metadata'] ?? null,
        ]);

        $this->logChange($record, $status, $reason, $actor, [
            'method' => 'manual',
            'actor_type' => $actor !== null ? 'user' : 'system',
        ]);

        return [
            'ok' => true,
            'message' => 'Đã điểm danh thủ công: '.$member->full_name.' — '.$status.'.',
            'code' => 'OK',
            'record' => $record,
        ];
    }

    /**
     * Ghi đè trạng thái của một kết quả đã có (quản trị / điều chỉnh).
     *
     * @param  array<string, mixed>  $options
     * @return array{ok: bool, message: string, code: string, record: ?AttendanceRecord}
    */
    public function override(AttendanceSession $session, OrganizationMember $member, string $status, ?string $reason, ?User $actor = null, array $options = []): array
    {
        $allowed = ['present', 'late', 'absent', 'excused'];
        $status = strtolower(trim($status));

        if (! in_array($status, $allowed, true)) {
            return $this->fail('Trạng thái điểm danh không hợp lệ.', 'INVALID_STATUS');
        }

        if ($reason === null || trim($reason) === '') {
            return $this->fail('Vui lòng nhập lý do khi ghi đè trạng thái.', 'REASON_REQUIRED');
        }

        $record = $this->writeRecord($session, $member, $status, $options['method'] ?? null, [
            'source' => 'adjustment',
            'note' => $reason,
            'metadata' => $options['metadata'] ?? null,
            'keep_checked_in_at' => (bool) ($options['keep_checked_in_at'] ?? false),
        ]);

        $this->logChange($record, $status, $reason, $actor, [
            'method' => 'override',
            'actor_type' => $actor !== null ? 'user' : 'system',
        ]);

        return [
            'ok' => true,
            'message' => 'Đã cập nhật trạng thái điểm danh của '.$member->full_name.'.',
            'code' => 'OK',
            'record' => $record,
        ];
    }

    /**
     * Ghi nhận điểm danh thành công (dùng chung cho mặt, GPS, thủ công).
     *
     * @param  array<string, mixed>  $options
     * @return array{ok: bool, message: string, code: string, record: ?AttendanceRecord}
    */
    public function markPresent(AttendanceSession $session, OrganizationMember $member, string $method, array $options = []): array
    {
        if (! in_array($method, $session->allowed_methods, true)) {
            return $this->fail('Phiên này không cho phép điểm danh bằng phương thức "'.$method.'".', 'METHOD_NOT_ALLOWED');
        }

        if (! $session->isOpen()) {
            return $this->fail('Phiên điểm danh không mở.', 'SESSION_NOT_OPEN');
        }

        if ((int) $member->organization_id !== (int) $session->organization_id) {
            return $this->fail('Thành viên không thuộc tổ chức của phiên điểm danh.', 'TENANT_MISMATCH');
        }

        // Mỗi phiên chỉ ghi nhận 1 lần — chặn ghi đè bản ghi đã có.
        if ($this->hasCheckedIn($session, $member)) {
            return $this->fail('Bạn đã điểm danh phiên này rồi.', 'ALREADY_CHECKED_IN');
        }

        $status = $this->resolveStatus($session, $options['checked_in_at'] ?? null);

        $record = $this->writeRecord($session, $member, $status, $method, [
            'source' => $options['source'] ?? 'self',
            'note' => $options['note'] ?? null,
            'metadata' => $options['metadata'] ?? null,
            'checked_in_at' => $options['checked_in_at'] ?? now(),
            'face_similarity' => $options['face_similarity'] ?? null,
            'liveness_passed' => $options['liveness_passed'] ?? null,
            'distance_m' => $options['distance_m'] ?? null,
        ]);

        $this->logChange($record, $status, $options['note'] ?? null, null, [
            'method' => $method,
            'actor_type' => 'member',
        ]);

        // Phát sóng realtime (GĐ5 — 5.5). Chỉ phát khi trạng thái thực sự
        // thay đổi để tránh spam kênh khi thành viên bấm điểm danh nhiều lần.
        //
        // LỖI broadcast (Reverb chưa chạy, mất mạng...) KHÔNG được làm hỏng
        // kết quả điểm danh — bản ghi đã lưu thành công. Client có fallback
        // polling nên vẫn thấy dữ liệu mới.
        if ($this->statusChanged) {
            try {
                RecordCheckedIn::dispatch($record);
            } catch (\Throwable $e) {
                Log::warning('Không phát được sự kiện realtime khi điểm danh.', [
                    'record_id' => $record->getKey(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'ok' => true,
            'message' => 'Điểm danh thành công: '.$member->full_name.' — '.$status.'.',
            'code' => 'OK',
            'record' => $record,
        ];
    }

    /**
     * Thành viên đã điểm danh phiên này chưa?
     *
     * Chỉ tính các bản ghi hợp lệ (`present`, `late`, `excused`). Bản ghi
     * `absent` do giảng viên đánh dấu vắng mặt KHÔNG tính là đã điểm danh —
     * nhờ vậy giảng viên vẫn có thể sửa sang đúng giờ sau đó.
    */
    public function hasCheckedIn(AttendanceSession $session, OrganizationMember $member): bool
    {
        return AttendanceRecord::query()
            ->where('session_id', $session->getKey())
            ->where('member_id', $member->getKey())
            ->whereIn('status', ['present', 'late', 'excused'])
            ->exists();
    }

    /**
     * Xác định trạng thái: đúng giờ hay muộn dựa trên ngưỡng của phiên.
    */
    public function resolveStatus(AttendanceSession $session, ?Carbon $checkedInAt = null): string
    {
        $checkedInAt = $checkedInAt ?? now();

        return $checkedInAt->greaterThan($session->lateThreshold()) ? 'late' : 'present';
    }

    /**
     * Trạng thái trước khi ghi lần cuối (dùng để ghi log thay đổi).
    */
    protected ?string $previousStatus = null;

    /**
     * Bản ghi có thực sự thay đổi ở lần ghi này không.
    */
    protected bool $statusChanged = false;

    /**
     * Ghi / cập nhật bản ghi điểm danh (idempotent).
     *
     * @param  array<string, mixed>  $options
    */
    protected function writeRecord(AttendanceSession $session, OrganizationMember $member, string $status, ?string $method, array $options = []): AttendanceRecord
    {
        $this->previousStatus = null;
        $this->statusChanged = false;

        return DB::transaction(function () use ($session, $member, $status, $method, $options): AttendanceRecord {
            $record = AttendanceRecord::query()
                ->where('session_id', $session->getKey())
                ->where('member_id', $member->getKey())
                ->first();

            // Bản ghi đã bị xoá mềm vẫn chiếm chỗ trong unique key
            // `(session_id, member_id)`. Nếu không hồi sinh nó, lần điểm danh
            // sau sẽ lỗi "Duplicate entry" ở tầng DB.
            if ($record === null) {
                $trashed = AttendanceRecord::withTrashed()
                    ->where('session_id', $session->getKey())
                    ->where('member_id', $member->getKey())
                    ->first();

                if ($trashed !== null) {
                    $trashed->restore();

                    $record = $trashed;
                }
            }

            $this->previousStatus = $record?->status;

            $attributes = [
                'status' => $status,
                'method' => $method ?? $record?->method,
                'source' => $options['source'] ?? $record?->source ?? 'self',
                'note' => $options['note'] ?? $record?->note,
            ];
            if (! ($options['keep_checked_in_at'] ?? false)) {
                $attributes['checked_in_at'] = $options['checked_in_at'] ?? $record?->checked_in_at ?? now();
            }

            foreach (['face_similarity', 'liveness_passed', 'distance_m'] as $field) {
                if (array_key_exists($field, $options) && $options[$field] !== null) {
                    $attributes[$field] = $options[$field];
                }
            }

            if ($record === null) {
                $record = new AttendanceRecord([
                    'organization_id' => $session->organization_id,
                    'session_id' => $session->getKey(),
                    'member_id' => $member->getKey(),
                ]);

                $record->forceFill($attributes)->save();

                $this->statusChanged = true;

                // GĐ8 (8.3): mỗi lượt điểm danh mới tính một lượt sử dụng.
                app(QuotaService::class)->increment(
                    Organization::query()->find($session->organization_id),
                    'attempts'
                );

                return $record;
            }

            // Idempotent: không ghi đè nếu trạng thái không đổi.
            //
            // Vẫn cập nhật các chỉ số đo (độ tương đồng khuôn mặt, kết quả
            // liveness, khoảng cách GPS) vì chúng có thể đã thay đổi ở lần
            // điểm danh sau — ví dụ lần đầu thiếu liveness, lần sau đã đạt.
            if ($record->status === $status && $record->method === ($method ?? $record->method)) {
                $metrics = array_intersect_key(
                    $attributes,
                    array_flip(['face_similarity', 'liveness_passed', 'distance_m'])
                );

                if ($metrics !== [] && array_filter($metrics, fn ($v): bool => $v !== null) !== []) {
                    $record->forceFill($metrics)->save();
                }

                return $record;
            }

            $this->statusChanged = $record->status !== $status;

            $record->forceFill($attributes)->save();

            return $record;
        });
    }

    /**
     * Ghi log thay đổi trạng thái vào `attendance_record_logs`.
     *
     * @param  array<string, mixed>  $metadata
    */
    protected function logChange(AttendanceRecord $record, string $status, ?string $reason, ?User $actor, array $metadata = []): void
    {
        // Chỉ ghi log khi trạng thái thực sự thay đổi — tránh log trùng khi
        // thao tác idempotent (điểm danh lại cùng một phiên).
        if (! $this->statusChanged && $this->previousStatus === $status) {
            return;
        }

        AttendanceRecordLog::query()->create([
            'organization_id' => $record->organization_id,
            'record_id' => $record->getKey(),
            'from_status' => $this->previousStatus ?? $status,
            'to_status' => $status,
            'changed_by_type' => $metadata['actor_type'] ?? ($actor !== null ? 'user' : 'system'),
            'changed_by' => $actor?->getKey(),
            'reason' => $reason,
            'metadata_json' => array_filter([
                'method' => $metadata['method'] ?? $record->method,
                'session_id' => $record->session_id,
            ], fn ($value): bool => $value !== null),
        ]);
    }

    /**
     * @return array{ok: bool, message: string, code: string, record: null}
    */
    protected function fail(string $message, string $code): array
    {
        return ['ok' => false, 'message' => $message, 'code' => $code, 'record' => null];
    }

    /**
     * Kết quả thất bại của luồng điểm danh GPS (bổ sung khoảng cách/độ chính xác).
     *
     * @return array{ok: bool, message: string, code: string, record: null, distance_m: null, accuracy_m: null}
    */
    protected function failGps(string $message, string $code): array
    {
        return [
            'ok' => false,
            'message' => $message,
            'code' => $code,
            'record' => null,
            'distance_m' => null,
            'accuracy_m' => null,
        ];
    }
}
