<?php

namespace Tests\Feature;

use App\Models\AdjustmentRequest;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassRoom;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Role;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Kiểm tra mô hình tổ chức = TRƯỜNG HỌC.
 *
 *   Quản trị tổ chức → quản lý giáo viên
 *   Giáo viên          → quản lý học sinh
 *   Học sinh           → gửi yêu cầu điều chỉnh
 *   Giáo viên          → duyệt / điều chỉnh yêu cầu của LỚP MÌNH phụ trách
 *
 * Trọng tâm:
 *  1. Quản trị tạo được cả giáo viên và học sinh.
 *  2. Giáo viên quản lý được học sinh nhưng KHÔNG quản lý được giáo viên.
 *  3. Gán giáo viên vào lớp sinh bản ghi `teaching_assignments`.
 *  4. Giáo viên chỉ duyệt được yêu cầu của lớp mình phụ trách.
 *  5. Giáo viên duyệt + điều chỉnh sang trạng thái khác (`final_status`).
 *  6. Học sinh gửi yêu cầu điều chỉnh khi vắng mặt.
 *  7. Đăng ký tổ chức mặc định là trường học.
 *  8. Trang "Lớp của tôi" hiển thị đúng lớp giáo viên phụ trách.
 */
class SchoolOrganizationTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $school;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (PermissionCatalog::PERMISSIONS as $name => $meta) {
            Permission::firstOrCreate(['name' => $name], ['module' => $meta['module']]);
        }

        $this->school = Organization::create([
            'name' => 'Trường THPT Minh Họa',
            'slug' => 'truong-thpt-minh-hoa',
            'type' => Organization::TYPE_SCHOOL,
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'school@example.test',
        ]);
    }

    /* -------------------------------------------------------------------
     | Helpers
     * -------------------------------------------------------------------*/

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
            'email' => $roleSlug.'.'.str_replace('-', '', $organization->slug).'@test',
            'organization_id' => $organization->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    /**
     * Tạo hồ sơ thành viên kèm tài khoản + vai trò (đúng 1 vai trò).
     *
     * @param  string  $roleSlug  `student` | `instructor` | `dept-head`
     */
    protected function createMember(
        Organization $organization,
        string $code,
        string $roleSlug = 'student',
    ): OrganizationMember {
        $user = User::factory()->create([
            'email' => strtolower($code).'.'.str_replace('-', '', $organization->slug).'@test',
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

        $member = OrganizationMember::create([
            'organization_id' => $organization->getKey(),
            'user_id' => $user->getKey(),
            'role_id' => $role->getKey(),
            'member_code' => $code,
            'full_name' => 'Thành viên '.$code,
            'status' => 'active',
            'dob' => now()->subYears(18),
        ]);

        // Thành viên nhận quyền qua vai trò gắn ở hồ sơ thành viên.
        $member->roles()->attach($role->getKey(), ['granted_at' => now()]);

        // Đồng bộ quyền của vai trò (nếu vai trò đã tồn tại từ trước).
        $names = PermissionCatalog::expand($definition['permissions']);
        $role->permissions()->sync(Permission::whereIn('name', $names)->pluck('id')->all());

        return $member->fresh();
    }

    protected function createClassroom(Organization $organization, string $code, string $name): ClassRoom
    {
        return ClassRoom::create([
            'organization_id' => $organization->getKey(),
            'department_id' => $this->departmentOf($organization)->getKey(),
            'code' => $code,
            'name' => $name,
            'status' => 'active',
        ]);
    }

    /**
     * Khoa của tổ chức — thành viên BẮT BUỘC thuộc 1 khoa.
     */
    protected function departmentOf(Organization $organization): Department
    {
        return Department::query()->firstOrCreate(
            ['organization_id' => $organization->getKey(), 'code' => 'KHOA'],
            ['name' => 'Khoa '.$organization->slug, 'type' => 'faculty', 'sort_order' => 0],
        );
    }

    protected function createClosedSession(
        Organization $organization,
        ?ClassRoom $classroom,
        ?string $sessionDate = null,
    ): AttendanceSession {
        $creator = User::query()
            ->where('organization_id', $organization->getKey())
            ->first();

        $date = $sessionDate !== null
            ? \Illuminate\Support\Carbon::parse($sessionDate)
            : now()->subDay();

        return AttendanceSession::query()->create([
            'organization_id' => $organization->getKey(),
            'class_id' => $classroom?->getKey(),
            'session_code' => strtoupper(Str::random(8)),
            'title' => 'Buổi học đã đóng',
            'session_date' => $date->toDateString(),
            'start_time' => $date->copy()->setTime(8, 0),
            'end_time' => $date->copy()->setTime(9, 0),
            'late_after_minutes' => 10,
            'allowed_methods' => ['qr', 'manual'],
            'status' => 'closed',
            'created_by' => $creator?->getKey(),
        ]);
    }

    /* -------------------------------------------------------------------
     | 1. Quản trị tạo được giáo viên và học sinh
     * -------------------------------------------------------------------*/

    public function test_quan_tri_tao_duoc_giao_vien_va_hoc_sinh(): void
    {
        $owner = $this->userWithRole($this->school, 'org-owner');
        $classroom = $this->createClassroom($this->school, 'LOP-10A', 'Lớp 10A');

        $this->actingAs($owner)
            ->post(route('organization.members.store'), [
                'full_name' => 'Nguyễn Thị B',
                'email' => 'nguyenthib@example.test',
                'role' => 'instructor',
                'status' => 'active',
                'dob' => '1988-04-12',
                'department_id' => $this->departmentOf($this->school)->getKey(),
            ])
            ->assertRedirect(route('organization.members.index'));

        $this->actingAs($owner)
            ->post(route('organization.members.store'), [
                'group' => 'students',
                'full_name' => 'Trần Văn C',
                'email' => 'tranhivanc@example.test',
                'role' => 'student',
                'status' => 'active',
                'dob' => '2008-09-01',
                'department_id' => $this->departmentOf($this->school)->getKey(),
                'classes' => [$classroom->code],
            ])
            ->assertRedirect(route('organization.members.index', ['group' => 'students']));

        $this->assertSame(1, OrganizationMember::query()->whereHas('role', fn ($q) => $q->where('slug', 'instructor'))->count());
        $this->assertSame(1, OrganizationMember::query()->whereHas('role', fn ($q) => $q->where('slug', 'student'))->count());
    }

    /* -------------------------------------------------------------------
     | 2. Giáo viên quản lý học sinh, KHÔNG quản lý được giáo viên
     * -------------------------------------------------------------------*/

    public function test_giao_vien_quan_ly_duoc_hoc_sinh(): void
    {
        $teacher = $this->userWithRole($this->school, 'instructor');
        $classroom = $this->createClassroom($this->school, 'LOP-10A', 'Lớp 10A');

        $this->actingAs($teacher)
            ->post(route('organization.members.store'), [
                'group' => 'students',
                'full_name' => 'Lê Thị D',
                'email' => 'lethid@example.test',
                'role' => 'student',
                'status' => 'active',
                'dob' => '2009-02-20',
                'department_id' => $this->departmentOf($this->school)->getKey(),
                'classes' => [$classroom->code],
            ])
            ->assertRedirect(route('organization.members.index', ['group' => 'students']));

        $this->assertSame(1, OrganizationMember::query()->whereHas('role', fn ($q) => $q->where('slug', 'student'))->count());
    }

    public function test_giao_vien_khong_quan_ly_duoc_giao_vien(): void
    {
        $teacher = $this->userWithRole($this->school, 'instructor');
        $otherTeacher = $this->createMember($this->school, 'GV-01', 'instructor');

        // Tạo giáo viên mới → 403
        $this->actingAs($teacher)
            ->post(route('organization.members.store'), [
                'full_name' => 'Phạm Văn E',
                'email' => 'phamvatne@example.test',
                'role' => 'instructor',
                'status' => 'active',
                'dob' => '1985-06-30',
                'department_id' => $this->departmentOf($this->school)->getKey(),
            ])
            ->assertForbidden();

        // Sửa giáo viên khác → 403
        $this->actingAs($teacher)
            ->put(route('organization.members.update', $otherTeacher), [
                'full_name' => 'Sửa tên giáo viên',
                'role' => 'instructor',
                'status' => 'active',
                'dob' => '1988-04-12',
                'department_id' => $this->departmentOf($this->school)->getKey(),
            ])
            ->assertForbidden();

        // Xoá giáo viên khác → 403
        $this->actingAs($teacher)
            ->delete(route('organization.members.destroy', $otherTeacher))
            ->assertForbidden();
    }

    public function test_giao_vien_khong_duoc_doi_vai_tro_cua_thanh_vien(): void
    {
        $teacher = $this->userWithRole($this->school, 'instructor');
        $student = $this->createMember($this->school, 'HS-01');

        // Không còn route gán vai trò riêng — chỉ còn sửa hồ sơ (và bị chặn).
        $this->actingAs($teacher)
            ->put(route('organization.members.update', $student), [
                'full_name' => 'Đổi vai trò',
                'role' => 'instructor',
                'status' => 'active',
                'dob' => '2009-02-20',
                'department_id' => $this->departmentOf($this->school)->getKey(),
            ])
            ->assertForbidden();
    }

    /* -------------------------------------------------------------------
     | 3. Gán giáo viên vào lớp → tạo teaching_assignments
     * -------------------------------------------------------------------*/

    public function test_giao_vien_duoc_gan_vao_lop_va_tao_duoc_teaching_assignment(): void
    {
        $owner = $this->userWithRole($this->school, 'org-owner');
        $classroom = $this->createClassroom($this->school, 'LOP-10A', 'Lớp 10A');
        $teacher = $this->createMember($this->school, 'GV-01', 'instructor');

        $this->actingAs($owner)
            ->post(route('organization.classes.members.add', $classroom), [
                'member_id' => $teacher->getKey(),
                'role' => 'lecturer',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('teaching_assignments', [
            'organization_id' => $this->school->getKey(),
            'class_id' => $classroom->getKey(),
            'member_id' => $teacher->getKey(),
        ]);

        $this->assertDatabaseHas('class_members', [
            'class_id' => $classroom->getKey(),
            'member_id' => $teacher->getKey(),
            'role' => 'lecturer',
        ]);

        // Gỡ giáo viên khỏi lớp → bản ghi phân công cũng bị xoá.
        $this->actingAs($owner)
            ->delete(route('organization.classes.members.remove', [$classroom, $teacher]))
            ->assertRedirect();

        $this->assertDatabaseMissing('teaching_assignments', [
            'class_id' => $classroom->getKey(),
            'member_id' => $teacher->getKey(),
        ]);
    }

    /* -------------------------------------------------------------------
     | 4. Phạm vi duyệt yêu cầu theo lớp của giáo viên
     * -------------------------------------------------------------------*/

    public function test_giao_vien_chi_duyet_yeu_cau_cua_lop_ho(): void
    {
        $teacherUser = $this->userWithRole($this->school, 'instructor');
        $teacher = $this->createMember($this->school, 'GV-01', 'instructor');
        $teacher->user_id = $teacherUser->getKey();
        $teacher->save();

        $myClass = $this->createClassroom($this->school, 'LOP-10A', 'Lớp 10A');
        $otherClass = $this->createClassroom($this->school, 'LOP-10B', 'Lớp 10B');

        // Giáo viên phụ trách LỚP 10A
        TeachingAssignment::query()->create([
            'organization_id' => $this->school->getKey(),
            'class_id' => $myClass->getKey(),
            'member_id' => $teacher->getKey(),
            'starts_on' => now()->toDateString(),
        ]);

        $student = $this->createMember($this->school, 'HS-01');

        // Yêu cầu thuộc lớp khác → giáo viên không thấy, không duyệt được.
        $foreignSession = $this->createClosedSession($this->school, $otherClass);
        $foreignRecord = AttendanceRecord::query()->create([
            'organization_id' => $this->school->getKey(),
            'session_id' => $foreignSession->getKey(),
            'member_id' => $student->getKey(),
            'status' => 'absent',
            'source' => 'self',
        ]);

        $foreignRequest = AdjustmentRequest::query()->create([
            'organization_id' => $this->school->getKey(),
            'record_id' => $foreignRecord->getKey(),
            'member_id' => $student->getKey(),
            'requested_status' => 'present',
            'current_status' => 'absent',
            'reason' => 'Tôi đã có mặt nhưng bị ghi vắng do lỗi hệ thống.',
            'status' => AdjustmentRequest::STATUS_PENDING,
        ]);

        $this->actingAs($teacherUser)
            ->get(route('organization.adjustments.show', $foreignRequest))
            ->assertNotFound();

        $this->actingAs($teacherUser)
            ->post(route('organization.adjustments.approve', $foreignRequest))
            ->assertNotFound();

        // Yêu cầu thuộc lớp mình phụ trách → duyệt được.
        $ownSession = $this->createClosedSession($this->school, $myClass);
        $ownRecord = AttendanceRecord::query()->create([
            'organization_id' => $this->school->getKey(),
            'session_id' => $ownSession->getKey(),
            'member_id' => $student->getKey(),
            'status' => 'absent',
            'source' => 'self',
        ]);

        $ownRequest = AdjustmentRequest::query()->create([
            'organization_id' => $this->school->getKey(),
            'record_id' => $ownRecord->getKey(),
            'member_id' => $student->getKey(),
            'requested_status' => 'present',
            'current_status' => 'absent',
            'reason' => 'Tôi đã đến lớp nhưng quét QR quá muộn nên bị ghi vắng.',
            'status' => AdjustmentRequest::STATUS_PENDING,
        ]);

        $this->actingAs($teacherUser)
            ->get(route('organization.adjustments.show', $ownRequest))
            ->assertOk();

        $this->actingAs($teacherUser)
            ->post(route('organization.adjustments.approve', $ownRequest))
            ->assertSessionHas('status');

        $this->assertSame(
            AdjustmentRequest::STATUS_APPROVED,
            $ownRequest->fresh()->status,
        );
    }

    public function test_quan_tri_to_chuc_duoc_duyet_moi_yeu_cau(): void
    {
        $admin = $this->userWithRole($this->school, 'dept-head');
        $classroom = $this->createClassroom($this->school, 'LOP-10A', 'Lớp 10A');
        $student = $this->createMember($this->school, 'HS-01');

        $session = $this->createClosedSession($this->school, $classroom);
        $record = AttendanceRecord::query()->create([
            'organization_id' => $this->school->getKey(),
            'session_id' => $session->getKey(),
            'member_id' => $student->getKey(),
            'status' => 'absent',
            'source' => 'self',
        ]);

        $request = AdjustmentRequest::query()->create([
            'organization_id' => $this->school->getKey(),
            'record_id' => $record->getKey(),
            'member_id' => $student->getKey(),
            'requested_status' => 'present',
            'current_status' => 'absent',
            'reason' => 'Tôi đã đến lớp nhưng bị ghi vắng do lỗi hệ thống.',
            'status' => AdjustmentRequest::STATUS_PENDING,
        ]);

        // Quản trị tổ chức không phụ trách lớp nào nhưng có `view-all`.
        $this->actingAs($admin)
            ->get(route('organization.adjustments.show', $request))
            ->assertOk();
    }

    /* -------------------------------------------------------------------
     | 5. Giáo viên duyệt và điều chỉnh sang trạng thái khác
     * -------------------------------------------------------------------*/

    public function test_giao_vien_duyet_va_dieu_chinh_nhe_sang_trang_thai_khac(): void
    {
        $admin = $this->userWithRole($this->school, 'dept-head');
        $classroom = $this->createClassroom($this->school, 'LOP-10A', 'Lớp 10A');
        $student = $this->createMember($this->school, 'HS-01');

        $session = $this->createClosedSession($this->school, $classroom);
        $record = AttendanceRecord::query()->create([
            'organization_id' => $this->school->getKey(),
            'session_id' => $session->getKey(),
            'member_id' => $student->getKey(),
            'status' => 'absent',
            'source' => 'self',
        ]);

        $request = AdjustmentRequest::query()->create([
            'organization_id' => $this->school->getKey(),
            'record_id' => $record->getKey(),
            'member_id' => $student->getKey(),
            'requested_status' => 'present',
            'current_status' => 'absent',
            'reason' => 'Tôi đã đến lớp nhưng bị ghi vắng do lỗi hệ thống.',
            'status' => AdjustmentRequest::STATUS_PENDING,
        ]);

        $this->actingAs($admin)
            ->post(route('organization.adjustments.approve', $request), [
                'approve_mode' => 'adjust',
                'final_status' => 'late',
                'review_note' => 'Có mặt nhưng quét QR muộn, chốt đi muộn.',
            ])
            ->assertSessionHas('status');

        $request->refresh();
        $record->refresh();

        $this->assertSame(AdjustmentRequest::STATUS_APPROVED, $request->status);
        $this->assertSame('present', $request->requested_status);
        $this->assertSame('late', $request->final_status);
        $this->assertTrue($request->wasAdjusted());
        $this->assertSame('late', $record->status);
    }

    public function test_giao_vien_duet_dung_de_xuat_khong_dieu_chinh(): void
    {
        $admin = $this->userWithRole($this->school, 'dept-head');
        $classroom = $this->createClassroom($this->school, 'LOP-10A', 'Lớp 10A');
        $student = $this->createMember($this->school, 'HS-01');

        $session = $this->createClosedSession($this->school, $classroom);
        $record = AttendanceRecord::query()->create([
            'organization_id' => $this->school->getKey(),
            'session_id' => $session->getKey(),
            'member_id' => $student->getKey(),
            'status' => 'absent',
            'source' => 'self',
        ]);

        $request = AdjustmentRequest::query()->create([
            'organization_id' => $this->school->getKey(),
            'record_id' => $record->getKey(),
            'member_id' => $student->getKey(),
            'requested_status' => 'excused',
            'current_status' => 'absent',
            'reason' => 'Xin nghỉ phép có giấy tờ bác sĩ đính kèm.',
            'status' => AdjustmentRequest::STATUS_PENDING,
        ]);

        $this->actingAs($admin)
            ->post(route('organization.adjustments.approve', $request), [
                'approve_mode' => 'approve',
                'review_note' => 'Đã kiểm tra giấy tờ.',
            ])
            ->assertSessionHas('status');

        $request->refresh();
        $record->refresh();

        $this->assertSame('excused', $request->final_status);
        $this->assertFalse($request->wasAdjusted());
        $this->assertSame('excused', $record->status);
    }

    /* -------------------------------------------------------------------
     | 6. Học sinh gửi yêu cầu điều chỉnh khi vắng mặt
     * -------------------------------------------------------------------*/

    public function test_hoc_sinh_gui_yeu_cau_dieu_chinh_khi_vang_mat(): void
    {
        $student = $this->createMember($this->school, 'HS-01');
        $classroom = $this->createClassroom($this->school, 'LOP-10A', 'Lớp 10A');

        $session = $this->createClosedSession($this->school, $classroom);

        AttendanceRecord::query()->create([
            'organization_id' => $this->school->getKey(),
            'session_id' => $session->getKey(),
            'member_id' => $student->getKey(),
            'status' => 'absent',
            'source' => 'self',
        ]);

        $this->actingAs($student->user)
            ->post(route('member.adjustments.store'), [
                'record_id' => AttendanceRecord::query()->firstOrFail()->getKey(),
                'requested_status' => 'present',
                'reason' => 'Tôi đã có mặt nhưng quét QR quá muộn nên bị ghi vắng.',
            ])
            ->assertRedirect(route('member.adjustments.index'));

        $request = AdjustmentRequest::query()->firstOrFail();

        $this->assertSame('present', $request->requested_status);
        $this->assertSame(AdjustmentRequest::STATUS_PENDING, $request->status);
        $this->assertSame((int) $student->getKey(), (int) $request->member_id);
    }

    public function test_hoc_sinh_gui_yeu_cau_cho_phien_da_dong_va_ban_ghi_chua_co(): void
    {
        $student = $this->createMember($this->school, 'HS-01');
        $classroom = $this->createClassroom($this->school, 'LOP-10A', 'Lớp 10A');

        $session = $this->createClosedSession($this->school, $classroom);

        $this->actingAs($student->user)
            ->post(route('member.adjustments.store'), [
                'session_id' => $session->getKey(),
                'requested_status' => 'present',
                'reason' => 'Tôi đã có mặt nhưng quét QR quá muộn nên bị ghi vắng.',
            ])
            ->assertRedirect(route('member.adjustments.index'));

        $this->assertSame(1, AttendanceRecord::query()->count());
        $this->assertSame('absent', AttendanceRecord::query()->firstOrFail()->status);

        $request = AdjustmentRequest::query()->firstOrFail();
        $this->assertSame('present', $request->requested_status);
    }

    /* -------------------------------------------------------------------
     | 6b. Hồi quy: sắp xếp theo ngày phiên (session_date nằm ở bảng khác)
     * -------------------------------------------------------------------*/

    public function test_cong_thanh_vien_sap_xep_theo_ngay_phien_khong_loi(): void
    {
        $student = $this->createMember($this->school, 'HS-01');
        $classroom = $this->createClassroom($this->school, 'LOP-10A', 'Lớp 10A');

        // Hai phiên đã đóng với ngày khác nhau — bản ghi đi muộn/vắng mặt.
        $oldSession = $this->createClosedSession($this->school, $classroom, '2026-01-05');
        $newSession = $this->createClosedSession($this->school, $classroom, '2026-03-09');

        AttendanceRecord::query()->create([
            'organization_id' => $this->school->getKey(),
            'session_id' => $oldSession->getKey(),
            'member_id' => $student->getKey(),
            'status' => 'absent',
            'source' => 'self',
        ]);

        AttendanceRecord::query()->create([
            'organization_id' => $this->school->getKey(),
            'session_id' => $newSession->getKey(),
            'member_id' => $student->getKey(),
            'status' => 'late',
            'source' => 'self',
        ]);

        // `attendance_records` KHÔNG có cột `session_date` — truy vấn phải
        // order qua bảng `attendance_sessions` mà không gây lỗi SQL.
        $this->actingAs($student->user)
            ->get(route('member.portal.index'))
            ->assertOk();

        $this->actingAs($student->user)
            ->get(route('member.adjustments.index'))
            ->assertOk();

        // Thứ tự mới nhất trước.
        $records = AttendanceRecord::query()
            ->where('member_id', $student->getKey())
            ->orderBySessionDateDesc()
            ->get();

        $this->assertSame($newSession->getKey(), $records->first()?->session_id);
        $this->assertSame($oldSession->getKey(), $records->last()?->session_id);
    }

    /* -------------------------------------------------------------------
     | 7. Đăng ký tổ chức mặc định là trường học
     * -------------------------------------------------------------------*/

    public function test_dang_ky_to_chuc_gi_mac_dinh_la_truong_hoc(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk();
        $response->assertSee('value="school" selected', false);

        // Ba loại đăng ký công khai.
        $response->assertSee('value="school"', false);
        $response->assertSee('value="university"', false);
        $response->assertSee('value="other"', false);

        // Loại nội bộ không mở cho đăng ký công khai.
        $response->assertDontSee('value="company"', false);
        $response->assertDontSee('value="training_center"', false);
    }

    public function test_dang_ky_truong_hoc_tao_to_chuc_dung_loai(): void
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

        $this->post(route('register.store'), [
            'organization_name' => 'Trường THPT ABC',
            'organization_type' => 'school',
            'contact_name' => 'Nguyễn Văn A',
            'contact_email' => 'contact@abc.test',
            'admin_name' => 'Hiệu trưởng',
            'admin_email' => 'hieu-truong@abc.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'plan_id' => $plan->getKey(),
            'terms' => '1',
        ])->assertRedirect(route('register.pending'));

        $organization = Organization::query()->where('slug', 'truong-thpt-abc')->firstOrFail();

        $this->assertSame(Organization::TYPE_SCHOOL, $organization->type);
        $this->assertTrue($organization->isSchool());
        $this->assertSame(
            Organization::defaultSchoolSettings(),
            $organization->settings_json,
        );
    }

    public function test_to_chuc_truong_hoc_dung_nhan_truong_hoc(): void
    {
        $this->assertSame('Trường phổ thông', Organization::typeLabel(Organization::TYPE_SCHOOL));
        $this->assertSame('Trường Đại học', Organization::typeLabel(Organization::TYPE_UNIVERSITY));
        $this->assertSame('Trường Cao đẳng', Organization::typeLabel(Organization::TYPE_COLLEGE));
        $this->assertSame('Tổ chức chung', Organization::typeLabel(Organization::TYPE_OTHER));

        $this->assertTrue($this->school->isSchool());
        $this->assertFalse(
            Organization::query()->where('type', 'company')->first()?->isSchool() ?? false
        );
    }

    /* -------------------------------------------------------------------
     | 8. Trang "Lớp của tôi"
     * -------------------------------------------------------------------*/

    public function test_trang_lop_hoc_giang_vien_co_muc_lop_cua_toi(): void
    {
        $teacherUser = $this->userWithRole($this->school, 'instructor');
        $teacher = $this->createMember($this->school, 'GV-01', 'instructor');
        $teacher->user_id = $teacherUser->getKey();
        $teacher->save();

        $myClass = $this->createClassroom($this->school, 'LOP-10A', 'Lớp 10A');
        $otherClass = $this->createClassroom($this->school, 'LOP-10B', 'Lớp 10B');

        TeachingAssignment::query()->create([
            'organization_id' => $this->school->getKey(),
            'class_id' => $myClass->getKey(),
            'member_id' => $teacher->getKey(),
            'starts_on' => now()->toDateString(),
        ]);

        $response = $this->actingAs($teacherUser)->get(route('organization.teaching.index'));

        $response->assertOk();
        $response->assertSee('Lớp 10A');
        $response->assertDontSee('Lớp 10B');
    }

    /* -------------------------------------------------------------------
     | 9. Ma trận quyền mới
     * -------------------------------------------------------------------*/

    public function test_ma_tran_quyen_theo_vai_tro(): void
    {
        $expectations = [
            'org-owner' => ['organization.teachers.manage', 'organization.students.manage', 'organization.teachers.assign'],
            'dept-head' => ['organization.teachers.manage', 'organization.students.manage', 'organization.teachers.assign'],
            'instructor' => ['organization.students.manage'],
            'student' => [],
        ];

        foreach ($expectations as $roleSlug => $permissions) {
            $definition = PermissionCatalog::ORGANIZATION_ROLES[$roleSlug];

            $expanded = PermissionCatalog::expand($definition['permissions']);

            foreach (['organization.teachers.manage', 'organization.students.manage', 'organization.teachers.assign'] as $permission) {
                $shouldHave = in_array($permission, $permissions, true);

                $this->assertSame(
                    $shouldHave,
                    in_array($permission, $expanded, true),
                    "Vai trò {$roleSlug} và quyền {$permission}",
                );
            }
        }
    }
}
