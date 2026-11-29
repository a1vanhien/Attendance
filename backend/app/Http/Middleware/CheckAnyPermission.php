<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kiểm tra quyền với ngữ nghĩa "HOẶC" (đạt một trong các quyền là đủ).
 *
 * Middleware `permission` dùng ngữ nghĩa "VÀ" — tất cả quyền đều phải có.
 * `permission.any` dùng cho các trang mà nhiều vai trò khác nhau cùng được
 * phép xem (ví dụ báo cáo: toàn tổ chức / theo đơn vị / cá nhân).
 */
class CheckAnyPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(401, 'Chưa xác thựnh.');
        }

        foreach ($permissions as $permission) {
            if ($user->can($permission)) {
                return $next($request);
            }
        }

        abort(403, 'Bạn không có quyền thực hiện thao tác này.');
    }
}
