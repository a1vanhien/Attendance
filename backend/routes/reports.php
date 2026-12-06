<?php
/**
 * Trang Thống kê — 3 tab: theo đơn vị / theo lớp / theo khóa.
 *
 * Mỗi tab có bộ lọc riêng + biểu đồ + bảng dữ liệu, kèm nút tải xuống
 * (Excel / PDF) cho danh sách đang hiển thị.
 *
 * LƯU Ý: tab "Xuất Excel" và "Ảnh chụp" đã được gỡ — việc xuất file giờ
 * nằm ngay trong từng tab (nút "Tải xuống"), và tính năng ảnh chụp số liệu
 * không còn dùng.
 */
use App\Http\Controllers\Web\Report\ReportController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'tenant', 'activity', 'mfa'])
    ->prefix('reports')
    ->name('reports.')
    ->group(function (): void {
        Route::get('/', [ReportController::class, 'index'])
            ->middleware('throttle:reports')
            ->middleware('permission.any:reports.view.all,reports.view.department,reports.view.own')
            ->name('overview');

        // Tải xuống danh sách đang hiển thị (Excel hoặc PDF).
        Route::get('/download', [ReportController::class, 'download'])
            ->middleware('throttle:export')
            ->middleware('permission:reports.export')
            ->name('download');
    });
