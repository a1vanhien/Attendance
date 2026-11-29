<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Biên nhận thanh toán đính kèm với hóa đơn (GĐ8 — hạng mục 8.2).
 *
 * File được lưu trên disk private (`local`), không phục vụ trực tiếp qua
 * `public/` — tải xuống đi qua route có kiểm tra quyền.
 */
class InvoiceEvidence extends BaseModel
{
    use HasFactory;

    protected $fillable = [
        'invoice_id',
        'path',
        'original_name',
        'mime_type',
        'size_bytes',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
