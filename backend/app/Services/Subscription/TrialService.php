<?php

namespace App\Services\Subscription;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cấp gói dịch vụ dùng thử (hạng mục 3.1 của kế hoạch quản lý gói).
 *
 * Khi tổ chức đăng ký lần đầu, nếu gói có `trial_days` thì hệ thống cấp
 * thuê bao `active` trong số ngày dùng thử đó — không cần thanh toán.
 *
 * Ràng buộc:
 * - Mỗi tổ chức chỉ được dùng thử MỘT lần (dù chọn gói nào).
 * - Thuê bao dùng thử KHÔNG tự gia hạn — hết hạn thì tổ chức phải
 *   thanh toán để tiếp tục.
 * - Thuê bao dùng thử KHÔNG tạo hóa đơn có tiền (hóa đơn 0đ vẫn được
 *   tạo để có chứng từ cho việc sử dụng thử).
 */
class TrialService
{
    /**
     * Tổ chức này đã từng dùng thử gói nào chưa?
     */
    public function hasUsedTrial(Organization $organization): bool
    {
        return $organization->subscriptions()
            ->where('is_trial', true)
            ->exists();
    }

    /**
     * Gói có cho phép dùng thử không?
     */
    public function trialDays(Plan $plan): int
    {
        return max(0, (int) ($plan->trial_days ?? 0));
    }

    /**
     * Cấp thuê bao dùng thử cho tổ chức.
     *
     * Trả về `null` nếu không đủ điều kiện (không có `trial_days`, đã dùng
     * thử rồi, hoặc tổ chức đã có thuê bao đang hoạt động).
     */
    public function grant(
        Organization $organization,
        Plan $plan,
        ?User $requestedBy = null,
    ): ?Subscription {
        $days = $this->trialDays($plan);

        if ($days <= 0) {
            return null;
        }

        // Đã dùng thử trước đó → không cấp lần nữa.
        if ($this->hasUsedTrial($organization)) {
            return null;
        }

        // Tổ chức đang có thuê bao hiệu lực → không cần dùng thử.
        $hasActive = $organization->subscriptions()
            ->where('status', Subscription::STATUS_ACTIVE)
            ->whereDate('ends_at', '>=', now()->toDateString())
            ->exists();

        if ($hasActive) {
            return null;
        }

        return DB::transaction(function () use ($organization, $plan, $requestedBy, $days): Subscription {
            $subscription = Subscription::query()->create([
                'organization_id' => $organization->getKey(),
                'plan_id' => $plan->getKey(),
                'status' => Subscription::STATUS_ACTIVE,
                'source' => Subscription::SOURCE_ORGANIZATION,
                'is_trial' => true,
                'requested_by_user_id' => $requestedBy?->getKey(),
                'starts_at' => now()->toDateString(),
                'ends_at' => now()->copy()->addDays($days)->toDateString(),
                // Dùng thử không tự gia hạn.
                'auto_renew' => false,
                'notes' => 'Gói dùng thử '.$days.' ngày.',
            ]);

            // Kích hoạt tổ chức nếu đang chờ duyệt.
            if ($organization->status === Organization::STATUS_PENDING) {
                $organization->forceFill([
                    'status' => Organization::STATUS_ACTIVE,
                    'approved_at' => $organization->approved_at ?? now(),
                    'activated_at' => now(),
                ])->save();
            }

            return $subscription;
        });
    }
}
