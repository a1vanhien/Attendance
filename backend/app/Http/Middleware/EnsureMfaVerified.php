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
 * Nếu tổ chức bật `mfa_required` và người dùng chưa bật MFA, mọi request
 * (trừ các route thiết lập / xác minh MFA) sẽ bị chuyển hướng về trang
 * thiết lập MFA.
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

        $organization = $this->context->organization() ?? $user->organization;

        if ($organization === null || ! $this->security->mfaRequired($organization)) {
            return $next($request);
        }

        if (! $this->security->mfaEnabled($user)) {
            return redirect()->route('mfa.setup');
        }

        if (! $this->security->mfaVerified($request)) {
            return redirect()->route('mfa.verify');
        }

        return $next($request);
    }
}
