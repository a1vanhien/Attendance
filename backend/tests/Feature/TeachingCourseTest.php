<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\ClassRoom;
use App\Models\Course;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\TeachingAssignment;
use App\Models\TeachingCourse;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Khóa học do GIẢNG VIÊN quản lý:
 *  - gom sinh viên từ NHIỀU lớp khác nhau (dedupe);
 *  - mở phiên điểm danh trực tiếp từ khóa học;
 *  - phạm vi dữ liệu: giảng viên chỉ thấy khóa học của mình.
 */
class TeachingCourseTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $org;

    protected OrganizationMember $teacher;

    protected ClassRoom $classA;

    protected ClassRoom $classB;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (PermissionCatalog::PERMISSIONS as $name => $meta) {
            Permission::firstOrCreate(['name' => $name], ['module' => $meta['module']]);
        }

        $this->org = Organization::create([
            'name' => 'Đại học C',
            'slug' => 'dai-hoc-c',
            'type' => Organization::TYPE_UNIVERSITY,
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'c@example.test',
        ]);

        $course = Course::create([
            'organization_id' => $this->org->getKey(),
            'code' => 'MH001',
            'name' => 'Lập trình Web',
            'type' => 'subject',
            'status' => 'active',
        ]);

        $this->classA = ClassRoom::create([
            'organization_id' => $this->org->getKey(),
            'course_id' => $course->getKey(),
            'code' => 'LOP-A',
            'name' => 'Lớp A',
            'status' => 'active',
        ]);

        $this->classB = ClassRoom::create([
            'organization_id' => $this->org->getKey(),
            'course_id' => $course->getKey(),
            'code' => 'LOP-B',
            'name' => 'Lớp B',
            'status' => 'active',
        ]);

        $this->teacher = $this->makeTeacher('GV-001', 'Nguyễn Thị Giảng Viên');
    }

    protected function makeTeacher(string $code, string $name): OrganizationMember
    {
        $definition = PermissionCatalog::ORGANIZATION_ROLES['instructor'];

        $role = Role::query()->firstOrCreate(
            [
                'organization_id' => $this->org->getKey(),
                'slug' => 'instructor',
            ],
            [
                'name' => $definition['name'],
                'is_system' => true,
                'hierarchy_level' => $definition['level'],
            ],
        );

        $role->permissions()->sync(
            Permission::whereIn('name', PermissionCatalog::expand($definition['permissions']))->pluck('id')->all()
        );

        $user = User::factory()->create([
            'email' => strtolower($code).'.'.uniqid().'@teaching.test',
            'organization_id' => $this->org->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        $member = OrganizationMember::create([
            'organization_id' => $this->org->getKey(),
            'user_id' => $user->getKey(),
            'role_id' => $role->getKey(),
            'member_code' => $code,
            'full_name' => $name,
            'status' => 'active',
        ]);

        return $member->fresh();
    }

    protected function makeStudent(string $code, string $name): OrganizationMember
    {
        $definition = PermissionCatalog::ORGANIZATION_ROLES['student'];

        $role = Role::query()->firstOrCreate(
            [
                'organization_id' => $this->org->getKey(),
                'slug' => 'student',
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
            'email' => strtolower($code).'.'.uniqid().'@teaching.test',
            'organization_id' => $this->org->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        $member = OrganizationMember::create([
            'organization_id' => $this->org->getKey(),
            'user_id' => $user->getKey(),
            'role_id' => $role->getKey(),
            'member_code' => $code,
            'full_name' => $name,
            'status' => 'active',
        ]);

        return $member->fresh();
    }

    public function test_giang_vien_tao_duoc_khoa_hoc(): void
    {
        $response = $this->actingAs($this->teacher->user)->post(route('organization.teaching-courses.store'), [
            'name' => 'Lập trình Web — Học kỳ 1',
            'term' => 'Học kỳ 1',
            'academic_year' => '2026-2027',
            'status' => 'active',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('teaching_courses', [
            'organization_id' => $this->org->getKey(),
            'teacher_member_id' => $this->teacher->getKey(),
            'name' => 'Lập trình Web — Học kỳ 1',
        ]);
    }

    public function test_gom_sinh_vien_tu_nhieu_lop_va_dedupe(): void
    {
        $sv1 = $this->makeStudent('SV-001', 'Sinh viên Một');
        $sv2 = $this->makeStudent('SV-002', 'Sinh viên Hai');
        $sv3 = $this->makeStudent('SV-003', 'Sinh viên Ba');

        // SV-001 nằm ở cả hai lớp.
        $this->classA->members()->attach($sv1->getKey(), ['role' => 'student']);
        $this->classA->members()->attach($sv2->getKey(), ['role' => 'student']);
        $this->classB->members()->attach($sv1->getKey(), ['role' => 'student']);
        $this->classB->members()->attach($sv3->getKey(), ['role' => 'student']);

        $course = TeachingCourse::create([
            'organization_id' => $this->org->getKey(),
            'teacher_member_id' => $this->teacher->getKey(),
            'code' => 'KH-001',
            'name' => 'Khóa học gom SV',
            'status' => 'active',
        ]);

        $added = app(\App\Services\Organization\TeachingCourseService::class)
            ->enrollFromClasses($course, [$this->classA->getKey(), $this->classB->getKey()]);

        // 3 sinh viên duy nhất (SV-001 chỉ vào 1 lần).
        $this->assertSame(3, $added);
        $this->assertSame(3, $course->memberLinks()->count());

        $memberIds = $course->memberLinks()->pluck('member_id')->map(fn ($id) => (int) $id)->all();
        $this->assertContains((int) $sv1->getKey(), $memberIds);
        $this->assertContains((int) $sv3->getKey(), $memberIds);

        // Lớp gốc được ghi nhận.
        $link = $course->memberLinks()->where('member_id', $sv1->getKey())->first();
        $this->assertNotNull($link->source_class_id);
    }

    public function test_mo_phien_diem_danh_tu_khoa_hoc(): void
    {
        $sv1 = $this->makeStudent('SV-101', 'Sinh viên Một');
        $sv2 = $this->makeStudent('SV-102', 'Sinh viên Hai');

        $this->classA->members()->attach($sv1->getKey(), ['role' => 'student']);
        $this->classB->members()->attach($sv2->getKey(), ['role' => 'student']);

        $course = TeachingCourse::create([
            'organization_id' => $this->org->getKey(),
            'teacher_member_id' => $this->teacher->getKey(),
            'code' => 'KH-002',
            'name' => 'Khóa học có phiên',
            'status' => 'active',
        ]);

        $course->members()->attach($sv1->getKey(), ['source_class_id' => $this->classA->getKey()]);
        $course->members()->attach($sv2->getKey(), ['source_class_id' => $this->classB->getKey()]);

        $response = $this->actingAs($this->teacher->user)->post(
            route('organization.teaching-courses.sessions.store', $course),
            [
                'title' => 'Buổi 1',
                'session_date' => now()->toDateString(),
                'start_time' => now()->format('Y-m-d H:i'),
                'end_time' => now()->addHour()->format('Y-m-d H:i'),
                'allowed_methods' => ['qr'],
            ],
        );

        $response->assertRedirect();

        $session = AttendanceSession::query()
            ->where('teaching_course_id', $course->getKey())
            ->firstOrFail();

        $this->assertSame('Buổi 1', $session->title);
        $this->assertNull($session->class_id);

        // Participants lấy từ sinh viên của khóa học.
        $this->assertSame(
            2,
            $session->records()->where('status', 'pending')->count(),
        );
    }

    public function test_giang_vien_khong_thay_khoa_hoc_nguoi_khac(): void
    {
        $otherTeacher = $this->makeTeacher('GV-002', 'Trần Văn Khác');

        $course = TeachingCourse::create([
            'organization_id' => $this->org->getKey(),
            'teacher_member_id' => $otherTeacher->getKey(),
            'code' => 'KH-003',
            'name' => 'Khóa học của giảng viên khác',
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->teacher->user)->get(route('organization.teaching-courses.index'));
        $response->assertOk();
        $response->assertDontSee('Khóa học của giảng viên khác');

        // Mở trực tiếp cũng bị chặn.
        $this->actingAs($this->teacher->user)
            ->get(route('organization.teaching-courses.show', $course))
            ->assertForbidden();
    }

    public function test_giang_vien_thay_duoc_khoa_hoc_cua_ho(): void
    {
        $course = TeachingCourse::create([
            'organization_id' => $this->org->getKey(),
            'teacher_member_id' => $this->teacher->getKey(),
            'code' => 'KH-004',
            'name' => 'Khóa học của tôi',
            'status' => 'active',
        ]);

        $this->actingAs($this->teacher->user)
            ->get(route('organization.teaching-courses.show', $course))
            ->assertOk();
    }

    public function test_chi_giao_vien_duoc_phan_cong_lop_va_thay_lop(): void
    {
        TeachingAssignment::create([
            'organization_id' => $this->org->getKey(),
            'class_id' => $this->classA->getKey(),
            'member_id' => $this->teacher->getKey(),
            'starts_on' => now()->toDateString(),
        ]);

        $this->actingAs($this->teacher->user)
            ->get(route('organization.teaching.index'))
            ->assertOk()
            ->assertSee('Lớp A');
    }
}
