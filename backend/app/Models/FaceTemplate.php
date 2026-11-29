<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Template khuôn mặt. Embedding được mã hóa AES-256-GCM trước khi lưu.
 */
class FaceTemplate extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'member_id',
        'model_name',
        'embedding',
        'embedding_size',
        'image_ref',
        'quality_score',
        'liveness_passed',
        'version',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'quality_score' => 'decimal:4',
            'liveness_passed' => 'boolean',
            'is_active' => 'boolean',
            'version' => 'integer',
            'embedding_size' => 'integer',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(OrganizationMember::class);
    }
}
