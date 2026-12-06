<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Xoá tab "Vị trí điểm danh" (geo fence) của tổ chức.
 *
 * Vị trí điểm danh giờ được chọn TRỰC TIẾP khi tạo phiên (trường
 * `gps_latitude` / `gps_longitude` / `gps_radius_m` trên
 * `attendance_sessions`), nên bảng `geo_fences` không còn dùng.
 *
 * Migration này:
 *  - xoá bảng `geo_fences`;
 *  - gỡ permission `attendance.gps.manage` khỏi catalog trong DB.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('geo_fences')) {
            Schema::drop('geo_fences');
        }

        DB::table('permissions')
            ->where('name', 'attendance.gps.manage')
            ->delete();
    }

    public function down(): void
    {
        Schema::create('geo_fences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('name', 190);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('radius_m')->default(150);
            $table->unsignedInteger('max_accuracy_m')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('address', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'is_default'], 'fence_org_default_idx');
        });
    }
};
