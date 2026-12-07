<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Web\Concerns\RendersUnpaginatedLists;
use App\Http\Controllers\Controller;
use App\Models\ClassRoom;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use App\Services\Organization\ClassAssignmentPolicy;
use App\Services\Organization\MemberManagementService;
use App\Services\Organization\MemberScope;
use App\Services\Organization\MemberService;
use App\Services\Organization\OrganizationAccountService;
use App\Support\PermissionCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Quản lý TÀI KHOẢN của tổ chức: danh sách, thêm, sửa, gán lớp phụ trách
 * cho giáo viên và đặt lại mật khẩu tài khoản quản trị.
 *
 * Mỗi tài khoản / hồ sơ thành viên có **đúng 1 vai trò** — "loại thành viên"
 * đã được gộp vào vai trò (`roles.member_kind`).
 * /
 */
class OrganizationMemberController extends Controller
{
    use RendersUnpaginatedLists;

    /**
     * Nhóm tab của trang Tài khoản.
     * /
     */
    public const GROUP_TEACHERS = 'teachers';

    public const GROUP_STUDENTS = 'students';

    public const GROUP_ACCOUNTS = 'accounts';

    /**
     * Vai trò được gán cho tài khoản quản trị tạo từ trang "Tài khoản quản trị".
     *
     * Chủ tổ chức là người duy nhất cấp tài khoản Quản trị viên.
     * /
     */
    public const ACCOUNT_ROLE_SLUG = 'org-admin';

    public function __construct(
        protected MemberService $members,
        protected MemberManagementService $management,
        protected MemberScope $scope,
        protected OrganizationAccountService $accounts,
        protected ClassAssignmentPolicy $classPolicy,
    ) {}

    /**
     * Slug vai trò cố định theo tab (server không tin giá trị từ client).
     *
     * @return array<string, string> map group => role slug
     * /
     */
    protected function fixedRoleSlugByGroup(): array
    {
        return [
            self::GROUP_TEACHERS => 'instructor',
            self::GROUP_STUDENTS => 'student',
        ];
    }

    /**
     * Nhóm người (`member_kind`) ứng với tab.
     *
     * @return array<string, string> map group => kind
     * /
     */
    protected function fixedKindByGroup(): array
    {
        return [
            self::GROUP_TEACHERS => 'teacher',
            self::GROUP_STUDENTS => 'student',
        ];
    }

    /**
     * Nhóm (tab) mà một thành viên thuộc về — suy ra từ VAI TRÒ THẬT.
     *
     * Dùng khi SỬA hồ sơ: server không tin `group` gửi lên từ client (link
     * "Sửa hồ sơ" có thể thiếu tham số này). Nếu không suy ra, sinh viên sẽ
     * bị đổi vai trò thành giảng viên khi mở modal sửa từ tab "Sinh viên".
     * /
     */
    protected function groupForMember(OrganizationMember $member): string
    {
        return $member->isStudent()
            ? self::GROUP_STUDENTS
            : self::GROUP_TEACHERS;
    }

    /**
     * Nhóm tab đang chọn (đã kiểm tra quyền).
     *
     * Mặc định là tab "Giảng viên" — không còn tab "Tất cả" (danh sách được
     * ưu tiên, tách theo nhóm người).
     * /
     */
    protected function currentGroup(Request $request, bool $canManageAccounts = false): string
    {
        $group = (string) $request->input('group', self::GROUP_TEACHERS);

        return match ($group) {
            self::GROUP_TEACHERS, self::GROUP_STUDENTS => $group,
            self::GROUP_ACCOUNTS => $canManageAccounts ? self::GROUP_ACCOUNTS : self::GROUP_TEACHERS,
            default => self::GROUP_TEACHERS,
        };
    }

    /**
     * Người dùng có quyền xem tab "Tài khoản quản trị" không?
     *
     * Tab này dành cho CHỦ TỔ CHỨC (quản lý tài khoản Quản trị viên) và
     * người có quyền đặt lại mật khẩu tài khoản.
     * /
     */
    protected function canSeeAccountsTab(?User $actor): bool
    {
        if ($actor === null) {
            return false;
        }

        return $actor->can('organization.accounts.manage')
            || $actor->can('organization.accounts.reset-password');
    }

    /**
     * Tham số URL quay lại trang danh sách.
     *
     * Bỏ `group` khi đang ở tab mặc định ("Giảng viên") — URL gọn hơn và
     * khớp với link tĩnh trong test.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     * /
     */
    protected function indexParams(string $group, array $extra = []): array
    {
        $params = $extra;

        if ($group !== self::GROUP_TEACHERS) {
            $params['group'] = $group;
        }

        return $params;
    }

