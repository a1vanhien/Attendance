<?php

namespace App\Services\Organization;

use App\Models\ClassRoom;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\TeachingCourse;
use App\Models\TeachingCourseMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Nghiệp vụ "KHÓA HỌC" do giảng viên quản lý.
 *
 * - Tạo / sửa khóa học.
 * - Gom sinh viên từ NHIỀU lớp học khác nhau vào cùng một khóa
 *   (dedupe theo `member_id`, giữ lại `source_class_id` của lớp gốc).
 * - Phạm vi dữ liệu: giảng viên chỉ thấy khóa học của mình;
 *   quản trị tổ chức thấy toàn bộ.
 */
class TeachingCourseService
{
    /**
     * Truy vấn khóa học theo phạm vi người dùng.
     *
     * @param  Builder<TeachingCourse>  $query
     * @return Builder<TeachingCourse>
     */
    public function scope(Builder $query, User $user): Builder
    {
        $organization = $user->organization;

        if ($organization !== null) {
            $query->where('teaching_courses.organization_id', $organization->getKey());
        }

        // Quản trị tổ chức thấy toàn bộ khóa học của tổ chức.
        if ($user->can('organization.teaching_courses.manage')
            && $user->can('organization.members.manage')) {
            return $query;
        }

        $memberId = $user->member?->getKey();

        if ($memberId === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('teaching_courses.teacher_member_id', $memberId);
    }

    /**
     * Tạo khóa học mới cho một giảng viên.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(Organization $organization, OrganizationMember $teacher, array $data): TeachingCourse
    {
        return DB::transaction(function () use ($organization, $teacher, $data): TeachingCourse {
            $code = $data['code'] ?? null;

            if ($code === null || trim((string) $code) === '') {
                $code = $this->uniqueCode($organization);
            }

            return TeachingCourse::create([
                'organization_id' => $organization->getKey(),
                'teacher_member_id' => $teacher->getKey(),
                'code' => $code,
                'name' => $data['name'],
                'term' => $data['term'] ?? null,
                'academic_year' => $data['academic_year'] ?? null,
                'status' => $data['status'] ?? 'active',
            ]);
        });
    }

    /**
     * Cập nhật thông tin khóa học.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(TeachingCourse $course, array $data): TeachingCourse
    {
        $course->forceFill(array_filter([
            'name' => $data['name'] ?? null,
            'term' => $data['term'] ?? null,
            'academic_year' => $data['academic_year'] ?? null,
            'status' => $data['status'] ?? null,
        ], fn ($value): bool => $value !== null))->save();

        return $course->refresh();
    }

    /**
     * Gom sinh viên từ nhiều lớp vào khóa học.
     *
     * - Dedupe theo `member_id` (một sinh viên chỉ vào khóa 1 lần).
     * - Giữ `source_class_id` = lớp đầu tiên sinh viên xuất hiện.
     *
     * @param  array<int, int>  $classIds
     * @return int Số sinh viên mới được thêm vào.
     */
    public function enrollFromClasses(TeachingCourse $course, array $classIds): int
    {
        $classIds = array_values(array_unique(array_map(
            fn ($id): int => (int) $id,
            $classIds
        )));

        if ($classIds === []) {
            return 0;
        }

        $organization = $course->organization;

        $classes = ClassRoom::query()
            ->where('organization_id', $organization->getKey())
            ->whereIn('id', $classIds)
            ->get();

        if ($classes->isEmpty()) {
            return 0;
        }

        $existing = $course->memberLinks()->pluck('member_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $added = 0;

        DB::transaction(function () use ($classes, $course, $existing, &$added): void {
            foreach ($classes as $classroom) {
                $memberIds = $classroom->members()
                    ->wherePivot('role', 'student')
                    ->pluck('organization_members.id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();

                foreach ($memberIds as $memberId) {
                    if (in_array($memberId, $existing, true)) {
                        continue;
                    }

                    TeachingCourseMember::create([
                        'teaching_course_id' => $course->getKey(),
                        'member_id' => $memberId,
                        'source_class_id' => $classroom->getKey(),
                    ]);

                    $existing[] = $memberId;
                    $added++;
                }
            }
        });

        return $added;
    }

    /**
     * Gỡ một sinh viên khỏi khóa học.
     */
    public function removeMember(TeachingCourse $course, OrganizationMember $member): void
    {
        $course->memberLinks()
            ->where('member_id', $member->getKey())
            ->delete();
    }

    /**
     * Danh sách lớp học mà giảng viên có thể gom sinh viên.
     *
     * @return Collection<int, ClassRoom>
     */
    public function assignableClasses(User $user, Organization $organization): Collection
    {
        $query = ClassRoom::query()
            ->where('organization_id', $organization->getKey())
            ->orderBy('name');

        if ($user->can('organization.members.manage')) {
            return $query->get();
        }

        $memberId = $user->member?->getKey();

        if ($memberId === null) {
            return collect();
        }

        return $query
            ->whereHas('teachingAssignments', fn ($q) => $q->where('member_id', $memberId))
            ->get();
    }

    /**
     * Sinh mã khóa học duy nhất trong tổ chức.
     */
    public function uniqueCode(Organization $organization): string
    {
        $base = 'KH-'.now()->format('ymd');
        $code = $base;
        $suffix = 0;

        while (TeachingCourse::query()
            ->where('organization_id', $organization->getKey())
            ->where('code', $code)
            ->exists()
        ) {
            $suffix++;
            $code = $base.'-'.str_pad((string) $suffix, 2, '0', STR_PAD_LEFT);
        }

        return $code;
    }
}
