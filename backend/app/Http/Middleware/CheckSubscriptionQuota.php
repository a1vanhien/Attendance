<?php

namespace App\Http\Middleware;

use App\Services\Subscription\QuotaService;
use App\Services\Tenant\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kiểm tra hạn mức sử dụng theo gói dịch vụ trước khi thực hiện thao tác
 * tốn tài nguyên (tạo phiên điểm danh, gọi AI, thêm thành viên).
 */
class CheckSubscriptionQuota
{
    public function __construct(
        protected QuotaService $quota,
        protected TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next, string $resource = 'sessions'): Response
    {
        if (! config('tenant.guard_quota')) {
            return $next($request);
        }

        $organization = $this->context->organization();

        if ($organization === null) {
            return $next($request);
        }

        $this->quota->assertWithinQuota($organization, $resource);

        return $next($request);
    }
}
