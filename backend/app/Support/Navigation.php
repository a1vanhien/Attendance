<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\User;
use App\Services\Rbac\RoleScopeResolver;
use App\Support\Vertical\VerticalProfile;
use Illuminate\Support\Facades\Route;

/**
 * Sinh danh sách menu điều hướng theo VAI TRÒ của người dùng.
 *
 * Menu chỉ phục vụ UX — việc kiểm tra quyền thực sự luôn được thực hiện ở
 * middleware + Policy ở tầng server.
 *
 * Mô hình phân quyền 4 tầng (mỗi tầng một menu riêng, không trùng route):
 *
 * 1. Super Admin (platform admin)
 * → Quản trị nền tảng: Tổ chức · Gói dịch vụ · Thuê bao · Thanh toán
 * · Thông báo · Nhật ký.
 *
 * 2. Tổ chức (org-owner)
 * → Nhân sự (Tài khoản · Lớp học · Môn học)
 * Cơ cấu & cấu hình · Điểm danh · Báo cáo · Cá nhân.
 *
 * 3. Giảng viên (instructor)
 * → Giảng dạy (Khóa học của tôi · Lớp của tôi · Sinh viên của tôi)
 * Điểm danh · Báo cáo · Cá nhân.
 *
 * 4. Sinh viên (student)
 * → Cổng thành viên · Cá nhân.
*/
class Navigation
{
    /**
     * Nhóm vai trò (role slug) thuộc tầng "quản trị tổ chức".
     *
     * @var array<int, string>
    */
    protected const ORGANIZATION_ROLES = ['org-owner'];

    /**
     * Nhóm vai trò (role slug) thuộc tầng "giảng viên".
     *
     * @var array<int, string>
    */
    protected const INSTRUCTOR_ROLES = ['instructor'];

    /**
     * Nhóm vai trò (role slug) thuộc tầng "sinh viên".
     *
     * @var array<int, string>
    */
    protected const STUDENT_ROLES = ['student'];

    /**
     * Menu tầng 1 — Super Admin.
     *
     * @var array<int, array<string, mixed>>
    */
    protected const PLATFORM_ITEMS = [
        ['label' => 'Tổ chức', 'route' => 'platform.organizations.index', 'icon' => 'bi-building', 'permission' => 'platform.organizations.view'],
        ['label' => 'Gói dịch vụ', 'route' => 'platform.plans.index', 'icon' => 'bi-box-seam', 'permission' => 'platform.plans.manage'],
        ['label' => 'Thuê bao', 'route' => 'platform.subscriptions.index', 'icon' => 'bi-arrow-repeat', 'permission' => 'platform.subscriptions.manage'],
        ['label' => 'Thanh toán', 'route' => 'platform.invoices.index', 'icon' => 'bi-receipt', 'permission' => 'platform.invoices.manage'],
        ['label' => 'Giao dịch', 'route' => 'platform.payments.index', 'icon' => 'bi-credit-card', 'permission' => 'platform.payments.view'],
        ['label' => 'Cổng thanh toán', 'route' => 'platform.payment-gateways.index', 'icon' => 'bi-plug', 'permission' => 'platform.paymentgateways.manage'],
        ['label' => 'Trang chủ', 'route' => 'platform.landing.banners.index', 'icon' => 'bi-house-door', 'permission' => 'platform.landing.manage'],
        ['label' => 'Thông báo', 'route' => 'platform.notifications.index', 'icon' => 'bi-megaphone', 'permission' => 'platform.notifications.broadcast'],
        ['label' => 'Nhật ký', 'route' => 'platform.logs.index', 'icon' => 'bi-journal-text', 'permission' => 'platform.logs.view'],
    ];

