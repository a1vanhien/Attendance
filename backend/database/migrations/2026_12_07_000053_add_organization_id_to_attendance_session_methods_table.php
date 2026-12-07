<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C-04 (bổ sung) — Thêm `organization_id` cho `attendance_session_methods`.
 *
 * Mọi bảng nghiệp vụ trong hệ thống đều mang `organization_id` để áp dụng
 * global scope cô lập tenant (`BaseTenantModel` / `OrganizationScope`).
 * Bảng junction này cũng cần vậy để truy vấn không rò rỉ dữ liệu giữa các
 * tổ chức.
 *
 * Migration an toàn: thêm cột nullable → backfill từ `attendance_sessions` →
 * siết NOT NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('attendance_session_methods', 'organization_id')) {
            Schema::table('attendance_session_methods', function (Blueprint $table): void {
                $table->unsignedBigInteger('organization_id')->nullable()->after('id');
            });
        }

        // Backfill từ phiên cha.
        // Dùng subquery tường minh thay vì `UPDATE ... SET x = other_table.col`
        // vì SQLite không hỗ trợ cú pháp đó.
        DB::table('attendance_session_methods')
            ->whereNull('organization_id')
            ->update([
                'organization_id' => DB::raw(
                    '(SELECT s.organization_id FROM attendance_sessions s
                      WHERE s.id = attendance_session_methods.attendance_session_id)'
                ),
            ]);

        // Còn sót → xoá (không xác định được tenant → không an toàn).
        $orphan = DB::table('attendance_session_methods')
            ->whereNull('organization_id')
            ->count();

        if ($orphan > 0) {
            throw new RuntimeException(
                "C-04 abort: {$orphan} dòng attendance_session_methods không xác định được organization_id."
            );
        }

        Schema::table('attendance_session_methods', function (Blueprint $table): void {
            $table->unsignedBigInteger('organization_id')->nullable(false)->change();
            $table->index('organization_id', 'session_method_org_idx');
            $table->foreign('organization_id', 'session_method_org_fk')
                ->references('id')
                ->on('organizations')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_session_methods', function (Blueprint $table): void {
            $table->dropForeign('session_method_org_fk');
            $table->dropIndex('session_method_org_idx');
            $table->dropColumn('organization_id');
        });
    }
};
