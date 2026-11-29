<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lịch sử đăng ký / cập nhật khuôn mặt.
 */
class FaceEnrollment extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'member_id',
        'face_template_id',
        'status',
        'quality_score',
        'liveness_passed',
        'model_name',
        'failure_reason',
        'sample_count',
    ];

    protected function casts(): array
    {
        return [
            'quality_score' => 'decimal:4',
            'liveness_passed' => 'boolean',
            'sample_count' => 'integer',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(OrganizationMember::class);
    }
}
