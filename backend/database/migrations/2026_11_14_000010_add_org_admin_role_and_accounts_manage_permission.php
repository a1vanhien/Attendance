<?php

use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CẤP LẠI VAI TRÒ "QUẢN TRỊ VIÊN" (`org-admin`) + PERMISSION QUẢN LÝ TÀI KHOẢN.
 *
 * BỐI CẢNH:
 *   Vai trò `org-admin` đã bị gỡ ở migration `2026_11_14_000007` (kèm `hr-staff`
 *   và `staff`) và mọi tài khoản cũ bị chuyển về `org-owner`.
 *
 *   Nay nhu cầu nghiệp vụ đã đổi — cần lại một tầng quản trị riêng:
 *
 *     - `org-owner` (Chủ tổ chức) : duy nhất được tạo / sửa / xoá tài khoản
 *       Quản trị viên. Không có vai trò nào khác chạm được vào tài khoản quản trị.
 *     - `org-admin` (Quản trị viên) : quản lý TOÀN TRƯỜNG — giảng viên, sinh viên,
 *       các khoa — nhưng KHÔNG quản lý tài khoản quản trị.
 *
 * THAY ĐỔI:
 *   1. Tạo permission `organization.accounts.manage` (quản lý tài khoản
 *      Quản trị viên) nếu chưa có.
 *   2. Tạo vai trò `org-admin` cho MỌI tổ chức đã tồn tại, gán đúng ma trận
 *      quyền theo catalog (thiếu `organization.accounts.manage` và
 *      `organization.accounts.reset-password` → không quản lý được tài khoản).
 *
 * GHI CHÚ:
 *   - Tổ chức đăng ký / duyệt SAU này sẽ tự có `org-admin` nhờ
 *     `OrganizationRoleService::ensureStandardRoles()` đọc từ catalog.
 *   - Migration này idempotent — chạy lại nhiều lần vẫn cho kết quả như nhau.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('permissions')) {
            return;
        }

        $this->ensurePermission();
        $this->ensureOrgAdminRoles();
    }

    /**
     * Đảm bảo permission `organization.accounts.manage` tồn tại.
     *
     * Dùng `insertOrIgnore` — an toàn khi bảng `permissions` đã được đồng bộ
     * bởi `PermissionSyncService` (chạy trước migration) hoặc bởi seeder/test.
     */
    protected function ensurePermission(): void
    {
        $name = 'organization.accounts.manage';

        DB::table('permissions')->insertOrIgnore([
            'name' => $name,
            'module' => 'organization',
            'description' => 'Quản lý tài khoản Quản trị viên (thêm/sửa/xoá)',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Tạo vai trò `org-admin` cho mọi tổ chức + gán ma trận quyền.
     */
    protected function ensureOrgAdminRoles(): void
    {
        $definition = PermissionCatalog::ORGANIZATION_ROLES['org-admin'];

        $permissionNames = PermissionCatalog::expand($definition['permissions']);

        $permissionIds = DB::table('permissions')
            ->whereIn('name', $permissionNames)
            ->pluck('id')
            ->all();

        $organizationIds = DB::table('roles')
            ->whereNotNull('organization_id')
            ->distinct()
            ->pluck('organization_id')
            ->all();

        foreach ($organizationIds as $organizationId) {
            $existingId = DB::table('roles')
                ->where('organization_id', $organizationId)
                ->where('slug', 'org-admin')
                ->value('id');

            if ($existingId !== null) {
                // Đã có → đồng bộ lại thuộc tính + quyền cho khớp catalog.
                DB::table('roles')->where('id', $existingId)->update([
                    'name' => PermissionCatalog::roleNameFor('org-admin'),
                    'description' => 'Vai trò mặc định của tổ chức',
                    'is_system' => true,
                    'hierarchy_level' => $definition['level'],
                    'scope_level' => $definition['scope'],
                    'member_kind' => $definition['kind'],
                    'is_owner' => $definition['owner'],
                    'updated_at' => now(),
                ]);

                DB::table('role_permission')->where('role_id', $existingId)->delete();
                DB::table('role_permission')->insert(
                    array_map(fn (int $permissionId): array => [
                        'role_id' => $existingId,
                        'permission_id' => $permissionId,
                    ], $permissionIds)
                );

                continue;
            }

            $roleId = DB::table('roles')->insertGetId([
                'organization_id' => $organizationId,
                'name' => PermissionCatalog::roleNameFor('org-admin'),
                'slug' => 'org-admin',
                'description' => 'Vai trò mặc định của tổ chức',
                'is_system' => true,
                'hierarchy_level' => $definition['level'],
                'scope_level' => $definition['scope'],
                'member_kind' => $definition['kind'],
                'is_owner' => $definition['owner'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('role_permission')->insert(
                array_map(fn (int $permissionId): array => [
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ], $permissionIds)
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }

        // Gỡ vai trò `org-admin` khỏi mọi tổ chức.
        $roleIds = DB::table('roles')->where('slug', 'org-admin')->pluck('id')->all();

        if ($roleIds === []) {
            return;
        }

        DB::table('role_permission')->whereIn('role_id', $roleIds)->delete();
        DB::table('user_roles')->whereIn('role_id', $roleIds)->delete();
        DB::table('organization_member_roles')->whereIn('role_id', $roleIds)->delete();
        DB::table('roles')->whereIn('id', $roleIds)->delete();
    }
};
