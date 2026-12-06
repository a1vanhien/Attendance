<?php

namespace App\Services\Subscription;

use App\Models\Organization;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionQuotaOverride;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cho phép tổ chức mua thêm hạn mức vượt trên gói đang dùng.
 *
 * Hạng mục 3.1 của kế hoạch "Tích hợp thanh toán online & quản lý gói":
 * gói có `is_customizable = true` thì tổ chức có thể mua thêm hạn mức cho
 * một tài nguyên (thành viên, phiên điểm danh, lượt điểm danh, lượt nhận
 * diện AI, lượt đăng ký khuôn mặt, dung lượng lưu trữ).
 *
 * Đơn vị & đơn giá mặc định cho từng tài nguyên:
 * - `members`        : 1 thành viên
 * - `sessions`       : 1 phiên điểm danh
 * - `attempts`       : 1 lượt điểm danh
 * - `ai_recognitions`: 1 lượt nhận diện AI
 * - `face_enrollments`: 1 lượt đăng ký khuôn mặt
 * - `storage`        : 1 MB dung lượng
 */
class QuotaUpgradeService
{
    /**
     * Tài nguyên có thể mua thêm.
     *
     * @var array<string, array{label: string, unit: string, min: int}>
     */
    public const RESOURCES = [
        'members' => ['label' => 'Thành viên', 'unit' => 'thành viên', 'min' => 1],
        'sessions' => ['label' => 'Phiên điểm danh', 'unit' => 'phiên', 'min' => 1],
        'attempts' => ['label' => 'Lượt điểm danh', 'unit' => 'lượt', 'min' => 1],
        'ai_recognitions' => ['label' => 'Lượt nhận diện AI', 'unit' => 'lượt', 'min' => 1],
        'face_enrollments' => ['label' => 'Lượt đăng ký khuôn mặt', 'unit' => 'lượt', 'min' => 1],
        'storage' => ['label' => 'Dung lượng lưu trữ', 'unit' => 'MB', 'min' => 10],
    ];

    /**
     * Đơn giá mặc định (VND) cho mỗi đơn vị của tài nguyên.
     *
     * @var array<string, float>
     */
    public const UNIT_PRICES = [
        'members' => 50_000.0,
        'sessions' => 20_000.0,
        'attempts' => 500.0,
        'ai_recognitions' => 1_000.0,
        'face_enrollments' => 5_000.0,
        'storage' => 2_000.0,
    ];

    /**
     * Gói hiện tại có cho phép tổ chức mua thêm hạn mức không?
     */
    public function isCustomizable(Organization $organization): bool
    {
        $plan = $organization->subscriptions()
            ->where('status', Subscription::STATUS_ACTIVE)
            ->whereDate('ends_at', '>=', now()->toDateString())
            ->orderByDesc('ends_at')
            ->first()
            ?->plan;

        return (bool) ($plan?->is_customizable ?? false);
    }

    /**
     * Danh sách tài nguyên mà tổ chức được phép mua thêm.
     *
     * @return array<string, array{label: string, unit: string, min: int, unit_price: float}>
     */
    public function availableResources(Organization $organization): array
    {
        if (! $this->isCustomizable($organization)) {
            return [];
        }

        $resources = [];

        foreach (self::RESOURCES as $key => $meta) {
            $resources[$key] = $meta + ['unit_price' => self::UNIT_PRICES[$key] ?? 0.0];
        }

        return $resources;
    }

    /**
     * Nhãn đơn vị của một tài nguyên ("thành viên", "MB"...).
     */
    public function unitLabel(string $resource): string
    {
        return self::RESOURCES[$resource]['unit'] ?? 'đơn vị';
    }

    /**
     * Tính số tiền khi mua thêm hạn mức.
     *
     * @throws ValidationException
     */
    public function price(Organization $organization, string $resource, int $amount): float
    {
        $resources = $this->availableResources($organization);

        if (! isset($resources[$resource])) {
            throw ValidationException::withMessages([
                'resource' => 'Gói dịch vụ hiện tại không cho phép mua thêm hạn mức này.',
            ]);
        }

        if ($amount < $resources[$resource]['min']) {
            throw ValidationException::withMessages([
                'amount' => 'Số lượng mua tối thiểu là '.$resources[$resource]['min'].' '.$resources[$resource]['unit'].'.',
            ]);
        }

        return round($resources[$resource]['unit_price'] * $amount, 2);
    }

    /**
     * Ghi nhận hạn mức vượt sau khi thanh toán thành công.
     */
    public function grant(
        Organization $organization,
        Subscription $subscription,
        string $resource,
        int $amount,
        ?Payment $payment = null,
        ?int $durationDays = null,
    ): SubscriptionQuotaOverride {
        $unitPrice = self::UNIT_PRICES[$resource] ?? 0.0;

        $startsAt = now();
        $endsAt = $durationDays !== null && $durationDays > 0
            ? now()->copy()->addDays($durationDays)
            : null;

        return DB::transaction(function () use ($organization, $subscription, $resource, $amount, $payment, $unitPrice, $startsAt, $endsAt): SubscriptionQuotaOverride {
            return SubscriptionQuotaOverride::query()->create([
                'organization_id' => $organization->getKey(),
                'subscription_id' => $subscription->getKey(),
                'payment_id' => $payment?->getKey(),
                'resource' => $resource,
                'amount' => $amount,
                'unit_price' => $unitPrice,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'note' => 'Mua thêm '.$amount.' '.($resource === 'storage' ? 'MB' : 'đơn vị').'.',
            ]);
        });
    }
}
