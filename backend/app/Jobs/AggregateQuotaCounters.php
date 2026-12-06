<?php

namespace App\Jobs;

use App\Models\Organization;
use App\Models\SubscriptionUsage;
use App\Services\Subscription\QuotaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Tổng hợp bộ đếm hạn mức (GĐ5 — hạng mục 5.8).
 *
 * Chiến lược:
 * - Mỗi lần ghi nhận sự kiện (điểm danh, nhận diện AI...) tăng bộ đếm
 * **trong Redis** (nhanh, không chặn request).
 * - Job này chạy định kỳ (mỗi 5 phút) để đổ bộ đếm từ Redis về DB.
 * - Redis là nguồn "nóng"; DB là nguồn chuẩn để báo cáo & khởi tạo lại.
*/
class AggregateQuotaCounters implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * Số giây tối đa job được chạy.
    */
    public int $timeout = 120;

    /**
     * Số lần thử lại tối đa.
    */
    public int $tries = 3;

    /**
     * TTL của bộ đếm Redis (giây) — đủ lâu để job kịp đổ về DB.
    */
    public const REDIS_TTL = 3600;

    public function handle(QuotaService $quotas): void
    {
        $period = now();

        Organization::query()
            ->where('status', Organization::STATUS_ACTIVE)
            ->each(function (Organization $organization) use ($quotas, $period): void {
                $this->flushOrganization($organization, $quotas, $period);
            });
    }

    /**
     * Đổ bộ đếm của một tổ chức từ Redis về DB.
    */
    protected function flushOrganization(Organization $organization, QuotaService $quotas, $period): void
    {
        $subscription = $quotas->currentSubscription($organization);

        if ($subscription === null) {
            return;
        }

        $counters = [
            'members' => 'members_count',
            'sessions' => 'sessions_count',
            'attempts' => 'attempts_count',
            'ai_recognitions' => 'ai_recognitions_count',
            'face_enrollments' => 'face_enrollments_count',
        ];

        $updates = [];

        foreach ($counters as $resource => $column) {
            $delta = $this->takeDelta($organization, $resource);

            if ($delta > 0) {
                $updates[$column] = $delta;
            }
        }

        if ($updates === []) {
            return;
        }

        DB::transaction(function () use ($subscription, $organization, $period, $updates): void {
            $usage = SubscriptionUsage::withoutGlobalScopes()->firstOrCreate([
                'subscription_id' => $subscription->getKey(),
                'period_year' => $period->year,
                'period_month' => $period->month,
            ], [
                'organization_id' => $organization->getKey(),
            ]);

            foreach ($updates as $column => $delta) {
                SubscriptionUsage::withoutGlobalScopes()
                    ->whereKey($usage->getKey())
                    ->update([$column => DB::raw("{$column} + {$delta}")]);
            }
        });
    }

    /**
     * Lấy & xoá giá trị tích luỹ trong Redis cho một tài nguyên.
    */
    protected function takeDelta(Organization $organization, string $resource): int
    {
        $key = $this->counterKey($organization, $resource);

        $value = Cache::get($key);

        if ($value === null) {
            return 0;
        }

        // Xoá giá trị cũ trước khi cộng — nếu job chạy lại sẽ không cộng trùng.
        Cache::forget($key);

        return max(0, (int) $value);
    }

    /**
     * Khoá Redis của bộ đếm.
    */
    public static function counterKey(Organization $organization, string $resource): string
    {
        return sprintf(
            'quota:counter:%d:%s:%s',
            $organization->getKey(),
            $resource,
            now()->format('Y-m'),
        );
    }

    /**
     * Tăng bộ đếm trong Redis (gọi từ các service nghiệp vụ).
    */
    public static function bump(Organization $organization, string $resource, int $amount = 1): void
    {
        if ($amount <= 0) {
            return;
        }

        $key = self::counterKey($organization, $resource);

        try {
            $current = (int) Cache::get($key, 0);

            Cache::put($key, $current + $amount, self::REDIS_TTL);
        } catch (\Throwable $e) {
            // Redis không khả dụng -> bỏ qua, bộ đếm DB vẫn được cập nhật
            // bởi luồng trực tiếp trong QuotaService.
            Log::warning('Không thể tăng bộ đếm quota trong Redis.', [
                'organization_id' => $organization->getKey(),
                'resource' => $resource,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Đọc giá trị bộ đếm hiện tại trong Redis (không xoá).
    */
    public static function peek(Organization $organization, string $resource): int
    {
        return (int) Cache::get(self::counterKey($organization, $resource), 0);
    }

    /**
     * Ghi đè bộ đếm Redis (dùng khi khởi tạo hoặc sửa thủ công).
    */
    public static function set(Organization $organization, string $resource, int $value): void
    {
        Cache::put(self::counterKey($organization, $resource), $value, self::REDIS_TTL);
    }
}
