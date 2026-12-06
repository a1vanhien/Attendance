<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BỔ SUNG cột `deleted_at` cho bảng `face_approvals`.
 *
 * Bảng này được tạo bởi migration `2026_12_03_000004_add_face_approval_workflow_tables`
 * với `$table->softDeletes()`. Tuy nhiên migration đó chỉ tạo bảng khi bảng
 * CHƯA tồn tại (`if (! Schema::hasTable('face_approvals'))`), nên ở những
 * môi trường đã chạy migration trước khi cột `softDeletes()` được thêm vào,
 * bảng tồn tại nhưng thiếu cột `deleted_at`.
 *
 * Model `FaceApproval` kế thừa `BaseTenantModel` (dùng `SoftDeletes`) nên mọi
 * truy vấn đều kèm điều kiện `deleted_at IS NULL` -> lỗi SQL:
 * `Unknown column 'face_approvals.deleted_at' in 'WHERE'`.
 *
 * Migration này idempotent: chỉ thêm cột khi bảng tồn tại và cột còn thiếu.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('face_approvals')) {
            return;
        }

        if (! Schema::hasColumn('face_approvals', 'deleted_at')) {
            Schema::table('face_approvals', function (Blueprint $table): void {
                $table->timestamp('deleted_at')->nullable()->after('updated_at');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('face_approvals')) {
            return;
        }

        if (Schema::hasColumn('face_approvals', 'deleted_at')) {
            Schema::table('face_approvals', function (Blueprint $table): void {
                $table->dropColumn('deleted_at');
            });
        }
    }
};
