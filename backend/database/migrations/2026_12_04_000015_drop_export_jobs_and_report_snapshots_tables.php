<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * XOÁ bảng `export_jobs` & `report_snapshots`.
 *
 * Trang Thống kê đã được thiết kế lại thành 3 tab (theo đơn vị / theo lớp /
 * theo khóa), mỗi tab có nút tải xuống Excel / PDF ngay trên màn hình.
 *
 * Vì vậy 2 cơ chế cũ không còn dùng:
 *  - `export_jobs`  : job xuất Excel chạy nền (thay bằng tải trực tiếp).
 *  - `report_snapshots` : ảnh chụp số liệu báo cáo (tính năng không còn dùng).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('export_jobs');
        Schema::dropIfExists('report_snapshots');
    }

    public function down(): void
    {
        Schema::create('export_jobs', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('user_id');
            $table->string('report_type')->default('attendance');
            $table->string('status')->default('pending');
            $table->json('filters_json')->nullable();
            $table->string('file_path')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'status']);
            $table->index(['user_id']);
        });

        Schema::create('report_snapshots', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->string('name');
            $table->string('report_type')->default('attendance');
            $table->json('filters_json')->nullable();
            $table->json('data_json')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'report_type']);
        });
    }
};
