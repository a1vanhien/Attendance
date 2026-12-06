<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bảng `payments` — giao dịch thanh toán online.
 *
 * Mỗi giao dịch gắn với:
 * - 1 hóa đơn (`invoices`) — chứng từ tài chính.
 * - 1 thuê bao (`subscriptions`) — gói được gia hạn / nâng cấp.
 * - 1 gói (`plans`) — snapshot gói tại thời điểm mua (để đối soát khi
 *   giá/thông số gói thay đổi sau này).
 *
 * `order_id` là mã đơn hàng nội bộ, gửi lên cổng thanh toán và dùng để
 * đối soát khi webhook báo thành công. `gateway_transaction_id` là mã
 * giao dịch do cổng sinh (`transId` của MoMo, `apptranid` của ZaloPay).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained('plans')->nullOnDelete();

            // Cổng thanh toán: `manual` = thanh toán thủ công (chuyển khoản).
            $table->enum('gateway', ['momo', 'zalopay', 'manual'])->default('momo');

            // Mã đơn hàng nội bộ — duy nhất toàn hệ thống.
            $table->string('order_id', 50)->unique();

            // Mã giao dịch bên cổng thanh toán.
            $table->string('gateway_transaction_id', 100)->nullable()->unique();

            $table->decimal('amount', 15, 2)->default(0);
            $table->char('currency', 3)->default('VND');

            $table->enum('status', [
                'pending',
                'processing',
                'succeeded',
                'failed',
                'cancelled',
                'refunded',
            ])->default('pending');

            // Payload thô từ cổng (đối soát / tra cứu lỗi).
            $table->json('gateway_response')->nullable();

            $table->timestamp('paid_at')->nullable();
            $table->timestamp('expires_at')->nullable();

            // URL người dùng được chuyển tới để thanh toán.
            $table->text('redirect_url')->nullable();

            $table->string('failure_reason', 500)->nullable();

            // Dữ liệu bổ sung: kỳ gia hạn, hạn mức ghi đè, cổng đã dùng…
            $table->json('metadata_json')->nullable();

            $table->timestamps();

            $table->index(['organization_id', 'status'], 'pay_org_status_idx');
            $table->index(['gateway', 'status'], 'pay_gateway_status_idx');
            $table->index(['created_at'], 'pay_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
