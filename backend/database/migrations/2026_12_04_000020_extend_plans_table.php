<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mở rộng bảng `plans` để hỗ trợ tùy chỉnh toàn bộ thông số gói.
 *
 * - `is_customizable`            : cho phép tổ chức tự tăng hạn mức (mức trả phí).
 * - `max_face_enrollments_per_month` : hạn mức đăng ký khuôn mặt theo tháng.
 * - `max_storage_mb`             : hạn mức dung lượng lưu trữ (tuỳ chọn).
 * - `allowed_gateways`           : cổng thanh toán được phép (null = tất cả).
 * - `sort_order`                 : thứ tự hiển thị trên trang bán gói.
 * - `trial_days`                 : số ngày dùng thử.
 * - `deleted_at`                 : soft delete (gói đang dùng không xoá cứng).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->boolean('is_customizable')->default(false)->after('is_active');
            $table->integer('max_face_enrollments_per_month')->nullable()->after('max_ai_recognitions_per_month');
            $table->unsignedBigInteger('max_storage_mb')->nullable()->after('max_face_enrollments_per_month');
            $table->json('allowed_gateways')->nullable()->after('max_storage_mb');
            $table->integer('sort_order')->default(0)->after('allowed_gateways');
            $table->integer('trial_days')->nullable()->after('sort_order');
            $table->softDeletes()->after('trial_days');
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->dropColumn([
                'is_customizable',
                'max_face_enrollments_per_month',
                'max_storage_mb',
                'allowed_gateways',
                'sort_order',
                'trial_days',
                'deleted_at',
            ]);
        });
    }
};
