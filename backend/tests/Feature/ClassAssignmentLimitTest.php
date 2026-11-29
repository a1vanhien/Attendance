<?php

namespace Tests\Feature;

use App\Models\ClassRoom;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Organization\ClassAssignmentPolicy;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kiểm tra giới hạn số lớp phụ trách cho mỗi giảng viên.
 *
 *  1. Mặc định: mỗi giảng viên chỉ phụ trách tối đa 1 lớp.
 *  2. Chủ tổ chức cấu hình được giới hạn trong "Cài đặt tổ chức" → "Cấu trúc".
 *  3. Giới hạn được áp dụng cả khi thêm/sửa giảng viên lẫn khi phân công lớp.
 */
class ClassAssignmentLimitTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $org;

    protected Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (PermissionCatalog::PERMISSIONS as $name => $meta) {
            Permission::firstOrCreate(['name' => $name], ['module' => $meta['module']]);
        }

        $this->org = Organization::create([
            'name' => 'Đại học X',
            'slug' => 'dai-hoc-x',
            'type' => 'university',
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'x@example.test',
        ]);

        // Khoa — thành viên BẮT BUỘC thuộc 1 khoa, lớp cũng thuộc khoa.
        $this->department = Department::query()->create([
            'organization_id' => $this->org->getKey(),
            'code' => 'KHOA-X',
            'name' => 'Khoa X',
            'type' => 'faculty',
            'sort_order' => 0,
        ]);
    }

    protected function owner(): User
    {
        $definition = PermissionCatalog::ORGANIZATION_ROLES['org-owner'];

        $role = Role::updateOrCreate(
            ['organization_id' => $this->org->getKey(), 'slug' => 'org-owner'],
            [
                'name' => $definition['name'],
                'is_system' => true,
                'hierarchy_level' => $definition['level'],
                'scope_level' => $definition['scope'],
                'member_kind' => $definition['kind'],
                'is_owner' => true,
            ]
        );

        $role->permissions()->sync(
            Permission::whereIn('name', PermissionCatalog::expand($definition['permissions']))->pluck('id')->all()
        );

        $user = User::factory()->create([
            'email' => 'owner@x.test',
            'organization_id' => $this->org->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    protected function classroom(string $code): ClassRoom
    {
        return ClassRoom::query()->create([
            'organization_id' => $this->org->getKey(),
            'department_id' => $this->department->getKey(),
            'code' => $code,
            'name' => 'Lớp '.$code,
            'status' => 'active',
        ]);
    }

    public function test_mac_dinh_giang_vien_chi_duoc_phu_trach_mot_lop(): void
    {
        $policy = app(ClassAssignmentPolicy::class);

        $this->assertSame(1, $policy->maxClassesPerTeacher($this->org));
        $this->assertNull($policy->validateCount($this->org, 1));
        $this->assertNotNull($policy->validateCount($this->org, 2));
    }

    public function test_chu_to_chuc_luoi_duoc_cai_dat_gioi_han_lop(): void
    {
        $owner = $this->owner();

        $response = $this->actingAs($owner)->put(route('organization.settings.class-limit'), [
            'max_classes_per_teacher' => 3,
        ]);

        $response->assertRedirect(route('organization.settings.index', ['tab' => 'structure']));

        $this->assertSame(3, app(ClassAssignmentPolicy::class)->maxClassesPerTeacher($this->org));
    }

    public function test_cai_dat_gioi_han_lop_chi_nhan_gia_tri_hop_le(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)
            ->put(route('organization.settings.class-limit'), ['max_classes_per_teacher' => 0])
            ->assertSessionHasErrors('max_classes_per_teacher');

        $this->actingAs($owner)
            ->put(route('organization.settings.class-limit'), ['max_classes_per_teacher' => 999])
            ->assertSessionHasErrors('max_classes_per_teacher');

        // Giá trị không hợp lệ không được ghi đè cấu hình cũ.
        $this->assertSame(1, app(ClassAssignmentPolicy::class)->maxClassesPerTeacher($this->org));
    }

    public function test_giang_vien_khong_duoc_phu_trach_qua_gioi_han(): void
    {
        $owner = $this->owner();
        $classA = $this->classroom('LOP-A');
        $classB = $this->classroom('LOP-B');

        $response = $this->actingAs($owner)->post(route('organization.members.store'), [
            'group' => 'teachers',
            'full_name' => 'Nguyễn Giảng Viên',
            'email' => 'gv@x.test',
            'dob' => '1988-04-12',
            'status' => 'active',
            'department_id' => $this->department->getKey(),
            'classes' => [$classA->code, $classB->code],
        ]);

        $response->assertSessionHasErrors('classes');

        $this->assertSame(0, OrganizationMember::query()->count());
    }

    public function test_giang_vien_duoc_phu_trach_theo_gioi_han_da_cai_dat(): void
    {
        $owner = $this->owner();
        $classA = $this->classroom('LOP-A');
        $classB = $this->classroom('LOP-B');

        $this->actingAs($owner)->put(route('organization.settings.class-limit'), [
            'max_classes_per_teacher' => 2,
        ]);

        $this->actingAs($owner)->post(route('organization.members.store'), [
            'group' => 'teachers',
            'full_name' => 'Nguyễn Giảng Viên',
            'email' => 'gv@x.test',
            'dob' => '1988-04-12',
            'status' => 'active',
            'department_id' => $this->department->getKey(),
            'classes' => [$classA->code, $classB->code],
        ])->assertSessionHasNoErrors();

        $member = OrganizationMember::query()->where('full_name', 'Nguyễn Giảng Viên')->firstOrFail();

        $this->assertSame(2, $member->teachingAssignments()->count());
    }

    public function test_sinh_vien_chi_duoc_thuoc_mot_lop(): void
    {
        $owner = $this->owner();
        $classA = $this->classroom('LOP-A');
        $classB = $this->classroom('LOP-B');

        $response = $this->actingAs($owner)->post(route('organization.members.store'), [
            'group' => 'students',
            'full_name' => 'Trần Sinh Viên',
            'email' => 'sv@x.test',
            'dob' => '2003-05-12',
            'status' => 'active',
            'department_id' => $this->department->getKey(),
            'classes' => [$classA->code, $classB->code],
        ]);

        $response->assertSessionHasErrors('classes');

        $this->assertSame(0, OrganizationMember::query()->count());
    }

    public function test_sinh_vien_thuoc_mot_lop_duoc_phep(): void
    {
        $owner = $this->owner();
        $classA = $this->classroom('LOP-A');

        $this->actingAs($owner)->post(route('organization.members.store'), [
            'group' => 'students',
            'full_name' => 'Trần Sinh Viên',
            'email' => 'sv@x.test',
            'dob' => '2003-05-12',
            'status' => 'active',
            'department_id' => $this->department->getKey(),
            'classes' => [$classA->code],
        ])->assertSessionHasNoErrors();

        $member = OrganizationMember::query()->where('full_name', 'Trần Sinh Viên')->firstOrFail();

        $this->assertSame(1, $member->classes()->count());
    }

    public function test_trang_cai_dat_hien_thi_o_gioi_han_lop(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)
            ->get(route('organization.settings.index', ['tab' => 'structure']))
            ->assertOk()
            ->assertSee('Số lớp được chủ nhiệm cho mỗi giảng viên');
    }

    public function test_bo_tick_lop_sinh_vien_duoc_luu(): void
    {
        $owner = $this->owner();
        $classA = $this->classroom('LOP-A');
        $classB = $this->classroom('LOP-B');

        $this->actingAs($owner)->post(route('organization.members.store'), [
            'group' => 'students',
            'full_name' => 'Trần Sinh Viên',
            'email' => 'sv@x.test',
            'dob' => '2003-05-12',
            'status' => 'active',
            'department_id' => $this->department->getKey(),
            'classes' => [$classA->code],
        ])->assertSessionHasNoErrors();

        $member = OrganizationMember::query()->where('full_name', 'Trần Sinh Viên')->firstOrFail();

        $this->assertSame(1, $member->classes()->count());

        // Đổi sang lớp khác → lớp cũ phải được GỠ (bỏ tick phải được lưu).
        $this->actingAs($owner)->put(route('organization.members.update', $member), [
            'group' => 'students',
            'full_name' => 'Trần Sinh Viên',
            'email' => 'sv@x.test',
            'dob' => '2003-05-12',
            'status' => 'active',
            'department_id' => $this->department->getKey(),
            'classes' => [$classB->code],
        ])->assertSessionHasNoErrors();

        $member->refresh();

        $this->assertSame(1, $member->classes()->count());
        $this->assertSame(
            (int) $classB->getKey(),
            (int) $member->classes()->first()->getKey(),
            'Lớp cũ phải được gỡ khi bỏ tick.',
        );
    }

    public function test_bo_tick_lop_phu_trach_giang_vien_duoc_luu(): void
    {
        $owner = $this->owner();
        $classA = $this->classroom('LOP-A');
        $classB = $this->classroom('LOP-B');

        $this->actingAs($owner)->put(route('organization.settings.class-limit'), [
            'max_classes_per_teacher' => 2,
        ]);

        $this->actingAs($owner)->post(route('organization.members.store'), [
            'group' => 'teachers',
            'full_name' => 'Nguyễn Giảng Viên',
            'email' => 'gv@x.test',
            'dob' => '1988-04-12',
            'status' => 'active',
            'department_id' => $this->department->getKey(),
            'classes' => [$classA->code, $classB->code],
        ])->assertSessionHasNoErrors();

        $member = OrganizationMember::query()->where('full_name', 'Nguyễn Giảng Viên')->firstOrFail();

        $this->assertSame(2, $member->teachingAssignments()->count());

        // Bỏ tick 1 lớp → lớp đó phải được gỡ.
        $this->actingAs($owner)->put(route('organization.members.update', $member), [
            'group' => 'teachers',
            'full_name' => 'Nguyễn Giảng Viên',
            'email' => 'gv@x.test',
            'dob' => '1988-04-12',
            'status' => 'active',
            'department_id' => $this->department->getKey(),
            'classes' => [$classA->code],
        ])->assertSessionHasNoErrors();

        $member->refresh();

        $this->assertSame(1, $member->teachingAssignments()->count());
        $this->assertSame(
            (int) $classA->getKey(),
            (int) $member->teachingAssignments()->first()->class_id,
        );
    }

    public function test_bo_tick_toan_bo_lop_phu_trach_giang_vien_duoc_luu(): void
    {
        $owner = $this->owner();
        $classA = $this->classroom('LOP-A');

        $this->actingAs($owner)->post(route('organization.members.store'), [
            'group' => 'teachers',
            'full_name' => 'Nguyễn Giảng Viên',
            'email' => 'gv@x.test',
            'dob' => '1988-04-12',
            'status' => 'active',
            'department_id' => $this->department->getKey(),
            'classes' => [$classA->code],
        ])->assertSessionHasNoErrors();

        $member = OrganizationMember::query()->where('full_name', 'Nguyễn Giảng Viên')->firstOrFail();

        $this->assertSame(1, $member->teachingAssignments()->count());

        // Bỏ tick TẤT CẢ lớp → phải gỡ hết lớp phụ trách.
        $this->actingAs($owner)->put(route('organization.members.update', $member), [
            'group' => 'teachers',
            'full_name' => 'Nguyễn Giảng Viên',
            'email' => 'gv@x.test',
            'dob' => '1988-04-12',
            'status' => 'active',
            'department_id' => $this->department->getKey(),
            'classes' => [],
        ])->assertSessionHasNoErrors();

        $member->refresh();

        $this->assertSame(0, $member->teachingAssignments()->count());
        $this->assertSame(0, $member->classes()->count());
    }

    public function test_sua_sinh_vien_khong_bi_doi_thanh_giang_vien(): void    {
        $owner = $this->owner();
        $classA = $this->classroom('LOP-A');

        $this->actingAs($owner)->post(route('organization.members.store'), [
            'group' => 'students',
            'full_name' => 'Trần Sinh Viên',
            'email' => 'sv@x.test',
            'dob' => '2003-05-12',
            'status' => 'active',
            'department_id' => $this->department->getKey(),
            'classes' => [$classA->code],
        ])->assertSessionHasNoErrors();

        $member = OrganizationMember::query()->where('full_name', 'Trần Sinh Viên')->firstOrFail();

        $studentRoleId = (int) $member->role_id;

        // Mở modal sửa mà KHÔNG có `group` → server vẫn phải giữ vai trò sinh viên.
        $response = $this->actingAs($owner)->get(route('organization.members.edit', $member));

        $response->assertRedirectContains('group=students');
        $response->assertRedirectContains('edit='.$member->getKey());

        // Submit form sửa mà KHÔNG có `group` → vẫn phải là sinh viên.
        $this->actingAs($owner)->put(route('organization.members.update', $member), [
            'full_name' => 'Trần Sinh Viên',
            'email' => 'sv@x.test',
            'dob' => '2003-05-12',
            'status' => 'active',
            'department_id' => $this->department->getKey(),
            'classes' => [$classA->code],
        ])->assertSessionHasNoErrors();

        $member->refresh();

        $this->assertSame($studentRoleId, (int) $member->role_id, 'Vai trò sinh viên không được đổi.');
        $this->assertTrue($member->isStudent());
    }

    public function test_mo_modal_sua_ho_so_sinh_vien_dung_tab(): void
    {
        $owner = $this->owner();
        $classA = $this->classroom('LOP-A');

        $this->actingAs($owner)->post(route('organization.members.store'), [
            'group' => 'students',
            'full_name' => 'Trần Sinh Viên',
            'email' => 'sv@x.test',
            'dob' => '2003-05-12',
            'status' => 'active',
            'department_id' => $this->department->getKey(),
            'classes' => [$classA->code],
        ])->assertSessionHasNoErrors();

        $member = OrganizationMember::query()->where('full_name', 'Trần Sinh Viên')->firstOrFail();

        // Mở thẳng URL tab "Giảng viên" nhưng edit sinh viên → phải chuyển về tab Sinh viên.
        $response = $this->actingAs($owner)
            ->get(route('organization.members.index', ['group' => 'teachers', 'edit' => $member->getKey()]));

        $response->assertRedirectContains('group=students');
        $response->assertRedirectContains('edit='.$member->getKey());
    }
}
