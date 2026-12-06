<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gỡ hoàn toàn phương thức điểm danh bằng MÃ QR.
 *
 * Xóa:
 *   - `qr_ttl_seconds`  : TTL của token QR (không còn dùng).
 *   - `qr_dynamic_only` : cờ "chỉ vào phiên bằng QR động" (không còn dùng).
 *
 * Ghi chú:
 *   - Cột `allowed_methods` vẫn giữ nguyên vì nó là chuỗi CSV. Các phiên cũ
 *     có thể còn chứa "qr" -> sẽ được chuẩn hoá lại ở đây (bỏ "qr" khỏi CSV).
 *   - Cột `attendance_records.method` cũng là chuỗi; các bản ghi lịch sử có
 *     method = 'qr' vẫn giữ để không mất dữ liệu lịch sử.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('attendance_sessions')) {
            return;
        }

        // 1) Chuẩn hoá `allowed_methods`: bỏ "qr" khỏi danh sách CSV.
        DB::table('attendance_sessions')
            ->where('allowed_methods', 'like', '%qr%')
            ->orderBy('id')
            ->each(function (object $session): void {
                $methods = array_values(array_filter(array_map(
                    'trim',
                    explode(',', (string) $session->allowed_methods)
                ), fn (string $item): bool => $item !== '' && $item !== 'qr'));

                // Không còn phương thức nào -> để trống (form sẽ bắt buộc chọn
                // lại khi sửa phiên).
                DB::table('attendance_sessions')
                    ->where('id', $session->id)
                    ->update(['allowed_methods' => implode(',', $methods)]);
            });

        // 2) Xoá bảng token QR.
        Schema::dropIfExists('qr_tokens');

        // 3) Xoá cột QR.
        Schema::table('attendance_sessions', function (Blueprint $table): void {
            if (Schema::hasColumn('attendance_sessions', 'qr_dynamic_only')) {
                $table->dropColumn('qr_dynamic_only');
            }

            if (Schema::hasColumn('attendance_sessions', 'qr_ttl_seconds')) {
                $table->dropColumn('qr_ttl_seconds');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('attendance_sessions')) {
            return;
        }

        Schema::table('attendance_sessions', function (Blueprint $table): void {
            if (! Schema::hasColumn('attendance_sessions', 'qr_ttl_seconds')) {
                $table->integer('qr_ttl_seconds')->default(30)->after('gps_longitude');
            }

            if (! Schema::hasColumn('attendance_sessions', 'qr_dynamic_only')) {
                $table->boolean('qr_dynamic_only')->default(false)->after('qr_ttl_seconds');
            }
        });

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
    }
};
