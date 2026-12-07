<?php

namespace App\Models;

use App\Models\Concerns\HasOrganizationQueries;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Giao dịch thanh toán online.
 *
 * Vòng đời: `pending` → `processing` → `succeeded` | `failed` | `cancelled`.
 * Sau khi `succeeded`, giao dịch có thể chuyển `refunded` (hoàn tiền).
 *
 * `order_id` là mã đơn nội bộ dùng để đối soát với cổng thanh toán.
 */
class Payment extends BaseModel
{
    use HasFactory;
    use HasOrganizationQueries;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REFUNDED = 'refunded';

    /**
     * Cổng thanh toán.
     */
    public const GATEWAY_MOMO = 'momo';

    public const GATEWAY_ZALOPAY = 'zalopay';

    public const GATEWAY_MANUAL = 'manual';

    protected $fillable = [
        'organization_id',
        'subscription_id',
        'invoice_id',
        'plan_id',
        'gateway',
        'method',
        'order_id',
        'reference_code',
        'gateway_transaction_id',
        'amount',
        'currency',
        'status',
        'gateway_response',
        'paid_at',
        'expires_at',
        'redirect_url',
        'failure_reason',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'gateway_response' => 'array',
            'metadata_json' => 'array',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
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

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function isSucceeded(): bool
    {
        return $this->status === self::STATUS_SUCCEEDED;
    }

    public function isPending(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_PROCESSING], true);
    }

    /**
     * Nhãn tiếng Việt của cổng thanh toán.
     */
    public static function gatewayLabel(?string $gateway): string
    {
        return match ($gateway) {
            self::GATEWAY_MOMO => 'MoMo',
            self::GATEWAY_ZALOPAY => 'ZaloPay',
            self::GATEWAY_MANUAL => 'Thủ công',
            default => '—',
        };
    }

    /**
     * Nhãn tiếng Việt của trạng thái giao dịch.
     */
    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            self::STATUS_PENDING => 'Chờ thanh toán',
            self::STATUS_PROCESSING => 'Đang xử lý',
            self::STATUS_SUCCEEDED => 'Thành công',
            self::STATUS_FAILED => 'Thất bại',
            self::STATUS_CANCELLED => 'Đã huỷ',
            self::STATUS_REFUNDED => 'Đã hoàn tiền',
            default => '—',
        };
    }

    /**
     * Bootstrap CSS class cho badge trạng thái.
     */
    public static function statusTone(?string $status): string
    {
        return match ($status) {
            self::STATUS_SUCCEEDED => 'success',
            self::STATUS_PROCESSING => 'info',
            self::STATUS_PENDING => 'warning',
            self::STATUS_FAILED, self::STATUS_CANCELLED => 'danger',
            self::STATUS_REFUNDED => 'secondary',
            default => 'secondary',
        };
    }
}
