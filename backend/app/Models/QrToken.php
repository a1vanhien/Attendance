<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Token QR động đã phát hành.
 */
class QrToken extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'session_id',
        'nonce',
        'payload',
        'signature',
        'issued_at',
        'expires_at',
        'used_at',
        'used_by_member',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
