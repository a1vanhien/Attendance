<?php

namespace App\Services\Biometric;

use App\Models\FaceApproval;
use App\Models\FaceTemplate;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Notifications\FaceEnrollmentNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Quy trình duyệt khuôn mặt.
 *
 * Luồng đăng ký ( sau khi AI trích xuất embedding thành công):
 *
 *   1. Hệ thống đánh giá chất lượng:
 *        - `auto`     → template được duyệt ngay (APPROVAL_AUTO).
 *        - `two_step` → template ở trạng thái CHỜ (APPROVAL_PENDING), giảng
 *                      viên phải xác minh (bước 2) mới dùng điểm danh.
 *        - `manual`   → template ở trạng thái CHỜ (APPROVAL_PENDING).
 *   2. Giảng viên xác minh → APPROVAL_APPROVED (dùng điểm danh được) hoặc
 *      APPROVAL_REJECTED.
 *   3. Quản trị / giảng viên có thể THU HỒI (xoá template) → bắt đăng ký lại.
 *
 * Mọi bước đều ghi vào `face_approvals` để truy vết.
 */
class FaceApprovalService
{
    public function __construct(
        protected FaceApprovalPolicy $policy,
    ) {}

    /**
     * Bước 1 — hệ thống tự đánh giá sau khi đăng ký.
     *
     * @return array{status: string, auto_approved: bool, message: string}
     */
    public function evaluateAuto(Organization $organization, OrganizationMember $member, FaceTemplate $template): array
    {
        $mode = $this->policy->mode($organization);
        $quality = (float) $template->quality_score;
        $qualityMin = $this->policy->autoQualityMin($organization);

        $template->forceFill([
            'auto_quality_score' => $quality,
        ]);

        if ($mode === FaceApprovalPolicy::MODE_AUTO) {
            // Chế độ tự động: chỉ cần đạt ngưỡng chất lượng (và liveness nếu bắt buộc).
            $livenessOk = ! $this->policy->requireLiveness($organization) || (bool) $template->liveness_passed;
            $passed = $quality >= $qualityMin && $livenessOk;

            if ($passed) {
                $template->forceFill([
                    'approval_status' => FaceTemplate::APPROVAL_AUTO,
                ])->save();

                $this->log($organization, $member, $template, FaceApproval::ACTION_AUTO, FaceApproval::RESULT_APPROVED, null, [
                    'quality_score' => $quality,
                    'threshold' => $qualityMin,
                ]);

                return [
                    'status' => FaceTemplate::APPROVAL_AUTO,
                    'auto_approved' => true,
                    'message' => 'Đăng ký thành công — hệ thống tự động duyệt khuôn mặt.',
                ];
            }

            // Không đạt ngưỡng → vẫn chờ giảng viên xác minh (nếu chế độ 2 bước).
            $template->forceFill([
                'approval_status' => FaceTemplate::APPROVAL_PENDING,
            ])->save();

            $this->log($organization, $member, $template, FaceApproval::ACTION_AUTO, FaceApproval::RESULT_REJECTED, null, [
                'quality_score' => $quality,
                'threshold' => $qualityMin,
                'liveness_passed' => (bool) $template->liveness_passed,
            ]);

            return [
                'status' => FaceTemplate::APPROVAL_PENDING,
                'auto_approved' => false,
                'message' => 'Đăng ký thành công — chờ giảng viên xác minh khuôn mặt.',
            ];
        }

        // Chế độ 2 bước / tay → chờ giảng viên xác minh.
        $template->forceFill([
            'approval_status' => FaceTemplate::APPROVAL_PENDING,
        ])->save();

        $this->log($organization, $member, $template, FaceApproval::ACTION_AUTO, FaceApproval::RESULT_APPROVED, null, [
            'quality_score' => $quality,
            'threshold' => $qualityMin,
            'mode' => $mode,
            'note' => 'Bước tự động đạt — chờ giảng viên xác minh.',
        ]);

        return [
            'status' => FaceTemplate::APPROVAL_PENDING,
            'auto_approved' => false,
            'message' => 'Đăng ký thành công — chờ giảng viên xác minh khuôn mặt.',
        ];
    }

    /**
     * Bước 2 — giảng viên xác minh (duyệt hoặc từ chối).
     *
     * @return array{ok: bool, message: string, status: string}
     */
    public function review(Organization $organization, FaceTemplate $template, User $reviewer, bool $approve, ?string $reason = null): array
    {
        $member = $template->member;

        if ($member === null) {
            return ['ok' => false, 'message' => 'Không tìm thấy thành viên của khuôn mặt.', 'status' => $template->approval_status];
        }

        if (! $template->is_active) {
            return ['ok' => false, 'message' => 'Khuôn mặt này đã bị thu hồi.', 'status' => $template->approval_status];
        }

        $status = $approve
            ? FaceTemplate::APPROVAL_APPROVED
            : FaceTemplate::APPROVAL_REJECTED;

        DB::transaction(function () use ($template, $reviewer, $approve, $reason, $status, $organization, $member): void {
            $template->forceFill([
                'approval_status' => $status,
                'approved_by' => $reviewer->getKey(),
                'approved_at' => now(),
            ])->save();

            // Khi từ chối → template không dùng được để điểm danh.
            if (! $approve) {
                $template->forceFill(['is_active' => false])->save();

                $member->forceFill([
                    'face_status' => 'none',
                    'face_enrolled_at' => null,
                ])->save();
            } else {
                // Khi DUYỆT → member phải chuyển sang 'enrolled' để được
                // điểm danh bằng khuôn mặt.
                //
                // Trước đây nhánh này bị THIẾU: template đã 'approved' nhưng
                // member vẫn 'pending' → `FaceVerificationService` từ chối vì
                // không có template dùng được → sinh viên đã được giảng viên
                // xác minh vẫn không điểm danh được.
                $member->forceFill([
                    'face_status' => 'enrolled',
                    'face_enrolled_at' => $member->face_enrolled_at ?? now(),
                ])->save();
            }

            $this->log(
                $organization,
                $member,
                $template,
                FaceApproval::ACTION_MANUAL,
                $approve ? FaceApproval::RESULT_APPROVED : FaceApproval::RESULT_REJECTED,
                $reviewer,
                $reason === null ? [] : ['reason' => $reason],
            );
        });

        // Thông báo cho sinh viên biết kết quả xác minh.
        $this->notifyReviewResult($organization, $member, $template, $approve, $reason);

        return [
            'ok' => true,
            'message' => $approve
                ? 'Đã xác minh khuôn mặt — sinh viên có thể dùng để điểm danh.'
                : 'Đã từ chối khuôn mặt.',
            'status' => $status,
        ];
    }

