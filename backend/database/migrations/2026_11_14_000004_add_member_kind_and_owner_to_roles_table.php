<?php

use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Thêm `member_kind` + `is_owner` vào bảng `roles`.
 *
 * `member_kind` là NHÓM NGƯỜI của vai trò (`student` / `teacher` / `staff`) —
 * thay thế cột `organization_members.member_type` sắp bị gỡ. Mọi logic
 * trước đây phân biệt "giáo viên" / "học sinh" sẽ đọc từ đây.
 *
 * `is_owner` đánh dấu duy nhất chủ tổ chức (quyền `*`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('roles', 'member_kind')) {
            Schema::table('roles', function (Blueprint $table): void {
                $table->string('member_kind', 20)->nullable()->after('scope_level');
            });
        }

        if (! Schema::hasColumn('roles', 'is_owner')) {
            Schema::table('roles', function (Blueprint $table): void {
                $table->boolean('is_owner')->default(false)->after('member_kind');
            });
        }

        foreach (PermissionCatalog::ORGANIZATION_ROLES as $slug => $definition) {
            DB::table('roles')
                ->where('slug', $slug)
                ->update([
                    'member_kind' => $definition['kind'],
                    'is_owner' => $definition['owner'],
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            if (Schema::hasColumn('roles', 'is_owner')) {
                $table->dropColumn('is_owner');
            }

            if (Schema::hasColumn('roles', 'member_kind')) {
                $table->dropColumn('member_kind');
            }
        });
    }
};
