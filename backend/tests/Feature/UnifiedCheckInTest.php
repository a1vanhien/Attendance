<?php

namespace Tests\Feature;

use App\Models\AttendanceMethod;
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
use App\Services\Attendance\SessionCheckInLinkService;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Luồng điểm danh hợp nhất theo phiên (GĐ5).
 *
 * Yêu cầu: thành viên bấm điểm danh một lần, hệ thống tự chạy đúng các bước
 * theo yêu cầu của phiên (GPS / khuôn mặt / QR). Mã QR của giảng viên dẫn
 * tới đường dẫn điểm danh của phiên đó.
 */
class UnifiedCheckInTest extends TestCase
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
            'email' => $roleSlug.'@'.str_replace('-', '', $organization->slug).'.test',
            'organization_id' => $organization->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    protected function createMember(Organization $organization, string $code, ?User $user = null): OrganizationMember
    {
        $user ??= User::factory()->create([
            'email' => strtolower($code).'@'.str_replace('-', '', $organization->slug).'.test',
            'organization_id' => $organization->getKey(),
        ]);

        return OrganizationMember::create([
            'organization_id' => $organization->getKey(),
            'user_id' => $user->getKey(),
            'member_code' => $code,
            'full_name' => 'Thành viên '.$code,
            'status' => 'active',
        ]);
    }

    protected function createSession(Organization $organization, array $attributes = []): AttendanceSession
    {
        $service = app(AttendanceSessionService::class);

        $session = $service->create($organization, array_merge([
            'title' => 'Buổi học hợp nhất',
            'session_date' => now()->toDateString(),
            'start_time' => now()->subMinutes(5),
            'allowed_methods' => ['gps', 'manual'],
        ], $attributes), 1);

        $service->open($session);

        return $session->fresh();
    }

    protected function createFence(Organization $organization, array $attributes = []): GeoFence
    {
        return GeoFence::create(array_merge([
            'organization_id' => $organization->getKey(),
            'name' => 'Trường chính',
            'latitude' => 10.823099,
            'longitude' => 106.629665,
            'radius_m' => 150,
            'max_accuracy_m' => 150,
            'is_active' => true,
        ], $attributes));
    }

    // ---------------------------------------------------------------------
    // Mã QR động — mọi lần truy cập trang điểm danh đều phải có mã hợp lệ
    // ---------------------------------------------------------------------

    /**
     * Phát hành mã QR còn hiệu lực cho phiên.
     */
    protected function qrToken(AttendanceSession $session): string
    {
        return app(SessionCheckInLinkService::class)->issue($session)['token'];
    }

    /**
     * URL trang điểm danh kèm mã QR hợp lệ (giống hệt link trong mã QR).
     */
    protected function checkinUrl(AttendanceSession $session): string
    {
        return route('organization.attendance.member.checkin.session', $session)
            .'?t='.urlencode($this->qrToken($session));
    }

    // ---------------------------------------------------------------------
    // Link điểm danh
    // ---------------------------------------------------------------------

    public function test_link_diem_danh_duoc_tao_va_dung_chu_ky(): void
    {
        $session = $this->createSession($this->orgA);

        $service = app(SessionCheckInLinkService::class);
        $link = $service->issue($session);

        $this->assertStringContainsString(
            route('organization.attendance.member.checkin.session', $session),
            $link['url'],
        );
        $this->assertTrue($service->verify($session, $link['token']));
    }

    public function test_link_diem_danh_giay_va_khong_dung_duoc(): void
    {
        $session = $this->createSession($this->orgA);

        $service = app(SessionCheckInLinkService::class);
        $link = $service->issue($session);

        $this->assertFalse($service->verify($session, 'abc.def'));
        $this->assertFalse($service->verify($session, null));

        // Link của phiên A không dùng được cho phiên B.
        $other = $this->createSession($this->orgA, ['title' => 'Phiên khác']);
        $this->assertFalse($service->verify($other, $link['token']));
    }

    public function test_link_diem_danh_co_thoi_gian_hieu_luc(): void
    {
        $service = app(SessionCheckInLinkService::class);

        // 1) Phiên không có giờ kết thúc -> dùng TTL mặc định của mã QR.
        //
        // Mã QR ĐỘNG có TTL ngắn (mặc định 30s) — giảng viên tuỳ chỉnh
        // được trên màn hình trực tiếp. Link cũ (300s) đã bị thay thế.
        $session = $this->createSession($this->orgA, ['end_time' => null]);
        $link = $service->issue($session);

        $ttl = (int) config('attendance.qr.ttl_seconds', 30);
        $this->assertLessThanOrEqual($ttl + 5, now()->diffInSeconds($link['expires_at'], false));
        $this->assertGreaterThan($ttl - 10, now()->diffInSeconds($link['expires_at'], false));
        $this->assertTrue($service->verify($session, $link['token']));

        // 2) Phiên kết thúc sớm -> link hết hạn không quá thời điểm kết thúc.
        $soon = now()->addMinutes(2);
        $session2 = $this->createSession($this->orgA, [
            'title' => 'Phiên kết thúc sớm',
            'end_time' => $soon,
        ]);
        $link2 = $service->issue($session2);

        $this->assertLessThanOrEqual(
            (int) now()->diffInSeconds($soon, false) + 5,
            now()->diffInSeconds($link2['expires_at'], false),
        );

        // 3) Mã đã hết hạn -> xác thực thất bại.
        $this->travel(($ttl + 10))->seconds();
        $this->assertFalse($service->verify($session, $link['token']));
    }

    public function test_ma_qr_cua_giang_vien_dan_toi_duong_dan_diem_danh(): void
    {
        $instructor = $this->userWithRole($this->orgA, 'instructor');
        $session = $this->createSession($this->orgA, ['allowed_methods' => ['qr', 'manual']]);

        $response = $this->actingAs($instructor)
            ->get('/organization/attendance/live/'.$session->getKey().'/qr')
            ->assertOk()
            ->assertJsonPath('success', true);

        $url = $response->json('data.qr_content');

        $this->assertNotEmpty($url);
        $this->assertStringContainsString('/attendance/check-in/'.$session->getKey(), $url);
        // Mã QR chứa token trong tham số `t` (mô hình mã QR động).
        $this->assertStringContainsString('t=', $url);
    }

    public function test_trang_man_hinh_qr_chi_co_ma_qr_va_thoi_gian_hieu_luc(): void
    {
        $instructor = $this->userWithRole($this->orgA, 'instructor');
        $session = $this->createSession($this->orgA, ['allowed_methods' => ['qr', 'manual']]);

        $response = $this->actingAs($instructor)
            ->get('/organization/attendance/sessions/'.$session->getKey().'/live');

        $response->assertOk();

        // Có mã QR + đồng hồ đếm ngược + thanh trượt TTL + nút toàn màn hình.
        $response->assertSee('id="sap-qr-canvas"', false);
        $response->assertSee('id="sap-qr-countdown"', false);
        $response->assertSee('id="sap-live-ttl-slider"', false);
        $response->assertSee('id="sap-qr-fullscreen"', false);
        $response->assertSee('Thời gian hiệu lực của mã QR', false);

        // ĐÃ BỎ: điểm danh thủ công + thống kê tức thì.
        $response->assertDontSee('Điểm danh thủ công', false);
        $response->assertDontSee('sap-manual-panel', false);
        $response->assertDontSee('Thống kê tức thì', false);
        $response->assertDontSee('Chưa điểm danh', false);
    }

    public function test_trang_man_hinh_qr_ho_tro_bat_toan_man_hinh(): void
    {
        $instructor = $this->userWithRole($this->orgA, 'instructor');
        $session = $this->createSession($this->orgA, ['allowed_methods' => ['qr', 'manual']]);

        // Mở kèm `?fullscreen=1` -> trang tự bật toàn màn hình.
        $response = $this->actingAs($instructor)
            ->get('/organization/attendance/sessions/'.$session->getKey().'/live?fullscreen=1');

        $response->assertOk();
        $response->assertSee('autoFullscreen: true', false);
    }

    // ---------------------------------------------------------------------
    // Trang điểm danh hợp nhất
    // ---------------------------------------------------------------------

    public function test_trang_diem_danh_hop_nhat_dung_theo_yêu_cầu_phiên(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $this->createMember($this->orgA, 'SV001', $user);

        // Phiên GPS -> trang hiện icon trạng thái vị trí (KHÔNG hiện bản đồ,
        // thiết kế gọn cho điện thoại).
        $gpsSession = $this->createSession($this->orgA, ['allowed_methods' => ['gps', 'manual']]);
        $this->createFence($this->orgA);

        $response = $this->actingAs($user)
            ->get($this->checkinUrl($gpsSession));

        $response->assertOk();
        $response->assertSee('sap-gps-state', false);
        $response->assertSee('sap-checkin-locate', false);
        $response->assertDontSee('<geo-map', false);

        // Phiên QR -> trang KHÔNG có ô quét QR (quét bằng camera điện thoại),
        // KHÔNG có mục QR trong checklist các bước kiểm tra.
        $qrSession = $this->createSession($this->orgA, ['allowed_methods' => ['qr', 'manual']]);

        $response = $this->actingAs($user)
            ->get($this->checkinUrl($qrSession));

        $response->assertOk();
        $response->assertDontSee('<qr-scanner', false);
        $response->assertDontSee('<geo-map', false);
        // QR không phải là một bước kiểm tra -> không xuất hiện trong checklist.
        $response->assertDontSee('sap-step-chip', false);
        $response->assertDontSee('sap-step-qr', false);

        // Khi đến từ link đã quét (có mã QR hợp lệ) -> trang vẫn mở bình thường.
        $link = app(SessionCheckInLinkService::class)->issue($qrSession);

        $response = $this->actingAs($user)
            ->get(route('organization.attendance.member.checkin.session', $qrSession).'?t='.urlencode($link['token']));

        $response->assertOk();
        $response->assertSee('id="sap-stage"', false);
    }

    public function test_trang_diem_danh_chi_co_mot_man_hinh_camera(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $this->createMember($this->orgA, 'SV015', $user);

        $session = $this->createSession($this->orgA, [
            'allowed_methods' => ['gps', 'face', 'manual'],
            'gps_latitude' => 10.823099,
            'gps_longitude' => 106.629665,
            'gps_radius_m' => 150,
        ]);

        $response = $this->actingAs($user)
            ->get($this->checkinUrl($session));

        $response->assertOk();

        // Chỉ MỘT màn hình (sap-stage) chứa camera.
        $response->assertSee('id="sap-stage"', false);
        $response->assertSee('<face-capture', false);

        // Icon vị trí được gắn thẳng vào khung camera (shadow DOM) nên không
        // còn khối nút vị trí riêng nổi trên trang.
        $response->assertDontSee('sap-gps-check-float', false);

        // Điểm danh tự động — không cần bấm nút.
        $response->assertSee('id="sap-auto-status"', false);
        $response->assertSee('tryAutoSubmit', false);
        $response->assertSee('mountIcon', false);

        // Không còn khối GPS / camera tách rời (sap-card), không bản đồ.
        $response->assertDontSee('id="sap-step-gps"', false);
        $response->assertDontSee('id="sap-step-face"', false);
        $response->assertDontSee('<geo-map', false);
        $response->assertDontSee('sap-scan-frame video', false);

        // Giao diện rút gọn: không tiêu đề, không checklist các bước, không
        // khối thông tin thành viên — chỉ còn màn hình camera + nút điểm danh.
        $response->assertDontSee('sap-step-chip', false);
        $response->assertDontSee('sap-checkin-steps', false);
        $response->assertDontSee('sap-checkin-fc-start', false);
    }

    public function test_trang_diem_danh_khuon_mat_chi_hien_camera(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $this->createMember($this->orgA, 'SV011', $user);

        $session = $this->createSession($this->orgA, ['allowed_methods' => ['face', 'manual']]);

        $response = $this->actingAs($user)
            ->get($this->checkinUrl($session));

        $response->assertOk();
        // Có màn hình camera.
        $response->assertSee('<face-capture', false);
        $response->assertSee('sap-checkin-capture', false);
        // Không có bản đồ (GPS không được yêu cầu).
        $response->assertDontSee('<geo-map', false);
        // Không có ô nhập toạ độ thủ công.
        $response->assertDontSee('sap-checkin-coords', false);
    }

    public function test_diem_danh_hop_nhat_cho_phep_do_chinh_xac_gps_thong_thuong(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $member = $this->createMember($this->orgA, 'SV013', $user);

        // Phiên có vùng riêng bán kính 150m. GPS điện thoại trong nhà có
        // accuracy ~105m — phải được chấp nhận khi đang đúng vị trí.
        $session = $this->createSession($this->orgA, [
            'allowed_methods' => ['gps', 'manual'],
            'gps_latitude' => 10.823099,
            'gps_longitude' => 106.629665,
            'gps_radius_m' => 150,
        ]);

        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), ['qr_token' => $this->qrToken($session), 
                'latitude' => 10.823100,
                'longitude' => 106.629666,
                'accuracy' => 105,
                'timestamp' => now()->getTimestamp() * 1000,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.methods', ['gps']);

        // GĐ9 (C-05): cột `attendance_records.methods` (CSV) đã bị xoá.
        // Thông tin phương thức giờ nằm ở cột ENUM `method` (phương thức
        // chính) và trong `note` (mô tả các bước đã hoàn tất).
        $record = \App\Models\AttendanceRecord::query()
            ->where('session_id', $session->getKey())
            ->where('member_id', $member->getKey())
            ->firstOrFail();

        $this->assertSame('present', $record->status);
        $this->assertSame('gps', $record->method);
        $this->assertStringContainsString('GPS', (string) $record->note);
    }

    public function test_diem_danh_lai_hoi_sinh_ban_ghi_da_xoa_soft(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $member = $this->createMember($this->orgA, 'SV014', $user);

        $session = $this->createSession($this->orgA, [
            'allowed_methods' => ['gps', 'manual'],
            'gps_latitude' => 10.823099,
            'gps_longitude' => 106.629665,
            'gps_radius_m' => 150,
        ]);

        // Bản ghi cũ đã bị xoá mềm vẫn chiếm unique key
        // `(session_id, member_id)` -> lần điểm danh sau phải hồi sinh nó
        // thay vì ném lỗi "Duplicate entry".
        $record = AttendanceRecord::create([
            'organization_id' => $this->orgA->getKey(),
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'pending',
            'method' => 'gps',
        ]);
        $record->delete();

        $this->assertSoftDeleted('attendance_records', [
            'id' => $record->getKey(),
        ]);

        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), ['qr_token' => $this->qrToken($session), 
                'latitude' => 10.823100,
                'longitude' => 106.629666,
                'accuracy' => 105,
                'timestamp' => now()->getTimestamp() * 1000,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $record->getKey(),
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'present',
            'deleted_at' => null,
        ]);
    }

    public function test_vung_diem_danh_rieng_cua_phien_cho_phep_do_chinh_xac_thong_thuong(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $member = $this->createMember($this->orgA, 'SV012', $user);

        // Phiên có vùng riêng bán kính 200m — GPS điện thoại trong nhà có
        // độ chính xác ~120m vẫn phải được chấp nhận.
        $session = $this->createSession($this->orgA, [
            'allowed_methods' => ['gps', 'manual'],
            'gps_latitude' => 10.823099,
            'gps_longitude' => 106.629665,
            'gps_radius_m' => 200,
        ]);

        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.verify', $session), [
                'latitude' => 10.823100,
                'longitude' => 106.629666,
                'accuracy' => 120,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        // Độ chính xác vượt quá ngưỡng (250m) thì vẫn bị từ chối.
        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.verify', $session), [
                'latitude' => 10.823100,
                'longitude' => 106.629666,
                'accuracy' => 400,
            ])
            ->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'ACCURACY_TOO_LOW');
    }

    public function test_trang_diem_danh_chi_the_phiyen_to_chuc_hien_tai(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $this->createMember($this->orgA, 'SV002', $user);

        $sessionB = $this->createSession($this->orgB, ['allowed_methods' => ['gps', 'manual']]);

        $this->actingAs($user)
            ->get($this->checkinUrl($sessionB))
            ->assertNotFound();
    }

    public function test_link_sai_chu_ky_bi_tu_choi(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $this->createMember($this->orgA, 'SV003', $user);

        $session = $this->createSession($this->orgA, ['allowed_methods' => ['gps', 'manual']]);

        $this->actingAs($user)
            ->get(route('organization.attendance.member.checkin.session', $session).'?t=abc.def')
            ->assertForbidden();
    }

    // ---------------------------------------------------------------------
    // Điểm danh theo yêu cầu của phiên
    // ---------------------------------------------------------------------

    public function test_vao_dược_trang_roi_thi_mqr_het_han_van_diem_danh_duoc(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $member = $this->createMember($this->orgA, 'SV-GRANT', $user);
        $session = $this->createSession($this->orgA, [
            'allowed_methods' => ['gps', 'manual'],
            'gps_latitude' => 10.823099,
            'gps_longitude' => 106.629665,
            'gps_radius_m' => 150,
        ]);

        // 1) Mở trang điểm danh bằng mã QR CÒN HẠN -> vào được.
        $token = $this->qrToken($session);

        $this->actingAs($user)
            ->get(route('organization.attendance.member.checkin.session', $session).'?t='.urlencode($token))
            ->assertOk();

        // 2) Mã QR HẾT HẠN (giảng viên xoay mã / TTL hết) -> nhưng đã vào
        //    được trang rồi nên vẫn điểm danh được bình thường.
        $this->travel(60)->seconds();

        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), [
                'qr_token' => $token,
                'latitude' => 10.823100,
                'longitude' => 106.629666,
                'accuracy' => 12,
                'timestamp' => now()->getTimestamp() * 1000,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.method', 'gps');

        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'present',
        ]);
    }

    public function test_ve_diem_danh_rieng_cho_tung_thanh_vien(): void
    {
        // Hai thành viên khác nhau — email phải khác (userWithRole tạo email
        // theo tên vai trò nên không gọi 2 lần cho cùng vai trò).
        $userA = $this->userWithRole($this->orgA, 'student');
        $userB = User::factory()->create([
            'email' => 'sv-gb@orga.test',
            'organization_id' => $this->orgA->getKey(),
        ]);
        $userB->roles()->attach(
            Role::where('organization_id', $this->orgA->getKey())->where('slug', 'student')->value('id'),
            ['granted_at' => now()],
        );

        $this->createMember($this->orgA, 'SV-GA', $userA);
        $this->createMember($this->orgA, 'SV-GB', $userB);

        $session = $this->createSession($this->orgA, [
            'allowed_methods' => ['gps', 'manual'],
            'gps_latitude' => 10.823099,
            'gps_longitude' => 106.629665,
            'gps_radius_m' => 150,
        ]);
        $token = $this->qrToken($session);

        // A mở trang -> có vé.
        $this->actingAs($userA)
            ->get(route('organization.attendance.member.checkin.session', $session).'?t='.urlencode($token))
            ->assertOk();

        // Mã hết hạn.
        $this->travel(60)->seconds();

        // A có vé -> vẫn điểm danh được.
        $this->actingAs($userA)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), [
                'qr_token' => $token,
                'latitude' => 10.823100,
                'longitude' => 106.629666,
                'accuracy' => 12,
                'timestamp' => now()->getTimestamp() * 1000,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        // B CHƯA vào trang -> không có vé -> mã hết hạn thì bị chặn.
        $this->actingAs($userB)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), [
                'qr_token' => $token,
                'latitude' => 10.823100,
                'longitude' => 106.629666,
                'accuracy' => 12,
                'timestamp' => now()->getTimestamp() * 1000,
            ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'QR_INVALID');
    }

    public function test_chua_vao_trang_thi_ma_qr_het_han_bi_chan(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $this->createMember($this->orgA, 'SV-NOGRANT', $user);

        $session = $this->createSession($this->orgA, [
            'allowed_methods' => ['gps', 'manual'],
            'gps_latitude' => 10.823099,
            'gps_longitude' => 106.629665,
            'gps_radius_m' => 150,
        ]);
        $token = $this->qrToken($session);

        // Mã hết hạn mà CHƯA mở trang -> không vào được.
        $this->travel(60)->seconds();

        $this->actingAs($user)
            ->get(route('organization.attendance.member.checkin.session', $session).'?t='.urlencode($token))
            ->assertStatus(403);

        // Và cũng không điểm danh được.
        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), [
                'qr_token' => $token,
                'latitude' => 10.823100,
                'longitude' => 106.629666,
                'accuracy' => 12,
                'timestamp' => now()->getTimestamp() * 1000,
            ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'QR_INVALID');
    }

    public function test_diem_danh_phien_yeu_cau_gps(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $member = $this->createMember($this->orgA, 'SV004', $user);
        $session = $this->createSession($this->orgA, ['allowed_methods' => ['gps', 'manual']]);
        $this->createFence($this->orgA);

        // Thiếu toạ độ -> phải báo yêu cầu GPS.
        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), ['qr_token' => $this->qrToken($session)])
            ->assertStatus(422)
            ->assertJsonPath('code', 'GPS_REQUIRED');

        // Có toạ độ hợp lệ -> điểm danh thành công.
        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), ['qr_token' => $this->qrToken($session), 
                'latitude' => 10.823100,
                'longitude' => 106.629666,
                'accuracy' => 12,
                'timestamp' => now()->getTimestamp() * 1000,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.method', 'gps')
            ->assertJsonPath('data.status', 'present');

        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'method' => 'gps',
        ]);
    }

    public function test_diem_danh_phien_yeu_cau_qr(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $member = $this->createMember($this->orgA, 'SV005', $user);
        $session = $this->createSession($this->orgA, ['allowed_methods' => ['qr', 'manual']]);

        // Thiếu chữ ký link (chưa quét QR bằng camera điện thoại)
        // -> báo yêu cầu QR. QR là CỔNG vào chứ không phải bước kiểm tra
        // nên `failed_step` là null.
        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), ['qr_token' => $this->qrToken($session)])
            ->assertStatus(422)
            ->assertJsonPath('code', 'QR_REQUIRED')
            ->assertJsonPath('data.failed_step', null);

        // Chữ ký giả -> bị từ chối (backend xác thực HMAC).
        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), ['qr_token' => $this->qrToken($session), 
                'qr_signature' => 'abc.def',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'QR_INVALID');

        // Chữ ký thật (từ link mà thành viên quét) -> điểm danh thành công.
        $link = app(SessionCheckInLinkService::class)->issue($session);

        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), ['qr_token' => $this->qrToken($session), 
                'qr_signature' => $link['signature'],
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.method', 'qr');

        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'method' => 'qr',
            'methods' => 'qr',
        ]);
    }

    public function test_diem_danh_phien_yeu_cau_gps_bi_tu_choi_khi_ngoai_vung(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $member = $this->createMember($this->orgA, 'SV006', $user);
        $session = $this->createSession($this->orgA, ['allowed_methods' => ['gps', 'manual']]);
        $this->createFence($this->orgA);

        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), ['qr_token' => $this->qrToken($session), 
                'latitude' => 10.833099,
                'longitude' => 106.629665,
                'accuracy' => 12,
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'OUT_OF_RANGE');

        $this->assertDatabaseMissing('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
        ]);
    }

    public function test_phien_ket_hop_gps_va_qr_yeu_cau_dieu_kiem_ca_hai(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $member = $this->createMember($this->orgA, 'SV009', $user);
        $session = $this->createSession($this->orgA, ['allowed_methods' => ['gps', 'qr', 'manual']]);
        $this->createFence($this->orgA);

        $issued = app(SessionCheckInLinkService::class)->issue($session);

        // Thiếu chữ ký QR -> CỔNG chặn, chưa chạy bước nào cả.
        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), ['qr_token' => $this->qrToken($session), 
                'latitude' => 10.823100,
                'longitude' => 106.629666,
                'accuracy' => 12,
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'QR_REQUIRED')
            ->assertJsonPath('data.failed_step', null)
            ->assertJsonPath('data.methods', []);

        $this->assertDatabaseMissing('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
        ]);

        // Đủ cả hai -> điểm danh thành công. QR là cổng nên KHÔNG nằm trong
        // danh sách phương thức xác minh, chỉ ghi phương thức thật (gps).
        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), ['qr_token' => $this->qrToken($session), 
                'latitude' => 10.823100,
                'longitude' => 106.629666,
                'accuracy' => 12,
                'qr_signature' => $issued['signature'],
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.methods', ['gps']);

        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'present',
            'methods' => 'gps',
        ]);

        // Chỉ ghi một bản ghi duy nhất.
        $this->assertSame(1, AttendanceRecord::query()
            ->where('session_id', $session->getKey())
            ->where('member_id', $member->getKey())
            ->count());
    }

    public function test_phien_ket_hop_thieu_gps_bi_tu_choi_truoc_khi_den_buoc_qr(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $member = $this->createMember($this->orgA, 'SV010', $user);
        $session = $this->createSession($this->orgA, ['allowed_methods' => ['gps', 'qr', 'manual']]);
        $this->createFence($this->orgA);

        $issued = app(SessionCheckInLinkService::class)->issue($session);

        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), ['qr_token' => $this->qrToken($session), 
                'qr_signature' => $issued['signature'],
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'GPS_REQUIRED')
            ->assertJsonPath('data.failed_step', 'gps');

        $this->assertDatabaseMissing('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
        ]);
    }

    public function test_phien_chi_cho_phep_thu_cong_bi_tu_choi(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $member = $this->createMember($this->orgA, 'SV007', $user);
        $session = $this->createSession($this->orgA, ['allowed_methods' => ['manual']]);

        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), ['qr_token' => $this->qrToken($session)])
            ->assertStatus(422)
            ->assertJsonPath('code', 'NO_METHOD');
    }

    public function test_thanh_vien_to_chuc_khac_khong_diem_danh_duoc(): void
    {
        $userB = $this->userWithRole($this->orgB, 'student');
        $this->createMember($this->orgB, 'SV-B', $userB);

        $session = $this->createSession($this->orgA, ['allowed_methods' => ['gps', 'manual']]);
        $this->createFence($this->orgA);

        $this->actingAs($userB)
            ->get($this->checkinUrl($session))
            ->assertNotFound();
    }

    public function test_diem_danh_lan_thu_hai_bi_tu_choi(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $member = $this->createMember($this->orgA, 'SV008', $user);
        $session = $this->createSession($this->orgA, ['allowed_methods' => ['gps', 'manual']]);
        $this->createFence($this->orgA);

        $payload = [
            'qr_token' => $this->qrToken($session),
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 12,
        ];

        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), $payload)
            ->assertOk()
            ->assertJsonPath('data.redirect_url', route('member.portal.index'));

        // Lần thứ hai trong cùng phiên -> bị chặn.
        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), $payload)
            ->assertStatus(422)
            ->assertJsonPath('code', 'ALREADY_CHECKED_IN')
            ->assertJsonPath('data.already_checked_in', true);

        $this->assertSame(1, AttendanceRecord::query()
            ->where('session_id', $session->getKey())
            ->where('member_id', $member->getKey())
            ->count());
    }

    // ---------------------------------------------------------------------
    // Thông báo trong màn hình camera & tự động nhận diện lại
    // ---------------------------------------------------------------------

    public function test_thong_bao_duoc_hien_trong_man_hinh_camera(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $this->createMember($this->orgA, 'SV020', $user);

        $session = $this->createSession($this->orgA, ['allowed_methods' => ['face', 'manual']]);

        $response = $this->actingAs($user)
            ->get($this->checkinUrl($session));

        $response->assertOk();

        // Thông báo được đẩy vào lớp phủ của camera (setNotice) thay vì
        // hiện ở khối riêng dưới màn hình.
        $response->assertSee('setNotice', false);
        $response->assertSee('capture.setNotice', false);
    }

    public function test_trang_diem_danh_dung_so_lan_nhan_dien_lai_theo_cau_hinh_to_chuc(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $this->createMember($this->orgA, 'SV021', $user);

        AttendanceMethod::create([
            'organization_id' => $this->orgA->getKey(),
            'method' => 'face',
            'is_enabled' => true,
            'is_default' => true,
            'config_json' => ['max_retries' => 5],
        ]);

        $session = $this->createSession($this->orgA, ['allowed_methods' => ['face', 'manual']]);

        $response = $this->actingAs($user)
            ->get($this->checkinUrl($session));

        $response->assertOk();
        $response->assertSee('const faceMaxRetries = 5', false);
    }

    public function test_cai_dat_luu_so_lan_nhan_dien_lai(): void
    {
        $admin = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($admin)
            ->put(route('organization.methods.update'), [
                'enabled' => ['face', 'manual'],
                'default' => 'face',
                'face_max_retries' => 7,
            ])
            ->assertRedirect(route('organization.methods.edit'));

        $this->assertDatabaseHas('attendance_methods', [
            'organization_id' => $this->orgA->getKey(),
            'method' => 'face',
            'is_enabled' => true,
        ]);

        $this->assertSame(7, AttendanceMethod::faceMaxRetries((int) $this->orgA->getKey()));
    }

    public function test_cai_dat_cho_phep_tat_tu_dong_nhan_dien_lai(): void
    {
        $admin = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($admin)
            ->put(route('organization.methods.update'), [
                'enabled' => ['face', 'manual'],
                'face_max_retries' => 0,
            ])
            ->assertRedirect(route('organization.methods.edit'));

        $this->assertSame(0, AttendanceMethod::faceMaxRetries((int) $this->orgA->getKey()));
    }

    public function test_cai_dat_cho_phep_khong_du_so_lan_nhan_dien_lai(): void
    {
        $admin = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($admin)
            ->put(route('organization.methods.update'), [
                'enabled' => ['face', 'manual'],
                'face_max_retries' => 99,
            ])
            ->assertSessionHasErrors('face_max_retries');
    }

    // ---------------------------------------------------------------------
    // Màn hình "ĐÃ ĐIỂM DANH" & chuyển hướng về cổng thành viên
    // ---------------------------------------------------------------------

    public function test_trang_diem_danh_hien_man_hinh_da_diem_danh(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $member = $this->createMember($this->orgA, 'SV030', $user);

        $session = $this->createSession($this->orgA, ['allowed_methods' => ['gps', 'manual']]);
        $this->createFence($this->orgA);

        $this->actingAs($user)
            ->postJson(route('organization.attendance.member.checkin.session.store', $session), ['qr_token' => $this->qrToken($session), 
                'latitude' => 10.823100,
                'longitude' => 106.629666,
                'accuracy' => 12,
            ])
            ->assertOk();

        $response = $this->actingAs($user)
            ->get($this->checkinUrl($session));

        $response->assertOk();
        $response->assertSee('Bạn đã điểm danh phiên này');
        $response->assertSee('Về cổng thành viên');

        // KHÔNG mở camera, KHÔNG tự động điểm danh lại.
        $response->assertDontSee('<face-capture', false);
        $response->assertDontSee('tryAutoSubmit', false);
    }

    public function test_trang_diem_danh_khong_co_dong_huong_dan_trong_camera(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $this->createMember($this->orgA, 'SV031', $user);

        $session = $this->createSession($this->orgA, ['allowed_methods' => ['face', 'manual']]);

        $response = $this->actingAs($user)
            ->get($this->checkinUrl($session));

        $response->assertOk();

        // Dòng hướng dẫn đã bị xoá khỏi camera & không còn lời gọi setHint.
        $response->assertDontSee('setHint', false);
        $response->assertDontSee('sap-hint', false);
        $response->assertDontSee('Đưa khuôn mặt vào khung hình', false);
    }

    // ---------------------------------------------------------------------
    // Mở phiên điểm danh nhanh từ trang Quản lý lớp học
    // ---------------------------------------------------------------------

    public function test_giang_vien_mo_phien_diem_danh_tu_trang_lop_hoc(): void
    {
        $instructor = $this->userWithRole($this->orgA, 'instructor');

        $classroom = ClassRoom::create([
            'organization_id' => $this->orgA->getKey(),
            'code' => 'LOP-NHANH',
            'name' => 'Lớp Mở Nhanh',
            'status' => 'active',
        ]);

        $response = $this->actingAs($instructor)
            ->post(route('organization.classes.attendance.open', $classroom), [
                'title' => 'Buổi học buổi sáng',
                'allowed_methods' => ['qr', 'manual'],
                'late_after_minutes' => 15,
                'gps_radius_m' => 200,
            ]);

        $session = AttendanceSession::query()
            ->where('organization_id', $this->orgA->getKey())
            ->latest('id')
            ->firstOrFail();

        // Chuyển thẳng tới màn hình điểm danh trực tiếp.
        $response->assertRedirect(route('organization.attendance.live.index', $session));

        $this->assertSame('open', $session->status);
        $this->assertSame((int) $classroom->getKey(), (int) $session->class_id);
        $this->assertSame('Buổi học buổi sáng', $session->title);
        $this->assertSame(15, (int) $session->late_after_minutes);
        $this->assertSame(200, (int) $session->gps_radius_m);
        $this->assertContains('qr', $session->allowed_methods);
    }

    public function test_mo_phien_cho_phep_gio_chi_hh_mm(): void
    {
        $instructor = $this->userWithRole($this->orgA, 'instructor');

        $classroom = ClassRoom::create([
            'organization_id' => $this->orgA->getKey(),
            'code' => 'LOP-GIO',
            'name' => 'Lớp Nhập Giờ',
            'status' => 'active',
        ]);

        $this->actingAs($instructor)
            ->post(route('organization.classes.attendance.open', $classroom), [
                'title' => 'Buổi học nhập giờ',
                'session_date' => now()->toDateString(),
                'start_time' => '08:00',
                'end_time' => '09:30',
                'allowed_methods' => ['qr'],
            ])
            ->assertRedirect();

        $session = AttendanceSession::query()
            ->where('organization_id', $this->orgA->getKey())
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(now()->toDateString(), $session->session_date->toDateString());
        $this->assertSame('08:00', $session->start_time->format('H:i'));
        $this->assertSame('09:30', $session->end_time->format('H:i'));
    }

    public function test_trang_lop_hoc_co_nut_mo_phien_diem_danh(): void
    {
        $instructor = $this->userWithRole($this->orgA, 'instructor');

        ClassRoom::create([
            'organization_id' => $this->orgA->getKey(),
            'code' => 'LOP-NUT',
            'name' => 'Lớp Có Nút',
            'status' => 'active',
        ]);

        $response = $this->actingAs($instructor)
            ->get(route('organization.classes.index'));

        $response->assertOk();
        $response->assertSee('Mở phiên', false);
        $response->assertSee('sap-open-session-modal', false);
    }

    public function test_khong_mo_phien_duoc_khi_thieu_quyen(): void
    {
        $student = $this->userWithRole($this->orgA, 'student');

        $classroom = ClassRoom::create([
            'organization_id' => $this->orgA->getKey(),
            'code' => 'LOP-KO-QUYEN',
            'name' => 'Lớp Không Quyền',
            'status' => 'active',
        ]);

        $this->actingAs($student)
            ->post(route('organization.classes.attendance.open', $classroom), [])
            ->assertForbidden();

        $this->assertSame(0, AttendanceSession::query()->count());
    }

    // ---------------------------------------------------------------------
    // Banner điểm danh + đồng hồ đếm ngược trên cổng thành viên
    // ---------------------------------------------------------------------

    public function test_banner_diem_danh_co_dong_ho_dem_nguoc_tren_cong_thanh_vien(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $member = $this->createMember($this->orgA, 'SV032', $user);

        $classroom = ClassRoom::create([
            'organization_id' => $this->orgA->getKey(),
            'code' => 'LOP-BANNER',
            'name' => 'Lớp Có Banner',
            'status' => 'active',
        ]);

        $classroom->members()->attach($member->getKey(), ['role' => 'student', 'joined_at' => now()]);

        $session = $this->createSession($this->orgA, [
            'class_id' => $classroom->getKey(),
            'title' => 'Buổi học cần điểm danh',
            'allowed_methods' => ['qr', 'manual'],
            'late_after_minutes' => 10,
        ]);

        $response = $this->actingAs($user)->get(route('member.portal.index'));

        $response->assertOk();
        $response->assertSee('sap-checkin-banner', false);
        $response->assertSee('Buổi học cần điểm danh');
        $response->assertSee('ĐIỂM DANH NGAY');
        $response->assertSee('data-late-deadline', false);
        $response->assertSee('data-countdown', false);

        // Đồng hồ đếm ngược dựa trên mốc muộn của phiên.
        $response->assertSee((string) $session->lateThreshold()->getTimestamp(), false);
    }

    public function test_banner_khong_hien_khi_thanh_vien_da_diem_danh(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $member = $this->createMember($this->orgA, 'SV033', $user);

        $classroom = ClassRoom::create([
            'organization_id' => $this->orgA->getKey(),
            'code' => 'LOP-DA-DANH',
            'name' => 'Lớp Đã Điểm Danh',
            'status' => 'active',
        ]);

        $classroom->members()->attach($member->getKey(), ['role' => 'student', 'joined_at' => now()]);

        $session = $this->createSession($this->orgA, [
            'class_id' => $classroom->getKey(),
            'allowed_methods' => ['qr', 'manual'],
        ]);

        AttendanceRecord::query()->updateOrCreate([
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
        ], [
            'organization_id' => $this->orgA->getKey(),
            'status' => 'present',
            'method' => 'qr',
            'source' => 'self',
            'checked_in_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('member.portal.index'));

        $response->assertOk();
        $response->assertDontSee('sap-checkin-banner-title', false);
        $response->assertDontSee('ĐIỂM DANH NGAY', false);
    }
}
