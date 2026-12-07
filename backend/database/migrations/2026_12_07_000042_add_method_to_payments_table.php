<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * C-03 — Thêm cột `payments.method`.
 *
 * Lý do: `invoices.payment_method` trùng ngữ nghĩa với `payments.method`
 * (2 nguồn sự thật). Thực thể "thanh toán" thuộc về bảng `payments`.
 *
 * Migration CHỈ THÊM CỐT — an toàn, không mất dữ liệu.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payments', 'method')) {
            Schema::table('payments', function (Blueprint $table): void {
                $table->enum('method', [
                    'bank_transfer', 'cash', 'other', 'momo', 'zalopay',
                ])->nullable()->after('gateway');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payments', 'method')) {
            Schema::table('payments', function (Blueprint $table): void {
                $table->dropColumn('method');
            });
        }
    }
};
