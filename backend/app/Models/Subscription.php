<?php

namespace App\Models;

use App\Models\Concerns\HasOrganizationQueries;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Thuê bao của một tổ chức theo một gói dịch vụ.
*/
class Subscription extends BaseModel
{
    use HasFactory;
    use HasOrganizationQueries;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_SUSPENDED = 'suspended';

    /**
     * Thuê bao do tổ chức tự xin.
    */
    public const SOURCE_ORGANIZATION = 'organization';

    /**
     * Thuê bao do Super Admin gán tay.
    */
    public const SOURCE_PLATFORM = 'platform';

    protected $fillable = [
        'organization_id',
        'plan_id',
        'status',
        'source',
        'is_trial',
        'requested_by_user_id',
        'notes',
        'starts_at',
        'ends_at',
        'auto_renew',
        'auto_renew_days',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'date',
            'ends_at' => 'date',
            'cancelled_at' => 'datetime',
            'auto_renew' => 'boolean',
            'is_trial' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * Người gửi yêu cầu thuê bao (khi tổ chức tự xin).
    */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    /**
     * Yêu cầu thuê bao do tổ chức gửi hay do Super Admin gán tay?
    */
    public function isRequestedByOrganization(): bool
    {
        return $this->source === self::SOURCE_ORGANIZATION;
    }

    public function usages(): HasMany
    {
        return $this->hasMany(SubscriptionUsage::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && $this->ends_at->greaterThanOrEqualTo(now()->toDateString());
    }

    public function daysUntilExpiry(): int
    {
        return (int) now()->startOfDay()->diffInDays($this->ends_at->startOfDay(), false);
    }
}
