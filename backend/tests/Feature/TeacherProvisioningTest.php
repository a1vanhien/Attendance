<?php

namespace Tests\Feature;

use App\Models\ClassRoom;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\Organization\MemberImportService;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Tổ chức quản lý giáo viên & sinh viên:
 *  - tạo tài khoản giáo viên (mật khẩu = ngày sinh ddmmyyyy) + gán lớp phụ trách;
 *  - import sinh viên kèm cột `class_code` → tự sinh tài khoản & gắn vào lớp.
 */
class TeacherProvisioningTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $org;

    protected User $owner;

    protected Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (PermissionCatalog::PERMISSIONS as $name => $meta) {
            Permission::firstOrCreate(['name' => $name], ['module' => $meta['module']]);
        }

        $this->org = Organization::create([
            'name' => 'Trường THPT Giáo viên',
            'slug' => 'truong-thpt-gv',
            'type' => Organization::TYPE_SCHOOL,
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'gv@example.test',
        ]);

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

        $this->owner = User::factory()->create([
            'email' => 'owner@gv.test',
            'organization_id' => $this->org->getKey(),
        ]);

        $this->owner->roles()->attach($role->getKey(), ['granted_at' => now()]);

        // Khoa — thành viên BẮT BUỘC thuộc 1 khoa.
        $this->department = Department::query()->create([
            'organization_id' => $this->org->getKey(),
            'code' => 'KHOA-GV',
            'name' => 'Khoa Giáo viên',
            'type' => 'faculty',
            'sort_order' => 0,
        ]);
    }

    public function test_to_chuc_tao_duoc_tai_khoan_giao_vien_va_gan_lop(): void
    {
        $classroom = ClassRoom::create([
            'organization_id' => $this->org->getKey(),
            'department_id' => $this->department->getKey(),
            'code' => 'LOP-01',
            'name' => 'Lớp 1',
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->owner)->post(route('organization.members.store'), [
            'full_name' => 'Nguyễn Văn Giảng',
            'email' => 'giangvien@gv.test',
            'role' => 'instructor',
            'dob' => '1988-11-03',
            'status' => 'active',
            'department_id' => $this->department->getKey(),
            'classes' => ['LOP-01'],
        ]);

        $response->assertRedirect(route('organization.members.index'));

        $teacher = OrganizationMember::query()
            ->where('organization_id', $this->org->getKey())
            ->where('full_name', 'Nguyễn Văn Giảng')
            ->firstOrFail();

        // Mật khẩu = ngày sinh ddmmyyyy.
        $this->assertTrue(Hash::check('03111988', $teacher->user->password));
        $this->assertTrue($teacher->user->must_change_password);

        // Được gán lớp phụ trách.
        $this->assertDatabaseHas('teaching_assignments', [
            'organization_id' => $this->org->getKey(),
            'class_id' => $classroom->getKey(),
            'member_id' => $teacher->getKey(),
        ]);
    }

    public function test_danh_sach_giao_vien_chi_hien_giang_vien_cua_to_chuc(): void
    {
        $this->actingAs($this->owner)->get(route('organization.members.index', ['group' => 'teachers']))
            ->assertOk()
            ->assertSee('Tài khoản');
    }

    public function test_phan_cong_lop_phu_trach_qua_route_hoi_tai_khoan(): void
    {
        $classroom = ClassRoom::create([
            'organization_id' => $this->org->getKey(),
            'code' => 'LOP-SYNC',
            'name' => 'Lớp phân công',
            'status' => 'active',
        ]);

        $teacher = OrganizationMember::create([
            'organization_id' => $this->org->getKey(),
            'user_id' => User::factory()->create([
                'email' => 'gv.sync@gv.test',
                'organization_id' => $this->org->getKey(),
            ])->getKey(),
            'member_code' => 'GV-SYNC',
            'full_name' => 'Giáo viên phân công',
            'role_id' => Role::query()
                ->where('organization_id', $this->org->getKey())
                ->where('slug', 'instructor')
                ->value('id'),
            'status' => 'active',
        ]);

        $this->actingAs($this->owner)
            ->put(route('organization.members.classes.sync', $teacher), [
                'classes' => ['LOP-SYNC'],
            ])
            ->assertRedirect(route('organization.members.index', ['group' => 'teachers']));

        $this->assertDatabaseHas('teaching_assignments', [
            'organization_id' => $this->org->getKey(),
            'class_id' => $classroom->getKey(),
            'member_id' => $teacher->getKey(),
        ]);
    }

    public function test_import_sinh_vien_vao_lop_va_tu_sinh_tai_khoan(): void
    {
        $csv = <<<'CSV'
        full_name,email,dob,role,class_code
        Nguyễn Văn A,a@sv.test,12/05/2003,student,LOP-10
        Trần Thị B,b@sv.test,03/11/2004,student,LOP-10
        CSV;

        $result = app(MemberImportService::class)->import($this->org, $csv);

        $this->assertSame(2, $result['created']);
        $this->assertSame([], $result['errors']);

        // Lớp được tạo tự động.
        $classroom = ClassRoom::query()
            ->where('organization_id', $this->org->getKey())
            ->where('code', 'LOP-10')
            ->firstOrFail();

        // Tài khoản sinh viên được tạo với mật khẩu = ngày sinh.
        $student = OrganizationMember::query()
            ->where('organization_id', $this->org->getKey())
            ->where('full_name', 'Nguyễn Văn A')
            ->firstOrFail();

        $this->assertTrue(Hash::check('12052003', $student->user->password));
        $this->assertTrue($student->user->must_change_password);

        // Sinh viên được gắn vào lớp với role `student`.
        $this->assertDatabaseHas('class_members', [
            'class_id' => $classroom->getKey(),
            'member_id' => $student->getKey(),
            'role' => 'student',
        ]);
    }

    public function test_import_vao_lop_da_ton_tai_khong_tao_lop_moi(): void
    {
        $classroom = ClassRoom::create([
            'organization_id' => $this->org->getKey(),
            'code' => 'LOP-20',
            'name' => 'Lớp có sẵn',
            'status' => 'active',
        ]);

        $csv = <<<'CSV'
        full_name,email,dob,role,class_code
        Lê Văn C,c@sv.test,01/02/2005,student,LOP-20
        CSV;

        $result = app(MemberImportService::class)->import($this->org, $csv);

        $this->assertSame(1, $result['created']);
        $this->assertSame(1, ClassRoom::query()->where('code', 'LOP-20')->count());

        $student = OrganizationMember::query()
            ->where('full_name', 'Lê Văn C')
            ->firstOrFail();

        $this->assertDatabaseHas('class_members', [
            'class_id' => $classroom->getKey(),
            'member_id' => $student->getKey(),
            'role' => 'student',
        ]);
    }

    public function test_giang_vien_chi_thay_sinh_vien_lop_minh_phu_trach(): void
    {
        $definition = PermissionCatalog::ORGANIZATION_ROLES['instructor'];

        $role = Role::updateOrCreate(
            [
                'organization_id' => $this->org->getKey(),
                'slug' => 'instructor',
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

        $teacherUser = User::factory()->create([
            'email' => 'gv.phu_trach@gv.test',
            'organization_id' => $this->org->getKey(),
        ]);

        $teacherUser->roles()->attach($role->getKey(), ['granted_at' => now()]);

        $teacher = OrganizationMember::create([
            'organization_id' => $this->org->getKey(),
            'user_id' => $teacherUser->getKey(),
            'member_code' => 'GV-100',
            'full_name' => 'Giáo viên phụ trách',
            'role_id' => $role->getKey(),
            'status' => 'active',
        ]);

        $myClass = ClassRoom::create([
            'organization_id' => $this->org->getKey(),
            'code' => 'LOP-MY',
            'name' => 'Lớp của tôi',
            'status' => 'active',
        ]);

        $otherClass = ClassRoom::create([
            'organization_id' => $this->org->getKey(),
            'code' => 'LOP-OTHER',
            'name' => 'Lớp khác',
            'status' => 'active',
        ]);

        TeachingAssignment::create([
            'organization_id' => $this->org->getKey(),
            'class_id' => $myClass->getKey(),
            'member_id' => $teacher->getKey(),
            'starts_on' => now()->toDateString(),
        ]);

        $myStudent = OrganizationMember::create([
            'organization_id' => $this->org->getKey(),
            'user_id' => User::factory()->create([
                'email' => 'sv.cua_toi@gv.test',
                'organization_id' => $this->org->getKey(),
            ])->getKey(),
            'member_code' => 'SV-MY',
            'full_name' => 'Sinh viên lớp tôi',
            'status' => 'active',
        ]);

        $otherStudent = OrganizationMember::create([
            'organization_id' => $this->org->getKey(),
            'user_id' => User::factory()->create([
                'email' => 'sv.lop_khac@gv.test',
                'organization_id' => $this->org->getKey(),
            ])->getKey(),
            'member_code' => 'SV-OTHER',
            'full_name' => 'Sinh viên lớp khác',
            'status' => 'active',
        ]);

        $myClass->members()->attach($myStudent->getKey(), ['role' => 'student']);
        $otherClass->members()->attach($otherStudent->getKey(), ['role' => 'student']);

        // Danh sách sinh viên: chỉ thấy lớp mình phụ trách (tab Học sinh trong trang Tài khoản).
        $this->actingAs($teacherUser)->get(route('organization.members.index', ['group' => 'students']))
            ->assertOk()
            ->assertSee('Sinh viên lớp tôi')
            ->assertDontSee('Sinh viên lớp khác');

        // Trang "Thành viên" cũng bị scope theo lớp phụ trách.
        $this->actingAs($teacherUser)->get(route('organization.members.index'))
            ->assertOk()
            ->assertDontSee('Sinh viên lớp khác');
    }
}
