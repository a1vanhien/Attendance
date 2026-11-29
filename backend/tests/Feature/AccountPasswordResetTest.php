<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * Kiểm tra tính năng đặt lại mật khẩu tài khoản quản trị (GĐ9 — bổ sung).
 *
 *  1. Super Admin đặt lại mật khẩu cho tài khoản quản trị của tổ chức.
 *  2. Quản trị tổ chức đặt lại mật khẩu cho tài khoản quản trị trong tổ chức.
 *  3. Cô lập tenant: không đặt lại được mật khẩu tài khoản tổ chức khác.
 *  4. Sinh viên / học viên KHÔNG thuộc phạm vi (dùng luồng tự phục vụ).
 *  5. Sau khi đặt lại, tài khoản buộc phải đổi mật khẩu khi đăng nhập.
 */
class AccountPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $orgA;

    protected Organization $orgB;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (PermissionCatalog::PERMISSIONS as $name => $meta) {
            Permission::firstOrCreate(['name' => $name], ['module' => $meta['module']]);
        }

        $this->orgA = Organization::create([
            'name' => 'Đại học A',
            'slug' => 'dai-hoc-a',
            'type' => 'university',
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'a@example.test',
        ]);

        $this->orgB = Organization::create([
            'name' => 'Đại học B',
            'slug' => 'dai-hoc-b',
            'type' => 'university',
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'b@example.test',
        ]);
    }

    /**
     * Tạo user với vai trò chuẩn trong tổ chức.
     */
    protected function userWithRole(Organization $organization, string $roleSlug): User
    {
        $definition = PermissionCatalog::ORGANIZATION_ROLES[$roleSlug];

        $role = Role::updateOrCreate(
            [
                'organization_id' => $organization->getKey(),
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

        $user = User::factory()->create([
            'email' => $roleSlug.'@'.str_replace('-', '', $organization->slug).'.test',
            'organization_id' => $organization->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    /**
     * Tạo tài khoản quản trị (có hồ sơ thành viên kiểu không phải sinh viên).
     *
     * @param  string  $roleSlug  Slug vai trò: `org-owner` | `dept-head` | `instructor`
     */
    protected function adminAccount(Organization $organization, string $email, string $roleSlug = 'instructor'): User
    {
        $user = User::factory()->create([
            'email' => $email,
            'organization_id' => $organization->getKey(),
        ]);

        $definition = PermissionCatalog::ORGANIZATION_ROLES[$roleSlug];

        $role = Role::query()->firstOrCreate(
            [
                'organization_id' => $organization->getKey(),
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

        OrganizationMember::create([
            'organization_id' => $organization->getKey(),
            'user_id' => $user->getKey(),
            'role_id' => $role->getKey(),
            'member_code' => 'ADM-'.strtoupper(substr(md5($email), 0, 6)),
            'full_name' => $user->name,
            'status' => 'active',
        ]);

        // Gắn vai trò cho tài khoản — tài khoản quản trị được nhận diện
        // qua quan hệ `roles` (không phải qua hồ sơ thành viên).
        $user->roles()->syncWithoutDetaching([$role->getKey()], ['granted_at' => now()]);

        return $user->fresh();
    }

    protected function superAdmin(): User
    {
        return User::factory()->create([
            'email' => 'superadmin@example.test',
            'is_platform_admin' => true,
            'organization_id' => null,
        ]);
    }

    // ---------------------------------------------------------------------
    // Super Admin đặt lại mật khẩu tài khoản quản trị của tổ chức
    // ---------------------------------------------------------------------

    public function test_super_admin_gui_link_dat_lai_mat_khau_cho_quan_tri_to_chuc(): void
    {
        NotificationFacade::fake();
        Password::shouldReceive('sendResetLink')->once()->andReturn(Password::RESET_LINK_SENT);

        $account = $this->adminAccount($this->orgA, 'owner@dai-hoc-a.test', 'org-owner');

        $this->actingAs($this->superAdmin())
            ->post('/platform/organizations/'.$this->orgA->getKey().'/accounts/'.$account->getKey().'/reset-link')
            ->assertRedirect();

        // Thông báo được ghi vào hộp thư của người dùng.
        $this->assertDatabaseHas('notifications', [
            'user_id' => $account->getKey(),
            'organization_id' => $this->orgA->getKey(),
            'type' => 'account.password.reset',
        ]);
    }

    public function test_super_admin_dat_lai_mat_khau_truc_tiep_cho_quan_tri_to_chuc(): void
    {
        NotificationFacade::fake();

        $account = $this->adminAccount($this->orgA, 'owner@dai-hoc-a.test', 'org-owner');
        $oldHash = $account->password;

        $this->actingAs($this->superAdmin())
            ->post('/platform/organizations/'.$this->orgA->getKey().'/accounts/'.$account->getKey().'/reset-password', [
                'password' => 'Matkhau@2026',
                'password_confirmation' => 'Matkhau@2026',
            ])
            ->assertRedirect();

        $account->refresh();

        $this->assertNotSame($oldHash, $account->password);
        $this->assertTrue(Hash::check('Matkhau@2026', $account->password));
        $this->assertTrue((bool) $account->must_change_password);
    }

    public function test_super_admin_ghi_nhat_hoat_dong_khi_dat_lai_mat_khau(): void
    {
        NotificationFacade::fake();

        $account = $this->adminAccount($this->orgA, 'owner@dai-hoc-a.test', 'org-owner');

        $this->actingAs($this->superAdmin())
            ->post('/platform/organizations/'.$this->orgA->getKey().'/accounts/'.$account->getKey().'/reset-password', [
                'password' => 'Matkhau@2026',
                'password_confirmation' => 'Matkhau@2026',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('activity_logs', [
            'organization_id' => $this->orgA->getKey(),
            'action' => 'organization.account.reset-password',
        ]);
    }

    public function test_super_admin_khong_dat_lai_duoc_mat_khau_tai_khoan_to_chuc_khac(): void
    {
        NotificationFacade::fake();

        $foreignAccount = $this->adminAccount($this->orgB, 'owner@dai-hoc-b.test', 'org-owner');

        $this->actingAs($this->superAdmin())
            ->post('/platform/organizations/'.$this->orgA->getKey().'/accounts/'.$foreignAccount->getKey().'/reset-password', [
                'password' => 'Matkhau@2026',
                'password_confirmation' => 'Matkhau@2026',
            ])
            ->assertNotFound();
    }

    // ---------------------------------------------------------------------
    // Quản trị tổ chức đặt lại mật khẩu
    // ---------------------------------------------------------------------

    public function test_quan_tri_to_chuc_gui_link_dat_lai_mat_khau(): void
    {
        NotificationFacade::fake();
        Password::shouldReceive('sendResetLink')->once()->andReturn(Password::RESET_LINK_SENT);

        $owner = $this->userWithRole($this->orgA, 'org-owner');
        $admin = $this->adminAccount($this->orgA, 'quantri@dai-hoc-a.test', 'org-admin');

        $this->actingAs($owner)
            ->post('/organization/members/'.$admin->getKey().'/reset-link')
            ->assertRedirect();

        $this->assertDatabaseHas('notifications', [
            'user_id' => $admin->getKey(),
            'organization_id' => $this->orgA->getKey(),
            'type' => 'account.password.reset',
        ]);
    }

    public function test_quan_tri_to_chuc_xem_danh_sach_tai_khoan_quan_tri(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');
        $admin = $this->adminAccount($this->orgA, 'quantri@dai-hoc-a.test', 'org-admin');

        $response = $this->actingAs($owner)->get('/organization/members?group=accounts');

        $response->assertOk();
        $response->assertSee('quantri@dai-hoc-a.test');
    }

    public function test_tab_tai_khoan_quan_tri_chi_lien_khoan_tai_khoan_quan_tri_vien(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');
        $admin = $this->adminAccount($this->orgA, 'quantri@dai-hoc-a.test', 'org-admin');
        $lecturer = $this->adminAccount($this->orgA, 'gv-tab@dai-hoc-a.test', 'instructor');

        $response = $this->actingAs($owner)->get(route('organization.members.index', ['group' => 'accounts']));

        $response->assertOk();
        $response->assertSee('quantri@dai-hoc-a.test');

        // Giảng viên KHÔNG thuộc nhóm "tài khoản quản trị" — chỉ Quản trị viên mới là.
        $response->assertDontSee('gv-tab@dai-hoc-a.test');
    }

    public function test_tab_tai_khoan_quan_tri_tong_hop_vao_trang_tai_khoan(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');
        $admin = $this->adminAccount($this->orgA, 'quantri-tab@dai-hoc-a.test', 'org-admin');

        // Trang "Tài khoản" có 3 tab: Giáo viên / Học sinh / Tài khoản quản trị.
        $response = $this->actingAs($owner)->get(route('organization.members.index'));

        $response->assertOk()
            ->assertSee('Tài khoản')
            ->assertSee('Tài khoản quản trị');

        // Đã bỏ tab "Tất cả".
        $response->assertDontSee('group=all', false);

        // Tab tài khoản quản trị nằm trong cùng trang — không còn trang riêng.
        $response = $this->actingAs($owner)->get(route('organization.members.index', ['group' => 'accounts']));

        $response->assertOk()
            ->assertSee('quantri-tab@dai-hoc-a.test')
            ->assertSee('Tài khoản Quản trị viên')
            ->assertSee('Gửi link đặt lại mật khẩu');

        // Route cũ của trang "Tài khoản quản trị" không còn tồn tại.
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('organization.accounts.index'));
    }

    public function test_tab_tai_khoan_quan_tri_dung_chung_route_với_trang_tai_khoan(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        // Đường dẫn cũ /organization/accounts không còn tồn tại -> 404.
        $this->actingAs($owner)->get('/organization/accounts')->assertNotFound();
    }

    public function test_quan_tri_to_chuc_khong_dat_lai_duoc_mat_khau_tai_khoan_to_chuc_khac(): void
    {
        NotificationFacade::fake();

        $owner = $this->userWithRole($this->orgA, 'org-owner');
        $foreignAccount = $this->adminAccount($this->orgB, 'gv@dai-hoc-b.test', 'instructor');

        $this->actingAs($owner)
            ->post('/organization/members/'.$foreignAccount->getKey().'/reset-password-direct', [
                'password' => 'Matkhau@2026',
                'password_confirmation' => 'Matkhau@2026',
            ])
            ->assertNotFound();
    }

    public function test_giang_vien_khong_co_quyen_dat_lai_mat_khau(): void
    {
        NotificationFacade::fake();

        $instructor = $this->userWithRole($this->orgA, 'instructor');
        $target = $this->adminAccount($this->orgA, 'gv2@dai-hoc-a.test', 'instructor');

        $this->actingAs($instructor)
            ->get('/organization/members?group=accounts')
            ->assertOk()
            ->assertDontSee('Tài khoản quản trị');

        $this->actingAs($instructor)
            ->post('/organization/members/'.$target->getKey().'/reset-password-direct', [
                'password' => 'Matkhau@2026',
                'password_confirmation' => 'Matkhau@2026',
            ])
            ->assertForbidden();
    }

    // ---------------------------------------------------------------------
    // Sinh viên KHÔNG thuộc phạm vi
    // ---------------------------------------------------------------------

    public function test_sinh_vien_khong_duoc_dat_lai_mat_khau_boi_quan_tri(): void
    {
        NotificationFacade::fake();

        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $studentUser = User::factory()->create([
            'email' => 'sv@dai-hoc-a.test',
            'organization_id' => $this->orgA->getKey(),
        ]);

        OrganizationMember::create([
            'organization_id' => $this->orgA->getKey(),
            'user_id' => $studentUser->getKey(),
            'member_code' => 'SV-001',
            'full_name' => $studentUser->name,
            'status' => 'active',
        ]);

        $this->actingAs($owner)
            ->post('/organization/members/'.$studentUser->getKey().'/reset-password-direct', [
                'password' => 'Matkhau@2026',
                'password_confirmation' => 'Matkhau@2026',
            ])
            ->assertRedirect();

        // Mật khẩu KHÔNG bị thay đổi.
        $this->assertFalse(Hash::check('Matkhau@2026', $studentUser->fresh()->password));
    }

    public function test_danh_sach_tai_khoan_quan_tri_khong_chua_sinh_vien(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $studentUser = User::factory()->create([
            'email' => 'sv2@dai-hoc-a.test',
            'organization_id' => $this->orgA->getKey(),
        ]);

        OrganizationMember::create([
            'organization_id' => $this->orgA->getKey(),
            'user_id' => $studentUser->getKey(),
            'member_code' => 'SV-002',
            'full_name' => $studentUser->name,
            'status' => 'active',
        ]);

        $response = $this->actingAs($owner)->get('/organization/members?group=accounts');

        $response->assertOk();
        $response->assertDontSee('sv2@dai-hoc-a.test');
    }

    // ---------------------------------------------------------------------
    // Bắt buộc đổi mật khẩu sau khi bị đặt lại
    // ---------------------------------------------------------------------

    public function test_tai_khoan_bi_dat_lai_phai_doi_mat_khau_khi_dang_nhap(): void
    {
        $account = $this->adminAccount($this->orgA, 'gv3@dai-hoc-a.test', 'instructor');
        $account->forceFill([
            'password' => Hash::make('Matkhau@2026'),
            'must_change_password' => true,
        ])->save();

        // Đăng nhập -> bị chuyển hướng tới trang đổi mật khẩu.
        $response = $this->post('/login', [
            'email' => 'gv3@dai-hoc-a.test',
            'password' => 'Matkhau@2026',
        ]);

        $response->assertRedirect(route('password.change'));

        // Các trang khác cũng bị chặn.
        $this->actingAs($account->fresh())
            ->get('/dashboard')
            ->assertRedirect(route('password.change'));
    }

    public function test_nguoi_dung_doi_mat_khau_thanh_cong_duoc_tiep_tuc_dung_he_thong(): void
    {
        $account = $this->adminAccount($this->orgA, 'gv4@dai-hoc-a.test', 'instructor');
        $account->forceFill([
            'password' => Hash::make('Matkhau@2026'),
            'must_change_password' => true,
        ])->save();

        $this->actingAs($account->fresh())
            ->post('/change-password', [
                'current_password' => 'Matkhau@2026',
                'password' => 'MatkhauMoi@2026',
                'password_confirmation' => 'MatkhauMoi@2026',
            ])
            ->assertRedirect();

        $account->refresh();

        $this->assertFalse((bool) $account->must_change_password);
        $this->assertTrue(Hash::check('MatkhauMoi@2026', $account->password));
    }

    public function test_doi_mat_khau_sai_mat_khau_hien_tai_bi_tu_choi(): void
    {
        $account = $this->adminAccount($this->orgA, 'gv5@dai-hoc-a.test', 'instructor');
        $account->forceFill([
            'password' => Hash::make('Matkhau@2026'),
            'must_change_password' => true,
        ])->save();

        $this->actingAs($account->fresh())
            ->post('/change-password', [
                'current_password' => 'SaiMatkhau',
                'password' => 'MatkhauMoi@2026',
                'password_confirmation' => 'MatkhauMoi@2026',
            ])
            ->assertSessionHasErrors('current_password');
    }
}
