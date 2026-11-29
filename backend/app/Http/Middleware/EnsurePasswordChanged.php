<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bắt buộc đổi mật khẩu tạm (GĐ9 — bổ sung).
 *
 * Khi quản trị viên (tổ chức hoặc Super Admin) đặt lại mật khẩu cho một tài
 * khoản, cờ `must_change_password` được bật. Người dùng đó không được dùng
 * bất kỳ chức năng nào cho tới khi đổi mật khẩu — middleware này chuyển
 * hướng họ tới trang đổi mật khẩu.
 */
class EnsurePasswordChanged
{
    /**
     * Route được miễn trừ (đổi mật khẩu, đăng xuất, các luồng auth).
     *
     * @var array<int, string>
     */
    protected const EXEMPT_ROUTES = [
        'password.change',
        'password.change.store',
        'password.request',
        'password.email',
        'password.reset',
        'password.update',
        'mfa.setup',
        'mfa.confirm',
        'mfa.verify',
        'mfa.disable',
        'logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->must_change_password) {
            return $next($request);
        }

        if ($request->routeIs(...self::EXEMPT_ROUTES)) {
            return $next($request);
        }

        return redirect()->route('password.change');
    }
}
