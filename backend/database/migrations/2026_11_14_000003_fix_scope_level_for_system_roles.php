<?php

use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sửa lỗi dữ liệu phạm vi vai trò.
 *
 * Migration `add_scope_level_to_roles_table` đầu tiên tạo cột với
 * `NOT NULL DEFAULT 'class'`, khiến MỌI vai trò hệ thống (kể cả `org-owner`)
 * bị gán phạm vi `class` → chủ tổ chức mất quyền nhìn toàn bộ giảng viên /
 * sinh viên của tổ chức.
 *
 * Migration này:
 *  1. Gán lại phạm vi đúng theo `PermissionCatalog` cho từng slug vai trò
 *     hệ thống (chỉ khi phạm vi hiện tại vẫn là giá trị mặc định `class`
 *     → không ghi đè chỉnh sửa tường minh của chủ tổ chức).
 *  2. Đổi cột thành nullable + bỏ default, để vai trò tùy chỉnh mới có thể
 *     để trống và được suy ra từ catalog (xem `Role::effectiveScopeLevel()`).
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Gán lại phạm vi mặc định cho vai trò hệ thống.
        foreach (PermissionCatalog::ORGANIZATION_ROLES as $slug => $definition) {
            $this->fixScope($slug, $definition['scope']);
        }

        // Role nền tảng `super-admin` (organization_id = NULL).
        $this->fixScope('super-admin', 'organization');

        // 2. Cột thành nullable, bỏ default.
        if (Schema::hasColumn('roles', 'scope_level')) {
            Schema::table('roles', function (Blueprint $table): void {
                $table->string('scope_level', 20)->nullable()->default(null)->change();
            });
        }
    }

    /**
     * Gán phạm vi cho vai trò hệ thống, nhưng KHÔNG ghi đè lựa chọn tường minh
     * của chủ tổ chức (chỉ sửa khi còn null hoặc còn giá trị mặc định `class`).
     */
    protected function fixScope(string $slug, string $scope): void
    {
        DB::table('roles')
            ->where('slug', $slug)
            ->where(function ($query): void {
                $query->whereNull('scope_level')
                    ->orWhere('scope_level', 'class');
            })
            ->update(['scope_level' => $scope]);
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->string('scope_level', 20)->default('class')->change();
        });
    }
};
