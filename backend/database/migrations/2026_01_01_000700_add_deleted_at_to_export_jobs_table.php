<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bổ sung cột `deleted_at` cho bảng `export_jobs` (GĐ7).
 *
 * `ExportJob` kế thừa `BaseTenantModel` (dùng SoftDeletes) nhưng bảng được
 * tạo ở GĐ1 chưa có cột này. Không có cột, mọi truy vấn Eloquent sẽ sinh
 * lỗi SQL "no such column: export_jobs.deleted_at".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('export_jobs') || Schema::hasColumn('export_jobs', 'deleted_at')) {
            return;
        }

        Schema::table('export_jobs', function (Blueprint $blueprint): void {
            $blueprint->softDeletes();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('export_jobs') || ! Schema::hasColumn('export_jobs', 'deleted_at')) {
            return;
        }

        Schema::table('export_jobs', function (Blueprint $blueprint): void {
            $blueprint->dropSoftDeletes();
        });
    }
};
