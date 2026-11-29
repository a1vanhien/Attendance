<?php

namespace App\Services\Organization;

use App\Models\AdjustmentRequest;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\User;

/**
 * Tính số lượng "badge" hiển thị trên menu sidebar.
 *
 * Mục đích: giảng viên / quản trị nhìn thấy ngay có bao nhiêu việc đang chờ
 * (yêu cầu điều chỉnh chờ duyệt, thông báo chưa đọc) mà không phải mở từng trang.
 *
 * Số liệu luôn được scope theo đúng phạm vi quyền của người dùng:
 * - Yêu cầu điều chỉnh: giáo viên chỉ thấy yêu cầu của LỚP MÌNH PHỤ TRÁCH.
 * - Thông báo: luôn chỉ của chính người dùng.
 */
class MenuBadgeService
{
    public function __construct(
        protected AdjustmentReviewScope $reviewScope,
    ) {}

    /**
     * Số yêu cầu điều chỉnh đang chờ duyệt.
     */
    public function pendingAdjustments(User $user, Organization $organization): int
    {
        if (! $user->can('adjustment.request.review')) {
            return 0;
        }

        return AdjustmentRequest::query()
            ->where('organization_id', $organization->getKey())
            ->where('status', AdjustmentRequest::STATUS_PENDING)
            ->tap(fn ($query) => $this->reviewScope->apply($query, $user, $organization))
            ->count();
    }

    /**
     * Số thông báo chưa đọc trong hộp thư.
     */
    public function unreadNotifications(User $user, Organization $organization): int
    {
        return Notification::query()
            ->where('organization_id', $organization->getKey())
            ->where('user_id', $user->getKey())
            ->whereNull('read_at')
            ->count();
    }

    /**
     * Badge theo route — dùng trực tiếp trong view sidebar.
     *
     * @return array<string, int>
     */
    public function forUser(User $user, Organization $organization): array
    {
        return [
            'organization.adjustments.index' => $this->pendingAdjustments($user, $organization),
            'notifications.index' => $this->unreadNotifications($user, $organization),
        ];
    }
}
