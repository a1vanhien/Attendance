<?php

use App\Http\Controllers\Api\V1\OrganizationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API V1 — Tổ chức (tenant)
|--------------------------------------------------------------------------
|
| Các endpoint này CHỈ trả dữ liệu của tổ chức hiện tại — global scope
| OrganizationScope đảm bảo điều đó ở tầng truy vấn.
|
*/

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/organization/profile', [OrganizationController::class, 'profile'])
        ->name('api.organization.profile');

    Route::get('/organization/members', [OrganizationController::class, 'members'])
        ->name('api.organization.members');

    Route::get('/organization/departments', [OrganizationController::class, 'departments'])
        ->name('api.organization.departments');
});
