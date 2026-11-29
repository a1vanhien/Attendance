<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Gói dịch vụ của nền tảng.
 */
class Plan extends BaseModel
{
    use HasFactory;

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
        'features_json',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'features_json' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}
