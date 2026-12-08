<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Web\Concerns\RendersUnpaginatedLists;
use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\ClassRoom;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Attendance\AttendanceSessionService;
use App\Services\Attendance\CheckInReviewService;
use App\Services\Organization\StudentDirectoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Quản lý phiên điểm danh (Giai đoạn 3).
 * /
 */
class AttendanceSessionController extends Controller
{
    use RendersUnpaginatedLists;

    public function __construct(
        protected AttendanceSessionService $sessions,
        protected StudentDirectoryService $directory,
    ) {}

    public function index(Request $request)
    {
        $organization = $this->organization($request);

        $sessions = AttendanceSession::query()
            ->with(['teachingCourse'])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = trim((string) $request->input('search'));
                $query->where(function ($inner) use ($search): void {
                    $inner->where('title', 'like', "%{$search}%")
                        ->orWhere('session_code', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('date'), fn ($query) => $query->whereDate('session_date', $request->input('date')))
            ->orderByDesc('session_date')
            ->orderByDesc('start_time');

        $sessions = $this->listResults($sessions);

        // ------------------------------------------------------------------
        // TAB: "Danh sách phiên" (mặc định) | "Tạo phiên".
        //
        // Form KHÔNG dùng popup (tránh 2 modal chồng lên nhau) — hiển thị
        // ngay trong trang dưới dạng tab.
        //
        // Chỉ có 2 tab: danh sách + tạo. Form SỬA phiên hiện khi bấm "Sửa"
        // ở danh sách (query `?edit={id}`) — dùng chung đúng một partial
        // form với chế độ tạo, không cần tab riêng.
        // ------------------------------------------------------------------
        $editing = null;
        $mode = 'list';

        if ($request->filled('edit')) {
            $editing = AttendanceSession::query()
                ->where('organization_id', $organization->getKey())
                ->find((int) $request->query('edit'));

            if ($editing === null) {
                return redirect()
                    ->route('organization.attendance.sessions.index')
                    ->with('status', 'Không tìm thấy phiên điểm danh cần sửa.');
            }

            $mode = 'edit';
        } elseif ($request->query('tab') === 'create') {
            $mode = 'create';
        }

        $canCreate = $request->user()?->can('attendance.sessions.create') ?? false;
        $canUpdate = $request->user()?->can('attendance.sessions.update') ?? false;

        // Chỉ cho mở chế độ tạo/sửa khi có quyền tương ứng.
        if ($mode === 'create' && ! $canCreate) {
            $mode = 'list';
        }

        if ($mode === 'edit' && ! $canUpdate) {
            return redirect()
                ->route('organization.attendance.sessions.index')
                ->with('status', 'Bạn không có quyền sửa phiên điểm danh.');
        }

        // Sinh viên đang tham gia phiên (dùng cho chế độ sửa): cần cả
        // id + họ tên để hiển thị danh sách tham gia.
        $selectedParticipants = $editing !== null
            ? $this->participantDetails($organization, $editing)
            : [];

        return view('organization.attendance.sessions.index', [
            'organization' => $organization,
            'sessions' => $sessions,
            'statuses' => ['scheduled', 'open', 'closed', 'cancelled'],
            // Chế độ hiển thị: list | create | edit
            'mode' => $mode,
            'editing' => $editing,
            // Dữ liệu cho form tạo / sửa phiên (hiển thị trong tab).
            'methodOptions' => config('attendance.methods'),
            'rosterClasses' => $this->rosterClasses($request, $organization),
            'departments' => $this->directory->departments($organization),
            'selectedParticipants' => $selectedParticipants,
        ]);
    }

    /**
     * Danh sách sinh viên tham gia phiên — gom từ NHIỀU lớp.
     *
     * Dùng cho card "Danh sách tham gia": chọn nhiều lớp → lấy sinh viên của
     * tất cả các lớp đó (dedupe theo `member_id` — 1 sinh viên có thể học
     * ở nhiều lớp).
     * /
     */
    public function participants(Request $request)
    {
        $organization = $this->organization($request);

        // Lớp được phép chọn sinh viên (giới hạn theo phạm vi người dùng).
        $allowedClasses = $this->rosterClasses($request, $organization);

        // Dùng MODULE DÙNG CHUNG (`StudentDirectoryService`) — cùng với
        // popup "Thêm sinh viên vào khóa học".
        $filters = $this->directory->filters($request);

        $students = $this->directory->students(
            $organization,
            $allowedClasses,
            [],
            $filters['class_id'],
            $filters['department_id'],
            $filters['search'],
        );

        return response()->json([
            'classes' => $this->directory->classes($allowedClasses),
            'students' => $students,
        ]);
    }

    /**
     * Các lớp mà người dùng được phép chọn sinh viên — giới hạn theo phạm vi.
     *
     * @return Collection<int, ClassRoom>
     * /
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

        $session->load(['teachingCourse']);

        // ------------------------------------------------------------------
        // LƯỚI trạng thái điểm danh.
        //
        // Bộ lọc:
        //   search — tìm theo tên / mã sinh viên
        //   status — lọc theo trạng thái (present/late/absent/excused/pending)
        //   view   — cách hiển thị ô: 'detail' (tên + ảnh) | 'avatar' (chỉ ảnh)
        // ------------------------------------------------------------------
        $search = trim((string) $request->query('search', ''));
        $statusFilter = (string) $request->query('status', '');
        $viewMode = $request->query('view') === 'avatar' ? 'avatar' : 'detail';

        $query = $session->records()->with('member');

        if ($search !== '') {
            $query->whereHas('member', function ($inner) use ($search): void {
                // GĐ9 (C-01): `full_name` đã bị xoá khỏi bảng
                // `organization_members` → tìm trong `users` (nguồn duy nhất).
                $inner->where('member_code', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($userQuery) => $userQuery
                        ->where('name', 'like', "%{$search}%"));
            });
        }

        if (in_array($statusFilter, ['present', 'late', 'absent', 'excused', 'pending'], true)) {
            $query->where('attendance_records.status', $statusFilter);
        }

        // Sắp xếp CỐ ĐỊNH theo tên sinh viên (không theo trạng thái) để
        // các ô lưới KHÔNG bị xáo trộn khi vừa điểm danh xong.
        // Dùng `join` + `select` để chỉ lấy cột của attendance_records
        // (tránh cột `status` bị trùng với organization_members).
        //
        // GĐ9 (C-01): tên nằm ở bảng `users` (đã xoá `organization_members.full_name`).
        $recordsQuery = $query
            ->join('organization_members', 'organization_members.id', '=', 'attendance_records.member_id')
            ->join('users', 'users.id', '=', 'organization_members.user_id')
            ->orderBy('users.name')
            ->orderBy('organization_members.member_code')
            ->orderBy('attendance_records.member_id')
            ->select('attendance_records.*');

        // Chế độ "chỉ ảnh": ô gọn nên hiển thị TẤT CẢ sinh viên, không chia
        // trang — người dùng xem được toàn bộ danh sách trong 1 màn hình.
        if ($viewMode === 'avatar') {
            $records = $recordsQuery->get();
            $recordsTotal = $records->count();
            $recordsHasPages = false;
        } else {
            $records = $recordsQuery->paginate(60)->withQueryString();
            $recordsTotal = (int) $records->total();
            $recordsHasPages = $records->hasPages();
        }

        $statistics = $this->sessions->statistics($session);
        $methodStatistics = $this->sessions->methodStatistics($session);

        // Yêu cầu xác nhận thủ công đang chờ (điểm danh không đạt tự động).
        $pendingReviews = app(CheckInReviewService::class)->pendingForSession($session);

        return view('organization.attendance.sessions.show', [
            'organization' => $organization,
            'session' => $session,
            'records' => $records,
            'recordsTotal' => $recordsTotal,
            'recordsHasPages' => $recordsHasPages,
            'statistics' => $statistics,
            'methodStatistics' => $methodStatistics,
            'pendingReviews' => $pendingReviews,
            // Bộ lọc lưới (để giữ lại khi chuyển trang / bấm ô trạng thái).
            'gridSearch' => $search,
            'gridStatus' => $statusFilter,
            'gridViewMode' => $viewMode,
            // Dữ liệu biểu đồ tròn (JSON cho Chart.js).
            'donutLabelsJson' => json_encode([
                'Đúng giờ',
                'Đi muộn',
                'Vắng không phép',
                'Vắng có phép',
                'Chưa điểm danh',
            ], JSON_UNESCAPED_UNICODE),
            'donutDataJson' => json_encode([
                (int) $statistics['present'],
                (int) $statistics['late'],
                (int) $statistics['absent'],
                (int) $statistics['excused'],
                (int) $statistics['pending'],
            ]),
        ]);
    }

    /**
     * Sinh viên đang tham gia phiên (id + họ tên) — dùng để hiển thị danh
     * sách tham gia khi sửa phiên.
     *
     * @return array<int, array{id: int, full_name: string}>
     * /
     */
    protected function participantDetails(Organization $organization, AttendanceSession $session): array
    {
        $memberIds = $session->records()
            ->where('status', 'pending')
            ->pluck('member_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if ($memberIds === []) {
            return [];
        }

        return OrganizationMember::query()
            // GĐ9 (C-01): tên nằm ở `users` → cần join để lấy `full_name`.
            // Phải qualify tên cột vì `organization_id` / `id` tồn tại ở CẢ HAI
            // bảng (`users` cũng có `organization_id`).
            ->join('users', 'users.id', '=', 'organization_members.user_id')
            ->where('organization_members.organization_id', $organization->getKey())
            ->whereIn('organization_members.id', $memberIds)
            ->select(['organization_members.id', 'users.name as full_name'])
            ->get()
            ->map(fn (OrganizationMember $member): array => [
                'id' => (int) $member->getKey(),
                'full_name' => (string) $member->full_name,
            ])
            ->sortBy('full_name')
            ->values()
            ->all();
    }

    public function update(Request $request, AttendanceSession $session): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $data = $this->validated($request, $session);

        $session->forceFill([
            'title' => $data['title'],
            'session_date' => $data['session_date'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'] ?? null,
            'late_after_minutes' => $data['late_after_minutes'],
            'require_face' => (bool) ($data['require_face'] ?? false),
            'require_gps' => (bool) ($data['require_gps'] ?? false),
            'gps_radius_m' => $data['gps_radius_m'] ?? config('attendance.geofence.default_radius_m'),
            'gps_latitude' => $data['gps_latitude'] ?? null,
            'gps_longitude' => $data['gps_longitude'] ?? null,
            // TTL mã QR (giảng viên tuỳ chỉnh theo phiên).
            'qr_ttl_seconds' => $data['qr_ttl_seconds']
                ?? config('attendance.qr.ttl_seconds', 30),
        ])->save();

        // GĐ9 (C-04): phương thức được phép nằm ở bảng con
        // `attendance_session_methods` (cột CSV đã bị xoá).
        $this->sessions->syncMethods(
            $session,
            $this->sessions->normalizeMethods($data['allowed_methods'] ?? [])
        );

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
     * /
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
     *
     * KHÔNG đóng được khi còn yêu cầu xác nhận thủ công đang chờ — phải
     * xử lý hết các yêu cầu này trước (duyệt hoặc từ chối) thì mới đóng
     * được phiên, nếu không các thành viên gửi yêu cầu sẽ mất phiếu.
     * /
     */
    public function close(Request $request, AttendanceSession $session): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        // Chặn đóng phiên khi còn yêu cầu xác nhận chưa xử lý.
        $pendingReviews = app(CheckInReviewService::class)->pendingCountForSession($session);

        if ($pendingReviews > 0) {
            return back()->with(
                'error',
                'Còn '.$pendingReviews.' yêu cầu xác nhận điểm danh chưa được xử lý. '
                .'Vui lòng duyệt hoặc từ chối các yêu cầu này trước khi đóng phiên.'
            );
        }

        $absent = $this->sessions->close($session, $request->user()?->getKey());

        return back()->with('status', 'Đã đóng phiên điểm danh. '.$absent.' thành viên được đánh dấu vắng mặt.');
    }

    /**
     * Huỷ phiên điểm danh.
     * /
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
     * /
     */
    protected function validated(Request $request, ?AttendanceSession $session = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'session_date' => ['required', 'date'],
            'start_time' => ['required', 'date'],
            'end_time' => ['nullable', 'date', 'after_or_equal:start_time'],
            'late_after_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            // BẮT BUỘC chọn ít nhất 1 phương thức điểm danh.
            'allowed_methods' => ['required', 'array', 'min:1'],
            'allowed_methods.*' => ['string', 'in:qr,face,gps,manual'],
            // TTL của mã QR (giảng viên tuỳ chỉnh trên màn hình trực tiếp).
            'qr_ttl_seconds' => [
                'nullable',
                'integer',
                'min:'.(int) config('attendance.qr.min_ttl_seconds', 10),
                'max:'.(int) config('attendance.qr.max_ttl_seconds', 300),
            ],
            'gps_radius_m' => ['nullable', 'integer', 'min:10', 'max:5000'],
            'gps_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'participant_ids' => ['nullable', 'array'],
            'participant_ids.*' => ['integer'],
        ], [
            'end_time.after_or_equal' => 'Thời gian kết thúc phải sau thời gian bắt đầu.',
            'allowed_methods.in' => 'Phương thức điểm danh không hợp lệ.',
            'allowed_methods.required' => 'Phải chọn ít nhất một phương thức điểm danh.',
            'allowed_methods.min' => 'Phải chọn ít nhất một phương thức điểm danh.',
        ]);

        // `allowed_methods` là nguồn duy nhất. `require_face` / `require_gps`
        // được SUY RA từ danh sách phương thức (không còn trường nhập riêng
        // trong form để tránh mâu thuẫn).
        $methods = $this->sessions->normalizeMethods($data['allowed_methods'] ?? []);

        $data['allowed_methods'] = $methods;
        $data['require_face'] = in_array('face', $methods, true);
        $data['require_gps'] = in_array('gps', $methods, true);

        // Chọn phương thức GPS → BẮT BUỘC phải có vị trí (toạ độ) của phiên.
        // Nếu không có, sinh viên không bao giờ đạt điều kiện điểm danh GPS.
        if ($data['require_gps']) {
            $hasLatitude = $data['gps_latitude'] ?? null;
            $hasLongitude = $data['gps_longitude'] ?? null;

            if ($hasLatitude === null || $hasLongitude === null) {
                $validator = Validator::make($data, [
                    'gps_latitude' => ['required'],
                ], [
                    'gps_latitude.required' => 'Phương thức điểm danh GPS yêu cầu phải chọn vị trí điểm danh.',
                ]);

                throw new ValidationException($validator);
            }
        }

        return $data;
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
