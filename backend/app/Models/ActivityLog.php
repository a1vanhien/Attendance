<?php

namespace App\Models;

use App\Models\Concerns\HasOrganizationQueries;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nhật ký hoạt động.
 *
 * `organization_id` NULL = hành động phạm vi nền tảng.
 */
class ActivityLog extends BaseModel
{
    use HasFactory;
    use HasOrganizationQueries;

    /**
     * Nhật ký chỉ ghi thêm (append-only) -> không có cột `updated_at`.
     */
    public const UPDATED_AT = null;

    protected $fillable = [
        'organization_id',
        'actor_type',
        'actor_id',
        'action',
        'subject_type',
        'subject_id',
        'description',
        'ip_address',
        'user_agent',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'metadata_json' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
