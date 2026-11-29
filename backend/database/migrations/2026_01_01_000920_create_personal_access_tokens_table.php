<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GĐ9 — hạng mục 9.7: bảng `personal_access_tokens` của Laravel Sanctum.
 *
 * BẢNG BỊ THIẾU TỪ GĐ0 — phát hiện khi viết test bảo mật GĐ9-9.7.
 *
 * Sanctum dùng bảng này để lưu token API (`createToken`). Vì bảng không
 * tồn tại nên:
 *  - mọi lệnh gọi `createToken()` ném lỗi SQL,
 *  - xác thực Bearer token trên route `/api/v1/*` không hoạt động,
 *  - tính năng đăng nhập từ mobile/PWA (offline-first, PWA ở GĐ6) không
 *    dùng được.
 *
 * Schema theo đúng chuẩn Laravel Sanctum (migrate mặc định):
 *   id, token (unique, 64 ký tự — sha256), name, abilities, expires_at,
 *   tokenable_id + tokenable_type (morph), timestamps.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('personal_access_tokens')) {
            return;
        }

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }
};
