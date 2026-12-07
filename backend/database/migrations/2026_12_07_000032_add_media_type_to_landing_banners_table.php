<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Thêm cột `media_type` cho `landing_banners`.
 *
 * Banner trước đây chỉ nhận ảnh tĩnh. Nay hỗ trợ thêm:
 *   - `image`  : ảnh tĩnh (JPG / PNG / WEBP) — dùng `<img>`.
 *   - `animated`: ảnh động GIF / WEBP động — dùng `<img>` (browser tự chạy).
 *   - `video`  : video MP4 / WEBM — dùng `<video autoplay muted loop playsinline>`.
 *
 * Giá trị mặc định `image` → các banner cũ không bị ảnh hưởng.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('landing_banners', 'media_type')) {
            Schema::table('landing_banners', function (Blueprint $table): void {
                $table->string('media_type', 20)->default('image')->after('image_path');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('landing_banners', 'media_type')) {
            Schema::table('landing_banners', function (Blueprint $table): void {
                $table->dropColumn('media_type');
            });
        }
    }
};
