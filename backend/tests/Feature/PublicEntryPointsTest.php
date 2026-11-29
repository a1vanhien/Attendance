<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kiểm tra các lối vào công khai của hệ thống:
 *
 *  1. Trang chủ `/` cho khách chưa đăng nhập.
 *  2. Trang đăng ký tổ chức `/register`.
 *  3. Trang đăng nhập riêng cho sinh viên `/member/login`.
 *  4. Định tuyến sau đăng nhập theo vai trò.
 */
class PublicEntryPointsTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (PermissionCatalog::PERMISSIONS as $name => $meta) {
            Permission::firstOrCreate(['name' => $name], ['module' => $meta['module']]);
        }

        $this->organization = Organization::create([
            'name' => 'Trường Kiểm Thử',
            'slug' => 'test-truong',
            'type' => 'university',
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'truong@example.test',
        ]);
    }

    /* ================================================================
     | 1. Trang chủ
     * ==============================================================*/

    public function test_trang_cha_hien_thi_voi_khach(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee('Điểm danh thông minh');
        $response->assertSee(route('register'), false);
        $response->assertSee(route('login.member'), false);
    }

    public function test_trang_cha_khong_ro_r_le_so_lieu_noi_bo(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertDontSee('Test Member');
        $response->assertDontSee('admin@smart-attendance.local');
    }

    public function test_nguoi_da_dang_nhap_bi_chuyen_huong_khoi_trang_cha(): void
    {
        $student = $this->studentUser();

        $this->actingAs($student)
            ->get(route('home'))
            ->assertRedirect(route('dashboard'));
    }

    /* ================================================================
     | 2. Đăng ký tổ chức
     * ==============================================================*/

    public function test_trang_dang_ky_to_chuc_mo(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk();
        $response->assertSee('Đăng ký tổ chức mới', false);
    }

    public function test_link_dang_ky_to_chuc_tren_trang_dang_nhap_hoat_dong(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertSee(route('register'), false);
    }

    public function test_dang_ky_to_chuc_tao_hong_ho_cho_duyet(): void
    {
        $plan = Plan::query()->create([
            'code' => 'trial',
            'name' => 'Dùng thử',
            'price' => 0,
            'currency' => 'VND',
            'billing_period' => 'monthly',
            'duration_days' => 30,
            'is_active' => true,
        ]);

        $response = $this->post(route('register.store'), [
            'organization_name' => 'Trường THPT Mới',
            'organization_type' => 'school',
            'contact_name' => 'Nguyễn Văn A',
            'contact_email' => 'contact@moi.test',
            'admin_name' => 'Chủ Trường',
            'admin_email' => 'owner@moi.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'plan_id' => $plan->getKey(),
            'terms' => '1',
        ]);

        $response->assertRedirect(route('register.pending'));

        $organization = Organization::query()->where('slug', 'truong-thpt-moi')->first();

        $this->assertNotNull($organization);
        $this->assertSame(Organization::STATUS_PENDING, $organization->status);
        $this->assertTrue($organization->isSchool());
        $this->assertDatabaseHas('users', ['email' => 'owner@moi.test']);

        // Yêu cầu thuê bao được tạo ở trạng thái chờ Super Admin duyệt.
        $this->assertDatabaseHas('subscriptions', [
            'organization_id' => $organization->getKey(),
            'plan_id' => $plan->getKey(),
            'status' => Subscription::STATUS_PENDING,
            'source' => Subscription::SOURCE_ORGANIZATION,
        ]);
    }

    /* ================================================================
     | 3. Trang đăng nhập sinh viên
     * ==============================================================*/

    public function test_trang_dang_nhap_sinh_vien_mo(): void
    {
        $response = $this->get(route('login.member'));

        $response->assertOk();
        $response->assertSee('Cổng thành viên');
        $response->assertSee(route('login.member.attempt'), false);
    }

    public function test_dang_nhap_thanh_cong_tai_trang_sinh_vien_duoc_dan_den_cong_thanh_vien(): void
    {
        $student = $this->studentUser();

        $response = $this->post(route('login.member.attempt'), [
            'email' => $student->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('member.portal.index'));
        $this->assertAuthenticatedAs($student);
    }

    public function test_dang_nhap_sinh_vien_sai_mat_khau_bi_tu_choi(): void
    {
        $student = $this->studentUser();

        $response = $this->post(route('login.member.attempt'), [
            'email' => $student->email,
            'password' => 'mat-khau-sai',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    /* ================================================================
     | 4. Định tuyến sau đăng nhập theo vai trò
     * ==============================================================*/

    public function test_sinh_vien_dang_nhap_thuong_bi_dan_den_cong_thanh_vien(): void
    {
        $student = $this->studentUser();

        $response = $this->post(route('login.attempt'), [
            'email' => $student->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('member.portal.index'));
    }

    public function test_quan_tri_vien_dang_nhap_thuong_bi_dan_den_dashboard(): void
    {
        $admin = $this->userWithRole('org-owner');

        $response = $this->post(route('login.attempt'), [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('dashboard'));
    }

    public function test_sinh_vien_khong_xem_duoc_thong_ke_quan_tri(): void
    {
        $student = $this->studentUser();

        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertRedirect(route('member.portal.index'));

        $this->actingAs($student)
            ->get(route('tenant.dashboard'))
            ->assertRedirect(route('member.portal.index'));
    }

    public function test_super_admin_dang_nhap_bi_dan_den_khu_vuc_nen_tang(): void
    {
        $admin = User::factory()->create([
            'email' => 'root@example.test',
            'is_platform_admin' => true,
        ]);

        $response = $this->post(route('login.attempt'), [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('platform.organizations.index'));
    }

    /* ================================================================
     | Helpers
     * ==============================================================*/

    protected function studentUser(): User
    {
        $user = User::factory()->create([
            'email' => 'sinh.vien@example.test',
            'organization_id' => $this->organization->getKey(),
        ]);

        $member = OrganizationMember::create([
            'organization_id' => $this->organization->getKey(),
            'user_id' => $user->getKey(),
            'member_code' => 'SV001',
            'full_name' => 'Nguyễn Văn Sinh',
            'status' => 'active',
        ]);

        $member->roles()->attach($this->roleFor('student')->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    protected function userWithRole(string $roleSlug): User
    {
        $user = User::factory()->create([
            'email' => $roleSlug.'@example.test',
            'organization_id' => $this->organization->getKey(),
        ]);

        $user->roles()->attach($this->roleFor($roleSlug)->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    protected function roleFor(string $roleSlug): Role
    {
        $existing = Role::query()
            ->where('organization_id', $this->organization->getKey())
            ->where('slug', $roleSlug)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $definition = PermissionCatalog::ORGANIZATION_ROLES[$roleSlug];

        $role = Role::updateOrCreate(
            [
                'organization_id' => $this->organization->getKey(),
                'slug' => $roleSlug,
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

        $names = PermissionCatalog::expand($definition['permissions']);
        $role->permissions()->sync(Permission::whereIn('name', $names)->pluck('id')->all());

        return $role;
    }
}
