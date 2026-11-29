<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — /api/v1
|--------------------------------------------------------------------------
|
| Mọi endpoint nghiệp vụ đều đi qua middleware tenant (EnsureTenantContext)
| được cấu hình trong bootstrap/app.php. Việc xác thực & phân quyền được
| áp dụng bằng middleware + Policy trong từng controller.
|
*/

Route::prefix('v1')->group(function () {
    Route::get('/health', fn (Request $request) => response()->json([
        'success' => true,
        'data' => [
            'status' => 'ok',
            'application' => config('app.name'),
            'environment' => app()->environment(),
            'tenant' => $request->attributes->get('organization')?->slug,
        ],
    ]))->name('api.health');

    /*
    |----------------------------------------------------------------------
    | Nhóm API theo phân hệ — khai báo trong các file riêng khi phân hệ
    | được triển khai (docs/api.md).
    |----------------------------------------------------------------------
    */

    require __DIR__.'/api/v1/attendance.php';
    require __DIR__.'/api/v1/organization.php';
    require __DIR__.'/api/v1/platform.php';
    require __DIR__.'/api/v1/reports.php';
});
