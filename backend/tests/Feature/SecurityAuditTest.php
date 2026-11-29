<?php

namespace Tests\Feature;

use App\Models\AdjustmentRequest;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassRoom;
use App\Models\Department;
use App\Models\ExportJob;
use App\Models\GeoFence;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\OrganizationProfile;
use App\Models\Permission;
use App\Models\QrToken;
use App\Models\Role;
use App\Models\User;
use App\Services\Attendance\QrTokenService;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * GĐ9 — hạng mục 9.7: kiểm thử bảo mật.
 *
 * 5 nhóm kiểm thử theo docs/threat-model.md:
 *  1. Rò rỉ tenant (cross-tenant data leak).
 *  2. IDOR — truy cập đối tượng của tổ chức khác qua đường dẫn URL.
 *  3. Replay QR — dùng lại mã QR đã quét.
 *  4. Upload — kiểm tra loại file / kích thước / đường dẫn traversal.
 *  5. Rate limit — chặn lạm dụng endpoint nhạy cảm.
 */
class SecurityAuditTest extends TestCase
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

    /* ================================================================
     | 1. Rò rỉ tenant
     * ==============================================================*/

    public function test_danh_sach_ho_sơ_khong_leak_thanh_vien_tổ_chức_khác(): void
    {
        $adminA = $this->userWithRole($this->orgA, 'org-owner');
        $this->memberFor($this->orgB, 'SV-B-001');

        $response = $this->actingAs($adminA)->get('/organization/members');

        $response->assertOk();
        $response->assertDontSee('SV-B-001');
    }

    public function test_bang_di_chuyen_chi_the_mien_da_ky(): void
    {
        $adminA = $this->userWithRole($this->orgA, 'org-owner');
        $memberB = $this->memberFor($this->orgB, 'SV-B-002');

        $response = $this->actingAs($adminA)->get('/organization/members/'.$memberB->getKey().'/edit');

        $response->assertNotFound();
    }

    public function test_api_khong_tra_dữ_liệu_khi_thieu_header_tổ_chức(): void
    {
        $response = $this->getJson('/api/v1/organization/profile');

        $response->assertNotFound();
        $response->assertJsonMissingPath('data.name');
    }

    public function test_api_từ_chối_khi_header_tổ_chức_không_khop_voi_tai_khoan(): void
    {
        $adminA = $this->userWithRole($this->orgA, 'org-owner');

        // Token thật (Bearer) để middleware `auth:sanctum` xác thực được.
        $token = $adminA->createToken('security-audit')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('X-Organization', 'org-b')
            ->getJson('/api/v1/organization/profile');

        // Tenant mismatch -> 404 hoặc 403, tuyệt đối không trả dữ liệu org-b.
        $this->assertContains($response->status(), [403, 404]);
        $this->assertStringNotContainsString('Tổ chức B', (string) $response->getContent());
    }

    public function test_web_tenant_header_không_được_dùng_để_đọc_dữ_liệu_tenant_khác(): void
    {
        $adminA = $this->userWithRole($this->orgA, 'org-owner');
        $this->memberFor($this->orgB, 'SV-B-004');

        // Gửi header trỏ sang tổ chức B -> phải bị chặn, không lộ thành viên B.
        $response = $this->actingAs($adminA)
            ->withHeader('X-Organization', 'org-b')
            ->get('/organization/members');

        $this->assertContains($response->status(), [403, 404]);
        $response->assertDontSee('SV-B-004');
    }

    public function test_bien_the_tenant_khong_duoc_dung_de_duyet_quyen(): void
    {
        $adminA = $this->userWithRole($this->orgA, 'org-owner');

        // Cố gắng đọc trang quản trị nền tảng bằng tài khoản tổ chức.
        $response = $this->actingAs($adminA)->get('/platform/organizations');

        $this->assertContains($response->status(), [403, 404]);
    }

    /* ================================================================
     | 2. IDOR — đối tượng của tổ chức khác
     * ==============================================================*/

    public function test_idor_phien_diem_danh_cua_tổ_chức_khac_bi_tu_choi(): void
    {
        $adminA = $this->userWithRole($this->orgA, 'org-owner');
        $sessionB = $this->sessionFor($this->orgB);

        $response = $this->actingAs($adminA)
            ->get('/organization/attendance/sessions/'.$sessionB->getKey());

        $response->assertNotFound();
    }

    public function test_idor_keo_xuat_file_cua_tổ_chức_khac_bi_tu_choi(): void
    {
        $adminA = $this->userWithRole($this->orgA, 'org-owner');
        $adminB = $this->userWithRole($this->orgB, 'org-owner');

        $exportB = ExportJob::create([
            'organization_id' => $this->orgB->getKey(),
            'user_id' => $adminB->getKey(),
            'report_type' => 'attendance',
            'status' => 'completed',
            'filters_json' => [],
            'file_path' => 'exports/b.xlsx',
            'completed_at' => now(),
        ]);

        $response = $this->actingAs($adminA)
            ->get('/organization/reports/exports/'.$exportB->getKey().'/download');

        $this->assertContains($response->status(), [403, 404]);
    }

    public function test_idor_yeu_cau_dieu_chinh_cua_nguoi_khac_bi_tu_choi(): void
    {
        $adminA = $this->userWithRole($this->orgA, 'org-owner');

        $memberB = $this->memberFor($this->orgB, 'SV-B-003');
        $sessionB = $this->sessionFor($this->orgB);
        $recordB = AttendanceRecord::create([
            'organization_id' => $this->orgB->getKey(),
            'session_id' => $sessionB->getKey(),
            'member_id' => $memberB->getKey(),
            'status' => 'absent',
            'source' => 'auto',
        ]);

        $adjustment = AdjustmentRequest::create([
            'organization_id' => $this->orgB->getKey(),
            'record_id' => $recordB->getKey(),
            'member_id' => $memberB->getKey(),
            'requested_status' => 'present',
            'reason' => 'Xin sửa lịch sử điểm danh của tôi ở tổ chức B',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($adminA)
            ->get('/organization/adjustments/'.$adjustment->getKey());

        $response->assertNotFound();
    }

    public function test_idor_geo_fence_cua_tổ_chức_khac_bi_tu_choi(): void
    {
        $adminA = $this->userWithRole($this->orgA, 'org-owner');

        $fenceB = GeoFence::create([
            'organization_id' => $this->orgB->getKey(),
            'name' => 'Khu vực B',
            'latitude' => 10.8231,
            'longitude' => 106.6297,
            'radius_m' => 100,
            'is_active' => true,
        ]);

        $response = $this->actingAs($adminA)
            ->get('/organization/attendance/geo-fences');

        $response->assertOk();
        $response->assertDontSee('Khu vực B');
    }

    public function test_idor_thanh_vien_tai_khoan_khong_co_quyen_bi_tu_choi(): void
    {
        // Sinh viên của tổ chức A cố đọc trang quản lý thành viên.
        $studentA = $this->userWithRole($this->orgA, 'student');

        $response = $this->actingAs($studentA)->get('/organization/members');

        $this->assertContains($response->status(), [403, 404]);
    }

    /* ================================================================
     | 3. Replay QR
     * ==============================================================*/

    public function test_may_qr_da_quet_khong_the_dung_lai(): void
    {
        $session = $this->sessionFor($this->orgA, status: 'open');
        $service = app(QrTokenService::class);

        $issued = $service->issue($session);

        $first = $service->verify($issued['token'], $session);
        $this->assertTrue($first['ok']);

        $record = $first['record'];
        $this->assertInstanceOf(QrToken::class, $record);
        $this->assertTrue($service->consume($record));

        // Lần 2 với cùng token -> phải bị từ chối.
        $second = $service->verify($issued['token'], $session);
        $this->assertFalse($second['ok']);
        $this->assertStringContainsString('đã được sử dụng', (string) $second['reason']);
    }

    public function test_may_qr_bi_tam_do_bien_chu_ky_bi_tu_choi(): void
    {
        $session = $this->sessionFor($this->orgA, status: 'open');
        $service = app(QrTokenService::class);

        $issued = $service->issue($session);
        $parts = explode('.', $issued['token']);

        // Sửa payload (đổi session id) nhưng giữ nguyên chữ ký.
        $payload = json_decode((string) base64_decode(strtr($parts[2], '-_', '+/')), true);
        $payload['sid'] = 999999;
        $forged = base64_encode((string) json_encode($payload));

        $parts[2] = rtrim(strtr($forged, '+/', '-_'), '=');
        $tampered = implode('.', $parts);

        $result = $service->verify($tampered, $session);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('hợp lệ', (string) $result['reason']);
    }

    public function test_may_qr_cua_phien_khac_bi_tu_choi(): void
    {
        $sessionA = $this->sessionFor($this->orgA, status: 'open');
        $sessionB = $this->sessionFor($this->orgA, status: 'open', suffix: 'B');

        $service = app(QrTokenService::class);
        $issued = $service->issue($sessionA);

        $result = $service->verify($issued['token'], $sessionB);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('không thuộc phiên', (string) $result['reason']);
    }

    public function test_may_qr_thieu_thanh_phan_bi_tu_choi(): void
    {
        $session = $this->sessionFor($this->orgA, status: 'open');

        $result = app(QrTokenService::class)->verify('SAP1.khong-hop-le', $session);

        $this->assertFalse($result['ok']);
    }

    /* ================================================================
     | 4. Upload
     * ==============================================================*/

    public function test_upload_bang_chung_yeu_cau_dung_file_anh(): void
    {
        Storage::fake('local');

        $studentA = $this->userWithRole($this->orgA, 'student');
        $memberA = $this->memberForUser($studentA, 'SV-A-001');
        $sessionA = $this->sessionFor($this->orgA);

        $recordA = AttendanceRecord::create([
            'organization_id' => $this->orgA->getKey(),
            'session_id' => $sessionA->getKey(),
            'member_id' => $memberA->getKey(),
            'status' => 'absent',
            'source' => 'auto',
        ]);

        $response = $this->actingAs($studentA)
            ->post('/member/adjustments', [
                'record_id' => $recordA->getKey(),
                'requested_status' => 'present',
                'reason' => 'Xin sửa lịch sử điểm danh do nhầm lẫn thiết bị',
                'attachments' => [
                    // .doc KHÔNG nằm trong danh sách mimes cho phép
                    // (jpg, jpeg, png, pdf, webp) -> phải bị từ chối.
                    UploadedFile::fake()->create('bang-chung.doc', 10, 'application/msword'),
                ],
            ]);

        $response->assertSessionHasErrors('attachments.0');
    }

    public function test_upload_logo_luu_duong_dan_an_toan(): void
    {
        Storage::fake('local');

        $adminA = $this->userWithRole($this->orgA, 'org-owner');

        $response = $this->actingAs($adminA)
            ->post('/organization/branding/logo', [
                'logo' => UploadedFile::fake()->create('logo.png', 2, 'image/png'),
            ]);

        $response->assertRedirect();

        $path = (string) OrganizationProfile::query()
            ->where('organization_id', $this->orgA->getKey())
            ->value('logo_path');

        $this->assertNotSame('', $path);
        // Không được chứa path traversal.
        $this->assertStringNotContainsString('..', $path);
        // Phải nằm trong thư mục riêng của tổ chức (disk private).
        $this->assertStringContainsString('branding', $path);
    }

    public function test_upload_tep_exe_cho_bang_chung_bi_tu_choi(): void
    {
        Storage::fake('local');

        $studentA = $this->userWithRole($this->orgA, 'student');
        $memberA = $this->memberForUser($studentA, 'SV-A-002');
        $sessionA = $this->sessionFor($this->orgA);

        $recordA = AttendanceRecord::create([
            'organization_id' => $this->orgA->getKey(),
            'session_id' => $sessionA->getKey(),
            'member_id' => $memberA->getKey(),
            'status' => 'absent',
            'source' => 'auto',
        ]);

        $response = $this->actingAs($studentA)
            ->post('/member/adjustments', [
                'record_id' => $recordA->getKey(),
                'requested_status' => 'present',
                'reason' => 'Đính kèm tệp không an toàn để kiểm tra hệ thống',
                'attachments' => [
                    UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'),
                ],
            ]);

        $response->assertSessionHasErrors('attachments.0');
    }

    /* ================================================================
     | 5. Rate limit
     * ==============================================================*/

    public function test_dang_nhap_sai_qua_so_lan_bi_khoa(): void
    {
        // Cấu hình ngưỡng khoá cho tổ chức (mặc định 0 = không khoá).
        $this->orgA->update([
            'max_failed_logins' => 3,
            'lockout_minutes' => 15,
        ]);

        $user = User::factory()->create([
            'email' => 'bruteforce@example.test',
            'organization_id' => $this->orgA->getKey(),
            'failed_login_count' => 0,
        ]);

        for ($i = 0; $i < 3; $i++) {
            $this->post('/login', [
                'email' => $user->email,
                'password' => 'sai-mat-khau-'.__FUNCTION__,
            ]);
        }

        $user->refresh();

        $this->assertNotNull($user->locked_until);
        $this->assertTrue($user->locked_until->isFuture());
    }

    public function test_endpoint_bao_cao_bi_gioi_han_truy_cap(): void
    {
        $adminA = $this->userWithRole($this->orgA, 'org-owner');

        $hitTooMany = false;

        // Ngưỡng `reports` mặc định là 60 lần/phút.
        for ($i = 0; $i < 80; $i++) {
            $response = $this->actingAs($adminA)->get('/reports/data');

            if ($response->status() === 429) {
                $hitTooMany = true;
                break;
            }
        }

        $this->assertTrue($hitTooMany, 'Rate limiter cho /reports/data không kích hoạt sau 80 lần.');
    }

    public function test_response_khong_chua_stack_trace_khi_loi(): void
    {
        $response = $this->get('/organization/attendance/sessions/999999999');

        $body = $response->getContent();

        $this->assertStringNotContainsString('vendor/laravel/framework', (string) $body);
        $this->assertStringNotContainsString('#0 /', (string) $body);
    }

    public function test_header_bao_mat_duoc_thiet_lap_tren_response_html(): void
    {
        // `/` chuyển hướng sang trang đăng nhập -> phải là HTML.
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertNotNull($response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("default-src 'self'", (string) $response->headers->get('Content-Security-Policy'));
    }

    /* ================================================================
     | Helpers
     * ==============================================================*/

    protected function memberFor(Organization $organization, string $code): OrganizationMember
    {
        $user = User::factory()->create([
            'email' => $code.'@example.test',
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

    /**
     * Tạo thành viên gắn với MỘT tài khoản đã đăng nhập cụ thể.
     */
    protected function memberForUser(User $user, string $code): OrganizationMember
    {
        return OrganizationMember::create([
            'organization_id' => $user->organization_id,
            'user_id' => $user->getKey(),
            'member_code' => $code,
            'full_name' => 'Thành viên '.$code,
            'status' => 'active',
        ]);
    }

    protected function sessionFor(
        Organization $organization,
        string $status = 'closed',
        string $suffix = '',
    ): AttendanceSession {
        $code = 'DV-'.$organization->slug.$suffix;

        $department = Department::query()->firstOrCreate(
            ['organization_id' => $organization->getKey(), 'code' => $code],
            [
                'name' => 'Khoa '.$organization->slug.$suffix,
                'type' => 'faculty',
            ],
        );

        $class = ClassRoom::query()->firstOrCreate(
            ['organization_id' => $organization->getKey(), 'code' => 'LH-'.$organization->slug.$suffix],
            [
                'department_id' => $department->getKey(),
                'name' => 'Lớp '.$organization->slug.$suffix,
                'status' => 'active',
            ],
        );

        return AttendanceSession::create([
            'organization_id' => $organization->getKey(),
            'class_id' => $class->getKey(),
            'session_code' => 'SESS'.strtoupper(substr(md5($organization->slug.$suffix), 0, 4)),
            'title' => 'Phiên kiểm thử '.$organization->slug.$suffix,
            'session_date' => now()->format('Y-m-d'),
            'start_time' => now()->startOfDay(),
            'end_time' => now()->endOfDay(),
            'status' => $status,
            'created_by' => 1,
        ]);
    }

    protected function userWithRole(Organization $organization, string $roleSlug): User
    {
        $role = $this->roleFor($organization, $roleSlug);

        $user = User::factory()->create([
            'email' => $roleSlug.'.'.str_replace('-', '', $organization->slug).'@test',
            'organization_id' => $organization->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    protected function roleFor(Organization $organization, string $roleSlug): Role
    {
        $existing = Role::query()
            ->where('organization_id', $organization->getKey())
            ->where('slug', $roleSlug)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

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

        return $role;
    }
}
