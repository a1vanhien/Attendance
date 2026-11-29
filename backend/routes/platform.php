<?php

use App\Http\Controllers\Web\Platform\ActivityLogController;
use App\Http\Controllers\Web\Platform\InvoiceController;
use App\Http\Controllers\Web\Platform\NotificationController;
use App\Http\Controllers\Web\Platform\OperationsDashboardController;
use App\Http\Controllers\Web\Platform\OrganizationActionController;
use App\Http\Controllers\Web\Platform\OrganizationController;
use App\Http\Controllers\Web\Platform\PlanController;
use App\Http\Controllers\Web\Platform\PlatformAccountController;
use App\Http\Controllers\Web\Platform\SubscriptionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Khu vực nền tảng — Super Admin
|--------------------------------------------------------------------------
|
| Các route này KHÔNG dùng tenant context: dữ liệu thuộc phạm vi toàn nền
| tảng. Truy vấn dùng `acrossOrganizations()` một cách tường minh.
|
*/

Route::middleware(['auth', 'platform', 'activity'])->prefix(config('platform.path_prefix', 'platform'))
    ->name('platform.')
    ->group(function () {
        // Bảng điều khiển vận hành (GĐ9 — hạng mục 9.6)
        Route::get('/operations', [OperationsDashboardController::class, 'index'])->name('operations.index');

        Route::get('/', [OrganizationController::class, 'index'])->name('organizations.index');
        Route::get('/organizations/{organization}', [OrganizationController::class, 'show'])->name('organizations.show');

        Route::post('/organizations/{organization}/approve', [OrganizationActionController::class, 'approve'])->name('organizations.approve');
        Route::post('/organizations/{organization}/suspend', [OrganizationActionController::class, 'suspend'])->name('organizations.suspend');
        Route::post('/organizations/{organization}/reactivate', [OrganizationActionController::class, 'reactivate'])->name('organizations.reactivate');

        // Quản lý tài khoản quản trị của tổ chức (GĐ9 — bổ sung)
        Route::post('/organizations/{organization}/accounts/{user}/reset-link', [PlatformAccountController::class, 'sendResetLink'])
            ->name('organizations.accounts.reset-link');
        Route::post('/organizations/{organization}/accounts/{user}/reset-password', [PlatformAccountController::class, 'resetPassword'])
            ->name('organizations.accounts.reset-password');

        Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
        Route::post('/plans', [PlanController::class, 'store'])->name('plans.store');
        Route::put('/plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
        Route::post('/plans/{plan}/toggle', [PlanController::class, 'toggle'])->name('plans.toggle');

        Route::get('/subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
        Route::post('/subscriptions', [SubscriptionController::class, 'store'])->name('subscriptions.store');
        Route::post('/subscriptions/{subscription}/approve', [SubscriptionController::class, 'approve'])->name('subscriptions.approve');
        Route::post('/subscriptions/{subscription}/reject', [SubscriptionController::class, 'reject'])->name('subscriptions.reject');
        Route::post('/subscriptions/{subscription}/renew', [SubscriptionController::class, 'renew'])->name('subscriptions.renew');
        Route::post('/subscriptions/{subscription}/renew-by-plan', [SubscriptionController::class, 'renewByPlan'])
            ->name('subscriptions.renew-by-plan');
        Route::post('/subscriptions/{subscription}/suspend', [SubscriptionController::class, 'suspend'])->name('subscriptions.suspend');
        Route::post('/subscriptions/{subscription}/reactivate', [SubscriptionController::class, 'reactivate'])
            ->name('subscriptions.reactivate');

        Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::post('/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
        Route::post('/invoices/{invoice}/mark-paid', [InvoiceController::class, 'markPaid'])->name('invoices.mark-paid');
        Route::get('/invoices/evidence/{evidence}/download', [InvoiceController::class, 'downloadEvidence'])
            ->name('invoices.evidence.download');
        Route::delete('/invoices/evidence/{evidence}', [InvoiceController::class, 'destroyEvidence'])
            ->name('invoices.evidence.destroy');

        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications', [NotificationController::class, 'store'])->name('notifications.store');
        Route::post('/notifications/broadcast', [NotificationController::class, 'broadcast'])->name('notifications.broadcast');
        Route::post('/notifications/{notification}/archive', [NotificationController::class, 'archive'])->name('notifications.archive');

        Route::get('/logs', [ActivityLogController::class, 'index'])->name('logs.index');
    });
