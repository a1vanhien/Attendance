<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Kiểm tra mô hình **5 vai trò cố định** của hệ thống.
 *
 *   1. `org-owner`  — Chủ tổ chức    (scope `organization`, kind `staff`,  owner)
 *   2. `org-admin`  — Quản trị viên  (scope `organization`, kind `staff`)
 *   3. `dept-head`  — Trưởng đơn vị  (scope `department`,   kind `teacher`)
 *   4. `instructor` — Giảng viên     (scope `class`,        kind `teacher`)
 *   5. `student`    — Sinh viên      (scope `self`,         kind `student`)
 *
 * Bất biến được kiểm tra ở đây:
 *
 *   - Mỗi tổ chức chỉ có đúng 5 vai trò — không tạo/sửa/xoá được.
 *   - Mỗi tài khoản / hồ sơ thành viên có **đúng 1** vai trò.
 *   - `organization_members.member_type` không còn tồn tại.
 *   - Bảng permission_user (quyền riêng cho tài khoản) đã bị gỡ.
 *   - Quản trị viên (org-admin) quản lý toàn trường nhưng KHÔNG quản lý
 *     được tài khoản quản trị (không có organization.accounts.manage).
 */
class FourRolesTest extends TestCase
{
    use InteractsWithRoles;
    use RefreshDatabase;

    protected Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();

