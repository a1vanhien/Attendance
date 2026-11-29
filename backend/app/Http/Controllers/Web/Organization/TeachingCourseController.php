<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\ClassRoom;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\TeachingCourse;
use App\Services\Attendance\AttendanceSessionService;
use App\Services\Attendance\GeoFenceService;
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
 */
class TeachingCourseController extends Controller
{
    public function __construct(
        protected TeachingCourseService $courses,
        protected AttendanceSessionService $sessions,
        protected GeoFenceService $geoFences,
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
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('organization.teaching-courses.index', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'courses' => $courses,
            'statuses' => TeachingCourse::statuses(),
            // Dữ liệu cho modal "Tạo / Sửa khóa học" (popup trên trang danh sách).
            'classes' => $this->courses->assignableClasses($request->user(), $organization),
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

        // Gom sinh viên từ các lớp được chọn ngay khi tạo.
        $added = $this->courses->enrollFromClasses(
            $course,
            $this->resolveClassIds($organization, (array) ($data['classes'] ?? [])),
        );

        return redirect()
            ->route('organization.teaching-courses.show', $course)
            ->with('status', 'Đã tạo khóa học "'.$course->name.'". Đã thêm '.$added.' sinh viên từ các lớp đã chọn.');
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
            'availableMethods' => $this->sessions->enabledMethods($organization),
            'methodOptions' => config('attendance.methods'),
            'fences' => $this->geoFences->activeFences((int) $organization->getKey()),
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

        if (isset($data['classes'])) {
            $this->courses->enrollFromClasses(
                $course,
                $this->resolveClassIds($organization, (array) $data['classes']),
            );
        }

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
     * Gán thêm sinh viên từ các lớp vào khóa học.
     */
    public function enrollMembers(Request $request, TeachingCourse $course): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $course->organization_id === (int) $organization->getKey(), 404);

        $this->authorizeCourse($request, $course);

        $data = $request->validate([
            'classes' => ['required', 'array', 'min:1'],
            'classes.*' => ['string', 'max:50'],
        ], [
            'classes.required' => 'Chọn ít nhất một lớp để gán sinh viên.',
        ]);

        $added = $this->courses->enrollFromClasses(
            $course,
            $this->resolveClassIds($organization, (array) $data['classes']),
        );

        return redirect()
            ->route('organization.teaching-courses.show', $course)
            ->with('status', $added > 0
                ? 'Đã thêm '.$added.' sinh viên vào khóa học.'
                : 'Không có sinh viên mới — các sinh viên đã có trong khóa học.');
    }

    /**
     * Gỡ sinh viên khỏi khóa học.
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
            'allowed_methods' => ['nullable', 'array'],
            'allowed_methods.*' => ['string', 'in:qr,face,gps,manual'],
            'gps_radius_m' => ['nullable', 'integer', 'min:10', 'max:5000'],
            'gps_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'qr_ttl_seconds' => ['nullable', 'integer', 'min:15', 'max:60'],
            'start_now' => ['nullable', 'boolean'],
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
                'qr_ttl_seconds' => $data['qr_ttl_seconds'] ?? config('attendance.qr.ttl_seconds'),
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
     */
    protected function teacher(Request $request, Organization $organization): OrganizationMember
    {
        $user = $request->user();

        $member = $user?->member;

        abort_if($member === null, 403, 'Tài khoản chưa gắn với hồ sơ thành viên của tổ chức.');

        return $member;
    }

    /**
     * @param  array<int, string>  $codes
     * @return array<int, int>
     */
    protected function resolveClassIds(Organization $organization, array $codes): array
    {
        $codes = array_values(array_filter(array_map(
            fn ($value): string => trim((string) $value),
            $codes
        ), fn (string $value): bool => $value !== ''));

        if ($codes === []) {
            return [];
        }

        $ids = array_values(array_filter($codes, 'is_numeric'));

        return ClassRoom::query()
            ->where('organization_id', $organization->getKey())
            ->where(function ($query) use ($codes, $ids): void {
                $query->whereIn('code', $codes);

                if ($ids !== []) {
                    $query->orWhereIn('id', $ids);
                }
            })
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @return array<string, mixed>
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
            'term' => ['nullable', 'string', 'max:50'],
            'academic_year' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', Rule::in(TeachingCourse::statuses())],
            'classes' => ['nullable', 'array'],
            'classes.*' => ['string', 'max:50'],
        ], [
            'code.unique' => 'Mã khóa học đã tồn tại trong tổ chức này.',
            'status.in' => 'Trạng thái khóa học không hợp lệ.',
        ]);

        return $data;
    }

    /**
     * @return Collection<int, ClassRoom>
     */
    protected function classes(Organization $organization): Collection
    {
        return ClassRoom::query()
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
