<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Phiên điểm danh.
 */
class AttendanceSession extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'class_id',
        'teaching_course_id',
        'session_code',
        'title',
        'session_date',
        'start_time',
        'end_time',
        'late_after_minutes',
        'allowed_methods',
        'require_face',
        'require_gps',
        'gps_radius_m',
        'gps_latitude',
        'gps_longitude',
        'qr_ttl_seconds',
        'status',
        'created_by',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'session_date' => 'date',
            'start_time' => 'datetime',
            'end_time' => 'datetime',
            'closed_at' => 'datetime',
            'allowed_methods' => 'array',
            'require_face' => 'boolean',
            'require_gps' => 'boolean',
            'gps_latitude' => 'decimal:7',
            'gps_longitude' => 'decimal:7',
        ];
    }

    /**
     * Chuỗi comma-separated -> mảng.
     *
     * Setter chấp nhận cả chuỗi (`'qr,face'`) lẫn mảng (`['qr', 'face']`) vì
     * cột trong DB lưu dạng chuỗi và code gọi trực tiếp `create()` với giá
     * trị chuỗi.
     */
    protected function allowedMethods(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): array => array_values(array_filter(
                array_map('trim', explode(',', (string) $value)),
                fn (string $item): bool => $item !== ''
            )),
            set: fn (mixed $value): string => match (true) {
                $value === null => '',
                is_array($value) => implode(',', array_map('strval', $value)),
                default => (string) $value,
            },
        );
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(ClassRoom::class, 'class_id');
    }

    /**
     * Khóa học mở phiên điểm danh (giảng viên quản lý).
     */
    public function teachingCourse(): BelongsTo
    {
        return $this->belongsTo(TeachingCourse::class, 'teaching_course_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'session_id');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /**
     * Thời điểm bắt đầu bị tính là muộn.
     */
    public function lateThreshold(): Carbon
    {
        return Carbon::instance($this->start_time)->copy()->addMinutes($this->late_after_minutes);
    }
}
