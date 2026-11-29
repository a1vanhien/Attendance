<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Thêm cột `methods` cho `attendance_records`.
 *
 * Phiên điểm danh hợp nhất có thể yêu cầu nhiều bước cùng lúc (ví dụ GPS +
 * khuôn mặt + QR). Cột `method` (enum) chỉ giữ được một giá trị nên không
 * mô tả được luồng kết hợp; cột `methods` lưu danh sách đầy đủ, ví dụ
 * `gps,face,qr`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('attendance_records')) {
            return;
        }

        if (Schema::hasColumn('attendance_records', 'methods')) {
            return;
        }

        Schema::table('attendance_records', function (Blueprint $table): void {
            $table->string('methods', 60)->nullable()->after('method');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('attendance_records') || ! Schema::hasColumn('attendance_records', 'methods')) {
            return;
        }

        Schema::table('attendance_records', function (Blueprint $table): void {
            $table->dropColumn('methods');
        });
    }
};
