<?php

namespace App\Support;

use App\Models\Permission;
use App\Models\Role;
use App\Support\Vertical\OrganizationVertical;
use App\Support\Vertical\VerticalProfile;

/**
 * Catalog permission chuẩn của hệ thống (docs/authorization.md).
 */
class PermissionCatalog
{
    /**
     * @var array<string, array{module: string, description: string}>
     */
    public const PERMISSIONS = [
        // Nền tảng — chỉ Super Admin
        'platform.organizations.view' => ['module' => 'platform', 'description' => 'Xem danh sách tổ chức'],
        'platform.organizations.create' => ['module' => 'platform', 'description' => 'Tạo tổ chức'],
        'platform.organizations.update' => ['module' => 'platform', 'description' => 'Cập nhật tổ chức'],
        'platform.organizations.approve' => ['module' => 'platform', 'description' => 'Duyệt tổ chức đăng ký'],
        'platform.organizations.activate' => ['module' => 'platform', 'description' => 'Kích hoạt tổ chức'],
        'platform.organizations.suspend' => ['module' => 'platform', 'description' => 'Tạm dừng tổ chức'],
        'platform.organizations.delete' => ['module' => 'platform', 'description' => 'Xóa tổ chức'],
        'platform.plans.manage' => ['module' => 'platform', 'description' => 'Quản lý gói dịch vụ'],
        'platform.subscriptions.manage' => ['module' => 'platform', 'description' => 'Quản lý thuê bao và thời hạn'],
        'platform.invoices.manage' => ['module' => 'platform', 'description' => 'Quản lý thanh toán và hóa đơn'],
        'platform.admins.manage' => ['module' => 'platform', 'description' => 'Quản lý tài khoản quản trị nền tảng'],
        'platform.notifications.broadcast' => ['module' => 'platform', 'description' => 'Gửi thông báo toàn hệ thống'],
        'platform.logs.view' => ['module' => 'platform', 'description' => 'Xem nhật ký hoạt động'],
        'platform.metrics.view' => ['module' => 'platform', 'description' => 'Xem chỉ số nền tảng'],

        // Tổ chức
        'organization.profile.view' => ['module' => 'organization', 'description' => 'Xem hồ sơ tổ chức'],
        'organization.profile.update' => ['module' => 'organization', 'description' => 'Cập nhật hồ sơ tổ chức'],
        'organization.subscription.view' => ['module' => 'organization', 'description' => 'Xem gói dịch vụ & hạn mức của tổ chức'],
        'organization.subscription.request' => ['module' => 'organization', 'description' => 'Gửi yêu cầu thuê bao / gia hạn gói dịch vụ'],
        'organization.branding.manage' => ['module' => 'organization', 'description' => 'Quản lý logo, màu sắc thương hiệu'],
        'organization.domains.manage' => ['module' => 'organization', 'description' => 'Quản lý tên miền phụ'],
        'organization.departments.view' => ['module' => 'organization', 'description' => 'Xem cơ cấu tổ chức'],
        'organization.departments.manage' => ['module' => 'organization', 'description' => 'Quản lý phòng ban, khoa, bộ môn'],
        'organization.members.view' => ['module' => 'organization', 'description' => 'Xem danh sách thành viên'],
        'organization.members.manage' => ['module' => 'organization', 'description' => 'Quản lý thành viên'],
        'organization.members.import' => ['module' => 'organization', 'description' => 'Import thành viên hàng loạt'],
        'organization.teachers.manage' => ['module' => 'organization', 'description' => 'Quản lý giáo viên (thêm/sửa/gán lớp cho giáo viên)'],
        'organization.students.manage' => ['module' => 'organization', 'description' => 'Quản lý học sinh (thêm/sửa/import danh sách học sinh)'],
        'organization.teachers.assign' => ['module' => 'organization', 'description' => 'Phân công giáo viên phụ trách lớp'],
        'organization.teaching_courses.view' => ['module' => 'organization', 'description' => 'Xem khóa học do giảng viên phụ trách'],
        'organization.teaching_courses.manage' => ['module' => 'organization', 'description' => 'Tạo / sửa khóa học & gán sinh viên vào khóa học'],
        'organization.accounts.reset-password' => ['module' => 'organization', 'description' => 'Đặt lại mật khẩu tài khoản của tổ chức'],
        'organization.accounts.manage' => ['module' => 'organization', 'description' => 'Quản lý tài khoản Quản trị viên (thêm/sửa/xoá)'],
        'organization.notifications.broadcast' => ['module' => 'organization', 'description' => 'Gửi thông báo tới thành viên tổ chức'],
        'organization.classes.view' => ['module' => 'organization', 'description' => 'Xem lớp, khóa học'],
        'organization.classes.manage' => ['module' => 'organization', 'description' => 'Quản lý lớp, khóa học, môn học'],
        'organization.courses.manage' => ['module' => 'organization', 'description' => 'Quản lý khóa học, môn học'],
        'organization.settings.manage' => ['module' => 'organization', 'description' => 'Cấu hình phương thức điểm danh, tham số'],
        'organization.security.manage' => ['module' => 'organization', 'description' => 'Cấu hình bảo mật riêng của tổ chức'],

        // Điểm danh
        'attendance.sessions.view' => ['module' => 'attendance', 'description' => 'Xem phiên điểm danh'],
        'attendance.sessions.create' => ['module' => 'attendance', 'description' => 'Tạo phiên điểm danh'],
        'attendance.sessions.update' => ['module' => 'attendance', 'description' => 'Cập nhật / mở phiên điểm danh'],
        'attendance.sessions.close' => ['module' => 'attendance', 'description' => 'Đóng phiên điểm danh'],
        'attendance.sessions.cancel' => ['module' => 'attendance', 'description' => 'Hủy phiên điểm danh'],
        'attendance.records.view' => ['module' => 'attendance', 'description' => 'Xem kết quả điểm danh'],
        'attendance.manual.mark' => ['module' => 'attendance', 'description' => 'Điểm danh thủ công'],
        'attendance.records.override' => ['module' => 'attendance', 'description' => 'Ghi đè trạng thái kết quả'],
        'attendance.records.export' => ['module' => 'attendance', 'description' => 'Xuất Excel kết quả'],
        'attendance.qr.issue' => ['module' => 'attendance', 'description' => 'Phát hành QR động'],
        'attendance.face.checkin' => ['module' => 'attendance', 'description' => 'Điểm danh bằng khuôn mặt'],
        'attendance.gps.verify' => ['module' => 'attendance', 'description' => 'Điểm danh bằng vị trí GPS'],
        'attendance.gps.manage' => ['module' => 'attendance', 'description' => 'Quản lý vị trí điểm danh (geo fence)'],

        // Sinh trắc học
        'biometric.face.enroll' => ['module' => 'biometric', 'description' => 'Đăng ký khuôn mặt của bản thân'],
        'biometric.face.manage' => ['module' => 'biometric', 'description' => 'Quản lý template khuôn mặt'],
        'biometric.face.view-logs' => ['module' => 'biometric', 'description' => 'Xem nhật ký truy cập sinh trắc học'],
        'biometric.data.export' => ['module' => 'biometric', 'description' => 'Xuất dữ liệu sinh trắc học'],

        // Điều chỉnh
        'adjustment.request.create' => ['module' => 'adjustment', 'description' => 'Gửi yêu cầu điều chỉnh'],
        'adjustment.request.review' => ['module' => 'adjustment', 'description' => 'Duyệt / từ chối yêu cầu điều chỉnh'],
        'adjustment.request.view-all' => ['module' => 'adjustment', 'description' => 'Xem toàn bộ yêu cầu điều chỉnh'],

        // Báo cáo
        'reports.view.own' => ['module' => 'reports', 'description' => 'Xem báo cáo cá nhân'],
        'reports.view.department' => ['module' => 'reports', 'description' => 'Xem báo cáo theo đơn vị'],
        'reports.view.all' => ['module' => 'reports', 'description' => 'Xem báo cáo toàn tổ chức'],
        'reports.export' => ['module' => 'reports', 'description' => 'Xuất báo cáo'],
        'reports.snapshot.manage' => ['module' => 'reports', 'description' => 'Quản lý snapshot báo cáo'],

        // Cổng thành viên
        'member.portal.access' => ['module' => 'member', 'description' => 'Truy cập cổng thành viên'],
        'member.history.view' => ['module' => 'member', 'description' => 'Xem lịch sử điểm danh'],
        'member.notification.view' => ['module' => 'member', 'description' => 'Xem thông báo'],
    ];

/**
 * Vai trò chuẩn của một tổ chức.
 *
 * Hệ thống chỉ có **5 vai trò cố định** — chủ tổ chức tự tạo vai trò mới
 * là không có (đã gỡ trang "Vai trò & Quyền"). Mỗi vai trò mang sẵn:
     *
     * - `level`  : cấp bậc (dùng để sắp xếp, chặn leo thang khi gán quyền).
 * - `scope`  : PHẠM VI DỮ LIỆU mặc định:
     *   - `organization` : toàn bộ tổ chức
     *   - `department`   : đơn vị của thành viên + các đơn vị con
     *   - `class`        : các lớp được phân công phụ trách
     *   - `self`         : chỉ bản thân
     * - `kind`   : NHÓM NGƯỜI của vai trò — `student` / `teacher` / `staff`.
 *   Thay cho cột `organization_members.member_type` đã bị gỡ.
     * - `owner`  : true cho duy nhất chủ tổ chức (quyền `*`).
 * - `permissions` : danh sách quyền (hằng số trong code — không sửa được từ UI).
 *
 * Lưu ý phân quyền tài khoản quản trị:
 *   - `org-owner` (Chủ tổ chức) : wildcard `*` → có `organization.accounts.manage`
 *     (tạo/sửa/xoá tài khoản Quản trị viên) + `organization.accounts.reset-password`.
 *   - `org-admin` (Quản trị viên) : quản lý TOÀN TRƯỜNG (giảng viên, sinh viên,
 *     các khoa) nhưng **KHÔNG** có `organization.accounts.manage` →
 *     không thêm/sửa/xoá tài khoản quản trị.
     *
     * @var array<string, array{level: int, scope: string, kind: string, owner: bool, name: string, permissions: array<int, string>}>
     */
    public const ORGANIZATION_ROLES = [
        'org-owner' => [
            'level' => 50,
            'scope' => 'organization',
            'kind' => 'staff',
            'owner' => true,
            'name' => 'Chủ tổ chức',
            'permissions' => ['*'],
        ],
        'org-admin' => [
            'level' => 40,
            'scope' => 'organization',
            'kind' => 'staff',
            'owner' => false,
            'name' => 'Quản trị viên',
            'permissions' => [
                'organization.profile.view',
                'organization.departments.view', 'organization.departments.manage',
                'organization.members.view', 'organization.members.manage', 'organization.members.import',
                'organization.teachers.manage', 'organization.students.manage', 'organization.teachers.assign',
                'organization.teaching_courses.view', 'organization.teaching_courses.manage',
                'organization.classes.view', 'organization.classes.manage', 'organization.courses.manage',
                'organization.settings.manage',
                'attendance.sessions.view', 'attendance.sessions.create', 'attendance.sessions.update',
                'attendance.sessions.close', 'attendance.sessions.cancel',
                'attendance.records.view', 'attendance.manual.mark', 'attendance.records.override',
                'attendance.records.export', 'attendance.qr.issue', 'attendance.face.checkin',
                'attendance.gps.verify', 'attendance.gps.manage',
                'biometric.face.enroll', 'biometric.face.manage',
                'adjustment.request.create', 'adjustment.request.review', 'adjustment.request.view-all',
                'reports.view.own', 'reports.view.department', 'reports.view.all', 'reports.export',
                'member.portal.access', 'member.history.view', 'member.notification.view',
            ],
        ],
        'dept-head' => [
            'level' => 30,
            'scope' => 'department',
            'kind' => 'teacher',
            'owner' => false,
            'name' => 'Trưởng đơn vị',
            'permissions' => [
                'organization.profile.view',
                'organization.departments.view', 'organization.departments.manage',
                'organization.members.view', 'organization.members.manage', 'organization.members.import',
                'organization.teachers.manage', 'organization.students.manage', 'organization.teachers.assign',
                'organization.teaching_courses.view', 'organization.teaching_courses.manage',
                'organization.classes.view', 'organization.classes.manage', 'organization.courses.manage',
                'organization.settings.manage',
                'attendance.sessions.view', 'attendance.sessions.create', 'attendance.sessions.update',
                'attendance.sessions.close', 'attendance.sessions.cancel',
                'attendance.records.view', 'attendance.manual.mark', 'attendance.records.override',
                'attendance.records.export', 'attendance.qr.issue', 'attendance.face.checkin',
                'attendance.gps.verify', 'attendance.gps.manage',
                'biometric.face.enroll', 'biometric.face.manage',
                'adjustment.request.create', 'adjustment.request.review', 'adjustment.request.view-all',
                'reports.view.own', 'reports.view.department', 'reports.export',
                'member.portal.access', 'member.history.view', 'member.notification.view',
            ],
        ],
        'instructor' => [
            'level' => 20,
            'scope' => 'class',
            'kind' => 'teacher',
            'owner' => false,
            'name' => 'Giảng viên',
            'permissions' => [
                'organization.profile.view',
                'organization.members.view',
                'organization.students.manage',
                'organization.classes.view',
                'organization.teaching_courses.view', 'organization.teaching_courses.manage',
                'attendance.sessions.view', 'attendance.sessions.create', 'attendance.sessions.update',
                'attendance.sessions.close',
                'attendance.records.view', 'attendance.manual.mark', 'attendance.records.override',
                'attendance.records.export', 'attendance.qr.issue', 'attendance.face.checkin',
                'attendance.gps.verify',
                'biometric.face.enroll',
                'adjustment.request.create', 'adjustment.request.review',
                'reports.view.own', 'reports.view.department', 'reports.export',
                'member.portal.access', 'member.history.view', 'member.notification.view',
            ],
        ],
        'student' => [
            'level' => 10,
            'scope' => 'self',
            'kind' => 'student',
            'owner' => false,
            'name' => 'Sinh viên / Học viên',
            'permissions' => [
                'attendance.face.checkin',
                'attendance.gps.verify',
                'biometric.face.enroll',
                'adjustment.request.create',
                'reports.view.own',
                'member.portal.access', 'member.history.view', 'member.notification.view',
            ],
        ],
    ];

