<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Gói dịch vụ của nền tảng.
 *
 * Mọi thông số đều có thể tùy chỉnh:
 * - `price` / `currency` / `billing_period` / `duration_days` — giá & kỳ hạn.
 * - `max_members` — số thành viên tối đa.
 * - `max_sessions_per_month` — số phiên điểm danh / tháng.
 * - `max_attempts_per_month` — số lượt điểm danh / tháng.
 * - `max_ai_recognitions_per_month` — số phiên điểm danh bằng khuôn mặt / tháng.
 * - `max_face_enrollments_per_month` — số lượt đăng ký khuôn mặt / tháng.
 * - `max_storage_mb` — dung lượng lưu trữ (tuỳ chọn).
 * - `trial_days` — số ngày dùng thử.
 * - `allowed_gateways` — cổng thanh toán được phép (null = tất cả).
 * - `is_customizable` — cho phép tổ chức tự tăng hạn mức vượt gói.
 *
 * NULL trên các cột hạn mức = KHÔNG giới hạn.
 */
class Plan extends BaseModel
{
    use HasFactory;
    use SoftDeletes;

    /**
     * Chu kỳ tính tiền.
     */
    public const BILLING_MONTHLY = 'monthly';

    public const BILLING_QUARTERLY = 'quarterly';

    public const BILLING_YEARLY = 'yearly';

    public const BILLING_LIFETIME = 'lifetime';

    protected $fillable = [
        'code',
        'name',
        'description',
        'price',
        'currency',
        'billing_period',
        'duration_days',
        'max_members',
        'max_sessions_per_month',
        'max_attempts_per_month',
        'max_ai_recognitions_per_month',
        'max_face_enrollments_per_month',
        'max_storage_mb',
        'features_json',
        'is_active',
        'is_customizable',
        'allowed_gateways',
        'sort_order',
        'trial_days',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'features_json' => 'array',
            'allowed_gateways' => 'array',
            'is_active' => 'boolean',
            'is_customizable' => 'boolean',
            'duration_days' => 'integer',
            'max_members' => 'integer',
            'max_sessions_per_month' => 'integer',
            'max_attempts_per_month' => 'integer',
            'max_ai_recognitions_per_month' => 'integer',
            'max_face_enrollments_per_month' => 'integer',
            'max_storage_mb' => 'integer',
            'sort_order' => 'integer',
            'trial_days' => 'integer',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Gói còn hiệu lực & đang được bán.
     */
    public function scopeSellable(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Số tổ chức đang dùng gói này (dùng cho cảnh báo trước khi xoá).
     */
    public function activeSubscriptionCount(): int
    {
        return $this->subscriptions()
            ->where('status', Subscription::STATUS_ACTIVE)
            ->count();
    }

    /**
     * Nhãn chu kỳ tính tiền.
     */
    public static function billingPeriodLabel(?string $period): string
    {
        return match ($period) {
            self::BILLING_MONTHLY => 'Tháng',
            self::BILLING_QUARTERLY => 'Quý',
            self::BILLING_YEARLY => 'Năm',
            self::BILLING_LIFETIME => 'Vĩnh viễn',
            default => '—',
        };
    }

    /**
     * Cổng thanh toán được phép cho gói này (null = tất cả).
     *
     * @return array<int, string>
     */
    public function gatewayList(): array
    {
        if (! is_array($this->allowed_gateways) || $this->allowed_gateways === []) {
            return [];
        }

        return array_values(array_map('strval', $this->allowed_gateways));
    }
}
