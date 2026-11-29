<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kiểm tra quyền (permission) của người dùng trong phạm vi tổ chức.
 *
 * Danh sách permission được kiểm tra ở server-side. Việc ẩn/hiện nút trên
 * giao diện (Blade @can) chỉ phục vụ UX, không phải cơ chế bảo mật.
 */
class CheckPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(401, 'Chưa xác thực.');
        }

        foreach ($permissions as $permission) {
            if (! $user->can($permission)) {
                abort(403, 'Bạn không có quyền thực hiện thao tác này.');
            }
        }

        return $next($request);
    }
}
