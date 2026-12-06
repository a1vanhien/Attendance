<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Web\Concerns\RendersUnpaginatedLists;
use App\Http\Controllers\Controller;
use App\Models\ClassRoom;
use App\Models\Course;
use App\Models\Department;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Quản lý khóa học / môn học.
 * /
 */
class CourseController extends Controller
{
    use RendersUnpaginatedLists;

    public function index(Request $request)
    {
        $organization = $this->organization($request);

        $courses = Course::query()
            ->with('department')
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = trim((string) $request->input('search'));
                $query->where(function ($inner) use ($search): void {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->input('type')))
            ->when($request->filled('department_id'), fn ($query) => $query->where('department_id', $request->input('department_id')))
            ->orderBy('name');

        $courses = $this->listResults($courses);

        return view('organization.courses.index', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'courses' => $courses,
            'departments' => $this->departments($organization),
            'types' => Course::types($organization->vertical()),
        ]);
    }

    public function create(Request $request)
    {
        $organization = $this->organization($request);

        return view('organization.courses.form', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'course' => null,
            'departments' => $this->departments($organization),
            'types' => Course::types($organization->vertical()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $this->validated($request, $organization);

        Course::create([
            'organization_id' => $organization->getKey(),
            'department_id' => $data['department_id'] ?? null,
            'code' => $data['code'],
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'credit_hours' => $data['credit_hours'] ?? null,
            'type' => $data['type'],
            'is_active' => $data['is_active'] ?? true,
        ]);

        return redirect()
            ->route('organization.courses.index')
            ->with('status', 'Đã thêm khóa học "'.$data['name'].'".');
    }

    public function edit(Request $request, Course $course)
    {
        $organization = $this->organization($request);

        abort_unless((int) $course->organization_id === (int) $organization->getKey(), 404);

        return view('organization.courses.form', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'course' => $course,
            'departments' => $this->departments($organization),
            'types' => Course::types($organization->vertical()),
        ]);
    }

    public function update(Request $request, Course $course): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $course->organization_id === (int) $organization->getKey(), 404);

        $data = $this->validated($request, $organization, $course);

        $course->forceFill([
            'department_id' => $data['department_id'] ?? null,
            'code' => $data['code'],
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'credit_hours' => $data['credit_hours'] ?? null,
            'type' => $data['type'],
            'is_active' => $data['is_active'] ?? true,
        ])->save();

        return redirect()
            ->route('organization.courses.index')
            ->with('status', 'Đã cập nhật khóa học "'.$data['name'].'".');
    }

    public function destroy(Request $request, Course $course): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $course->organization_id === (int) $organization->getKey(), 404);

        $hasClasses = ClassRoom::query()
            ->where('course_id', $course->getKey())
            ->exists();

        if ($hasClasses) {
            return back()->with('error', 'Không thể xoá khóa học còn lớp học tham chiếu.');
        }

        $name = $course->name;
        $course->delete();

        return redirect()
            ->route('organization.courses.index')
            ->with('status', 'Đã xoá khóa học "'.$name.'".');
    }

    /**
     * @return array<string, mixed>
     * /
     */
    protected function validated(Request $request, Organization $organization, ?Course $ignore = null): array
    {
        return $request->validate([
            'code' => [
                'required', 'string', 'max:50',
                Rule::unique('courses', 'code')
                    ->where('organization_id', $organization->getKey())
                    ->ignore($ignore?->getKey()),
            ],
            'name' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:1000'],
            'credit_hours' => ['nullable', 'integer', 'min:0', 'max:100'],
            'type' => ['required', Rule::in(Course::types($organization->vertical()))],
            'department_id' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'code.unique' => 'Mã khóa học đã tồn tại trong tổ chức này.',
        ]);
    }

    /**
     * @return Collection<int, Department>
     * /
     */
    protected function departments(Organization $organization)
    {
        return Department::query()
            ->where('organization_id', $organization->getKey())
            ->orderBy('name')
            ->get();
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
