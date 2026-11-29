<?php

namespace App\Models;

use App\Models\Concerns\HasOrganizationQueries;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Hóa đơn thuê bao — thanh toán thủ công ở giai đoạn đầu.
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
        'total',
        'currency',
        'payment_method',
        'payment_status',
        'paid_at',
        'issued_at',
        'due_at',
        'reference_code',
        'evidence_path',
        'note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'due_at' => 'date',
            'paid_at' => 'datetime',
            'issued_at' => 'datetime',
            'amount' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total' => 'decimal:2',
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

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function isPaid(): bool
    {
        return $this->payment_status === self::STATUS_PAID;
    }
}
