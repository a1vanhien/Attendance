<?php

namespace App\Services\Subscription;

use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionUsage;
use App\Models\User;
use App\Jobs\AggregateQuotaCounters;
use App\Notifications\SubscriptionExpiryNotification;
use App\Services\Notification\NotificationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Vòng đời thuê bao & hạn mức (GĐ8 — hạng mục 8.3 & 8.4).
 *
 * Trách nhiệm:
 * - Cảnh báo trước khi hết hạn (7 / 3 / 1 ngày) qua email + thông báo trong ứng dụng.
 * - Tự khoá tổ chức khi gói hết hạn (sau thời gian gia hạn ân hạn).
 * - Báo cáo mức sử dụng so với hạn mức để hiển thị cảnh báo sớm.
 *
 * Việc cảnh báo được đánh dấu đã gửi bằng `ActivityLog` với action
 * `subscription.expiry_warning` để job chạy lại không gửi trùng.
*/
class SubscriptionLifecycleService
{
    /**
     * Action ghi trong `activity_logs` khi đã gửi cảnh báo.
    */
    public const WARNING_ACTIVITY = 'subscription.expiry_warning';

    public function __construct(
        protected QuotaService $quotas,
        protected NotificationService $notifications,
    ) {}

    /**
     * Xử lý toàn bộ thuê bao đang hoạt động: cảnh báo & khoá.
     *
     * @return array{warnings: int, locked: int}
    */
    public function processAll(): array
    {
        $warnings = 0;
        $locked = 0;

        Subscription::query()
            ->acrossOrganizations()
            ->where('status', Subscription::STATUS_ACTIVE)
            ->each(function (Subscription $subscription) use (&$warnings, &$locked): void {
                $organization = $subscription->organization;

                if ($organization === null) {
                    return;
                }

                $warnings += $this->maybeWarn($subscription, $organization);
                $locked += $this->maybeLock($subscription, $organization);
            });

        return ['warnings' => $warnings, 'locked' => $locked];
    }

    /**
     * Gửi cảnh báo hết hạn nếu còn đúng mốc 7 / 3 / 1 ngày.
     *
     * @return int 1 nếu đã gửi cảnh báo, 0 nếu không
    */
    public function maybeWarn(Subscription $subscription, Organization $organization): int
    {
        $daysLeft = $subscription->daysUntilExpiry();

        if ($daysLeft < 0) {
            return 0;
        }

        $thresholds = config('subscription.expiry_warning_days', [7, 3, 1]);

        if (! in_array($daysLeft, $thresholds, true)) {
            return 0;
        }

        if ($this->alreadyWarned($subscription, $daysLeft)) {
            return 0;
        }

        $this->dispatchWarning($subscription, $organization, $daysLeft);

        return 1;
    }

    /**
     * Khoá tổ chức khi thuê bao đã hết hạn quá thời gian ân hạn.
     *
     * @return int 1 nếu đã khoá, 0 nếu không
    */
    public function maybeLock(Subscription $subscription, Organization $organization): int
    {
        $graceDays = (int) config('subscription.grace_period_days', 0);

        $expiredAt = Carbon::parse($subscription->ends_at)->endOfDay()->addDays($graceDays);

        if (now()->lt($expiredAt)) {
            return 0;
        }

        if ($organization->status === Organization::STATUS_EXPIRED) {
            return 0;
        }

        $organization->forceFill(['status' => Organization::STATUS_EXPIRED])->save();

        $subscription->update(['status' => Subscription::STATUS_EXPIRED]);

        $this->notifyOwner(
            $organization,
            'subscription.expired',
            'Gói dịch vụ đã hết hạn',
            'Gói dịch vụ của tổ chức đã hết hạn ngày '
                .Carbon::parse($subscription->ends_at)->format('d/m/Y')
                .'. Tổ chức đã bị tạm khoá. Vui lòng liên hệ quản trị viên nền tảng để gia hạn.',
            'critical',
            $subscription
        );

        // Kênh email cho người quản trị.
        foreach ($this->recipientIds($organization) as $userId) {
            $this->sendEmail($subscription, $userId, 0, true);
        }

        Log::info('Tổ chức bị khoá do hết hạn thuê bao.', [
            'organization_id' => $organization->getKey(),
            'subscription_id' => $subscription->getKey(),
        ]);

        return 1;
    }

