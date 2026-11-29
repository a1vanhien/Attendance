<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GĐ8 — hạng mục 8.7: thông báo toàn hệ thống tới nhóm tổ chức.
 *
 * Bảng `platform_notification_deliveries` lưu vết việc gửi thông báo nền tảng
 * tới từng người dùng nhận được (kênh `database`), giúp:
 *  - Không gửi trùng khi chạy lại.
 *  - Truy vết ai đã nhận / chưa đọc.
 *
 * Bảng `invoice_evidence` lưu biên nhận thanh toán (hạng mục 8.2) trên disk
 * private, mỗi hóa đơn có thể có nhiều biên nhận.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_notification_deliveries', function (Blueprint $table): void {
            $table->id();
            // Tên constraint phải <= 64 ký tự (giới hạn MySQL/MariaDB).
            $table->foreignId('platform_notification_id')
                ->constrained('platform_notifications', null, 'pnotif_delivery_notif_fk')
                ->cascadeOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['platform_notification_id', 'user_id'], 'pnotif_delivery_notif_user_idx');
            $table->index(['organization_id', 'read_at'], 'pnotif_delivery_org_read_idx');
        });

        Schema::create('invoice_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->string('path', 255);
            $table->string('original_name', 255)->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['invoice_id'], 'inv_evidence_invoice_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_evidence');
        Schema::dropIfExists('platform_notification_deliveries');
    }
};
