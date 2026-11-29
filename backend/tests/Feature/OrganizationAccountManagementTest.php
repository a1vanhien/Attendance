<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Kiểm tra quản lý TÀI KHOẢN QUẢN TRỊ VIÊN (`org-admin`).
 *
 * Quy tắc nghiệp vụ:
 *
 *   - Mỗi tổ chức có **đúng 1** tài khoản Chủ tổ chức (`org-owner`).
 *   - CHỦ TỔ CHỨC là người duy nhất thêm / sửa / xoá tài khoản Quản trị viên.
 *   - QUẢN TRỊ VIÊN quản lý TOÀN TRƯỜNG (giảng viên, sinh viên, các khoa)
 *     nhưng KHÔNG quản lý được tài khoản quản trị.
 *   - TRƯỞNG KHOA chỉ quản lý sinh viên / giảng viên trong khoa phụ trách.
 *   - Không còn tab "Tất cả" trong giao diện.
 */
class OrganizationAccountManagementTest extends TestCase
{
    use InteractsWithRoles;
    use RefreshDatabase;

    protected Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();

        $this->org = Organization::create([
            'name' => 'Trường Kiểm Thử',
            'slug' => 'truong-kiem-thu',
            'type' => 'school',
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'kt@example.test',
        ]);
    }

    /* -------------------------------------------------------------------
     | 1. Chủ tổ chức tạo được tài khoản Quản trị viên
     * -------------------------------------------------------------------*/

    public function test_chu_to_chuc_tao_duoc_tai_khoan_quan_tri_vien(): void
    {
        $owner = $this->makeUserWithRole($this->org, 'org-owner');

        $response = $this->actingAs($owner)
            ->post(route('organization.members.accounts.store'), [
                'name' => 'Nguyễn Quản Trị',
                'email' => 'quantri@example.test',
                'password' => 'matkhau123',
                'role' => 'org-admin',
            ]);

        $response->assertRedirect(route('organization.members.index', ['group' => 'accounts']));

        $this->assertDatabaseHas('users', [
            'email' => 'quantri@example.test',
            'organization_id' => $this->org->getKey(),
        ]);

        $created = User::query()->where('email', 'quantri@example.test')->firstOrFail();

        // Đúng 1 vai trò — `org-admin`.
        $this->assertSame(1, $created->roles()->count());
        $this->assertSame('org-admin', $created->roles()->first()->slug);

        // Tài khoản quản trị là User-only — KHÔNG có hồ sơ thành viên.
        $this->assertNull($created->member);
        $this->assertDatabaseMissing('organization_members', [
            'user_id' => $created->getKey(),
        ]);
    }

    public function test_vai_tro_tai_khoan_quan_tri_co_dinh_ke_client_gui_vai_tro_khac(): void
    {
        $owner = $this->makeUserWithRole($this->org, 'org-owner');

        $this->actingAs($owner)
            ->post(route('organization.members.accounts.store'), [
                'name' => 'Nguyễn Quản Trị',
                'email' => 'quantri@example.test',
                // Client cố gán vai trò khác — server bỏ qua, luôn là `org-admin`.
                'role' => 'org-owner',
            ])
            ->assertRedirect();

        $created = User::query()->where('email', 'quantri@example.test')->firstOrFail();

        $this->assertSame('org-admin', $created->roles()->first()->slug);
    }

    /* -------------------------------------------------------------------
     | 2. Quản trị viên KHÔNG quản lý được tài khoản quản trị
     * -------------------------------------------------------------------*/

    public function test_quan_tri_vien_tao_tai_khoan_quan_tri_bi_tu_choi(): void
    {
        $admin = $this->makeUserWithRole($this->org, 'org-admin');

        $this->actingAs($admin)
            ->post(route('organization.members.accounts.store'), [
                'name' => 'Tài khoản lập',
                'email' => 'lap@example.test',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'lap@example.test']);
    }

    public function test_quan_tri_vien_khong_thay_tab_tai_khoan_quan_tri(): void
    {
        $admin = $this->makeUserWithRole($this->org, 'org-admin');

        $response = $this->actingAs($admin)
            ->get(route('organization.members.index', ['group' => 'accounts']));

        $response->assertOk();

        // Tab "Tài khoản quản trị" không hiện với Quản trị viên.
        $response->assertDontSee('Tài khoản quản trị');
    }

    public function test_quan_tri_vien_khong_sua_va_khong_xoa_duoc_tai_khoan_quan_tri(): void
    {
        $admin = $this->makeUserWithRole($this->org, 'org-admin');
        $target = $this->makeUserWithRole($this->org, 'org-admin');

        $this->actingAs($admin)
            ->put(route('organization.members.accounts.update', $target), [
                'name' => 'Đã đổi tên',
                'email' => $target->email,
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->delete(route('organization.members.accounts.destroy', $target))
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $target->getKey()]);
    }

    public function test_quan_tri_vien_khong_dat_lai_mat_khau_duoc_tai_khoan_quan_tri(): void
    {
        $admin = $this->makeUserWithRole($this->org, 'org-admin');
        $target = $this->makeUserWithRole($this->org, 'org-admin');

        $this->actingAs($admin)
            ->post(route('organization.members.reset-link', $target))
            ->assertForbidden();
    }

    /* -------------------------------------------------------------------
     | 3. Chủ tổ chức sửa / xoá được tài khoản Quản trị viên
     * -------------------------------------------------------------------*/

    public function test_chu_to_chuc_sua_duoc_tai_khoan_quan_tri(): void
    {
        $owner = $this->makeUserWithRole($this->org, 'org-owner');
        $target = $this->makeUserWithRole($this->org, 'org-admin');

        $this->actingAs($owner)
            ->put(route('organization.members.accounts.update', $target), [
                'name' => 'Tên Mới',
                'email' => 'moi@example.test',
            ])
            ->assertRedirect(route('organization.members.index', ['group' => 'accounts']));

        $this->assertDatabaseHas('users', [
            'id' => $target->getKey(),
            'name' => 'Tên Mới',
            'email' => 'moi@example.test',
        ]);
    }

    public function test_chu_to_chuc_xoa_duoc_tai_khoan_quan_tri(): void
    {
        $owner = $this->makeUserWithRole($this->org, 'org-owner');
        $target = $this->makeUserWithRole($this->org, 'org-admin');

        $this->actingAs($owner)
            ->delete(route('organization.members.accounts.destroy', $target))
            ->assertRedirect(route('organization.members.index', ['group' => 'accounts']));

        $this->assertDatabaseMissing('users', ['id' => $target->getKey()]);
    }

    public function test_khong_xoa_duoc_tai_khoan_chu_to_chuc(): void
    {
        $owner = $this->makeUserWithRole($this->org, 'org-owner');

        $this->actingAs($owner)
            ->delete(route('organization.members.accounts.destroy', $owner))
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $owner->getKey()]);
    }

    public function test_khong_xoa_duoc_tai_khoan_dang_dang_nhap(): void
    {
        $owner = $this->makeUserWithRole($this->org, 'org-owner');
        $other = $this->makeUserWithRole($this->org, 'org-admin');

        // Đăng nhập bằng tài khoản `other` nhưng có quyền owner để thử xoá chính mình.
        $other->roles()->syncWithoutDetaching([
            $this->makeRole($this->org, 'org-owner')->getKey() => ['granted_at' => now()],
        ]);

        $this->actingAs($other)
            ->delete(route('organization.members.accounts.destroy', $other))
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $other->getKey()]);
    }

    /* -------------------------------------------------------------------
     | 4. Phạm vi dữ liệu: toàn trường vs khoa phụ trách
     * -------------------------------------------------------------------*/

    public function test_quan_tri_vien_thay_toan_bo_giang_vien_sinh_vien(): void
    {
        $admin = $this->makeUserWithRole($this->org, 'org-admin');

        // 2 khoa khác nhau.
        $deptA = \App\Models\Department::create([
            'organization_id' => $this->org->getKey(),
            'name' => 'Khoa A',
            'code' => 'KA',
        ]);

        $deptB = \App\Models\Department::create([
            'organization_id' => $this->org->getKey(),
            'name' => 'Khoa B',
            'code' => 'KB',
        ]);

        $this->makeMember($this->org, 'GV-A1', 'instructor', 'Giáo viên A', [
            'department_id' => $deptA->getKey(),
        ]);
        $this->makeMember($this->org, 'GV-B1', 'instructor', 'Giáo viên B', [
            'department_id' => $deptB->getKey(),
        ]);

        $response = $this->actingAs($admin)
            ->get(route('organization.members.index', ['group' => 'teachers']));

        $response->assertOk();
        $response->assertSee('Giáo viên A');
        $response->assertSee('Giáo viên B');
    }

    public function test_truong_khoa_chi_thay_giang_vien_sinh_vien_trong_khoa_ho(): void
    {
        $deptA = \App\Models\Department::create([
            'organization_id' => $this->org->getKey(),
            'name' => 'Khoa A',
            'code' => 'KA',
        ]);

        $deptB = \App\Models\Department::create([
            'organization_id' => $this->org->getKey(),
            'name' => 'Khoa B',
            'code' => 'KB',
        ]);

        $head = $this->makeUserWithRole($this->org, 'dept-head');

        // Gắn trưởng khoa vào khoa A.
        $headMember = OrganizationMember::create([
            'organization_id' => $this->org->getKey(),
            'user_id' => $head->getKey(),
            'role_id' => $this->makeRole($this->org, 'dept-head')->getKey(),
            'member_code' => 'GD-A',
            'full_name' => 'Trưởng khoa A',
            'status' => 'active',
            'department_id' => $deptA->getKey(),
        ]);

        $headMember->roles()->syncWithoutDetaching([
            $this->makeRole($this->org, 'dept-head')->getKey() => ['granted_at' => now()],
        ]);

        $this->makeMember($this->org, 'GV-A1', 'instructor', 'Giáo viên A', [
            'department_id' => $deptA->getKey(),
        ]);
        $this->makeMember($this->org, 'GV-B1', 'instructor', 'Giáo viên B', [
            'department_id' => $deptB->getKey(),
        ]);

        $response = $this->actingAs($head)
            ->get(route('organization.members.index', ['group' => 'teachers']));

        $response->assertOk();
        $response->assertSee('Giáo viên A');
        $response->assertDontSee('Giáo viên B');
    }

    public function test_truong_khoa_khong_quan_ly_duoc_tai_khoan_quan_tri(): void
    {
        $head = $this->makeUserWithRole($this->org, 'dept-head');
        $target = $this->makeUserWithRole($this->org, 'org-admin');

        $this->actingAs($head)
            ->delete(route('organization.members.accounts.destroy', $target))
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $target->getKey()]);
    }

    /* -------------------------------------------------------------------
     | 5. Giao diện: không còn tab "Tất cả"
     * -------------------------------------------------------------------*/

    public function test_khong_con_tab_tat_ca_trong_giao_dien(): void
    {
        $owner = $this->makeUserWithRole($this->org, 'org-owner');

        $response = $this->actingAs($owner)
            ->get(route('organization.members.index'));

        $response->assertOk();

        // Không còn tab "Tất cả".
        $response->assertDontSee('group=all', false);
    }

    public function test_chu_to_chuc_thay_duoc_tab_tai_khoan_quan_tri(): void
    {
        $owner = $this->makeUserWithRole($this->org, 'org-owner');

        $response = $this->actingAs($owner)
            ->get(route('organization.members.index'));

        $response->assertOk();
        $response->assertSee('Tài khoản quản trị');
    }

    /* -------------------------------------------------------------------
     | 6. Bất biến: 1 tài khoản = 1 vai trò
     * -------------------------------------------------------------------*/

    public function test_moi_tai_khoan_quan_tri_chi_co_dung_mot_vai_tro(): void
    {
        $owner = $this->makeUserWithRole($this->org, 'org-owner');

        $this->actingAs($owner)
            ->post(route('organization.members.accounts.store'), [
                'name' => 'Nguyễn Quản Trị',
                'email' => 'quantri@example.test',
            ]);

        $created = User::query()->where('email', 'quantri@example.test')->firstOrFail();

        $this->assertSame(1, $created->roles()->count());
        $this->assertSame('org-admin', $created->roles()->first()->slug);
    }

    public function test_vai_tro_quan_tri_vien_duoc_cap_phat_cho_moi_to_chuc(): void
    {
        app(\App\Services\Rbac\OrganizationRoleService::class)
            ->ensureStandardRoles($this->org);

        $role = Role::query()
            ->where('organization_id', $this->org->getKey())
            ->where('slug', 'org-admin')
            ->first();

        $this->assertNotNull($role, 'Tổ chức phải có vai trò org-admin.');
        $this->assertSame(40, $role->hierarchy_level);
        $this->assertSame('organization', $role->scope_level);
        $this->assertSame('staff', $role->member_kind);
        $this->assertFalse((bool) $role->is_owner);
    }
}
