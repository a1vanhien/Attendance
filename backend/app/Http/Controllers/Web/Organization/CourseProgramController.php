<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Web\Concerns\RendersUnpaginatedLists;
use App\Http\Controllers\Controller;
use App\Models\CourseProgram;
use App\Models\Organization;
use App\Services\Organization\CourseProgramService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Quản lý KHÓA (chương trình đào tạo).
 *
 * Khóa có: tên + ngày bắt đầu + ngày kết thúc.
 *
 * - Khi khóa kết thúc -> sinh viên trong các lớp của khóa được đánh dấu tốt nghiệp.
 * - Xoá khóa -> xoá luôn các lớp gắn theo + sinh viên trong đó.
 */
class CourseProgramController extends Controller
{
    use RendersUnpaginatedLists;

    public function __construct(
        protected CourseProgramService $coursePrograms,
    ) {}

    public function index(Request $request)
    {
        $organization = $this->organization($request);

        $programs = CourseProgram::query()
            ->withCount(['classes', 'members'])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = trim((string) $request->input('search'));
                $query->where('name', 'like', "%{$search}%");
            })
            ->when($request->filled('status'), function ($query) use ($request): void {
                match ($request->input('status')) {
                    'ended' => $query->ended(),
                    'active' => $query->where(function ($inner): void {
                        $inner->whereNull('end_date')
                            ->orWhereDate('end_date', '>=', now()->toDateString());
                    }),
                    default => null,
                };
            })
            ->orderByDesc('start_date')
            ->orderBy('name');

        $programs = $this->listResults($programs);

        return view('organization.course-programs.index', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'programs' => $programs,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $this->validated($request, $organization);

        $program = CourseProgram::create([
            'organization_id' => $organization->getKey(),
            'name' => $data['name'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'is_active' => $data['is_active'] ?? true,
        ]);

        // Khóa đã kết thúc ngay -> đánh dấu tốt nghiệp cho thành viên (nếu có).
        $graduated = $this->coursePrograms->markGraduated($program);

        return redirect()
            ->route('organization.course-programs.index')
            ->with('status', 'Đã thêm khóa "'.$data['name'].'"'.($graduated > 0 ? ' và đánh dấu tốt nghiệp '.$graduated.' tài khoản.' : '.'));
    }

    public function update(Request $request, CourseProgram $courseProgram): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $courseProgram->organization_id === (int) $organization->getKey(), 404);

        $data = $this->validated($request, $organization, $courseProgram);

        $courseProgram->forceFill([
            'name' => $data['name'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'is_active' => $data['is_active'] ?? true,
        ])->save();

        // Khóa vừa được kéo về ngày kết thúc trong quá khứ -> đánh dấu tốt nghiệp.
        $graduated = $this->coursePrograms->markGraduated($courseProgram);

        return redirect()
            ->route('organization.course-programs.index')
            ->with('status', 'Đã cập nhật khóa "'.$data['name'].'"'.($graduated > 0 ? ' và đánh dấu tốt nghiệp '.$graduated.' tài khoản.' : '.'));
    }

    public function destroy(Request $request, CourseProgram $courseProgram): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $courseProgram->organization_id === (int) $organization->getKey(), 404);

        $name = (string) $courseProgram->name;
        $result = $this->coursePrograms->deleteWithCascade($courseProgram);

        $message = 'Đã xoá khóa "'.$name.'".';

        if ($result['classes'] > 0 || $result['members'] > 0) {
            $message .= sprintf(
                ' Đã xoá kèm %d lớp và %d tài khoản.',
                $result['classes'],
                $result['members'],
            );
        }

        return redirect()
            ->route('organization.course-programs.index')
            ->with('status', $message);
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request, Organization $organization, ?CourseProgram $ignore = null): array
    {
        return $request->validate([
            'name' => [
                'required', 'string', 'max:190',
                Rule::unique('course_programs', 'name')
                    ->where('organization_id', $organization->getKey())
                    ->where('start_date', $request->input('start_date'))
                    ->ignore($ignore?->getKey()),
            ],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Vui lòng nhập tên khóa.',
            'name.unique' => 'Đã có khóa trùng tên bắt đầu từ ngày này.',
            'start_date.required' => 'Vui lòng chọn ngày bắt đầu.',
            'end_date.required' => 'Vui lòng chọn ngày kết thúc.',
            'end_date.after_or_equal' => 'Ngày kết thúc phải sau hoặc bằng ngày bắt đầu.',
        ]);
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
