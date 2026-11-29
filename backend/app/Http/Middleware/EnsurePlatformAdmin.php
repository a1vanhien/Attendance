<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chỉ Super Admin nền tảng được truy cập khu vực quản trị.
 */
class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->is_platform_admin) {
            abort(403, 'Bạn không có quyền truy cập khu vực quản trị nền tảng.');
        }

        return $next($request);
    }
}
