<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mở rộng enum `invoices.payment_method` để ghi nhận các cổng thanh toán
 * online (MoMo / ZaloPay) thay vì ép về `bank_transfer` / `other`.
 */
return new class extends Migration
{
    public function up(): void
    {
        // MySQL cần đổi cột enum — khai báo lại toàn bộ giá trị.
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `invoices` MODIFY `payment_method` ENUM('bank_transfer','cash','other','momo','zalopay') NOT NULL DEFAULT 'bank_transfer'");
        }

        // SQLite không hỗ trợ ALTER COLUMN — dựng lại bảng.
        if (DB::getDriverName() === 'sqlite') {
            Schema::disableForeignKeyConstraints();

            // Tên index là phạm vi toàn DB trong SQLite → phải bỏ index cũ
            // trước để dùng lại đúng tên cho bảng mới.
            DB::statement('DROP INDEX IF EXISTS inv_org_status_idx');
            DB::statement('DROP INDEX IF EXISTS inv_status_due_idx');

            Schema::create('invoices_new', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
                $table->string('invoice_no', 40)->unique();
                $table->date('period_start')->nullable();
                $table->date('period_end')->nullable();
                $table->decimal('amount', 15, 2)->default(0);
                $table->decimal('discount', 15, 2)->default(0);
                $table->decimal('tax_amount', 15, 2)->default(0);
                $table->decimal('total', 15, 2)->default(0);
                $table->char('currency', 3)->default('VND');
                $table->enum('payment_method', ['bank_transfer', 'cash', 'other', 'momo', 'zalopay'])->default('bank_transfer');
                $table->enum('payment_status', ['draft', 'issued', 'paid', 'overdue', 'cancelled', 'refunded'])->default('draft');
                $table->timestamp('paid_at')->nullable();
                $table->timestamp('issued_at')->nullable();
                $table->date('due_at')->nullable();
                $table->string('reference_code', 100)->nullable();
                $table->string('evidence_path', 255)->nullable();
                $table->text('note')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['organization_id', 'payment_status'], 'inv_org_status_idx');
                $table->index(['payment_status', 'due_at'], 'inv_status_due_idx');
            });

            DB::statement('INSERT INTO invoices_new SELECT * FROM invoices');

            Schema::drop('invoices');

            Schema::rename('invoices_new', 'invoices');

            Schema::enableForeignKeyConstraints();
        }
    }

    public function down(): void
    {
        // Enum đã được mở rộng — không cần rollback về giá trị cũ.
    }
};