    /**
     * Menu tầng 2 — Tổ chức.
     *
     * Thiết kế: menu PHẲNG theo 4 nhóm (1 lần bấm là tới đích, không phải
     * mở accordion trước). Mỗi nhóm dùng nhãn in hoa làm tiêu đề trang trí.
     *
     * Các trang cấu hình rải rác (hồ sơ / thương hiệu / bảo mật / điểm danh /
     * cơ cấu) được gộp vào HUB "Cài đặt tổ chức" → giảm 7 mục so với bản cũ.
     *
     * @var array<int, array<string, mixed>>
    */
    protected const ORGANIZATION_ITEMS = [
        [
            'group' => 'Nhân sự',
            'items' => [
                ['label' => 'Tài khoản', 'route' => 'organization.members.index', 'icon' => 'bi-person-lines-fill', 'permission' => 'organization.members.view'],
                ['label' => 'Cấu trúc', 'route' => 'organization.departments.index', 'icon' => 'bi-diagram-2', 'permission' => 'organization.departments.view'],
                ['label' => 'Lớp học', 'route' => 'organization.classes.index', 'icon' => 'bi-journal-bookmark', 'permission' => 'organization.classes.view'],
                ['label' => 'Khóa', 'route' => 'organization.course-programs.index', 'icon' => 'bi-mortarboard', 'permission' => 'organization.classes.view'],
                ['label' => 'Môn học', 'route' => 'organization.courses.index', 'icon' => 'bi-book', 'permission' => 'organization.courses.manage'],
            ],
        ],
        [
            'group' => 'Điểm danh',
            'items' => [
                ['label' => 'Phiên điểm danh', 'route' => 'organization.attendance.sessions.index', 'icon' => 'bi-calendar2-week', 'permission' => 'attendance.sessions.view'],
                ['label' => 'Duyệt khuôn mặt', 'route' => 'organization.biometric.face.manage', 'icon' => 'bi-person-bounding-box', 'permission' => 'biometric.face.review', 'badge' => 'organization.biometric.face.manage'],
                ['label' => 'Yêu cầu điều chỉnh', 'route' => 'organization.adjustments.index', 'icon' => 'bi-pencil-square', 'permission' => 'adjustment.request.review', 'badge' => 'organization.adjustments.index'],
            ],
        ],
        [
            'group' => 'Thống kê',
            'items' => [
                ['label' => 'Thống kê', 'route' => 'reports.overview', 'icon' => 'bi-graph-up-arrow', 'permissions' => ['reports.view.all', 'reports.view.department', 'reports.view.own']],
            ],
        ],
        [
            'group' => 'Cấu hình',
            'items' => [
                ['label' => 'Cài đặt tổ chức', 'route' => 'organization.settings.index', 'icon' => 'bi-sliders', 'permission' => 'organization.profile.view'],
                ['label' => 'Gói dịch vụ', 'route' => 'organization.subscription.index', 'icon' => 'bi-speedometer2', 'permission' => 'organization.subscription.view'],
            ],
        ],
    ];

    /**
     * Menu tầng 3 — Giảng viên.
     *
     * Thiết kế: menu PHẲNG (không accordion) — mọi mục hiện thẳng trong sidebar
     * để chỉ cần 1 lần bấm là tới đích, không phải mở nhóm trước.
     *
     * Mỗi mục có thể khai báo:
     * - `label`, `route`, `icon`, `permission`  → mục đơn.
     * - `group` (string) → dùng để gom các mục có tiêu đề nhóm nhỏ bên trên,
     * chỉ mang tính trang trí (không bấm được, không mở/đóng).
     * - `badge` (string) → tên badge đếm số lấy từ `MenuBadgeService`.
     *
     * @var array<int, array<string, mixed>>
    */
    protected const INSTRUCTOR_ITEMS = [
        [
            'group' => 'Giảng dạy',
            'items' => [
                ['label' => 'Khóa học của tôi', 'route' => 'organization.teaching-courses.index', 'icon' => 'bi-journal-richtext', 'permission' => 'organization.teaching_courses.view'],
                ['label' => 'Lớp của tôi', 'route' => 'organization.teaching.index', 'icon' => 'bi-journal-bookmark', 'permission' => 'attendance.sessions.view'],
                ['label' => 'Sinh viên của tôi', 'route' => 'organization.members.index', 'icon' => 'bi-mortarboard', 'permission' => 'organization.students.manage', 'params' => ['group' => 'students']],
            ],
        ],
        [
            'group' => 'Điểm danh',
            'items' => [
                ['label' => 'Phiên điểm danh', 'route' => 'organization.attendance.sessions.index', 'icon' => 'bi-calendar2-week', 'permission' => 'attendance.sessions.view'],
                ['label' => 'Duyệt khuôn mặt', 'route' => 'organization.biometric.face.manage', 'icon' => 'bi-person-bounding-box', 'permission' => 'biometric.face.review', 'badge' => 'organization.biometric.face.manage'],
                ['label' => 'Yêu cầu điều chỉnh', 'route' => 'organization.adjustments.index', 'icon' => 'bi-pencil-square', 'permission' => 'adjustment.request.review', 'badge' => 'organization.adjustments.index'],
            ],
        ],
        [
            'group' => 'Theo dõi',
            'items' => [
                ['label' => 'Thống kê', 'route' => 'reports.overview', 'icon' => 'bi-graph-up-arrow', 'permissions' => ['reports.view.own']],
            ],
        ],
        [
            'group' => 'Cá nhân',
            'items' => [
                ['label' => 'Cổng thành viên', 'route' => 'member.portal.index', 'icon' => 'bi-house-door', 'permission' => 'member.portal.access'],
            ],
        ],
    ];

