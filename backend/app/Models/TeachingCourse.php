<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * KHÓA HỌC do giảng viên quản lý.
 *
 * Mỗi khóa học gom sinh viên từ NHIỀU lớp học khác nhau
 * (nguồn: `teaching_course_members.source_class_id`).
 * Phiên điểm danh được mở trực tiếp từ khóa học.
 *
 * Phân biệt với:
 *  - `Course`  → Môn học / Học phần (danh mục của tổ chức);
 *  - `ClassRoom` → Lớp học (tổ chức tạo, chứa sinh viên).
 */
class TeachingCourse extends BaseTenantModel
{
    use HasFactory;

    protected $table = 'teaching_courses';

    protected $fillable = [
        'organization_id',
        'teacher_member_id',
        'code',
        'name',
        'term',
        'academic_year',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'teacher_member_id' => 'integer',
        ];
    }

    /**
     * Giảng viên phụ trách khóa học.
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(OrganizationMember::class, 'teacher_member_id');
    }

    /**
     * Sinh viên tham gia khóa học.
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(OrganizationMember::class, 'teaching_course_members', 'teaching_course_id', 'member_id')
            ->withPivot(['source_class_id'])
            ->withTimestamps();
    }

    /**
     * Bản ghi gán sinh viên (kèm lớp gốc).
     *
     * @return HasMany<TeachingCourseMember, $this>
     */
    public function memberLinks(): HasMany
    {
        return $this->hasMany(TeachingCourseMember::class, 'teaching_course_id');
    }

    /**
     * Các phiên điểm danh mở từ khóa học này.
     *
     * @return HasMany<AttendanceSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(AttendanceSession::class, 'teaching_course_id');
    }

    /**
     * Trạng thái khóa học.
     *
     * @return array<int, string>
     */
    public static function statuses(): array
    {
        return ['planning', 'active', 'finished', 'archived'];
    }

    /**
     * Nhãn tiếng Việt của trạng thái.
     */
    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            'planning' => 'Đang lên kế hoạch',
            'active' => 'Đang học',
            'finished' => 'Đã kết thúc',
            'archived' => 'Đã lưu trữ',
            default => '—',
        };
    }
}
