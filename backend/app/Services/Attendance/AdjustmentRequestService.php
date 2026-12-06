<?php

namespace App\Services\Attendance;

use App\Models\AdjustmentAttachment;
use App\Models\AdjustmentRequest;
use App\Models\AttendanceRecord;
use App\Models\ClassRoom;
use App\Models\OrganizationMember;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Notifications\AdjustmentRequestNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Quy trình yêu cầu điều chỉnh kết quả điểm danh (GĐ6 — hạng mục 6.4 & 6.5).
 *
 * Nguyên tắc:
 * - Thành viên chỉ gửi yêu cầu cho   bản ghi của chính mình  .
 * - Mỗi bản ghi chỉ có 1 yêu cầu đang chờ tại một thời điểm.
 * - Bằng chứng lưu trên disk private, không public.
 * - Khi duyệt: trạng thái `attendance_records` được cập nhật và ghi log
 * vào `attendance_record_logs` (nguồn `adjustment`).
*/
class AdjustmentRequestService
{
    /**
     * Các trạng thái điểm danh được phép yêu cầu điều chỉnh.
    */
    public const ALLOWED_STATUSES = ['present', 'late', 'absent', 'excused'];

    public function __construct(
        protected AttendanceCheckInService $checkIn,
    ) {}

    /**
     * Thành viên gửi yêu cầu điều chỉnh.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $attachments
     * @return array{ok: bool, message: string, code: string, request: ?AdjustmentRequest}
    */
    public function submit(OrganizationMember $member, array $data, array $attachments = []): array
    {
        $requestedStatus = strtolower(trim((string) ($data['requested_status'] ?? '')));

        if (! in_array($requestedStatus, self::ALLOWED_STATUSES, true)) {
            return $this->fail('Trạng thái điểm danh đề xuất không hợp lệ.', 'INVALID_STATUS');
        }

        $reason = trim((string) ($data['reason'] ?? ''));

        if ($reason === '') {
            return $this->fail('Vui lòng nhập lý do để được xét duyệt.', 'REASON_REQUIRED');
        }

        $record = $this->resolveRecord($member, (int) ($data['record_id'] ?? 0));

        if ($record === null) {
            return $this->fail('Không tìm thấy kết quả điểm danh cần điều chỉnh.', 'RECORD_NOT_FOUND');
        }

        // Chặn spam: mỗi bản ghi chỉ có 1 yêu cầu đang chờ.
        $existing = AdjustmentRequest::query()
            ->where('record_id', $record->getKey())
            ->where('status', AdjustmentRequest::STATUS_PENDING)
            ->first();

        if ($existing !== null) {
            return $this->fail('Bản ghi này đã có một yêu cầu điều chỉnh đang chờ duyệt.', 'DUPLICATE_REQUEST');
        }

        $request = DB::transaction(function () use ($member, $record, $requestedStatus, $reason): AdjustmentRequest {
            $request = AdjustmentRequest::query()->create([
                'organization_id' => $member->organization_id,
                'record_id' => $record->getKey(),
                'member_id' => $member->getKey(),
                'requested_status' => $requestedStatus,
                'current_status' => $record->status,
                'reason' => $reason,
                'status' => AdjustmentRequest::STATUS_PENDING,
            ]);

            return $request;
        });

        $this->storeAttachments($request, $attachments);

        // Thông báo cho người duyệt.
        $this->notifyReviewers($request);

        return [
            'ok' => true,
            'message' => 'Đã gửi yêu cầu điều chỉnh. Bạn sẽ nhận được thông báo khi có kết quả xét duyệt.',
            'code' => 'OK',
            'request' => $request,
        ];
    }

