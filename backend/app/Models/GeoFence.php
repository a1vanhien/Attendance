<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Vị trí địa lý (geo fence) dùng để xác thực vị trí điểm danh.
 */
class GeoFence extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'department_id',
        'name',
        'latitude',
        'longitude',
        'radius_m',
        'max_accuracy_m',
        'is_default',
        'is_active',
        'address',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'radius_m' => 'integer',
            'max_accuracy_m' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
