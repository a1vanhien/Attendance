<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GĐ8 — hạng mục 8.3: hạn mức riêng cho lượt nhận diện AI.
 *
 * Trước đây `ai_recognitions` dùng chung cột `max_attempts_per_month` với
 * `attempts`, khiến tổ chức không thể kiểm soát riêng chi phí AI. Cột mới
 * cho phép đặt hạn mức độc lập; dữ liệu cũ được sao chép từ cột cũ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->unsignedBigInteger('max_ai_recognitions_per_month')
                ->nullable()
                ->after('max_attempts_per_month');
        });

        // Sao chép hạn mức cũ sang cột mới để không mất ý nghĩa dữ liệu.
        DB::table('plans')
            ->whereNotNull('max_attempts_per_month')
            ->whereNull('max_ai_recognitions_per_month')
            ->update([
                'max_ai_recognitions_per_month' => DB::raw('max_attempts_per_month'),
            ]);
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->dropColumn('max_ai_recognitions_per_month');
        });
    }
};
