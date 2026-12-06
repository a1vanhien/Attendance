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
        'course_program_id',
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
     * Khóa học (chương trình đào tạo) mà lớp thuộc về.
    */
    public function courseProgram(): BelongsTo
    {
        return $this->belongsTo(CourseProgram::class, 'course_program_id');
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

    /**
     * Phiên điểm danh thuộc lớp này.
     *
     * LƯU Ý: `attendance_sessions.class_id` đã bị gỡ (danh sách tham gia
     * được chọn thủ công / theo khóa học). Phiên của lớp được xác định
     * qua khóa học mà các sinh viên trong lớp đang tham gia.
    */
    public function sessions(): HasMany
    {
        return $this->hasMany(AttendanceSession::class, 'teaching_course_id', 'id', 'teaching_course_id');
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
