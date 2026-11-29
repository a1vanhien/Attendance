<?php

use App\Http\Controllers\Api\V1\PlatformController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API V1 — Nền tảng (Super Admin)
|--------------------------------------------------------------------------
|
| Không cần tenant: dữ liệu thuộc phạm vi toàn nền tảng. Truy vấn dùng
| `acrossOrganizations()` để bỏ qua global scope có chủ đích.
|
*/

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/platform/organizations', [PlatformController::class, 'organizations'])
        ->name('api.platform.organizations');

    Route::get('/platform/plans', [PlatformController::class, 'plans'])
        ->name('api.platform.plans');

    Route::get('/platform/subscriptions', [PlatformController::class, 'subscriptions'])
        ->name('api.platform.subscriptions');
});
