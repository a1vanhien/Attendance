<?php

namespace App\Services\Organization;

use App\Models\ClassRoom;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\Rbac\RoleScopeResolver;
use Illuminate\Database\Eloquent\Builder;

/**
 * Phạm vi xem thành viên theo phạm vi dữ liệu của vai trò (mô hình trường học).
 *
 * Phạm vi lấy từ `roles.scope_level` (xem `RoleScopeResolver`), KHÔNG phụ thuộc
 * slug của vai trò — nhờ vậy tổ chức tự tạo được vai trò "Trưởng khoa" với
 * phạm vi đúng nghĩa.
 *
 *   Phạm vi `organization` + `organization.members.manage` (hoặc `teachers.manage`)
 *       → xem & quản lý TOÀN BỘ thành viên của tổ chức.
 *       Áp dụng cho: Chủ tổ chức (`org-owner`) và Quản trị viên (`org-admin`).
 *
 *   Phạm vi `department` + `organization.members.manage`
 *       → xem & quản lý thành viên trong đơn vị của mình + các đơn vị con.
 *       (Trưởng khoa — chỉ sinh viên & giảng viên của khoa phụ trách.)
 *
 *   Phạm vi `class` + `organization.students.manage`
 *       → chỉ xem sinh viên thuộc các lớp mình được phân công phụ trách
 *         (nguồn sự thật: `teaching_assignments`).
 *         KHÔNG thấy giáo viên khác, quản trị viên hay nhân viên.
 */
class MemberScope
{
    public function __construct(
        protected RoleScopeResolver $scopes,
    ) {}

    /**
     * Người dùng có xem được toàn bộ thành viên của tổ chức không?
     */
    public function isUnrestricted(User $user, ?Organization $organization = null): bool
    {
        if (! $this->scopes->isOrganizationScope($user, $organization)) {
            return false;
        }

        return $user->can('organization.members.manage')
            || $user->can('organization.teachers.manage');
    }

    /**
     * Lớp mà người dùng được phân công phụ trách.
     *
     * @return array<int, int>
     */
    public function classIds(User $user, Organization $organization): array
    {
        $member = $this->memberFor($user, $organization);

        if ($member === null) {
            return [];
        }

        return TeachingAssignment::query()
            ->where('organization_id', $organization->getKey())
            ->where('member_id', $member->getKey())
            ->pluck('class_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Id thành viên sinh viên nằm trong lớp người dùng phụ trách.
     *
     * @return array<int, int>
     */
    public function scopedStudentIds(User $user, Organization $organization): array
    {
        $classIds = $this->classIds($user, $organization);

        if ($classIds === []) {
            return [];
        }

        return ClassRoom::query()
            ->where('classes.organization_id', $organization->getKey())
            ->whereIn('classes.id', $classIds)
            ->join('class_members', 'class_members.class_id', '=', 'classes.id')
            ->where('class_members.role', 'student')
            ->pluck('class_members.member_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Id thành viên thuộc đơn vị của người dùng (kể cả các đơn vị con).
     *
     * Dùng cho phạm vi `department` — trưởng khoa chỉ thấy thành viên trong
     * khoa của mình và các khoa trực thuộc.
     *
     * @return array<int, int>
     */
    public function scopedDepartmentMemberIds(User $user, Organization $organization): array
    {
        $member = $this->memberFor($user, $organization);

        if ($member === null || $member->department_id === null) {
            return [];
        }

        $departmentIds = $this->departmentIds($member, $organization);

        if ($departmentIds === []) {
            return [];
        }

        return OrganizationMember::query()
            ->where('organization_id', $organization->getKey())
            ->whereIn('department_id', $departmentIds)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Danh sách id đơn vị (kể cả đơn vị con) của thành viên.
     *
     * @return array<int, int>
     */
    protected function departmentIds(OrganizationMember $member, Organization $organization): array
    {
        $department = Department::query()
            ->where('organization_id', $organization->getKey())
            ->find($member->department_id);

        if ($department === null) {
            return [(int) $member->department_id];
        }

        $descendants = app(DepartmentService::class)->descendantIds($department);

        return $descendants
            ->push($department->getKey())
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Người dùng có xem được hồ sơ thành viên này không?
     */
    public function canView(User $actor, OrganizationMember $target, Organization $organization): bool
    {
        if ($this->isUnrestricted($actor, $organization)) {
            return true;
        }

        // Phạm vi đơn vị — thấy mọi thành viên trong đơn vị của mình.
        if ($this->scopes->isDepartmentScope($actor, $organization)) {
            return in_array(
                (int) $target->getKey(),
                $this->scopedDepartmentMemberIds($actor, $organization),
                true,
            );
        }

        if (! $target->isStudent()) {
            return false;
        }

        return in_array(
            (int) $target->getKey(),
            $this->scopedStudentIds($actor, $organization),
            true,
        );
    }

    /**
     * Áp dụng phạm vi lên một truy vấn thành viên.
     *
     * @param  Builder<OrganizationMember>  $query
     * @return Builder<OrganizationMember>
     */
    public function apply(Builder $query, User $user, Organization $organization): Builder
    {
        if ($this->isUnrestricted($user, $organization)) {
            return $query;
        }

        // Phạm vi đơn vị — lọc theo đơn vị của mình + đơn vị con.
        if ($this->scopes->isDepartmentScope($user, $organization)) {
            $memberIds = $this->scopedDepartmentMemberIds($user, $organization);

            return $query->whereIn('id', $memberIds === [] ? [0] : $memberIds);
        }

        $studentIds = $this->scopedStudentIds($user, $organization);

        if ($studentIds === []) {
            // Không phụ trách lớp nào → không thấy ai.
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('id', $studentIds);
    }

    /**
     * Hồ sơ thành viên ức với tài khoản người dùng.
     */
    protected function memberFor(User $user, Organization $organization): ?OrganizationMember
    {
        $member = $user->member;

        if ($member === null || (int) $member->organization_id !== (int) $organization->getKey()) {
            return null;
        }

        return $member;
    }
}
