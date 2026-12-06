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
            // Danh sách đơn vị cha theo TỪNG loại (để modal lọc động bằng JS).
            'parentOptionsByType' => $this->parentOptionsByType($organization),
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
            // Danh sách đơn vị cha theo TỪNG loại (để form lọc động bằng JS).
            'parentOptionsByType' => $this->parentOptionsByType($organization),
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
            // Danh sách đơn vị cha theo TỪNG loại (để form lọc động bằng JS).
            'parentOptionsByType' => $this->parentOptionsByType($organization, $department),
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
     * Đơn vị cha hợp lệ cho TỪNG loại đơn vị — dùng để form lọc động.
     *
     * Cấu trúc 3 tầng (trường đại học):
     * - Khoa  → không có cha.
     * - Ngành → cha là 1 Khoa.
     * - Lớp   → cha là 1 Ngành.
     *
     * @return array<string, array<int, array{id: int, name: string, code: string}>>
    */
    protected function parentOptionsByType(Organization $organization, ?Department $except = null): array
    {
        $result = [];

        foreach (Department::types($organization->vertical()) as $type) {
            $result[$type] = $this->departments->parentOptions($organization, $type, $except)->all();
        }

        return $result;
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

        $data['parent_id'] = $this->resolveParentId(
            $data['parent_id'] ?? null,
            $organization,
            $ignore,
            (string) $data['type']
        );

        return $data;
    }

    /**
     * Kiểm tra đơn vị cha: phải cùng tổ chức, không tạo vòng lặp và đúng
     * loại theo cấu trúc 2 tầng (Khoa → Ngành).
    */
    protected function resolveParentId(?int $parentId, Organization $organization, ?Department $ignore, string $type): ?int
    {
        // Loại bắt buộc phải có cha (Ngành -> Khoa).
        if (Department::requiresParent($type) && $parentId === null) {
            throw ValidationException::withMessages([
                'parent_id' => 'Loại đơn vị "'.Department::typeLabel($type, $organization->vertical()).'" bắt buộc phải có đơn vị cha.',
            ]);
        }

        // Khoa là cấp cao nhất -> KHÔNG được có đơn vị cha.
        if (Department::forbidsParent($type) && $parentId !== null) {
            throw ValidationException::withMessages([
                'parent_id' => 'Loại đơn vị "'.Department::typeLabel($type, $organization->vertical()).'" là cấp cao nhất nên không được có đơn vị cha.',
            ]);
        }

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

        // Đơn vị cha phải đúng loại được phép.
        $allowedTypes = Department::allowedParentTypes($type);

        if ($allowedTypes !== [] && ! in_array((string) $parent->type, $allowedTypes, true)) {
            $expected = collect($allowedTypes)
                ->map(fn (string $allowed): string => Department::typeLabel($allowed, $organization->vertical()))
                ->join(', ');

            throw ValidationException::withMessages([
                'parent_id' => 'Đơn vị cha phải là '.$expected.'.',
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
