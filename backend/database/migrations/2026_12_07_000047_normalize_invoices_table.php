<?php

use App\Support\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C-03 — Tách `invoices`: bỏ 4 cột trùng/derived, đổi tên `payment_status` → `status`.
 *
 * Cột bị xoá:
 *   - `total`          → derived = amount - discount + tax_amount (tính qua accessor)
 *   - `payment_method` → trùng `payments.method`
 *   - `paid_at`        → trùng `payments.paid_at`
 *   - `evidence_path`  → trùng `invoice_evidence`
 *
 * Cột đổi tên: `payment_status` → `status` (trạng thái của HÓA ĐƠN, không phải
 * của giao dịch thanh toán → `payments.status`).
 *
 * Migration tự kiểm tra toàn vẹn trước khi xoá: `payments` phải đã có
 * `method` + `paid_at` khớp với dữ liệu cũ. Nếu lệch → abort.
 */
return new class extends Migration
{
    public function up(): void
    {
        $has = fn (string $col): bool => Schema::hasColumn('invoices', $col);

        // --- Bước 1: đổi tên `payment_status` → `status` ---
        if ($has('payment_status') && ! $has('status')) {
            Schema::table('invoices', function (Blueprint $table): void {
                $table->renameColumn('payment_status', 'status');
            });
        }

        // --- Bước 2: kiểm tra toàn vẹn trước khi xoá ---
        $bad = [];

        // 2a. Mọi invoice có payment_status='paid' phải có payment.paid_at khớp.
        if ($has('paid_at') && Schema::hasColumn('payments', 'paid_at')) {
            $count = DB::table('invoices as i')
                ->leftJoin('payments as p', 'p.invoice_id', '=', 'i.id')
                ->where('i.status', 'paid')
                ->where(function ($q): void {
                    $q->whereNull('p.id')->orWhereNull('p.paid_at');
                })
                ->count();

            if ($count > 0) {
                $bad[] = "invoices.status='paid' nhưng thiếu payments.paid_at: {$count} dòng";
            }
        }

        // 2b. Mọi invoice có payment_method phải có payments.method khớp.
        if ($has('payment_method') && Schema::hasColumn('payments', 'method')) {
            $count = DB::table('invoices as i')
                ->leftJoin('payments as p', 'p.invoice_id', '=', 'i.id')
                ->whereNotNull('i.payment_method')
                ->where(function ($q): void {
                    $q->whereNull('p.id')
                        ->orWhereRaw('p.method <> i.payment_method');
                })
                ->count();

            if ($count > 0) {
                $bad[] = "invoices.payment_method chưa được backfill sang payments.method: {$count} dòng";
            }
        }

        // 2c. `total` phải luôn khớp amount - discount + tax_amount
        // (`discount` là SỐ TIỀN giảm, không phải tỉ lệ).
        //
        // LƯU Ý: `MAX(a, b)` trong MySQL chỉ nhận MỘT tham số (giống hàm
        // scalar của SQL) → phải dùng `GREATEST(a, b)`. SQLite thì ngược lại,
        // `GREATEST` không tồn tại (chỉ có `MAX` hai tham số).
        if ($has('total')) {
            $expected = DB::connection()->getDriverName() === 'mysql'
                ? 'GREATEST(amount - discount + tax_amount, 0)'
                : 'max(amount - discount + tax_amount, 0)';

            $count = DB::table('invoices')
                ->whereRaw("total <> {$expected}")
                ->count();

            if ($count > 0) {
                $bad[] = "invoices.total <> amount - discount + tax_amount: {$count} dòng";
            }
        }

        if ($bad !== []) {
            throw new RuntimeException(
                'C-03 abort: chưa an toàn để xoá cột invoice. '
                .implode(' | ', $bad)
            );
        }

        // --- Bước 3: xoá các cột trùng/derived ---
        $drop = array_values(array_filter([
            $has('total') ? 'total' : null,
            $has('payment_method') ? 'payment_method' : null,
            $has('paid_at') ? 'paid_at' : null,
            $has('evidence_path') ? 'evidence_path' : null,
        ]));

        if ($drop !== []) {
            // MySQL tự loại index khi drop cột, SQLite thì không → drop trước.
            SchemaHelper::dropIndexesForColumns('invoices', $drop);

            Schema::table('invoices', function (Blueprint $table) use ($drop): void {
                $table->dropColumn($drop);
            });
        }
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            if (! Schema::hasColumn('invoices', 'total')) {
                $table->decimal('total', 15, 2)->default(0)->after('tax_amount');
            }
            if (! Schema::hasColumn('invoices', 'payment_method')) {
                $table->enum('payment_method', ['bank_transfer', 'cash', 'other', 'momo', 'zalopay'])
                    ->default('bank_transfer')->after('currency');
            }
            if (! Schema::hasColumn('invoices', 'paid_at')) {
                $table->timestamp('paid_at')->nullable()->after('payment_status');
            }
            if (! Schema::hasColumn('invoices', 'evidence_path')) {
                $table->string('evidence_path')->nullable()->after('reference_code');
            }
        });

        // Khôi phục giá trị từ bảng `payments`.
        DB::table('invoices')
            ->whereNull('paid_at')
            ->update([
                'paid_at' => DB::raw(
                    '(SELECT MAX(p.paid_at) FROM payments p WHERE p.invoice_id = invoices.id)'
                ),
            ]);

        DB::table('invoices')
            ->update([
                'payment_method' => DB::raw(
                    "COALESCE((SELECT p.method FROM payments p WHERE p.invoice_id = invoices.id LIMIT 1), 'bank_transfer')"
                ),
            ]);

        // `MAX(a, b)` chỉ có ở SQLite — MySQL cần `GREATEST(a, b)`.
        $expected = DB::connection()->getDriverName() === 'mysql'
            ? 'GREATEST(amount - discount + tax_amount, 0)'
            : 'max(amount - discount + tax_amount, 0)';

        DB::table('invoices')
            ->update([
                'total' => DB::raw($expected),
            ]);
    }
};
