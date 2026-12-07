<?php

namespace App\Services\Organization;

use App\Models\ClassRoom;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use Illuminate\Support\Collection;

/**
 * Truy vấn danh sách sinh viên để CHỌN (dùng chung).
 *
 * Nhiều màn hình cần cùng một danh sách sinh viên có thể:
 *   - tìm kiếm theo họ tên / mã sinh viên;
 *   - lọc theo lớp;
 *   - lọc theo khoa / đơn vị;
 *   - đánh dấu sinh viên đã có sẵn (để disable checkbox).
 *
 * Module "Thêm sinh viên vào khóa học" và module "Danh sách tham gia" của
 * phiên điểm danh đều dùng chung service này — tránh viết trùng logic
 * truy vấn ở nhiều controller.
 */
class StudentDirectoryService
{
    /**
     * Danh sách sinh viên (đã dedupe) trong phạm vi lớp cho phép.
     *
     * @param  Collection<int, ClassRoom>|array<int, ClassRoom>  $allowedClasses
     * @param  array<int, int>  $existingMemberIds  Sinh viên đã có sẵn (đánh dấu `in_scope`).
     * @return array<int, array{id:int, full_name:string, member_code:?string, department_id:?int, class_id:int, in_scope:bool}>
     */
    public function students(
        Organization $organization,
        Collection|array $allowedClasses,
        array $existingMemberIds = [],
        ?int $classId = null,
        ?int $departmentId = null,
        ?string $search = null,
    ): array {
        $allowedClassIds = collect($allowedClasses)
            ->map(fn ($classroom): int => (int) $classroom->getKey())
            ->all();

        if ($allowedClassIds === []) {
            return [];
        }

        $query = OrganizationMember::query()
            ->where('organization_members.organization_id', $organization->getKey())
            ->where('organization_members.status', 'active')
            ->join('class_members', 'class_members.member_id', '=', 'organization_members.id')
            ->where('class_members.role', 'student')
            ->whereIn('class_members.class_id', $allowedClassIds)
            // GĐ9 (C-01): tên sinh viên nằm ở bảng `users`.
            ->join('users', 'users.id', '=', 'organization_members.user_id')
            ->select([
                'organization_members.id',
                'users.name as full_name',
                'organization_members.member_code',
                'organization_members.department_id',
                'class_members.class_id',
            ]);

        if ($classId !== null) {
            $query->where('class_members.class_id', $classId);
        }

        if ($departmentId !== null) {
            $query->where('organization_members.department_id', $departmentId);
        }

        if ($search !== null && trim($search) !== '') {
            $keyword = trim($search);

            $query->where(function ($inner) use ($keyword): void {
                $inner->where('users.name', 'like', "%{$keyword}%")
                    ->orWhere('organization_members.member_code', 'like', "%{$keyword}%");
            });
        }

        $rows = $query->orderBy('users.name')->get();

        // Dedupe: 1 sinh viên có thể học nhiều lớp → giữ lớp đầu tiên.
        $students = [];
        $existing = array_map('intval', $existingMemberIds);

        foreach ($rows as $row) {
            $id = (int) $row->id;

            if (isset($students[$id])) {
                continue;
            }

            $students[$id] = [
                'id' => $id,
                'full_name' => $row->full_name,
                'member_code' => $row->member_code,
                'department_id' => $row->department_id !== null ? (int) $row->department_id : null,
                'class_id' => (int) $row->class_id,
                'in_scope' => in_array($id, $existing, true),
            ];
        }

        return array_values($students);
    }

    /**
     * Danh sách lớp dạng payload cho dropdown bộ lọc.
     *
     * @param  Collection<int, ClassRoom>|array<int, ClassRoom>  $allowedClasses
     * @return array<int, array{id:int, name:string, code:?string}>
     */
    public function classes(Collection|array $allowedClasses): array
    {
        return collect($allowedClasses)
            ->map(fn (ClassRoom $classroom): array => [
                'id' => (int) $classroom->getKey(),
                'name' => $classroom->name,
                'code' => $classroom->code,
            ])
            ->values()
            ->all();
    }

    /**
     * Đọc các tham số bộ lọc từ request.
     *
     * @return array{class_id: ?int, department_id: ?int, search: ?string}
     */
    public function filters(\Illuminate\Http\Request $request): array
    {
        return [
            'class_id' => $request->filled('class_id') ? (int) $request->input('class_id') : null,
            'department_id' => $request->filled('department_id') ? (int) $request->input('department_id') : null,
            'search' => $request->filled('search') ? trim((string) $request->input('search')) : null,
        ];
    }

    /**
     * Danh sách khoa / đơn vị của tổ chức (cho dropdown bộ lọc).
     *
     * @return Collection<int, Department>
     */
    public function departments(Organization $organization): Collection
    {
        return Department::query()
            ->where('organization_id', $organization->getKey())
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }
}
