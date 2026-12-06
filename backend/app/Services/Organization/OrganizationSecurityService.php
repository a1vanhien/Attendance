<?php

namespace App\Services\Organization;

use App\Models\Organization;
use App\Models\User;
use App\Models\UserLoginAttempt;
use Illuminate\Http\Request;

/**
 * Cấu hình bảo mật theo tổ chức (GĐ8 — hạng mục 8.5).
 *
 * Hỗ trợ:
 * - Khoá tài khoản sau N lần đăng nhập sai.
 * - Giới hạn số phiên đăng nhập đồng thời.
 * - Xác thực 2 yếu tố (MFA) cho tài khoản đã bật.
*/
class OrganizationSecurityService
{
    /**
     * Ghi nhận một lần đăng nhập (thành công / thất bại / bị chặn).
    */
    public function recordAttempt(
        string $email,
        string $result,
        ?User $user = null,
        ?Organization $organization = null,
        ?Request $request = null,
        ?string $reason = null,
    ): UserLoginAttempt {
        return UserLoginAttempt::query()->create([
            'organization_id' => $organization?->getKey(),
            'user_id' => $user?->getKey(),
            'email' => mb_substr($email, 0, 190),
            'ip_address' => $request?->ip(),
            'user_agent' => $request !== null ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            'result' => $result,
            'reason' => $reason,
        ]);
    }

    /**
     * Tài khoản có đang bị khoá do quá số lần đăng nhập sai không.
    */
    public function isLocked(User $user): bool
    {
        return $user->isLocked();
    }

    /**
     * Đăng ký một lần đăng nhập sai — khoá tài khoản khi vượt ngưỡng.
     *
     * @return bool true nếu tài khoản vừa bị khoá
    */
    public function registerFailure(User $user): bool
    {
        $organization = $user->organization;
        $maxFailed = (int) ($organization?->max_failed_logins ?? 0);

        if ($maxFailed <= 0) {
            return false;
        }

        $attempts = (int) $user->failed_login_count + 1;

        $attributes = ['failed_login_count' => $attempts];

        if ($attempts >= $maxFailed) {
            $lockoutMinutes = (int) ($organization?->lockout_minutes ?? 15);

            $attributes['locked_until'] = now()->addMinutes($lockoutMinutes);
            $attributes['failed_login_count'] = 0;
        }

        $user->forceFill($attributes)->save();

        return isset($attributes['locked_until']);
    }

    /**
     * Xoá bộ đếm lần sai sau khi đăng nhập thành công.
    */
    public function registerSuccess(User $user): void
    {
        if ((int) $user->failed_login_count === 0 && $user->locked_until === null) {
            return;
        }

        $user->forceFill([
            'failed_login_count' => 0,
            'locked_until' => null,
        ])->save();
    }

    /**
     * Số phiên đăng nhập đồng thời tối đa của tổ chức (0 = không giới hạn).
    */
    public function maxSessions(Organization $organization): int
    {
        return (int) $organization->max_login_sessions;
    }

    /**
     * Người dùng đã bật MFA chưa.
    */
    public function mfaEnabled(User $user): bool
    {
        return $user->mfa_enabled_at !== null;
    }

    /**
     * Tài khoản có bị quản trị reset 2FA và CẦN thiết lập lại không.
     *
     * Sau khi reset, `mfa_secret` bị xoá nhưng cột `mfa_reset_at` được giữ lại
     * -> tài khoản bị đẩy về trang thiết lập 2FA ở lần đăng nhập kế tiếp.
    */
    public function mfaResetRequired(User $user): bool
    {
        return $user->mfa_reset_at !== null && $user->mfa_enabled_at === null;
    }

    /**
     * Đánh dấu tài khoản cần thiết lập lại 2FA (sau khi quản trị reset).
    */
    public function markMfaResetRequired(User $user): void
    {
        $user->forceFill(['mfa_reset_at' => now()])->save();
    }

    /**
     * Người dùng đã đăng nhập bằng MFA trong phiên hiện tại chưa.
    */
    public function mfaVerified(Request $request): bool
    {
        return (bool) $request->session()->get('mfa_verified', false);
    }

    /**
     * Đánh dấu phiên hiện tại đã xác minh MFA.
    */
    public function markMfaVerified(Request $request): void
    {
        $request->session()->put('mfa_verified', true);
    }

    /**
     * Số lần đăng nhập sai gần đây của một email (dùng khi chưa biết user).
    */
    public function recentFailureCount(string $email, int $minutes = 15): int
    {
        return UserLoginAttempt::query()
            ->where('email', $email)
            ->where('result', UserLoginAttempt::RESULT_FAILURE)
            ->where('created_at', '>=', now()->subMinutes($minutes))
            ->count();
    }
}