<?php

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ĐỒNG BỘ LẠI QUYỀN của các vai trò chuẩn theo `PermissionCatalog`.
 *
 * Sau khi gộp vai trò "Trưởng đơn vị" (`dept-head`) vào "Giảng viên"
 * (`instructor`), quyền đã lưu trong DB của các vai trò còn lại có thể không
 * khớp với mã nguồn (VD: `instructor` vẫn còn quyền quản lý tổ chức từ lúc
 * gộp nhầm).
 *
 * Migration này:
 *   1. Xoá toàn bộ quyền của các vai trò chuẩn.
 *   2. Gán lại đúng danh sách quyền theo `PermissionCatalog::ORGANIZATION_ROLES`.
 *   3. Đồng bộ tên / cấp bậc / phạm vi / nhóm người.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permissions = Permission::pluck('id', 'name');

        foreach (PermissionCatalog::ORGANIZATION_ROLES as $slug => $definition) {
            $roles = Role::query()->where('slug', $slug)->get();

            foreach ($roles as $role) {
                $role->forceFill([
                    'name' => $definition['name'],
                    'description' => 'Vai trò mặc định của tổ chức',
                    'is_system' => true,
                    'hierarchy_level' => $definition['level'],
                    'scope_level' => $definition['scope'],
                    'member_kind' => $definition['kind'],
                    'is_owner' => $definition['owner'],
                ])->save();

                // Xoá sạch quyền cũ rồi gán lại đúng danh sách.
                DB::table('role_permission')->where('role_id', $role->getKey())->delete();

                $names = PermissionCatalog::expand($definition['permissions']);

                $permissionIds = $permissions->only($names)->values()->all();

                if ($permissionIds !== []) {
                    DB::table('role_permission')->insert(
                        array_map(fn (int $permissionId): array => [
                            'role_id' => $role->getKey(),
                            'permission_id' => $permissionId,
                        ], $permissionIds)
                    );
                }
            }
        }
    }

    public function down(): void
    {
        // Đồng bộ 1 chiều — không khôi phục lại cấu hình cũ.
    }
};
