<?php

namespace App\Services\Subscription;

use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionUsage;
use App\Jobs\AggregateQuotaCounters;
use App\Services\Notification\NotificationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Kích hoạt gói dịch vụ sau khi thanh toán thành công.
 *
 * Dùng chung cho cả hai luồng:
 * - Thanh toán online (MoMo / ZaloPay) → `activateForPayment()`.
 * - Super Admin gán gói trực tiếp → `activateSubscription()`.
 *
 * Mọi thay đổi phải nằm trong một transaction để không để lại trạng thái
 * nửa vời (ví dụ: hóa đơn đã trả nhưng gói chưa kích hoạt).
 */
class SubscriptionActivationService
{
    /**
     * Action ghi trong `activity_logs` khi kích hoạt gói.
     */
    public const ACTIVATION_ACTIVITY = 'subscription.activated';

    /**
     * Action ghi trong `activity_logs` khi đổi gói (nâng cấp / hạ cấp).
     */
    public const UPGRADE_ACTIVITY = 'subscription.upgraded';

    public function __construct(
        protected NotificationService $notifications,
    ) {}

    /**
     * Kích hoạt gói cho một giao dịch thanh toán đã thành công.
     */
    public function activateForPayment(Payment $payment): Subscription
    {
        $subscription = $payment->subscription;

        if ($subscription === null) {
            throw new \RuntimeException('Giao dịch thanh toán không gắn với thuê bao nào.');
        }

        return DB::transaction(function () use ($payment, $subscription): Subscription {
            $this->markInvoicePaid($payment);

            $subscription = $subscription->fresh();

            $upgraded = $payment->plan_id !== null
                && $subscription->plan_id !== null
                && (int) $payment->plan_id !== (int) $subscription->plan_id;

            $subscription = $this->applySubscriptionChanges($subscription, $payment, $upgraded);

            $this->activateOrganization($subscription);

            // Mua thêm hạn mức: ghi nhận hạn mức vượt (không đổi gói,
            // không kéo dài thời hạn thuê bao).
            $this->grantQuotaUpgrade($payment, $subscription);

            $this->logActivity($subscription, $payment, $upgraded);
            $this->notifyOwner($subscription, $payment, $upgraded);

            return $subscription->fresh();
        });
    }

    /**
     * Giao dịch này có phải mua thêm hạn mức không?
     */
    protected function isQuotaUpgrade(Payment $payment): bool
    {
        $meta = $payment->metadata_json;

        return is_array($meta) && ($meta['type'] ?? null) === 'quota_upgrade';
    }

