<?php

namespace App\Services\Rbac;

use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Quản lý bộ vai trò (role) của một tổ chức.
 *
 * Mỗi tổ chức có bộ 4 vai trò chuẩn (mô tả trong docs/authorization.md) được
 * tạo tự động. Vai trò là **hằng số trong code** — không tạo/sửa/xoá được từ
 * giao diện.
 */
class OrganizationRoleService
{
    /**
     * Đảm bảo tổ chức có đủ 4 vai trò chuẩn + gán đúng permission.
     *
     * Hàm này idempotent — gọi lại nhiều lần vẫn cho kết quả như nhau.
     */
    public function ensureStandardRoles(Organization $organization): void
    {
        // Permission phải tồn tại trong DB trước khi gán cho role — nếu
        // catalog vừa thêm permission mới mà DB chưa có, role sẽ âm thầm mất
        // quyền đó (menu bị ẩn, route trả 403).
        app(PermissionSyncService::class)->sync();

        $this->applyStandardRoles($organization);
    }

    /**
     * Tạo/gán lại bộ role chuẩn cho một tổ chức (không đồng bộ bảng permission).
     *
     * Tách riêng để `resyncAll()` không phải chạy truy vấn đồng bộ permission
     * cho từng tổ chức.
     */
    protected function applyStandardRoles(Organization $organization): void
    {
        $permissions = Permission::pluck('id', 'name');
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
                        'member_kind' => $definition['kind'],
                        'is_owner' => $definition['owner'],
                    ]
                );

                $names = PermissionCatalog::expand($definition['permissions']);
                $role->permissions()->sync($permissions->only($names)->all());
            }
        });
    }

    /**
     * Đảm bảo một vai trò chuẩn cụ thể tồn tại trong tổ chức.
     *
     * Dùng khi cần gán vai trò cho một thành viên mới mà tổ chức chưa
     * provision đủ bộ role (ví dụ tổ chức tạo trước khi bộ role chuẩn
     * được bổ sung).
    */
    public function ensureRole(Organization $organization, string $slug): ?Role
    {
        if (! isset(PermissionCatalog::ORGANIZATION_ROLES[$slug])) {
            return null;
        }

        // Vai trò không thuộc vertical của tổ chức (VD. `student` với tổ chức
        // chung, `instructor` với doanh nghiệp) — không tạo.
        if (! in_array($slug, PermissionCatalog::roleSlugsFor($organization->vertical()), true)) {
            return null;
        }

        $definition = PermissionCatalog::ORGANIZATION_ROLES[$slug];

        $role = Role::query()
            ->where('organization_id', $organization->getKey())
            ->where('slug', $slug)
            ->first();

        if ($role !== null) {
            // Role đã tồn tại nhưng có thể được tạo từ catalog cũ → đồng bộ
            // lại ma trận quyền cho khớp catalog hiện tại.
            $this->syncRolePermissions($role, $organization);

            return $role;
        }

        $permissionIds = Permission::query()
            ->whereIn('name', PermissionCatalog::expand($definition['permissions']))
            ->pluck('id')
            ->all();

        $role = Role::create([
            'organization_id' => $organization->getKey(),
            'name' => PermissionCatalog::roleNameFor($slug, $organization->vertical()),
            'slug' => $slug,
            'description' => 'Vai trò mặc định của tổ chức',
            'is_system' => true,
            'hierarchy_level' => $definition['level'],
            'scope_level' => $definition['scope'],
            'member_kind' => $definition['kind'],
            'is_owner' => $definition['owner'],
        ]);

        $role->permissions()->sync($permissionIds);

        return $role;
    }

    /**
     * Gán lại ma trận quyền của một role hệ thống theo catalog hiện tại.
     */
    protected function syncRolePermissions(Role $role, Organization $organization): void
    {
        $definition = PermissionCatalog::ORGANIZATION_ROLES[$role->slug] ?? null;

        if ($definition === null) {
            return;
        }

        $names = PermissionCatalog::expand($definition['permissions']);

        $permissionIds = Permission::query()
            ->whereIn('name', $names)
            ->pluck('id')
            ->all();

        $current = $role->permissions()->pluck('permissions.id')->sort()->values()->all();
        $expected = collect($permissionIds)->sort()->values()->all();

        if ($current !== $expected) {
            $role->permissions()->sync($permissionIds);
        }
    }

    /**
     * Nhân bản bộ role chuẩn sang một tổ chức mới (dùng lúc duyệt tổ chức).
     */
    public function provision(Organization $organization): void
    {
        $this->ensureStandardRoles($organization);
    }

    /**
     * Gán lại ma trận quyền cho toàn bộ role hệ thống của MỌI tổ chức.
     *
     * Dùng sau khi catalog permission thay đổi (thêm quyền mới). Bao gồm cả
     * tổ chức `pending` — chủ tổ chức vừa đăng ký đã có thể đăng nhập ngay
     * và cần đủ quyền từ đầu.
     *
     * @return int Số tổ chức được đồng bộ.
     */
    public function resyncAll(): int
    {
        // Đồng bộ bảng `permissions` đúng một lần cho toàn bộ lượt chạy.
        app(PermissionSyncService::class)->sync();

        $count = 0;

        Organization::query()
            ->chunkById(100, function ($organizations) use (&$count): void {
                foreach ($organizations as $organization) {
                    $this->applyStandardRoles($organization);
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Danh sách role của tổ chức, sắp xếp theo cấp bậc giảm dần.
     *
     * @return Collection<int, Role>
     */
    public function forOrganization(Organization $organization)
    {
        return Role::query()
            ->where('organization_id', $organization->getKey())
            ->orderByDesc('hierarchy_level')
            ->orderBy('name')
            ->get();
    }
}
