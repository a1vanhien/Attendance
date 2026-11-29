<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassRoom;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Attendance\AttendanceCheckInService;
use App\Services\Attendance\AttendanceSessionService;
use App\Services\Attendance\QrTokenService;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Kiểm tra module điểm danh lõi (Giai đoạn 3): QR động + thủ công.
 *
 * Trọng tâm:
 *  1. Vòng đời phiên điểm danh (tạo / mở / đóng / huỷ).
 *  2. Chữ ký HMAC, TTL và chống phát lại mã QR.
 *  3. Điểm danh idempotent & bắt buộc có lý do khi thủ công.
 *  4. Đóng phiên tự đánh vắng mặt thành viên chưa điểm danh.
 *  5. Cô lập tenant: không điểm danh được vào phiên của tổ chức khác.
 */
class AttendanceCoreTest extends TestCase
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

    protected function createMember(Organization $organization, string $code, string $type = 'student'): OrganizationMember
    {
        $user = User::factory()->create([
            'email' => strtolower($code).'@'.str_replace('-', '', $organization->slug).'.test',
            'organization_id' => $organization->getKey(),
        ]);

        $role = Role::query()->firstOrCreate(
            [
                'organization_id' => $organization->getKey(),
                'slug' => $type,
            ],
            [
                'name' => PermissionCatalog::ORGANIZATION_ROLES[$type]['name'],
                'is_system' => true,
                'hierarchy_level' => PermissionCatalog::ORGANIZATION_ROLES[$type]['level'],
                'scope_level' => PermissionCatalog::ORGANIZATION_ROLES[$type]['scope'],
                'member_kind' => PermissionCatalog::ORGANIZATION_ROLES[$type]['kind'],
                'is_owner' => PermissionCatalog::ORGANIZATION_ROLES[$type]['owner'],
            ]
        );

        return OrganizationMember::create([
            'organization_id' => $organization->getKey(),
            'user_id' => $user->getKey(),
            'role_id' => $role->getKey(),
            'member_code' => $code,
            'full_name' => 'Thành viên '.$code,
            'status' => 'active',
        ]);
    }

    protected function createClass(Organization $organization, string $code): ClassRoom
    {
        return ClassRoom::create([
            'organization_id' => $organization->getKey(),
            'code' => $code,
            'name' => 'Lớp '.$code,
            'status' => 'active',
        ]);
    }

    /**
     * @return array{0: AttendanceSession, 1: AttendanceSessionService}
     */
    protected function createSession(Organization $organization, array $attributes = []): array
    {
        /** @var AttendanceSessionService $service */
        $service = app(AttendanceSessionService::class);

        $session = $service->create($organization, array_merge([
            'title' => 'Buổi học 01',
            'session_date' => now()->toDateString(),
            'start_time' => now()->subMinutes(5),
            'allowed_methods' => ['qr', 'manual'],
        ], $attributes), 1);

        return [$session, $service];
    }

    // ---------------------------------------------------------------------
    // Vòng đời phiên điểm danh
    // ---------------------------------------------------------------------

    public function test_tao_phien_sinh_ma_dung_quy_tac(): void
    {
        [$session] = $this->createSession($this->orgA);

        $this->assertMatchesRegularExpression('/^[A-Z0-9]{6}$/', $session->session_code);
        $this->assertSame('scheduled', $session->status);
        $this->assertDatabaseHas('attendance_sessions', [
            'organization_id' => $this->orgA->getKey(),
            'session_code' => $session->session_code,
        ]);
    }

    public function test_ma_phien_duy_nhat_trong_to_chuc(): void
    {
        [$first] = $this->createSession($this->orgA);
        [$second] = $this->createSession($this->orgA);

        $this->assertNotSame($first->session_code, $second->session_code);
    }

    public function test_mo_phien_va_dong_phien(): void
    {
        [$session, $service] = $this->createSession($this->orgA);

        $service->open($session);

        $this->assertSame('open', $session->fresh()->status);

        $service->close($session);

        $this->assertSame('closed', $session->fresh()->status);
        $this->assertNotNull($session->fresh()->closed_at);
    }

    public function test_khong_mo_lai_phien_da_dong(): void
    {
        [$session, $service] = $this->createSession($this->orgA);

        $service->open($session);
        $service->close($session);

        $this->expectException(HttpException::class);

        $service->open($session->fresh());
    }

    public function test_huy_phien_khong_danh_vang_mat(): void
    {
        $member = $this->createMember($this->orgA, 'SV-A');
        [$session, $service] = $this->createSession($this->orgA, ['participant_ids' => [$member->getKey()]]);

        $service->open($session);
        $service->cancel($session);

        $this->assertSame('cancelled', $session->fresh()->status);
        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'pending',
        ]);
    }

    // ---------------------------------------------------------------------
    // Token QR
    // ---------------------------------------------------------------------

    public function test_phat_hanh_token_qr_co_chu_ky_va_han(): void
    {
        [$session, $service] = $this->createSession($this->orgA);
        $service->open($session);

        /** @var QrTokenService $qr */
        $qr = app(QrTokenService::class);

        $issued = $qr->issue($session);

        $this->assertStringStartsWith('SAP1.', $issued['token']);
        $this->assertSame(30, $issued['ttl']);
        $this->assertTrue($issued['expires_at']->isFuture());

        $verification = $qr->verify($issued['token'], $session);

        $this->assertTrue($verification['ok']);
        $this->assertSame((int) $session->getKey(), (int) $verification['payload']['sid']);
    }

    public function test_token_qr_bi_tam_khong_the_xac_thuc(): void
    {
        [$session, $service] = $this->createSession($this->orgA);
        $service->open($session);

        /** @var QrTokenService $qr */
        $qr = app(QrTokenService::class);

        $issued = $qr->issue($session);

        // Thay đổi payload nhưng giữ nguyên chữ ký.
        $parts = explode('.', $issued['token']);
        $parts[2] = strrev($parts[2]);
        $tampered = implode('.', $parts);

        $verification = $qr->verify($tampered, $session);

        $this->assertFalse($verification['ok']);
        $this->assertStringContainsString('không hợp lệ', $verification['reason']);
    }

    public function test_token_qr_het_han_bi_tu_choi(): void
    {
        [$session, $service] = $this->createSession($this->orgA);
        $service->open($session);

        /** @var QrTokenService $qr */
        $qr = app(QrTokenService::class);

        $issued = $qr->issue($session);

        $this->travel(60)->seconds();

        $verification = $qr->verify($issued['token'], $session);

        $this->assertFalse($verification['ok']);
        $this->assertStringContainsString('hết hạn', $verification['reason']);
    }

    public function test_token_qr_chi_dung_duoc_mot_lan(): void
    {
        [$session, $service] = $this->createSession($this->orgA);
        $service->open($session);

        /** @var QrTokenService $qr */
        $qr = app(QrTokenService::class);

        $issued = $qr->issue($session);

        $this->assertTrue($qr->verify($issued['token'], $session)['ok']);

        $record = $qr->verify($issued['token'], $session)['record'];

        $this->assertTrue($qr->consume($record));

        // Lần verify sau phải bị từ chối.
        $this->assertFalse($qr->verify($issued['token'], $session)['ok']);
    }

    public function test_consume_token_hai_lan_chi_thanh_cong_mot_lan(): void
    {
        [$session, $service] = $this->createSession($this->orgA);
        $service->open($session);

        /** @var QrTokenService $qr */
        $qr = app(QrTokenService::class);

        $issued = $qr->issue($session);
        $record = $qr->verify($issued['token'], $session)['record'];

        $this->assertTrue($qr->consume($record));
        $this->assertFalse($qr->consume($record));
    }

    // ---------------------------------------------------------------------
    // Điểm danh
    // ---------------------------------------------------------------------

    public function test_quet_qr_tao_bao_gi_co_mat(): void
    {
        $member = $this->createMember($this->orgA, 'SV-A');
        [$session, $service] = $this->createSession($this->orgA, ['participant_ids' => [$member->getKey()]]);
        $service->open($session);

        /** @var QrTokenService $qr */
        $qr = app(QrTokenService::class);
        $issued = $qr->issue($session);

        /** @var AttendanceCheckInService $checkIn */
        $checkIn = app(AttendanceCheckInService::class);

        $result = $checkIn->checkInWithQr($session, $issued['token'], $member);

        $this->assertTrue($result['ok'], $result['message']);
        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'present',
            'method' => 'qr',
        ]);
    }

    public function test_quet_lai_cung_mot_ma_qr_bi_tu_choi(): void
    {
        $member = $this->createMember($this->orgA, 'SV-A');
        [$session, $service] = $this->createSession($this->orgA, ['participant_ids' => [$member->getKey()]]);
        $service->open($session);

        /** @var QrTokenService $qr */
        $qr = app(QrTokenService::class);
        $issued = $qr->issue($session);

        /** @var AttendanceCheckInService $checkIn */
        $checkIn = app(AttendanceCheckInService::class);

        $first = $checkIn->checkInWithQr($session, $issued['token'], $member);
        $second = $checkIn->checkInWithQr($session, $issued['token'], $member);

        $this->assertTrue($first['ok']);
        $this->assertFalse($second['ok']);
        $this->assertSame('QR_REPLAY', $second['code']);
    }

    public function test_diem_danh_qr_idempotent_khong_tao_ban_ghi_trung(): void
    {
        $member = $this->createMember($this->orgA, 'SV-A');
        [$session, $service] = $this->createSession($this->orgA, ['participant_ids' => [$member->getKey()]]);
        $service->open($session);

        /** @var AttendanceCheckInService $checkIn */
        $checkIn = app(AttendanceCheckInService::class);

        $checkIn->markPresent($session, $member, 'qr');
        $checkIn->markPresent($session, $member, 'qr');

        $this->assertSame(1, AttendanceRecord::query()
            ->where('session_id', $session->getKey())
            ->where('member_id', $member->getKey())
            ->count());
    }

    public function test_diem_danh_muon_khi_qua_nguong(): void
    {
        $member = $this->createMember($this->orgA, 'SV-A');
        [$session, $service] = $this->createSession($this->orgA, [
            'participant_ids' => [$member->getKey()],
            'late_after_minutes' => 10,
            'start_time' => now()->subMinutes(30),
        ]);
        $service->open($session);

        /** @var AttendanceCheckInService $checkIn */
        $checkIn = app(AttendanceCheckInService::class);

        $result = $checkIn->markPresent($session, $member, 'qr');

        $this->assertTrue($result['ok']);
        $this->assertSame('late', $result['record']->status);
    }

    public function test_diem_danh_thu_cong_bat_buoc_co_ly_do(): void
    {
        $member = $this->createMember($this->orgA, 'SV-A');
        [$session, $service] = $this->createSession($this->orgA, ['participant_ids' => [$member->getKey()]]);
        $service->open($session);

        /** @var AttendanceCheckInService $checkIn */
        $checkIn = app(AttendanceCheckInService::class);

        $result = $checkIn->markManually($session, $member, 'present', '   ');

        $this->assertFalse($result['ok']);
        $this->assertSame('REASON_REQUIRED', $result['code']);
    }

    public function test_diem_danh_thu_cong_ghi_log_vao_bang_log(): void
    {
        $member = $this->createMember($this->orgA, 'SV-A');
        [$session, $service] = $this->createSession($this->orgA, ['participant_ids' => [$member->getKey()]]);
        $service->open($session);

        /** @var AttendanceCheckInService $checkIn */
        $checkIn = app(AttendanceCheckInService::class);

        $result = $checkIn->markManually($session, $member, 'excused', 'Có giấy xác nhận của khoa');

        $this->assertTrue($result['ok'], $result['message']);

        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'excused',
            'method' => 'manual',
            'note' => 'Có giấy xác nhận của khoa',
        ]);

        $this->assertDatabaseHas('attendance_record_logs', [
            'record_id' => $result['record']->getKey(),
            'to_status' => 'excused',
            'reason' => 'Có giấy xác nhận của khoa',
        ]);
    }

    public function test_dong_phien_danh_vang_mat_thanh_vien_chua_diem_danh(): void
    {
        $present = $this->createMember($this->orgA, 'SV-A');
        $absent = $this->createMember($this->orgA, 'SV-B');

        [$session, $service] = $this->createSession($this->orgA, [
            'participant_ids' => [$present->getKey(), $absent->getKey()],
        ]);
        $service->open($session);

        /** @var AttendanceCheckInService $checkIn */
        $checkIn = app(AttendanceCheckInService::class);
        $checkIn->markPresent($session, $present, 'qr');

        $service->close($session);

        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $present->getKey(),
            'status' => 'present',
        ]);

        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $absent->getKey(),
            'status' => 'absent',
            'source' => 'auto',
        ]);

        $this->assertDatabaseHas('attendance_record_logs', [
            'to_status' => 'absent',
            'reason' => 'Tự động đánh vắng mặt khi đóng phiên điểm danh.',
        ]);
    }

    public function test_phuong_thuc_khong_duoc_phep_bi_tu_choi(): void
    {
        $member = $this->createMember($this->orgA, 'SV-A');
        [$session, $service] = $this->createSession($this->orgA, [
            'participant_ids' => [$member->getKey()],
            'allowed_methods' => ['manual'],
        ]);
        $service->open($session);

        /** @var AttendanceCheckInService $checkIn */
        $checkIn = app(AttendanceCheckInService::class);

        $result = $checkIn->markPresent($session, $member, 'qr');

        $this->assertFalse($result['ok']);
        $this->assertSame('METHOD_NOT_ALLOWED', $result['code']);
    }

    public function test_khong_diem_danh_duoc_khi_phien_dong(): void
    {
        $member = $this->createMember($this->orgA, 'SV-A');
        [$session] = $this->createSession($this->orgA, ['participant_ids' => [$member->getKey()]]);

        /** @var AttendanceCheckInService $checkIn */
        $checkIn = app(AttendanceCheckInService::class);

        $result = $checkIn->markPresent($session, $member, 'qr');

        $this->assertFalse($result['ok']);
        $this->assertSame('SESSION_NOT_OPEN', $result['code']);
    }

    // ---------------------------------------------------------------------
    // Cô lập tenant
    // ---------------------------------------------------------------------

    public function test_khong_diem_danh_duoc_vao_phien_cua_to_chuc_khac(): void
    {
        $memberB = $this->createMember($this->orgB, 'SV-B');
        [$sessionA, $serviceA] = $this->createSession($this->orgA);
        $serviceA->open($sessionA);

        /** @var QrTokenService $qr */
        $qr = app(QrTokenService::class);
        $issued = $qr->issue($sessionA);

        /** @var AttendanceCheckInService $checkIn */
        $checkIn = app(AttendanceCheckInService::class);

        $result = $checkIn->checkInWithQr($sessionA, $issued['token'], $memberB);

        $this->assertFalse($result['ok']);
        $this->assertDatabaseMissing('attendance_records', [
            'session_id' => $sessionA->getKey(),
            'member_id' => $memberB->getKey(),
        ]);
    }

    public function test_trang_phien_cua_to_chuc_khac_bi_404(): void
    {
        [$sessionB] = $this->createSession($this->orgB);

        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($owner)
            ->get('/organization/attendance/sessions/'.$sessionB->getKey())
            ->assertNotFound();
    }

    public function test_trang_quet_qr_va_thu_cong_bi_404(): void
    {
        [$sessionB] = $this->createSession($this->orgB);

        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($owner)
            ->get('/organization/attendance/live/'.$sessionB->getKey())
            ->assertNotFound();

        $this->actingAs($owner)
            ->post('/organization/attendance/sessions/'.$sessionB->getKey().'/records/manual', [
                'member_id' => 1,
                'status' => 'present',
                'reason' => 'test',
            ])
            ->assertNotFound();
    }

    public function test_giang_vien_khong_duoc_xoa_phien(): void
    {
        [$session] = $this->createSession($this->orgA);

        $instructor = $this->userWithRole($this->orgA, 'instructor');

        $this->actingAs($instructor)
            ->delete('/organization/attendance/sessions/'.$session->getKey())
            ->assertForbidden();
    }

    // ---------------------------------------------------------------------
    // Giao diện
    // ---------------------------------------------------------------------

    public function test_giang_vien_tao_duoc_phien_qua_giao_dien(): void
    {
        $instructor = $this->userWithRole($this->orgA, 'instructor');

        $response = $this->actingAs($instructor)->get('/organization/attendance/sessions/create');

        $response->assertOk();
        $response->assertSee('Tạo phiên điểm danh');

        $this->actingAs($instructor)
            ->post('/organization/attendance/sessions', [
                'title' => 'Buổi học kiểm tra',
                'session_date' => now()->toDateString(),
                'start_time' => now()->format('Y-m-d\TH:i'),
                'allowed_methods' => ['qr', 'manual'],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('attendance_sessions', [
            'organization_id' => $this->orgA->getKey(),
            'title' => 'Buổi học kiểm tra',
        ]);
    }

    public function test_trang_phan_quyen_cau_hinh_phuong_thuc(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($owner)
            ->put('/organization/attendance-methods', [
                'enabled' => ['qr', 'manual'],
                'default' => 'qr',
            ])
            ->assertRedirect(route('organization.methods.edit'));

        $this->assertDatabaseHas('attendance_methods', [
            'organization_id' => $this->orgA->getKey(),
            'method' => 'qr',
            'is_enabled' => true,
            'is_default' => true,
        ]);

        $this->assertDatabaseHas('attendance_methods', [
            'organization_id' => $this->orgA->getKey(),
            'method' => 'face',
            'is_enabled' => false,
        ]);
    }
}