    /**
     * Ghi nhận hạn mức vượt khi giao dịch là mua thêm hạn mức.
     *
     * Giao dịch mua hạn mức vượt có `metadata_json.type = 'quota_upgrade'`.
     * Hạn mức vượt KHÔNG làm đổi gói hay kéo dài thời hạn thuê bao — nó
     * chỉ bổ sung thêm sức chứa cho tài nguyên tương ứng.
     */
    protected function grantQuotaUpgrade(Payment $payment, Subscription $subscription): void
    {
        $meta = $payment->metadata_json;

        if (! is_array($meta) || ($meta['type'] ?? null) !== 'quota_upgrade') {
            return;
        }

        $resource = (string) ($meta['resource'] ?? '');
        $amount = (int) ($meta['amount'] ?? 0);

        if ($resource === '' || $amount <= 0) {
            return;
        }

        $organization = $subscription->organization;

        if ($organization === null) {
            return;
        }

        try {
            app(QuotaUpgradeService::class)->grant(
                $organization,
                $subscription,
                $resource,
                $amount,
                $payment,
            );
        } catch (\Throwable $e) {
            Log::error('Không ghi nhận được hạn mức vượt sau khi thanh toán.', [
                'payment_id' => $payment->getKey(),
                'resource' => $resource,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Kích hoạt thuê bao do Super Admin gán tay (không qua thanh toán).
     */
    public function activateSubscription(Subscription $subscription, bool $extend = true): Subscription
    {
        return DB::transaction(function () use ($subscription, $extend): Subscription {
            $plan = $subscription->plan;
            $durationDays = (int) ($plan?->duration_days ?? 30);

            $base = $extend && $subscription->ends_at !== null && $subscription->ends_at->isFuture()
                ? $subscription->ends_at->copy()
                : now();

            $subscription->update([
                'status' => Subscription::STATUS_ACTIVE,
                'starts_at' => $subscription->starts_at ?? $base->toDateString(),
                'ends_at' => $base->copy()->addDays($durationDays)->toDateString(),
            ]);

            $subscription = $subscription->fresh();

            $this->activateOrganization($subscription);
            $this->resetCurrentPeriodUsage($subscription);

            return $subscription;
        });
    }

    /**
     * Đánh dấu hóa đơn là đã thanh toán.
     */
    protected function markInvoicePaid(Payment $payment): void
    {
        $invoice = $payment->invoice;

        if ($invoice === null) {
            return;
        }

        // GĐ9 (C-03): `paid_at` / `payment_method` đã chuyển sang bảng `payments`.
        $invoice->update([
            'status' => Invoice::STATUS_PAID,
            'reference_code' => $payment->gateway_transaction_id ?? $payment->order_id,
        ]);

        if ($payment->method === null) {
            $payment->update(['method' => $this->invoicePaymentMethod($payment->gateway)]);
        }
    }

    /**
     * Áp dụng thay đổi lên thuê bao: kích hoạt / gia hạn / nâng cấp.
     */
    protected function applySubscriptionChanges(
        Subscription $subscription,
        Payment $payment,
        bool $upgraded,
    ): Subscription {
        $plan = $payment->plan ?? $subscription->plan;
        $durationDays = (int) ($plan?->duration_days ?? 30);

        // Mua thêm hạn mức: KHÔNG đổi gói, KHÔNG kéo dài thời hạn thuê bao.
        // Giao dịch này chỉ bổ sung sức chứa cho một tài nguyên.
        if ($this->isQuotaUpgrade($payment)) {
            $subscription->update([
                'status' => Subscription::STATUS_ACTIVE,
            ]);

            return $subscription->fresh();
        }

        // Gia hạn kéo dài từ ngày hết hạn hiện tại (nếu còn hiệu lực),
        // nếu không thì tính từ hôm nay.
        $base = $subscription->ends_at !== null && $subscription->ends_at->isFuture()
            ? $subscription->ends_at->copy()
            : now();

        $attributes = [
            'status' => Subscription::STATUS_ACTIVE,
            'starts_at' => $subscription->starts_at ?? $base->toDateString(),
            'ends_at' => $base->copy()->addDays($durationDays)->toDateString(),
        ];

        if ($upgraded && $plan !== null) {
            $attributes['plan_id'] = $plan->getKey();
        }

        $subscription->update($attributes);

        // Đổi gói → bộ đếm hạn mức của kỳ hiện tại không còn ý nghĩa.
        if ($upgraded) {
            $this->resetCurrentPeriodUsage($subscription);
        }

        return $subscription->fresh();
    }

    /**
     * Đặt lại bộ đếm hạn mức của kỳ hiện tại (tháng hiện tại).
     */
    protected function resetCurrentPeriodUsage(Subscription $subscription): void
    {
        $now = now();

        $affected = SubscriptionUsage::query()
            ->where('subscription_id', $subscription->getKey())
            ->where('period_year', $now->year)
            ->where('period_month', $now->month)
            ->update([
                'members_count' => 0,
                'sessions_count' => 0,
                'attempts_count' => 0,
                'ai_recognitions_count' => 0,
                'face_enrollments_count' => 0,
                'updated_at' => now(),
            ]);

        if ($affected > 0) {
            Log::info('Đặt lại bộ đếm hạn mức sau khi đổi gói.', [
                'subscription_id' => $subscription->getKey(),
                'period' => $now->format('Y-m'),
            ]);
        }

        $this->clearQuotaCache($subscription);
    }

    /**
     * Đặt lại bộ đếm nóng trong Redis (nếu có) cho kỳ hiện tại.
     *
     * Bộ đếm Redis là nguồn "nóng" được `AggregateQuotaCounters` đổ về DB
     * định kỳ — nếu không xoá, số liệu cũ của gói trước sẽ được cộng lại
     * và làm hạn mức của gói mới bị vượt oan.
     */
    protected function clearQuotaCache(Subscription $subscription): void
    {
        $organization = $subscription->organization;

        if ($organization === null) {
            return;
        }

        try {
            foreach (QuotaService::resources() as $resource => $limitColumn) {
                AggregateQuotaCounters::set($organization, $resource, 0);
            }
        } catch (\Throwable $e) {
            // Cache là tuỳ chọn — không được làm hỏng luồng kích hoạt.
            Log::warning('Không đặt lại được cache hạn mức.', [
                'organization_id' => $subscription->organization_id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Kích hoạt tổ chức nếu đang chờ duyệt / đã hết hạn.
     */
    protected function activateOrganization(Subscription $subscription): void
    {
        $organization = $subscription->organization;

        if ($organization === null) {
            return;
        }

        if (in_array($organization->status, [Organization::STATUS_PENDING, Organization::STATUS_EXPIRED], true)) {
            $organization->forceFill(['status' => Organization::STATUS_ACTIVE])->save();
        }
    }

    /**
     * Ghi nhật ký hoạt động.
     */
    protected function logActivity(Subscription $subscription, Payment $payment, bool $upgraded): void
    {
        ActivityLog::query()->create([
            'organization_id' => $subscription->organization_id,
            'actor_type' => 'system',
            'action' => $upgraded ? self::UPGRADE_ACTIVITY : self::ACTIVATION_ACTIVITY,
            'subject_type' => Subscription::class,
            'subject_id' => $subscription->getKey(),
            'description' => $upgraded
                ? 'Nâng cấp gói dịch vụ qua thanh toán '.$payment->gateway.'.'
                : 'Kích hoạt gói dịch vụ qua thanh toán '.$payment->gateway.'.',
            'metadata_json' => [
                'payment_id' => $payment->getKey(),
                'order_id' => $payment->order_id,
                'gateway' => $payment->gateway,
                'plan_id' => $subscription->plan_id,
                'ends_at' => Carbon::parse($subscription->ends_at)->toDateString(),
            ],
        ]);
    }

    /**
     * Gửi thông báo cho chủ tổ chức.
     */
    protected function notifyOwner(Subscription $subscription, Payment $payment, bool $upgraded): void
    {
        $organization = $subscription->organization;

        if ($organization === null) {
            return;
        }

        $planName = $subscription->plan?->name ?? 'gói dịch vụ';
        $endsAt = Carbon::parse($subscription->ends_at)->format('d/m/Y');

        foreach ($this->recipientIds($organization) as $userId) {
            $this->notifications->notify(
                $organization,
                $userId,
                'subscription.activated',
                $upgraded ? 'Nâng cấp gói thành công' : 'Thanh toán thành công',
                $upgraded
                    ? sprintf('Gói dịch vụ đã được nâng cấp lên "%s" và có hiệu lực đến %s.', $planName, $endsAt)
                    : sprintf('Thanh toán thành công. Gói "%s" đã được kích hoạt, hiệu lực đến %s.', $planName, $endsAt),
                route('organization.subscription.index'),
                'info',
                [
                    'subscription_id' => $subscription->getKey(),
                    'payment_id' => $payment->getKey(),
                    'order_id' => $payment->order_id,
                ],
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

    /**
     * Phương thức thanh toán lưu trên hóa đơn.
     */
    protected function invoicePaymentMethod(string $gateway): string
    {
        return match ($gateway) {
            Payment::GATEWAY_MOMO => 'momo',
            Payment::GATEWAY_ZALOPAY => 'zalopay',
            Payment::GATEWAY_MANUAL => 'bank_transfer',
            default => 'other',
        };
    }
}
