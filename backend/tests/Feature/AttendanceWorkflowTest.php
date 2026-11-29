<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassRoom;
use App\Models\GeoFence;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Attendance\AttendanceSessionService;
use App\Services\Attendance\QrTokenService;
use App\Services\Biometric\FaceEnrollmentService;
use App\Support\Navigation;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Kiểm tra tổng hợp tính năng điểm danh & phân quyền menu (GĐ9 — bổ sung).
 *
 * Bọc 4 phương thức điểm danh:
 *  1. QR   — thành viên quét mã trên màn hình giảng viên.
 *  2. GPS  — thành viên điểm danh trong vùng địa lý cho phép.
 *  3. Face — thành viên nhận diện khuôn mặt.
 *  4. Manual — giảng viên ghi trạng thái thủ công (bắt buộc có lý do).
 *
 * Kèm kiểm tra menu theo mô hình 4 tầng: Super Admin → Quản trị tổ chức →
 * Giảng viên → Sinh viên.
 */
class AttendanceWorkflowTest extends TestCase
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
            'email' => $roleSlug.'.'.uniqid().'@'.str_replace('-', '', $organization->slug).'.test',
            'organization_id' => $organization->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    protected function createMember(Organization $organization, string $code): OrganizationMember
    {
        $user = User::factory()->create([
            'email' => strtolower($code).'.'.uniqid().'@'.str_replace('-', '', $organization->slug).'.test',
            'organization_id' => $organization->getKey(),
        ]);

        $member = OrganizationMember::create([
            'organization_id' => $organization->getKey(),
            'user_id' => $user->getKey(),
            'member_code' => $code,
            'full_name' => 'Thành viên '.$code,
            'status' => 'active',
        ]);

        // Thành viên luôn có vai trò `student` trong tổ chức.
        $this->attachStudentRole($user, $organization);

        return $member;
    }

    /**
     * Gán vai trò `student` chuẩn cho tài khoản thành viên.
     */
    protected function attachStudentRole(User $user, Organization $organization): Role
    {
        $definition = PermissionCatalog::ORGANIZATION_ROLES['student'];

        $role = Role::updateOrCreate(
            ['organization_id' => $organization->getKey(), 'slug' => 'student'],
            [
                'name' => $definition['name'],
                'is_system' => true,
                'hierarchy_level' => $definition['level'],
            ]
        );

        $names = PermissionCatalog::expand($definition['permissions']);
        $role->permissions()->sync(Permission::whereIn('name', $names)->pluck('id')->all());

        $user->roles()->syncWithoutDetaching([$role->getKey() => ['granted_at' => now()]]);

        return $role;
    }

    /**
     * Tạo lớp + gán thành viên vào lớp (vai trò `student` trong pivot).
     */
    protected function createClassWithMember(Organization $organization, OrganizationMember $member): ClassRoom
    {
        $classroom = ClassRoom::create([
            'organization_id' => $organization->getKey(),
            'code' => 'C'.uniqid(),
            'name' => 'Lớp kiểm thử',
            'status' => 'active',
        ]);

        $classroom->members()->attach($member->getKey(), [
            'role' => 'student',
            'joined_at' => now(),
        ]);

        return $classroom;
    }

    /**
     * @return array{0: AttendanceSession, 1: AttendanceSessionService}
     */
    protected function createSession(Organization $organization, array $attributes = []): array
    {
        $service = app(AttendanceSessionService::class);

        $session = $service->create($organization, array_merge([
            'title' => 'Buổi học kiểm thử',
            'session_date' => now()->toDateString(),
            'start_time' => now()->subMinutes(5),
            'allowed_methods' => ['qr', 'gps', 'face', 'manual'],
        ], $attributes), 1);

        return [$session, $service];
    }

    protected function fakeAiSuccess(): void
    {
        Http::fake([
            '*/api/v1/enroll' => Http::response([
                'success' => true,
                'data' => [
                    'embedding' => array_fill(0, 4, 0.5),
                    'embedding_size' => 4,
                    'quality_score' => 0.9,
                    'liveness_passed' => true,
                    'latency_ms' => 42,
                ],
            ]),
            '*/api/v1/verify' => Http::response([
                'success' => true,
                'data' => [
                    'verified' => true,
                    'similarity' => 0.87,
                    'quality_score' => 0.9,
                    'latency_ms' => 38,
                ],
            ]),
            '*/api/v1/liveness' => Http::response([
                'success' => true,
                'data' => [
                    'liveness_passed' => true,
                    'reason' => 'OK',
                    'scores' => ['blink' => 2, 'motion' => 0.4, 'replay' => false],
                ],
            ]),
        ]);
    }

    // ---------------------------------------------------------------------
    // 1. Điểm danh bằng QR
    // ---------------------------------------------------------------------

    public function test_diem_danh_qr_thanh_cong_qua_giao_dien(): void
    {
        $member = $this->createMember($this->orgA, 'SV-QR');
        $classroom = $this->createClassWithMember($this->orgA, $member);

        [$session, $sessions] = $this->createSession($this->orgA, ['class_id' => $classroom->getKey()]);
        $sessions->open($session);

        // Giảng viên phát hành mã QR.
        $instructor = $this->userWithRole($this->orgA, 'instructor');

        $qrResponse = $this->actingAs($instructor)
            ->get('/organization/attendance/live/'.$session->getKey().'/qr')
            ->assertOk()
            ->assertJsonPath('success', true);

        $token = $qrResponse->json('data.token');

        $this->assertNotEmpty($token);

        // Sinh viên quét mã.
        $student = $member->user->fresh();

        $response = $this->actingAs($student)
            ->post('/organization/attendance/check-in', ['token' => $token])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'present');

        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'present',
            'method' => 'qr',
        ]);
    }

    public function test_diem_danh_qr_quet_lai_ma_da_dung_bi_tu_choi(): void
    {
        $member = $this->createMember($this->orgA, 'SV-QR');
        $classroom = $this->createClassWithMember($this->orgA, $member);

        [$session, $sessions] = $this->createSession($this->orgA, ['class_id' => $classroom->getKey()]);
        $sessions->open($session);

        $issued = app(QrTokenService::class)->issue($session);
        $student = $member->user->fresh();

        $this->actingAs($student)
            ->post('/organization/attendance/check-in', ['token' => $issued['token']])
            ->assertOk()
            ->assertJsonPath('success', true);

        // Quét lại cùng mã -> phải bị từ chối (chống phát lại).
        $this->actingAs($student)
            ->post('/organization/attendance/check-in', ['token' => $issued['token']])
            ->assertStatus(422)
            ->assertJsonPath('code', 'QR_REPLAY');
    }

    public function test_sinh_vien_khong_diem_danh_duoc_vao_phien_to_chuc_khac(): void
    {
        $memberA = $this->createMember($this->orgA, 'SV-A');
        $classroomA = $this->createClassWithMember($this->orgA, $memberA);

        [$sessionA, $sessionsA] = $this->createSession($this->orgA, ['class_id' => $classroomA->getKey()]);
        $sessionsA->open($sessionA);

        $issued = app(QrTokenService::class)->issue($sessionA);

        // Thành viên của tổ chức B dùng mã QR của tổ chức A.
        $memberB = $this->createMember($this->orgB, 'SV-B');
        $studentB = $memberB->user->fresh();

        // Token của tổ chức A không nhìn thấy được trong ngữ cảnh tenant B
        // (scope tenant của `qr_tokens`) -> bị từ chối, không ghi bản ghi.
        $this->actingAs($studentB)
            ->post('/organization/attendance/check-in', ['token' => $issued['token']])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertDatabaseMissing('attendance_records', [
            'session_id' => $sessionA->getKey(),
            'member_id' => $memberB->getKey(),
        ]);
    }

    // ---------------------------------------------------------------------
    // 2. Điểm danh bằng GPS
    // ---------------------------------------------------------------------

    public function test_diem_danh_gps_thanh_cong_qua_giao_dien(): void
    {
        $member = $this->createMember($this->orgA, 'SV-GPS');
        $classroom = $this->createClassWithMember($this->orgA, $member);

        GeoFence::create([
            'organization_id' => $this->orgA->getKey(),
            'name' => 'Khuôn viên trường',
            'latitude' => 10.7769,
            'longitude' => 106.7009,
            'radius_m' => 200,
            'max_accuracy_m' => 50,
            'is_default' => true,
            'is_active' => true,
        ]);

        [$session, $sessions] = $this->createSession($this->orgA, ['class_id' => $classroom->getKey()]);
        $sessions->open($session);

        $student = $member->user->fresh();

        $response = $this->actingAs($student)
            ->post('/organization/attendance/gps/check-in', [
                'session_id' => $session->getKey(),
                'latitude' => 10.7770,
                'longitude' => 106.7010,
                'accuracy' => 15,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'present',
            'method' => 'gps',
        ]);

        $this->assertLessThanOrEqual(200, (int) $response->json('data.distance_m'));
    }

    public function test_diem_danh_gps_ngoai_vung_bi_tu_choi(): void
    {
        $member = $this->createMember($this->orgA, 'SV-GPS');
        $classroom = $this->createClassWithMember($this->orgA, $member);

        GeoFence::create([
            'organization_id' => $this->orgA->getKey(),
            'name' => 'Khuôn viên trường',
            'latitude' => 10.7769,
            'longitude' => 106.7009,
            'radius_m' => 100,
            'max_accuracy_m' => 50,
            'is_default' => true,
            'is_active' => true,
        ]);

        [$session, $sessions] = $this->createSession($this->orgA, ['class_id' => $classroom->getKey()]);
        $sessions->open($session);

        $student = $member->user->fresh();

        $this->actingAs($student)
            ->post('/organization/attendance/gps/check-in', [
                'session_id' => $session->getKey(),
                'latitude' => 11.2000,
                'longitude' => 107.1000,
                'accuracy' => 20,
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'OUT_OF_RANGE');

        $this->assertDatabaseMissing('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'present',
        ]);
    }

    public function test_diem_danh_gps_voi_vi_tri_gia_lap_bi_tu_choi(): void
    {
        $member = $this->createMember($this->orgA, 'SV-GPS');
        $classroom = $this->createClassWithMember($this->orgA, $member);

        [$session, $sessions] = $this->createSession($this->orgA, ['class_id' => $classroom->getKey()]);
        $sessions->open($session);

        $student = $member->user->fresh();

        $this->actingAs($student)
            ->post('/organization/attendance/gps/check-in', [
                'session_id' => $session->getKey(),
                'latitude' => 10.7769,
                'longitude' => 106.7009,
                'accuracy' => 12,
                'is_mocked' => true,
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'MOCK_LOCATION');
    }

    // ---------------------------------------------------------------------
    // 3. Điểm danh bằng khuôn mặt
    // ---------------------------------------------------------------------

    public function test_diem_danh_bang_khuon_mat_thanh_cong_qua_giao_dien(): void
    {
        $this->fakeAiSuccess();

        $member = $this->createMember($this->orgA, 'SV-FACE');
        $classroom = $this->createClassWithMember($this->orgA, $member);

        [$session, $sessions] = $this->createSession($this->orgA, ['class_id' => $classroom->getKey()]);
        $sessions->open($session);

        $student = $member->user->fresh();

        // Đăng ký khuôn mặt trước.
        $this->actingAs($student)
            ->post('/organization/biometric/face', [
                'samples' => ['a', 'b', 'c'],
                'liveness_frames' => ['l1'],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $r = $this->actingAs($student)
            ->post('/organization/attendance/face-check-in', [
                'session_id' => $session->getKey(),
                'image' => 'image-data',
                'liveness_frames' => ['f1'],
            ]);
        $r->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'present',
            'method' => 'face',
        ]);
    }

    public function test_diem_danh_bang_khuon_mat_khong_dang_ky_bi_tu_choi(): void
    {
        $this->fakeAiSuccess();

        $member = $this->createMember($this->orgA, 'SV-FACE');
        $classroom = $this->createClassWithMember($this->orgA, $member);

        [$session, $sessions] = $this->createSession($this->orgA, ['class_id' => $classroom->getKey()]);
        $sessions->open($session);

        $student = $member->user->fresh();

        $this->actingAs($student)
            ->post('/organization/attendance/face-check-in', [
                'session_id' => $session->getKey(),
                'image' => 'image-data',
                'liveness_frames' => ['f1'],
            ])
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------------
    // 4. Điểm danh thủ công
    // ---------------------------------------------------------------------

    public function test_man_hinh_chi_tiet_phien_cho_phep_ghi_diem_danh_thu_cong(): void
    {
        $instructor = $this->userWithRole($this->orgA, 'instructor');

        [$session, $sessions] = $this->createSession($this->orgA);
        $sessions->open($session);

        $this->actingAs($instructor)
            ->get('/organization/attendance/sessions/'.$session->getKey())
            ->assertOk()
            ->assertSee('Ghi điểm danh thủ công');
    }

    public function test_trang_chi_tiet_phien_ghi_diem_danh_thu_cong_ngay_trong_trang(): void
    {
        $member = $this->createMember($this->orgA, 'SV-MANUAL');
        $classroom = $this->createClassWithMember($this->orgA, $member);

        [$session, $sessions] = $this->createSession($this->orgA, ['class_id' => $classroom->getKey()]);
        $sessions->open($session);

        $instructor = $this->userWithRole($this->orgA, 'instructor');

        // Trang chi tiết phiên có panel ghi điểm danh thủ công + danh sách thành viên.
        $this->actingAs($instructor)
            ->get('/organization/attendance/sessions/'.$session->getKey())
            ->assertOk()
            ->assertSee('Ghi điểm danh thủ công')
            ->assertSee($member->full_name)
            ->assertSee(route('organization.attendance.records.manual', $session), false);

        // Ghi điểm ngay từ trang chi tiết phiên.
        $this->actingAs($instructor)
            ->post(route('organization.attendance.records.manual', $session), [
                'member_id' => $member->getKey(),
                'status' => 'present',
                'reason' => 'Có mặt, điểm danh tại lớp.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'present',
        ]);
    }

    public function test_sinh_vien_khong_thay_man_hinh_ghi_diem_danh_thu_cong(): void
    {
        $member = $this->createMember($this->orgA, 'SV-MANUAL');
        $student = $member->user->fresh();

        [$session, $sessions] = $this->createSession($this->orgA);
        $sessions->open($session);

        $this->actingAs($student)
            ->get('/organization/attendance/sessions/'.$session->getKey())
            ->assertForbidden();
    }

    public function test_giang_vien_ghi_diem_danh_thu_cong_thanh_cong(): void
    {
        $member = $this->createMember($this->orgA, 'SV-MANUAL');
        $classroom = $this->createClassWithMember($this->orgA, $member);

        [$session, $sessions] = $this->createSession($this->orgA, ['class_id' => $classroom->getKey()]);
        $sessions->open($session);

        $instructor = $this->userWithRole($this->orgA, 'instructor');

        $this->actingAs($instructor)
            ->post('/organization/attendance/sessions/'.$session->getKey().'/records/manual', [
                'member_id' => $member->getKey(),
                'status' => 'excused',
                'reason' => 'Có giấy xác nhận của khoa.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'excused',
            'method' => 'manual',
            'source' => 'instructor',
        ]);

        // Phải ghi log thay đổi.
        $this->assertDatabaseHas('attendance_record_logs', [
            'record_id' => AttendanceRecord::query()
                ->where('session_id', $session->getKey())
                ->where('member_id', $member->getKey())
                ->value('id'),
            'to_status' => 'excused',
            'reason' => 'Có giấy xác nhận của khoa.',
        ]);
    }

    public function test_diem_danh_thu_cong_thieu_ly_do_bi_tu_choi(): void
    {
        $member = $this->createMember($this->orgA, 'SV-MANUAL');
        $classroom = $this->createClassWithMember($this->orgA, $member);

        [$session, $sessions] = $this->createSession($this->orgA, ['class_id' => $classroom->getKey()]);
        $sessions->open($session);

        $instructor = $this->userWithRole($this->orgA, 'instructor');

        $this->actingAs($instructor)
            ->post('/organization/attendance/sessions/'.$session->getKey().'/records/manual', [
                'member_id' => $member->getKey(),
                'status' => 'present',
            ])
            ->assertSessionHasErrors('reason');

        $this->assertDatabaseMissing('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'present',
        ]);
    }

    public function test_diem_danh_thu_cong_vao_phien_to_chuc_khac_bi_404(): void
    {
        $memberA = $this->createMember($this->orgA, 'SV-A');
        [$sessionB, $sessionsB] = $this->createSession($this->orgB);
        $sessionsB->open($sessionB);

        $instructor = $this->userWithRole($this->orgA, 'instructor');

        $this->actingAs($instructor)
            ->post('/organization/attendance/sessions/'.$sessionB->getKey().'/records/manual', [
                'member_id' => $memberA->getKey(),
                'status' => 'present',
                'reason' => 'Cố ghi nhầm phiên',
            ])
            ->assertNotFound();
    }

    public function test_man_hinh_chi_tiet_phien_hien_thi_danh_sach_thanh_vien(): void
    {
        $member = $this->createMember($this->orgA, 'SV-MANUAL');
        $classroom = $this->createClassWithMember($this->orgA, $member);

        [$session, $sessions] = $this->createSession($this->orgA, ['class_id' => $classroom->getKey()]);
        $sessions->open($session);

        $instructor = $this->userWithRole($this->orgA, 'instructor');

        $this->actingAs($instructor)
            ->get('/organization/attendance/sessions/'.$session->getKey())
            ->assertOk()
            ->assertSee('Thành viên '.$member->member_code)
            ->assertSee('Ghi điểm danh');
    }

    // ---------------------------------------------------------------------
    // Phân quyền menu
    // ---------------------------------------------------------------------

    /**
     * @return array<int, string>
     */
    protected function menuRoutes(?User $user): array
    {
        $routes = [];

        foreach (Navigation::forUser($user) as $section) {
            foreach ($section['items'] as $group) {
                foreach ($group['items'] ?? [] as $item) {
                    if (isset($item['route'])) {
                        $routes[] = $item['route'];
                    }
                }

                if (isset($group['route'])) {
                    $routes[] = $group['route'];
                }
            }
        }

        return $routes;
    }

    public function test_menu_sinh_vien_khong_co_phan_diem_danh_quan_tri(): void
    {
        $student = $this->userWithRole($this->orgA, 'student');
        $routes = $this->menuRoutes($student);

        // Sinh viên chỉ có cổng thành viên + báo cáo cá nhân.
        $this->assertContains('member.portal.index', $routes);
        $this->assertContains('member.history.index', $routes);
        $this->assertContains('reports.overview', $routes);

        // Hộp thư & Hồ sơ của tôi nằm ở menu tài khoản (góc trên phải).
        $this->assertNotContains('notifications.index', $routes);
        $this->assertNotContains('account.settings', $routes);

        // KHÔNG có menu quản trị / điểm danh phía giảng viên.
        $this->assertNotContains('organization.attendance.sessions.index', $routes);
        $this->assertNotContains('organization.members.index', $routes);
        $this->assertNotContains('organization.roles.index', $routes);
        $this->assertNotContains('organization.attendance.geo-fences.index', $routes);
        $this->assertNotContains('organization.subscription.index', $routes);
    }

    public function test_menu_giang_vien_co_diem_danh_nhung_khong_co_quan_tri_to_chuc(): void
    {
        $instructor = $this->userWithRole($this->orgA, 'instructor');
        $routes = $this->menuRoutes($instructor);

        // Giảng viên quản lý được lớp & điểm danh.
        $this->assertContains('organization.attendance.sessions.index', $routes);
        $this->assertContains('organization.teaching.index', $routes);
        $this->assertContains('organization.teaching-courses.index', $routes);
        $this->assertContains('organization.members.index', $routes);
        $this->assertContains('reports.overview', $routes);

        // KHÔNG quản lý được tài khoản quản trị, thương hiệu, bảo mật, gói dịch vụ.
        $this->assertNotContains('organization.branding.edit', $routes);
        $this->assertNotContains('organization.security.edit', $routes);
        $this->assertNotContains('organization.subscription.index', $routes);
        $this->assertNotContains('organization.attendance.geo-fences.index', $routes);
        $this->assertNotContains('organization.notifications.index', $routes);

        // KHÔNG thấy menu quản trị tổ chức (Khoa/Phòng ban, Vai trò & Quyền).
        $this->assertNotContains('organization.departments.index', $routes);
        $this->assertNotContains('organization.roles.index', $routes);
    }

    public function test_menu_quan_tri_to_chuc_day_du(): void
    {
        $admin = $this->userWithRole($this->orgA, 'org-owner');
        $routes = $this->menuRoutes($admin);

        $this->assertContains('organization.settings.index', $routes);
        $this->assertContains('organization.subscription.index', $routes);
        $this->assertContains('organization.attendance.geo-fences.index', $routes);
        $this->assertContains('reports.overview', $routes);

        // Các trang cấu hình đã gộp vào hub "Cài đặt tổ chức".
        $this->assertNotContains('organization.profile.edit', $routes);
        $this->assertNotContains('organization.branding.edit', $routes);
        $this->assertNotContains('organization.security.edit', $routes);
        $this->assertNotContains('organization.methods.edit', $routes);
        $this->assertNotContains('organization.roles.index', $routes);
        $this->assertNotContains('organization.departments.index', $routes);
        $this->assertNotContains('organization.notifications.index', $routes);

        // Menu đã gộp: không còn mục trùng lặp.
        $this->assertNotContains('organization.teachers.index', $routes);
        $this->assertNotContains('organization.students.index', $routes);
        $this->assertNotContains('organization.invitations.index', $routes);
        $this->assertNotContains('organization.accounts.index', $routes);
        $this->assertNotContains('organization.attendance.manual.index', $routes);
        $this->assertNotContains('reports.exports.index', $routes);
        $this->assertNotContains('reports.snapshots.index', $routes);
    }

    public function test_menu_khong_chua_route_khong_ton_tai(): void
    {
        $users = [
            $this->userWithRole($this->orgA, 'org-owner'),
            $this->userWithRole($this->orgA, 'dept-head'),
            $this->userWithRole($this->orgA, 'instructor'),
            $this->userWithRole($this->orgA, 'student'),
        ];

        foreach ($users as $user) {
            foreach ($this->menuRoutes($user) as $route) {
                $this->assertTrue(
                    \Illuminate\Support\Facades\Route::has($route),
                    "Route [{$route}] không tồn tại (vai trò: {$user->email})."
                );
            }
        }
    }
}
