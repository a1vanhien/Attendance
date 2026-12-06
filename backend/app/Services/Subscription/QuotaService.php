<?php

namespace App\Services\Subscription;

use App\Exceptions\QuotaExceededException;
use App\Jobs\AggregateQuotaCounters;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\SubscriptionQuotaOverride;
use App\Models\SubscriptionUsage;
use Illuminate\Support\Facades\DB;

/**
 * Kiểm tra hạn mức sử dụng theo gói dịch vụ.
*/
class QuotaService
{
    /**
     * @var array<string, string> tài nguyên -> cột bộ đếm tương ứng
    */
    protected const COUNTERS = [
        'members' => 'members_count',
        'sessions' => 'sessions_count',
        'attempts' => 'attempts_count',
        'ai_recognitions' => 'ai_recognitions_count',
        'face_enrollments' => 'face_enrollments_count',
    ];

    /**
     * @var array<string, string> tài nguyên -> cột hạn mức trong plans
     */
    protected const LIMITS = [
        'members' => 'max_members',
        'sessions' => 'max_sessions_per_month',
        'attempts' => 'max_attempts_per_month',
        'ai_recognitions' => 'max_ai_recognitions_per_month',
        'face_enrollments' => 'max_face_enrollments_per_month',
    ];

    /**
     * Danh sách tài nguyên có hạn mức.
     *
     * @return array<string, string> tài nguyên -> cột hạn mức trong `plans`
    */
    public static function resources(): array
    {
        return self::LIMITS;
    }

    /**
     * Cột bộ đếm tương ứng với một tài nguyên.
    */
    public static function counterColumn(string $resource): string
    {
        return self::COUNTERS[$resource] ?? 'attempts_count';
    }

    /**
     * Hạn mức của một tài nguyên theo gói hiện tại (null = không giới hạn).
     *
     * Hạn mức = hạn mức của gói + tổng các hạn mức vượt mà tổ chức đã mua
     * thêm (xem `SubscriptionQuotaOverride`).
     */
    public function limitFor(Organization $organization, string $resource): ?int
    {
        $limitColumn = self::LIMITS[$resource] ?? null;

        if ($limitColumn === null) {
            return null;
        }

        $planLimit = $this->currentSubscription($organization)?->plan?->{$limitColumn};

        $base = $planLimit === null ? null : (int) $planLimit;

        $extra = $this->overrideTotal($organization, $resource);

        if ($extra <= 0) {
            return $base;
        }

        return $base === null ? null : $base + $extra;
    }

