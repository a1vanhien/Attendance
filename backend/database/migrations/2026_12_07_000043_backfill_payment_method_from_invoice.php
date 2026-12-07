<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C-03 — Backfill `payments.method` từ `invoices.payment_method`.
 *
 * CHỈ UPDATE — giữ nguyên dữ liệu gốc trong `invoices` (chưa xoá ở migration này).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payments', 'method')) {
            return;
        }

        DB::table('payments')
            ->whereNotNull('invoice_id')
            ->whereNull('method')
            ->update([
                // Dùng subquery tường minh thay vì tham chiếu cột bảng khác:
                // SQLite không hỗ trợ `UPDATE ... SET x = other_table.col`.
                'method' => DB::raw(
                    '(SELECT i.payment_method FROM invoices i WHERE i.id = payments.invoice_id)'
                ),
            ]);

        // Payment không gắn invoice → suy ra từ gateway.
        DB::table('payments')
            ->whereNull('method')
            ->whereNotNull('gateway')
            ->update([
                'method' => DB::raw("CASE gateway
                    WHEN 'momo' THEN 'momo'
                    WHEN 'zalopay' THEN 'zalopay'
                    ELSE 'other' END"),
            ]);
    }

    public function down(): void
    {
        DB::table('payments')->update(['method' => null]);
    }
};
