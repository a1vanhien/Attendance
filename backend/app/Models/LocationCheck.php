<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kết quả kiểm tra GPS.
 */
class LocationCheck extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'session_id',
        'member_id',
        'latitude',
        'longitude',
        'accuracy_m',
        'distance_m',
        'within_radius',
        'is_mocked',
        'reason',
        'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'accuracy_m' => 'integer',
            'distance_m' => 'integer',
            'within_radius' => 'boolean',
            'is_mocked' => 'boolean',
            'checked_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(OrganizationMember::class);
    }
}