    /**
     * Người duyệt đồng ý yêu cầu — cập nhật trạng thái bản ghi điểm danh.
     *
     * Giáo viên có thể duyệt đúng đề xuất của học sinh, HOẶC điều chỉnh
     * sang một trạng thái khác (ví dụ học sinh đề xuất "đúng giờ" nhưng
     * giáo viên xác nhận "đi muộn"). Khi điều chỉnh, trạng thái cuối cùng
     * được lưu ở `final_status`.
     *
     * @param  string|null  $finalStatus  trạng thái áp dụng thực tế
    */
    public function approve(
        AdjustmentRequest $request,
        User $reviewer,
        ?string $note = null,
        ?string $finalStatus = null,
    ): array {
        if (! $request->isPending()) {
            return $this->fail('Yêu cầu này đã được xử lý.', 'ALREADY_REVIEWED');
        }

        $record = $request->record;
        $member = $request->member;

        if ($record === null || $member === null) {
            return $this->fail('Không tìm thấy bản ghi điểm danh của yêu cầu.', 'RECORD_NOT_FOUND');
        }

        $session = $record->session;

        if ($session === null) {
            return $this->fail('Không tìm thấy phiên điểm danh của yêu cầu.', 'SESSION_NOT_FOUND');
        }

        // Trạng thái áp dụng: mặc định = đề xuất của học sinh.
        $finalStatus = $finalStatus !== null && trim($finalStatus) !== ''
            ? strtolower(trim($finalStatus))
            : (string) $request->requested_status;

        if (! in_array($finalStatus, self::ALLOWED_STATUSES, true)) {
            return $this->fail('Trạng thái điểm danh không hợp lệ.', 'INVALID_STATUS');
        }

        $adjusted = $finalStatus !== $request->requested_status;

        $reason = $adjusted
            ? '[Điều chỉnh] Học sinh đề xuất "'.$this->statusLabel((string) $request->requested_status)
                .'", giáo viên chốt "'.$this->statusLabel($finalStatus).'".'
                .(trim((string) ($note ?? '')) !== '' ? ' Ghi chú: '.trim((string) $note) : '')
            : (trim((string) ($note ?? '')) !== ''
                ? trim((string) $note)
                : 'Duyệt yêu cầu điều chỉnh #'.$request->getKey().': '.$request->reason);

        DB::transaction(function () use ($request, $record, $member, $session, $reviewer, $reason, $note, $finalStatus): void {
            $this->checkIn->override(
                $session,
                $member,
                $finalStatus,
                $reason,
                $reviewer,
                [
                    'method' => $record->method,
                    'keep_checked_in_at' => true,
                    'metadata' => [
                        'adjustment_request_id' => $request->getKey(),
                        'previous_status' => $request->current_status,
                        'requested_status' => $request->requested_status,
                        'final_status' => $finalStatus,
                    ],
                ],
            );

            $request->forceFill([
                'status' => AdjustmentRequest::STATUS_APPROVED,
                'final_status' => $finalStatus,
                'reviewer_id' => $reviewer->getKey(),
                'review_note' => $note !== null ? trim($note) : null,
                'reviewed_at' => now(),
            ])->save();
        });

        $this->notifyMember($request, 'approved', $note);

        return [
            'ok' => true,
            'message' => $adjusted
                ? 'Đã duyệt yêu cầu điều chỉnh với trạng thái "'.$this->statusLabel($finalStatus).'".'
                : 'Đã duyệt yêu cầu điều chỉnh và cập nhật kết quả điểm danh.',
            'code' => 'OK',
            'request' => $request->fresh(),
        ];
    }

    /**
     * Người duyệt từ chối yêu cầu — không thay đổi bản ghi điểm danh.
    */
    public function reject(AdjustmentRequest $request, User $reviewer, ?string $note = null): array
    {
        if (! $request->isPending()) {
            return $this->fail('Yêu cầu này đã được xử lý.', 'ALREADY_REVIEWED');
        }

        $note = $note !== null ? trim($note) : '';

        if ($note === '') {
            return $this->fail('Vui lòng nhập lý do từ chối.', 'REASON_REQUIRED');
        }

        $request->forceFill([
            'status' => AdjustmentRequest::STATUS_REJECTED,
            'reviewer_id' => $reviewer->getKey(),
            'review_note' => $note,
            'reviewed_at' => now(),
        ])->save();

        $this->notifyMember($request, 'rejected', $note);

        return [
            'ok' => true,
            'message' => 'Đã từ chối yêu cầu điều chỉnh.',
            'code' => 'OK',
            'request' => $request->fresh(),
        ];
    }

    /**
     * Thành viên tự huỷ yêu cầu đang chờ.
    */
    public function cancel(AdjustmentRequest $request, OrganizationMember $member): array
    {
        if ((int) $request->member_id !== (int) $member->getKey()) {
            return $this->fail('Bạn không có quyền huỷ yêu cầu này.', 'FORBIDDEN');
        }

        if (! $request->isPending()) {
            return $this->fail('Yêu cầu này đã được xử lý.', 'ALREADY_REVIEWED');
        }

        $request->forceFill([
            'status' => AdjustmentRequest::STATUS_CANCELLED,
            'reviewed_at' => now(),
        ])->save();

        return [
            'ok' => true,
            'message' => 'Đã huỷ yêu cầu điều chỉnh.',
            'code' => 'OK',
            'request' => $request->fresh(),
        ];
    }

