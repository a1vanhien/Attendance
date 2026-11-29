<?php

namespace Tests\Concerns;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;

/**
 * Tiện ích dùng chung cho test: tạo vai trò chuẩn, thành viên và tài khoản
 * theo mô hình **1 tài khoản = 1 vai trò** (đã bỏ "loại thành viên").
 */
trait InteractsWithRoles
{
    /**
     * Đồng bộ toàn bộ permission của hệ thống vào DB.
     */
    protected function syncPermissions(): void
    {
        foreach (PermissionCatalog::PERMISSIONS as $name => $meta) {
            Permission::firstOrCreate(['name' => $name], ['module' => $meta['module']]);
        }
    }

    /**
     * Tạo (hoặc lấy lại) vai trò chuẩn của một tổ chức.
     */
    protected function makeRole(Organization $organization, string $slug): Role
    {
        $definition = PermissionCatalog::ORGANIZATION_ROLES[$slug] ?? null;

        abort_if($definition === null, 500, "Vai trò không hợp lệ: {$slug}");

        $role = Role::updateOrCreate(
            [
                'organization_id' => $organization->getKey(),
                'slug' => $slug,
            ],
            [
                'name' => $definition['name'],
                'description' => 'Vai trò mặc định của tổ chức',
                'is_system' => true,
                'hierarchy_level' => $definition['level'],
                'scope_level' => $definition['scope'],
                'member_kind' => $definition['kind'],
                'is_owner' => $definition['owner'],
            ]
        );

        $names = PermissionCatalog::expand($definition['permissions']);
        $role->permissions()->sync(Permission::whereIn('name', $names)->pluck('id')->all());

        return $role->fresh();
    }

    /**
     * Tạo tài khoản đăng nhập gắn với một vai trò chuẩn của tổ chức.
     */
    protected function makeUserWithRole(Organization $organization, string $slug, array $attributes = []): User
    {
        $role = $this->makeRole($organization, $slug);

        $user = User::factory()->create(array_merge([
            'email' => $slug.'.'.str_replace('-', '', $organization->slug).'.'.uniqid().'@example.test',
            'organization_id' => $organization->getKey(),
        ], $attributes));

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    /**
     * Tạo hồ sơ thành viên kèm tài khoản, với đúng 1 vai trò.
     *
     * @param  string  $roleSlug  Slug vai trò (`student`, `instructor`, `dept-head`, `org-owner`).
     *
     * Tham số `$attributes` chỉ áp cho hồ sơ `organization_members`.
     * Muốn đặt thuộc tính cho tài khoản đăng nhập (VD: `name`), truyền
     * qua `$userAttributes`.
     */
    protected function makeMember(
        Organization $organization,
        string $code,
        string $roleSlug = 'student',
        ?string $fullName = null,
        array $attributes = [],
        array $userAttributes = [],
    ): OrganizationMember {
        $role = $this->makeRole($organization, $roleSlug);

        $user = User::factory()->create(array_merge([
            'email' => strtolower($code).'.'.uniqid().'@'.str_replace('-', '', $organization->slug).'.test',
            'organization_id' => $organization->getKey(),
        ], $userAttributes));

        $member = OrganizationMember::create(array_merge([
            'organization_id' => $organization->getKey(),
            'user_id' => $user->getKey(),
            'role_id' => $role->getKey(),
            'member_code' => $code,
            'full_name' => $fullName ?? 'Thành viên '.$code,
            'status' => 'active',
        ], $attributes));

        // Đồng bộ bảng nối cho các truy vấn cũ (`$member->roles`).
        $member->roles()->syncWithoutDetaching([
            $role->getKey() => ['granted_at' => now()],
        ]);

        return $member->fresh();
    }
}
