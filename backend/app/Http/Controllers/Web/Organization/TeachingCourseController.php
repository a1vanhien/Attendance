<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Web\Concerns\RendersUnpaginatedLists;
use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\ClassRoom;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\TeachingCourse;
use App\Services\Attendance\AttendanceSessionService;
use App\Services\Organization\StudentDirectoryService;
use App\Services\Organization\TeachingCourseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * KHÓA HỌC do giảng viên quản lý.
 *
 * Mỗi khóa học gom sinh viên từ nhiều lớp học khác nhau; phiên điểm danh
 * được mở trực tiếp từ trang chi tiết khóa học.
 * /
 */
class TeachingCourseController extends Controller
{
    use RendersUnpaginatedLists;

    public function __construct(
        protected TeachingCourseService $courses,
        protected AttendanceSessionService $sessions,
        protected StudentDirectoryService $directory,
    ) {}

    public function index(Request $request)
    {
        $organization = $this->organization($request);

        $courses = $this->courses->scope(
            TeachingCourse::query()->with(['teacher', 'sessions']),
            $request->user(),
        )
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = trim((string) $request->input('search'));
                $query->where(function ($inner) use ($search): void {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('class_id'), function ($query) use ($request): void {
                $classId = (int) $request->input('class_id');

                if ($classId > 0) {
                    // Lớp gốc của sinh viên trong khóa học.
                    $query->whereHas('memberLinks', fn ($q) => $q->where('source_class_id', $classId));
                }
            })
            ->when($request->filled('from'), function ($query) use ($request): void {
                $query->whereDate('start_date', '>=', $request->input('from'));
            })
            ->when($request->filled('to'), function ($query) use ($request): void {
                $query->whereDate('end_date', '<=', $request->input('to'));
            })
            ->orderByDesc('created_at');

        $courses = $this->listResults($courses);

        return view('organization.teaching-courses.index', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'courses' => $courses,
            'statuses' => TeachingCourse::statuses(),
            // Dữ liệu cho form tạo / sửa khóa học.
            'classes' => $this->courses->assignableClasses($request->user(), $organization),
            // Bộ lọc "lớp" trên danh sách (dùng để lọc theo lớp gốc).
            'filterClasses' => $this->courses->assignableClasses($request->user(), $organization),
            // Khoa / đơn vị — cho bộ lọc trong danh sách và popup thêm sinh viên.
            'departments' => $this->departments($organization),
        ]);
    }

    public function create(Request $request)
    {
        $organization = $this->organization($request);

        return view('organization.teaching-courses.form', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'course' => null,
            'statuses' => TeachingCourse::statuses(),
            'classes' => $this->courses->assignableClasses($request->user(), $organization),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);
        $teacher = $this->teacher($request, $organization);

        $data = $this->validated($request, $organization);

        $course = $this->courses->create($organization, $teacher, $data);

        return redirect()
            ->route('organization.teaching-courses.show', $course)
            ->with('status', 'Đã tạo khóa học "'.$course->name.'". Thêm sinh viên từ nút "Thêm sinh viên".');
    }

