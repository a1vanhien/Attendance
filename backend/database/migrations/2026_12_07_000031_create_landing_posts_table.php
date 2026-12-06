<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bang `landing_posts` — bai viet (tin tuc) tren trang chu cong khai.
 *
 * Moi dong la MOT bai viet:
 * - `title` / `slug` / `excerpt` / `body` : noi dung bai viet.
 * - `cover_image` : anh bia (duong dan tren disk `public`).
 * - `category` : phan loai (tin tuc / huong dan / giai phap...).
 * - `status` : draft | published | archived.
 * - `published_at` : thoi diem dang xuat ban.
 * - `is_featured` : bai viet noi bat (hien tren dau trang chu).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_posts', function (Blueprint $table): void {
            $table->id();

            $table->string('title', 250);
            $table->string('slug', 250)->unique();

            // Tom tat (hien tren the card).
            $table->string('excerpt', 500)->nullable();

            // No dung day du (hien tren trang chi tiet).
            $table->longText('body')->nullable();

            // Anh bia.
            $table->string('cover_image', 500)->nullable();

            // Phan loai.
            $table->string('category', 60)->default('tin-tuc')->index();

            // Trang thai: draft | published | archived.
            $table->string('status', 20)->default('draft')->index();

            // Thoi diem xuat ban.
            $table->timestamp('published_at')->nullable();

            // Bai viet noi bat.
            $table->boolean('is_featured')->default(false);

            // Luot xem.
            $table->unsignedBigInteger('views')->default(0);

            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            // Xoa mem (giu du lieu de phuc hoi).
            $table->softDeletes();

            $table->index(['status', 'published_at'], 'lp_status_published_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_posts');
    }
};
