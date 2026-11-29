<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Services\Tenant\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chặn truy cập khi tổ chức đã hết hạn hoặc bị tạm dừng.
 */
class EnsureOrganizationActive
{
    public function __construct(
        protected TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $organization = $this->context->organization();

        if ($organization === null) {
            return $next($request);
        }

        if ($organization->status === Organization::STATUS_SUSPENDED
            || $organization->status === Organization::STATUS_EXPIRED) {
            return response()->json([
                'success' => false,
                'message' => 'Tổ chức hiện không hoạt động. Vui lòng liên hệ quản trị viên nền tảng.',
                'code' => 'SUBSCRIPTION_INACTIVE',
            ], 403);
        }

        if ($organization->status === Organization::STATUS_PENDING) {
            return response()->json([
                'success' => false,
                'message' => 'Tổ chức đang chờ được duyệt kích hoạt.',
                'code' => 'ORGANIZATION_PENDING',
            ], 403);
        }

        return $next($request);
    }
}
