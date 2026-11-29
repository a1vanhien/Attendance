<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Cấp phát lại bộ vai trò chuẩn cho mọi tổ chức đang hoạt động.
 *
 * Dùng khi catalog permission thay đổi — các role hệ thống được đồng bộ
 * lại với ma trận mặc định.
 *
 * Bao gồm cả tổ chức `pending`: chủ tổ chức vừa đăng ký đã có thể đăng nhập
 * ngay và cần đủ quyền từ đầu.
 */
class ResyncOrganizationRolesSeeder extends Seeder
{
    public function run(): void
    {
        // Bảng `permissions` phải khớp catalog trước, nếu không role sẽ
        // "âm thầm" mất các quyền chưa có trong DB.
        app(\App\Services\Rbac\PermissionSyncService::class)->sync();

        $permissions = Permission::pluck('id', 'name');
        $count = 0;

        Organization::query()->chunkById(100, function ($organizations) use ($permissions, &$count): void {
            foreach ($organizations as $organization) {
                $vertical = $organization->vertical();

                DB::transaction(function () use ($organization, $permissions, $vertical): void {
                    foreach (PermissionCatalog::roleSlugsFor($vertical) as $slug) {
                        $definition = PermissionCatalog::ORGANIZATION_ROLES[$slug];

                        $role = Role::updateOrCreate(
                            [
                                'organization_id' => $organization->getKey(),
                                'slug' => $slug,
                            ],
                            [
                                'name' => PermissionCatalog::roleNameFor($slug, $vertical),
                                'description' => 'Vai trò mặc định của tổ chức',
                                'is_system' => true,
                                'hierarchy_level' => $definition['level'],
                                'scope_level' => $definition['scope'],
                            ]
                        );

                        $names = PermissionCatalog::expand($definition['permissions']);
                        $role->permissions()->sync($permissions->only($names)->all());
                    }
                });

                $count++;
            }
        });

        $this->command?->info('Đã đồng bộ vai trò chuẩn cho '.$count.' tổ chức.');
    }
}
