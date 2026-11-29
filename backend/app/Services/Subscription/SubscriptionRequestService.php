<?php

namespace App\Services\Subscription;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\PlatformNotification;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Notification\NotificationService;
use App\Services\Rbac\OrganizationRoleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Luồng yêu cầu thuê bao của tổ chức.
 *
 * Mô hình 4 tầng:
 *
 *   Super Admin  → duyệt yêu cầu thuê bao, kích hoạt tổ chức
 *   Tổ chức      → tự chọn gói và gửi yêu cầu
 *
 * Yêu cầu được tạo ở trạng thái `pending`; Super Admin duyệt thì thuê bao
 * chuyển sang `active` và tổ chức được kích hoạt (nếu đang chờ duyệt).
 */
class SubscriptionRequestService
{
    public function __construct(
        protected InvoiceService $invoices,
        protected NotificationService $notifications,
        protected OrganizationRoleService $roles,
    ) {}

    /**
     * Tổ chức gửi yêu cầu thuê bao.
     *
     * @throws ValidationException khi tổ chức đã có yêu cầu đang chờ hoặc
     *                            thuê bao đang hiệu lực.
     */
    public function request(Organization $organization, Plan $plan, ?User $requestedBy = null, ?string $notes = null): Subscription
    {
        if (! $plan->is_active) {
            throw ValidationException::withMessages([
                'plan_id' => 'Gói dịch vụ này hiện không khả dụng.',
            ]);
        }

        $hasPending = $organization->subscriptions()
            ->where('status', Subscription::STATUS_PENDING)
            ->exists();

        if ($hasPending) {
            throw ValidationException::withMessages([
                'plan_id' => 'Tổ chức đang có một yêu cầu thuê bao chờ duyệt. Vui lòng chờ Super Admin xử lý.',
            ]);
        }

        $hasActive = $organization->subscriptions()
            ->where('status', Subscription::STATUS_ACTIVE)
            ->whereDate('ends_at', '>=', now()->toDateString())
            ->exists();

        if ($hasActive) {
            throw ValidationException::withMessages([
                'plan_id' => 'Tổ chức đang có thuê bao hiệu lực. Vui lòng gia hạn thay vì đăng ký mới.',
            ]);
        }

        $subscription = Subscription::create([
            'organization_id' => $organization->getKey(),
            'plan_id' => $plan->getKey(),
            'status' => Subscription::STATUS_PENDING,
            'source' => Subscription::SOURCE_ORGANIZATION,
            'requested_by_user_id' => $requestedBy?->getKey(),
            'notes' => $notes,
            'starts_at' => now()->toDateString(),
            'ends_at' => now()->copy()->addDays((int) $plan->duration_days)->toDateString(),
        ]);

        $this->notifyPlatformAdmins($organization, $plan, $subscription);

        return $subscription;
    }

    /**
     * Super Admin duyệt yêu cầu thuê bao.
     */
    public function approve(Subscription $subscription, ?int $approvedBy = null): Subscription
    {
        DB::transaction(function () use ($subscription, $approvedBy): void {
            $subscription->update([
                'status' => Subscription::STATUS_ACTIVE,
                'starts_at' => $subscription->starts_at ?? now()->toDateString(),
                'ends_at' => $subscription->ends_at ?? now()->copy()
                    ->addDays((int) ($subscription->plan?->duration_days ?? 30))
                    ->toDateString(),
            ]);

            $organization = $subscription->organization;

            if ($organization !== null) {
                // Tổ chức đang chờ duyệt → kích hoạt ngay khi thuê bao hợp lệ.
                if ($organization->status === Organization::STATUS_PENDING) {
                    $organization->forceFill([
                        'status' => Organization::STATUS_ACTIVE,
                        'approved_at' => $organization->approved_at ?? now(),
                        'activated_at' => now(),
                    ])->save();

                    $this->roles->provision($organization);
                }

                $plan = $subscription->plan;

                if ($plan !== null) {
                    $this->invoices->createForSubscription(
                        $organization,
                        $subscription,
                        $plan,
                        [],
                        $approvedBy,
                    );
                }

                $this->notifyOwner($organization, $subscription, 'approved');
            }
        });

        return $subscription->fresh();
    }

    /**
     * Super Admin từ chối yêu cầu thuê bao.
     */
    public function reject(Subscription $subscription, ?string $reason = null): Subscription
    {
        $subscription->update([
            'status' => Subscription::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'notes' => $reason !== null && $reason !== '' ? $reason : $subscription->notes,
        ]);

        $organization = $subscription->organization;

        if ($organization !== null) {
            $this->notifyOwner($organization, $subscription, 'rejected', $reason);
        }

        return $subscription->fresh();
    }

    /**
     * Thông báo tới chủ tổ chức.
     */
    protected function notifyOwner(Organization $organization, Subscription $subscription, string $result, ?string $reason = null): void
    {
        $owner = $organization->owner;

        if ($owner === null) {
            return;
        }

        [$title, $body] = match ($result) {
            'approved' => [
                'Yêu cầu thuê bao đã được duyệt',
                'Gói "'.($subscription->plan?->name ?? '—').'" của tổ chức đã được kích hoạt đến '
                    .$subscription->ends_at?->format('d/m/Y').'.',
            ],
            default => [
                'Yêu cầu thuê bao bị từ chối',
                'Lý do: '.($reason !== null && $reason !== '' ? $reason : 'không được nêu rõ.')
                    .' Vui lòng liên hệ Super Admin để biết thêm chi tiết.',
            ],
        };

        $this->notifications->notify(
            $organization,
            $owner->getKey(),
            'subscription.request',
            $title,
            $body,
            route('organization.subscription.index'),
            $result === 'approved' ? 'info' : 'warning',
        );
    }

    /**
     * Thông báo tới các Super Admin nền tảng.
     */
    protected function notifyPlatformAdmins(Organization $organization, Plan $plan, Subscription $subscription): void
    {
        $admin = User::query()->where('is_platform_admin', true)->first();

        PlatformNotification::create([
            'title' => 'Có yêu cầu thuê bao mới',
            'body' => 'Tổ chức "'.$organization->name.'" yêu cầu gói "'.$plan->name
                .'" — hạn tới '.$subscription->ends_at?->format('d/m/Y').'.',
            'severity' => 'info',
            'audience' => 'super_admin',
            'status' => 'published',
            'published_at' => now(),
            'created_by' => $admin?->getKey(),
            'metadata_json' => [
                'subscription_id' => $subscription->getKey(),
                'organization_id' => $organization->getKey(),
            ],
        ]);
    }
}
