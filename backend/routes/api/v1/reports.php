<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API V1 — Báo cáo & thống kê
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/reports/overview', fn () => response()->json([
        'success' => true,
        'data' => [
            'total_sessions' => 0,
            'total_records' => 0,
            'attendance_rate' => 0.0,
        ],
    ]))->name('api.reports.overview');

    Route::get('/reports/trends', fn () => response()->json([
        'success' => true,
        'data' => [],
    ]))->name('api.reports.trends');
});
