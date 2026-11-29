<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bổ sung cột `deleted_at` cho bảng `report_snapshots` (GĐ7 — hạng mục 7.6).
 *
 * `ReportSnapshot` kế thừa `BaseTenantModel` (dùng SoftDeletes) nhưng bảng được
 * tạo ở GĐ1 chưa có cột này. Không có cột, mọi truy vấn Eloquent sẽ sinh
 * lỗi SQL "no such column: report_snapshots.deleted_at".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('report_snapshots') || Schema::hasColumn('report_snapshots', 'deleted_at')) {
            return;
        }

        Schema::table('report_snapshots', function (Blueprint $blueprint): void {
            $blueprint->softDeletes();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('report_snapshots') || ! Schema::hasColumn('report_snapshots', 'deleted_at')) {
            return;
        }

        Schema::table('report_snapshots', function (Blueprint $blueprint): void {
            $blueprint->dropSoftDeletes();
        });
    }
};
