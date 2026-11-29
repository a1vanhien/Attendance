<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Organization\Concerns\RedirectsToSettingsHub;
use App\Models\Department;
use App\Models\Organization;
use App\Services\Organization\ClassAssignmentPolicy;
use App\Services\Organization\DepartmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Quản lý cơ cấu tổ chức: khoa / phòng ban / bộ môn (cây phân cấp).
 */
class DepartmentController extends Controller
{
    use RedirectsToSettingsHub;

    public function __construct(
        protected DepartmentService $departments,
        protected ClassAssignmentPolicy $classPolicy,
    ) {}

    public function index(Request $request)
    {
        $organization = $this->organization($request);

        return view('organization.departments.index', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'tree' => $this->departments->tree($organization),
            'types' => Department::types($organization->vertical()),
            'parentOptions' => $this->departments->flatOptions($organization),
            'memberCounts' => $this->memberCounts($organization),
            // Giới hạn lớp phụ trách cho mỗi giảng viên.
            'maxClassesPerTeacher' => $this->classPolicy->maxClassesPerTeacher($organization),
            'maxClassesPerTeacherLimit' => ClassAssignmentPolicy::MAX_ALLOWED,
            // Số giảng viên chủ nhiệm / phụ trách tối đa mỗi lớp.
            'maxTeachersPerClass' => $this->classPolicy->maxTeachersPerClass($organization),
            'maxTeachersPerClassLimit' => ClassAssignmentPolicy::MAX_TEACHERS_PER_CLASS_ALLOWED,
        ]);
    }

    public function create(Request $request)
    {
        $organization = $this->organization($request);

        return view('organization.departments.form', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'department' => null,
            'parentOptions' => $this->departments->flatOptions($organization),
            'types' => Department::types($organization->vertical()),
        ]);
    }

    public function store(Request $request)
    {
        $organization = $this->organization($request);

        $data = $this->validated($request, $organization);

        DB::transaction(function () use ($organization, $data): void {
            Department::create([
                'organization_id' => $organization->getKey(),
                'parent_id' => $data['parent_id'] ?? null,
                'code' => $data['code'],
                'name' => $data['name'],
                'type' => $data['type'],
                'sort_order' => $data['sort_order'] ?? 0,
            ]);
        });

        return $this->redirectAfterSave(
            $request,
            'organization.departments.index',
            [],
            'Đã thêm đơn vị "'.$data['name'].'".'
        );
    }

    public function edit(Request $request, Department $department)
    {
        $organization = $this->organization($request);

        abort_unless((int) $department->organization_id === (int) $organization->getKey(), 404);

        return view('organization.departments.form', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'department' => $department,
            'parentOptions' => $this->departments->flatOptions($organization, $department),
            'types' => Department::types($organization->vertical()),
        ]);
    }

    public function update(Request $request, Department $department)
    {
        $organization = $this->organization($request);

        abort_unless((int) $department->organization_id === (int) $organization->getKey(), 404);

        $data = $this->validated($request, $organization, $department);

        DB::transaction(function () use ($department, $data): void {
            $department->forceFill([
                'parent_id' => $data['parent_id'] ?? null,
                'code' => $data['code'],
                'name' => $data['name'],
                'type' => $data['type'],
                'sort_order' => $data['sort_order'] ?? 0,
            ])->save();
        });

        return $this->redirectAfterSave(
            $request,
            'organization.departments.index',
            [],
            'Đã cập nhật đơn vị "'.$data['name'].'".'
        );
    }

    public function destroy(Request $request, Department $department)
    {
        $organization = $this->organization($request);

        abort_unless((int) $department->organization_id === (int) $organization->getKey(), 404);

        $hasChildren = Department::query()
            ->where('parent_id', $department->getKey())
            ->exists();

        if ($hasChildren) {
            throw ValidationException::withMessages([
                'code' => 'Không thể xoá đơn vị còn đơn vị con. Hãy chuyển hoặc xoá đơn vị con trước.',
            ]);
        }

        $hasMembers = $organization->members()
            ->where('department_id', $department->getKey())
            ->exists();

        if ($hasMembers) {
            throw ValidationException::withMessages([
                'code' => 'Không thể xoá đơn vị còn thành viên. Hãy chuyển thành viên sang đơn vị khác trước.',
            ]);
        }

        $name = $department->name;
        $department->delete();

        return $this->redirectAfterSave(
            $request,
            'organization.departments.index',
            [],
            'Đã xoá đơn vị "'.$name.'".'
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request, Organization $organization, ?Department $ignore = null): array
    {
        $departmentId = $ignore?->getKey();

        $data = $request->validate([
            'code' => [
                'required', 'string', 'max:50',
                Rule::unique('departments', 'code')
                    ->where('organization_id', $organization->getKey())
                    ->ignore($departmentId),
            ],
            'name' => ['required', 'string', 'max:190'],
            'type' => ['required', Rule::in(Department::types($organization->vertical()))],
            'parent_id' => ['nullable', 'integer'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], [
            'code.unique' => 'Mã đơn vị đã tồn tại trong tổ chức này.',
        ]);

        $data['parent_id'] = $this->resolveParentId($data['parent_id'] ?? null, $organization, $ignore);

        return $data;
    }

    /**
     * Kiểm tra đơn vị cha: phải cùng tổ chức và không tạo vòng lặp.
     */
    protected function resolveParentId(?int $parentId, Organization $organization, ?Department $ignore): ?int
    {
        if ($parentId === null) {
            return null;
        }

        $parent = Department::query()
            ->where('organization_id', $organization->getKey())
            ->find($parentId);

        if ($parent === null) {
            throw ValidationException::withMessages([
                'parent_id' => 'Đơn vị cha không thuộc tổ chức hiện tại.',
            ]);
        }

        if ($ignore !== null) {
            if ((int) $parent->getKey() === (int) $ignore->getKey()) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Đơn vị không thể là cha của chính nó.',
                ]);
            }

            if ($this->departments->descendantIds($ignore)->contains($parent->getKey())) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Đơn vị cha không được nằm trong nhánh con của đơn vị này.',
                ]);
            }
        }

        return (int) $parent->getKey();
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }

    /**
     * Số thành viên theo từng đơn vị (để hiển thị trong cây).
     *
     * @return Collection<string, int>
     */
    protected function memberCounts(Organization $organization)
    {
        return $organization->members()
            ->selectRaw('department_id, count(*) as total')
            ->whereNotNull('department_id')
            ->groupBy('department_id')
            ->pluck('total', 'department_id');
    }
}