    /**
     * Lưu bằng chứng đính kèm lên disk private.
     *
     * @param  array<int, UploadedFile>  $attachments
     * @throws \App\Exceptions\QuotaExceededException khi vượt hạn mức dung
     *         lượng lưu trữ của gói dịch vụ.
     */
    public function storeAttachments(AdjustmentRequest $request, array $attachments): void
    {
        $disk = Storage::disk(config('attendance.adjustment.disk', 'local'));

        $organization = $request->organization;

        foreach ($attachments as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }

            // Chặn vượt hạn mức dung lượng lưu trữ TRƯỚC khi ghi tệp.
            if ($organization !== null) {
                app(\App\Services\Subscription\StorageQuotaService::class)
                    ->assertCanStore($organization, (int) $file->getSize());
            }

            $path = $file->store(
                'adjustments/'.$request->organization_id.'/'.$request->getKey(),
                config('attendance.adjustment.disk', 'local'),
            );

            if ($path === false) {
                continue;
            }

            AdjustmentAttachment::query()->create([
                'organization_id' => $request->organization_id,
                'adjustment_request_id' => $request->getKey(),
                'path' => $path,
                'mime_type' => $file->getMimeType(),
                'size_bytes' => $file->getSize(),
                'original_name' => Str::limit($file->getClientOriginalName(), 190, ''),
            ]);
        }

        unset($disk);
    }

    /**
     * Bản ghi điểm danh thuộc về thành viên.
    */
    protected function resolveRecord(OrganizationMember $member, int $recordId): ?AttendanceRecord
    {
        if ($recordId <= 0) {
            return null;
        }

        return AttendanceRecord::query()
            ->where('organization_id', $member->organization_id)
            ->where('member_id', $member->getKey())
            ->find($recordId);
    }

    /**
     * Thông báo cho những người thực sự cần duyệt yêu cầu này.
     *
     * Không gửi cho toàn bộ người có `adjustment.request.review` (sẽ spam
     * cả trường). Thay vào đó:
     *
     * - giáo viên phụ trách lớp của phiên điểm danh;
     * - quản trị tổ chức (người có `adjustment.request.view-all`).
    */
    protected function notifyReviewers(AdjustmentRequest $request): void
    {
        $organizationId = (int) $request->organization_id;

        $userIds = $this->reviewerUserIds($request, $organizationId);

        foreach ($userIds as $userId) {
            AdjustmentRequestNotification::sendToReviewers($request, $userId);
        }
    }

    /**
     * Danh sách id người dùng cần nhận thông báo duyệt yêu cầu.
     *
     * @return array<int, int>
    */
    protected function reviewerUserIds(AdjustmentRequest $request, int $organizationId): array
    {
        $ids = [];

        // 1) Giáo viên phụ trách LỚP CỦA SINH VIÊN trong yêu cầu (phiên
        //    điểm danh không gắn lớp — danh sách tham gia chọn thủ công).
        $memberId = $request->record?->member_id;

        if ($memberId !== null) {
            $classIds = ClassRoom::query()
                ->whereHas('members', fn ($query) => $query->where('organization_members.id', (int) $memberId))
                ->pluck('classes.id');

            $memberIds = TeachingAssignment::query()
                ->where('organization_id', $organizationId)
                ->whereIn('class_id', $classIds)
                ->pluck('member_id');

            foreach ($memberIds as $assignedMemberId) {
                $userId = OrganizationMember::query()
                    ->where('organization_id', $organizationId)
                    ->where('id', $assignedMemberId)
                    ->value('user_id');

                if ($userId !== null) {
                    $ids[] = (int) $userId;
                }
            }
        }

        // 2) Quản trị tổ chức — duyệt được mọi yêu cầu.
        foreach ($this->userIdsWithPermission($organizationId, 'adjustment.request.view-all') as $userId) {
            $ids[] = $userId;
        }

        // 3) Phiên chung (không thuộc lớp nào) hoặc lớp chưa gán giáo viên
        //    phụ trách → gửi cho toàn bộ người có quyền duyệt.
        if ($ids === []) {
            foreach ($this->userIdsWithPermission($organizationId, 'adjustment.request.review') as $userId) {
                $ids[] = $userId;
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * Thông báo kết quả xét duyệt cho thành viên gửi yêu cầu.
    */
    protected function notifyMember(AdjustmentRequest $request, string $outcome, ?string $note): void
    {
        $member = $request->member;
        $userId = $member?->user_id;

        if ($userId === null) {
            return;
        }

        AdjustmentRequestNotification::sendToMember($request, (int) $userId, $outcome, $note);
    }

    /**
     * Danh sách id người dùng thuộc tổ chức và có quyền cụ thể.
     *
     * @return array<int, int>
    */
    protected function userIdsWithPermission(int $organizationId, string $permission): array
    {
        return User::query()
            ->where('organization_id', $organizationId)
            ->whereHas('roles.permissions', function ($query) use ($permission): void {
                $query->where('name', $permission);
            })
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Nhãn tiếng Việt của trạng thái điểm danh.
    */
    protected function statusLabel(string $status): string
    {
        return AdjustmentRequest::attendanceStatusLabel($status);
    }

    /**
     * @return array{ok: bool, message: string, code: string, request: null}
    */
    protected function fail(string $message, string $code): array
    {
        return ['ok' => false, 'message' => $message, 'code' => $code, 'request' => null];
    }
}
