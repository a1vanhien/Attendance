<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * KHÓA (khóa học / chương trình đào tạo) — tách khỏi "Học phần / Môn học" (`courses`).
 *
 * Mỗi khóa có: tên + ngày bắt đầu + ngày kết thúc.
 *
 * - Lớp học thuộc 1 khóa (`classes.course_program_id`).
 * - Thành viên (sinh viên) trong lớp của khóa sẽ được đánh dấu **tốt nghiệp**
 *   khi khóa kết thúc (xem `CourseProgramService::markGraduated`).
 */
class CourseProgram extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'name',
        'start_date',
        'end_date',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Các lớp học thuộc khóa này.
     */
    public function classes(): HasMany
    {
        return $this->hasMany(ClassRoom::class, 'course_program_id');
    }

    /**
     * Các thành viên được gán vào khóa này.
     */
    public function members(): HasMany
    {
        return $this->hasMany(OrganizationMember::class, 'course_program_id');
    }

    /**
     * Khóa đã kết thúc (theo ngày kết thúc).
     */
    public function isEnded(): bool
    {
        return $this->end_date !== null && $this->end_date->isPast();
    }

    /**
     * Nhãn hiển thị: "Kỹ thuật phần mềm (01/09/2021 - 30/06/2025)".
     */
    public function label(): string
    {
        return sprintf(
            '%s (%s - %s)',
            (string) $this->name,
            $this->start_date?->format('d/m/Y') ?? '—',
            $this->end_date?->format('d/m/Y') ?? '—',
        );
    }

    /**
     * Scope: các khóa đã kết thúc.
     */
    public function scopeEnded(Builder $query): Builder
    {
        return $query->whereNotNull('end_date')->whereDate('end_date', '<', now()->toDateString());
    }
}
