<?php

namespace App\Http\Middleware;

use App\Services\Organization\OrganizationSecurityService;
use App\Services\Tenant\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bắt buộc xác thực 2 yếu tố (GĐ8 — hạng mục 8.5).
 *
 * Chặn request khi:
 * 1. Tài khoản ĐÃ bật MFA nhưng phiên chưa xác minh -> đưa tới trang nhập
 * mã OTP. (Kể cả khi tổ chức KHÔNG bắt buộc — đã bật thì phải dùng.)
 * 2. Tổ chức bắt buộc MFA nhưng tài khoản chưa bật -> đưa tới trang thiết
 * lập.
 * 3. Tài khoản bị quản trị reset 2FA -> buộc thiết lập lại.
*/
class EnsureMfaVerified
{
    /**
     * Route được miễn trừ (thiết lập & xác minh MFA, đăng xuất).
     *
     * @var array<int, string>
    */
    protected const EXEMPT_ROUTES = [
        'mfa.setup',
        'mfa.confirm',
        'mfa.verify',
        'mfa.verify.submit',
        'logout',
    ];

    public function __construct(
        protected TenantContext $context,
        protected OrganizationSecurityService $security,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if ($request->routeIs(...self::EXEMPT_ROUTES)) {
            return $next($request);
        }

        // Đã bật MFA -> mọi request (trừ route miễn trừ) phải đã xác minh.
        if ($this->security->mfaEnabled($user)) {
            if (! $this->security->mfaVerified($request)) {
                return redirect()->route('mfa.verify');
            }

            return $next($request);
        }

        // Bị quản trị reset 2FA -> buộc thiết lập lại ứng dụng xác thực.
        if ($this->security->mfaResetRequired($user)) {
            return redirect()->route('mfa.setup');
        }

        // Tổ chức KHÔNG còn ép bắt buộc 2FA — thành viên tự bật nếu muốn.
        return $next($request);
    }
}