    public function index(Request $request)
    {
        $organization = $this->organization($request);
        $vertical = $organization->vertical();
        $actor = $request->user();

        // CHỦ TỔ CHỨC quản lý tài khoản quản trị (thêm/sửa/xoá) + đặt lại mật khẩu.
        // Quản trị viên (`org-admin`) không có 2 quyền này.
        $canManageAccounts = $actor !== null && $actor->can('organization.accounts.manage');
        $canResetAccountPassword = $actor !== null && $actor->can('organization.accounts.reset-password');
        $group = $this->currentGroup($request, $canManageAccounts || $canResetAccountPassword);

        $members = OrganizationMember::query()
            ->with(['user', 'department', 'role', 'teachingAssignments.class', 'classes'])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = trim((string) $request->input('search'));
                // GĐ9 (C-01): `full_name` / `email` đã bị xoá khỏi bảng
                // `organization_members` → tìm trong `users` (nguồn duy nhất).
                $query->where(function ($inner) use ($search): void {
                    $inner->where('member_code', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($userQuery) => $userQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->when($request->filled('department_id'), fn ($query) => $query->where('department_id', $request->input('department_id')))
            ->when($request->filled('role_id'), fn ($query) => $query->where('role_id', $request->input('role_id')))
            ->when(in_array($group, ['teachers', 'students'], true), function ($query) use ($request, $group): void {
                $kind = $this->fixedKindByGroup()[$group];

                $query->whereHas('role', fn ($roleQuery) => $roleQuery->where('member_kind', $kind));
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            // GĐ9 (C-01): sắp xếp theo tên trong `users`.
            ->orderBy(\App\Models\User::query()->select('name')->whereColumn('users.id', 'organization_members.user_id')->limit(1));

        // Giảng viên chỉ thấy sinh viên trong lớp mình phụ trách.
        $members = $this->listResults(
            $this->scope->apply($members, $actor, $organization)
        );

        // Hồ sơ thành viên đang sửa (mở modal sửa từ danh sách).
        $editingMember = null;

        if ($request->filled('edit')) {
            $editingMember = OrganizationMember::query()
                ->with(['department', 'role', 'teachingAssignments.class', 'classes'])
                ->where('organization_id', $organization->getKey())
                ->find((int) $request->input('edit'));

            if ($editingMember !== null) {
                $this->management->assertCanManage($actor, $editingMember, 'sửa', $organization);

                abort_unless(
                    $this->scope->canView($actor, $editingMember, $organization),
                    404,
                );

                // Modal sửa phải dùng nhóm THẬT của thành viên — nếu URL sai
                // `group` (vd. mở từ link cũ không có tham số) thì chuyển tab
                // về đúng nhóm để vai trò không bị đổi nhầm.
                $memberGroup = $this->groupForMember($editingMember);

                if ($memberGroup !== $group) {
                    return redirect()->route(
                        'organization.members.index',
                        $this->indexParams($memberGroup, ['edit' => $editingMember->getKey()]),
                    );
                }
            }
        }

        return view('organization.members.index', [
            'organization' => $organization,
            'vertical' => $vertical,
            'group' => $group,
            'members' => $members,
            // Khoa (cấp 1) — luôn hiển thị.
            'departments' => Department::query()
                ->where('organization_id', $organization->getKey())
                ->whereNull('parent_id')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
            // Ngành (cấp 2) — danh sách đầy đủ, JS sẽ lọc theo khoa đã chọn.
            'majors' => Department::query()
                ->where('organization_id', $organization->getKey())
                ->whereNotNull('parent_id')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
            'statuses' => OrganizationMember::statuses(),
            'organizationRoles' => Role::query()
                ->where('organization_id', $organization->getKey())
                ->orderByDesc('hierarchy_level')
                ->orderBy('name')
                ->get(),
            // Lớp học dùng cho modal "Phân công lớp" của dòng giáo viên.
            'classes' => $this->assignableClasses($request, $organization, $vertical),
            // Giới hạn số lớp phụ trách cho mỗi giảng viên (cấu hình tổ chức).
            'maxClassesPerTeacher' => $this->classPolicy->maxClassesPerTeacher($organization),
            // Tài khoản Quản trị viên — chỉ nạp khi mở tab tương ứng.
            'adminAccounts' => $group === self::GROUP_ACCOUNTS
                ? $this->accounts->listAdminAccounts($organization)
                : null,
            // Hồ sơ đang sửa trong modal.
            'editingMember' => $editingMember,
            // Quyền hành động theo từng nhóm thành viên — server tính sẵn,
            // view chỉ dùng để ẩn/hiện nút, không phải nơi kiểm tra bảo mật.
            'canManageAll' => $actor !== null && $actor->can('organization.members.manage'),
            'canManageTeachers' => $actor !== null && $actor->can('organization.teachers.manage'),
            'canManageStudents' => $actor !== null && $actor->can('organization.students.manage'),
            'canAssignTeachers' => $actor !== null && $actor->can('organization.teachers.assign'),
            // Chủ tổ chức: thêm/sửa/xoá tài khoản Quản trị viên.
            'canManageAccounts' => $canManageAccounts,
            // Đặt lại mật khẩu tài khoản quản trị.
            'canResetAccountPassword' => $canResetAccountPassword,
            // RESET 2FA cho tài khoản cấp dưới (chủ tổ chức / quản trị bảo mật).
            'canResetMfa' => $actor !== null && $actor->can('organization.security.manage'),
        ]);
    }

    /**
     * Phân công / gỡ lớp phụ trách cho giáo viên.
     *
     * Dùng chung nguồn sự thật `teaching_assignments` với trang quản lý lớp.
     * /
     */
    public function syncClasses(Request $request, OrganizationMember $member): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $member->organization_id === (int) $organization->getKey(), 404);

        $this->management->assertCanManageType($request->user(), $member->kind(), 'phân công lớp cho');

        $classes = (array) $request->input('classes', []);

        // Giới hạn số lớp phụ trách cho mỗi giảng viên (cấu hình trong
        // "Cài đặt tổ chức" → "Cấu trúc").
        $message = $this->classPolicy->validateCount($organization, count($classes));

        if ($message !== null) {
            throw ValidationException::withMessages([
                'classes' => $message,
            ]);
        }

        // Gỡ các lớp không còn được chọn.
        $current = $member->teachingAssignments()->pluck('class_id')->map(fn ($id) => (int) $id)->all();
        $keep = $this->resolveClassIds($organization, $classes);

        // Lớp phụ trách phải thuộc KHOA của giảng viên — giảng viên chỉ
        // phụ trách lớp trong khoa của mình.
        if ($keep !== [] && $member->department_id !== null) {
            $foreign = ClassRoom::query()
                ->where('organization_id', $organization->getKey())
                ->whereIn('id', $keep)
                ->where(function ($query) use ($member): void {
                    $query->whereNull('department_id')
                        ->orWhere('department_id', '!=', $member->department_id);
                })
                ->exists();

            if ($foreign) {
                throw ValidationException::withMessages([
                    'classes' => 'Lớp đã chọn không thuộc khoa của giảng viên. Vui lòng chọn lại.',
                ]);
            }
        }

        foreach (array_diff($current, $keep) as $classId) {
            $member->teachingAssignments()->where('class_id', $classId)->delete();

            // Gỡ khỏi `class_members` (giữ tương thích ngược).
            ClassRoom::query()
                ->whereKey($classId)
                ->first()
                ?->members()
                ->wherePivot('role', 'lecturer')
                ->detach($member->getKey());
        }

        // Gán các lớp mới.
        if ($keep !== []) {
            $this->members->syncTeachingAssignments($organization, $member, $keep);
        }

        return redirect()
            ->route('organization.members.index', ['group' => 'teachers'])
            ->with('status', 'Đã cập nhật lớp phụ trách của "'.$member->full_name.'".');
    }

    /**
     * Tạo tài khoản QUẢN TRỊ VIÊN mới cho tổ chức (User-only).
     *
     * Khác với "Thêm thành viên": không tạo hồ sơ `organization_members`
     * (tài khoản quản trị không cần mã thành viên / ngày sinh), chỉ tạo
     * tài khoản `users` kèm vai trò Quản trị viên.
     *
     * CHỈ CHỦ TỔ CHỨC được gọi — route gắn middleware
     * `permission:organization.accounts.manage`.
     * /
     */
    public function storeAccount(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'email' => [
                'required', 'email', 'max:190',
                Rule::unique('users', 'email'),
            ],
            'password' => ['nullable', 'string', 'min:8', 'max:255'],
            'role' => ['nullable', 'string', 'max:60'],
        ], [
            'name.required' => 'Họ tên là bắt buộc.',
            'email.required' => 'Email là bắt buộc — dùng làm tài khoản đăng nhập.',
            'email.unique' => 'Email này đã được sử dụng bởi một tài khoản khác trong hệ thống.',
            'password.min' => 'Mật khẩu phải có ít nhất 8 ký tự.',
        ]);

        // Vai trò CỐ ĐỊNH — server không tin giá trị gửi lên từ client.
        $role = app(\App\Services\Rbac\OrganizationRoleService::class)
            ->ensureRole($organization, self::ACCOUNT_ROLE_SLUG);

        abort_if($role === null, 422, 'Vai trò Quản trị viên không hợp lệ với tổ chức này.');

        $password = (string) ($data['password'] ?? '');

        if ($password === '') {
            $password = Str::random(12);
        }

        $user = DB::transaction(function () use ($organization, $data, $role, $password): User {
            $user = User::create([
                'name' => $data['name'],
                'email' => Str::lower(trim($data['email'])),
                'password' => $password,
                'organization_id' => $organization->getKey(),
                'must_change_password' => true,
                'email_verified_at' => now(),
            ]);

            $user->roles()->attach($role->getKey(), [
                'granted_at' => now(),
                'granted_by' => auth()->id(),
            ]);

            return $user;
        });

        return redirect()
            ->route('organization.members.index', ['group' => self::GROUP_ACCOUNTS])
            ->with('status', 'Đã tạo tài khoản Quản trị viên "'.$user->name.'".')
            ->with('temporary_password', [
                'name' => $user->name,
                'email' => $user->email,
                'password' => $password,
            ]);
    }

    /**
     * Sửa tài khoản Quản trị viên (CHỦ TỔ CHỨC).
     *
     * Sửa được: họ tên, email, mật khẩu (để trống = không đổi).
     * /
     */
    public function updateAccount(Request $request, User $user): RedirectResponse
    {
        $organization = $this->organization($request);

        // Chống chéo tenant: tài khoản phải thuộc đúng tổ chức hiện tại.
        abort_unless((int) $user->organization_id === (int) $organization->getKey(), 404);

        // Chỉ CHỦ TỔ CHỨC được sửa tài khoản quản trị (chặn 403).
        $this->management->assertCanManageAccount($request->user(), $user, 'sửa');

        abort_unless(
            $this->accounts->isAdminAccount($user),
            404,
        );

        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'email' => [
                'required', 'email', 'max:190',
                Rule::unique('users', 'email')->ignore($user->getKey()),
            ],
            'password' => ['nullable', 'string', 'min:8', 'max:255'],
        ], [
            'name.required' => 'Họ tên là bắt buộc.',
            'email.required' => 'Email là bắt buộc — dùng làm tài khoản đăng nhập.',
            'email.unique' => 'Email này đã được sử dụng bởi một tài khoản khác trong hệ thống.',
            'password.min' => 'Mật khẩu phải có ít nhất 8 ký tự.',
        ]);

