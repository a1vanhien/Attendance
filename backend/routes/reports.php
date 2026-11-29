<?php
/**
 * Trang Báo cáo — hub 1 trang với 3 tab.
 *
 * - `overview`  : tổng quan (nội dung gốc của `reports/index.blade.php`)
 * - `exports`   : xuất Excel
 * - `snapshots` : ảnh chụp số liệu
 */

use App\Http\Controllers\Web\Report\ReportController;
use App\Http\Controllers\Web\Report\ReportExportController;
use App\Http\Controllers\Web\Report\ReportSnapshotController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'tenant', 'activity'])
    ->prefix('reports')
    ->name('reports.')
    ->group(function (): void {
        Route::get('/', [ReportController::class, 'index'])
            ->middleware('permission.any:reports.view.all,reports.view.department,reports.view.own')
            ->name('overview');

        Route::get('/data', [ReportController::class, 'data'])
            ->middleware('throttle:reports')
            ->middleware('permission.any:reports.view.all,reports.view.department,reports.view.own')
            ->name('data');

        /*
        |----------------------------------------------------------------------
        | Xuất Excel (hạng mục 7.4 & 7.5)
        |----------------------------------------------------------------------
        |
        | Trang danh sách lần xuất đã gộp vào tab "Xuất Excel" của trang Báo cáo.
        | Route `reports.exports.index` được giữ lại làm REDIRECT để link cũ
        | (bookmark, email, tài liệu) không bị chết.
        |
        */
        Route::get('/exports', [ReportExportController::class, 'index'])
            ->middleware('permission:reports.export')
            ->name('exports.index');
        Route::post('/exports', [ReportExportController::class, 'store'])
            ->middleware('throttle:export')
            ->middleware('permission:reports.export')
            ->name('exports.store');
        Route::get('/exports/{exportJob}/download', [ReportExportController::class, 'download'])
            ->middleware('permission:reports.export')
            ->name('exports.download');
        Route::delete('/exports/{exportJob}', [ReportExportController::class, 'destroy'])
            ->middleware('permission:reports.export')
            ->name('exports.destroy');

        /*
        |----------------------------------------------------------------------
        | Ảnh chụp số liệu báo cáo (hạng mục 7.6)
        |----------------------------------------------------------------------
        |
        | Trang danh sách ảnh chụp đã gộp vào tab "Ảnh chụp" của trang Báo cáo.
        | Route `reports.snapshots.index` giữ lại làm REDIRECT.
        |
        */
        Route::get('/snapshots', [ReportSnapshotController::class, 'index'])
            ->middleware('permission:reports.snapshot.manage')
            ->name('snapshots.index');
        Route::post('/snapshots', [ReportSnapshotController::class, 'store'])
            ->middleware('permission:reports.snapshot.manage')
            ->name('snapshots.store');
        Route::get('/snapshots/{snapshot}', [ReportSnapshotController::class, 'show'])
            ->middleware('permission:reports.snapshot.manage')
            ->name('snapshots.show');
        Route::get('/snapshots/{snapshot}/download', [ReportSnapshotController::class, 'download'])
            ->middleware('permission:reports.snapshot.manage')
            ->name('snapshots.download');
        Route::delete('/snapshots/{snapshot}', [ReportSnapshotController::class, 'destroy'])
            ->middleware('permission:reports.snapshot.manage')
            ->name('snapshots.destroy');
    });
