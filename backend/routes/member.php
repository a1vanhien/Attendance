<?php

use App\Http\Controllers\Web\Member\MemberAdjustmentController;
use App\Http\Controllers\Web\Member\MemberHistoryController;
use App\Http\Controllers\Web\Member\MemberNotificationController;
use App\Http\Controllers\Web\Member\MemberPortalController;
use App\Http\Controllers\Web\Organization\AdjustmentReviewController;
use App\Http\Controllers\Web\Organization\OrganizationNotificationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Cổng thành viên & duyệt điều chỉnh (GĐ6)
|--------------------------------------------------------------------------
|
| Nhóm route cho thành viên (member.*) và nhóm duyệt yêu cầu điều chỉnh
| phía tổ chức (organization.adjustments.*). Mọi route đều chạy trong ngữ
| cảnh tenant: middleware `tenant` xác định tổ chức, middleware `permission`
| kiểm tra quyền cụ thể.
|
*/

Route::middleware(['auth', 'tenant', 'activity'])
    ->prefix('organization')
    ->name('organization.')
    ->group(function (): void {
        // Duyệt yêu cầu điều chỉnh (hạng mục 6.5)
        Route::get('/adjustments', [AdjustmentReviewController::class, 'index'])
            ->middleware('permission:adjustment.request.review')
            ->name('adjustments.index');
        Route::get('/adjustments/{adjustmentRequest}', [AdjustmentReviewController::class, 'show'])
            ->middleware('permission:adjustment.request.review')
            ->name('adjustments.show');
        Route::post('/adjustments/{adjustmentRequest}/approve', [AdjustmentReviewController::class, 'approve'])
            ->middleware('permission:adjustment.request.review')
            ->name('adjustments.approve');
        Route::post('/adjustments/{adjustmentRequest}/reject', [AdjustmentReviewController::class, 'reject'])
            ->middleware('permission:adjustment.request.review')
            ->name('adjustments.reject');

        // Gửi thông báo nội bộ của tổ chức (GĐ9 — bổ sung)
        Route::get('/notifications', [OrganizationNotificationController::class, 'index'])
            ->middleware('permission:organization.notifications.broadcast')
            ->name('notifications.index');
        Route::post('/notifications', [OrganizationNotificationController::class, 'store'])
            ->middleware('permission:organization.notifications.broadcast')
            ->name('notifications.store');
    });

/*
|--------------------------------------------------------------------------
| Cổng thành viên
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'tenant', 'activity', 'mfa'])
    ->prefix('member')
    ->name('member.')
    ->group(function (): void {
        Route::get('/', [MemberPortalController::class, 'index'])
            ->middleware('permission:member.portal.access')
            ->name('portal.index');

        // Lịch sử điểm danh & thống kê cá nhân (hạng mục 6.3)
        Route::get('/history', [MemberHistoryController::class, 'index'])
            ->middleware('permission:member.history.view')
            ->name('history.index');

        // Yêu cầu điều chỉnh (hạng mục 6.4)
        Route::get('/adjustments', [MemberAdjustmentController::class, 'index'])
            ->middleware('permission:adjustment.request.create')
            ->name('adjustments.index');
        Route::post('/adjustments', [MemberAdjustmentController::class, 'store'])
            ->middleware('permission:adjustment.request.create')
            ->name('adjustments.store');
        Route::get('/adjustments/{adjustmentRequest}', [MemberAdjustmentController::class, 'show'])
            ->middleware('permission:adjustment.request.create')
            ->name('adjustments.show');
        Route::post('/adjustments/{adjustmentRequest}/cancel', [MemberAdjustmentController::class, 'cancel'])
            ->middleware('permission:adjustment.request.create')
            ->name('adjustments.cancel');

        // Thông báo (hạng mục 6.6)
        Route::get('/notifications', [MemberNotificationController::class, 'index'])
            ->middleware('permission:member.notification.view')
            ->name('notifications.index');
        Route::post('/notifications/{notification}/read', [MemberNotificationController::class, 'markAsRead'])
            ->middleware('permission:member.notification.view')
            ->name('notifications.read');
        Route::post('/notifications/read-all', [MemberNotificationController::class, 'markAllAsRead'])
            ->middleware('permission:member.notification.view')
            ->name('notifications.read-all');
    });
