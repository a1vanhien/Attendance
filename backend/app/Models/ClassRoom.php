<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lớp / khóa học cụ thể. Tên model dùng `ClassRoom` vì `class` là từ khoá
 * dự trữ trong PHP; bảng vẫn tên `classes`.
 */
class ClassRoom extends BaseTenantModel
{
    use HasFactory;

    protected $table = 'classes';

    protected $fillable = [
        'organization_id',
        'department_id',
        'course_id',
        'code',
        'name',
        'homeroom_teacher_id',
        'status',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * Giáo viên chủ nhiệm của lớp.
     */
    public function homeroomTeacher(): BelongsTo
    {
        return $this->belongsTo(OrganizationMember::class, 'homeroom_teacher_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(OrganizationMember::class, 'class_members', 'class_id', 'member_id')
            ->withPivot(['role', 'joined_at'])
            ->withTimestamps();
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(AttendanceSession::class, 'class_id');
    }

    public function instructors(): BelongsToMany
    {
        return $this->belongsToMany(OrganizationMember::class, 'class_members', 'class_id', 'member_id')
            ->wherePivot('role', 'lecturer');
    }

    /**
     * Các phân công giáo viên phụ trách lớp này.
     *
     * @return HasMany<TeachingAssignment, $this>
     */
    public function teachingAssignments(): HasMany
    {
        return $this->hasMany(TeachingAssignment::class, 'class_id');
    }

    /**
     * Giáo viên phụ trách lớp (nguồn sự thật: `teaching_assignments`).
     *
     * @return BelongsToMany<OrganizationMember, $this>
     */
    public function teachers(): BelongsToMany
    {
        return $this->belongsToMany(OrganizationMember::class, 'teaching_assignments', 'class_id', 'member_id')
            ->withPivot(['starts_on', 'ends_on'])
            ->withTimestamps();
    }

    /**
     * Các trạng thái lớp học.
     *
     * @return array<int, string>
     */
    public static function statuses(): array
    {
        return ['planning', 'active', 'finished', 'cancelled'];
    }

    /**
     * Nhãn tiếng Việt của trạng thái lớp học.
     */
    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            'planning' => 'Đang lên kế hoạch',
            'active' => 'Đang hoạt động',
            'finished' => 'Đã kết thúc',
            'cancelled' => 'Đã huỷ',
            default => '—',
        };
    }
}