        $user->forceFill([
            'name' => $data['name'],
            'email' => Str::lower(trim($data['email'])),
        ]);

        // Mật khẩu chỉ đổi khi được nhập — và luôn bắt buộc đổi ở lần đăng nhập sau.
        if (! empty($data['password'])) {
            $user->forceFill([
                'password' => $data['password'],
                'must_change_password' => true,
                'password_changed_at' => now(),
                'failed_login_count' => 0,
                'locked_until' => null,
            ]);
        }

        $user->save();

        return redirect()
            ->route('organization.members.index', ['group' => self::GROUP_ACCOUNTS])
            ->with('status', 'Đã cập nhật tài khoản "'.$user->name.'".');
    }

    /**
     * Xoá tài khoản Quản trị viên (CHỦ TỔ CHỨC).
     *
     * Không cho xoá tài khoản chủ tổ chức và tài khoản đang đăng nhập.
     * /
     */
    public function destroyAccount(Request $request, User $user): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $user->organization_id === (int) $organization->getKey(), 404);

        // Chặn xoá chính mình — tránh tự khoá tài khoản chủ tổ chức.
        abort_if(
            (int) $request->user()->getKey() === (int) $user->getKey(),
            403,
            'Không thể xoá tài khoản đang đăng nhập.',
        );

        // Chặn xoá tài khoản chủ tổ chức — mỗi tổ chức chỉ có đúng 1.
        abort_if(
            $user->roles()->where('roles.is_owner', true)->exists(),
            403,
            'Không thể xoá tài khoản Chủ tổ chức.',
        );

        // Chỉ CHỦ TỔ CHỨC được xoá tài khoản quản trị (chặn 403).
        $this->management->assertCanManageAccount($request->user(), $user, 'xoá');

        abort_unless(
            $this->accounts->isAdminAccount($user),
            404,
        );

        $name = $user->name;

        DB::transaction(function () use ($user): void {
            // Thu hồi vai trò trước khi xoá tài khoản.
            $user->roles()->detach();
            $user->delete();
        });

        return redirect()
            ->route('organization.members.index', ['group' => self::GROUP_ACCOUNTS])
            ->with('status', 'Đã xoá tài khoản Quản trị viên "'.$name.'".');
    }

    /**
     * Gửi link đặt lại mật khẩu cho một tài khoản quản trị của tổ chức.
     * /
     */
    public function sendResetLink(Request $request, User $user): RedirectResponse
    {
        $organization = $this->organization($request);

        // Chống chéo tenant: tài khoản phải thuộc đúng tổ chức hiện tại.
        abort_unless((int) $user->organization_id === (int) $organization->getKey(), 404);

        if (! $this->accounts->isAdminAccount($user)) {
            return back()->with('error', 'Chỉ có thể đặt lại mật khẩu cho tài khoản Quản trị viên của tổ chức.');
        }

        $sent = $this->accounts->sendResetLink($user, $organization, $request->user());

        if (! $sent) {
            return back()->with('error', 'Không thể gửi link đặt lại mật khẩu tới email này.');
        }

        return back()->with('status', 'Đã gửi link đặt lại mật khẩu tới '.$user->email.'.');
    }

    /**
     * Đặt lại mật khẩu trực tiếp (khôi phục khẩu cấp khi email không nhận được).
     * /
     */
    public function resetPasswordDirect(Request $request, User $user): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $user->organization_id === (int) $organization->getKey(), 404);

        if (! $this->accounts->isAdminAccount($user)) {
            return back()->with('error', 'Chỉ có thể đặt lại mật khẩu cho tài khoản Quản trị viên của tổ chức.');
        }

        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ], [
            'password.min' => 'Mật khẩu mới phải có ít nhất 8 ký tự.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
        ]);

        $result = $this->accounts->resetPassword(
            $user,
            $organization,
            $data['password'],
            $request->user(),
        );

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('status', $result['message']);
    }

    /**
     * Chuyển danh sách mã lớp thành id lớp hợp lệ của tổ chức.
     *
     * @param  array<int, string>  $codes
     * @return array<int, int>
     * /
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
     * Mở modal thêm thành viên (popup trên trang danh sách).
     *
     * Route cũ `/members/create` được giữ lại nhưng chuyển hướng về trang
     * danh sách với modal mở sẵn — tránh trang riêng trùng nội dung.
     * /
     */
    public function create(Request $request)
    {
        $organization = $this->organization($request);

        $group = $this->currentGroup(
            $request,
            $this->canSeeAccountsTab($request->user()),
        );

        return redirect()
            ->route('organization.members.index', $this->indexParams($group, [
                'modal' => 'create',
            ]))
            ->with('status', 'Điền thông tin để thêm mới.');
    }

    public function store(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $group = $this->currentGroup(
            $request,
            $this->canSeeAccountsTab($request->user()),
        );

        // Tài khoản quản trị đi qua endpoint riêng (`storeAccount`) — không
        // tạo hồ sơ thành viên.
        abort_if($group === self::GROUP_ACCOUNTS, 404);

        // Ở tab cố định (giáo viên / học sinh) — vai trò do server quyết định,
        // không tin giá trị gửi lên từ client.
        $fixedSlug = $this->fixedRoleSlugByGroup()[$group] ?? null;

        // Kiểm tra quyền TRƯỚC khi validate — người không đủ quyền phải nhận
        // 403 chứ không phải lỗi form.
        $requestedSlug = $fixedSlug ?? (string) $request->input('role', '');

        if ($requestedSlug !== '') {
            // Nhóm người lấy từ catalog 5 vai trò cố định — không phụ thuộc
            // việc vai trò đã được tạo trong DB hay chưa.
            $this->management->assertCanManageType(
                $request->user(),
                PermissionCatalog::roleKindFor($requestedSlug),
                'tạo',
            );
        }

        $data = $this->validated($request, $organization, null, $fixedSlug);

        $member = $this->members->create($organization, $data);

        $temporaryPassword = $this->members->defaultPassword($data['dob'] ?? null);

        return redirect()
            ->route('organization.members.index', $this->indexParams($group))
            ->with('status', 'Đã thêm '.$member->roleLabel().' "'.$member->full_name.'".')
            ->with('temporary_password', [
                'name' => $member->full_name,
                'email' => $member->email,
                'password' => $temporaryPassword,
            ]);
    }

    /**
     * Mở modal sửa thành viên (popup trên trang danh sách).
     * /
     */
    public function edit(Request $request, OrganizationMember $member)
    {
        $organization = $this->organization($request);

        abort_unless((int) $member->organization_id === (int) $organization->getKey(), 404);

        $this->management->assertCanManage($request->user(), $member, 'sửa', $organization);

        // Giáo viên chỉ sửa được sinh viên trong lớp mình phụ trách.
        abort_unless(
            $this->scope->canView($request->user(), $member, $organization),
            404,
        );

        $group = $this->currentGroup(
            $request,
            $this->canSeeAccountsTab($request->user()),
        );

        // Sửa hồ sơ: nhóm quyết định vai trò = nhóm THẬT của thành viên.
        // Không tin `group` từ client (link có thể thiếu / sai).
        $group = $this->groupForMember($member);

        return redirect()
            ->route('organization.members.index', $this->indexParams($group, [
                'edit' => $member->getKey(),
            ]));
    }

    /**
     * Danh sách lớp mà người thao tác được phép gán cho thành viên.
     *
     * Dùng cho hai mục đích:
     * - Giáo viên: danh sách lớp phụ trách.
     * - Sinh viên: danh sách lớp đang học (bắt buộc).
     *
     * Chỉ quản trị tổ chức / trưởng đơn vị / giáo viên được gán — giáo viên
     * không tự phân công lớp cho mình.
     *
     * @return \Illuminate\Support\Collection<int, ClassRoom>
     * /
     */
    protected function assignableClasses(Request $request, Organization $organization, $vertical): \Illuminate\Support\Collection
    {
        if (! $vertical->hasClasses) {
            return collect();
        }

        $canAssign = $request->user()?->can('organization.members.manage')
            || $request->user()?->can('organization.teachers.manage')
            || $request->user()?->can('organization.teachers.assign')
            || $request->user()?->can('organization.students.manage');

        if (! $canAssign) {
            return collect();
        }

        return ClassRoom::query()
            ->where('organization_id', $organization->getKey())
            ->orderBy('name')
            ->get();
    }

    public function update(Request $request, OrganizationMember $member): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $member->organization_id === (int) $organization->getKey(), 404);

        $this->management->assertCanManage($request->user(), $member, 'sửa', $organization);

        $group = $this->currentGroup(
            $request,
            $this->canSeeAccountsTab($request->user()),
        );

        // Vai trò sau khi sửa — server tự quyết, KHÔNG tin input tùy tiện.
        //
        //   - Form luôn gửi `group` (tab đang mở) → vai trò cố định theo tab,
        //     nhưng CHỈ áp dụng khi tab khớp với nhóm thật của thành viên.
        //     Nếu tab lệch (vd. mở modal sửa sinh viên từ tab giảng viên) thì
        //     GIỮ NGUYÊN vai trò thật — tránh biến sinh viên thành giảng viên.
        //   - Không gửi `group` nhưng gửi `role` tường minh (API / luồng cũ)
        //     → cho phép đổi vai trò (vẫn kiểm tra quyền bên dưới).
        //   - Còn lại → giữ nguyên vai trò hiện tại của thành viên.
        $memberSlug = $member->role?->slug;
        $memberKind = $member->role?->kind();

        $requestedGroup = (string) $request->input('group', '');
        $requestedRole = (string) $request->input('role', '');

        $roleSlug = $memberSlug;

        if ($requestedGroup !== '') {
            $groupSlug = $this->fixedRoleSlugByGroup()[$this->currentGroup(
                $request,
                $this->canSeeAccountsTab($request->user()),
            )] ?? null;

            $groupKind = $groupSlug !== null
                ? PermissionCatalog::roleKindFor($groupSlug)
                : null;

            // Chỉ áp dụng vai trò cố định của tab khi thành viên đang là
            // thành viên thuần của nhóm đó (giảng viên / sinh viên). Vai trò
            // đặc biệt (vd. trưởng khoa) giữ nguyên.
            $isPlainMember = in_array($memberSlug, ['instructor', 'student'], true);

            if ($groupSlug !== null && $groupKind === $memberKind && $isPlainMember) {
                $roleSlug = $groupSlug;
            }
        } elseif ($requestedRole !== '') {
            $roleSlug = $requestedRole;
        }

        $fixedSlug = $roleSlug;

        $data = $this->validated($request, $organization, $member, $fixedSlug);

        $role = $this->members->resolveRole($organization, $data['role']);

        // Đổi vai trò ⇒ đổi nhóm người ⇒ cần quyền quản lý nhóm mới.
        // Kiểm tra TRƯỚC phạm vi dữ liệu để trả về 403 (không đủ quyền)
        // thay vì 404 (ngoài phạm vi).
        if ((int) $role->getKey() !== (int) ($member->role_id ?? 0)) {
            $this->management->assertCanManageType($request->user(), $role->kind(), 'đổi vai trò');
        }

        // Giáo viên chỉ sửa được sinh viên trong lớp mình phụ trách.
        abort_unless(
            $this->scope->canView($request->user(), $member, $organization),
            404,
        );

        $dobChanged = (string) ($data['dob'] ?? '') !== (string) ($member->dob?->toDateString() ?? '');

        $member->forceFill([
            'role_id' => $role->getKey(),
            'member_code' => ($data['member_code'] ?? null) ?: $member->member_code,
            'department_id' => $data['department_id'] ?? null,
            'status' => $data['status'],
            'dob' => $data['dob'] ?? null,
            'gender' => $data['gender'] ?? 'unknown',
        ])->save();

        // Đồng bộ vai trò của tài khoản (1 tài khoản = 1 vai trò).
        $this->members->assignRole($member, $role, $request->user()?->getKey());

        // Lớp phụ trách (giảng viên) / lớp đang học (sinh viên).
        if ($role->isTeacherKind()) {
            $this->members->syncTeachingAssignments($organization, $member, $data['classes'] ?? []);
        }

        if ($role->isStudentKind()) {
            $this->members->syncEnrollments($organization, $member, $data['classes'] ?? []);

            // Đồng bộ KHÓA (chương trình đào tạo) theo lớp của sinh viên —
            // khi khóa kết thúc, sinh viên sẽ được đánh dấu tốt nghiệp.
            $this->syncStudentCourseProgram($organization, $member);
        }

        // Đồng bộ thông tin tài khoản đăng nhập.
        // `users.email` là NOT NULL: khi thành viên không khai báo email thì
        // giữ nguyên email nội bộ đã sinh, không ghi đè bằng NULL.
        $user = $member->user;

        $user?->forceFill([
            'name' => $data['full_name'],
            'email' => $data['email'] ?? $user->email,
            'phone' => $data['phone'] ?? null,
        ])->save();

        // Ngày sinh đổi -> mật khẩu ban đầu (ddmmyyyy) cũng phải đổi theo.
        // Chỉ áp dụng khi tài khoản vẫn đang dùng mật khẩu ban đầu (chưa
        // tự đổi), tránh xoá mật khẩu do chính thành viên đã đặt.
        if ($dobChanged && $user !== null && $user->must_change_password) {
            $user->forceFill([
                'password' => $this->members->defaultPassword($data['dob'] ?? null),
                'must_change_password' => true,
            ])->save();
        }

        return redirect()
            ->route('organization.members.index', $this->indexParams($group))
            ->with('status', 'Đã cập nhật '.$member->roleLabel().' "'.$member->full_name.'".');
    }

    /**
     * Đặt lại mật khẩu thành viên theo ngày sinh (ddmmyyyy).
     *
     * Dùng khi thành viên quên mật khẩu. Mật khẩu mới bằng đúng ngày sinh,
     * thành viên vẫn phải đổi mật khẩu ở lần đăng nhập kế tiếp.
     * /
     */
    public function resetPassword(Request $request, OrganizationMember $member): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $member->organization_id === (int) $organization->getKey(), 404);

        $this->management->assertCanManage($request->user(), $member, 'đặt lại mật khẩu của', $organization);

        $result = $this->members->resetPasswordToDob($member);

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        return redirect()
            ->route('organization.members.index')
            ->with('status', $result['message']);
    }

    /**
     * Đánh dấu thành viên đã nghỉ việc / rời tổ chức + thu hồi quyền.
     * /
     */
    public function resign(Request $request, OrganizationMember $member): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $member->organization_id === (int) $organization->getKey(), 404);

        $this->management->assertCanManage($request->user(), $member, 'đánh dấu rời tổ chức cho', $organization);

        DB::transaction(function () use ($member): void {
            $member->forceFill(['status' => 'resigned'])->save();
            $this->members->revokeRoles($member);
        });

        return redirect()
            ->route('organization.members.index')
            ->with('status', 'Đã đánh dấu "'.$member->full_name.'" đã rời tổ chức và thu hồi quyền.');
    }

    public function destroy(Request $request, OrganizationMember $member): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $member->organization_id === (int) $organization->getKey(), 404);

        $this->management->assertCanManage($request->user(), $member, 'xoá', $organization);

        $name = $member->full_name;

        DB::transaction(function () use ($member): void {
            $this->members->revokeRoles($member);
            $member->delete();
        });

        return redirect()
            ->route('organization.members.index')
            ->with('status', 'Đã xoá thành viên "'.$name.'".');
    }

    /**
     * @return array<string, mixed>
     * /
     */
    protected function validated(
        Request $request,
        Organization $organization,
        ?OrganizationMember $ignore = null,
        ?string $fixedSlug = null,
    ): array {
        $memberId = $ignore?->getKey();

        // Khi sửa, bỏ qua chính tài khoản của thành viên đang sửa để email
        // không bị coi là trùng với chính nó.
        $userId = $ignore?->user_id;

        $data = $request->validate([
            'member_code' => [
                'nullable', 'string', 'max:50',
                Rule::unique('organization_members', 'member_code')
                    ->where('organization_id', $organization->getKey())
                    ->ignore($memberId),
            ],
            'full_name' => ['required', 'string', 'max:190'],
            'email' => [
                // Email là bắt buộc khi TẠO MỚI — là tài khoản đăng nhập.
                // Khi sửa, để trống nghĩa là giữ nguyên email hiện tại (không
                // ghi đè email nội bộ `@placeholder.local`).
                $ignore === null ? 'required' : 'nullable',
                'email', 'max:190',
                // `users.email` là UNIQUE TOÀN HỆ THỐNG (không giới hạn theo tổ
                // chức) — cùng một email chỉ có thể đăng nhập 1 tài khoản duy
                // nhất trên toàn hệ thống, kể cả thuộc các tổ chức khác nhau.
                Rule::unique('users', 'email')->ignore($userId),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            // Vai trò: có thể bỏ trống — khi đó dùng vai trò của tab đang mở
            // (nếu có) hoặc mặc định `student`.
            'role' => ['nullable', 'string', 'max:60'],
            // `classes` — với giáo viên là lớp phụ trách; với sinh viên là lớp
            // đang học (bắt buộc).
            'classes' => ['nullable', 'array'],
            'classes.*' => ['string', 'max:50'],
            // Khoa: BẮT BUỘC — mọi thành viên đều thuộc 1 khoa.
            'department_id' => [
                'required',
                'integer',
                Rule::exists('departments', 'id')->where('organization_id', $organization->getKey()),
            ],
            // Ngành: BẮT BUỘC — ngành thuộc khoa đã chọn (kiểm tra bên dưới).
            'major_id' => [
                'required',
                'integer',
                Rule::exists('departments', 'id')->where('organization_id', $organization->getKey()),
            ],
            // Trạng thái: form luôn gửi `active` (người dùng không chọn) —
            // đổi trạng thái thì dùng thao tác "Đánh dấu rời tổ chức".
            'status' => ['required', Rule::in(OrganizationMember::statuses())],
            // Ngày sinh là bắt buộc: mật khẩu tài khoản thành viên được
            // sinh tự động từ ngày sinh (ddmmyyyy).
            // Định dạng nhận: dd/mm/yyyy (hiển thị) hoặc yyyy-mm-dd (ISO).
            'dob' => ['required', 'string', new \App\Rules\BirthDate()],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other', 'unknown'])],
            'group' => ['nullable', 'string', 'max:20'],
        ], [
            'member_code.unique' => 'Mã đã tồn tại trong tổ chức này.',
            'email.required' => 'Email là bắt buộc — dùng làm tài khoản đăng nhập.',
            'email.unique' => 'Email này đã được sử dụng bởi một tài khoản khác trong hệ thống.',
            'dob.required' => 'Ngày sinh là bắt buộc — dùng làm mật khẩu đăng nhập ban đầu của thành viên.',
            'role.required' => 'Vui lòng chọn vai trò cho tài khoản.',
            'classes.required' => 'Vui lòng chọn ít nhất một lớp cho sinh viên.',
            'department_id.required' => 'Vui lòng chọn khoa.',
            'department_id.exists' => 'Khoa đã chọn không thuộc tổ chức này.',
            'major_id.required' => 'Vui lòng chọn ngành.',
            'major_id.exists' => 'Ngành đã chọn không thuộc tổ chức này.',
        ]);

        // Chuẩn hoá ngày sinh về định dạng ISO (y-m-d) trước khi lưu.
        $data['dob'] = \App\Rules\BirthDate::normalize($data['dob']);

        // Vai trò: LUÔN do tab đang mở quyết định (server không tin giá trị
        // gửi lên từ client). Không còn tab "Tất cả" nên không có dropdown.
        $data['role'] = $fixedSlug ?? ($ignore?->role?->slug ?? 'student');

        // Sinh viên BẮT BUỘC phải thuộc lớp — không có lớp thì không tính
        // được danh sách điểm danh / báo cáo.
        $isStudent = \App\Support\PermissionCatalog::roleKindFor($data['role']) === 'student';

        if ($isStudent && empty($data['classes'])) {
            throw ValidationException::withMessages([
                'classes' => 'Vui lòng chọn ít nhất một lớp cho sinh viên.',
            ]);
        }

        // Sinh viên chỉ thuộc 1 lớp (được học nhiều học phần trong lớp đó).
        if ($isStudent) {
            $message = $this->classPolicy->validateStudentClassCount(count($data['classes']));

            if ($message !== null) {
                throw ValidationException::withMessages([
                    'classes' => $message,
                ]);
            }
        }

        // Giới hạn số lớp phụ trách cho mỗi giảng viên (cấu hình trong
        // "Cài đặt tổ chức" → "Cấu trúc"). Chỉ áp dụng cho nhóm giảng viên.
        if (! $isStudent && ! empty($data['classes'])) {
            $message = $this->classPolicy->validateCount($organization, count($data['classes']));

            if ($message !== null) {
                throw ValidationException::withMessages([
                    'classes' => $message,
                ]);
            }
        }

        // NGÀNH phải thuộc KHOA đã chọn (cấu trúc: Khoa → Ngành).
        $departmentId = (int) ($data['department_id'] ?? 0);
        $majorId = (int) ($data['major_id'] ?? 0);

        $major = Department::query()
            ->where('organization_id', $organization->getKey())
            ->find($majorId);

        if ($major === null || (int) ($major->parent_id ?? 0) !== $departmentId) {
            throw ValidationException::withMessages([
                'major_id' => 'Ngành đã chọn không thuộc khoa đang chọn. Vui lòng chọn lại.',
            ]);
        }

        // Các lớp được chọn phải thuộc NGÀNH đã chọn — lớp luôn thuộc 1 ngành.
        // ÁP DỤNG CHO MỌI THÀNH VIÊN: giảng viên chỉ phụ trách lớp trong ngành
        // của mình, sinh viên chỉ học lớp trong ngành của mình.
        if (! empty($data['classes'])) {
            $codes = array_map('strval', $data['classes']);

            $selectedClasses = ClassRoom::query()
                ->where('organization_id', $organization->getKey())
                ->whereIn('code', $codes)
                ->get();

            // Lớp thuộc ngành khác với ngành đang chọn → báo lỗi.
            $foreign = $selectedClasses->filter(
                fn (ClassRoom $classroom): bool => $majorId > 0
                    && (int) ($classroom->department_id ?? 0) !== $majorId
            );

            if ($foreign->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'classes' => 'Lớp đã chọn không thuộc ngành đang chọn. Vui lòng chọn lại khoa/ngành/lớp.',
                ]);
            }
        }

        // Thành viên thuộc NGÀNH (đơn vị cấp 2) — đơn vị cha là khoa.
        $data['department_id'] = $majorId;

        return $data;
    }

    /**
     * Đồng bộ KHÓA (chương trình đào tạo) của sinh viên theo lớp đang học.
     *
     * Sinh viên chỉ thuộc 1 lớp → khóa của sinh viên là khóa của lớp đó.
     * Khi khóa kết thúc, hệ thống đánh dấu sinh viên tốt nghiệp.
     * /
     */
    protected function syncStudentCourseProgram(
        Organization $organization,
        OrganizationMember $member,
    ): void {
        $courseProgramId = ClassRoom::query()
            ->where('organization_id', $organization->getKey())
            ->whereHas('members', fn ($query) => $query
                ->where('organization_members.id', $member->getKey())
                // LƯU Ý: KHÔNG dùng `wherePivot()` ở đây.
                //
                // Bên trong `whereHas`, `wherePivot('role', 'student')` bị Laravel
                // hiểu sai thứ tự tham số → sinh SQL `and 'pivot' = 'role'`
                // (thiếu dấu `?`) → lỗi "Unknown column 'pivot' in 'WHERE'".
                // Phải chỉ định rõ cột của bảng pivot: `class_members.role`.
                ->where('class_members.role', 'student'))
            ->value('course_program_id');

        $member->forceFill([
            'course_program_id' => $courseProgramId !== null ? (int) $courseProgramId : null,
        ])->save();
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
