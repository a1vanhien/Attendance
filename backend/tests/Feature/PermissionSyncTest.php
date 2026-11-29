<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Rbac\OrganizationRoleService;
use App\Services\Rbac\PermissionSyncService;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bảo đảm catalog permission luôn khớp với DB và ma trận quyền của role
 * hệ thống — tránh tình trạng "âm thầm mất quyền" (menu bị ẩn, route 403).
 */
class PermissionSyncTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Mô phỏng DB cũ: thiếu 4 permission mới thêm vào catalog.
     */
    protected function seedOutdatedPermissions(): void
    {
        $missing = [
            'organization.subscription.request',
            'organization.teachers.manage',
            'organization.students.manage',
            'organization.teachers.assign',
        ];

        foreach (PermissionCatalog::PERMISSIONS as $name => $meta) {
            if (in_array($name, $missing, true)) {
                continue;
            }

            Permission::firstOrCreate(['name' => $name], ['module' => $meta['module']]);
        }
    }

    public function test_dong_bo_bo_sung_permission_thieu_trong_db(): void
    {
        $this->seedOutdatedPermissions();

        $this->assertDatabaseMissing('permissions', ['name' => 'organization.students.manage']);

        $result = app(PermissionSyncService::class)->sync();

        $this->assertSame(4, $result['created']);
        $this->assertSame(count(PermissionCatalog::PERMISSIONS), $result['total']);

        foreach ([
            'organization.subscription.request',
            'organization.teachers.manage',
            'organization.students.manage',
            'organization.teachers.assign',
        ] as $name) {
            $this->assertDatabaseHas('permissions', ['name' => $name]);
        }
    }

    public function test_dong_bo_la_idempotent(): void
    {
        app(PermissionSyncService::class)->sync();

        $second = app(PermissionSyncService::class)->sync();

        $this->assertSame(0, $second['created']);
        $this->assertSame(0, $second['updated']);
        $this->assertSame(count(PermissionCatalog::PERMISSIONS), $second['total']);
    }

    public function test_role_he_thong_duoc_cap_day_du_quyen_sau_khi_dong_bo(): void
    {
        $this->seedOutdatedPermissions();

        $organization = Organization::query()->create([
            'name' => 'Trường THPT Sync',
            'slug' => 'truong-thpt-sync',
            'type' => Organization::TYPE_SCHOOL,
            'status' => Organization::STATUS_PENDING,
            'contact_email' => 'contact@sync.test',
            'settings_json' => Organization::defaultSettingsFor(Organization::TYPE_SCHOOL),
        ]);

        app(OrganizationRoleService::class)->provision($organization);

        $ownerRole = Role::query()
            ->where('organization_id', $organization->getKey())
            ->where('slug', 'org-owner')
            ->firstOrFail();

        $expected = count(PermissionCatalog::expand(['*']));

        $this->assertSame($expected, $ownerRole->permissions()->count());

        foreach ([
            'organization.subscription.request',
            'organization.teachers.manage',
            'organization.students.manage',
            'organization.teachers.assign',
        ] as $permission) {
            $this->assertTrue(
                $ownerRole->permissions()->where('name', $permission)->exists(),
                "Thiếu quyền {$permission}"
            );
        }
    }

    public function test_resync_gan_lai_quyen_cho_ca_to_chuc_keo_dai(): void
    {
        $this->seedOutdatedPermissions();

        $organization = Organization::query()->create([
            'name' => 'Trường THPT Pending',
            'slug' => 'truong-thpt-pending',
            'type' => Organization::TYPE_SCHOOL,
            'status' => Organization::STATUS_PENDING,
            'contact_email' => 'pending@sync.test',
            'settings_json' => Organization::defaultSettingsFor(Organization::TYPE_SCHOOL),
        ]);

        // Mô phỏng role được tạo từ catalog CŨ (thiếu 4 permission mới).
        $oldRole = Role::query()->create([
            'organization_id' => $organization->getKey(),
            'name' => 'Chủ tổ chức',
            'slug' => 'org-owner',
            'description' => 'Vai trò mặc định của tổ chức',
            'is_system' => true,
            'hierarchy_level' => 50,
        ]);

        $oldNames = array_values(array_diff(
            PermissionCatalog::expand(['*']),
            [
                'organization.subscription.request',
                'organization.teachers.manage',
                'organization.students.manage',
                'organization.teachers.assign',
            ]
        ));

        $oldRole->permissions()->sync(
            Permission::query()->whereIn('name', $oldNames)->pluck('id')->all()
        );

        $before = $oldRole->permissions()->count();

        // 53 quyền trong catalog nhưng 4 chưa có trong DB -> role thiếu 4 quyền.
        $this->assertSame(
            count(PermissionCatalog::expand(['*'])) - 4,
            $before
        );

        // Đồng bộ lại toàn bộ.
        $count = app(OrganizationRoleService::class)->resyncAll();

        $this->assertGreaterThanOrEqual(1, $count);

        $oldRole->refresh();

        $this->assertGreaterThan($before, $oldRole->permissions()->count());
        $this->assertSame(
            count(PermissionCatalog::expand(['*'])),
            $oldRole->permissions()->count()
        );
    }

    public function test_chu_to_chuc_dang_ky_co_du_quyen_va_menu_day_du(): void
    {
        // DB cũ — thiếu permission mới.
        $this->seedOutdatedPermissions();

        $plan = \App\Models\Plan::query()->create([
            'code' => 'trial',
            'name' => 'Dùng thử',
            'price' => 0,
            'duration_days' => 30,
            'is_active' => true,
        ]);

        $this->post(route('register.store'), [
            'organization_name' => 'Trường THPT Mới',
            'organization_type' => Organization::TYPE_SCHOOL,
            'contact_name' => 'Nguyễn Văn A',
            'contact_email' => 'contact@moi.test',
            'admin_name' => 'Hiệu trưởng',
            'admin_email' => 'owner@moi.test',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'plan_id' => $plan->getKey(),
            'terms' => '1',
        ])->assertRedirect(route('register.pending'));

        $owner = User::query()->where('email', 'owner@moi.test')->firstOrFail();

        // Đủ quyền ngay khi đăng ký.
        foreach ([
            'organization.students.manage',
            'organization.teachers.manage',
            'organization.teachers.assign',
            'organization.subscription.request',
        ] as $permission) {
            $this->assertTrue($owner->can($permission), "Thiếu quyền {$permission}");
        }

        // Menu hiển thị mục "Tài khoản" (gộp giáo viên + học sinh + tài khoản quản trị).
        $response = $this->actingAs($owner)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Tài khoản');
    }

    public function test_chu_to_chuc_dang_ky_gui_duoc_yeu_cau_thue_bao(): void
    {
        $this->seedOutdatedPermissions();

        $plan = \App\Models\Plan::query()->create([
            'code' => 'trial2',
            'name' => 'Dùng thử 2',
            'price' => 0,
            'duration_days' => 30,
            'is_active' => true,
        ]);

        $this->post(route('register.store'), [
            'organization_name' => 'Trường THPT Gói',
            'organization_type' => Organization::TYPE_SCHOOL,
            'contact_name' => 'Nguyễn Văn B',
            'contact_email' => 'contact@goi.test',
            'admin_name' => 'Hiệu trưởng B',
            'admin_email' => 'owner@goi.test',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'plan_id' => $plan->getKey(),
            'terms' => '1',
        ]);

        $owner = User::query()->where('email', 'owner@goi.test')->firstOrFail();

        // Tổ chức đã có yêu cầu pending từ lúc đăng ký.
        $this->assertDatabaseHas('subscriptions', [
            'organization_id' => $owner->organization_id,
            'status' => Subscription::STATUS_PENDING,
        ]);

        // Gửi yêu cầu thuê bao mới không bị chặn bởi middleware phân quyền.
        $this->actingAs($owner)
            ->post(route('organization.subscription.request'), ['plan_id' => $plan->getKey()])
            ->assertStatus(302)
            ->assertSessionHasErrors('plan_id');
    }
}