    /**
     * Menu tầng 4 — Sinh viên.
     *
     * @var array<int, array<string, mixed>>
    */
    protected const STUDENT_ITEMS = [
        [
            'label' => 'Cổng thành viên',
            'icon' => 'bi-person-badge',
            'children' => [
                ['label' => 'Trang chủ', 'route' => 'member.portal.index', 'icon' => 'bi-house-door', 'permission' => 'member.portal.access'],
                ['label' => 'Lịch sử điểm danh', 'route' => 'member.history.index', 'icon' => 'bi-clock-history', 'permission' => 'member.history.view'],
                ['label' => 'Đăng ký khuôn mặt', 'route' => 'organization.biometric.face.index', 'icon' => 'bi-fingerprint', 'permission' => 'biometric.face.enroll'],
                ['label' => 'Yêu cầu điều chỉnh', 'route' => 'member.adjustments.index', 'icon' => 'bi-chat-square-text', 'permission' => 'adjustment.request.create'],
                ['label' => 'Thống kê của tôi', 'route' => 'reports.overview', 'icon' => 'bi-graph-up-arrow', 'permission' => 'reports.view.own'],
            ],
        ],
    ];

    /**
     * @return array<int, array<string, mixed>>
    */
    public static function forUser(?User $user, ?VerticalProfile $vertical = null): array
    {
        if ($user === null) {
            return [];
        }

        $vertical ??= self::resolveVertical($user);

        $sections = [];

        // Tầng 1 — Super Admin.
        if ($user->isPlatformAdmin()) {
            $items = self::visible(self::normalize([
                [
                    'label' => '',
                    'items' => self::PLATFORM_ITEMS,
                ],
            ]), $user);

            if ($items !== []) {
                $sections[] = [
                    'key' => 'platform',
                    'label' => 'Quản trị nền tảng',
                    'style' => 'flat',
                    'items' => $items,
                ];
            }
        }

        // Tầng 2/3/4 — theo vai trò trong tổ chức.
        // Super Admin không thuộc tổ chức nào thì KHÔNG có menu tổ chức.
        $persona = ($user->isPlatformAdmin() && $user->organization_id === null)
            ? 'platform'
            : self::persona($user);

        $catalog = match ($persona) {
            'organization' => self::ORGANIZATION_ITEMS,
            'instructor' => self::INSTRUCTOR_ITEMS,
            'student' => self::STUDENT_ITEMS,
            default => [],
        };

        if ($catalog !== []) {
            $catalog = self::normalize($catalog);
            $items = self::visible(self::relabel($catalog, $vertical, $persona), $user);

            if ($items !== []) {
                $sections[] = [
                    'key' => $persona,
                    'label' => self::sectionLabel($persona, $vertical),
                    // `flat`: mọi mục hiện thẳng, không dùng accordion.
                    'style' => in_array($persona, ['instructor', 'organization'], true) ? 'flat' : 'accordion',
                    'items' => $items,
                ];
            }
        }

        return array_values(array_filter(
            $sections,
            fn (array $section): bool => $section['items'] !== []
        ));
    }

