<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bang `payment_gateway_configs` — cau hinh cong thanh toan (Super Admin).
 *
 * Cho phep Super Admin cau hinh MoMo / ZaloPay truc tiep tren giao dien web
 * thay vi phai sua file `.env` roi `php artisan config:clear`.
 *
 * Co so:
 * - Moi dong la MOT cong thanh toan (`gateway` = momo | zalopay).
 * - `credentials_json` luu o dang MA HOA (AES-256-CBC + HMAC-SHA256 qua
 *   `Crypt` cua Laravel) vi chua khoa API / secret cua cong.
 * - `is_active` = cong duoc phep hien ra tren UI cho to chuc.
 * - `is_default` = cong mac dinh khi to chuc bam "Thanh toan ngay".
 *
 * Gia tri trong DB co uu tien cao hon `.env` — xem
 * `PaymentGatewayConfigService::credentials()`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateway_configs', function (Blueprint $table): void {
            $table->id();

            // Cong thanh toan: momo | zalopay
            $table->string('gateway', 30)->unique();

            // Ten hien thi tren giao dien.
            $table->string('name', 100)->nullable();

            // Thong tin dang ma hoa (partner_code, access_token, secret_key,
            // app_id, app_secret, api_url, return_url, notify_url).
            $table->text('credentials_json')->nullable();

            // Cong dang bat (duoc hien ra cho to chuc).
            $table->boolean('is_active')->default(false);

            // Cong mac dinh.
            $table->boolean('is_default')->default(false);

            // Ghi chu / ghi nho cua Super Admin.
            $table->text('notes')->nullable();

            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index('is_active', 'pgc_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_gateway_configs');
    }
};
