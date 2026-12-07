<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C-03 — Backfill `payments.paid_at` cho các payment đã thành công.
 *
 * Bối cảnh: trước khi chuẩn hóa, thời điểm thanh toán nằm ở
 * `invoices.paid_at` (đã bị xoá ở `000047_normalize_invoices_table`) và
 * `payments.paid_at`.
 *
 * Thực tế trên dữ liệu thật: một số invoice có `payment_status = 'paid'`
 * nhưng `invoices.paid_at` lại NULL (dữ liệu chưa được backfill đầy đủ),
 * trong khi `payments.paid_at` LẠI có giá trị. Migration
 * `000046_500000_sync_payments_from_invoices` lại lấy `payments.paid_at` từ
 * `invoices.paid_at` → payment đó giữ được giá trị, nhưng invoice thì mất.
 *
 * Migration này đảm bảo MỌI payment đã `succeeded` đều có `paid_at`
 * khác NULL — nếu thiếu thì lấy từ `payments.created_at` (thời điểm tạo
 * giao dịch, gần nhất với thời điểm thanh toán trong hệ thống này).
 *
 * LƯU Ý: chạy SAU `000047` (cột `invoices.paid_at` đã bị xoá) nên chỉ
 * dựa vào `payments` — không cần đối chiếu invoice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payments', 'paid_at')) {
            return;
        }

        // Payment thành công nhưng thiếu `paid_at` → dùng `created_at`.
        DB::table('payments')
            ->whereNull('paid_at')
            ->whereIn('status', ['succeeded', 'paid', 'completed'])
            ->update([
                'paid_at' => DB::raw('created_at'),
            ]);
    }

    public function down(): void
    {
        // Không hoàn tác — `paid_at` đã có dữ liệu hợp lệ từ trước.
    }
};