    /**
     * Tổng hạn mức vượt đang hiệu lực của tổ chức cho một tài nguyên.
     *
     * Dòng override có `limit_value` (hạn mức tuyệt đối) thì lấy giá trị
     * đó; dòng chỉ có `amount` (số lượng mua thêm) thì cộng dồn.
     */
    public function overrideTotal(Organization $organization, string $resource): int
    {
        $rows = SubscriptionQuotaOverride::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organization->getKey())
            ->where('resource', $resource)
            ->where(function ($query): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function ($query): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', now());
            })
            ->get(['limit_value', 'amount']);

        $total = 0;

        foreach ($rows as $row) {
            if ($row->limit_value !== null) {
                $total = max($total, (int) $row->limit_value);
            } else {
                $total += (int) $row->amount;
            }
        }

        return $total;
    }

    public function currentSubscription(Organization $organization): ?Subscription
    {
        $subscription = $organization->subscriptions()
            ->where('status', Subscription::STATUS_ACTIVE)
            ->whereDate('ends_at', '>=', now()->toDateString())
            ->orderByDesc('ends_at')
            ->first();

        return $subscription instanceof Subscription ? $subscription : null;
    }

    public function currentUsage(Organization $organization): ?SubscriptionUsage
    {
        $subscription = $this->currentSubscription($organization);

        if ($subscription === null) {
            return null;
        }

        return SubscriptionUsage::withoutGlobalScopes()
            ->where('subscription_id', $subscription->getKey())
            ->where('period_year', now()->year)
            ->where('period_month', now()->month)
            ->first();
    }

    /**
     * Đảm bảo tổ chức chưa vượt hạn mức của tài nguyên được yêu cầu.
     *
     * @throws QuotaExceededException
    */
    public function assertWithinQuota(Organization $organization, string $resource): void
    {
        $subscription = $this->currentSubscription($organization);

        if ($subscription === null) {
            throw new QuotaExceededException('Tổ chức không có gói dịch vụ đang hoạt động.', [
                'resource' => $resource,
            ]);
        }

        $limitColumn = self::LIMITS[$resource] ?? null;

        if ($limitColumn === null) {
            return;
        }

        $limit = $this->limitFor($organization, $resource);

        if ($limit === null) {
            return; // Không giới hạn
        }

        $counter = self::COUNTERS[$resource] ?? null;

        if ($counter === null) {
            return;
        }

        $usage = $this->currentUsage($organization);
        $used = (int) ($usage?->{$counter} ?? 0);

        if ($used >= (int) $limit) {
            throw new QuotaExceededException(
                'Đã vượt hạn mức của gói dịch vụ. Vui lòng liên hệ quản trị viên nền tảng.',
                ['resource' => $resource, 'used' => $used, 'limit' => (int) $limit]
            );
        }
    }

    /**
     * Kiểm tra tài nguyên đã vượt hạn mức hay chưa.
     *
     * Khác với `assertWithinQuota()`, hàm này **không ném exception** và
     * **không coi việc thiếu gói dịch vụ là vượt hạn mức** — trường hợp đó
     * do `assertWithinQuota()` xử lý. Hàm dùng cho các luồng đã có kiểm tra
     * gói riêng (ví dụ nhận diện AI), nơi tổ chức chưa đăng ký gói vẫn được
     * dùng thử.
    */
    public function exceedsLimit(Organization $organization, string $resource): bool
    {
        $subscription = $this->currentSubscription($organization);

        if ($subscription === null) {
            return false;
        }

        $limitColumn = self::LIMITS[$resource] ?? null;

        if ($limitColumn === null) {
            return false;
        }

        $limit = $this->limitFor($organization, $resource);

        if ($limit === null || (int) $limit <= 0) {
            return false; // Không giới hạn
        }

        $counter = self::COUNTERS[$resource] ?? null;

        if ($counter === null) {
            return false;
        }

        $used = (int) ($this->currentUsage($organization)?->{$counter} ?? 0);

        return $used >= (int) $limit;
    }

    /**
     * Tăng bộ đếm hiện tối (atomic) trong transaction của thao tác nghiệp vụ.
     *
     * GĐ5 (5.8): bộ đếm được ghi **nóng** trong Redis (không chặn request)
     * và định kỳ đổ về DB bởi job `AggregateQuotaCounters`. Bộ đếm DB vẫn
     * được cập nhật tức thời để hạn mức luôn chính xác khi kiểm tra.
    */
    public function increment(Organization $organization, string $resource, int $amount = 1): void
    {
        $subscription = $this->currentSubscription($organization);

        if ($subscription === null) {
            return;
        }

        $counter = self::COUNTERS[$resource] ?? null;

        if ($counter === null) {
            return;
        }

        $now = now();

        // Bảo đảm dòng usage tồn tại trước, sau đó cộng bằng biểu thức
        // raw để thao tác là **atomic** (tránh đọc–ghi–ghi gây mất cập nhật).
        $usage = SubscriptionUsage::withoutGlobalScopes()->firstOrCreate(
            [
                'subscription_id' => $subscription->getKey(),
                'period_year' => $now->year,
                'period_month' => $now->month,
            ],
            [
                'organization_id' => $organization->getKey(),
                $counter => 0,
            ]
        );

        SubscriptionUsage::withoutGlobalScopes()
            ->whereKey($usage->getKey())
            ->update([$counter => DB::raw("{$counter} + {$amount}")]);

        // Bộ đếm nóng trong Redis cho pipeline tổng hợp định kỳ.
        AggregateQuotaCounters::bump($organization, $resource, $amount);
    }
}
