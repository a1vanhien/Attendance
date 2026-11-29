<?php

namespace App\Services\Organization;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Services\Notification\NotificationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Đặt lại mật khẩu tài khoản quản trị của tổ chức (GĐ9 — bổ sung).
 *
 * Phạm vi: CHỈ các tài khoản quản trị của tổ chức (chủ tổ chức, quản trị
 * viên, trưởng đơn vị, giảng viên, nhân sự, nhân viên) — tức những tài khoản
 * KHÔNG thuộc diện chỉ dùng cổng thành viên. Sinh viên / học viên dùng luồng
 * "Quên mật khẩu" tự phục vụ hoặc mã mời của tổ chức.
 *
 * Cơ chế chính: tạo token đặt lại trong bảng `password_reset_tokens` và gửi
 * link qua email — tài khoản tự đặt mật khẩu mới, không ai (kể cả admin)
 * biết mật khẩu đó.
 */
class OrganizationAccountService
{
    /**
     * Slug vai trò QUẢN TRỊ VIÊN — tài khoản do Chủ tổ chức cấp và quản lý.
     */
    public const ADMIN_ROLE_SLUG = 'org-admin';

    public function __construct(
        protected NotificationService $notifications,
    ) {}

    /**
     * Gửi link đặt lại mật khẩu cho một tài khoản quản trị của tổ chức.
     *
     * @return bool true nếu đã gửi link thành công
     */
    public function sendResetLink(User $user, Organization $organization, ?User $actor = null): bool
    {
        $status = Password::sendResetLink(['email' => $user->email]);

        if ($status !== Password::RESET_LINK_SENT) {
            return false;
        }

        // Ghi nhận trong hộp thư trong ứng dụng để người dùng theo dõi được.
        $this->notifications->notify(
            $organization,
            (int) $user->getKey(),
            'account.password.reset',
            'Đặt lại mật khẩu',
            'Một liên kết đặt lại mật khẩu đã được gửi tới email '.$user->email.'. '
                .'Link có hiệu lực trong '.config('auth.passwords.users.expire', 60).' phút.',
            route('password.request'),
            'warning',
            ['requested_by' => $actor?->getKey()],
        );

        return true;
    }

    /**
     * Đặt lại mật khẩu trực tiếp (dùng khi khôi phục khẩn cấp — email không
     * nhận được, ví dụ email nội bộ `@placeholder.local`).
     *
     * @return array{ok: bool, message: string}
     */
    public function resetPassword(User $user, Organization $organization, string $password, ?User $actor = null): array
    {
        if (strlen($password) < 8) {
            return ['ok' => false, 'message' => 'Mật khẩu mới phải có ít nhất 8 ký tự.'];
        }

        $user->forceFill([
            'password' => bcrypt($password),
            'remember_token' => Str::random(60),
            'must_change_password' => true,
            'password_changed_at' => now(),
            'failed_login_count' => 0,
            'locked_until' => null,
        ])->save();

        // Thu hồi phiên đang hoạt động của tài khoản bị đặt lại mật khẩu.
        DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->delete();

        $this->notifications->notify(
            $organization,
            (int) $user->getKey(),
            'account.password.changed',
            'Mật khẩu đã được đặt lại',
            'Mật khẩu tài khoản của bạn đã được quản trị viên đặt lại. Vui lòng đặt mật khẩu mới khi đăng nhập.',
            route('login'),
            'warning',
            ['requested_by' => $actor?->getKey()],
        );

        return [
            'ok' => true,
            'message' => 'Đã đặt lại mật khẩu cho "'.$user->name.'". Người dùng sẽ được yêu cầu đổi mật khẩu khi đăng nhập.',
        ];
    }

    /**
     * Tài khoản này có thuộc diện "quản trị tổ chức" không?
     *
     * Loại trừ sinh viên / học viên — họ dùng luồng tự phục vụ.
     */
    public function isOrganizationAccount(?User $user): bool
    {
        if ($user === null || $user->is_platform_admin) {
            return false;
        }

        if ($user->organization_id === null) {
            return false;
        }

        // Nếu tài khoản chỉ gắn vai trò sinh viên / học viên -> không phải tài khoản quản trị.
        $member = $user->member;

        if ($member !== null && $member->isStudent()) {
            return false;
        }

        return true;
    }

    /**
     * Tài khoản này là QUẢN TRỊ VIÊN (`org-admin`) không?
     *
     * Chỉ những tài khoản mang vai trò Quản trị viên — những tài khoản mà
     * CHỦ TỔ CHỨC cấp và quản lý được (thêm/sửa/xoá).
     */
    public function isAdminAccount(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        return $user->roles()
            ->where('roles.slug', self::ADMIN_ROLE_SLUG)
            ->exists();
    }

    /**
     * Tìm tài khoản quản trị theo email trong phạm vi tổ chức.
     */
    public function findAccount(Organization $organization, string $email): ?User
    {
        $user = User::query()
            ->where('email', strtolower(trim($email)))
            ->where('organization_id', $organization->getKey())
            ->first();

        if ($user === null || ! $this->isOrganizationAccount($user)) {
            return null;
        }

        return $user;
    }

    /**
     * Danh sách tài khoản QUẢN TRỊ VIÊN của tổ chức.
     *
     * Chỉ gồm tài khoản mang vai trò `org-admin` — chính là những tài khoản
     * mà Chủ tổ chức tạo / sửa / xoá được. Không gồm chủ tổ chức, giảng viên
     * hay sinh viên.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    public function listAdminAccounts(Organization $organization)
    {
        return User::query()
            ->where('organization_id', $organization->getKey())
            ->where('is_platform_admin', false)
            ->whereHas('roles', fn ($query) => $query->where('roles.slug', self::ADMIN_ROLE_SLUG))
            ->with(['member', 'roles'])
            ->orderBy('name')
            ->get();
    }

    /**
     * Danh sách tài khoản quản trị của tổ chức (kèm hồ sơ thành viên nếu có).
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    public function listAccounts(Organization $organization)
    {
        return User::query()
            ->where('organization_id', $organization->getKey())
            ->where('is_platform_admin', false)
            ->with(['member', 'roles'])
            ->orderBy('name')
            ->get();
    }

    /**
     * Lọc ra các tài khoản thực sự là "quản trị tổ chức" (loại sinh viên).
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, User>  $users
     * @return Collection<int, User>
     */
    public function filterOrganizationAccounts($users)
    {
        return $users->filter(fn (User $user): bool => $this->isOrganizationAccount($user))->values();
    }

    /**
     * Hồ sơ thành viên tương ứng (nếu có) của tài khoản.
     */
    public function memberOf(User $user): ?OrganizationMember
    {
        return $user->member;
    }
}
