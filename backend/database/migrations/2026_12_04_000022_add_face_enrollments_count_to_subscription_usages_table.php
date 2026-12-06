<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Thêm bộ đếm "lượt đăng ký khuôn mặt" vào `subscription_usages`.
 *
 * Hạng mục 3.1 của kế hoạch "Tích hợp thanh toán online & quản lý gói":
 * gói dịch vụ có thể giới hạn số lượt đăng ký khuôn mặt theo tháng qua
 * `plans.max_face_enrollments_per_month`. Trước migration này cột hạn mức
 * đã tồn tại trong `plans` nhưng KHÔNG có bộ đếm tương ứng để đối chiếu,
 * nên hạn mức không bao giờ được áp dụng.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_usages', function (Blueprint $table): void {
            $table->unsignedBigInteger('face_enrollments_count')->default(0)->after('ai_recognitions_count');
        });
    }

    public function down(): void
    {
        Schema::table('subscription_usages', function (Blueprint $table): void {
            $table->dropColumn('face_enrollments_count');
        });
    }
};
