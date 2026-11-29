<?php

namespace App\Support;

use App\Models\User;

/**
 * Xác định trang đích sau khi đăng nhập, theo vai trò của tài khoản.
 *
 * - Super Admin nền tảng -> khu vực quản trị nền tảng.
 * - Tài khoản CHỈ có quyền cổng thành viên (sinh viên / học viên) -> cổng
 *   thành viên, KHÔNG đưa vào dashboard của tổ chức (dữ liệu tổng hợp).
 * - Còn lại (chủ tổ chức, quản trị viên, giảng viên, nhân sự...) -> dashboard.
 */
final class PostLoginRedirect
{
    /**
     * Tài khoản có quyền quản lý tổ chức không.
     *
     * `attendance.sessions.view` là quyền mà mọi vai trò vận hành (quản trị
     * viên, trưởng đơn vị, giảng viên, nhân sự, nhân viên) đều có, còn sinh
     * viên thì không — nên đây là ranh giới phân biệt "quản trị" với
     * "chỉ dùng cổng thành viên".
     */
    protected const ORGANIZATION_MANAGEMENT_PERMISSION = 'attendance.sessions.view';

    /**
     * Quyền truy cập cổng thành viên.
     */
    protected const MEMBER_PORTAL_PERMISSION = 'member.portal.access';

    /**
     * Route đích sau khi đăng nhập.
     *
     * @param  string|null  $preferred  Route được yêu cầu cụ thể (vd. cổng
     *                                  thành viên khi đăng nhập từ trang đăng
     *                                  nhập dành cho sinh viên).
     */
    public function for(User $user, ?string $preferred = null): string
    {
        // Tài khoản vừa bị quản trị viên đặt lại mật khẩu -> buộc đổi trước.
        if ($user->must_change_password) {
            return 'password.change';
        }

        if ($user->is_platform_admin) {
            return 'platform.organizations.index';
        }

        if ($preferred !== null && $this->canReach($user, $preferred)) {
            return $preferred;
        }

        if ($this->isMemberOnly($user)) {
            return 'member.portal.index';
        }

        return 'dashboard';
    }

    /**
     * Tài khoản chỉ dùng được cổng thành viên (không quản lý tổ chức).
     */
    public function isMemberOnly(User $user): bool
    {
        if ($user->is_platform_admin) {
            return false;
        }

        return $user->can(self::MEMBER_PORTAL_PERMISSION)
            && ! $user->can(self::ORGANIZATION_MANAGEMENT_PERMISSION);
    }

    /**
     * Người dùng có quyền đi tới route được yêu cầu không.
     */
    protected function canReach(User $user, string $route): bool
    {
        if ($route === 'member.portal.index') {
            return $user->can(self::MEMBER_PORTAL_PERMISSION);
        }

        if ($route === 'dashboard') {
            return ! $this->isMemberOnly($user);
        }

        return true;
    }
}