    public function show(Request $request, TeachingCourse $course)
    {
        $organization = $this->organization($request);

        abort_unless((int) $course->organization_id === (int) $organization->getKey(), 404);

        $this->authorizeCourse($request, $course);

        $course->load(['teacher', 'sessions']);

        $members = $course->members()
            ->with('department')
            ->orderBy('full_name')
            ->get();

        return view('organization.teaching-courses.show', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'course' => $course,
            'members' => $members,
            'classes' => $this->courses->assignableClasses($request->user(), $organization),
            // Khoa / đơn vị — cho bộ lọc trong popup thêm sinh viên.
            'departments' => $this->departments($organization),
            'availableMethods' => $this->sessions->enabledMethods($organization),
            'methodOptions' => config('attendance.methods'),
            'statuses' => TeachingCourse::statuses(),
        ]);
    }

    public function edit(Request $request, TeachingCourse $course)
    {
        $organization = $this->organization($request);

        abort_unless((int) $course->organization_id === (int) $organization->getKey(), 404);

        $this->authorizeCourse($request, $course);

        return view('organization.teaching-courses.form', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'course' => $course,
            'statuses' => TeachingCourse::statuses(),
            'classes' => $this->courses->assignableClasses($request->user(), $organization),
        ]);
    }

    public function update(Request $request, TeachingCourse $course): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $course->organization_id === (int) $organization->getKey(), 404);

        $this->authorizeCourse($request, $course);

        $data = $this->validated($request, $organization, $course);

        $this->courses->update($course, $data);

        return redirect()
            ->route('organization.teaching-courses.show', $course)
            ->with('status', 'Đã cập nhật khóa học "'.$course->name.'".');
    }

    public function destroy(Request $request, TeachingCourse $course): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $course->organization_id === (int) $organization->getKey(), 404);

        $this->authorizeCourse($request, $course);

        $name = $course->name;
        $course->delete();

        return redirect()
            ->route('organization.teaching-courses.index')
            ->with('status', 'Đã xoá khóa học "'.$name.'".');
    }

    /**
     * Gán sinh viên CHỌN CỤ THỂ vào khóa học.
     *
     * Dùng cho popup "Thêm sinh viên vào khóa học": người dùng tích chọn từng
     * sinh viên trong danh sách (đã lọc theo lớp / khoa).
     * /
     */
    public function enrollMembers(Request $request, TeachingCourse $course): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $course->organization_id === (int) $organization->getKey(), 404);

        $this->authorizeCourse($request, $course);

        $data = $request->validate([
            'member_ids' => ['required', 'array', 'min:1'],
            'member_ids.*' => ['integer'],
        ], [
            'member_ids.required' => 'Chọn ít nhất một sinh viên để thêm vào khóa học.',
        ]);

        $added = $this->courses->enrollMembers(
            $course,
            array_map('intval', (array) $data['member_ids']),
        );

        return redirect()
            ->route('organization.teaching-courses.show', $course)
            ->with('status', $added > 0
                ? 'Đã thêm '.$added.' sinh viên vào khóa học.'
                : 'Không có sinh viên mới — các sinh viên đã có trong khóa học.');
    }

    /**
     * Danh sách sinh viên để gom vào khóa học (JSON) — nguồn cho popup
     * "Thêm sinh viên vào khóa học".
     *
     * Hỗ trợ lọc:
     * - `search`   : tìm theo họ tên / mã sinh viên.
     * - `class_id` : chỉ sinh viên thuộc lớp này.
     * - `department_id`: chỉ sinh viên thuộc khoa / đơn vị này.
     *
     * Chỉ trả về sinh viên thuộc phạm vi lớp mà người dùng được phép gom.
     * /
     */
    public function availableMembers(Request $request, TeachingCourse $course)
    {
        $organization = $this->organization($request);

        abort_unless((int) $course->organization_id === (int) $organization->getKey(), 404);

        $this->authorizeCourse($request, $course);

        // Phạm vi lớp được phép gom (theo cấu hình của tổ chức).
        $allowedClasses = $this->courses->assignableClasses($request->user(), $organization);

        // Sinh viên đã có trong khóa học (để UI disable checkbox).
        $existing = $course->memberLinks()->pluck('member_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        // Dùng MODULE DÙNG CHUNG để truy vấn danh sách sinh viên.
        $filters = $this->directory->filters($request);

        $students = $this->directory->students(
            $organization,
            $allowedClasses,
            $existing,
            $filters['class_id'],
            $filters['department_id'],
            $filters['search'],
        );

        return response()->json([
            'students' => $students,
            'classes' => $this->directory->classes($allowedClasses),
        ]);
    }

    /**
     * Gỡ sinh viên khỏi khóa học.
     * /
     */
    public function removeMember(Request $request, TeachingCourse $course, OrganizationMember $member): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $course->organization_id === (int) $organization->getKey(), 404);

        $this->authorizeCourse($request, $course);

        abort_unless((int) $member->organization_id === (int) $organization->getKey(), 404);

        $this->courses->removeMember($course, $member);

        return redirect()
            ->route('organization.teaching-courses.show', $course)
            ->with('status', 'Đã gỡ "'.$member->full_name.'" khỏi khóa học.');
    }

    /**
     * Mở phiên điểm danh TRỰC TIẾP từ khóa học.
     * /
     */
    public function openSession(Request $request, TeachingCourse $course): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $course->organization_id === (int) $organization->getKey(), 404);

        $this->authorizeCourse($request, $course);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'session_date' => ['required', 'date'],
            'start_time' => ['required', 'date'],
            'end_time' => ['nullable', 'date', 'after_or_equal:start_time'],
            'late_after_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            // BẮT BUỘC chọn ít nhất 1 phương thức điểm danh.
            'allowed_methods' => ['required', 'array', 'min:1'],
            'allowed_methods.*' => ['string', 'in:face,gps,manual'],
            'gps_radius_m' => ['nullable', 'integer', 'min:10', 'max:5000'],
            'gps_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'start_now' => ['nullable', 'boolean'],
        ], [
            'allowed_methods.required' => 'Phải chọn ít nhất một phương thức điểm danh.',
            'allowed_methods.min' => 'Phải chọn ít nhất một phương thức điểm danh.',
        ]);

        $methods = $this->sessions->normalizeMethods($data['allowed_methods'] ?? []);

        $session = $this->sessions->create(
            $organization,
            [
                'teaching_course_id' => $course->getKey(),
                'class_id' => null,
                'title' => $data['title'],
                'session_date' => $data['session_date'],
                'start_time' => $data['start_time'],
                'end_time' => $data['end_time'] ?? null,
                'late_after_minutes' => $data['late_after_minutes'] ?? config('attendance.session.default_late_after_minutes'),
                'allowed_methods' => $methods,
                'require_face' => in_array('face', $methods, true),
                'require_gps' => in_array('gps', $methods, true),
                'gps_radius_m' => $data['gps_radius_m'] ?? config('attendance.geofence.default_radius_m'),
                'gps_latitude' => $data['gps_latitude'] ?? null,
                'gps_longitude' => $data['gps_longitude'] ?? null,
            ],
            $request->user()?->getKey(),
        );

        if ($request->boolean('start_now')) {
            $this->sessions->open($session);
        }

        return redirect()
            ->route('organization.attendance.sessions.show', $session)
            ->with('status', 'Đã tạo phiên điểm danh "'.$session->title.'" cho khóa học "'.$course->name.'".');
    }

    /**
     * Danh sách phiên của khóa học (dùng cho AJAX / refresh).
     * /
     */
    public function sessions(Request $request, TeachingCourse $course)
    {
        $organization = $this->organization($request);

        abort_unless((int) $course->organization_id === (int) $organization->getKey(), 404);

        $this->authorizeCourse($request, $course);

        return response()->json(
            AttendanceSession::query()
                ->where('teaching_course_id', $course->getKey())
                ->orderByDesc('session_date')
                ->get(['id', 'title', 'session_code', 'status', 'session_date', 'start_time'])
        );
    }

    /**
     * Chỉ chủ khóa học (giảng viên) hoặc quản trị tổ chức được phép thao tác.
     * /
     */
    protected function authorizeCourse(Request $request, TeachingCourse $course): void
    {
        $user = $request->user();

        if ($user?->can('organization.members.manage')) {
            return;
        }

        $memberId = $user?->member?->getKey();

        abort_if(
            $memberId === null || (int) $course->teacher_member_id !== (int) $memberId,
            403,
            'Bạn không có quyền thao tác trên khóa học này.',
        );
    }

    /**
     * Hồ sơ giảng viên sở hữu khóa học (mặc định là người đang đăng nhập).
     * /
     */
    protected function teacher(Request $request, Organization $organization): OrganizationMember
    {
        $user = $request->user();

        $member = $user?->member;

        abort_if($member === null, 403, 'Tài khoản chưa gắn với hồ sơ thành viên của tổ chức.');

        return $member;
    }

    /**
     * @return array<string, mixed>
     * /
     */
    protected function validated(Request $request, Organization $organization, ?TeachingCourse $course = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'code' => [
                'nullable', 'string', 'max:60',
                Rule::unique('teaching_courses', 'code')
                    ->where('organization_id', $organization->getKey())
                    ->ignore($course?->getKey()),
            ],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'status' => ['nullable', Rule::in(TeachingCourse::statuses())],
        ], [
            'code.unique' => 'Mã khóa học đã tồn tại trong tổ chức này.',
            'status.in' => 'Trạng thái khóa học không hợp lệ.',
            'end_date.after_or_equal' => 'Ngày kết thúc phải sau hoặc bằng ngày bắt đầu.',
        ]);

        return $data;
    }

    /**
     * Danh sách khoa / đơn vị của tổ chức (cho bộ lọc sinh viên).
     *
     * @return Collection<int, Department>
     * /
     */
    protected function departments(Organization $organization): Collection
    {
        return Department::query()
            ->where('organization_id', $organization->getKey())
            ->orderBy('sort_order')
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
