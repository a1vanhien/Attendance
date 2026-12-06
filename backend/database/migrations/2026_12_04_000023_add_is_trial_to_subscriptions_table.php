<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Thêm cột `is_trial` vào bảng `subscriptions`.
 *
 * Hạng mục 3.1 của kế hoạch "Tích hợp thanh toán online & quản lý gói":
 * gói dịch vụ có thể cấp "số ngày dùng thử" (`plans.trial_days`). Khi
 * tổ chức đăng ký lần đầu, hệ thống cấp thuê bao dùng thử theo số ngày
 * này — cột `is_trial` cho biết thuê bao đó là bản dùng thử (không phải
 * trả phí) để báo cáo & không gia hạn tự động.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->boolean('is_trial')->default(false)->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropColumn('is_trial');
        });
    }
};
