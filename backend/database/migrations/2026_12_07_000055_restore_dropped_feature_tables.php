<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GĐ9 — Khôi phục các bảng đã bị DROP nhưng code vẫn còn dùng.
 *
 * Bối cảnh: các migration `2026_12_03_000002_remove_qr_method_from_attendance_sessions_table`,
 * `2026_12_04_000001_drop_geo_fences_table`, `2026_12_04_000015_drop_export_jobs_and_report_snapshots_tables`
 * đã xoá bảng `qr_tokens`, `geo_fences`, `export_jobs`, `report_snapshots` — nhưng
 * model / service / controller tương ứng vẫn còn trong codebase (dead-code chưa dọn).
 * Kết quả: các luồng tính năng này vỡ vặt với lỗi "no such table".
 *
 * Migration này khôi phục lại 4 bảng để code chạy được, KHÔNG thay đổi schema 3NF
 * (các bảng này không nằm trong phạm vi chuẩn hóa đang thực hiện).
 *
 * Lưu ý: dữ liệu cũ của các bảng này đã mất từ đợt drop trước — không thể
 * phục hồi tự động. Migration chỉ tạo lại CẤU TRÚC.
 *
 * Schema được sao chép nguyên vẹn từ các migration gốc:
 * - `2026_01_01_000310_create_qr_and_location_tables.php`  → qr_tokens
 * - `2026_01_01_000500_create_geo_fences_table.php`         → geo_fences
 * - `2026_12_04_000015_drop_export_jobs_and_report_snapshots_tables.php` (down) → export_jobs, report_snapshots
 */
return new class extends Migration
{
    public function up(): void
    {
        // --- qr_tokens ---
        if (! Schema::hasTable('qr_tokens')) {
            Schema::create('qr_tokens', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('session_id')->constrained('attendance_sessions')->cascadeOnDelete();
                $table->char('nonce', 32);
                $table->text('payload');
                $table->char('signature', 64);
                $table->timestamp('issued_at');
                $table->timestamp('expires_at');
                $table->timestamp('used_at')->nullable();
                $table->unsignedBigInteger('used_by_member')->nullable();
                $table->timestamps();

                $table->unique(['organization_id', 'nonce'], 'qr_org_nonce_uniq');
                $table->index(['organization_id', 'session_id', 'expires_at'], 'qr_org_session_exp_idx');
            });
        }

        // --- geo_fences ---
        if (! Schema::hasTable('geo_fences')) {
            Schema::create('geo_fences', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
                $table->string('name', 190);
                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 10, 7);
                $table->integer('radius_m')->default(150);
                // Ngưỡng độ chính xác GPS tối đa chấp nhận (mét).
                $table->integer('max_accuracy_m')->default(50);
                // Bán kính GPS tối đa cho phép với phiên (mét).
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true);
                $table->string('address', 255)->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['organization_id', 'is_active'], 'fence_org_active_idx');
                $table->index(['organization_id', 'is_default'], 'fence_org_default_idx');
            });
        }

        // --- export_jobs ---
        if (! Schema::hasTable('export_jobs')) {
            Schema::create('export_jobs', function (Blueprint $table): void {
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
        }

        // --- report_snapshots ---
        if (! Schema::hasTable('report_snapshots')) {
            Schema::create('report_snapshots', function (Blueprint $table): void {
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
    }

    public function down(): void
    {
        Schema::dropIfExists('report_snapshots');
        Schema::dropIfExists('export_jobs');
        Schema::dropIfExists('geo_fences');
        Schema::dropIfExists('qr_tokens');
    }
};
