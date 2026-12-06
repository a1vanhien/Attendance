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
 * (dedupe theo `member_id`, giữ lại `source_class_id` của lớp gốc).
 * - Phạm vi dữ liệu: giảng viên chỉ thấy khóa học của mình;
 * quản trị tổ chức thấy toàn bộ.
*/
class TeachingCourseService
{
    public function __construct(
        protected TeachingCourseEnrollmentPolicy $enrollmentPolicy,
    ) {}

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
                'start_date' => $data['start_date'] ?? null,
                'end_date' => $data['end_date'] ?? null,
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
            'start_date' => $data['start_date'] ?? null,
            'end_date' => $data['end_date'] ?? null,
            'status' => $data['status'] ?? null,
        ], fn ($value): bool => $value !== null))->save();

        return $course->refresh();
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
     * Gán sinh viên CHỌN CỤ THỂ vào khóa học.
     *
     * Dùng cho tab "Thêm sinh viên vào khóa học": người dùng tích chọn từng
     * sinh viên trong danh sách (đã lọc theo lớp / khoa) thay vì chọn cả lớp.
     *
     * - Dedupe theo `member_id` (một sinh viên chỉ vào khóa 1 lần).
     * - `source_class_id` = lớp gốc của sinh viên (lớp đầu tiên tìm thấy),
     * dùng `null` nếu sinh viên không thuộc lớp nào.
     *
     * @param  array<int, int>  $memberIds
     * @return int Số sinh viên mới được thêm vào.
    */
    public function enrollMembers(TeachingCourse $course, array $memberIds): int
    {
        $memberIds = array_values(array_unique(array_map(
            fn ($id): int => (int) $id,
            $memberIds
        )));

        if ($memberIds === []) {
            return 0;
        }

        $organization = $course->organization;

        // Chỉ nhận sinh viên thuộc tổ chức và còn dùng được (đang hoạt động hoặc đã tốt nghiệp).
        $validIds = OrganizationMember::query()
            ->where('organization_id', $organization->getKey())
            ->whereIn('status', OrganizationMember::accessibleStatuses())
            ->whereIn('id', $memberIds)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if ($validIds === []) {
            return 0;
        }

        // Lớp gốc của từng sinh viên (lớp đầu tiên sinh viên thuộc vào).
        //
        // LƯU Ý: phải dùng `whereIn` — cú pháp `where('col', 'in', $array)` chỉ
        // hoạt động với Eloquent Builder, KHÔNG hoạt động với Query Builder
        // (sẽ trả về 0 dòng → mất thông tin lớp gốc).
        $sourceClassIds = DB::table('class_members')
            ->whereIn('member_id', $validIds)
            ->where('role', 'student')
            ->orderBy('class_id')
            ->pluck('class_id', 'member_id')
            ->map(fn ($id): ?int => $id !== null ? (int) $id : null)
            ->all();

        $existing = $course->memberLinks()->pluck('member_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $added = 0;

        DB::transaction(function () use ($course, $existing, $sourceClassIds, $validIds, &$added): void {
            foreach ($validIds as $memberId) {
                if (in_array($memberId, $existing, true)) {
                    continue;
                }

                TeachingCourseMember::create([
                    'teaching_course_id' => $course->getKey(),
                    'member_id' => $memberId,
                    'source_class_id' => $sourceClassIds[$memberId] ?? null,
                ]);

                $existing[] = $memberId;
                $added++;
            }
        });

        return $added;
    }

    /**
     * Danh sách lớp học mà giảng viên có thể gom sinh viên.
     *
     * Phạm vi do tổ chức cấu hình (tab "Cài đặt tổ chức" → "Cấu trúc"):
     * lớp được phân công / tất cả lớp / danh sách lớp cụ thể.
     *
     * @return Collection<int, ClassRoom>
    */
    public function assignableClasses(User $user, Organization $organization): Collection
    {
        return $this->enrollmentPolicy->assignableClasses($user, $organization);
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
