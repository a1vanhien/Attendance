<?php

namespace App\Services\Report;

use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Services\Organization\DepartmentService;
use App\Services\Rbac\RoleScopeResolver;
use App\Support\ReportFilter;
use Illuminate\Support\Collection;

/**
 * Xác định phạm vi dữ liệu báo cáo mà người dùng được phép xem (GĐ7).
 *
 * Quy tắc (khớp với `docs/authorization.md`):
 * - `reports.view.all`       → toàn bộ tổ chức.
 * - `reports.view.department` → chỉ các đơn vị thuộc phạm vi quản lý.
 * - `reports.view.own`       → chỉ dữ liệu của chính mình.
 *
 * Người dùng có nhiều quyền sẽ được hợp nhất theo phạm vi rộng nhất.
*/
class ReportScopeResolver
{
    public function __construct(
        protected DepartmentService $departments,
        protected RoleScopeResolver $scopes,
    ) {}

    /**
     * Áp dụng phạm vi quyền lên bộ lọc.
    */
    public function apply(User $user, Organization $organization, ReportFilter $filter): ReportFilter
    {
        if ($user->can('reports.view.all')) {
            return $filter;
        }

        $departmentIds = null;
        $memberIds = null;

        if ($user->can('reports.view.department')) {
            $departmentIds = $this->departmentScope($user, $organization);
        }

        if ($user->can('reports.view.own')) {
            $ownMemberIds = $this->ownMemberIds($user, $organization);

            if ($ownMemberIds === []) {
                // Người dùng không có hồ sơ thành viên -> không thấy gì.
                $memberIds = [0];
            } else {
                $memberIds = $ownMemberIds;
            }
        }

        if ($departmentIds === null && $memberIds === null) {
            // Không có quyền xem báo cáo nào phù hợp -> giới hạn rỗng.
            return $filter->withScope([], []);
        }

        return $filter->withScope($departmentIds, $memberIds);
    }

    /**
     * Danh sách id đơn vị mà người dùng được phép xem.
     *
     * Phạm vi `department` (trưởng đơn vị) chỉ thấy đơn vị của mình và các
     * đơn vị con. Phạmvi rộng hơn (`organization` — giảng viên, HR) thì xem
     * toàn bộ đơn vị trong tổ chức.
     *
     * @return array<int, int>
    */
    protected function departmentScope(User $user, Organization $organization): array
    {
        $member = $user->member;

        if ($member === null || (int) $member->organization_id !== (int) $organization->getKey()) {
            return [];
        }

        if (! $this->scopes->isDepartmentScope($user, $organization)) {
            // Phạm vi rộng hơn `department` — xem toàn bộ đơn vị của tổ chức.
            return Department::query()
                ->where('organization_id', $organization->getKey())
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();
        }

        $department = $member->department;

        if ($department === null) {
            return [];
        }

        $ids = $this->departments->descendantIds($department);

        return $ids->push($department->getKey())
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Id thành viên tương ứng với tài khoản người dùng.
     *
     * @return array<int, int>
    */
    protected function ownMemberIds(User $user, Organization $organization): array
    {
        $member = $user->member;

        if ($member === null || (int) $member->organization_id !== (int) $organization->getKey()) {
            return [];
        }

        return [(int) $member->getKey()];
    }

    /**
     * Danh sách đơn vị dùng cho bộ lọc — đã giới hạn theo phạm vi quyền.
     *
     * @return Collection<int, Department>
    */
    public function visibleDepartments(User $user, Organization $organization): Collection
    {
        $scope = $this->apply($user, $organization, new ReportFilter);

        $query = Department::query()
            ->where('organization_id', $organization->getKey())
            ->orderBy('sort_order')
            ->orderBy('name');

        if ($scope->departmentIds !== null) {
            $query->whereIn('id', $scope->departmentIds);
        }

        return $query->get();
    }

    /**
     * Danh sách thành viên dùng cho bộ lọc — đã giới hạn theo phạm vi quyền.
     *
     * @return Collection<int, OrganizationMember>
    */
    public function visibleMembers(User $user, Organization $organization): Collection
    {
        $scope = $this->apply($user, $organization, new ReportFilter);

        $query = OrganizationMember::query()
            ->where('organization_id', $organization->getKey())
            ->orderBy(\App\Models\User::query()->select('name')->whereColumn('users.id', 'organization_members.user_id')->limit(1));

        if ($scope->memberIds !== null) {
            $query->whereIn('id', $scope->memberIds);
        }

        if ($scope->departmentIds !== null) {
            $query->whereIn('department_id', $scope->departmentIds);
        }

        return $query->get();
    }
}
