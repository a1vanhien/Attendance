<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Thêm toạ độ tâm vùng điểm danh cho phiên (GĐ5 — bản đồ trực quan).
 *
 * Phiên có thể gắn toạ độ riêng, độc lập với `geo_fences`. Khi phiên có
 * toạ độ, điểm danh GPS sẽ dùng bán kính `gps_radius_m` quanh tâm đó;
 * nếu phiên không có toạ độ thì vẫn dùng geo fence của tổ chức.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_sessions', function (Blueprint $table): void {
            $table->decimal('gps_latitude', 10, 7)->nullable()->after('gps_radius_m');
            $table->decimal('gps_longitude', 10, 7)->nullable()->after('gps_latitude');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_sessions', function (Blueprint $table): void {
            $table->dropColumn(['gps_latitude', 'gps_longitude']);
        });
    }
};
