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
     * Nhãn tiếng Việt của trạng thái điểm danh.
     */
    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            'present' => 'Chuyên cần',
            'late' => 'Đi muộn',
            'absent' => 'Vắng mặt',
            'excused' => 'Được miễn',
            'pending' => 'Chưa điểm danh',
            default => '—',
        };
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
