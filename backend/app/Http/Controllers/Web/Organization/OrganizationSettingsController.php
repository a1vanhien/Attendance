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
use App\Services\Organization\TeachingCourseEnrollmentPolicy;
use App\Services\Security\LoginDeviceService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
     *
     * Tab "Cài đặt" là điểm vào gộp. Các mục Hồ sơ / Thương hiệu / Bảo mật /
     * Điểm danh vẫn nằm trong hub (người dùng sẽ di chuyển vào tab Cài đặt sau).
     *
     * Tab "Cấu trúc" (cây Khoa → Ngành → Lớp) đã chuyển ra menu bên trái.
    */
    public const TABS = [
        'settings' => [
            'label' => 'Cài đặt',
            'icon' => 'bi-gear',
            'full' => 'organization.settings.index',
            'permission' => 'organization.profile.view',
        ],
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
    ];

    public function __construct(
        protected AvatarService $avatars,
        protected DepartmentService $departments,
        protected ClassAssignmentPolicy $classPolicy,
        protected TeachingCourseEnrollmentPolicy $enrollmentPolicy,
        protected LoginDeviceService $loginDevices,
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

        $requested = (string) $request->query('tab', 'settings');

        $current = collect($tabs)->firstWhere('key', $requested)['key'] ?? ($tabs[0]['key'] ?? 'settings');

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

            // Chống gian lận: giới hạn số thiết bị đăng nhập đồng thời.
            $data['singleDeviceLogin'] = $this->loginDevices->singleDeviceEnabled($organization);
            $data['maxLoginDevices'] = $this->loginDevices->maxDevices($organization);
            $data['activeDevices'] = $this->loginDevices->devicesFor($request->user())
                ->take(50);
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
            $data['faceReviewThreshold'] = AttendanceMethodController::faceReviewThreshold($organization);
            $data['faceReviewThresholdLimit'] = (int) config('attendance.face.review_threshold_limit', 10);
        }

        if ($current === 'settings') {
            $data['vertical'] = $organization->vertical();
            // Giới hạn lớp phụ trách cho mỗi giảng viên.
            $data['maxClassesPerTeacher'] = $this->classPolicy->maxClassesPerTeacher($organization);
            $data['maxClassesPerTeacherLimit'] = ClassAssignmentPolicy::MAX_ALLOWED;
            // Số giảng viên chủ nhiệm / phụ trách tối đa mỗi lớp.
            $data['maxTeachersPerClass'] = $this->classPolicy->maxTeachersPerClass($organization);
            $data['maxTeachersPerClassLimit'] = ClassAssignmentPolicy::MAX_TEACHERS_PER_CLASS_ALLOWED;
            // Phạm vi lớp mà giảng viên được gom sinh viên vào khóa học.
            $data['enrollmentScope'] = $this->enrollmentPolicy->scope($organization);
            $data['enrollmentScopes'] = TeachingCourseEnrollmentPolicy::scopes();
            $data['enrollmentClasses'] = $this->enrollmentPolicy->allClasses($organization);
            $data['enrollmentClassIds'] = $this->enrollmentPolicy->customClassIds($organization);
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
            ->route('organization.settings.index', ['tab' => 'settings'])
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
            ->route('organization.settings.index', ['tab' => 'settings'])
            ->with('status', 'Đã lưu số giảng viên chủ nhiệm tối đa mỗi lớp.');
    }

    /**
     * Lưu phạm vi lớp mà giảng viên được gom sinh viên vào khóa học.
     *
     * Quyền: `organization.settings.manage`.
    */
    public function updateEnrollmentScope(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'teaching_course_enrollment_scope' => [
                'required',
                Rule::in(TeachingCourseEnrollmentPolicy::scopes()),
            ],
            'teaching_course_enrollment_class_ids' => ['nullable', 'array'],
            'teaching_course_enrollment_class_ids.*' => ['integer'],
        ], [
            'teaching_course_enrollment_scope.required' => 'Vui lòng chọn chế độ.',
            'teaching_course_enrollment_scope.in' => 'Chế độ không hợp lệ.',
        ]);

        $scope = $data['teaching_course_enrollment_scope'];

        $classIds = array_values(array_map(
            'intval',
            (array) ($data['teaching_course_enrollment_class_ids'] ?? [])
        ));

        // Chế độ `custom` bắt buộc phải có ít nhất 1 lớp.
        if ($scope === 'custom' && $classIds === []) {
            return redirect()
                ->route('organization.settings.index', ['tab' => 'settings'])
                ->withErrors([
                    'teaching_course_enrollment_class_ids' => 'Chế độ "Danh sách lớp do tổ chức chọn" cần chọn ít nhất một lớp.',
                ])
                ->with('status', 'Chưa lưu được cấu hình phạm vi gom sinh viên.');
        }

        // Chỉ nhận lớp thuộc tổ chức.
        $validClassIds = $this->enrollmentPolicy->allClasses($organization)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $classIds = array_values(array_filter(
            $classIds,
            fn (int $id): bool => in_array($id, $validClassIds, true)
        ));

        $this->enrollmentPolicy->save($organization, $scope, $classIds);

        return redirect()
            ->route('organization.settings.index', ['tab' => 'settings'])
            ->with('status', 'Đã lưu phạm vi gom sinh viên vào khóa học.');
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

    /**
     * Lưu chính sách chống gian lận: số thiết bị đăng nhập đồng thời.
     *
     * Quyền: `organization.settings.manage`.
    */
    public function updateAntiFraudPolicy(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'single_device_login' => ['nullable', 'boolean'],
            'max_login_devices' => ['nullable', 'integer', 'min:0', 'max:20'],
        ], [
            'max_login_devices.min' => 'Số thiết bị tối đa phải từ 0 trở lên.',
            'max_login_devices.max' => 'Số thiết bị tối đa không được vượt quá 20.',
        ]);

        $single = (bool) ($data['single_device_login'] ?? false);
        $max = max(0, (int) ($data['max_login_devices'] ?? 0));

        $this->loginDevices->setSingleDeviceEnabled($organization, $single);
        $this->loginDevices->setMaxDevices($organization, $single ? max(1, $max) : $max);

        // Quay lại đúng tab đang làm việc (hub) hoặc trang đầy đủ.
        $target = $request->input('_return_to');

        if (is_string($target) && $target !== '' && str_starts_with($target, '/')) {
            return redirect()
                ->to($target)
                ->with('status', 'Đã lưu chính sách chống gian lận — giới hạn thiết bị đăng nhập.');
        }

        return redirect()
            ->route('organization.settings.index', ['tab' => 'security'])
            ->with('status', 'Đã lưu chính sách chống gian lận — giới hạn thiết bị đăng nhập.');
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

    /**
     * Đơn vị cha hợp lệ cho TỪNG loại đơn vị — dùng để form/modal lọc động.
     *
     * Cấu trúc 3 tầng (trường đại học):
     * - Khoa  → không có cha.
     * - Ngành → cha là 1 Khoa.
     * - Lớp   → cha là 1 Ngành.
     *
     * @return array<string, array<int, array{id: int, name: string, code: string}>>
    */
    protected function parentOptionsByType(Organization $organization): array
    {
        $result = [];

        foreach (Department::types($organization->vertical()) as $type) {
            $result[$type] = $this->departments->parentOptions($organization, $type)->all();
        }

        return $result;
    }
}