    /**
     * Danh sách role chuẩn có hiệu lực với vertical của tổ chức.
     *
     * Hệ thống chỉ có 5 vai trò cố định — mọi tổ chức đều có đủ, kể cả
     * vertical `organization` (tổ chức chung): nhân viên dùng `instructor`,
     * "sinh viên" dùng `student`.
     *
     * @return array<int, string>
     */
    public static function roleSlugsFor(?VerticalProfile $vertical = null): array
    {
        return array_keys(self::ORGANIZATION_ROLES);
    }

    /**
     * Nhóm người mặc định của một vai trò chuẩn.
     *
     * @return string `student` | `teacher` | `staff`
     */
    public static function roleKindFor(string $slug): string
    {
        return self::ORGANIZATION_ROLES[$slug]['kind'] ?? 'staff';
    }

    /**
     * Vai trò này có phải chủ tổ chức không?
     */
    public static function isOwnerSlug(string $slug): bool
    {
        return (bool) (self::ORGANIZATION_ROLES[$slug]['owner'] ?? false);
    }

    /**
     * Tên hiển thị của role chuẩn, đổi theo vertical.
     *
     * VD: `instructor` → "Giáo viên" (trường phổ thông), "Giảng viên" (đại học);
     * `student` → "Học sinh" / "Sinh viên" / "Nhân viên" (tổ chức chung).
     */
    public static function roleNameFor(string $slug, ?VerticalProfile $vertical = null): string
    {
        $vertical ??= OrganizationVertical::university();

        $default = self::ORGANIZATION_ROLES[$slug]['name'] ?? $slug;

        return match ($slug) {
            'instructor' => $vertical->teacherLabel,
            'student' => $vertical->studentLabel,
            'dept-head' => $vertical->key === OrganizationVertical::KEY_ORGANIZATION
                ? 'Quản lý phòng ban'
                : ($vertical->key === OrganizationVertical::KEY_UNIVERSITY ? 'Trưởng khoa' : 'Trưởng khối'),
            default => $default,
        };
    }

    /**
     * Phạm vi dữ liệu mặc định của một vai trò chuẩn.
     */
    public static function roleScopeFor(string $slug): string
    {
        return self::ORGANIZATION_ROLES[$slug]['scope'] ?? 'self';
    }

    /**
     * @return array<int, string>
     */
    public static function allNames(): array
    {
        return array_keys(self::PERMISSIONS);
    }

    /**
     * Giải mã wildcard `*` thành danh sách permission cụ thể.
     *
     * Role của tổ chức KHÔNG bao giờ nhận permission nền tảng (module
     * `platform.*`) — quyền này thuộc về chủ sở hữu nền tảng.
     *
     * @param  array<int, string>  $permissions
     * @return array<int, string>
     */
    public static function expand(array $permissions): array
    {
        if (in_array('*', $permissions, true)) {
            $names = self::allNames();
        } else {
            $names = $permissions;
        }

        return array_values(array_unique(array_filter(
            $names,
            fn (string $name): bool => ! str_starts_with($name, 'platform.')
        )));
    }
}
