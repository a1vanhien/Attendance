<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GĐ9 (C-03) — Bổ sung `reference_code` cho bảng `payments`.
 *
 * Trước đây `reference_code` nằm ở bảng `invoices` (mã giao dịch chuyển
 * khoản). Sau khi tách thuộc tính giao dịch thanh toán sang bảng `payments`,
 * mã tham chiếu cũng cần nằm ở đó cho nhất quán — vì một hóa đơn có thể
 * có nhiều giao dịch thanh toán, mỗi giao dịch có mã tham chiếu riêng.
 *
 * Cột `invoices.reference_code` vẫn được giữ lại (mã tham chiếu cấp hóa đơn).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            if (! Schema::hasColumn('payments', 'reference_code')) {
                $table->string('reference_code', 100)->nullable()->after('order_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            if (Schema::hasColumn('payments', 'reference_code')) {
                $table->dropColumn('reference_code');
            }
        });
    }
};
