<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lịch sử đăng nhập của người dùng (GĐ8 — hạng mục 8.5).
 *
 * Dùng để:
 *  - Phát hiện & chống brute-force (khóa sau N lần sai).
 *  - Truy vết phiên đăng nhập bất thường.
 */
class UserLoginAttempt extends BaseModel
{
    use HasFactory;

    public const RESULT_SUCCESS = 'success';

    public const RESULT_FAILURE = 'failure';

    public const RESULT_BLOCKED = 'blocked';

    protected $fillable = [
        'organization_id',
        'user_id',
        'email',
        'ip_address',
        'user_agent',
        'result',
        'reason',
    ];

    /**
     * Bảng chỉ có `created_at` (log append-only).
     */
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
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
