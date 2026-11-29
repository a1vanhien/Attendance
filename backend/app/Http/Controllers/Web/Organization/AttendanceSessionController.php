<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\ClassRoom;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Attendance\AttendanceSessionService;
use App\Services\Attendance\GeoFenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Quản lý phiên điểm danh (Giai đoạn 3).
 */
class AttendanceSessionController extends Controller
{
    public function __construct(
        protected AttendanceSessionService $sessions,
        protected GeoFenceService $geoFences,
    ) {}

    public function index(Request $request)
    {
        $organization = $this->organization($request);

        $sessions = AttendanceSession::query()
            ->with(['class'])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = trim((string) $request->input('search'));
                $query->where(function ($inner) use ($search): void {
                    $inner->where('title', 'like', "%{$search}%")
                        ->orWhere('session_code', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('class_id'), fn ($query) => $query->where('class_id', $request->input('class_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('date'), fn ($query) => $query->whereDate('session_date', $request->input('date')))
            ->orderByDesc('session_date')
            ->orderByDesc('start_time')
            ->paginate(config('attendance.per_page', 20))
            ->withQueryString();

        return view('organization.attendance.sessions.index', [
            'organization' => $organization,
            'sessions' => $sessions,
            'classes' => $this->classes($organization),
            'statuses' => ['scheduled', 'open', 'closed', 'cancelled'],
            // Dữ liệu cho modal "Tạo / Sửa phiên điểm danh" (popup trên trang danh sách).
            'methodOptions' => config('attendance.methods'),
            'fences' => $this->geoFences->activeFences((int) $organization->getKey()),
            'rosterClasses' => $this->rosterClasses($request, $organization),
            'sessionFencesJson' => json_encode(
                $this->geoFences->activeFences((int) $organization->getKey())
                    ->map(fn ($f): array => [
                        'name' => $f->name,
                        'latitude' => (float) $f->latitude,
                        'longitude' => (float) $f->longitude,
                        'radius_m' => (int) $f->radius_m,
                        'is_default' => (bool) $f->is_default,
                    ])->values(),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ),
        ]);
    }

    public function create(Request $request)
    {
        $organization = $this->organization($request);

        return view('organization.attendance.sessions.form', [
            'organization' => $organization,
            'session' => null,
            'classes' => $this->classes($organization),
            'availableMethods' => $this->sessions->enabledMethods($organization),
            'methodOptions' => config('attendance.methods'),
            'fences' => $this->geoFences->activeFences((int) $organization->getKey()),
            'rosterClasses' => $this->rosterClasses($request, $organization),
            'selectedParticipants' => [],
        ]);
    }

    /**
     * Danh sách sinh viên tham gia phiên — gom từ NHIỀU lớp.
     *
     * Dùng cho card "Danh sách tham gia": chọn nhiều lớp → lấy sinh viên của
     * tất cả các lớp đó (dedupe theo `member_id` — 1 sinh viên có thể học
     * ở nhiều lớp).
     */
    public function participants(Request $request)
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'class_ids' => ['nullable', 'array'],
            'class_ids.*' => ['integer'],
        ]);

        $classIds = array_values(array_unique(array_map(
            'intval',
            (array) ($data['class_ids'] ?? [])
        )));

        if ($classIds === []) {
            return response()->json(['classes' => [], 'students' => []]);
        }

        // Chỉ nhận lớp thuộc tổ chức và trong phạm vi người dùng được thấy.
        $allowedClassIds = $this->rosterClasses($request, $organization)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $classIds = array_values(array_filter(
            $classIds,
            fn (int $id): bool => in_array($id, $allowedClassIds, true)
        ));

        if ($classIds === []) {
            return response()->json(['classes' => [], 'students' => []]);
        }

        $classes = ClassRoom::query()
            ->where('organization_id', $organization->getKey())
            ->whereIn('id', $classIds)
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        $students = OrganizationMember::query()
            ->where('organization_members.organization_id', $organization->getKey())
            ->where('organization_members.status', 'active')
            ->join('class_members', 'class_members.member_id', '=', 'organization_members.id')
            ->whereIn('class_members.class_id', $classIds)
            ->where('class_members.role', 'student')
            ->orderBy('organization_members.full_name')
            ->get([
                'organization_members.id',
                'organization_members.full_name',
                'organization_members.member_code',
                'organization_members.department_id',
                'class_members.class_id',
            ]);

        // Gom sinh viên theo lớp — 1 sinh viên có thể học ở nhiều lớp.
        $studentsByClass = [];

        foreach ($students as $student) {
            $studentsByClass[(int) $student->class_id][] = [
                'id' => (int) $student->id,
                'full_name' => $student->full_name,
                'member_code' => $student->member_code,
                'department_id' => $student->department_id !== null ? (int) $student->department_id : null,
                'class_id' => (int) $student->class_id,
            ];
        }

        $classPayload = $classes->map(fn (ClassRoom $classroom): array => [
            'id' => (int) $classroom->getKey(),
            'name' => $classroom->name,
            'code' => $classroom->code,
            'students' => $studentsByClass[(int) $classroom->getKey()] ?? [],
        ])->values();

        return response()->json([
            'classes' => $classPayload,
            'students' => $students
                ->unique('id')
                ->map(fn ($student): array => [
                    'id' => (int) $student->id,
                    'full_name' => $student->full_name,
                    'member_code' => $student->member_code,
                    'department_id' => $student->department_id !== null ? (int) $student->department_id : null,
                    'class_id' => (int) $student->class_id,
                ])
                ->values(),
        ]);
    }

    /**
     * Các lớp mà người dùng được phép chọn sinh viên — giới hạn theo phạm vi.
     *
     * @return Collection<int, ClassRoom>
     */
    protected function rosterClasses(Request $request, Organization $organization): Collection
    {
        $actor = $request->user();

        if ($actor === null) {
            return collect();
        }

        $query = ClassRoom::query()
            ->where('organization_id', $organization->getKey())
            ->orderBy('name');

        // Phạm vi đơn vị → chỉ lớp trong khoa của mình + các khoa con.
        $scopeLevel = app(\App\Services\Rbac\RoleScopeResolver::class)->scopeLevel($actor, $organization);

        if ($scopeLevel === 'department') {
            $member = $actor->member;

            if ($member === null || $member->department_id === null) {
                return collect();
            }

            $department = \App\Models\Department::query()
                ->where('organization_id', $organization->getKey())
                ->find($member->department_id);

            if ($department === null) {
                return collect();
            }

            $departmentIds = app(\App\Services\Organization\DepartmentService::class)
                ->descendantIds($department)
                ->push($department->getKey())
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values();

            $query->whereIn('department_id', $departmentIds);
        } elseif ($scopeLevel === 'class') {
        // Phạm vi lớp → chỉ lớp được phân công (hoặc lớp mình chủ nhiệm).
        $memberId = $actor->member?->getKey();

        if ($memberId === null) {
            return collect();
        }

        $query->where(function ($inner) use ($memberId): void {
            $inner->whereHas('teachingAssignments', fn ($q) => $q->where('member_id', $memberId))
                ->orWhere('homeroom_teacher_id', $memberId);
        });
        }

        return $query->get();
    }

    public function store(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $this->validated($request);

        $session = $this->sessions->create(
            $organization,
            $data,
            $request->user()?->getKey(),
        );

        // "Tạo & mở ngay" — sinh viên có thể điểm danh ngay sau khi tạo.
        if ($request->boolean('start_now')) {
            $this->sessions->open($session);
        }

        $message = 'Đã tạo phiên điểm danh "'.$session->title.'" với mã '.$session->session_code.'.';

        if ($request->boolean('start_now')) {
            $message .= ' Phiên đã mở — sinh viên có thể điểm danh ngay.';
        }

        return redirect()
            ->route('organization.attendance.sessions.show', $session)
            ->with('status', $message);
    }

    public function show(Request $request, AttendanceSession $session)
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $session->load(['class']);

        $records = $session->records()
            ->with('member')
            ->orderBy('status')
            ->orderBy('checked_in_at')
            ->paginate(50)
            ->withQueryString();

        return view('organization.attendance.sessions.show', [
            'organization' => $organization,
            'session' => $session,
            'records' => $records,
            'statistics' => $this->sessions->statistics($session),
            'fences' => $this->geoFences->activeFences((int) $organization->getKey()),
            // Thành viên có thể điểm danh trong phiên — dùng cho panel
            // "Ghi điểm danh thủ công" ngay trong trang chi tiết phiên.
            'markableMembers' => $this->markableMembers($organization, $session),
        ]);
    }

    /**
     * Thành viên có thể điểm danh trong phiên: thành viên của lớp (nếu phiên
     * gắn lớp), nếu không gắn lớp thì lấy toàn bộ thành viên đang hoạt động.
     *
     * @return \Illuminate\Support\Collection<int, OrganizationMember>
     */
    protected function markableMembers(Organization $organization, AttendanceSession $session)
    {
        if ($session->class_id !== null) {
            $classroom = ClassRoom::query()
                ->where('organization_id', $organization->getKey())
                ->find($session->class_id);

            if ($classroom !== null) {
                return $classroom->members()
                    ->wherePivot('role', 'student')
                    ->where('organization_members.status', 'active')
                    ->orderBy('organization_members.full_name')
                    ->get();
            }
        }

        return OrganizationMember::query()
            ->where('organization_id', $organization->getKey())
            ->where('status', 'active')
            ->orderBy('full_name')
            ->get();
    }

    public function edit(Request $request, AttendanceSession $session)
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        return view('organization.attendance.sessions.form', [
            'organization' => $organization,
            'session' => $session,
            'classes' => $this->classes($organization),
            'availableMethods' => $this->sessions->enabledMethods($organization),
            'methodOptions' => config('attendance.methods'),
            'fences' => $this->geoFences->activeFences((int) $organization->getKey()),
            'rosterClasses' => $this->rosterClasses($request, $organization),
            'selectedParticipants' => $session->records()
                ->where('status', 'pending')
                ->pluck('member_id')
                ->map(fn ($id): int => (int) $id)
                ->all(),
        ]);
    }

