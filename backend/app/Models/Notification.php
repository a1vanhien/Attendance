<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Thông báo trong ứng dụng.
 */
class Notification extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'user_id',
        'type',
        'title',
        'body',
        'action_url',
        'severity',
        'read_at',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'metadata_json' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
