<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lịch sử thay đổi trạng thái một kết quả điểm danh.
 */
class AttendanceRecordLog extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'record_id',
        'from_status',
        'to_status',
        'changed_by_type',
        'changed_by',
        'reason',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'metadata_json' => 'array',
        ];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'record_id');
    }
}
