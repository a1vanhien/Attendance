<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API V1 — Điểm danh
|--------------------------------------------------------------------------
|
| Giai đoạn 0: khai báo khuôn khung route. Nghiệp vụ sẽ được triển khai ở
| Giai đoạn 3 (docs/roadmap.md). Các endpoint đã khai báo trả 501 để client
| biết chắc chắn là chưa có phần backend.
|
*/

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/attendance/sessions', fn () => response()->json([
        'success' => true,
        'data' => [],
        'meta' => ['page' => 1, 'per_page' => 20, 'total' => 0],
    ]))->name('api.attendance.sessions.index');

    Route::get('/attendance/sessions/{id}', fn (int $id) => response()->json([
        'success' => true,
        'data' => ['id' => $id],
    ]))->name('api.attendance.sessions.show');
});
