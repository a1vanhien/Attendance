<?php

namespace App\Jobs;

use App\Models\Organization;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Notification\NotificationService;
use App\Services\Payment\PaymentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Gia hạn tự động theo chu kỳ (GĐ8 — hạng mục 8.4 bổ sung).
 *
 * Quét các thuê bao có `auto_renew = true` và đang sắp hết hạn:
 *
 * - `source = organization` : tạo giao dịch thanh toán pending qua cổng đã
 *   lưu và gửi link thanh toán cho chủ tổ chức (email + thông báo trong ứng
 *   dụng). Chỉ gia hạn khi người dùng thanh toán thành công.
 * - `source = platform` : Super Admin đã gán tay → KHÔNG tự trừ tiền, chỉ
 *   nhắc Super Admin gia hạn.
 *
 * Nếu tổ chức chưa có phương thức thanh toán hợp lệ → thông báo yêu cầu cập
 * nhật, không tạo giao dịch treo.
 */
class ProcessAutoRenewJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 300;

    public int $tries = 2;

    /**
     * Xử lý toàn bộ thuê bao đến hạn gia hạn.
     *
     * @return array{processed: int, payments: int, reminders: int, skipped: int}
     */
    public function handle(
        PaymentService $payments,
        NotificationService $notifications,
    ): array {
        $processed = 0;
        $created = 0;
        $reminded = 0;
        $skipped = 0;

        $this->dueSubscriptions()->each(function (Subscription $subscription) use (
            $payments,
            $notifications,
            &$processed,
            &$created,
            &$reminded,
            &$skipped,
        ): void {
            $processed++;

            $organization = $subscription->organization;

            if ($organization === null) {
                $skipped++;

                return;
            }

            // Thuê bao do Super Admin gán tay → chỉ nhắc, không tự trừ tiền.
            if ($subscription->source === Subscription::SOURCE_PLATFORM) {
                $this->remindPlatformAdmin($subscription, $organization, $notifications);
                $reminded++;

                return;
            }

            $plan = $subscription->plan;

            if ($plan === null || ! $plan->is_active) {
                $skipped++;

                return;
            }

            $gateway = $this->resolveGateway($subscription, $plan, $payments);

            if ($gateway === null) {
                $this->notifyMissingPaymentMethod($subscription, $organization, $notifications);
                $skipped++;

                return;
            }

            try {
                $payment = $payments->createForSubscription(
                    $organization,
                    $subscription,
                    $plan,
                    $organization->owner,
                    [
                        'gateway' => $gateway,
                        'note' => 'Gia hạn tự động gói '.$plan->name.'.',
                        'meta' => [
                            'auto_renew' => true,
                            'subscription_id' => $subscription->getKey(),
                        ],
                    ],
                );

                $this->notifyRenewalCreated($subscription, $organization, $payment, $notifications);
                $created++;
            } catch (\Throwable $e) {
                Log::error('Không tạo được giao dịch gia hạn tự động.', [
                    'subscription_id' => $subscription->getKey(),
                    'organization_id' => $organization->getKey(),
                    'error' => $e->getMessage(),
                ]);

                $skipped++;
            }
        });

        return [
            'processed' => $processed,
            'payments' => $created,
            'reminders' => $reminded,
            'skipped' => $skipped,
        ];
    }

    /**
     * Các thuê bao đến hạn gia hạn.
     *
     * @return Builder<Subscription>
     */
    protected function dueSubscriptions(): Builder
    {
        return Subscription::query()
            ->acrossOrganizations()
            ->where('status', Subscription::STATUS_ACTIVE)
            ->where('auto_renew', true)
            // Thuê bao dùng thử KHÔNG tự gia hạn — phải thanh toán để tiếp tục.
            ->where('is_trial', false)
            ->whereNotNull('ends_at')
            ->whereDate('ends_at', '<=', now()->addDays(7)->toDateString())
            ->whereDate('ends_at', '>=', now()->subDays(30)->toDateString())
            ->with('plan');
    }

    /**
     * Cổng thanh toán sẽ dùng cho lần gia hạn này.
     *
     * Ưu tiên: cổng đã lưu trong metadata của giao dịch gần nhất → cổng
     * mặc định trong config. Trả `null` nếu không có cổng khả dụng.
     */
    protected function resolveGateway(Subscription $subscription, Plan $plan, PaymentService $payments): ?string
    {
        $allowed = $payments->gatewaysForPlan($plan);

        if ($allowed === []) {
            return null;
        }

        // Cổng đã dùng ở lần gia hạn trước.
        $lastPayment = Payment::query()
            ->withoutGlobalScopes()
            ->where('subscription_id', $subscription->getKey())
            ->whereIn('gateway', $allowed)
            ->where('status', Payment::STATUS_SUCCEEDED)
            ->orderByDesc('created_at')
            ->first();

        if ($lastPayment !== null) {
            return $lastPayment->gateway;
        }

        $default = $payments->defaultGateway();

        return in_array($default, $allowed, true) ? $default : null;
    }

    /**
     * Nhắc Super Admin gia hạn thuê bao do họ gán tay.
     */
    protected function remindPlatformAdmin(
        Subscription $subscription,
        Organization $organization,
        NotificationService $notifications,
    ): void {
        $planName = $subscription->plan?->name ?? 'gói dịch vụ';

        $admin = User::query()->where('is_platform_admin', true)->first();

        if ($admin === null) {
            return;
        }

        $notifications->notify(
            $organization,
            $admin->getKey(),
            'subscription.auto_renew',
            'Cần gia hạn thuê bao',
            sprintf(
                'Thuê bao gói "%s" của tổ chức "%s" sắp hết hạn ngày %s. Đây là thuê bao do Super Admin gán nên không tự động gia hạn.',
                $planName,
                $organization->name,
                $subscription->ends_at?->format('d/m/Y'),
            ),
            route('platform.subscriptions.index'),
            'warning',
            [
                'subscription_id' => $subscription->getKey(),
                'organization_id' => $organization->getKey(),
            ],
        );
    }

    /**
     * Thông báo cho chủ tổ chức khi đã tạo giao dịch gia hạn.
     */
    protected function notifyRenewalCreated(
        Subscription $subscription,
        Organization $organization,
        Payment $payment,
        NotificationService $notifications,
    ): void {
        $planName = $subscription->plan?->name ?? 'gói dịch vụ';

        $body = sprintf(
            'Gói "%s" của tổ chức sắp hết hạn ngày %s. Hệ thống đã tạo giao dịch gia hạn %s (%s). Vui lòng thanh toán để tiếp tục sử dụng dịch vụ.',
            $planName,
            $subscription->ends_at?->format('d/m/Y'),
            $payment->order_id,
            Payment::gatewayLabel($payment->gateway),
        );

        foreach ($this->recipientIds($organization) as $userId) {
            $notifications->notify(
                $organization,
                $userId,
                'subscription.auto_renew',
                'Đến hạn gia hạn gói dịch vụ',
                $body,
                $payment->redirect_url ?? route('organization.subscription.index'),
                'warning',
                [
                    'subscription_id' => $subscription->getKey(),
                    'payment_id' => $payment->getKey(),
                    'order_id' => $payment->order_id,
                ],
            );
        }
    }

    /**
     * Thông báo khi tổ chức chưa có phương thức thanh toán hợp lệ.
     */
    protected function notifyMissingPaymentMethod(
        Subscription $subscription,
        Organization $organization,
        NotificationService $notifications,
    ): void {
        $planName = $subscription->plan?->name ?? 'gói dịch vụ';

        foreach ($this->recipientIds($organization) as $userId) {
            $notifications->notify(
                $organization,
                $userId,
                'subscription.auto_renew',
                'Cần cập nhật phương thức thanh toán',
                sprintf(
                    'Gói "%s" sắp hết hạn ngày %s nhưng tự gia hạn chưa thể thực hiện. Vui lòng thanh toán thủ công hoặc liên hệ quản trị viên nền tảng.',
                    $planName,
                    $subscription->ends_at?->format('d/m/Y'),
                ),
                route('organization.subscription.index'),
                'critical',
                ['subscription_id' => $subscription->getKey()],
            );
        }
    }

    /**
     * Danh sách user id nhận thông báo.
     *
     * @return array<int, int>
     */
    protected function recipientIds(Organization $organization): array
    {
        if ($organization->owner_user_id !== null) {
            return [(int) $organization->owner_user_id];
        }

        $adminIds = DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->join('users', 'users.id', '=', 'user_roles.user_id')
            ->where('roles.slug', 'org-owner')
            ->where('users.organization_id', $organization->getKey())
            ->pluck('users.id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($adminIds !== []) {
            return $adminIds;
        }

        return DB::table('users')
            ->where('organization_id', $organization->getKey())
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
