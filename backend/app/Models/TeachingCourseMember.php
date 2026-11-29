<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bản ghi gán sinh viên vào khóa học.
 *
 * `source_class_id` lưu lớp gốc của sinh viên — một sinh viên có thể đồng
 * thời nằm trong nhiều khóa học khác nhau, mỗi khóa gom từ một tập lớp khác.
 */
class TeachingCourseMember extends BaseModel
{
    use HasFactory;

    protected $table = 'teaching_course_members';

    protected $fillable = [
        'teaching_course_id',
        'member_id',
        'source_class_id',
    ];

    protected function casts(): array
    {
        return [
            'teaching_course_id' => 'integer',
            'member_id' => 'integer',
            'source_class_id' => 'integer',
        ];
    }

    public function teachingCourse(): BelongsTo
    {
        return $this->belongsTo(TeachingCourse::class, 'teaching_course_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(OrganizationMember::class, 'member_id');
    }

    public function sourceClass(): BelongsTo
    {
        return $this->belongsTo(ClassRoom::class, 'source_class_id');
    }
}
