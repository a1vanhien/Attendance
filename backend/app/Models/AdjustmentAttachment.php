<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bằng chứng kèm theo yêu cầu điều chỉnh.
 *
 * Bằng chứng là tệp do thành viên tải lên (ảnh chụp màn hình, giấy tờ
 * nghỉ phép...). Tệp lưu trên disk `local` (private) và chỉ truy cập được
 * qua endpoint có kiểm tra quyền — không public.
 */
class AdjustmentAttachment extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'adjustment_request_id',
        'path',
        'mime_type',
        'size_bytes',
        'original_name',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(AdjustmentRequest::class, 'adjustment_request_id');
    }
}
