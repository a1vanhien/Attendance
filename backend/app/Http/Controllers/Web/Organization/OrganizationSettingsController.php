<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Models\AttendanceMethod;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationProfile;
use App\Models\UserLoginAttempt;
use App\Services\Organization\AvatarService;
use App\Services\Organization\ClassAssignmentPolicy;
use App\Services\Organization\DepartmentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Hub "Cài đặt tổ chức" — gom các trang cấu hình rải rác vào một trang
 * có tab để menu bên trái gọn lại.
 *
 * QUAN TRỌNG: hub KHÔNG viết lại form. Mỗi tab chỉ `include` partial form
 * của trang cũ, giữ nguyên route POST/PUT → không phá vỡ dữ liệu hay link
 * cũ (`/organization/profile`, `/organization/branding`, …).
 *
 * Mỗi partial gửi kèm field ẩn `_return_to` trỏ về đúng tab của hub, để sau
 * khi lưu người dùng quay lại đúng tab đang làm việc (thay vì bị đẩy sang
 * trang cũ).
 */
class OrganizationSettingsController extends Controller
{
    /**
     * Các tab của hub: key => [nhãn, icon, route đầy đủ, quyền xem].
     */
    public const TABS = [
        'profile' => [
            'label' => 'Hồ sơ',
            'icon' => 'bi-info-circle',
            'full' => 'organization.profile.edit',
            'permission' => 'organization.profile.view',
        ],
        'branding' => [
            'label' => 'Thương hiệu',
            'icon' => 'bi-palette',
            'full' => 'organization.branding.edit',
            'permission' => 'organization.branding.manage',
        ],
        'security' => [
            'label' => 'Bảo mật',
            'icon' => 'bi-lock',
            'full' => 'organization.security.edit',
            'permission' => 'organization.security.manage',
        ],
        'methods' => [
            'label' => 'Điểm danh',
            'icon' => 'bi-sliders',
            'full' => 'organization.methods.edit',
            'permission' => 'organization.settings.manage',
        ],
        'structure' => [
            'label' => 'Cấu trúc',
            'icon' => 'bi-diagram-2',
            'full' => 'organization.departments.index',
            'permission' => 'organization.profile.view',
        ],
    ];

    public function __construct(
        protected AvatarService $avatars,
        protected DepartmentService $departments,
        protected ClassAssignmentPolicy $classPolicy,
    ) {}

    public function index(Request $request): View
    {
        $organization = $this->organization($request);

        // Chỉ hiện những tab mà người dùng có quyền.
        $tabs = collect(self::TABS)
            ->filter(fn (array $tab): bool => $request->user()?->can($tab['permission']) ?? false)
            ->map(fn (array $tab, string $key): array => $tab + ['key' => $key])
            ->values()
            ->all();

        $requested = (string) $request->query('tab', 'profile');

        $current = collect($tabs)->firstWhere('key', $requested)['key'] ?? ($tabs[0]['key'] ?? 'profile');

        $data = [
            'organization' => $organization,
            'tabs' => $tabs,
            'current' => $current,
            // URL quay lại đúng tab sau khi submit form trong hub.
            'hubReturn' => route('organization.settings.index', ['tab' => $current]),
        ];

        // Dữ liệu riêng cho từng tab.
        if ($current === 'profile' || $current === 'branding') {
            $data['profile'] = $organization->profile ?? new OrganizationProfile([
                'organization_id' => $organization->getKey(),
                'primary_color' => '#1e3a8a',
                'secondary_color' => '#2563eb',
            ]);
        }

        if ($current === 'security') {
            $data['recentAttempts'] = UserLoginAttempt::query()
                ->where('organization_id', $organization->getKey())
                ->orderByDesc('created_at')
                ->limit(20)
                ->get();

            $data['avatarAutoFromFace'] = $this->avatars->autoFromFaceEnabled($organization);
        }

        if ($current === 'methods') {
            $configured = AttendanceMethod::query()
                ->where('organization_id', $organization->getKey())
                ->get()
                ->keyBy('method');

            $methods = [];

            foreach (config('attendance.methods') as $method) {
                $methods[] = [
                    'method' => $method,
                    'label' => AttendanceMethodController::methodLabel($method),
                    'description' => AttendanceMethodController::methodDescription($method),
                    'is_enabled' => (bool) ($configured[$method]?->is_enabled ?? false),
                    'is_default' => (bool) ($configured[$method]?->is_default ?? false),
                ];
            }

            $data['methods'] = $methods;
            $data['faceMaxRetries'] = AttendanceMethodController::faceMaxRetries($organization);
            $data['faceMaxRetriesLimit'] = (int) config('attendance.face.max_retries_limit', 10);
        }

        if ($current === 'structure') {
            $data['vertical'] = $organization->vertical();
            $data['tree'] = $this->departments->tree($organization);
            $data['types'] = Department::types($organization->vertical());
            $data['parentOptions'] = $this->departments->flatOptions($organization);
            $data['memberCounts'] = $this->memberCounts($organization);
            $data['editingDepartment'] = null;
            // Giới hạn lớp phụ trách cho mỗi giảng viên.
            $data['maxClassesPerTeacher'] = $this->classPolicy->maxClassesPerTeacher($organization);
            $data['maxClassesPerTeacherLimit'] = ClassAssignmentPolicy::MAX_ALLOWED;
            // Số giảng viên chủ nhiệm / phụ trách tối đa mỗi lớp.
            $data['maxTeachersPerClass'] = $this->classPolicy->maxTeachersPerClass($organization);
            $data['maxTeachersPerClassLimit'] = ClassAssignmentPolicy::MAX_TEACHERS_PER_CLASS_ALLOWED;
        }

        return view('organization.settings.index', $data);
    }

