<?php

namespace Tests\Feature;

use App\Events\RecordCheckedIn;
use App\Jobs\AggregateQuotaCounters;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\GeoFence;
use App\Models\LocationCheck;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SubscriptionUsage;
use App\Models\User;
use App\Services\Attendance\AttendanceCheckInService;
use App\Services\Attendance\AttendanceSessionService;
use App\Services\Attendance\GeoFenceService;
use App\Services\Subscription\QuotaService;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Kiểm tra module GPS & realtime (Giai đoạn 5).
 *
 * Trọng tâm:
 *  1. `GeoFenceService` — khoảng cách Haversine, chọn fence, kiểm tra bán kính.
 *  2. Phát hiện GPS giả lập (mock provider, emulator, độ chính xác phi lý).
 *  3. Điểm danh bằng GPS (hợp lệ / ngoài vùng / giả lập / idempotent).
 *  4. Cô lập tenant — không dùng được fence của tổ chức khác.
 *  5. Realtime — event `RecordCheckedIn` được phát khi có bản ghi mới.
 *  6. Phân quyền — endpoint quản lý vị trí & cổng GPS.
 */
class GpsAttendanceTest extends TestCase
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
            'title' => 'Buổi học GPS',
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
            'max_accuracy_m' => 50,
            'is_active' => true,
        ], $attributes));
    }

    // ---------------------------------------------------------------------
    // Haversine & chọn fence
    // ---------------------------------------------------------------------

    public function test_khoang_cach_haversine_tinh_dung(): void
    {
        $service = app(GeoFenceService::class);

        // Hà Nội -> TP.HCM ~ 1.138.000 mét (đường thẳng trên bán cầu).
        $distance = $service->distanceMeters(21.028511, 105.804817, 10.823099, 106.629665);

        $this->assertGreaterThan(1_100_000, $distance);
        $this->assertLessThan(1_180_000, $distance);

        // Cùng một điểm -> 0.
        $this->assertEqualsWithDelta(
            0.0,
            $service->distanceMeters(10.0, 106.0, 10.0, 106.0),
            0.001
        );
    }

    public function test_chon_fence_ua_tien_theo_vung_chua_vi_tri(): void
    {
        $service = app(GeoFenceService::class);

        $this->createFence($this->orgA, [
            'name' => 'Rộng',
            'latitude' => 10.823099,
            'longitude' => 106.629665,
            'radius_m' => 1000,
        ]);

        $this->createFence($this->orgA, [
            'name' => 'Chặt',
            'latitude' => 10.823150,
            'longitude' => 106.629700,
            'radius_m' => 50,
        ]);

        $fence = $service->resolveFence((int) $this->orgA->getKey(), 10.823120, 106.629680);

        $this->assertNotNull($fence);
        $this->assertSame('Chặt', $fence->name);
    }

    public function test_fence_cua_to_chuc_khac_bi_loai(): void
    {
        $service = app(GeoFenceService::class);

        $this->createFence($this->orgB, [
            'name' => 'Vị trí B',
            'latitude' => 10.823099,
            'longitude' => 106.629665,
        ]);

        $this->assertNull($service->resolveFence((int) $this->orgA->getKey(), 10.823099, 106.629665));
    }

    // ---------------------------------------------------------------------
    // Kiểm tra vị trí
    // ---------------------------------------------------------------------

    public function test_vi_tri_trong_vung_duoc_chap_nhan(): void
    {
        $service = app(GeoFenceService::class);

        $this->createFence($this->orgA);

        $result = $service->verifyPosition([
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 15,
            'timestamp' => now()->getTimestamp() * 1000,
        ], (int) $this->orgA->getKey());

        $this->assertTrue($result['ok']);
        $this->assertSame('OK', $result['code']);
        $this->assertLessThan(20, $result['distance_m']);
    }

    public function test_vi_tri_ngoai_vung_bi_tu_choi(): void
    {
        $service = app(GeoFenceService::class);

        $this->createFence($this->orgA);

        // ~ 1.1 km về phía bắc -> ngoài bán kính 150m.
        $result = $service->verifyPosition([
            'latitude' => 10.833099,
            'longitude' => 106.629665,
            'accuracy' => 10,
            'timestamp' => now()->getTimestamp() * 1000,
        ], (int) $this->orgA->getKey());

        $this->assertFalse($result['ok']);
        $this->assertSame('OUT_OF_RANGE', $result['code']);
        $this->assertGreaterThan(150, $result['distance_m']);
    }

    public function test_to_chuc_chua_cau_hinh_vi_tri_bi_tu_choi(): void
    {
        $service = app(GeoFenceService::class);

        $result = $service->verifyPosition([
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 15,
        ], (int) $this->orgA->getKey());

        $this->assertFalse($result['ok']);
        $this->assertSame('NO_GEOFENCE', $result['code']);
    }

    public function test_do_chinh_xac_qua_thap_bi_tu_choi(): void
    {
        $service = app(GeoFenceService::class);

        $this->createFence($this->orgA);

        $result = $service->verifyPosition([
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 120,
        ], (int) $this->orgA->getKey());

        $this->assertFalse($result['ok']);
        $this->assertSame('ACCURACY_TOO_LOW', $result['code']);
    }

    // ---------------------------------------------------------------------
    // Phát hiện GPS giả lập
    // ---------------------------------------------------------------------

    public function test_phat_hien_gps_gia_lap_khi_client_bao(): void
    {
        $service = app(GeoFenceService::class);

        $result = $service->verifyPosition([
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 15,
            'is_mocked' => true,
        ], (int) $this->orgA->getKey());

        $this->assertFalse($result['ok']);
        $this->assertSame('MOCK_LOCATION', $result['code']);
        $this->assertTrue($result['is_mocked']);
    }

    public function test_phat_hien_trinh_mo_phong(): void
    {
        $service = app(GeoFenceService::class);

        $result = $service->verifyPosition([
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 15,
            'is_emulator' => true,
        ], (int) $this->orgA->getKey());

        $this->assertFalse($result['ok']);
        $this->assertSame('MOCK_LOCATION', $result['code']);
    }

    public function test_phat_hien_dia_phan_mo_phong_null_island(): void
    {
        $service = app(GeoFenceService::class);

        $result = $service->verifyPosition([
            'latitude' => 0,
            'longitude' => 0,
            'accuracy' => 10,
        ], (int) $this->orgA->getKey());

        $this->assertFalse($result['ok']);
        $this->assertSame('MOCK_LOCATION', $result['code']);
    }

    public function test_phat_hien_do_chinh_xac_phi_ly(): void
    {
        $service = app(GeoFenceService::class);

        $result = $service->verifyPosition([
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 1,
        ], (int) $this->orgA->getKey());

        $this->assertFalse($result['ok']);
        $this->assertSame('MOCK_LOCATION', $result['code']);
    }

    public function test_vi_tri_cu_bi_tu_choi(): void
    {
        $service = app(GeoFenceService::class);

        $result = $service->verifyPosition([
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 15,
            'timestamp' => (now()->subMinutes(10)->getTimestamp()) * 1000,
        ], (int) $this->orgA->getKey());

        $this->assertFalse($result['ok']);
        $this->assertSame('MOCK_LOCATION', $result['code']);
    }

    // ---------------------------------------------------------------------
    // Điểm danh bằng GPS
    // ---------------------------------------------------------------------

    public function test_diem_danh_gps_thanh_cong(): void
    {
        $member = $this->createMember($this->orgA, 'SV001');
        $session = $this->createSession($this->orgA);
        $this->createFence($this->orgA);

        $service = app(AttendanceCheckInService::class);

        $result = $service->checkInWithGps($session, $member, [
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 12,
            'timestamp' => now()->getTimestamp() * 1000,
        ]);

        $this->assertTrue($result['ok']);
        $this->assertSame('present', $result['record']->status);
        $this->assertSame('gps', $result['record']->method);
        $this->assertNotNull($result['record']->distance_m);

        // Đã ghi log vị trí.
        $this->assertSame(1, LocationCheck::query()->where('member_id', $member->getKey())->count());
    }

    public function test_diem_danh_gps_ngoai_vung_bi_tu_choi(): void
    {
        $member = $this->createMember($this->orgA, 'SV002');
        $session = $this->createSession($this->orgA);
        $this->createFence($this->orgA);

        $service = app(AttendanceCheckInService::class);

        $result = $service->checkInWithGps($session, $member, [
            'latitude' => 10.833099,
            'longitude' => 106.629665,
            'accuracy' => 12,
        ]);

        $this->assertFalse($result['ok']);
        $this->assertSame('OUT_OF_RANGE', $result['code']);
        $this->assertSame(0, AttendanceRecord::query()->count());

        // Vẫn ghi log để truy vết.
        $this->assertSame(1, LocationCheck::query()->count());
        $this->assertTrue((bool) LocationCheck::query()->first()->within_radius === false);
    }

    public function test_diem_danh_gps_chi_ghi_nhan_mot_lan(): void
    {
        $member = $this->createMember($this->orgA, 'SV003');
        $session = $this->createSession($this->orgA);
        $this->createFence($this->orgA);

        $service = app(AttendanceCheckInService::class);

        $payload = [
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 12,
            'timestamp' => now()->getTimestamp() * 1000,
        ];

        $first = $service->checkInWithGps($session, $member, $payload);
        $second = $service->checkInWithGps($session, $member, $payload);

        $this->assertTrue($first['ok']);
        $this->assertFalse($second['ok']);
        $this->assertSame('ALREADY_CHECKED_IN', $second['code']);
        $this->assertSame(1, AttendanceRecord::query()->count());
    }

    public function test_diem_danh_gps_cho_phien_khong_cho_phep_bi_tu_choi(): void
    {
        $member = $this->createMember($this->orgA, 'SV004');
        $session = $this->createSession($this->orgA, ['allowed_methods' => ['qr', 'manual']]);
        $this->createFence($this->orgA);

        $service = app(AttendanceCheckInService::class);

        $result = $service->checkInWithGps($session, $member, [
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 12,
        ]);

        $this->assertFalse($result['ok']);
        $this->assertSame('METHOD_NOT_ALLOWED', $result['code']);
    }

    public function test_thanh_vien_to_chuc_khac_khong_diem_danh_duoc(): void
    {
        $member = $this->createMember($this->orgB, 'SV999');
        $session = $this->createSession($this->orgA);
        $this->createFence($this->orgA);

        $service = app(AttendanceCheckInService::class);

        $result = $service->checkInWithGps($session, $member, [
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 12,
        ]);

        $this->assertFalse($result['ok']);
        $this->assertSame('TENANT_MISMATCH', $result['code']);
    }

    // ---------------------------------------------------------------------
    // Realtime
    // ---------------------------------------------------------------------

    public function test_event_realtime_duoc_phat_khi_diem_danh(): void
    {
        Event::fake();

        $member = $this->createMember($this->orgA, 'SV005');
        $session = $this->createSession($this->orgA);
        $this->createFence($this->orgA);

        $service = app(AttendanceCheckInService::class);

        $service->checkInWithGps($session, $member, [
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 12,
            'timestamp' => now()->getTimestamp() * 1000,
        ]);

        Event::assertDispatched(
            RecordCheckedIn::class,
            fn ($event): bool => (int) $event->record->session_id === (int) $session->getKey()
        );
    }

    public function test_event_realtime_khong_phat_khi_diem_danh_lai_ma_trang_thai_khong_doi(): void
    {
        Event::fake();

        $member = $this->createMember($this->orgA, 'SV006');
        $session = $this->createSession($this->orgA);
        $this->createFence($this->orgA);

        $service = app(AttendanceCheckInService::class);

        $payload = [
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 12,
            'timestamp' => now()->getTimestamp() * 1000,
        ];

        $service->checkInWithGps($session, $member, $payload);

        Event::assertDispatchedTimes(RecordCheckedIn::class, 1);

        $service->checkInWithGps($session, $member, $payload);

        Event::assertDispatchedTimes(RecordCheckedIn::class, 1);
    }

    public function test_event_realtime_chi_dung_kenh_to_chuc_va_phien(): void
    {
        $member = $this->createMember($this->orgA, 'SV007');
        $session = $this->createSession($this->orgA);
        $this->createFence($this->orgA);

        $service = app(AttendanceCheckInService::class);

        $result = $service->checkInWithGps($session, $member, [
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 12,
            'timestamp' => now()->getTimestamp() * 1000,
        ]);

        $record = $result['record'];

        $event = new RecordCheckedIn($record);

        $channels = array_map(
            fn ($channel): string => (string) $channel,
            $event->broadcastOn()
        );

        $this->assertContains('private-organization.'.(int) $record->organization_id, $channels);
        $this->assertContains('private-attendance.session.'.(int) $session->getKey(), $channels);
        $this->assertSame('record.checked-in', $event->broadcastAs());
    }

    // ---------------------------------------------------------------------
    // Web endpoint & phân quyền
    // ---------------------------------------------------------------------

    public function test_trang_diem_danh_gps_cho_phep(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $this->createMember($this->orgA, 'SV008', $user);
        $this->createFence($this->orgA);

        $response = $this->actingAs($user)->get(route('organization.attendance.member.gps.index'));

        $response->assertOk();
    }

    public function test_diem_danh_gps_thanh_cong_qua_web(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $member = $this->createMember($this->orgA, 'SV009', $user);
        $session = $this->createSession($this->orgA);
        $this->createFence($this->orgA);

        $response = $this->actingAs($user)->postJson(route('organization.attendance.member.gps.checkin'), [
            'session_id' => $session->getKey(),
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 12,
            'timestamp' => now()->getTimestamp() * 1000,
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.status', 'present');
    }

    public function test_diem_danh_gps_qua_web_bao_loi_khi_ngoai_vung(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');
        $this->createMember($this->orgA, 'SV010', $user);
        $session = $this->createSession($this->orgA);
        $this->createFence($this->orgA);

        $response = $this->actingAs($user)->postJson(route('organization.attendance.member.gps.checkin'), [
            'session_id' => $session->getKey(),
            'latitude' => 10.833099,
            'longitude' => 106.629665,
            'accuracy' => 12,
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('code', 'OUT_OF_RANGE');
    }

    public function test_quan_ly_vi_tri_yeu_cau_quyen(): void
    {
        $user = $this->userWithRole($this->orgA, 'student');

        $this->actingAs($user)
            ->get(route('organization.attendance.geo-fences.index'))
            ->assertForbidden();
    }

    public function test_quan_tri_vi_tri_vo_hanh_va_tong_chuc(): void
    {
        $user = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($user)
            ->get(route('organization.attendance.geo-fences.index'))
            ->assertOk();

        $this->actingAs($user)->post(route('organization.attendance.geo-fences.store'), [
            'name' => 'Cơ sở 2',
            'latitude' => 10.823099,
            'longitude' => 106.629665,
            'radius_m' => 200,
            'max_accuracy_m' => 40,
            'is_active' => 1,
        ])->assertRedirect();

        $this->assertSame(1, GeoFence::query()->count());
    }

    public function test_vi_tri_cua_to_chuc_khac_khong_sua_duoc(): void
    {
        $user = $this->userWithRole($this->orgA, 'org-owner');
        $fence = $this->createFence($this->orgB);

        $this->actingAs($user)
            ->delete(route('organization.attendance.geo-fences.destroy', $fence))
            ->assertNotFound();
    }

    public function test_endpoint_polling_fallback_tra_ve_ban_ghi(): void
    {
        $user = $this->userWithRole($this->orgA, 'instructor');
        $member = $this->createMember($this->orgA, 'SV011');
        $session = $this->createSession($this->orgA);
        $this->createFence($this->orgA);

        $service = app(AttendanceCheckInService::class);

        $service->checkInWithGps($session, $member, [
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 12,
            'timestamp' => now()->getTimestamp() * 1000,
        ]);

        $response = $this->actingAs($user)
            ->getJson(route('organization.attendance.records.recent', $session));

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $this->assertCount(1, $response->json('data'));
        $response->assertJsonPath('data.0.member_code', 'SV011');
    }

    public function test_quan_ly_vi_tri_chi_thay_vi_tri_cua_to_chuc_hien_tai(): void
    {
        $user = $this->userWithRole($this->orgA, 'org-owner');

        $this->createFence($this->orgA, ['name' => 'Cua to chuc A']);
        $this->createFence($this->orgB, ['name' => 'Cua to chuc B']);

        $response = $this->actingAs($user)
            ->get(route('organization.attendance.geo-fences.index'));

        $response->assertOk();
        $response->assertSee('Cua to chuc A');
        $response->assertDontSee('Cua to chuc B');
    }

    // ---------------------------------------------------------------------
    // Vị trí riêng của phiên (bản đồ trực quan)
    // ---------------------------------------------------------------------

    public function test_phien_co_toa_do_rieng_duoc_luu(): void
    {
        $user = $this->userWithRole($this->orgA, 'org-owner');

        $response = $this->actingAs($user)->post(route('organization.attendance.sessions.store'), [
            'title' => 'Buổi học có vị trí',
            'session_date' => now()->toDateString(),
            'start_time' => now()->format('Y-m-d\TH:i'),
            'allowed_methods' => ['gps', 'manual'],
            'gps_radius_m' => 200,
            'gps_latitude' => 10.823099,
            'gps_longitude' => 106.629665,
        ]);

        $response->assertRedirect();

        $session = AttendanceSession::query()->latest('id')->first();

        $this->assertNotNull($session);
        $this->assertEqualsWithDelta(10.823099, (float) $session->gps_latitude, 0.00001);
        $this->assertEqualsWithDelta(106.629665, (float) $session->gps_longitude, 0.00001);
        $this->assertSame(200, (int) $session->gps_radius_m);
    }

    public function test_trang_tao_phien_co_ban_do_truc_quan(): void
    {
        $user = $this->userWithRole($this->orgA, 'org-owner');

        $response = $this->actingAs($user)->get(route('organization.attendance.sessions.create'));

        $response->assertOk();
        $response->assertSee('sap-session-map', false);
        $response->assertSee('mode="picker"', false);
        $response->assertSee('sap-session-radius-slider', false);
    }

    public function test_vi_tri_rieng_cua_phien_duoc_uu_tien_hon_geofence(): void
    {
        $service = app(GeoFenceService::class);

        $this->createFence($this->orgA);

        // Phiên có vị trí riêng ở vị trí hoàn toàn khác geo fence.
        $target = [
            'latitude' => 10.823099,
            'longitude' => 106.629665,
            'radius_m' => 100,
            'name' => 'Vị trí riêng',
        ];

        $result = $service->verifyPosition([
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 12,
        ], (int) $this->orgA->getKey(), $target);

        $this->assertTrue($result['ok']);
        $this->assertSame('OK', $result['code']);
        $this->assertNull($result['fence']);
    }

    public function test_vi_tri_rieng_cua_phien_tu_choi_khi_qua_ban_kinh(): void
    {
        $service = app(GeoFenceService::class);

        $this->createFence($this->orgA);

        $target = [
            'latitude' => 10.823099,
            'longitude' => 106.629665,
            'radius_m' => 50,
            'name' => 'Vị trí riêng',
        ];

        $result = $service->verifyPosition([
            'latitude' => 10.833099,
            'longitude' => 106.629665,
            'accuracy' => 12,
        ], (int) $this->orgA->getKey(), $target);

        $this->assertFalse($result['ok']);
        $this->assertSame('OUT_OF_RANGE', $result['ok'] ? 'OUT_OF_RANGE' : $result['code']);
    }

    public function test_diem_danh_gps_dung_vi_tri_rieng_cua_phien(): void
    {
        $member = $this->createMember($this->orgA, 'SV020');
        $session = $this->createSession($this->orgA, [
            'gps_latitude' => 10.823099,
            'gps_longitude' => 106.629665,
            'gps_radius_m' => 150,
        ]);
        $this->createFence($this->orgA);

        $service = app(AttendanceCheckInService::class);

        $result = $service->checkInWithGps($session, $member, [
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 12,
            'timestamp' => now()->getTimestamp() * 1000,
        ]);

        $this->assertTrue($result['ok']);
        $this->assertSame('OK', $result['code']);
    }

    public function test_phien_khong_co_toa_do_dung_geofence_cua_to_chuc(): void
    {
        $member = $this->createMember($this->orgA, 'SV021');
        $session = $this->createSession($this->orgA);
        $this->createFence($this->orgA);

        $service = app(AttendanceCheckInService::class);

        $result = $service->checkInWithGps($session, $member, [
            'latitude' => 10.823100,
            'longitude' => 106.629666,
            'accuracy' => 12,
        ]);

        $this->assertTrue($result['ok']);
        $this->assertSame('OK', $result['code']);
    }

    // ---------------------------------------------------------------------
    // Tổng hợp bộ đếm hạn mức (5.8)
    // ---------------------------------------------------------------------

    public function test_bo_dem_redis_tang_don(): void
    {
        AggregateQuotaCounters::bump($this->orgA, 'attempts');
        AggregateQuotaCounters::bump($this->orgA, 'attempts', 2);

        $this->assertSame(3, AggregateQuotaCounters::peek($this->orgA, 'attempts'));
    }

    public function test_bo_dem_redis_tach_theo_to_chuc(): void
    {
        AggregateQuotaCounters::bump($this->orgA, 'attempts', 5);

        $this->assertSame(5, AggregateQuotaCounters::peek($this->orgA, 'attempts'));
        $this->assertSame(0, AggregateQuotaCounters::peek($this->orgB, 'attempts'));
    }

    public function test_job_tong_hop_bo_dem_ve_db(): void
    {
        $subscription = Subscription::create([
            'organization_id' => $this->orgA->getKey(),
            'plan_id' => $this->createPlan()->getKey(),
            'status' => Subscription::STATUS_ACTIVE,
            'starts_at' => now()->startOfMonth(),
            'ends_at' => now()->addMonth()->endOfMonth(),
        ]);

        AggregateQuotaCounters::bump($this->orgA, 'attempts', 7);
        AggregateQuotaCounters::bump($this->orgA, 'sessions', 2);

        (new AggregateQuotaCounters)->handle(app(QuotaService::class));

        $usage = SubscriptionUsage::withoutGlobalScopes()
            ->where('subscription_id', $subscription->getKey())
            ->first();

        $this->assertNotNull($usage);
        $this->assertSame(7, (int) $usage->attempts_count);
        $this->assertSame(2, (int) $usage->sessions_count);

        // Redis đã được xoá sau khi đổ về DB (không cộng trùng khi chạy lại).
        $this->assertSame(0, AggregateQuotaCounters::peek($this->orgA, 'attempts'));
    }

    protected function createPlan(): Plan
    {
        return Plan::create([
            'name' => 'Gói cơ bản '.Str::random(4),
            'code' => 'plan-'.strtolower(Str::random(6)),
            'price' => 0,
            'currency' => 'VND',
            'billing_period' => 'monthly',
            'duration_days' => 30,
            'max_members' => 100,
            'max_sessions_per_month' => 100,
            'max_attempts_per_month' => 1000,
            'is_active' => true,
        ]);
    }
}
