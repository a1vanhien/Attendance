<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Services\Tenant\TenantContext;
use App\Services\Tenant\TenantResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Xác định & xác thực tổ chức hiện tại cho các route WEB thuộc tenant.
 *
 * Đây là lớp cách ly tenant thứ 2 trong 4 lớp (global scope, middleware,
 * không nhận organization_id từ client, test tự động).
 *
 * Thứ tự chạy: `auth` → `tenant` → `SubstituteBindings`.
 *  - Phải chạy SAU `auth` để biết người dùng hiện tại (fallback về tổ chức
 *    gắn với tài khoản).
 *  - Phải chạy TRƯỚC `SubstituteBindings` để route model binding
 *    (ví dụ `reports/exports/{exportJob}`) được áp dụng global scope tenant
 *    đúng tổ chức hiện tại. Nếu không, binding sẽ dùng `TenantContext` còn
 *    sót từ request trước và trả 404 sai.
 *
 * Hành vi:
 *  - Route nền tảng (Super Admin) và healthcheck không cần tenant → bỏ qua.
 *  - Xác định tổ chức từ nhiều nguồn; luôn xác thực lại qua DB.
 *  - Người đã đăng nhập nhưng không thuộc tổ chức nào → 403.
 *  - Không xác định được tổ chức → 404 (không rò rỉ thông tin).
 */
class EnsureTenantContext
{
    public function __construct(
        protected TenantResolver $resolver,
        protected TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Route nền tảng (Super Admin) và healthcheck không cần tenant.
        if ($this->isPlatformRoute($request)) {
            $this->context->forget();

            return $next($request);
        }

        $organization = $this->resolve($request);

        if ($organization === null) {
            $user = $request->user();

            // Super Admin không gắn với tổ chức nào -> chuyển sang khu vực nền tảng.
            if ($user?->is_platform_admin) {
                return redirect()->route('platform.organizations.index');
            }

            // Người dùng đã đăng nhập nhưng không thuộc tổ chức nào: đây KHÔNG
            // phải truy cập chéo tenant nên trả 403 (không có quyền), không phải
            // 404. 404 chỉ dùng cho request không xác định được tổ chức.
            if ($user !== null) {
                abort(403, 'Tài khoản không thuộc tổ chức nào.');
            }

            abort(config('tenant.cross_tenant_status', 404), 'Không tìm thấy tổ chức.');
        }

        $this->bind($request, $organization);

        return $next($request);
    }

    /**
     * Route nền tảng không cần ngữ cảnh tenant.
     */
    protected function isPlatformRoute(Request $request): bool
    {
        return $request->routeIs('platform.*')
            || $request->is('platform/*')
            || $request->routeIs('api.health');
    }

    /**
     * Xác định tổ chức hiện tại từ request (luôn xác thực lại qua DB).
     */
    protected function resolve(Request $request): ?Organization
    {
        $organization = $this->resolver->resolveFromRequest($request);

        if ($organization !== null) {
            // GĐ9-9.7 — chống truy cập chéo tenant qua header.
            //
            // `TenantResolver` ưu tiên header `X-Organization` trước ngữ cảnh
            // đăng nhập, nên nếu chỉ kiểm tra "tổ chức có tồn tại" thì người
            // dùng của tổ chức A có thể gửi header trỏ sang tổ chức B và đọc
            // dữ liệu của B. Phải đối chiếu tenant với tài khoản đang đăng nhập.
            if ($this->isCrossTenant($request, $organization)) {
                return null;
            }

            return $organization;
        }

        // Thử dùng tổ chức gắn với người dùng đã đăng nhập.
        $user = $request->user();

        if ($user !== null && $user->organization_id !== null) {
            return $this->resolver->findById((int) $user->organization_id);
        }

        return null;
    }

    /**
     * Request có truy cập sang tổ chức khác với tổ chức của tài khoản không.
     *
     * - Super Admin nền tảng: được phép xem mọi tổ chức.
     * - Tài khoản gắn với tổ chức: tenant phải khớp.
     * - Tài khoản không gắn tổ chức: không được truy cập tenant nào theo header.
     */
    protected function isCrossTenant(Request $request, Organization $organization): bool
    {
        $user = $request->user();

        if ($user === null) {
            // Chưa đăng nhập -> không có tenant hợp lệ, để middleware xử lý.
            return false;
        }

        if ($user->is_platform_admin) {
            return false;
        }

        if ($user->organization_id === null) {
            return true;
        }

        return (int) $user->organization_id !== (int) $organization->getKey();
    }

    /**
     * Đưa tổ chức vào ngữ cảnh + attributes của request.
     */
    protected function bind(Request $request, Organization $organization): void
    {
        $this->context->set($organization);

        $request->attributes->set('organization', $organization);
        $request->attributes->set('organization_id', $organization->getKey());

        if ($request->hasSession()) {
            // Lưu kèm id người dùng để không rò tenant khi phiên đăng nhập
            // chuyển sang tài khoản khác (xem TenantResolver::slugFromSession).
            $request->session()->put(
                'organization_slug:'.$request->user()?->getAuthIdentifier(),
                $organization->slug
            );
        }
    }
}