    /**
     * Tình trạng hạn mức của tổ chức so với gói hiện tại.
     *
     * @return array<string, array{used: int, limit: int|null, ratio: float|null, exceeded: bool}>
    */
    public function usageStatus(Organization $organization): array
    {
        $subscription = $this->quotas->currentSubscription($organization);
        $usage = $this->quotas->currentUsage($organization);

        $status = [];

        foreach (QuotaService::resources() as $resource => $limitColumn) {
            $counter = QuotaService::counterColumn($resource);
            $limit = $subscription?->plan?->{$limitColumn};
            $used = (int) ($usage?->{$counter} ?? 0);

            $ratio = ($limit === null || $limit <= 0) ? null : round($used / (int) $limit, 4);

            $status[$resource] = [
                'used' => $used,
                'limit' => $limit === null ? null : (int) $limit,
                'ratio' => $ratio,
                'exceeded' => $limit !== null && $used >= (int) $limit,
            ];
        }

        return $status;
    }

    /**
     * Gia hạn thuê bao thêm một kỳ — dùng bởi luồng thanh toán thủ công.
     */
    public function renew(Subscription $subscription, int $durationDays): Subscription
    {
        $start = $subscription->ends_at !== null && $subscription->ends_at->isFuture()
            ? $subscription->ends_at->copy()
            : now();

        $subscription->update([
            'status' => Subscription::STATUS_ACTIVE,
            'starts_at' => $subscription->starts_at ?? $start->toDateString(),
            'ends_at' => $start->copy()->addDays($durationDays)->toDateString(),
        ]);

        return $subscription->fresh();
    }

    /**
     * Nâng cấp / đổi gói của một thuê bao.
     *
     * - Đổi `plan_id` sang gói mới.
     * - Kéo dài `ends_at` từ ngày hết hạn hiện tại (nếu còn hiệu lực), kéo
     *   dài theo `duration_days` của gói mới.
     * - Đặt lại bộ đếm hạn mức của kỳ hiện tại — bộ đếm của gói cũ không
     *   còn ý nghĩa khi đã đổi gói (nếu không, tổ chức bị "vượt hạn mức" oan).
     * - Ghi `ActivityLog`.
     */
    public function upgrade(Subscription $subscription, Plan $newPlan): Subscription
    {
        return DB::transaction(function () use ($subscription, $newPlan): Subscription {
            $previousPlan = $subscription->plan;
            $durationDays = (int) $newPlan->duration_days;

            // Kéo dài từ ngày hết hạn hiện tại nếu thuê bao còn hiệu lực,
            // nếu không thì tính từ hôm nay.
            $base = $subscription->ends_at !== null && $subscription->ends_at->isFuture()
                ? $subscription->ends_at->copy()
                : now();

            $subscription->update([
                'plan_id' => $newPlan->getKey(),
                'status' => Subscription::STATUS_ACTIVE,
                'starts_at' => $subscription->starts_at ?? $base->toDateString(),
                'ends_at' => $base->copy()->addDays($durationDays)->toDateString(),
            ]);

            $subscription = $subscription->fresh();

            $this->resetCurrentPeriodUsage($subscription);

            ActivityLog::query()->create([
                'organization_id' => $subscription->organization_id,
                'actor_type' => 'system',
                'action' => SubscriptionActivationService::UPGRADE_ACTIVITY,
                'subject_type' => Subscription::class,
                'subject_id' => $subscription->getKey(),
                'description' => sprintf(
                    'Nâng cấp gói "%s" → "%s", hiệu lực đến %s.',
                    $previousPlan?->name ?? '—',
                    $newPlan->name,
                    Carbon::parse($subscription->ends_at)->format('d/m/Y'),
                ),
                'metadata_json' => [
                    'subscription_id' => $subscription->getKey(),
                    'from_plan_id' => $previousPlan?->getKey(),
                    'to_plan_id' => $newPlan->getKey(),
                    'ends_at' => Carbon::parse($subscription->ends_at)->toDateString(),
                ],
            ]);

            return $subscription;
        });
    }

