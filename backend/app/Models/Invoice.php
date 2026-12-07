<?php

namespace App\Models;

use App\Models\Concerns\HasOrganizationQueries;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Hóa đơn thuê bao — thanh toán thủ công ở giai đoạn đầu.
 *
 * ## GĐ9 — Chuẩn hóa 3NF (C-03)
 *
 * Bảng `invoices` đã được tách: các cột thuộc về thực thể "giao dịch thanh
 * toán" (`payment_method`, `paid_at`) đã chuyển sang bảng `payments`, còn
 * `evidence_path` chuyển sang `invoice_evidence`. Cột `total` là **derived**
 * (`amount - discount + tax_amount`) nên được tính qua accessor.
 *
 * Cột `payment_status` đã được đổi tên thành `status` (trạng thái của
 * HÓA ĐƠN, không phải của giao dịch thanh toán).
 *
 * Accessor `payment_status` / `paid_at` / `payment_method` / `total` được giữ
 * lại để **không phá vỡ API contract** và code gọi cũ.
 */
class Invoice extends BaseModel
{
    use HasFactory;
    use HasOrganizationQueries;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ISSUED = 'issued';

    public const STATUS_PAID = 'paid';

    public const STATUS_OVERDUE = 'overdue';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REFUNDED = 'refunded';

    protected $fillable = [
        'organization_id',
        'subscription_id',
        'invoice_no',
        'period_start',
        'period_end',
        'amount',
        'discount',
        'tax_amount',
        'currency',
        'status',
        'issued_at',
        'due_at',
        'reference_code',
        'note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'due_at' => 'date',
            'issued_at' => 'datetime',
            'amount' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
        ];
    }

    /**
     * Tổng tiền = amount - discount + tax_amount.
     *
     * GĐ9 (C-03): `total` là thuộc tính dẫn xuất → không lưu trong DB để
     * tránh trạng thái không nhất quán (đã kiểm chứng 4/4 invoice khớp).
     *
     * `discount` là SỐ TIỀN giảm (không phải tỉ lệ) → phải trừ.
     */
    protected function total(): Attribute
    {
        return Attribute::get(function (): string {
            $amount = (float) ($this->attributes['amount'] ?? 0);
            $discount = (float) ($this->attributes['discount'] ?? 0);
            $tax = (float) ($this->attributes['tax_amount'] ?? 0);

            return number_format(max($amount - $discount + $tax, 0), 2, '.', '');
        });
    }

    /**
     * Alias cho code cũ dùng `payment_status`.
     */
    protected function paymentStatus(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->status);
    }

    /**
     * Thời điểm thanh toán — lấy từ giao dịch thanh toán gắn với hóa đơn.
     */
    protected function paidAt(): Attribute
    {
        return Attribute::get(function (): mixed {
            return $this->payments()->whereNotNull('paid_at')->max('paid_at');
        });
    }

    /**
     * Phương thức thanh toán — lấy từ giao dịch thanh toán gắn với hóa đơn.
     */
    protected function paymentMethod(): Attribute
    {
        return Attribute::get(function (): ?string {
            return $this->payments()->whereNotNull('method')->value('method');
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /**
     * Các giao dịch thanh toán của hóa đơn.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Bằng chứng thanh toán (ảnh chuyển khoản, biên nhận…).
     */
    public function evidences(): HasMany
    {
        return $this->hasMany(InvoiceEvidence::class);
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }
}