    /**
     * Xác định tầng vai trò của người dùng.
     *
     * Ưu tiên theo role slug (đã gán cho user), sau đó suy ra từ quyền.
     *
     * Hệ thống chỉ có 4 vai trò cố định (`org-owner` / `org-admin` /
     * `instructor` / `student`) — không có vai trò tùy chỉnh nào rơi vào ngoài.
    */
    public static function persona(User $user): string
    {
        $roleSlugs = $user->roles()->pluck('slug')->all();

        foreach (self::ORGANIZATION_ROLES as $slug) {
            if (in_array($slug, $roleSlugs, true)) {
                return 'organization';
            }
        }

        foreach (self::INSTRUCTOR_ROLES as $slug) {
            if (in_array($slug, $roleSlugs, true)) {
                return 'instructor';
            }
        }

        foreach (self::STUDENT_ROLES as $slug) {
            if (in_array($slug, $roleSlugs, true)) {
                return 'student';
            }
        }

        // Không có slug chuẩn nào khớp — suy ra từ quyền + phạm vi dữ liệu.
        if ($user->can('organization.members.manage') || $user->can('organization.teachers.manage')) {
            return 'organization';
        }

        if ($user->can('organization.teaching_courses.manage') || $user->can('organization.students.manage')) {
            return 'instructor';
        }

        // Phạm vi `organization` / `department` → tầng quản trị tổ chức.
        $scope = app(RoleScopeResolver::class)->scopeLevel($user, self::currentOrganization($user));

        if (in_array($scope, ['organization', 'department'], true)
            && ($user->can('organization.departments.view') || $user->can('organization.classes.view'))
        ) {
            return 'organization';
        }

        if ($user->can('attendance.sessions.view')) {
            return 'instructor';
        }

        if ($user->can('member.portal.access')) {
            return 'student';
        }

        return 'guest';
    }

    /**
     * Tổ chức hiện tại của người dùng (dùng để resolve phạm vi dữ liệu).
    */
    protected static function currentOrganization(User $user): ?Organization
    {
        $organizationId = $user->organization_id;

        if ($organizationId === null) {
            return null;
        }

        return Organization::query()->find($organizationId);
    }

    /**
     * Nhãn nhóm menu theo tầng vai trò.
    */
    protected static function sectionLabel(string $persona, ?VerticalProfile $vertical): string
    {
        return match ($persona) {
            'organization' => 'Quản lý tổ chức',
            'instructor' => 'Giảng viên',
            'student' => 'Sinh viên',
            default => 'Menu',
        };
    }

    /**
     * Chuẩn hóa mọi catalog về cùng một shape: danh sách NHÓM, mỗi nhóm có
     * `label` (nhãn nhóm), `icon` (tuỳ chọn) và `items` (danh sách mục phẳng).
     *
     * - Catalog dạng cây (`children`) → mỗi nhóm cấp 1 thành một nhóm.
     * - Catalog dạng phẳng (`items`) → gom theo nhãn `group`.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
    */
    protected static function normalize(array $items): array
    {
        $groups = [];

        foreach ($items as $item) {
            if (isset($item['children'])) {
                $label = (string) ($item['label'] ?? '');

                $groups[] = [
                    'label' => $label,
                    'icon' => $item['icon'] ?? null,
                    'items' => array_values($item['children']),
                ];

                continue;
            }

            if (isset($item['items'])) {
                $label = (string) ($item['group'] ?? '');

                if (! isset($groups[$label])) {
                    $groups[$label] = [
                        'label' => $label,
                        'icon' => $item['icon'] ?? null,
                        'items' => [],
                    ];
                }

                foreach ($item['items'] as $child) {
                    $groups[$label]['items'][] = $child;
                }

                continue;
            }

            // Mục lẻ không thuộc nhóm nào.
            $groups['__flat__'] ??= ['label' => '', 'icon' => null, 'items' => []];
            $groups['__flat__']['items'][] = $item;
        }

        return array_values(array_map(
            fn (array $group): array => array_filter(
                $group,
                fn ($value): bool => $value !== null && $value !== ''
            ),
            $groups
        ));
    }

    /**
     * Xác định vertical của người dùng (theo tổ chức đang đăng nhập).
    */
    protected static function resolveVertical(User $user): ?VerticalProfile
    {
        $organization = $user->organization;

        return $organization?->vertical();
    }

