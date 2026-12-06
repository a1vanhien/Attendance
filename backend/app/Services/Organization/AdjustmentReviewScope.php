<?php

namespace App\Services\Organization;

use App\Models\AdjustmentRequest;
use App\Models\ClassRoom;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\Rbac\RoleScopeResolver;
use Illuminate\Database\Eloquent\Builder;

/**
 * Phạm vi duyệt yêu cầu điều chỉnh của người dùng.
 *
 * Trong mô hình trường học:
 *
 * - Quản trị tổ chức / trưởng đơn vị có `adjustment.request.view-all`
 * → xem và duyệt được MỌI yêu cầu của trường.
 * - Giáo viên chỉ duyệt được yêu cầu của các LỚP MÌNH PHỤ TRÁCH
 * (nguồn: `teaching_assignments`).
 *
 * Yêu cầu nằm ngoài phạm vi trả về 404 (không phải 403) để không rò rỉ
 * sự tồn tại của bản ghi.
*/
class AdjustmentReviewScope
{
    public function __construct(
        protected RoleScopeResolver $scopes,
    ) {}

    /**
     * Người dùng có quyền duyệt mọi yêu cầu của tổ chức không?
    */
    public function isUnrestricted(User $user, ?Organization $organization = null): bool
    {
        if ($user->can('adjustment.request.view-all')) {
            return true;
        }

        return $this->scopes->isOrganizationScope($user, $organization);
    }

    /**
     * Danh sách id lớp mà người dùng được phụ trách.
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
     * Người dùng có phụ trách lớp này không?
    */
    public function canReviewClass(User $user, Organization|int $organization, int $classId): bool
    {
        $organizationId = $organization instanceof Organization
            ? (int) $organization->getKey()
            : (int) $organization;

        $organizationModel = $organization instanceof Organization
            ? $organization
            : Organization::query()->findOrFail($organizationId);

        if ($this->isUnrestricted($user, $organizationModel)) {
            return true;
        }

        if (in_array($classId, $this->classIds($user, $organizationModel), true)) {
            return true;
        }

        // Phạm vi đơn vị → duyệt được yêu cầu của lớp thuộc khoa của mình.
        return in_array($classId, $this->departmentClassIds($user, $organizationModel), true);
    }

    /**
     * Danh sách id lớp thuộc đơn vị của người dùng (kể cả các đơn vị con).
     *
     * @return array<int, int>
    */
    public function departmentClassIds(User $user, Organization $organization): array
    {
        if (! $this->scopes->isDepartmentScope($user, $organization)) {
            return [];
        }

        $member = $this->memberFor($user, $organization);

        if ($member === null || $member->department_id === null) {
            return [];
        }

        $department = Department::query()
            ->where('organization_id', $organization->getKey())
            ->find($member->department_id);

        if ($department === null) {
            return [];
        }

        $departmentIds = app(DepartmentService::class)
            ->descendantIds($department)
            ->push($department->getKey())
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        return ClassRoom::query()
            ->where('organization_id', $organization->getKey())
            ->whereIn('department_id', $departmentIds)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Người dùng có phải người duyệt được yêu cầu này không?
    */
    public function canReview(AdjustmentRequest $request, User $user): bool
    {
        $organization = Organization::query()->find($request->organization_id);

        if ($organization === null) {
            return false;
        }

        if ($this->isUnrestricted($user, $organization)) {
            return true;
        }

        $classId = $this->classIdFor($request);

        // Phiên không gắn với lớp nào (điểm danh chung) → mọi người có
        // quyền duyệt đều xử lý được.
        if ($classId === null) {
            return $user->can('adjustment.request.review');
        }

        return $this->canReviewClass($user, $organization, $classId);
    }

    /**
     * Áp dụng phạm vi lên một truy vấn yêu cầu điều chỉnh.
    */
    public function apply(Builder $query, User $user, Organization $organization): Builder
    {
        if ($this->isUnrestricted($user, $organization)) {
            return $query;
        }

        $classIds = array_values(array_unique(array_merge(
            $this->classIds($user, $organization),
            $this->departmentClassIds($user, $organization),
        )));

        return $query->whereIn('record_id', function ($sub) use ($classIds): void {
            $sub->select('id')
                ->from('attendance_records')
                ->where(function ($inner) use ($classIds): void {
                    // Sinh viên chưa xếp lớp → ai có quyền duyệt cũng xử lý được.
                    $inner->whereNotExists(function ($none) {
                        $none->select('organization_members.id')
                            ->from('class_members')
                            ->whereColumn('class_members.member_id', 'attendance_records.member_id');
                    });

                    if ($classIds !== []) {
                        $inner->orWhereExists(function ($exists) use ($classIds): void {
                            $exists->select('class_members.id')
                                ->from('class_members')
                                ->whereColumn('class_members.member_id', 'attendance_records.member_id')
                                ->whereIn('class_members.class_id', $classIds);
                        });
                    }
                });
        });
    }

    /**
     * Id lớp của SINH VIÊN liên quan tới yêu cầu (phiên điểm danh không
     * gắn lớp — danh sách tham gia được chọn thủ công).
    */
    public function classIdFor(AdjustmentRequest $request): ?int
    {
        $memberId = $request->record?->member_id;

        if ($memberId === null) {
            return null;
        }

        $classId = ClassRoom::query()
            ->whereHas('members', fn ($query) => $query->where('organization_members.id', (int) $memberId))
            ->orderBy('classes.id')
            ->value('classes.id');

        return $classId === null ? null : (int) $classId;
    }

    /**
     * Hồ sơ thành viên ứng với tài khoản người dùng.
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
