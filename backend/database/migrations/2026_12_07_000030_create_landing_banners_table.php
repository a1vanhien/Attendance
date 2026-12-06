<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bang `landing_banners` — banner (anh) tren trang chu cong khai.
 *
 * Moi dong la MOT banner:
 * - `image_path` : duong dan anh tren disk `public` (khong phai private) vi
 *   trang chu la trang CONG KHAI — browser phai tai duoc truc tiep.
 * - `title` / `subtitle` / `link_url` : noi dung chu them tren anh.
 * - `sort_order` : thu tu hien thi (nho truoc).
 * - `is_active` : banner dang bat.
 *
 * Anh duoc luu o disk `public` (storage/app/public) va phuc vu qua
 * `/storage/...` — container nginx mount read-only `storage/app/public`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_banners', function (Blueprint $table): void {
            $table->id();

            // Tieu de (text overlay tren banner).
            $table->string('title', 200)->nullable();

            // Phu de.
            $table->string('subtitle', 300)->nullable();

            // Link khi bam vao banner.
            $table->string('link_url', 500)->nullable();

            // Duong dan anh tren disk `public`.
            $table->string('image_path', 500)->nullable();

            // Banner mac dinh khi chua co anh nao (duong dan asset tinh).
            $table->string('fallback_image', 500)->nullable();

            // Thu tu hien thi.
            $table->unsignedInteger('sort_order')->default(0);

            // Dang bat hay khong.
            $table->boolean('is_active')->default(true);

            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            // Xoa mem (giu du lieu de phuc hoi).
            $table->softDeletes();

            $table->index(['is_active', 'sort_order'], 'lb_active_sort_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_banners');
    }
};