    /**
     * Đổi nhãn menu theo vertical + ẩn module không áp dụng.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
    */
    protected static function relabel(array $groups, ?VerticalProfile $vertical, string $persona = 'organization'): array
    {
        if ($vertical === null) {
            return $groups;
        }

        $hiddenRoutes = [];

        if (! $vertical->hasClasses) {
            $hiddenRoutes[] = 'organization.classes.index';
            $hiddenRoutes[] = 'organization.teaching.index';
        }

        if (! $vertical->hasCourses) {
            $hiddenRoutes[] = 'organization.courses.index';
        }

        $labelMap = [
            'organization.departments.index' => $vertical->unitLabel,
            'organization.courses.index' => $vertical->courseLabel,
            'organization.classes.index' => $vertical->classLabel,
            'organization.members.index' => $persona === 'instructor'
                ? $vertical->studentLabel.' của tôi'
                : 'Tài khoản',
        ];

        $result = [];

        foreach ($groups as $group) {
            $items = [];

            foreach ($group['items'] ?? [] as $item) {
                if (isset($item['route']) && in_array($item['route'], $hiddenRoutes, true)) {
                    continue;
                }

                if (isset($item['label']) && isset($labelMap[$item['route'] ?? ''])) {
                    $item['label'] = $labelMap[$item['route']];
                }

                $items[] = $item;
            }

            if ($items === []) {
                continue;
            }

            $group['items'] = $items;
            $result[] = $group;
        }

        return $result;
    }

    /**
     * Lọc các mục menu theo quyền của người dùng.
     *
     * Shape chuẩn sau `normalize()`: mỗi nhóm có `group` + `items` (phẳng).
     * Nhóm không còn mục nào -> ẩn cả nhóm.
     *
     * Ngoài ra mọi mục có `route` đều được kiểm tra route có tồn tại hay không
     * để tránh hiển thị liên kết chết trong menu, và loại bỏ route trùng lặp.
     *
     * @param  array<int, array<string, mixed>>  $groups
     * @param  array<int, string>  $seenRoutes  Danh sách route đã dùng (để chống trùng).
     * @return array<int, array<string, mixed>>
    */
    protected static function visible(array $groups, User $user, array &$seenRoutes = []): array
    {
        $visible = [];

        foreach ($groups as $group) {
            // Shape cũ: mục đơn nằm trực tiếp trong danh sách (menu platform).
            if (! isset($group['items']) && (isset($group['route']) || isset($group['permission']) || isset($group['permissions']))) {
                $item = $group;

                if (self::passes($item, $user, $seenRoutes)) {
                    $visible[] = $item;
                }

                continue;
            }

            $items = [];

            foreach ($group['items'] ?? [] as $item) {
                if (self::passes($item, $user, $seenRoutes)) {
                    $items[] = $item;
                }
            }

            if ($items === []) {
                continue;
            }

            $group['items'] = $items;
            $visible[] = $group;
        }

        return $visible;
    }

    /**
     * Kiểm tra một mục menu có được hiển thị không (route tồn tại, đủ quyền,
     * chưa trùng route).
     *
     * @param  array<string, mixed>  $item
     * @param  array<int, string>  $seenRoutes
    */
    protected static function passes(array $item, User $user, array &$seenRoutes): bool
    {
        // Route không tồn tại -> ẩn mục (menu không được dẫn tới trang chết).
        if (isset($item['route']) && ! Route::has($item['route'])) {
            return false;
        }

        if (isset($item['permissions'])) {
            /** @var array<int, string> $required */
            $required = $item['permissions'];

            $allowed = false;

            foreach ($required as $permission) {
                if ($user->can($permission)) {
                    $allowed = true;

                    break;
                }
            }

            if (! $allowed) {
                return false;
            }
        } elseif (isset($item['permission']) && ! $user->can($item['permission'])) {
            return false;
        }

        // Route đã xuất hiện -> bỏ qua (tránh menu trùng lặp).
        if (isset($item['route'])) {
            if (in_array($item['route'], $seenRoutes, true)) {
                return false;
            }

            $seenRoutes[] = $item['route'];
        }

        return true;
    }
}
