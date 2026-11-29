<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Services\Tenant\TenantContext;
use App\Services\Tenant\TenantResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Xác định & xác thực tổ chức hiện tại cho các route API `/api/v1/*`.
 *
 * Khác với `EnsureTenantContext` (dùng cho web), middleware này chạy TRƯỚC
 * `auth:sanctum`:
 *  - Một request API không hợp lệ (không token / không tenant) phải trả 404
 *    "không tìm thấy tổ chức" thay vì 401, để không rò rỉ trạng thái tài
 *    khoản và hành vi của tổ chức (xem `docs/threat-model.md`, T-01).
 *  - Sau khi xác thực tenant, nếu tài khoản đã đăng nhập nhưng không thuộc
 *    tổ chức nào -> 403.
 *
 * Sau khi middleware này chạy, `EnsureTenantContext` (alias `tenant`) sẽ
 * chạy lại và ghi nhận ngữ cảnh — nhưng vì `TenantResolver` đã xác thực tổ
 * chức qua header/path/subdomain, kết quả là nhất quán.
 */
class EnsureApiTenantContext
{
    public function __construct(
        protected TenantResolver $resolver,
        protected TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('api.health')) {
            $this->context->forget();

            return $next($request);
        }

        $organization = $this->resolver->resolveFromRequest($request);

        if ($organization === null) {
            // Không xác định được tổ chức -> 404, không phải 401.
            abort(config('tenant.cross_tenant_status', 404), 'Không tìm thấy tổ chức.');
        }

        // GĐ9-9.7 — chống truy cập chéo tenant qua API.
        //
        // Client có thể gửi header `X-Organization: {slug-cua-to-chuc-khac}`.
        // Nếu không kiểm tra ở đây, người dùng của tổ chức A sẽ đọc được
        // hồ sơ / danh sách thành viên của tổ chức B chỉ bằng cách đổi
        // header — đây là lỗ hổng rò rỉ tenant mức nghiêm trọng.
        //
        // Quy tắc: nếu tài khoản đã đăng nhập và gắn với một tổ chức, tổ
        // chức đó PHẢI khớp với tổ chức được xác định từ request. Super Admin
        // nền tảng được phép xem mọi tổ chức (đã có `Gate::before` cho quyền).
        if ($this->mustRejectCrossTenant($request, $organization)) {
            abort(config('tenant.cross_tenant_status', 404), 'Không tìm thấy tổ chức.');
        }

        $this->context->set($organization);

        $request->attributes->set('organization', $organization);
        $request->attributes->set('organization_id', $organization->getKey());

        return $next($request);
    }

    /**
     * Kiểm tra tài khoản đang đăng nhập có thuộc tổ chức được yêu cầu hay không.
     *
     * - Tài khoản chưa đăng nhập: không kiểm tra (sẽ bị `auth:sanctum` chặn sau).
     * - Super Admin nền tảng: được phép (đã có `Gate::before` cho quyền).
     * - Tài khoản gắn với tổ chức: tenant phải khớp.
     * - Tài khoản không gắn tổ chức (thành viên tự do): bị từ chối vì không
     *   xác định được tenant hợp lệ.
     */
    protected function mustRejectCrossTenant(Request $request, Organization $organization): bool
    {
        // Middleware này chạy TRƯỚC `auth:sanctum`, nên `$request->user()`
        // thường là null. Phải tự resolve user từ guard `sanctum`.
        $user = $request->user() ?? Auth::guard('sanctum')->user();

        if ($user === null) {
            return false;
        }

        if ($user->is_platform_admin) {
            return false;
        }

        $userOrganizationId = $user->organization_id;

        if ($userOrganizationId === null) {
            return true;
        }

        return (int) $userOrganizationId !== (int) $organization->getKey();
    }
}
