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
 * Kiểm tra giới hạn số giảng viên chủ nhiệm / phụ trách cho MỘT LỚP.
 *
 *  1. Mặc định: mỗi lớp chỉ có tối đa 1 giảng viên chủ nhiệm.
 *  2. Chủ tổ chức cấu hình được trong "Cài đặt tổ chức" → "Cấu trúc".
 *  3. Khi lớp đã đủ giảng viên → không phân công thêm được nữa.
 *  4. Giảng viên có thể bị GỠ khỏi lớp (xóa trong danh sách lớp).
 */
class ClassTeacherLimitTest extends TestCase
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
            'name' => 'Đại học Y',
            'slug' => 'dai-hoc-y',
            'type' => 'university',
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'y@example.test',
        ]);

        $this->department = Department::query()->create([
            'organization_id' => $this->org->getKey(),
            'code' => 'KHOA-Y',
            'name' => 'Khoa Y',
            'type' => 'faculty',
            'sort_order' => 0,
        ]);
    }

    protected ?User $owner = null;

    protected function owner(): User
    {
        if ($this->owner !== null) {
            return $this->owner;
        }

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
            'email' => 'owner@y.test',
            'organization_id' => $this->org->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $this->owner = $user->fresh();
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

    protected function teacher(string $name, string $email): OrganizationMember
    {
        $this->actingAs($this->owner())->post(route('organization.members.store'), [
            'group' => 'teachers',
            'full_name' => $name,
            'email' => $email,
            'dob' => '1988-04-12',
            'status' => 'active',
            'department_id' => $this->department->getKey(),
        ])->assertSessionHasNoErrors();

        return OrganizationMember::query()->where('email', $email)->firstOrFail();
    }

    public function test_mac_dinh_mot_lop_chi_co_mot_giang_vien(): void
    {
        $policy = app(ClassAssignmentPolicy::class);

        $this->assertSame(1, $policy->maxTeachersPerClass($this->org));
        $this->assertNull($policy->validateClassTeacherCount($this->org, 1));
        $this->assertNotNull($policy->validateClassTeacherCount($this->org, 2));
    }

    public function test_chu_to_chuc_luoi_duoc_cai_dat_so_giang_vien_moi_lop(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->put(route('organization.settings.teacher-limit'), [
            'max_teachers_per_class' => 3,
        ])->assertRedirect(route('organization.settings.index', ['tab' => 'structure']));

        $this->assertSame(3, app(ClassAssignmentPolicy::class)->maxTeachersPerClass($this->org));
    }

    public function test_cai_dat_so_giang_vien_moi_lop_chi_nhan_gia_tri_hop_le(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)
            ->put(route('organization.settings.teacher-limit'), ['max_teachers_per_class' => 0])
            ->assertSessionHasErrors('max_teachers_per_class');

        $this->actingAs($owner)
            ->put(route('organization.settings.teacher-limit'), ['max_teachers_per_class' => 999])
            ->assertSessionHasErrors('max_teachers_per_class');

        $this->assertSame(1, app(ClassAssignmentPolicy::class)->maxTeachersPerClass($this->org));
    }

    public function test_trang_cai_dat_hien_thi_o_gioi_han_giang_vien_moi_lop(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)
            ->get(route('organization.settings.index', ['tab' => 'structure']))
            ->assertOk()
            ->assertSee('đồng chủ nhiệm cho mỗi lớp');
    }

    public function test_lop_chi_duoc_co_nhieu_giang_vien_khi_da_cau_hinh(): void
    {
        $owner = $this->owner();
        $classroom = $this->classroom('LOP-A');

        $teacherA = $this->teacher('Nguyễn An', 'a@y.test');
        $teacherB = $this->teacher('Nguyễn Bê', 'b@y.test');

        // Mặc định (1 GV/lớp) → GV thứ 2 bị chặn.
        $this->actingAs($owner)->postJson(
            route('organization.classes.teachers.assign', $classroom),
            ['member_id' => $teacherA->getKey()],
        )->assertOk();

        $this->actingAs($owner)->postJson(
            route('organization.classes.teachers.assign', $classroom),
            ['member_id' => $teacherB->getKey()],
        )->assertStatus(422);

        // Cấu hình 2 GV/lớp → GV thứ 2 được phép.
        $this->actingAs($owner)->put(route('organization.settings.teacher-limit'), [
            'max_teachers_per_class' => 2,
        ]);

        $this->actingAs($owner)->postJson(
            route('organization.classes.teachers.assign', $classroom),
            ['member_id' => $teacherB->getKey()],
        )->assertOk();

        $this->assertSame(2, $classroom->teachingAssignments()->count());
    }

    public function test_du_lieu_phan_hoi_cho_biet_lop_da_du_giang_vien(): void
    {
        $owner = $this->owner();
        $classroom = $this->classroom('LOP-A');
        $teacher = $this->teacher('Nguyễn An', 'a@y.test');

        $this->actingAs($owner)->postJson(
            route('organization.classes.teachers.assign', $classroom),
            ['member_id' => $teacher->getKey()],
        )->assertOk();

        $response = $this->actingAs($owner)->getJson(
            route('organization.classes.members.data', $classroom)
        )->assertOk();

        $this->assertSame(1, (int) $response->json('max_teachers_per_class'));
        $this->assertCount(1, $response->json('teachers'));
    }

    public function test_giang_vien_da_du_lop_khong_xuat_hien_trong_danh_sach_ung_vien(): void
    {
        $owner = $this->owner();
        $classA = $this->classroom('LOP-A');
        $classB = $this->classroom('LOP-B');

        $teacherA = $this->teacher('Nguyễn An', 'a@y.test');

        // Cho giảng viên này phụ trách 1 lớp, giới hạn = 1 → đã đủ.
        $this->actingAs($owner)->postJson(
            route('organization.classes.teachers.assign', $classA),
            ['member_id' => $teacherA->getKey()],
        )->assertOk();

        $response = $this->actingAs($owner)->getJson(
            route('organization.classes.members.data', $classB)
        )->assertOk();

        $candidates = collect($response->json('teacher_candidates'));

        $this->assertTrue(
            $candidates->doesntContain('id', $teacherA->getKey()),
            'Giảng viên đã đủ số lớp tối đa phải bị loại khỏi danh sách ứng viên.',
        );
    }

    public function test_ung_vien_hien_thi_so_lop_da_chu_nhiem(): void
    {
        $owner = $this->owner();
        $classA = $this->classroom('LOP-A');
        $classB = $this->classroom('LOP-B');

        $teacherA = $this->teacher('Nguyễn An', 'a@y.test');
        $teacherB = $this->teacher('Nguyễn Bê', 'b@y.test');

        // Cho giảng viên B phụ trách 1 lớp → hiển thị "1/1".
        $this->actingAs($owner)->postJson(
            route('organization.classes.teachers.assign', $classA),
            ['member_id' => $teacherB->getKey()],
        )->assertOk();

        $response = $this->actingAs($owner)->getJson(
            route('organization.classes.members.data', $classB)
        )->assertOk();

        $candidate = collect($response->json('teacher_candidates'))
            ->firstWhere('id', $teacherA->getKey());

        $this->assertNotNull($candidate);
        $this->assertSame(0, (int) $candidate['assigned_classes_count']);
        $this->assertSame(1, (int) $candidate['max_classes_per_teacher']);
    }

    public function test_giang_vien_co_the_duoc_go_khoi_lop(): void
    {
        $owner = $this->owner();
        $classroom = $this->classroom('LOP-A');
        $teacher = $this->teacher('Nguyễn An', 'a@y.test');

        $this->actingAs($owner)->postJson(
            route('organization.classes.teachers.assign', $classroom),
            ['member_id' => $teacher->getKey()],
        )->assertOk();

        $this->assertSame(1, $classroom->teachingAssignments()->count());

        $this->actingAs($owner)->delete(
            route('organization.classes.members.remove', [$classroom, $teacher])
        )->assertRedirect();

        $this->assertSame(0, $classroom->teachingAssignments()->count());
        $this->assertSame(0, $classroom->members()->count());
    }

    public function test_go_giang_vien_thi_lop_co_them_duoc_giang_vien_khac(): void
    {
        $owner = $this->owner();
        $classroom = $this->classroom('LOP-A');

        $teacherA = $this->teacher('Nguyễn An', 'a@y.test');
        $teacherB = $this->teacher('Nguyễn Bê', 'b@y.test');

        $this->actingAs($owner)->put(route('organization.settings.teacher-limit'), [
            'max_teachers_per_class' => 2,
        ]);

        $this->actingAs($owner)->postJson(
            route('organization.classes.teachers.assign', $classroom),
            ['member_id' => $teacherA->getKey()],
        )->assertOk();

        $this->actingAs($owner)->postJson(
            route('organization.classes.teachers.assign', $classroom),
            ['member_id' => $teacherB->getKey()],
        )->assertOk();

        // Gỡ GV thứ nhất → lớp còn 1 chỗ trống → thêm GV khác được.
        $this->actingAs($owner)->delete(
            route('organization.classes.members.remove', [$classroom, $teacherA])
        );

        $teacherC = $this->teacher('Nguyễn Cố', 'c@y.test');

        $this->actingAs($owner)->postJson(
            route('organization.classes.teachers.assign', $classroom),
            ['member_id' => $teacherC->getKey()],
        )->assertOk();

        $this->assertSame(2, $classroom->teachingAssignments()->count());
    }
}