    public function update(Request $request, AttendanceSession $session): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $data = $this->validated($request, $session);

        $session->forceFill([
            'class_id' => $data['class_id'] ?? null,
            'title' => $data['title'],
            'session_date' => $data['session_date'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'] ?? null,
            'late_after_minutes' => $data['late_after_minutes'],
            'allowed_methods' => $this->sessions->normalizeMethods($data['allowed_methods'] ?? []),
            'require_face' => (bool) ($data['require_face'] ?? false),
            'require_gps' => (bool) ($data['require_gps'] ?? false),
            'gps_radius_m' => $data['gps_radius_m'] ?? config('attendance.geofence.default_radius_m'),
            'gps_latitude' => $data['gps_latitude'] ?? null,
            'gps_longitude' => $data['gps_longitude'] ?? null,
            'qr_ttl_seconds' => $data['qr_ttl_seconds'] ?? config('attendance.qr.ttl_seconds'),
        ])->save();

        $this->sessions->syncParticipants($session, $data['participant_ids'] ?? null);

        return redirect()
            ->route('organization.attendance.sessions.show', $session)
            ->with('status', 'Đã cập nhật phiên điểm danh.');
    }

    public function destroy(Request $request, AttendanceSession $session): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $title = $session->title;
        $session->delete();

        return redirect()
            ->route('organization.attendance.sessions.index')
            ->with('status', 'Đã xoá phiên điểm danh "'.$title.'".');
    }

    /**
     * Mở phiên điểm danh.
     */
    public function open(Request $request, AttendanceSession $session): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $this->sessions->open($session);

        return back()->with('status', 'Đã mở phiên điểm danh.');
    }

    /**
     * Đóng phiên điểm danh — tự đánh vắng mặt cho thành viên chưa điểm danh.
     */
    public function close(Request $request, AttendanceSession $session): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $absent = $this->sessions->close($session, $request->user()?->getKey());

        return back()->with('status', 'Đã đóng phiên điểm danh. '.$absent.' thành viên được đánh dấu vắng mặt.');
    }

    /**
     * Huỷ phiên điểm danh.
     */
    public function cancel(Request $request, AttendanceSession $session): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $this->sessions->cancel($session);

        return back()->with('status', 'Đã huỷ phiên điểm danh.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request, ?AttendanceSession $session = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'class_id' => ['nullable', 'integer'],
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
            'participant_ids' => ['nullable', 'array'],
            'participant_ids.*' => ['integer'],
        ], [
            'end_time.after_or_equal' => 'Thời gian kết thúc phải sau thời gian bắt đầu.',
            'allowed_methods.*.in' => 'Phương thức điểm danh không hợp lệ.',
        ]);

        // `allowed_methods` là nguồn duy nhất. `require_face` / `require_gps`
        // được SUY RA từ danh sách phương thức (không còn trường nhập riêng
        // trong form để tránh mâu thuẫn).
        $methods = $this->sessions->normalizeMethods($data['allowed_methods'] ?? []);

        $data['allowed_methods'] = $methods;
        $data['require_face'] = in_array('face', $methods, true);
        $data['require_gps'] = in_array('gps', $methods, true);

        return $data;
    }

    /**
     * @return Collection<int, ClassRoom>
     */
    protected function classes(Organization $organization)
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
