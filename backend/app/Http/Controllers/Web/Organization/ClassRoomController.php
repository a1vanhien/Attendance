<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Web\Concerns\RendersUnpaginatedLists;
use App\Http\Controllers\Controller;
use App\Models\ClassRoom;
use App\Models\CourseProgram;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\TeachingAssignment;
use App\Services\Attendance\AttendanceSessionService;
use App\Services\Organization\ClassAssignmentPolicy;
use App\Services\Organization\CourseProgramService;
use App\Services\Organization\MemberManagementService;
use App\Services\Organization\MemberService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Quản lý lớp học (lớp sinh hoạt của một khóa học trong một học kỳ).
 * /
 */
class ClassRoomController extends Controller
{
    use RendersUnpaginatedLists;

    public function __construct(
        protected AttendanceSessionService $sessions,
        protected MemberService $memberService,
        protected MemberManagementService $memberManagement,
    ) {}

    public function index(Request $request)
    {
        $organization = $this->organization($request);

        $classes = ClassRoom::query()
            ->with(['department.parent', 'courseProgram', 'course', 'homeroomTeacher', 'teachingAssignments.member'])
            ->withCount('members')
            ->when(! $request->user()?->can('organization.members.manage'), function ($query) use ($request): void {
                // Giảng viên chỉ thấy lớp mình được phân công phụ trách.
                $memberId = $request->user()?->member?->getKey();

                if ($memberId === null) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereHas('teachingAssignments', fn ($q) => $q->where('member_id', $memberId));
                }
            })
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = trim((string) $request->input('search'));
                $query->where(function ($inner) use ($search): void {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('department_id'), fn ($query) => $query->where('department_id', $request->input('department_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->orderBy('name');

        $classes = $this->listResults($classes);

        return view('organization.classes.index', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'classes' => $classes,
            'departments' => $this->departments($organization),
            // Form tạo/sửa lớp: chọn Khoa trước, rồi lọc ra Ngành thuộc khoa đó.
            'faculties' => $this->faculties($organization),
            'majors' => $this->majors($organization),
            // Khóa học (chương trình đào tạo) mà lớp thuộc về.
            'coursePrograms' => $this->coursePrograms($organization),
            'statuses' => ClassRoom::statuses(),
            // Dữ liệu cho modal "Thêm / Sửa lớp học" (popup trên trang danh sách).
            'teachers' => $this->teachers($organization),
            // Khoa — dùng cho form "Thêm sinh viên" trong modal thành viên lớp.
            'memberDepartments' => $this->departments($organization),
            // Dữ liệu cho modal "Mở phiên điểm danh" — giảng viên không cần
            // rời trang Quản lý lớp học.
            'attendanceMethods' => $this->sessions->enabledMethods($organization),
            'methodOptions' => config('attendance.methods'),
            'defaultMethods' => $this->sessions->defaultMethods($organization),
            'defaultRadius' => (int) config('attendance.geofence.default_radius_m', 150),
            'defaultLateAfter' => (int) config('attendance.session.default_late_after_minutes', 10),
            // Số giảng viên chủ nhiệm / phụ trách tối đa mỗi lớp (cấu hình tổ chức).
            'maxTeachersPerClass' => app(ClassAssignmentPolicy::class)
                ->maxTeachersPerClass($organization),
        ]);
    }

    public function create(Request $request)
    {
        $organization = $this->organization($request);

        return view('organization.classes.form', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'classroom' => null,
            'departments' => $this->departments($organization),
            // Form tạo lớp: chọn Khoa trước, rồi lọc ra Ngành thuộc khoa đó.
            'faculties' => $this->faculties($organization),
            'majors' => $this->majors($organization),
            // Khóa học (chương trình đào tạo) mà lớp thuộc về.
            'coursePrograms' => $this->coursePrograms($organization),
            'teachers' => $this->teachers($organization),
            'statuses' => ClassRoom::statuses(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $this->validated($request, $organization);

        $classroom = ClassRoom::create([
            'organization_id' => $organization->getKey(),
            'department_id' => $data['department_id'] ?? null,
            'course_program_id' => $data['course_program_id'] ?? null,
            'code' => $data['code'],
            'name' => $data['name'],
            'homeroom_teacher_id' => $data['homeroom_teacher_id'] ?? null,
            'status' => $data['status'],
        ]);

        $this->syncHomeroomTeacher($organization, $classroom, $data['homeroom_teacher_id'] ?? null);

        return redirect()
            ->route('organization.classes.index')
            ->with('status', 'Đã thêm lớp "'.$data['name'].'"'.$this->homeroomTeacherSuffix($classroom).'.');
    }

    public function edit(Request $request, ClassRoom $classroom)
    {
        $organization = $this->organization($request);

        abort_unless((int) $classroom->organization_id === (int) $organization->getKey(), 404);

        return view('organization.classes.form', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'classroom' => $classroom,
            'departments' => $this->departments($organization),
            'faculties' => $this->faculties($organization),
            'majors' => $this->majors($organization),
            'coursePrograms' => $this->coursePrograms($organization),
            'teachers' => $this->teachers($organization),
            'statuses' => ClassRoom::statuses(),
        ]);
    }

    public function update(Request $request, ClassRoom $classroom): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $classroom->organization_id === (int) $organization->getKey(), 404);

        $data = $this->validated($request, $organization, $classroom);

        $classroom->forceFill([
            'department_id' => $data['department_id'] ?? null,
            'course_program_id' => $data['course_program_id'] ?? null,
            'code' => $data['code'],
            'name' => $data['name'],
            'homeroom_teacher_id' => $data['homeroom_teacher_id'] ?? null,
            'status' => $data['status'],
        ])->save();

        $this->syncHomeroomTeacher($organization, $classroom, $data['homeroom_teacher_id'] ?? null);

        return redirect()
            ->route('organization.classes.index')
            ->with('status', 'Đã cập nhật lớp "'.$data['name'].'"'.$this->homeroomTeacherSuffix($classroom).'.');
    }

    public function destroy(Request $request, ClassRoom $classroom): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $classroom->organization_id === (int) $organization->getKey(), 404);

