<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * C-03 — Đồng bộ `payments` từ `invoices` (trước khi xoá cột trùng ở invoices).
 *
 * Dữ liệu thực tế phát hiện: 4/4 invoice có `status = 'paid'` + `paid_at` khác NULL
 * nhưng `payments` tương ứng vẫn `status = 'pending'` và `paid_at = NULL`
 * → 2 nguồn sự thật bị lệch.
 *
 * Migration này chỉ ĐỒNG BỘ (UPDATE), không xoá gì:
 *   - `payments.paid_at`  ← `invoices.paid_at` (khi invoice đã paid)
 *   - `payments.status`   ← 'succeeded' (khi invoice đã paid)
 *   - `payments.method`   ← `invoices.payment_method` (nếu còn NULL)
 *
 * Nguyên tắc: chỉ đồng bộ theo 1 chiều "invoice đã thanh toán → payment thành công".
 * Không bao giờ hạ trạng thái payment đi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::getSchemaBuilder()->hasColumn('payments', 'paid_at')) {
            return;
        }

        // 1. Đồng bộ `paid_at` cho payment của invoice đã thanh toán.
        // Dùng subquery tường minh thay vì `UPDATE ... SET x = other_table.col`
        // vì SQLite không hỗ trợ cú pháp đó.
        //
        // LƯU Ý: migration này chạy TRƯỚC `000047_normalize_invoices_table`
        // (nơi `payment_status` được đổi tên thành `status`) → vẫn dùng tên
        // cột gốc `payment_status` tại thời điểm này.
        DB::table('payments')
            ->whereNotNull('invoice_id')
            ->whereNull('paid_at')
            ->whereRaw(
                "(SELECT i.payment_status FROM invoices i WHERE i.id = payments.invoice_id) = 'paid'"
            )
            ->update([
                'paid_at' => DB::raw(
                    '(SELECT i.paid_at FROM invoices i WHERE i.id = payments.invoice_id)'
                ),
            ]);

        // 2. Đồng bộ trạng thái: invoice đã thanh toán → payment thành công.
        DB::table('payments')
            ->whereNotNull('paid_at')
            ->where('status', '!=', 'succeeded')
            ->whereNotIn('status', ['refunded', 'cancelled'])
            ->whereRaw(
                "(SELECT i.payment_status FROM invoices i WHERE i.id = payments.invoice_id) = 'paid'"
            )
            ->update([
                'status' => 'succeeded',
            ]);

        // 3. Backfill `method` còn NULL từ invoice (dự phòng M-03 bỏ sót).
        if (DB::getSchemaBuilder()->hasColumn('payments', 'method')) {
            DB::table('payments')
                ->whereNotNull('invoice_id')
                ->whereNull('method')
                ->update([
                    'method' => DB::raw(
                        '(SELECT i.payment_method FROM invoices i WHERE i.id = payments.invoice_id)'
                    ),
                ]);
        }
    }

    public function down(): void
    {
        // Đồng bộ 1 chiều → không có gì để hoàn tác an toàn.
        // Dữ liệu gốc vẫn nằm trong `invoices` (chưa xoá cột ở migration này).
    }
};
