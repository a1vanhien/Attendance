<?php

namespace App\Models;

use App\Models\Concerns\HasOrganizationQueries;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hạn mức vượt mà tổ chức đã mua thêm trên gói đang dùng.
 *
 * Hạng mục 3.1 của kế hoạch "Tích hợp thanh toán online & quản lý gói":
 * khi gói có `is_customizable = true`, tổ chức có thể mua thêm hạn mức cho
 * một tài nguyên (thành viên, phiên, lượt điểm danh, lượt nhận diện AI,
 * lượt đăng ký khuôn mặt, dung lượng lưu trữ).
 *
 * Hạn mức hiệu lực = hạn mức của gói + tổng các dòng override còn hiệu
 * lực cho tài nguyên đó.
 */
class SubscriptionQuotaOverride extends BaseModel
{
    use HasFactory;
    use HasOrganizationQueries;

    protected $fillable = [
        'organization_id',
        'subscription_id',
        'payment_id',
        'resource',
        'limit_value',
        'amount',
        'unit_price',
        'starts_at',
        'ends_at',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'limit_value' => 'integer',
            'amount' => 'integer',
            'unit_price' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