        $name = $classroom->name;

        DB::transaction(function () use ($classroom): void {
            $classroom->members()->detach();
            $classroom->teachingAssignments()->delete();
            $classroom->delete();
        });

        return redirect()
            ->route('organization.classes.index')
            ->with('status', 'Đã xoá lớp "'.$name.'".');
    }

    /**
     * Quản lý danh sách thành viên của lớp.
     * /
     */
    public function members(Request $request, ClassRoom $classroom)
    {
        $organization = $this->organization($request);

        abort_unless((int) $classroom->organization_id === (int) $organization->getKey(), 404);

        $members = OrganizationMember::query()
            ->where('organization_id', $organization->getKey())
            ->whereNotIn('id', function ($query) use ($classroom): void {
                $query->select('member_id')
                    ->from('class_members')
                    ->where('class_id', $classroom->getKey());
            })
            // Sinh viên ĐÃ TỐT NGHIỆP bị khoá — không hiện trong danh sách ứng
            // viên để tránh thêm vào lớp mới (phải gỡ trạng thái trước).
            ->where(function ($query): void {
                $query->where('status', '!=', 'graduated')
                    ->orWhereNull('status');
            })
            ->orderBy('full_name')
            ->get();

        return view('organization.classes.members', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'classroom' => $classroom,
            'candidates' => $members,
            // DANH SÁCH SINH VIÊN — chỉ thành viên có vai trò `student`.
            // Giảng viên (`role = 'lecturer'`) hiển thị ở khối "Giảng viên phụ trách".
            'currentMembers' => $classroom->members()
                ->withPivot('role')
                ->get()
                ->filter(fn (OrganizationMember $member): bool => $member->pivot->role === 'student')
                ->values(),
            // Giáo viên phụ trách lớp — hợp nhất giáo viên chủ nhiệm + phân công.
            'teachers' => $this->teachersPayload($classroom),
            // Ứng viên giảng viên để phân công phụ trách lớp (nút "Thêm giảng viên").
            'teacherCandidates' => $this->teacherCandidates($organization, $classroom),
            // Số giảng viên chủ nhiệm / phụ trách tối đa mỗi lớp (cấu hình tổ chức).
            'maxTeachersPerClass' => app(ClassAssignmentPolicy::class)
                ->maxTeachersPerClass($organization),
        ]);
    }

    /**
     * Tạo SINH VIÊN mới và ghi danh vào lớp — từ popup "Thêm sinh viên".
     *
     * Dùng lại đúng logic tạo tài khoản của trang "Tài khoản"
     * (`MemberService::create`) nên hồ sơ sinh viên được tạo giống hệt khi
     * thêm từ tab "Học sinh": mã tự sinh (SV-*), email là tài khoản đăng nhập,
     * mật khẩu ban đầu = ngày sinh (ddmmyyyy), ngày tham gia = hôm nay.
     *
     * Trả JSON khi request là AJAX → không reload trang, modal vẫn mở.
     * /
     */
    public function addStudent(Request $request, ClassRoom $classroom)
    {
        $organization = $this->organization($request);

        abort_unless((int) $classroom->organization_id === (int) $organization->getKey(), 404);

        // Giảng viên chỉ quản lý được sinh viên trong lớp MÌNH phụ trách.
        $this->memberManagement->assertCanManageType($request->user(), 'student', 'thêm sinh viên vào lớp');

        $data = $request->validate([
            'member_code' => [
                'nullable', 'string', 'max:50',
                \Illuminate\Validation\Rule::unique('organization_members', 'member_code')
                    ->where('organization_id', $organization->getKey()),
            ],
            'full_name' => ['required', 'string', 'max:190'],
            'email' => [
                'required', 'email', 'max:190',
                // `users.email` là UNIQUE TOÀN HỆ THỐNG.
                \Illuminate\Validation\Rule::unique('users', 'email'),
            ],
            'dob' => ['required', 'string', new \App\Rules\BirthDate()],
            'phone' => ['nullable', 'string', 'max:30'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other', 'unknown'])],
            'department_id' => ['nullable', 'integer'],
        ], [
            'full_name.required' => 'Họ và tên là bắt buộc.',
            'email.required' => 'Email là bắt buộc — dùng làm tài khoản đăng nhập.',
            'email.unique' => 'Email này đã được sử dụng bởi một tài khoản khác trong hệ thống.',
            'member_code.unique' => 'Mã đã tồn tại trong tổ chức này.',
            'dob.required' => 'Ngày sinh là bắt buộc — dùng làm mật khẩu đăng nhập ban đầu.',
        ]);

        // Chuẩn hoá ngày sinh về ISO (y-m-d) trước khi lưu.
        $data['dob'] = \App\Rules\BirthDate::normalize($data['dob']);

        // Vai trò CỐ ĐỊNH — server không tin input tùy tiện.
        $data['role'] = 'student';
        $data['status'] = 'active';

        // Khoa: LUÔN LÀ KHOA CỦA LỚP — sinh viên thuộc lớp nào thì khoa của
        // lớp đó. Không cho người dùng chọn khoa khác.
        $classroom->loadMissing('department');

        $data['department_id'] = $classroom->department_id;

        // Lớp đang học — CỐ ĐỊNH = lớp đang mở (sinh viên chỉ thuộc 1 lớp).
        $data['classes'] = [$classroom->code];

        // KHÓA (chương trình đào tạo) — lấy theo khóa của lớp. Khi khóa kết
        // thúc, sinh viên này sẽ được đánh dấu tốt nghiệp.
        $data['course_program_id'] = $classroom->course_program_id;

        try {
            $member = $this->memberService->create($organization, $data);
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $exception->getMessage(),
                    'errors' => $exception->errors(),
                ], 422);
            }

            throw $exception;
        }

        $temporaryPassword = $this->memberService->defaultPassword($data['dob'] ?? null);

        $message = 'Đã thêm sinh viên "'.$member->full_name.'" vào lớp "'.$classroom->name.'".';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'member' => [
                    'id' => $member->getKey(),
                    'full_name' => $member->full_name,
                    'member_code' => $member->member_code,
                ],
                'temporary_password' => [
                    'name' => $member->full_name,
                    'email' => $member->email,
                    'password' => $temporaryPassword,
                ],
            ]);
        }

        return back()->with('status', $message)
            ->with('temporary_password', [
                'name' => $member->full_name,
                'email' => $member->email,
                'password' => $temporaryPassword,
            ]);
    }

    /**
     * Gán thành viên vào lớp.
     *
     * Khi gán với vai trò `lecturer` (giáo viên phụ trách), đồng thời tạo /
     * cập nhật bản ghi `teaching_assignments` — đây là nguồn sự thật dùng
     * để giới hạn phạm vi duyệt yêu cầu điều chỉnh và dựng màn hình
     * "Lớp của tôi".
     * /
     */
    public function membersData(Request $request, ClassRoom $classroom)
    {
        $organization = $this->organization($request);

        abort_unless((int) $classroom->organization_id === (int) $organization->getKey(), 404);

        $currentMembers = $classroom->members()->withPivot('role')->get();

        // Nạp khoa của lớp — sinh viên thêm vào lớp sẽ tự nhận khoa này.
        $classroom->loadMissing('department');

        // DANH SÁCH SINH VIÊN — CHỈ gồm thành viên có vai trò `student`.
        //
        // LÝ DO: giảng viên được ghi vào `class_members` với `role = 'lecturer'`
        // (đồng bộ từ `teaching_assignments`) → nếu lấy tất cả, giảng viên sẽ
        // lọt vào "Danh sách sinh viên" (sai). Giảng viên chỉ hiển thị ở khối
        // "Giảng viên phụ trách" phía trên.
        $students = $currentMembers->filter(
            fn (OrganizationMember $member): bool => $member->pivot->role === 'student'
        )->values();

        // Số giảng viên chủ nhiệm / phụ trách tối đa mỗi lớp.
        $maxTeachersPerClass = app(ClassAssignmentPolicy::class)
            ->maxTeachersPerClass($organization);

        return response()->json([
            'classroom' => [
                'id' => $classroom->getKey(),
                'name' => $classroom->name,
                'code' => $classroom->code,
                // Khoa của lớp — sinh viên thêm vào lớp sẽ tự nhận khoa này.
                'department_id' => $classroom->department_id,
                'department' => $classroom->department?->name,
            ],
            'teachers' => $this->teachersPayload($classroom),
            // Ứng viên giảng viên được phân công phụ trách lớp này.
            'teacher_candidates' => $this->teacherCandidates($organization, $classroom),
            // Giới hạn số lớp phụ trách cho mỗi giảng viên (cấu hình tổ chức).
            'max_classes_per_teacher' => app(ClassAssignmentPolicy::class)
                ->maxClassesPerTeacher($organization),
            // Số giảng viên chủ nhiệm / phụ trách tối đa mỗi lớp (cấu hình tổ chức).
            'max_teachers_per_class' => $maxTeachersPerClass,
            'members' => $students->map(fn ($member): array => [
                'id' => $member->getKey(),
                'full_name' => $member->full_name,
                'member_code' => $member->member_code,
                'department' => $member->department?->name,
                'role' => $member->pivot->role,
                // Trạng thái hồ sơ — sinh viên đã tốt nghiệp vẫn còn trong lớp
                // (không tự động gỡ) nhưng được đánh dấu để giảng viên biết.
                'status' => $member->status,
                'is_graduated' => $member->status === 'graduated',
                'graduated_at' => $member->graduated_at?->format('d/m/Y'),
                // Cờ: thành viên này đang là giáo viên chủ nhiệm của lớp.
                'is_homeroom' => (int) $classroom->homeroom_teacher_id === (int) $member->getKey(),
            ]),
        ]);
    }

    /**
     * Danh sách giảng viên CÓ THỂ phân công phụ trách lớp này.
     *
     * Ràng buộc:
     * - Giảng viên chỉ phụ trách lớp TRONG KHOA của mình → chỉ lấy
     * giảng viên thuộc đúng khoa của lớp, và loại bỏ giảng viên đã được phân
     * công cho lớp này rồi.
     * - Giảng viên đã phụ trách ĐỦ số lớp tối đa → bị loại khỏi danh sách
     * (trừ khi họ đã phụ trách chính lớp này — thì vẫn hiện để xem).
     *
     * Mỗi ứng viên kèm `assigned_classes_count` để hiển thị dạng "3/4".
     *
     * @return array<int, array<string, mixed>>
     * /
     */
    protected function teacherCandidates(Organization $organization, ClassRoom $classroom): array
    {
        $assigned = $classroom->teachingAssignments()->pluck('member_id')->all();

        if ($classroom->homeroom_teacher_id !== null) {
            $assigned[] = $classroom->homeroom_teacher_id;
        }

        $assigned = array_map('intval', $assigned);

        // Giới hạn số lớp mỗi giảng viên được phụ trách (cấu hình tổ chức).
        $maxClassesPerTeacher = app(ClassAssignmentPolicy::class)
            ->maxClassesPerTeacher($organization);

        return OrganizationMember::query()
            ->where('organization_id', $organization->getKey())
            ->whereHas('role', fn ($query) => $query->where('member_kind', 'teacher'))
            ->withCount('teachingAssignments')
            ->where(function ($query) use ($classroom): void {
                // Lớp chưa có khoa → cho phép mọi giảng viên.
                if ($classroom->department_id === null) {
                    $query->whereRaw('1 = 1');

                    return;
                }

                $query->where('department_id', $classroom->department_id)
                    ->orWhereNull('department_id');
            })
            ->when($assigned !== [], fn ($query) => $query->whereNotIn('id', $assigned))
            ->orderBy('full_name')
            ->get()
            // Loại giảng viên đã phụ trách ĐỦ số lớp tối đa.
            ->filter(fn (OrganizationMember $member): bool => $member->teaching_assignments_count < $maxClassesPerTeacher)
            ->map(fn (OrganizationMember $member): array => [
                'id' => $member->getKey(),
                'full_name' => $member->full_name,
                'member_code' => $member->member_code,
                // Số lớp đã chủ nhiệm / giới hạn → hiển thị dạng "3/4".
                'assigned_classes_count' => (int) $member->teaching_assignments_count,
                'max_classes_per_teacher' => $maxClassesPerTeacher,
            ])
            ->all();
    }

    /**
     * Danh sách giáo viên phụ trách lớp — hợp nhất HAI nguồn dữ liệu.
     *
     * LÝ DO:
     * - `classes.homeroom_teacher_id` — giáo viên CHỦ NHIỆM được chọn khi
     * tạo/sửa lớp. Đây là giáo viên đầu tiên, luôn hiển thị.
     * - `teaching_assignments` — các giáo viên được phân công phụ trách
     * (gán thêm qua màn hình thành viên lớp hoặc tick "lớp phụ trách"
     * trong hồ sơ giảng viên).
     *
     * TRƯỚC ĐÂY chỉ đọc `teaching_assignments` → lớp chỉ có giáo viên chủ
     * nhiệm (do dữ liệu cũ chưa đồng bộ) sẽ hiển thị "Chưa có giáo viên
     * phụ trách" — sai. Nay đã hợp nhất, không trùng lặp.
     *
     * @return array<int, array<string, mixed>>
     * /
     */
    protected function teachersPayload(ClassRoom $classroom): array
    {
        $payload = [];

        // 1) Giáo viên chủ nhiệm — luôn ưu tiên đứng đầu.
        $homeroom = $classroom->homeroomTeacher;

        if ($homeroom !== null) {
            $payload[(int) $homeroom->getKey()] = [
                'id' => $homeroom->getKey(),
                'full_name' => $homeroom->full_name,
                'member_code' => $homeroom->member_code,
                'is_homeroom' => true,
                'starts_on' => null,
            ];
        }

        // 2) Giáo viên được phân công phụ trách qua `teaching_assignments`.
        foreach ($classroom->teachingAssignments()->get() as $assignment) {
            $member = $assignment->member;

            if ($member === null) {
                continue;
            }

            $key = (int) $member->getKey();

            if (isset($payload[$key])) {
                // Đã là chủ nhiệm → giữ nguyên, chỉ bổ sung ngày bắt đầu.
                $payload[$key]['starts_on'] = $assignment->starts_on?->toDateString();

                continue;
            }

            $payload[$key] = [
                'id' => $member->getKey(),
                'full_name' => $member->full_name,
                'member_code' => $member->member_code,
                'is_homeroom' => false,
                'starts_on' => $assignment->starts_on?->toDateString(),
            ];
        }

        return array_values($payload);
    }

    /**
     * Phân công giảng viên phụ trách lớp.
     *
     * Dùng cho nút "Thêm giảng viên" ở khối "Giảng viên phụ trách" trong
     * popup "Thành viên lớp" (khi lớp chưa có giảng viên nào).
     *
     * Ràng buộc:
     * - Giảng viên phải thuộc đúng KHOA của lớp (giảng viên chỉ phụ trách
     * lớp trong khoa của mình).
     * - Tối đa N lớp phụ trách (cấu hình trong "Cài đặt tổ chức").
     * /
     */
    public function assignTeacher(Request $request, ClassRoom $classroom)
    {
        $organization = $this->organization($request);

        abort_unless((int) $classroom->organization_id === (int) $organization->getKey(), 404);

        $this->memberManagement->assertCanManageType(
            $request->user(),
            'teacher',
            'phân công giảng viên phụ trách lớp'
        );

        $data = $request->validate([
            'member_id' => ['required', 'integer'],
        ]);

        $member = OrganizationMember::query()
            ->where('organization_id', $organization->getKey())
            ->with('role')
            ->find($data['member_id']);

        abort_if($member === null, 404);

        // Chỉ giảng viên mới được phụ trách lớp.
        if (! $member->isTeacher()) {
            $message = 'Chỉ '.$organization->vertical()->teacherLabel.' mới có thể làm đồng chủ nhiệm lớp.';

            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return back()->with('error', $message);
        }

        // Giảng viên chỉ phụ trách lớp TRONG KHOA của mình.
        if ($classroom->department_id !== null
            && $member->department_id !== null
            && (int) $member->department_id !== (int) $classroom->department_id) {
            $message = $organization->vertical()->teacherLabel.' chỉ được làm đồng chủ nhiệm lớp thuộc khoa của mình.';

            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return back()->with('error', $message);
        }

        // Giảng viên phụ trách tối đa N lớp (cấu hình tổ chức).
        $message = app(ClassAssignmentPolicy::class)->validateCount(
            $organization,
            $member->teachingAssignments()->where('class_id', '!=', $classroom->getKey())->count() + 1
        );

        if ($message !== null) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return back()->with('error', $message);
        }

        // Mỗi lớp chỉ được có tối đa M giảng viên chủ nhiệm / phụ trách
        // (cấu hình trong "Cài đặt tổ chức").
        $message = app(ClassAssignmentPolicy::class)->validateClassTeacherCount(
            $organization,
            $this->classTeacherCount($classroom) + 1
        );

        if ($message !== null) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return back()->with('error', $message);
        }

        DB::transaction(function () use ($classroom, $member, $organization): void {
            $classroom->members()->syncWithoutDetaching([
                $member->getKey() => ['role' => 'lecturer', 'joined_at' => now()],
            ]);

            TeachingAssignment::updateOrCreate(
                [
                    'class_id' => $classroom->getKey(),
                    'member_id' => $member->getKey(),
                ],
                [
                    'organization_id' => $organization->getKey(),
                    'starts_on' => now()->toDateString(),
                ],
            );
        });

        $success = 'Đã thêm '.$member->full_name.' làm đồng chủ nhiệm lớp "'.$classroom->name.'".';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $success,
                'teacher' => [
                    'id' => $member->getKey(),
                    'full_name' => $member->full_name,
                    'member_code' => $member->member_code,
                ],
            ]);
        }

        return back()->with('status', $success);
    }

    public function addMember(Request $request, ClassRoom $classroom): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $classroom->organization_id === (int) $organization->getKey(), 404);

        $data = $request->validate([
            'member_id' => ['required', 'integer'],
            'role' => ['required', Rule::in(['student', 'lecturer', 'assistant'])],
        ]);


        $member = OrganizationMember::query()
            ->where('organization_id', $organization->getKey())
            ->find($data['member_id']);

        abort_if($member === null, 404);

        // Sinh viên chỉ thuộc 1 lớp — chặn nếu đang thuộc lớp khác.
        if ($data['role'] === 'student') {
            $existing = $member->classes()
                ->where('classes.id', '!=', $classroom->getKey())
                ->pluck('classes.id')
                ->all();

            if ($existing !== []) {
                $message = 'Mỗi sinh viên chỉ được thuộc 1 lớp. "'.$member->full_name.'" đang thuộc lớp khác.';

                if ($request->expectsJson()) {
                    return response()->json(['success' => false, 'message' => $message], 422);
                }

                return back()->with('error', $message);
            }

            // Sinh viên ĐÃ TỐT NGHIỆP bị khoá — không thêm vào lớp mới được.
            // Muốn ghi danh lại phải gỡ trạng thái tốt nghiệp trước.
            if ($member->status === 'graduated') {
                $message = '"'.$member->full_name.'" đã tốt nghiệp nên không thể thêm vào lớp. '
                    .'Hãy gỡ trạng thái tốt nghiệp trước khi ghi danh lại.';

                if ($request->expectsJson()) {
                    return response()->json(['success' => false, 'message' => $message], 422);
                }

                return back()->with('error', $message);
            }
        }

        // Giảng viên phụ trách tối đa N lớp (cấu hình tổ chức).
        if ($data['role'] === 'lecturer') {
            $message = app(ClassAssignmentPolicy::class)->validateCount(
                $organization,
                $member->teachingAssignments()->count() + 1
            );

            if ($message !== null) {
                if ($request->expectsJson()) {
                    return response()->json(['success' => false, 'message' => $message], 422);
                }

                return back()->with('error', $message);
            }

            // Mỗi lớp chỉ được có tối đa M giảng viên chủ nhiệm / phụ trách.
            $message = app(ClassAssignmentPolicy::class)->validateClassTeacherCount(
                $organization,
                $this->classTeacherCount($classroom) + 1
            );

            if ($message !== null) {
                if ($request->expectsJson()) {
                    return response()->json(['success' => false, 'message' => $message], 422);
                }

                return back()->with('error', $message);
            }
        }

        DB::transaction(function () use ($classroom, $member, $data, $organization): void {
            $classroom->members()->syncWithoutDetaching([
                $member->getKey() => ['role' => $data['role'], 'joined_at' => now()],
            ]);

            if ($data['role'] === 'lecturer') {
                TeachingAssignment::updateOrCreate(
                    [
                        'class_id' => $classroom->getKey(),
                        'member_id' => $member->getKey(),
                    ],
                    [
                        'organization_id' => $organization->getKey(),
                        'starts_on' => now()->toDateString(),
                    ],
                );
            }
        });

        $message = 'Đã thêm "'.$member->full_name.'" vào lớp.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        }

        return back()->with('status', $message);
    }

    /**
     * Gỡ thành viên khỏi lớp.
     * /
     */
    public function removeMember(Request $request, ClassRoom $classroom, OrganizationMember $member)
    {
        $organization = $this->organization($request);

        abort_unless((int) $classroom->organization_id === (int) $organization->getKey(), 404);
        abort_unless((int) $member->organization_id === (int) $organization->getKey(), 404);

        DB::transaction(function () use ($classroom, $member): void {
            $classroom->members()->detach($member->getKey());

            // Gỡ phân công phụ trách lớp tương ứng.
            TeachingAssignment::query()
                ->where('class_id', $classroom->getKey())
                ->where('member_id', $member->getKey())
                ->delete();

            // Nếu giáo viên chủ nhiệm bị gỡ → bỏ trống trường chủ nhiệm.
            if ((int) $classroom->homeroom_teacher_id === (int) $member->getKey()) {
                $classroom->forceFill(['homeroom_teacher_id' => null])->save();
            }
        });

        $message = 'Đã gỡ "'.$member->full_name.'" khỏi lớp.';

        // Request từ modal (AJAX) → trả JSON để không reload trang.
        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        }

        return back()->with('status', $message);
    }

    /**
     * Đánh dấu TỐT NGHIỆP THỦ CÔNG cho sinh viên trong lớp.
     *
     * Dùng cho sinh viên thuộc khóa đã kết thúc nhưng chưa tốt nghiệp
     * (nợ môn, thi trượt...) — giảng viên / chủ nhiệm xác nhận rồi đánh dấu.
     *
     * CHỈ sinh viên được đánh dấu — giảng viên không "tốt nghiệp".
     * /
     */
    public function markGraduated(Request $request, ClassRoom $classroom, OrganizationMember $member)
    {
        $organization = $this->organization($request);

        abort_unless((int) $classroom->organization_id === (int) $organization->getKey(), 404);
        abort_unless((int) $member->organization_id === (int) $organization->getKey(), 404);

        // Chỉ sinh viên trong lớp này mới được đánh dấu.
        $isStudentOfClass = $classroom->members()
            ->wherePivot('role', 'student')
            ->whereKey($member->getKey())
            ->exists();

        abort_unless($isStudentOfClass, 404);

        $marked = app(CourseProgramService::class)->markGraduatedManually($member);

        $message = $marked
            ? 'Đã đánh dấu "'.$member->full_name.'" là đã tốt nghiệp.'
            : 'Không thể đánh dấu tốt nghiệp cho "'.$member->full_name.'".';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => $marked,
                'message' => $message,
                'member' => [
                    'id' => $member->getKey(),
                    'status' => $member->status,
                    'is_graduated' => $member->status === 'graduated',
                    'graduated_at' => $member->graduated_at?->format('d/m/Y'),
                ],
            ], $marked ? 200 : 422);
        }

        return back()->with($marked ? 'status' : 'error', $message);
    }

    /**
     * Gỡ trạng thái tốt nghiệp của sinh viên (mở khoá lại).
     *
     * Cần thiết khi: sinh viên đã tốt nghiệp nhưng cần ghi danh lại vào lớp
     * (hoặc khóa chưa thực sự kết thúc).
     * /
     */
    public function revokeGraduation(Request $request, ClassRoom $classroom, OrganizationMember $member)
    {
        $organization = $this->organization($request);

        abort_unless((int) $classroom->organization_id === (int) $organization->getKey(), 404);
        abort_unless((int) $member->organization_id === (int) $organization->getKey(), 404);

        $revoked = app(CourseProgramService::class)->revokeGraduation($member);

        $message = $revoked
            ? 'Đã gỡ trạng thái tốt nghiệp của "'.$member->full_name.'".'
            : 'Không thể gỡ trạng thái tốt nghiệp của "'.$member->full_name.'".';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => $revoked,
                'message' => $message,
                'member' => [
                    'id' => $member->getKey(),
                    'status' => $member->status,
                    'is_graduated' => $member->status === 'graduated',
                    'graduated_at' => $member->graduated_at?->format('d/m/Y'),
                ],
            ], $revoked ? 200 : 422);
        }

        return back()->with($revoked ? 'status' : 'error', $message);
    }

    /**
     * Form tạo phiên điểm danh đã điền sẵn cho một lớp.
     *
     * Dùng khi giảng viên muốn xem đầy đủ tuỳ chọn trước khi mở phiên.
     *
     * Chuyển hướng sang form TẠO PHIÊN dùng chung (`?tab=create`) — không
     * có trang form riêng nữa, tránh trùng lặp UI.
     * /
     */
    public function createSessionForm(Request $request, ClassRoom $classroom)
    {
        $organization = $this->organization($request);

        abort_unless((int) $classroom->organization_id === (int) $organization->getKey(), 404);

        return redirect()->route('organization.attendance.sessions.index', [
            'tab' => 'create',
            'class_id' => $classroom->getKey(),
        ]);
    }

    /**
     * Mở nhanh phiên điểm danh cho một lớp (từ trang Quản lý lớp học).
     *
     * Tạo phiên với các tuỳ chọn đã pre-fill, mở phiên ngay lập tức rồi
     * chuyển tới màn hình điểm danh trực tiếp (khuôn mặt, GPS + điểm danh thủ công).
     * /
     */
    public function openSession(Request $request, ClassRoom $classroom): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $classroom->organization_id === (int) $organization->getKey(), 404);

        $data = $this->validateSessionRequest($request, $organization);

        // Phiên KHÔNG gắn lớp — danh sách tham gia lấy từ sinh viên của lớp.
        $data['participant_ids'] = $classroom->members()
            ->wherePivot('role', 'student')
            ->pluck('organization_members.id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $session = $this->sessions->create(
            $organization,
            $data,
            $request->user()?->getKey(),
        );

        $this->sessions->open($session);

        return redirect()
            ->route('organization.attendance.sessions.show', $session)
            ->with('status', 'Đã mở phiên điểm danh "'.$session->title.'" (mã '.$session->session_code.').');
    }

    /**
     * @return array<string, mixed>
     * /
     */
    protected function validateSessionRequest(Request $request, Organization $organization): array
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:190'],
            'session_date' => ['nullable', 'date'],
            // Form modal gửi `HH:mm` (input type="time") — ghép với ngày ở
            // dưới. Form đầy đủ gửi datetime đầy đủ.
            'start_time' => ['nullable'],
            'end_time' => ['nullable'],
            'late_after_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            'allowed_methods' => ['nullable', 'array'],
            'allowed_methods.*' => ['string', 'in:face,gps,manual'],
            'gps_radius_m' => ['nullable', 'integer', 'min:10', 'max:5000'],
            'gps_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ], [
            'allowed_methods.*.in' => 'Phương thức điểm danh không hợp lệ.',
        ]);

        $now = now();

        $sessionDate = $this->resolveSessionDate($data['session_date'] ?? null, $now);

        $startTime = $this->resolveSessionTime(
            $data['start_time'] ?? null,
            $sessionDate,
            $now,
            'start_time',
        );

        $endTime = null;

        if (filled($data['end_time'] ?? null)) {
            $endTime = $this->resolveSessionTime(
                $data['end_time'],
                $sessionDate,
                $now,
                'end_time',
            );

            if ($endTime->lessThan($startTime)) {
                throw ValidationException::withMessages([
                    'end_time' => 'Thời gian kết thúc phải sau thời gian bắt đầu.',
                ]);
            }
        }

        $data['title'] = trim((string) ($data['title'] ?? '')) !== ''
            ? $data['title']
            : 'Buổi học '.$now->format('d/m/Y H:i');

        $data['session_date'] = $sessionDate->toDateString();
        $data['start_time'] = $startTime;
        $data['end_time'] = $endTime;
        $data['late_after_minutes'] = $data['late_after_minutes']
            ?? (int) config('attendance.session.default_late_after_minutes', 10);
        $data['allowed_methods'] = $this->sessions->normalizeMethods(
            $data['allowed_methods'] ?? $this->sessions->defaultMethods($organization)
        );
        $data['gps_radius_m'] = $data['gps_radius_m']
            ?? (int) config('attendance.geofence.default_radius_m', 150);

        return $data;
    }

    /**
     * Ngày của phiên (mặc định là hôm nay).
     * /
     */
    protected function resolveSessionDate(mixed $value, Carbon $now): Carbon
    {
        if (blank($value)) {
            return $now->copy()->startOfDay();
        }

        return Carbon::parse((string) $value)->startOfDay();
    }

    /**
     * Ghép giờ với ngày của phiên.
     *
     * Nhận được cả `HH:mm` (input type="time") lẫn datetime đầy đủ.
     * /
     */
    protected function resolveSessionTime(
        mixed $value,
        Carbon $sessionDate,
        Carbon $now,
        string $field,
    ): Carbon {
        $raw = trim((string) $value);

        if ($raw === '') {
            return $now->copy();
        }

        // `HH:mm` hoặc `HH:mm:ss`.
        if (preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $raw) === 1) {
            return $sessionDate->copy()->setTimeFromTimeString($raw);
        }

        try {
            return Carbon::parse($raw);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                $field => 'Trường '.$field.' không phải là một ngày hợp lệ.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     * /
     */
    protected function validated(Request $request, Organization $organization, ?ClassRoom $ignore = null): array
    {
        $data = $request->validate([
            'code' => [
                'nullable', 'string', 'max:50',
                Rule::unique('classes', 'code')
                    ->where('organization_id', $organization->getKey())
                    ->ignore($ignore?->getKey()),
            ],
            'name' => ['required', 'string', 'max:190'],
            // NGÀNH — lớp luôn thuộc một ngành (ngành thuộc 1 khoa).
            'department_id' => [
                'required',
                'integer',
                Rule::exists('departments', 'id')
                    ->where('organization_id', $organization->getKey())
                    ->where('type', 'major'),
            ],
            'homeroom_teacher_id' => ['nullable', 'integer'],
            'course_program_id' => [
                'nullable',
                'integer',
                Rule::exists('course_programs', 'id')
                    ->where('organization_id', $organization->getKey()),
            ],
            'status' => ['required', Rule::in(ClassRoom::statuses())],
        ], [
            'code.unique' => 'Mã lớp đã tồn tại trong tổ chức này.',
            'department_id.required' => 'Vui lòng chọn ngành cho lớp.',
            'department_id.exists' => 'Ngành đã chọn không thuộc tổ chức này.',
        ]);

        // Mã lớp không bắt buộc nhập — hệ thống tự sinh mã duy nhất.
        $data['code'] = $this->resolveCode($organization, $data['code'] ?? null, $ignore);

        // Giáo viên chủ nhiệm phải là thành viên thuộc tổ chức.
        if (($data['homeroom_teacher_id'] ?? null) !== null) {
            $exists = OrganizationMember::query()
                ->where('organization_id', $organization->getKey())
                ->whereKey($data['homeroom_teacher_id'])
                ->exists();

            if (! $exists) {
                throw ValidationException::withMessages([
                    'homeroom_teacher_id' => 'Giáo viên chủ nhiệm không thuộc tổ chức này.',
                ]);
            }
        }

        return $data;
    }

    /**
     * Mã lớp: dùng mã người dùng nhập nếu có, nếu không thì tự sinh.
     *
     * Mã tự sinh có dạng `LOP-<yyMMdd>-<số thứ tự>` — luôn duy nhất trong
     * phạm vi tổ chức.
     * /
     */
    protected function resolveCode(Organization $organization, ?string $code, ?ClassRoom $ignore = null): string
    {
        $code = trim((string) $code);

        if ($code !== '') {
            return $code;
        }

        $base = 'LOP-'.now()->format('ymd');
        $candidate = $base;
        $suffix = 0;

        while (ClassRoom::query()
            ->where('organization_id', $organization->getKey())
            ->where('code', $candidate)
            ->when($ignore !== null, fn ($query) => $query->where('id', '!=', $ignore->getKey()))
            ->exists()
        ) {
            $suffix++;
            $candidate = $base.'-'.str_pad((string) $suffix, 2, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    /**
     * Đồng bộ giáo viên chủ nhiệm sang phân công phụ trách lớp.
     *
     * `teaching_assignments` là nguồn sự thật cho "giáo viên phụ trách lớp" —
     * nên khi chọn giáo viên chủ nhiệm ta cũng tạo phân công tương ứng để
     * giáo viên đó thấy lớp trong "Lớp của tôi" và được phép duyệt điều chỉnh.
     * /
     */
    protected function syncHomeroomTeacher(
        Organization $organization,
        ClassRoom $classroom,
        ?int $teacherId,
    ): void {
        if ($teacherId === null) {
            return;
        }

        $member = OrganizationMember::query()
            ->where('organization_id', $organization->getKey())
            ->find($teacherId);

        if ($member === null) {
            return;
        }

        DB::transaction(function () use ($organization, $classroom, $member): void {
            // Thành viên trong lớp với vai trò giáo viên phụ trách.
            $classroom->members()->syncWithoutDetaching([
                $member->getKey() => ['role' => 'lecturer', 'joined_at' => now()->toDateString()],
            ]);

            TeachingAssignment::updateOrCreate(
                [
                    'class_id' => $classroom->getKey(),
                    'member_id' => $member->getKey(),
                ],
                [
                    'organization_id' => $organization->getKey(),
                    'starts_on' => now()->toDateString(),
                ],
            );
        });
    }

    /**
     * Thông điệp bổ sung về giáo viên chủ nhiệm trong flash message.
     * /
     */
    protected function homeroomTeacherSuffix(ClassRoom $classroom): string
    {
        $teacher = $classroom->homeroomTeacher()->first();

        return $teacher === null ? '' : ' (Chủ nhiệm: '.$teacher->full_name.')';
    }

    /**
     * Số giảng viên chủ nhiệm / phụ trách HIỆN TẠI của lớp.
     *
     * Hợp nhất hai nguồn: `classes.homeroom_teacher_id` (chủ nhiệm) và
     * `teaching_assignments` (phân công phụ trách) — tránh đếm trùng.
     * /
     */
    protected function classTeacherCount(ClassRoom $classroom): int
    {
        return count($this->teachersPayload($classroom));
    }

    /**
     * Danh sách giáo viên có thể làm chủ nhiệm.
     *
     * @return Collection<int, OrganizationMember>
     * /
     */
    protected function teachers(Organization $organization)
    {
        return OrganizationMember::query()
            ->where('organization_id', $organization->getKey())
            ->whereHas('role', fn ($query) => $query->where('member_kind', 'teacher'))
            ->orderBy('full_name')
            ->get();
    }

    /**
     * Danh sách KHÓA (chương trình đào tạo) — lớp học thuộc 1 khóa.
     *
     * @return Collection<int, CourseProgram>
     * /
     */
    protected function coursePrograms(Organization $organization)
    {
        return CourseProgram::query()
            ->where('organization_id', $organization->getKey())
            ->orderByDesc('start_date')
            ->orderBy('name')
            ->get();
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

    /**
     * Danh sách KHOA (đơn vị cấp 1) — dùng để chọn trước khi chọn Ngành.
     *
     * @return Collection<int, Department>
     * /
     */
    protected function faculties(Organization $organization)
    {
        return Department::query()
            ->where('organization_id', $organization->getKey())
            ->where('type', 'faculty')
            ->orderBy('name')
            ->get();
    }

    /**
     * Danh sách NGÀNH kèm id khoa cha — dùng để lọc theo khoa đã chọn.
     *
     * @return Collection<int, array{id: int, name: string, code: string, faculty_id: int|null}>
     * /
     */
    protected function majors(Organization $organization)
    {
        return Department::query()
            ->where('organization_id', $organization->getKey())
            ->where('type', 'major')
            ->orderBy('name')
            ->get()
            ->map(fn (Department $major): array => [
                'id' => (int) $major->getKey(),
                'name' => (string) $major->name,
                'code' => (string) $major->code,
                'faculty_id' => $major->parent_id !== null ? (int) $major->parent_id : null,
            ]);
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