    /**
     * Thông báo cho sinh viên biết giảng viên đã duyệt / từ chối.
     *
     * Lỗi gửi thông báo KHÔNG được làm hỏng quy trình duyệt.
     */
    protected function notifyReviewResult(
        Organization $organization,
        OrganizationMember $member,
        FaceTemplate $template,
        bool $approved,
        ?string $reason,
    ): void {
        $userId = $member->user_id;

        if ($userId === null) {
            return;
        }

        try {
            FaceEnrollmentNotification::sendReviewResult(
                $template,
                (int) $userId,
                $approved,
                $reason,
            );
        } catch (\Throwable $e) {
            Log::warning('Không gửi được thông báo kết quả duyệt khuôn mặt.', [
                'member_id' => $member->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Thu hồi khuôn mặt (xoá dữ liệu) — quản trị / giảng viên thực hiện.
     *
     * Ghi lịch sử cho MỌI template của thành viên (kể cả template đã bị
     * vô hiệu hoá trước đó) để không bỏ sót dấu vết.
     *
     * @return array{ok: bool, message: string}
     */
    public function revoke(Organization $organization, OrganizationMember $member, ?User $actor = null, ?string $reason = null): array
    {
        // Ghi lịch sử cho MỌI template của thành viên — kể cả template đã
        // ở trạng thái "chưa duyệt" hoặc đã bị vô hiệu hoá trước đó —
        // để không bỏ sót dấu vết. Việc xoá hẳn bản ghi & file ảnh do
        // `FaceEnrollmentService::revoke()` đảm nhiệm sau đó.
        $templates = FaceTemplate::withTrashed()
            ->where('member_id', $member->getKey())
            ->get();

        foreach ($templates as $template) {
            $template->forceFill([
                'is_active' => false,
                'approval_status' => FaceTemplate::APPROVAL_NONE,
            ])->save();

            $this->log(
                $organization,
                $member,
                $template,
                FaceApproval::ACTION_REVOKE,
                FaceApproval::RESULT_REVOKED,
                $actor,
                $reason === null ? [] : ['reason' => $reason],
            );
        }

        return [
            'ok' => true,
            'message' => 'Đã thu hồi khuôn mặt. Sinh viên phải đăng ký lại.',
        ];
    }

    /**
     * Template đang chờ giảng viên xác minh của một thành viên.
     */
    public function pendingTemplate(OrganizationMember $member): ?FaceTemplate
    {
        return FaceTemplate::query()
            ->where('member_id', $member->getKey())
            ->where('is_active', true)
            ->where('approval_status', FaceTemplate::APPROVAL_PENDING)
            ->latest('id')
            ->first();
    }

    /**
     * Template dùng được để điểm danh của một thành viên.
     */
    public function usableTemplate(OrganizationMember $member): ?FaceTemplate
    {
        return FaceTemplate::query()
            ->where('member_id', $member->getKey())
            ->where('is_active', true)
            ->whereIn('approval_status', [FaceTemplate::APPROVAL_AUTO, FaceTemplate::APPROVAL_APPROVED])
            ->latest('id')
            ->first();
    }

    /**
     * Ghi lịch sử duyệt.
     *
     * @param  array<string, mixed>  $metadata
     */
    protected function log(
        Organization $organization,
        OrganizationMember $member,
        ?FaceTemplate $template,
        string $action,
        string $result,
        ?User $actor = null,
        array $metadata = [],
    ): void {
        try {
            FaceApproval::query()->create([
                'organization_id' => $organization->getKey(),
                'member_id' => $member->getKey(),
                'face_template_id' => $template?->getKey(),
                'action' => $action,
                'result' => $result,
                'actor_id' => $actor?->getKey(),
                'actor_type' => $actor === null ? 'system' : 'user',
                'reason' => $metadata['reason'] ?? null,
                'quality_score' => $template?->quality_score,
                'metadata_json' => $metadata === [] ? null : $metadata,
            ]);
        } catch (\Throwable $e) {
            // Lỗi ghi log KHÔNG được làm hỏng quy trình duyệt.
            Log::warning('Không ghi được lịch sử duyệt khuôn mặt.', [
                'member_id' => $member->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }
}
