<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một thiết bị đang đăng nhập tài khoản.
 *
 * Dùng để chống gian lận: khi chính sách "một thiết bị" của tổ chức được
 * bật, tài khoản đăng nhập ở nơi khác sẽ bị đẩy ra.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $organization_id
 * @property string $device_hash
 * @property string $device_id
 * @property string|null $device_name
 * @property string|null $platform
 * @property string|null $ip_address
 * @property string|null $user_agent
 */
class UserLoginDevice extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'organization_id',
        'device_hash',
        'device_id',
        'device_name',
        'platform',
        'ip_address',
        'user_agent',
        'first_used_at',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'first_used_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
