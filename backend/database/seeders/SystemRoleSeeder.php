<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Rbac\OrganizationRoleService;
use App\Support\PermissionCatalog;
use App\Support\Vertical\OrganizationVertical;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Tạo Super Admin nền tảng và các tổ chức mẫu — MỘT TỔ CHỨC CHO MỖI VERTICAL.
 *
 * Ba vertical:
 *   - `demo`            → Trường phổ thông (Khối – Lớp, Môn học)
 *   - `demo-university` → Trường Đại học   (Khoa – Lớp, Học phần)
 *   - `demo-company`    → Tổ chức chung     (Phòng ban – Nhóm, không Lớp/Khóa học)
 */
class SystemRoleSeeder extends Seeder
{
    public function run(): void
    {
        // Bảng `permissions` phải khớp catalog trước khi gán role — nếu
        // thiếu, role sẽ "âm thầm" mất các quyền đó.
        app(\App\Services\Rbac\PermissionSyncService::class)->sync();

        $permissions = Permission::pluck('id', 'name');

        // Super Admin: role nền tảng, gán toàn bộ permission.
        $superAdminRole = Role::updateOrCreate(
            ['organization_id' => null, 'slug' => 'super-admin'],
            [
                'name' => 'Super Admin',
                'description' => 'Chủ sở hữu nền tảng',
                'is_system' => true,
                'hierarchy_level' => 100,
                'scope_level' => 'organization',
            ]
        );

        $superAdminRole->permissions()->sync($permissions->all());

        // Tài khoản Super Admin
        $admin = User::updateOrCreate(
            ['email' => config('platform.admin_email')],
            [
                'name' => config('platform.admin_name'),
                'password' => Hash::make('password'),
                'is_platform_admin' => true,
                'email_verified_at' => now(),
            ]
        );

        if (! $admin->roles()->where('role_id', $superAdminRole->getKey())->exists()) {
            $admin->roles()->attach($superAdminRole->getKey(), ['granted_at' => now()]);
        }

        foreach ($this->sampleOrganizations() as $sample) {
            $this->seedOrganization($sample);
        }
    }

    /**
     * Danh sách tổ chức mẫu — mỗi vertical một tổ chức.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function sampleOrganizations(): array
    {
        return [
            [
                'slug' => 'demo',
                'name' => 'Trường THPT Minh Họa',
                'type' => Organization::TYPE_SCHOOL,
                'email' => 'owner@demo.local',
                'owner_name' => 'Chủ tổ chức demo',
                'contact_email' => 'demo@smart-attendance.local',
            ],
            [
                'slug' => 'demo-university',
                'name' => 'Đại học Minh Họa',
                'type' => Organization::TYPE_UNIVERSITY,
                'email' => 'owner@demo-university.local',
                'owner_name' => 'Chủ Đại học Minh Họa',
                'contact_email' => 'demo-university@smart-attendance.local',
            ],
            [
                'slug' => 'demo-company',
                'name' => 'Công ty Minh Họa',
                'type' => Organization::TYPE_COMPANY,
                'email' => 'owner@demo-company.local',
                'owner_name' => 'Giám đốc Minh Họa',
                'contact_email' => 'demo-company@smart-attendance.local',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $sample
     */
    protected function seedOrganization(array $sample): void
    {
        $organization = Organization::updateOrCreate(
            ['slug' => $sample['slug']],
            [
                'name' => $sample['name'],
                'type' => $sample['type'],
                'status' => Organization::STATUS_ACTIVE,
                'contact_email' => $sample['contact_email'],
                'timezone' => 'Asia/Ho_Chi_Minh',
                'settings_json' => Organization::defaultSettingsFor($sample['type']),
                'approved_at' => now(),
                'activated_at' => now(),
            ]
        );

        // Vai trò chuẩn — chỉ những role thuộc vertical của tổ chức.
        $vertical = $organization->vertical();

        foreach (PermissionCatalog::roleSlugsFor($vertical) as $slug) {
            $definition = PermissionCatalog::ORGANIZATION_ROLES[$slug];

            $role = Role::updateOrCreate(
                ['organization_id' => $organization->getKey(), 'slug' => $slug],
                [
                    'name' => PermissionCatalog::roleNameFor($slug, $vertical),
                    'description' => 'Vai trò mặc định của tổ chức',
                    'is_system' => true,
                    'hierarchy_level' => $definition['level'],
                    'scope_level' => $definition['scope'],
                ]
            );

            $names = PermissionCatalog::expand($definition['permissions']);
            $role->permissions()->sync(Permission::whereIn('name', $names)->pluck('id')->all());
        }

        // Tài khoản Owner của tổ chức mẫu.
        $owner = User::updateOrCreate(
            ['email' => $sample['email']],
            [
                'name' => $sample['owner_name'],
                'password' => Hash::make('password'),
                'organization_id' => $organization->getKey(),
                'email_verified_at' => now(),
            ]
        );

        $ownerRole = Role::where('organization_id', $organization->getKey())
            ->where('slug', 'org-owner')
            ->first();

        if ($ownerRole && ! $owner->roles()->where('role_id', $ownerRole->getKey())->exists()) {
            $owner->roles()->attach($ownerRole->getKey(), ['granted_at' => now()]);
        }

        $organization->forceFill(['owner_user_id' => $owner->getKey()])->save();

        // Gói dịch vụ cho tổ chức mẫu.
        $plan = Plan::where('code', 'professional')->first();

        if ($plan && ! $organization->subscriptions()->exists()) {
            Subscription::create([
                'organization_id' => $organization->getKey(),
                'plan_id' => $plan->getKey(),
                'status' => Subscription::STATUS_ACTIVE,
                'source' => Subscription::SOURCE_PLATFORM,
                'starts_at' => now()->toDateString(),
                'ends_at' => now()->addYear()->toDateString(),
                'auto_renew' => false,
            ]);
        }
    }
}