    /**
     * Lưu giới hạn số lớp phụ trách cho mỗi giảng viên.
     *
     * Quyền: `organization.settings.manage`.
     */
    public function updateClassLimit(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'max_classes_per_teacher' => [
                'required',
                'integer',
                'min:1',
                'max:'.ClassAssignmentPolicy::MAX_ALLOWED,
            ],
        ], [
            'max_classes_per_teacher.required' => 'Vui lòng nhập số lớp tối đa.',
            'max_classes_per_teacher.min' => 'Số lớp tối đa phải ít nhất là 1.',
            'max_classes_per_teacher.max' => 'Số lớp tối đa không được vượt quá '
                .ClassAssignmentPolicy::MAX_ALLOWED.'.',
        ]);

        $this->classPolicy->setMaxClassesPerTeacher($organization, (int) $data['max_classes_per_teacher']);

        return redirect()
            ->route('organization.settings.index', ['tab' => 'structure'])
            ->with('status', 'Đã lưu giới hạn lớp phụ trách cho mỗi giảng viên.');
    }

    /**
     * Lưu giới hạn số giảng viên chủ nhiệm / phụ trách tối đa cho MỖI LỚP.
     *
     * Quyền: `organization.settings.manage`.
     */
    public function updateTeacherLimit(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'max_teachers_per_class' => [
                'required',
                'integer',
                'min:1',
                'max:'.ClassAssignmentPolicy::MAX_TEACHERS_PER_CLASS_ALLOWED,
            ],
        ], [
            'max_teachers_per_class.required' => 'Vui lòng nhập số giảng viên tối đa mỗi lớp.',
            'max_teachers_per_class.min' => 'Số giảng viên tối đa phải ít nhất là 1.',
            'max_teachers_per_class.max' => 'Số giảng viên tối đa không được vượt quá '
                .ClassAssignmentPolicy::MAX_TEACHERS_PER_CLASS_ALLOWED.'.',
        ]);

        $this->classPolicy->setMaxTeachersPerClass($organization, (int) $data['max_teachers_per_class']);

        return redirect()
            ->route('organization.settings.index', ['tab' => 'structure'])
            ->with('status', 'Đã lưu số giảng viên chủ nhiệm tối đa mỗi lớp.');
    }

    /**
     * Bật/tắt việc tự động lấy ảnh chụp khuôn mặt làm ảnh đại diện.
     *
     * Quyền: `organization.security.manage`.
     */
    public function updateAvatarPolicy(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'avatar_auto_from_face' => ['nullable', 'boolean'],
        ]);

        $this->avatars->setAutoFromFace($organization, (bool) ($data['avatar_auto_from_face'] ?? false));

        return redirect()
            ->route('organization.settings.index', ['tab' => 'security'])
            ->with('status', 'Đã cập nhật chính sách ảnh đại diện.');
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
     * @return \Illuminate\Support\Collection<string, int>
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
