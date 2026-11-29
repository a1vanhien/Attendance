<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Hub "Cài đặt tổ chức" — kiểm tra các form trong từng tab hoạt động.
 */
class OrgSettingsHubTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (PermissionCatalog::PERMISSIONS as $name => $meta) {
            Permission::firstOrCreate(['name' => $name], ['module' => $meta['module']]);
        }

        $this->org = Organization::create([
            'name' => 'Trường THPT Hub',
            'slug' => 'truong-thpt-hub',
            'type' => Organization::TYPE_SCHOOL,
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'hub@example.test',
        ]);
    }

    protected function owner(): User
    {
        $definition = PermissionCatalog::ORGANIZATION_ROLES['org-owner'];

        $role = Role::updateOrCreate(
            [
                'organization_id' => $this->org->getKey(),
                'slug' => 'org-owner',
            ],
            [
                'name' => $definition['name'],
                'is_system' => true,
                'hierarchy_level' => $definition['level'],
                'scope_level' => $definition['scope'],
                'member_kind' => $definition['kind'],
                'is_owner' => $definition['owner'],
            ]
        );

        $role->permissions()->sync(
            Permission::whereIn('name', PermissionCatalog::expand($definition['permissions']))->pluck('id')->all()
        );

        $user = User::factory()->create([
            'email' => 'owner@hub.test',
            'organization_id' => $this->org->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    public function test_hub_hien_thi_tat_ca_cac_tab(): void
    {
        $user = $this->owner();

        foreach (['profile', 'branding', 'security', 'methods', 'structure'] as $tab) {
            $this->actingAs($user)
                ->get(route('organization.settings.index', ['tab' => $tab]))
                ->assertOk();
        }
    }

    public function test_form_ho_so_luu_duoc(): void
    {
        $user = $this->owner();

        $this->actingAs($user)
            ->put(route('organization.profile.update'), [
                'description' => 'Mô tả mới',
                'support_email' => 'new@example.test',
                'primary_color' => '#112233',
                'secondary_color' => '#445566',
            ])
            ->assertRedirect();

        $profile = $this->org->profile()->first();

        $this->assertSame('Mô tả mới', $profile->description);
        $this->assertSame('new@example.test', $profile->support_email);
        $this->assertSame('#112233', $profile->primary_color);
    }

    public function test_form_thuong_hieu_luu_duoc(): void
    {
        $user = $this->owner();

        $this->actingAs($user)
            ->put(route('organization.branding.update'), [
                'primary_color' => '#aabbcc',
                'secondary_color' => '#ddeeff',
                'notification_prefix' => '[Prefix]',
                'notification_suffix' => '[Suffix]',
            ])
            ->assertRedirect();

        $profile = $this->org->profile()->first();

        $this->assertSame('#aabbcc', $profile->primary_color);
        $this->assertSame('[Prefix]', $profile->settings_json['notification_prefix']);
    }

    public function test_form_bao_mat_luu_duoc(): void
    {
        $user = $this->owner();

        $this->actingAs($user)
            ->put(route('organization.security.update'), [
                'mfa_required' => '1',
                'ip_whitelist' => "203.0.113.10\n198.51.100.0/24",
                'max_login_sessions' => 4,
                'max_failed_logins' => 6,
                'lockout_minutes' => 30,
            ])
            ->assertRedirect();

        $org = $this->org->fresh();

        $this->assertTrue((bool) $org->mfa_required);
        $this->assertSame(['203.0.113.10', '198.51.100.0/24'], $org->ip_whitelist);
        $this->assertSame(4, (int) $org->max_login_sessions);
        $this->assertSame(6, (int) $org->max_failed_logins);
        $this->assertSame(30, (int) $org->lockout_minutes);
    }

    public function test_form_phuong_thuc_diem_danh_luu_duoc(): void
    {
        $user = $this->owner();

        $this->actingAs($user)
            ->put(route('organization.methods.update'), [
                'enabled' => ['qr', 'manual'],
                'default' => 'manual',
                'face_max_retries' => 3,
            ])
            ->assertRedirect();

        $qr = \App\Models\AttendanceMethod::query()
            ->where('organization_id', $this->org->getKey())
            ->where('method', 'qr')
            ->first();

        $manual = \App\Models\AttendanceMethod::query()
            ->where('organization_id', $this->org->getKey())
            ->where('method', 'manual')
            ->first();

        $face = \App\Models\AttendanceMethod::query()
            ->where('organization_id', $this->org->getKey())
            ->where('method', 'face')
            ->first();

        $this->assertTrue((bool) $qr->is_enabled);
        $this->assertFalse((bool) $qr->is_default);
        $this->assertTrue((bool) $manual->is_default);
        $this->assertFalse((bool) $face->is_enabled);
        $this->assertSame(3, (int) ($face->config_json['max_retries'] ?? 0));
    }

    /**
     * Khi submit từ hub, phải quay lại đúng tab (kèm `_return_to`).
     */
    public function test_submit_hoi_hoi_quay_lai_dung_tab(): void
    {
        $user = $this->owner();

        $cases = [
            ['organization.profile.update', ['description' => 'X'], 'profile'],
            ['organization.branding.update', ['primary_color' => '#123456'], 'branding'],
            ['organization.security.update', ['lockout_minutes' => 20], 'security'],
            ['organization.methods.update', ['enabled' => ['qr']], 'methods'],
        ];

        foreach ($cases as [$route, $payload, $tab]) {
            $response = $this->actingAs($user)
                ->put(route($route), array_merge($payload, [
                    '_return_to' => route('organization.settings.index', ['tab' => $tab]),
                ]));

            $response->assertRedirect(route('organization.settings.index', ['tab' => $tab]));
        }
    }

    /**
     * Không có `_return_to` → quay về trang cũ (giữ hành vi lịch sử).
     */
    public function test_submit_khoi_hub_quay_ve_trang_cu(): void
    {
        $user = $this->owner();

        $this->actingAs($user)
            ->put(route('organization.profile.update'), ['description' => 'X'])
            ->assertRedirect(route('organization.profile.edit'));

        $this->actingAs($user)
            ->put(route('organization.security.update'), ['lockout_minutes' => 20])
            ->assertRedirect(route('organization.security.edit'));
    }

    /**
     * `_return_to` bên ngoài ứng dụng bị từ chối (chống open redirect).
     */
    public function test_return_to_ben_ngoai_bi_tu_choi(): void
    {
        $user = $this->owner();

        $this->actingAs($user)
            ->put(route('organization.profile.update'), [
                'description' => 'X',
                '_return_to' => 'https://evil.example.com',
            ])
            ->assertRedirect(route('organization.profile.edit'));
    }

    /**
     * Tab "Cấu trúc": thêm / sửa / xoá đơn vị ngay trong hub.
     */
    public function test_tab_cau_truc_quan_ly_don_vi(): void
    {
        $user = $this->owner();
        $type = Department::types($this->org->vertical())[0];

        // Tạo đơn vị từ tab Cấu trúc (kèm `_return_to`).
        $this->actingAs($user)
            ->post(route('organization.departments.store'), [
                'code' => 'KHCN',
                'name' => 'Khoa Công nghệ thông tin',
                'type' => $type,
                'sort_order' => 1,
                '_return_to' => route('organization.settings.index', ['tab' => 'structure']),
            ])
            ->assertRedirect(route('organization.settings.index', ['tab' => 'structure']));

        $department = Department::query()
            ->where('organization_id', $this->org->getKey())
            ->where('code', 'KHCN')
            ->first();

        $this->assertNotNull($department);

        // Sửa.
        $this->actingAs($user)
            ->put(route('organization.departments.update', $department), [
                'code' => 'KHCN',
                'name' => 'Khoa CNTT (đã đổi)',
                'type' => $type,
                '_return_to' => route('organization.settings.index', ['tab' => 'structure']),
            ])
            ->assertRedirect(route('organization.settings.index', ['tab' => 'structure']));

        $this->assertSame('Khoa CNTT (đã đổi)', $department->fresh()->name);

        // Xoá.
        $this->actingAs($user)
            ->delete(route('organization.departments.destroy', $department), [
                '_return_to' => route('organization.settings.index', ['tab' => 'structure']),
            ])
            ->assertRedirect(route('organization.settings.index', ['tab' => 'structure']));

        $this->assertNull(Department::query()->find($department->getKey()));
    }

    /**
     * Tab "Cấu trúc" hiển thị danh sách đơn vị.
     */
    public function test_tab_cau_truc_hien_thi_danh_sach(): void
    {
        $user = $this->owner();

        Department::create([
            'organization_id' => $this->org->getKey(),
            'code' => 'KHOA1',
            'name' => 'Khoa Một',
            'type' => Department::types($this->org->vertical())[0],
            'sort_order' => 0,
        ]);

        $this->actingAs($user)
            ->get(route('organization.settings.index', ['tab' => 'structure']))
            ->assertOk()
            ->assertSee('Khoa Một')
            ->assertSee('KHOA1');
    }
}