        $this->org = Organization::create([
            'name' => 'Đại học Kiểm Thử',
            'slug' => 'dai-hoc-kiem-thu',
            'type' => 'university',
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'kt@example.test',
        ]);
    }

    /* -------------------------------------------------------------------
     | 1. Bộ 5 vai trò cố định
     * -------------------------------------------------------------------*/

    public function test_to_chuc_chi_co_dung_nam_vai_tro_chuan(): void
    {
        foreach (array_keys(PermissionCatalog::ORGANIZATION_ROLES) as $slug) {
            $this->makeRole($this->org, $slug);
        }

        $slugs = Role::query()
            ->where('organization_id', $this->org->getKey())
            ->orderBy('slug')
            ->pluck('slug')
            ->all();

        $this->assertSame(
            ['dept-head', 'instructor', 'org-admin', 'org-owner', 'student'],
            $slugs,
        );
    }

    public function test_moi_vai_tro_luu_dung_nhom_nguoi_va_pham_vi(): void
    {
        foreach (array_keys(PermissionCatalog::ORGANIZATION_ROLES) as $slug) {
            $role = $this->makeRole($this->org, $slug);

            $definition = PermissionCatalog::ORGANIZATION_ROLES[$slug];

            $this->assertSame($definition['kind'], $role->member_kind, "kind của {$slug}");
            $this->assertSame($definition['scope'], $role->scope_level, "scope của {$slug}");
            $this->assertSame($definition['level'], $role->hierarchy_level, "level của {$slug}");
            $this->assertSame((bool) $definition['owner'], (bool) $role->is_owner, "owner của {$slug}");
            $this->assertTrue($role->is_system, "{$slug} phải là vai trò hệ thống");
        }
    }

    public function test_chi_mot_vai_tro_la_chu_to_chuc(): void
    {
        foreach (array_keys(PermissionCatalog::ORGANIZATION_ROLES) as $slug) {
            $this->makeRole($this->org, $slug);
        }

        $owners = Role::query()
            ->where('organization_id', $this->org->getKey())
            ->where('is_owner', true)
            ->pluck('slug')
            ->all();

        $this->assertSame(['org-owner'], $owners);
    }

    public function test_khong_tao_duoc_vai_tro_tuy_chinh(): void
    {
        // Route quản lý vai trò đã bị gỡ hoàn toàn.
        foreach (['organization.roles.index', 'organization.roles.store'] as $routeName) {
            $this->assertFalse(
                \Illuminate\Support\Facades\Route::has($routeName),
                "Route [{$routeName}] phải được gỡ khỏi hệ thống.",
            );
        }
    }

    /* -------------------------------------------------------------------
     | 2. 1 tài khoản = 1 vai trò
     * -------------------------------------------------------------------*/

    public function test_moi_tai_khoan_chi_co_dung_mot_vai_tro(): void
    {
        $user = $this->makeUserWithRole($this->org, 'instructor');

        $this->assertSame(1, $user->roles()->count());
        $this->assertSame('instructor', $user->roles()->first()->slug);
    }

    public function test_moi_ho_so_thanh_vien_chi_co_dung_mot_vai_tro(): void
    {
        $member = $this->makeMember($this->org, 'SV-01', 'student');

        $this->assertSame(1, $member->roles()->count());
        $this->assertSame('student', $member->roles()->first()->slug);
        $this->assertSame(
            (int) $member->roles()->first()->getKey(),
            (int) $member->role_id,
        );
    }

    public function test_doi_vai_tro_thay_the_roi_khong_cong_don(): void
    {
        $member = $this->makeMember($this->org, 'GV-01', 'instructor');
        $owner = $this->makeUserWithRole($this->org, 'org-owner');

        $teacherRole = $this->makeRole($this->org, 'instructor');
        $studentRole = $this->makeRole($this->org, 'student');

        app(\App\Services\Organization\MemberService::class)->assignRole($member, $teacherRole);

        $this->assertSame(1, $member->fresh()->roles()->count());

        app(\App\Services\Organization\MemberService::class)->assignRole($member, $studentRole);

        $member->refresh();

        $this->assertSame(1, $member->roles()->count());
        $this->assertSame('student', $member->roles()->first()->slug);
        $this->assertSame((int) $member->role_id, (int) $studentRole->getKey());
    }

    /* -------------------------------------------------------------------
     | 3. `member_type` & `permission_user` đã bị gỡ
     * -------------------------------------------------------------------*/

    public function test_cot_member_type_khong_con_ton_tai(): void
    {
        $this->assertFalse(
            \Illuminate\Support\Facades\Schema::hasColumn('organization_members', 'member_type'),
        );
    }

    public function test_bang_permission_user_da_bi_go(): void
    {
        $this->assertFalse(
            \Illuminate\Support\Facades\Schema::hasTable('permission_user'),
        );
    }

    /* -------------------------------------------------------------------
     | 4. Quyền của từng vai trò
     * -------------------------------------------------------------------*/

    public function test_quyen_cua_tung_vai_tro_theo_catalog(): void
    {
        foreach (array_keys(PermissionCatalog::ORGANIZATION_ROLES) as $slug) {
            $role = $this->makeRole($this->org, $slug);

            $expected = PermissionCatalog::expand(PermissionCatalog::ORGANIZATION_ROLES[$slug]['permissions']);
            $actual = $role->permissions()->pluck('name')->sort()->values()->all();

            sort($expected);

            $this->assertSame($expected, $actual, "Ma trận quyền của {$slug}");
        }
    }

    public function test_quyet_dinh_cua_chu_to_chuc_bang_wildcard(): void
    {
        $owner = $this->makeUserWithRole($this->org, 'org-owner');

        $this->assertTrue($owner->can('organization.members.manage'));
        $this->assertTrue($owner->can('attendance.sessions.create'));
        $this->assertTrue($owner->can('reports.view.all'));
    }

    public function test_sinh_vien_chi_co_quyen_ca_nhan(): void
    {
        $student = $this->makeUserWithRole($this->org, 'student');

        $this->assertTrue($student->can('member.portal.access'));
        $this->assertTrue($student->can('reports.view.own'));
        $this->assertTrue($student->can('adjustment.request.create'));

        $this->assertFalse($student->can('organization.members.manage'));
        $this->assertFalse($student->can('attendance.sessions.create'));
        $this->assertFalse($student->can('reports.view.all'));
        $this->assertFalse($student->can('organization.settings.manage'));
    }

    public function test_giang_vien_quan_ly_duoc_sinh_vien_nhung_khong_quan_ly_giao_vien(): void
    {
        $instructor = $this->makeUserWithRole($this->org, 'instructor');

        $this->assertTrue($instructor->can('organization.students.manage'));
        $this->assertTrue($instructor->can('organization.teaching_courses.manage'));

        $this->assertFalse($instructor->can('organization.members.manage'));
        $this->assertFalse($instructor->can('organization.teachers.manage'));
        $this->assertFalse($instructor->can('organization.settings.manage'));
    }

    public function test_truong_don_vi_quan_ly_duoc(): void
    {
        $deptHead = $this->makeUserWithRole($this->org, 'dept-head');

        $this->assertTrue($deptHead->can('organization.members.manage'));
        $this->assertTrue($deptHead->can('organization.teachers.manage'));
        $this->assertTrue($deptHead->can('organization.students.manage'));
        $this->assertTrue($deptHead->can('reports.view.department'));

        // Trưởng đơn vị không có quyền nền tảng.
        $this->assertFalse($deptHead->can('platform.organizations.view'));
    }

    public function test_quan_tri_vien_quan_ly_toan_truong_nhung_khong_quan_ly_tai_khoan_quan_tri(): void
    {
        $admin = $this->makeUserWithRole($this->org, 'org-admin');

        // Quản lý toàn trường: giảng viên, sinh viên, các khoa.
        $this->assertTrue($admin->can('organization.members.manage'));
        $this->assertTrue($admin->can('organization.teachers.manage'));
        $this->assertTrue($admin->can('organization.students.manage'));
        $this->assertTrue($admin->can('organization.departments.manage'));
        $this->assertTrue($admin->can('reports.view.all'));

        // NHƯNG không quản lý được tài khoản quản trị — đó là độc quyền
        // của Chủ tổ chức.
        $this->assertFalse($admin->can('organization.accounts.manage'));
        $this->assertFalse($admin->can('organization.accounts.reset-password'));
    }

    public function test_chu_to_chuc_quan_ly_duoc_tai_khoan_quan_tri(): void
    {
        $owner = $this->makeUserWithRole($this->org, 'org-owner');

        $this->assertTrue($owner->can('organization.accounts.manage'));
        $this->assertTrue($owner->can('organization.accounts.reset-password'));
    }

    /* -------------------------------------------------------------------
     | 5. Không còn quyền riêng cho tài khoản
     * -------------------------------------------------------------------*/

    public function test_khong_co_quyen_rieng_cho_tai_khoan(): void
    {
        $user = $this->makeUserWithRole($this->org, 'student');

        // Tài khoản sinh viên không có quyền riêng nào ngoài vai trò.
        $this->assertEqualsCanonicalizing(
            $user->roles()->first()->permissions()->pluck('name')->all(),
            $user->permissionNames(),
        );
    }

    public function test_bang_user_roles_khong_co_trung(): void
    {
        $this->makeUserWithRole($this->org, 'instructor');
        $this->makeMember($this->org, 'SV-01', 'student');

        $dupeUsers = DB::table('user_roles')
            ->select('user_id')
            ->groupBy('user_id')
            ->havingRaw('count(*) > 1')
            ->count();

        $this->assertSame(0, $dupeUsers);
    }
}
