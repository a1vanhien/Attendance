<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * KHÔI PHỤC phương thức điểm danh bằng MÃ QR (GĐ — QR động).
 *
 * Trước đây QR bị gỡ trong migration `2026_12_03_000002` vì luồng cũ
 * dùng link tĩnh (link sống suốt phiên) — thành viên chỉ cần lấy link là
 * vào được, không cần quét mã. Nay yêu cầu mới:
 *
 *   - Mỗi phiên có MÃ QR ĐỘNG, tự xoay theo chu kỳ thời gian.
 *   - Mỗi mã chỉ dùng được MỘT LẦN (1 người = 1 mã).
 *   - Khi xoay sang mã mới, mã cũ hết hạn → không quét được nữa.
 *   - Thành viên KHÔNG điểm danh được từ cổng thành viên — chỉ quét QR.
 *
 * Thay đổi schema:
 *   1. Tạo lại bảng `qr_tokens` (bảng 1NF: mỗi dòng = 1 mã QR đã phát hành).
 *   2. Thêm cột `attendance_sessions.qr_ttl_seconds` — TTL (giây) do giảng viên
 *      tuỳ chỉnh cho phiên; mặc định 30s.
 *   3. Cho phép giá trị `qr` trong `attendance_session_methods.method`.
 *
 * 3NF: `qr_tokens` chỉ lưu dữ liệu của MỘT mã QR; mọi thuộc tính đều phụ
 * thuộc khoá chính `id` → không phụ thuộc bộ phận → đạt 3NF.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---------------------------------------------------------------
        // 1) Bảng token QR
        // ---------------------------------------------------------------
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
                // SoftDeletes — `BaseTenantModel` dùng trait này.
                $table->softDeletes();

                $table->unique(['organization_id', 'nonce'], 'qr_org_nonce_uniq');
                $table->index(['organization_id', 'session_id', 'expires_at'], 'qr_org_session_exp_idx');
            });
        }

        // Bảng có thể đã được tạo bởi migration trước (`2026_12_07_000055`)
        // với schema cũ thiếu cột `deleted_at` — `BaseTenantModel` dùng
        // SoftDeletes nên phải có cột này, nếu không mọi truy vấn sẽ lỗi.
        if (Schema::hasTable('qr_tokens') && ! Schema::hasColumn('qr_tokens', 'deleted_at')) {
            Schema::table('qr_tokens', function (Blueprint $table): void {
                $table->softDeletes();
            });
        }

        // ---------------------------------------------------------------
        // 2) Cột TTL của phiên (giảng viên tuỳ chỉnh)
        // ---------------------------------------------------------------
        if (! Schema::hasColumn('attendance_sessions', 'qr_ttl_seconds')) {
            Schema::table('attendance_sessions', function (Blueprint $table): void {
                $table->unsignedSmallInteger('qr_ttl_seconds')
                    ->default(30)
                    ->after('gps_longitude')
                    ->comment('TTL (giây) của mã QR động cho phiên này');
            });
        }

        // ---------------------------------------------------------------
        // 3) Cho phép phương thức `qr` trong bảng phương thức của phiên
        // ---------------------------------------------------------------
        // Bảng con dùng VARCHAR nên không cần đổi kiểu — chỉ đảm bảo giá trị
        // `qr` được chấp nhận ở tầng ứng dụng (validation). Không backfill
        // hàng loạt: chỉ những phiên đang MỞ mới được bật QR, và giảng viên
        // bật ngay trên màn hình trực tiếp.
    }

    public function down(): void
    {
        if (Schema::hasColumn('attendance_sessions', 'qr_ttl_seconds')) {
            Schema::table('attendance_sessions', function (Blueprint $table): void {
                $table->dropColumn('qr_ttl_seconds');
            });
        }

        Schema::dropIfExists('qr_tokens');
    }
};
