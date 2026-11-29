<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kiểm tra ma trận phân quyền theo 4 vai trò cố định
 * (docs/authorization.md): `org-owner`, `dept-head`, `instructor`, `student`.
 */
class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::create([
            'name' => 'Tổ chức kiểm thử',
            'slug' => 'test-org',
            'type' => 'school',
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'test@example.test',
        ]);

        foreach (PermissionCatalog::PERMISSIONS as $name => $meta) {
            Permission::firstOrCreate(['name' => $name], ['module' => $meta['module']]);
        }
    }

    protected function userWithRole(string $roleSlug): User
    {
        $definition = PermissionCatalog::ORGANIZATION_ROLES[$roleSlug];

        $role = Role::query()->updateOrCreate(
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
        $role->permissions()->sync(
            Permission::whereIn('name', $names)->pluck('id')->all()
        );

        $user = User::factory()->create([
            'email' => $roleSlug.'.'.uniqid().'@example.test',
            'organization_id' => $this->organization->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    public function test_super_admin_bypass_mọi_quyền_ngoại_trừ_sinh_trắc_học(): void
    {
        $admin = User::factory()->create([
            'email' => 'root@example.test',
            'is_platform_admin' => true,
        ]);

        $this->assertTrue($admin->can('platform.organizations.view'));

        // Super Admin KHÔNG đọc được dữ liệu sinh trắc học của tổ chức.
        $this->assertFalse($admin->can('biometric.data.export'));
    }

    public function test_owner_có_toàn_bộ_quyền_của_tổ_chức(): void
    {
        $owner = $this->userWithRole('org-owner');

        $this->assertTrue($owner->can('attendance.records.export'));
        $this->assertTrue($owner->can('biometric.data.export'));
        $this->assertTrue($owner->can('organization.members.manage'));
        $this->assertFalse($owner->can('platform.organizations.view'));
    }

    public function test_instructor_không_có_quyền_quản_lý_tổ_chức(): void
    {
        $instructor = $this->userWithRole('instructor');

        $this->assertTrue($instructor->can('attendance.sessions.create'));
        $this->assertTrue($instructor->can('attendance.manual.mark'));
        $this->assertFalse($instructor->can('organization.members.manage'));
        $this->assertFalse($instructor->can('biometric.data.export'));
    }

    public function test_student_chỉ_có_quyền_cổng_thành_viên(): void
    {
        $student = $this->userWithRole('student');

        $this->assertTrue($student->can('member.portal.access'));
        $this->assertTrue($student->can('biometric.face.enroll'));
        $this->assertTrue($student->can('adjustment.request.create'));
        $this->assertFalse($student->can('attendance.sessions.create'));
        $this->assertFalse($student->can('reports.view.department'));
    }

    public function test_truong_don_vi_khong_xuat_dữ_liệu_sinh_trac_hoc(): void
    {
        $head = $this->userWithRole('dept-head');

        $this->assertTrue($head->can('organization.members.manage'));
        $this->assertFalse($head->can('biometric.data.export'));
    }

    /* ================================================================
     | Ma trận quyền mô hình trường học
     |   teachers.manage / students.manage / teachers.assign
     * ================================================================*/

    public function test_quan_tri_va_chu_to_chuc_quan_ly_duoc_giao_vien_va_hoc_sinh(): void
    {
        foreach (['org-owner', 'dept-head'] as $roleSlug) {
            $user = $this->userWithRole($roleSlug);

            $this->assertTrue($user->can('organization.teachers.manage'), $roleSlug);
            $this->assertTrue($user->can('organization.students.manage'), $roleSlug);
            $this->assertTrue($user->can('organization.teachers.assign'), $roleSlug);
        }
    }

    public function test_giao_vien_quan_ly_hoc_sinh_nhung_khong_quan_ly_giao_vien(): void
    {
        $instructor = $this->userWithRole('instructor');

        $this->assertTrue($instructor->can('organization.students.manage'));
        $this->assertFalse($instructor->can('organization.teachers.manage'));
        $this->assertFalse($instructor->can('organization.teachers.assign'));
    }

    public function test_vai_tro_khong_quan_ly_gi_khong_co_quyen_quan_ly_gi(): void
    {
        foreach (['student'] as $roleSlug) {
            $user = $this->userWithRole($roleSlug);

            $this->assertFalse($user->can('organization.teachers.manage'), $roleSlug);
            $this->assertFalse($user->can('organization.students.manage'), $roleSlug);
            $this->assertFalse($user->can('organization.teachers.assign'), $roleSlug);
        }
    }

    public function test_chi_quan_tri_duoc_duyet_moi_yeu_cau_dieu_chinh(): void
    {
        $this->assertTrue($this->userWithRole('dept-head')->can('adjustment.request.view-all'));
        $this->assertTrue($this->userWithRole('org-owner')->can('adjustment.request.view-all'));

        // Giáo viên chỉ duyệt được yêu cầu của lớp mình phụ trách.
        $this->assertFalse($this->userWithRole('instructor')->can('adjustment.request.view-all'));
        $this->assertTrue($this->userWithRole('instructor')->can('adjustment.request.review'));
    }
}
