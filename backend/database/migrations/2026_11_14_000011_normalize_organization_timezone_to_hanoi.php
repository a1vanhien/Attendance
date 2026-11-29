<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CHUẨN HOÁ MÚI GIỜ TỔ CHỨC VỀ HÀ NỘI (VIỆT NAM) — UTC+7.
 *
 * BỐI CẢNH:
 *   `config/app.php` mặc định là `UTC` nên mọi mốc thời gian hiển thị và
 *   lưu trữ đều lệch 7 tiếng so với giờ Việt Nam. Ngoài ra một số tổ chức
 *   cũ còn lưu `timezone = 'UTC'` trong bảng `organizations`.
 *
 * THAY ĐỔI:
 *   1. `organizations.timezone` → `Asia/Ho_Chi_Minh` cho các bản ghi đang là
 *      `UTC` (hoặc rỗng).
 *   2. `attendance_sessions` / `attendance_records` — các cột thời gian được
 *      lưu theo múi giờ ứng dụng nên không cần chuyển đổi dữ liệu.
 *
 * GHI CHÚ:
 *   - Migration này idempotent — chạy lại nhiều lần vẫn cho kết quả như nhau.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('organizations')) {
            return;
        }

        DB::table('organizations')
            ->whereIn('timezone', ['UTC', 'utc', ''])
            ->orWhereNull('timezone')
            ->update(['timezone' => 'Asia/Ho_Chi_Minh']);
    }

    public function down(): void
    {
        // Không khôi phục lại UTC — múi giờ UTC sai với nghiệp vụ Việt Nam.
    }
};
