<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * Thông báo gửi tới toàn hệ thống (Super Admin).
 */
class PlatformNotification extends BaseModel
{
    use HasFactory;

    protected $fillable = [
        'title',
        'body',
        'severity',
        'audience',
        'status',
        'published_at',
        'created_by',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'metadata_json' => 'array',
            'published_at' => 'datetime',
        ];
    }
}
