<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Phương thức điểm danh được phép cho một phiên.
 *
 * GĐ9 (C-04) — Bảng junction thay cho cột CSV `attendance_sessions.allowed_methods`.
 * Vi phạm 1NF trước đây: một cột chuỗi "face,gps,manual" chứa nhiều giá trị.
 *
 * Dùng `BaseModel` (không soft delete) vì bảng không có cột `deleted_at`;
 * tenant isolation vẫn được áp dụng thủ công qua `BelongsToOrganization`.
 */
class AttendanceSessionMethod extends BaseTenantModelNoSoftDelete
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'attendance_session_id',
        'method',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'attendance_session_id');
    }
}
