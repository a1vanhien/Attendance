<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * Log suy luận AI. KHÔNG lưu ảnh gốc — chỉ lưu hash và metadata.
 */
class AiInferenceLog extends BaseTenantModel
{
    use HasFactory;

    /**
     * Bảng chỉ có cột `created_at` (log bất biến, không cập nhật).
     */
    public const UPDATED_AT = null;

    protected $fillable = [
        'organization_id',
        'member_id',
        'action',
        'model_name',
        'matched',
        'similarity',
        'liveness_passed',
        'quality_score',
        'reason',
        'latency_ms',
        'image_hash',
    ];

    protected function casts(): array
    {
        return [
            'matched' => 'boolean',
            'similarity' => 'decimal:4',
            'liveness_passed' => 'boolean',
            'quality_score' => 'decimal:4',
            'latency_ms' => 'integer',
        ];
    }
}
