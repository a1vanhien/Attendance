<?php

namespace Tests\Feature;

use App\Models\ClassRoom;
use App\Models\Course;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Kiểm tra module quản trị tổ chức (Giai đoạn 2): cơ cấu, thành viên,
 * khóa học, lớp học.
 *
 * Trọng tâm:
 *  1. Truy vấn tenant-scoped không rò dữ liệu giữa các tổ chức.
 *  2. Ma trận quyền theo vai trò được áp dụng ở tầng route.
 *  3. Không thể thao tác lên bản ghi của tổ chức khác (404, không phải 403).
 *  4. Mỗi tài khoản / hồ sơ thành viên có **đúng 1 vai trò**.
 */
class OrganizationManagementTest extends TestCase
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
            'name' => 'Tổ chức A',
            'slug' => 'org-a',
            'type' => 'university',
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'a@example.test',
        ]);

        $this->orgB = Organization::create([
            'name' => 'Tổ chức B',
            'slug' => 'org-b',
            'type' => 'college',
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'b@example.test',
        ]);
    }

    /**
     * Tạo (hoặc lấy lại) vai trò chuẩn của tổ chức.
     */
    protected function makeRole(Organization $organization, string $roleSlug): Role
    {
        $definition = PermissionCatalog::ORGANIZATION_ROLES[$roleSlug];

        $role = Role::updateOrCreate(
            [
                'organization_id' => $organization->getKey(),
                'slug' => $roleSlug,
            ],
            [
                'name' => $definition['name'],
                'description' => 'Vai trò mặc định của tổ chức',
                'is_system' => true,
                'hierarchy_level' => $definition['level'],
                'scope_level' => $definition['scope'],
                'member_kind' => $definition['kind'],
                'is_owner' => $definition['owner'],
            ]
        );

        $names = PermissionCatalog::expand($definition['permissions']);
        $role->permissions()->sync(Permission::whereIn('name', $names)->pluck('id')->all());

        return $role->fresh();
    }

    protected function userWithRole(Organization $organization, string $roleSlug): User
    {
        $role = $this->makeRole($organization, $roleSlug);

        $user = User::factory()->create([
            'email' => $roleSlug.'.'.str_replace('-', '', $organization->slug).'.'.uniqid().'@example.test',
            'organization_id' => $organization->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    protected function departmentFor(Organization $organization, string $code, ?Department $parent = null): Department
    {
        return Department::create([
            'organization_id' => $organization->getKey(),
            'parent_id' => $parent?->getKey(),
            'code' => $code,
            'name' => 'Đơn vị '.$code,
            'type' => 'faculty',
        ]);
    }

    // ---------------------------------------------------------------------
    // Cơ cấu tổ chức
    // ---------------------------------------------------------------------

    public function test_truy_van_don_vi_chi_thay_don_vi_cua_to_chuc_hien_tai(): void
    {
        $this->departmentFor($this->orgA, 'A-KHOA');
        $this->departmentFor($this->orgB, 'B-KHOA');

        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $response = $this->actingAs($owner)->get('/organization/departments');

        $response->assertOk();
        $response->assertSee('A-KHOA');
        $response->assertDontSee('B-KHOA');
    }

    public function test_sua_don_vi_cua_to_chuc_khac_bi_404(): void
    {
        $foreign = $this->departmentFor($this->orgB, 'B-KHOA');

        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($owner)
            ->get('/organization/departments/'.$foreign->getKey().'/edit')
            ->assertNotFound();
    }

    public function test_khong_tao_duoc_vong_lap_cha_con(): void
    {
        $parent = $this->departmentFor($this->orgA, 'KHOA');
        $child = $this->departmentFor($this->orgA, 'BM', $parent);

        $owner = $this->userWithRole($this->orgA, 'org-owner');

        // Đặt KHOA làm cha của chính BM (hậu duệ) -> phải bị chặn.
        $this->actingAs($owner)
            ->put('/organization/departments/'.$parent->getKey(), [
                'code' => 'KHOA',
                'name' => 'Khoa Công nghệ',
                'type' => 'faculty',
                'parent_id' => $child->getKey(),
            ])
            ->assertSessionHasErrors('parent_id');
    }

    public function test_m_a_don_vi_trung_gi_a_hoi_bi_lo(): void
    {
        $this->departmentFor($this->orgA, 'KHOA');

        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($owner)
            ->post('/organization/departments', [
                'code' => 'KHOA',
                'name' => 'Trùng mã',
                'type' => 'faculty',
            ])
            ->assertSessionHasErrors('code');
    }

    public function test_instructor_khong_tao_duoc_don_vi(): void
    {
        $instructor = $this->userWithRole($this->orgA, 'instructor');

        $this->actingAs($instructor)
            ->post('/organization/departments', [
                'code' => 'MOI',
                'name' => 'Đơn vị mới',
                'type' => 'faculty',
            ])
            ->assertForbidden();
    }

    // ---------------------------------------------------------------------
    // Thành viên
    // ---------------------------------------------------------------------

    public function test_thanh_vien_duoc_khoang_ten_thanh_vien(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $classroom = ClassRoom::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'department_id' => $this->departmentOf($this->orgA)->getKey(),
            'code' => 'LOP-KT-01',
            'name' => 'Lớp không tên',
            'status' => 'active',
        ]);

        $response = $this->actingAs($owner)
            ->post('/organization/members', [
                'group' => 'students',
                'full_name' => 'Nguyễn Văn A',
                'email' => 'a.student@example.test',
                'role' => 'student',
                'dob' => '2003-05-12',
                'status' => 'active',
                'department_id' => $this->departmentOf($this->orgA)->getKey(),
                'classes' => [$classroom->code],
            ]);

        $response->assertRedirect(route('organization.members.index', ['group' => 'students']));

        $member = OrganizationMember::where('organization_id', $this->orgA->getKey())
            ->where('full_name', 'Nguyễn Văn A')
            ->first();

        $this->assertNotNull($member);
        $this->assertSame('student', $member->role?->slug);

        // Mã thành viên phải được sinh tự động và duy nhất trong tổ chức.
        $this->assertNotEmpty($member->member_code);
        $this->assertStringStartsWith('SV-', $member->member_code);
    }

    public function test_danh_sach_thanh_vien_khong_leak_sang_to_chuc_khac(): void
    {
        $this->createMember($this->orgB, 'SV-B');

        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $response = $this->actingAs($owner)->get('/organization/members');

        $response->assertOk();
        $response->assertDontSee('SV-B');
    }

    public function test_moi_thanh_vien_chi_co_dung_mot_vai_tro(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($owner)
            ->post('/organization/members', [
                'full_name' => 'Trần Minh',
                'email' => 'tranminh@example.test',
                'role' => 'instructor',
                'dob' => '1988-04-12',
                'status' => 'active',
                'department_id' => $this->departmentOf($this->orgA)->getKey(),
            ])
            ->assertRedirect(route('organization.members.index'));

        $member = OrganizationMember::where('organization_id', $this->orgA->getKey())
            ->where('full_name', 'Trần Minh')
            ->firstOrFail();

        // Hồ sơ thành viên: đúng 1 vai trò.
        $this->assertCount(1, $member->roles);
        $this->assertSame('instructor', $member->role?->slug);

        // Tài khoản: đúng 1 vai trò tổ chức.
        $this->assertCount(1, $member->user->roles);
        $this->assertSame('instructor', $member->user->roles->first()->slug);
    }

    public function test_doi_vai_tro_thay_the_roi_khong_cong_don(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $member = $this->createMember($this->orgA, 'SV-A', 'student');

        $this->actingAs($owner)
            ->put(route('organization.members.update', $member), [
                'full_name' => $member->full_name,
                'role' => 'instructor',
                'status' => 'active',
                'dob' => '2003-05-12',
                'department_id' => $this->departmentOf($this->orgA)->getKey(),
            ])
            ->assertRedirect();

        $member->refresh();

        $this->assertCount(1, $member->roles);
        $this->assertSame('instructor', $member->role?->slug);
        $this->assertCount(1, $member->user->roles);
        $this->assertSame('instructor', $member->user->roles->first()->slug);
    }

    public function test_nghi_viec_thu_hoi_toan_bo_quyen(): void
    {
        $member = $this->createMember($this->orgA, 'SV-A', 'instructor');

        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($owner)
            ->post('/organization/members/'.$member->getKey().'/resign')
            ->assertRedirect();

        $this->assertDatabaseHas('organization_members', [
            'id' => $member->getKey(),
            'status' => 'resigned',
        ]);
        $this->assertDatabaseMissing('organization_member_roles', [
            'member_id' => $member->getKey(),
        ]);
    }

    public function test_truong_don_vi_import_thanh_vien_duoc(): void
    {
        $head = $this->userWithRole($this->orgA, 'dept-head');

        $csv = "full_name,member_code,dob,role\n";
        $csv .= "Nguyễn Văn B,SV-IMP,12/05/2003,student\n";

        $this->actingAs($head)
            ->post('/organization/members/import', [
                'file' => UploadedFile::fake()->createWithContent('members.csv', $csv),
            ])
            ->assertRedirect(route('organization.members.index'));

        $this->assertDatabaseHas('organization_members', [
            'organization_id' => $this->orgA->getKey(),
            'member_code' => 'SV-IMP',
        ]);
    }

    // ---------------------------------------------------------------------
    // Vai trò cố định — không còn trang tạo/sửa vai trò
    // ---------------------------------------------------------------------

    public function test_khong_co_route_quan_ly_vai_tro(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($owner)
            ->get('/organization/roles')
            ->assertNotFound();

        $this->actingAs($owner)
            ->post('/organization/roles', [
                'name' => 'Trưởng khoa',
                'hierarchy_level' => 25,
            ])
            ->assertNotFound();
    }

    public function test_to_chuc_chi_co_dung_4_vai_tro_chuan(): void
    {
        $this->makeRole($this->orgA, 'org-owner');
        $this->makeRole($this->orgA, 'dept-head');
        $this->makeRole($this->orgA, 'instructor');
        $this->makeRole($this->orgA, 'student');

        $slugs = Role::query()
            ->where('organization_id', $this->orgA->getKey())
            ->pluck('slug')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['dept-head', 'instructor', 'org-owner', 'student'], $slugs);
    }

    public function test_vai_tro_luu_nhom_nguoi_va_pham_vi(): void
    {
        $this->makeRole($this->orgA, 'dept-head');
        $this->makeRole($this->orgA, 'instructor');
        $this->makeRole($this->orgA, 'student');

        $head = Role::query()->where('organization_id', $this->orgA->getKey())->where('slug', 'dept-head')->first();
        $instructor = Role::query()->where('organization_id', $this->orgA->getKey())->where('slug', 'instructor')->first();
        $student = Role::query()->where('organization_id', $this->orgA->getKey())->where('slug', 'student')->first();

        $this->assertSame('teacher', $head->kind());
        $this->assertSame('department', $head->effectiveScopeLevel());

        $this->assertSame('teacher', $instructor->kind());
        $this->assertSame('class', $instructor->effectiveScopeLevel());

        $this->assertSame('student', $student->kind());
        $this->assertSame('self', $student->effectiveScopeLevel());

        // Mã thành viên tự sinh theo nhóm người.
        $this->assertSame('GV', $instructor->codePrefix());
        $this->assertSame('SV', $student->codePrefix());
    }

    // ---------------------------------------------------------------------
    // Khóa học & lớp học
    // ---------------------------------------------------------------------

    public function test_tao_khoa_hoc_va_lop_hoc(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $department = $this->createDepartment($this->orgA, 'KHOA-A', 'Khoa A');

        $this->actingAs($owner)
            ->post('/organization/courses', [
                'code' => 'CS101',
                'name' => 'Lập trình hướng đối tượng',
                'type' => 'subject',
                'credit_hours' => 4,
            ])
            ->assertRedirect(route('organization.courses.index'));

        $course = Course::where('organization_id', $this->orgA->getKey())
            ->where('code', 'CS101')
            ->first();

        $this->assertNotNull($course);

        $this->actingAs($owner)
            ->post('/organization/classes', [
                'code' => 'CS101-01',
                'name' => 'Lớp 1',
                'course_id' => $course->getKey(),
                'department_id' => $department->getKey(),
                'status' => 'active',
            ])
            ->assertRedirect(route('organization.classes.index'));

        $this->assertDatabaseHas('classes', [
            'organization_id' => $this->orgA->getKey(),
            'code' => 'CS101-01',
        ]);
    }

    public function test_thanh_vien_lop_hoc_phai_thuoc_to_chuc(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $classroom = ClassRoom::create([
            'organization_id' => $this->orgA->getKey(),
            'code' => 'LOP-1',
            'name' => 'Lớp 1',
            'status' => 'active',
        ]);

        $foreignMember = $this->createMember($this->orgB, 'SV-B');

        $this->actingAs($owner)
            ->post('/organization/classes/'.$classroom->getKey().'/members', [
                'member_id' => $foreignMember->getKey(),
                'role' => 'student',
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('class_members', [
            'class_id' => $classroom->getKey(),
            'member_id' => $foreignMember->getKey(),
        ]);
    }

    public function test_giang_vien_thay_the_sinh_vien_vao_lop(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $classroom = ClassRoom::create([
            'organization_id' => $this->orgA->getKey(),
            'code' => 'LOP-2',
            'name' => 'Lớp 2',
            'status' => 'active',
        ]);

        $member = $this->createMember($this->orgA, 'SV-A');

        $this->actingAs($owner)
            ->post('/organization/classes/'.$classroom->getKey().'/members', [
                'member_id' => $member->getKey(),
                'role' => 'lecturer',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('class_members', [
            'class_id' => $classroom->getKey(),
            'member_id' => $member->getKey(),
            'role' => 'lecturer',
        ]);
    }

    public function test_tao_lop_hoc_ma_lop_tu_sinh_khi_khong_nhap(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $department = $this->createDepartment($this->orgA, 'KHOA-B', 'Khoa B');

        $this->actingAs($owner)
            ->post('/organization/classes', [
                'name' => 'Lớp 10A1',
                'department_id' => $department->getKey(),
                'status' => 'active',
            ])
            ->assertRedirect(route('organization.classes.index'))
            ->assertSessionHasNoErrors();

        $classroom = ClassRoom::query()
            ->where('organization_id', $this->orgA->getKey())
            ->where('name', 'Lớp 10A1')
            ->first();

        $this->assertNotNull($classroom);
        // Mã lớp được hệ thống tự sinh.
        $this->assertNotEmpty($classroom->code);
        $this->assertStringStartsWith('LOP-', $classroom->code);
    }

    public function test_tao_lop_hoc_chon_giao_vien_chu_nhiem(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $department = $this->createDepartment($this->orgA, 'KHOA-C', 'Khoa C');

        $teacher = $this->createMember($this->orgA, 'GV-A', 'instructor', 'Nguyễn Văn A');

        $this->actingAs($owner)
            ->post('/organization/classes', [
                'code' => 'LOP-A1',
                'name' => 'Lớp 10A2',
                'department_id' => $department->getKey(),
                'homeroom_teacher_id' => $teacher->getKey(),
                'status' => 'active',
            ])
            ->assertRedirect(route('organization.classes.index'))
            ->assertSessionHasNoErrors();

        $classroom = ClassRoom::query()
            ->where('organization_id', $this->orgA->getKey())
            ->where('code', 'LOP-A1')
            ->first();

        $this->assertNotNull($classroom);
        $this->assertSame((int) $teacher->getKey(), (int) $classroom->homeroom_teacher_id);

        // Giáo viên chủ nhiệm được ghi nhận là giáo viên phụ trách lớp.
        $this->assertDatabaseHas('teaching_assignments', [
            'class_id' => $classroom->getKey(),
            'member_id' => $teacher->getKey(),
        ]);

        $this->assertDatabaseHas('class_members', [
            'class_id' => $classroom->getKey(),
            'member_id' => $teacher->getKey(),
            'role' => 'lecturer',
        ]);
    }

    public function test_giao_vien_chu_nhiem_thuoc_to_chuc_khac_bi_tu_choi(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $foreignTeacher = $this->createMember($this->orgB, 'GV-B', 'instructor', 'Giáo viên B');

        $department = $this->createDepartment($this->orgA, 'KHOA-D', 'Khoa D');

        $this->actingAs($owner)
            ->post('/organization/classes', [
                'code' => 'LOP-B1',
                'name' => 'Lớp 10B1',
                'department_id' => $department->getKey(),
                'homeroom_teacher_id' => $foreignTeacher->getKey(),
                'status' => 'active',
            ])
            ->assertSessionHasErrors('homeroom_teacher_id');

        $this->assertDatabaseMissing('classes', [
            'organization_id' => $this->orgA->getKey(),
            'code' => 'LOP-B1',
        ]);
    }

    // ---------------------------------------------------------------------
    // Tài khoản — nút thêm theo từng tab + popup modal
    // ---------------------------------------------------------------------

    public function test_tab_giao_vien_ep_vai_tro_va_tu_sinh_ma_giao_vien(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        // Client gửi `role=student` nhưng tab là giáo viên — server phải ép về instructor.
        $this->actingAs($owner)
            ->post(route('organization.members.store'), [
                'group' => 'teachers',
                'full_name' => 'Trần Minh Giảng Viên',
                'email' => 'tranminh.gv@example.test',
                'role' => 'student',
                'dob' => '1988-04-12',
                'status' => 'active',
                'department_id' => $this->departmentOf($this->orgA)->getKey(),
            ])
            ->assertRedirect(route('organization.members.index'));

        $member = OrganizationMember::where('organization_id', $this->orgA->getKey())
            ->where('full_name', 'Trần Minh Giảng Viên')
            ->first();

        $this->assertNotNull($member);
        $this->assertSame('instructor', $member->role?->slug);

        // Mã tự sinh theo tiền tố giáo viên.
        $this->assertStringStartsWith('GV-', $member->member_code);
    }

    public function test_tab_hoc_sinh_tu_sinh_ma_hoc_sinh(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $classroom = ClassRoom::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'department_id' => $this->departmentOf($this->orgA)->getKey(),
            'code' => 'LOP-HS-01',
            'name' => 'Lớp học sinh',
            'status' => 'active',
        ]);

        $this->actingAs($owner)
            ->post(route('organization.members.store'), [
                'group' => 'students',
                'full_name' => 'Lê Thị Học Sinh',
                'email' => 'lethi.hs@example.test',
                'role' => 'instructor',
                'dob' => '2009-02-20',
                'status' => 'active',
                'department_id' => $this->departmentOf($this->orgA)->getKey(),
                'classes' => [$classroom->code],
            ])
            ->assertRedirect(route('organization.members.index', ['group' => 'students']));

        $member = OrganizationMember::where('organization_id', $this->orgA->getKey())
            ->where('full_name', 'Lê Thị Học Sinh')
            ->first();

        $this->assertNotNull($member);
        $this->assertSame('student', $member->role?->slug);
        $this->assertStringStartsWith('SV-', $member->member_code);

        // Sinh viên được ghi danh vào lớp.
        $this->assertDatabaseHas('class_members', [
            'class_id' => $classroom->getKey(),
            'member_id' => $member->getKey(),
            'role' => 'student',
        ]);
    }

    public function test_sinh_vien_bat_buoc_phai_co_lop(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($owner)
            ->post(route('organization.members.store'), [
                'group' => 'students',
                'full_name' => 'Lê Thị Không Lớp',
                'email' => 'khonglop.hs@example.test',
                'dob' => '2009-02-20',
                'status' => 'active',
                'department_id' => $this->departmentOf($this->orgA)->getKey(),
            ])
            ->assertSessionHasErrors('classes');

        $this->assertDatabaseMissing('organization_members', [
            'full_name' => 'Lê Thị Không Lớp',
        ]);
    }

    public function test_them_thanh_vien_thieu_email_bi_loi_validation(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($owner)
            ->post(route('organization.members.store'), [
                'group' => 'teachers',
                'full_name' => 'Không Có Email',
                'dob' => '1988-04-12',
                'status' => 'active',
                'department_id' => $this->departmentOf($this->orgA)->getKey(),
            ])
            ->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('organization_members', [
            'organization_id' => $this->orgA->getKey(),
            'full_name' => 'Không Có Email',
        ]);
    }

    public function test_trang_tai_khoan_hien_nut_them_theo_tung_tab(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $vertical = \App\Support\Vertical\OrganizationVertical::university();

        // Tab giáo viên -> nút "Thêm Giảng viên" (university: Giảng viên).
        $this->actingAs($owner)
            ->get(route('organization.members.index', ['group' => 'teachers']))
            ->assertOk()
            ->assertSee('Thêm '.$vertical->teacherLabel);

        // Tab học sinh -> nút "Thêm Sinh viên".
        $this->actingAs($owner)
            ->get(route('organization.members.index', ['group' => 'students']))
            ->assertOk()
            ->assertSee('Thêm '.$vertical->studentLabel);

        // Tab tài khoản quản trị -> nút "Thêm tài khoản Quản trị viên".
        $this->actingAs($owner)
            ->get(route('organization.members.index', ['group' => 'accounts']))
            ->assertOk()
            ->assertSee('Thêm tài khoản Quản trị viên');
    }

    public function test_tao_tai_khoan_quan_tri_chi_tao_user_khong_tao_ho_so_thanh_vien(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($owner)
            ->post(route('organization.members.accounts.store'), [
                'name' => 'Tài Khoản Quản Trị',
                'email' => 'tk.quantri@example.test',
                // Vai trò CỐ ĐỊNH — client gửi `dept-head` cũng bị bỏ qua.
                'role' => 'dept-head',
            ])
            ->assertRedirect(route('organization.members.index', ['group' => 'accounts']));

        // Có tài khoản đăng nhập...
        $user = User::where('email', 'tk.quantri@example.test')->first();

        $this->assertNotNull($user);
        $this->assertSame($this->orgA->getKey(), $user->organization_id);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->roles->contains('slug', 'org-admin'));

        // ...nhưng KHÔNG có hồ sơ thành viên.
        $this->assertDatabaseMissing('organization_members', [
            'organization_id' => $this->orgA->getKey(),
            'full_name' => 'Tài Khoản Quản Trị',
        ]);
    }

    public function test_tao_tai_khoan_quan_tri_voi_email_trung_bi_loi(): void
    {
        User::factory()->create(['email' => 'trung.email@example.test']);

        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($owner)
            ->post(route('organization.members.accounts.store'), [
                'name' => 'Trùng Email',
                'email' => 'trung.email@example.test',
                'role' => 'dept-head',
            ])
            ->assertSessionHasErrors('email');
    }

    public function test_route_tao_thanh_vien_cu_chuyen_huong_ve_trang_danh_sach(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($owner)
            ->get(route('organization.members.create'))
            ->assertRedirect(route('organization.members.index', ['modal' => 'create']));
    }
    /**
     * Tạo hồ sơ thành viên kèm tài khoản + đúng 1 vai trò.
     */
    protected function createMember(
        Organization $organization,
        string $code,
        string $roleSlug = 'student',
        ?string $fullName = null,
    ): OrganizationMember {
        $role = $this->makeRole($organization, $roleSlug);

        $user = User::factory()->create([
            'email' => strtolower($code).'.'.uniqid().'@'.str_replace('-', '', $organization->slug).'.test',
            'organization_id' => $organization->getKey(),
        ]);

        $member = OrganizationMember::create([
            'organization_id' => $organization->getKey(),
            'user_id' => $user->getKey(),
            'role_id' => $role->getKey(),
            'member_code' => $code,
            'full_name' => $fullName ?? 'Thành viên '.$code,
            'status' => 'active',
        ]);

        $member->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $member->fresh();
    }

    /**
     * Tạo khoa (đơn vị) cho tổ chức — lớp học BẮT BUỘC thuộc 1 khoa.
     */
    protected function createDepartment(Organization $organization, string $code, string $name): Department
    {
        return Department::query()->create([
            'organization_id' => $organization->getKey(),
            'code' => $code,
            'name' => $name,
            'type' => 'faculty',
            'sort_order' => 0,
        ]);
    }

    /**
     * Khoa mặc định của tổ chức — thành viên BẮT BUỘC thuộc 1 khoa.
     */
    protected function departmentOf(Organization $organization): Department
    {
        return Department::query()->firstOrCreate(
            ['organization_id' => $organization->getKey(), 'code' => 'KHOA'],
            ['name' => 'Khoa '.$organization->slug, 'type' => 'faculty', 'sort_order' => 0],
        );
    }
}
