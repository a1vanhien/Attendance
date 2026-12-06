<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kết quả điểm danh của một thành viên trong một phiên.
*/
class AttendanceRecord extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'session_id',
        'member_id',
        'status',
        'method',
        'methods',
        'face_similarity',
        'liveness_passed',
        'distance_m',
        'checked_in_at',
        'source',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'face_similarity' => 'decimal:4',
            'liveness_passed' => 'boolean',
            'checked_in_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'session_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(OrganizationMember::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(AttendanceRecordLog::class, 'record_id');
    }

    /**
     * Sắp xếp theo ngày của phiên điểm danh.
     *
     * Bảng `attendance_records` không lưu `session_date` (nó nằm ở
     * `attendance_sessions`), nên phải order bằng subquery tương quan.
    */
    public function scopeOrderBySessionDate(Builder $query, string $direction = 'asc'): Builder
    {
        return $query->orderBy(
            AttendanceSession::query()
                ->withoutGlobalScopes()
                ->select('session_date')
                ->whereColumn('attendance_sessions.id', 'attendance_records.session_id')
                ->whereNull('attendance_sessions.deleted_at')
                ->limit(1),
            $direction,
        );
    }

    /**
     * Sắp xếp theo ngày của phiên điểm danh (mới nhất trước).
    */
    public function scopeOrderBySessionDateDesc(Builder $query): Builder
    {
        return $this->scopeOrderBySessionDate($query, 'desc');
    }

    public function isPresent(): bool
    {
        return in_array($this->status, ['present', 'late'], true);
    }

    /**
     * Nhãn tiếng Việt của trạng thái điểm danh (CHI TIẾT — không gộp).
     *
     * - `present`  → "Đúng giờ" ("đi muộn" là 1 trạng thái riêng, không gộp
     *   vào đúng giờ).
     * - `absent`   → "Vắng không phép" (vắng mặt KHÔNG được phép).
     * - `excused`  → "Vắng có phép" (vắng mặt được phép, có lý do).
     *
     * Ở màn hình tổng hợp (thống kê, biểu đồ) `absent` + `excused` được gộp
     * thành nhóm "Vắng mặt" — dùng `absentLabel()`.
     */
    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            'present' => 'Đúng giờ',
            'late' => 'Đi muộn',
            'absent' => 'Vắng không phép',
            'excused' => 'Vắng có phép',
            'pending' => 'Chưa điểm danh',
            default => '—',
        };
    }

    /**
     * Nhãn nhóm gộp: "Vắng mặt" = vắng không phép + vắng có phép.
     */
    public static function absentLabel(): string
    {
        return 'Vắng mặt';
    }

    /**
     * Trạng thái được coi là "VẮNG MẶT" (không có mặt) — gồm cả vắng
     * KHÔNG phép (`absent`) và vắng CÓ phép (`excused`).
     *
     * @return array<int, string>
    */
    public static function absentStatuses(): array
    {
        return ['absent', 'excused'];
    }

    /**
     * Nhãn tiếng Việt của nguồn ghi nhận.
    */
    public static function sourceLabel(?string $source): string
    {
        return match ($source) {
            'self' => 'Tự điểm danh',
            'instructor' => 'Giảng viên',
            'auto' => 'Tự động',
            'adjustment' => 'Điều chỉnh',
            default => '—',
        };
    }
}