    /**
     * Đặt lại bộ đếm hạn mức của kỳ hiện tại (tháng hiện tại).
     *
     * Bộ đếm Redis là nguồn "nóng" được `AggregateQuotaCounters` đổ về DB
     * định kỳ — nếu không xoá, số liệu cũ của gói trước sẽ được cộng lại
     * và làm hạn mức của gói mới bị vượt oan.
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

        $organization = $subscription->organization;

        if ($organization === null) {
            return;
        }

        try {
            foreach (QuotaService::resources() as $resource => $limitColumn) {
                AggregateQuotaCounters::set($organization, $resource, 0);
            }
        } catch (\Throwable $e) {
            // Cache là tuỳ chọn — không được làm hỏng luồng nâng cấp.
            Log::warning('Không đặt lại được cache hạn mức.', [
                'organization_id' => $subscription->organization_id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Đánh dấu cảnh báo đã gửi để không gửi trùng.
    */
    protected function alreadyWarned(Subscription $subscription, int $daysLeft): bool
    {
        return DB::table('activity_logs')
            ->where('organization_id', $subscription->organization_id)
            ->where('action', self::WARNING_ACTIVITY)
            ->where('metadata_json', 'like', '%"days_left":'.$daysLeft.'%')
            ->exists();
    }

    /**
     * Gửi cảnh báo cho quản trị viên của tổ chức.
    */
    protected function dispatchWarning(Subscription $subscription, Organization $organization, int $daysLeft): void
    {
        $planName = $subscription->plan?->name ?? 'gói dịch vụ';

        $recipients = $this->recipientIds($organization);

        foreach ($recipients as $userId) {
            $this->notifications->notify(
                $organization,
                $userId,
                'subscription.expiring',
                'Gói dịch vụ sắp hết hạn',
                sprintf(
                    'Gói "%s" của tổ chức sẽ hết hạn sau %d ngày (ngày %s). Vui lòng gia hạn để không bị gián đoạn dịch vụ.',
                    $planName,
                    $daysLeft,
                    Carbon::parse($subscription->ends_at)->format('d/m/Y')
                ),
                null,
                $daysLeft <= 1 ? 'critical' : 'warning',
                [
                    'subscription_id' => $subscription->getKey(),
                    'days_left' => $daysLeft,
                ]
            );

            // Kênh email — bổ sung cho thông báo trong ứng dụng.
            $this->sendEmail($subscription, $userId, $daysLeft, false);
        }

        DB::table('activity_logs')->insert([
            'organization_id' => $organization->getKey(),
            'actor_type' => 'system',
            'action' => self::WARNING_ACTIVITY,
            'description' => 'Cảnh báo hết hạn thuê bao còn '.$daysLeft.' ngày.',
            'metadata_json' => json_encode([
                'days_left' => $daysLeft,
                'subscription_id' => $subscription->getKey(),
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }

    /**
     * Gửi email cảnh báo hết hạn (không chặn luồng chính nếu gửi lỗi).
    */
    protected function sendEmail(
        Subscription $subscription,
        int $userId,
        int $daysLeft,
        bool $expired,
    ): void {
        $user = User::query()->find($userId);

        if ($user === null || $user->email === null || $user->email === '') {
            return;
        }

        try {
            $user->notify(new SubscriptionExpiryNotification($subscription, $daysLeft, $expired));
        } catch (\Throwable $e) {
            // Gửi email thất bại không được làm hỏng job cảnh báo.
            Log::warning('Không gửi được email cảnh báo hết hạn thuê bao.', [
                'user_id' => $userId,
                'subscription_id' => $subscription->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Gửi thông báo cho quản trị viên của tổ chức.
     *
     * Ưu tiên: chủ tổ chức → thành viên có vai trò `org-owner` →
     * tất cả thành viên của tổ chức (trường hợp tổ chức chưa có quản trị viên).
    */
    protected function notifyOwner(
        Organization $organization,
        string $type,
        string $title,
        string $body,
        string $severity,
        ?Subscription $subscription = null,
    ): void {
        foreach ($this->recipientIds($organization) as $userId) {
            $this->notifications->notify(
                $organization,
                $userId,
                $type,
                $title,
                $body,
                null,
                $severity,
                ['subscription_id' => $subscription?->getKey()]
            );
        }
    }

    /**
     * Danh sách user id nhận được thông báo quản trị.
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
