<?php

use App\Jobs\AggregateQuotaCounters;
use App\Jobs\ProcessSubscriptionExpiryJob;
use App\Jobs\RunMaintenanceJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Tác vụ định kỳ
|--------------------------------------------------------------------------
|
| GĐ5 — hạng mục 5.8: tổng hợp bộ đếm hạn mức từ Redis về DB.
| Chạy mỗi 5 phút để số liệu báo cáo & hạn mức luôn gần như thời gian
| thực mà không tăng tải ghi cho mỗi request.
|
*/

Schedule::job(new AggregateQuotaCounters)
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

/*
| Dọn dữ liệu lịch sử điểm danh cũ (bảo trì định kỳ).
*/
Schedule::call(function (): void {
    DB::table('attendance_records')
        ->where('checked_in_at', '<', now()->subYear())
        ->delete();
})->monthlyOn(1, '03:00')->name('purge-old-attendance');

/*
|--------------------------------------------------------------------------
| GĐ8 — hạng mục 8.4: cảnh báo hết hạn & tự khoá tổ chức
|--------------------------------------------------------------------------
|
| Chạy hàng ngày lúc 02:00 để cảnh báo 7 / 3 / 1 ngày trước khi hết hạn và
| khoá tổ chức khi gói dịch vụ đã hết hạn.
|
*/

Schedule::job(new ProcessSubscriptionExpiryJob)
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->onOneServer();

/*
|--------------------------------------------------------------------------
| GĐ8 — hạng mục 8.9: job bảo trì tổng hợp
|--------------------------------------------------------------------------
|
| Dọn ảnh sinh trắc học, cắt log, đánh dấu hóa đơn quá hạn và đối soát bộ
| đếm quota. Chạy hàng ngày lúc 03:00.
|
*/

Schedule::job(new RunMaintenanceJob)
    ->dailyAt('03:00')
    ->withoutOverlapping()
    ->onOneServer();
