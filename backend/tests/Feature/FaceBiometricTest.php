<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\FaceTemplate;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Attendance\AttendanceSessionService;
use App\Services\Biometric\EmbeddingCipher;
use App\Services\Biometric\FaceEnrollmentService;
use App\Services\Biometric\FaceVerificationService;
use App\Support\PermissionCatalog;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Kiểm tra module sinh trắc học (Giai đoạn 4): đăng ký & xác minh khuôn mặt.
 *
 * Trọng tâm:
 *  1. Mã hoá embedding AES-256-GCM (round-trip, AAD chống hoán đổi).
 *  2. Quy trình đăng ký khuôn mặt (số mẫu, lưu template mã hoá, cập nhật hồ sơ).
 *  3. Xác minh & điểm danh bằng mặt (similarity, liveness, idempotent).
 *  4. Cô lập tenant: không xác minh được với template của tổ chức khác.
 *  5. Xử lý lỗi AI service (timeout, mã lỗi nghiệp vụ).
 */
class FaceBiometricTest extends TestCase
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

    protected function createMember(Organization $organization, string $code): OrganizationMember
    {
        $user = User::factory()->create([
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

    /**
     * @return array{0: AttendanceSession, 1: mixed}
     */
    protected function createSession(Organization $organization, array $attributes = []): array
    {
        $service = app(AttendanceSessionService::class);

        $session = $service->create($organization, array_merge([
            'title' => 'Buổi học mặt',
            'session_date' => now()->toDateString(),
            'start_time' => now()->subMinutes(5),
            'allowed_methods' => ['face', 'manual'],
        ], $attributes), 1);

        return [$session, $service];
    }

    /**
     * Giả lập AI service trả lời thành công.
     *
     * @param  array<string, mixed>  $data
     */
    protected function fakeAiSuccess(array $data = []): void
    {
        Http::fake([
            '*/api/v1/enroll' => Http::response([
                'success' => true,
                'data' => array_merge([
                    'embedding' => array_fill(0, 4, 0.5),
                    'embedding_size' => 4,
                    'quality_score' => 0.9,
                    'liveness_passed' => true,
                    'latency_ms' => 42,
                ], $data),
            ]),
            '*/api/v1/verify' => Http::response([
                'success' => true,
                'data' => array_merge([
                    'verified' => true,
                    'similarity' => 0.87,
                    'quality_score' => 0.9,
                    'latency_ms' => 38,
                ], $data),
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
    // Mã hoá embedding
    // ---------------------------------------------------------------------

    public function test_ma_hoa_embedding_round_trip(): void
    {
        $cipher = new EmbeddingCipher(str_repeat('k', 32));

        $embedding = [0.1, 0.2, 0.3, 0.4];
        $payload = $cipher->encrypt($embedding, 'aad-test');

        $this->assertNotSame('', $payload);

        $decrypted = $cipher->decrypt($payload, 'aad-test');

        $this->assertCount(4, $decrypted);

        foreach ($embedding as $index => $value) {
            $this->assertEqualsWithDelta($value, $decrypted[$index], 1e-6);
        }
    }

    public function test_ma_hoa_embedding_dung_aad_khac_bi_tu_choi(): void
    {
        $cipher = new EmbeddingCipher(str_repeat('k', 32));

        $payload = $cipher->encrypt([0.5, 0.5], 'aad-org-1');

        $this->expectException(DecryptException::class);

        $cipher->decrypt($payload, 'aad-org-2');
    }

    public function test_ma_hoa_embedding_bi_sua_doi_bi_phat_hien(): void
    {
        $cipher = new EmbeddingCipher(str_repeat('k', 32));

        $payload = $cipher->encrypt([0.5, 0.5], 'aad');

        // Sửa 1 byte trong ciphertext.
        $tampered = $payload;
        $tampered[30] = chr((ord($tampered[30]) + 1) % 256);

        $this->expectException(DecryptException::class);

        $cipher->decrypt($tampered, 'aad');
    }

    public function test_ma_hoa_embedding_dung_iv_ngau_nhien(): void
    {
        $cipher = new EmbeddingCipher(str_repeat('k', 32));

        $first = $cipher->encrypt([0.5, 0.5]);
        $second = $cipher->encrypt([0.5, 0.5]);

        $this->assertNotSame($first, $second);
    }

    // ---------------------------------------------------------------------
    // Đăng ký khuôn mặt
    // ---------------------------------------------------------------------

    public function test_dang_ky_khuon_mat_luu_template_ma_hoa(): void
    {
        $this->fakeAiSuccess();

        $member = $this->createMember($this->orgA, 'SV-A');

        /** @var FaceEnrollmentService $service */
        $service = app(FaceEnrollmentService::class);

        $result = $service->enroll($this->orgA, $member, ['img1', 'img2', 'img3']);

        $this->assertTrue($result['ok'], $result['message']);

        $template = $result['template'];

        $this->assertNotNull($template);
        $this->assertSame(4, $template->embedding_size);
        $this->assertTrue((bool) $template->is_active);

        // Embedding lưu trong DB phải là ciphertext, không phải vector thô.
        $raw = (string) FaceTemplate::query()->withoutGlobalScopes()->find($template->getKey())->embedding;

        $this->assertStringNotContainsString('0.5', $raw);
        $this->assertNotSame('[0.5,0.5,0.5,0.5]', $raw);

        $this->assertDatabaseHas('face_enrollments', [
            'member_id' => $member->getKey(),
            'status' => 'success',
        ]);

        $this->assertDatabaseHas('biometric_access_logs', [
            'member_id' => $member->getKey(),
            'action' => 'enroll',
            'result' => 'success',
        ]);
    }

    public function test_dang_ky_khuon_mat_cap_nhat_ho_so_thanh_vien(): void
    {
        $this->fakeAiSuccess();

        $member = $this->createMember($this->orgA, 'SV-A');

        app(FaceEnrollmentService::class)->enroll($this->orgA, $member, ['a', 'b', 'c']);

        $member->refresh();

        $this->assertSame('enrolled', $member->face_status);
        $this->assertNotNull($member->face_enrolled_at);
    }

    public function test_dang_ky_khuon_mat_thieu_so_mau_bi_tu_choi(): void
    {
        $this->fakeAiSuccess();

        $member = $this->createMember($this->orgA, 'SV-A');

        $result = app(FaceEnrollmentService::class)->enroll($this->orgA, $member, ['a']);

        $this->assertFalse($result['ok']);
        $this->assertSame('INSUFFICIENT_SAMPLES', $result['code']);
    }

    public function test_dang_ky_khuon_mat_thanh_vien_khac_to_chuc_bi_tu_choi(): void
    {
        $this->fakeAiSuccess();

        $memberB = $this->createMember($this->orgB, 'SV-B');

        $result = app(FaceEnrollmentService::class)->enroll($this->orgA, $memberB, ['a', 'b', 'c']);

        $this->assertFalse($result['ok']);
        $this->assertSame('TENANT_MISMATCH', $result['code']);
    }

    public function test_dang_ky_khuon_mat_ma_luoi_giu_nguyen_va_khong_ghi_anh(): void
    {
        $this->fakeAiSuccess();

        $member = $this->createMember($this->orgA, 'SV-A');

        app(FaceEnrollmentService::class)->enroll($this->orgA, $member, ['a', 'b', 'c']);

        $this->assertDatabaseCount('face_templates', 1);
        $this->assertDatabaseMissing('face_templates', ['image_ref' => 'a']);
    }

    public function test_dang_ky_khuon_mat_lan_nua_thay_the_template_cu(): void
    {
        $this->fakeAiSuccess();

        $member = $this->createMember($this->orgA, 'SV-A');

        /** @var FaceEnrollmentService $service */
        $service = app(FaceEnrollmentService::class);

        $first = $service->enroll($this->orgA, $member, ['a', 'b', 'c']);
        $second = $service->enroll($this->orgA, $member, ['d', 'e', 'f']);

        $this->assertTrue($second['ok']);

        $this->assertFalse((bool) $first['template']->fresh()->is_active);
        $this->assertTrue((bool) $second['template']->fresh()->is_active);

        $this->assertSame(1, FaceTemplate::query()->where('is_active', true)->count());
    }

    public function test_dang_ky_khuon_mat_ai_service_lo_5xx_thi_bai(): void
    {
        Http::fake([
            '*/api/v1/enroll' => Http::response([
                'success' => false,
                'message' => 'Lỗi nội bộ.',
                'code' => 'INTERNAL_ERROR',
            ], 500),
        ]);

        $member = $this->createMember($this->orgA, 'SV-A');

        $result = app(FaceEnrollmentService::class)->enroll($this->orgA, $member, ['a', 'b', 'c']);

        $this->assertFalse($result['ok']);
        $this->assertSame('INTERNAL_ERROR', $result['code']);

        $this->assertDatabaseHas('face_enrollments', [
            'member_id' => $member->getKey(),
            'status' => 'failed',
        ]);
    }

    public function test_dang_ky_khuon_mat_anh_chat_luong_ke_bi_bo_qua(): void
    {
        Http::fake([
            '*/api/v1/enroll' => Http::sequence()
                // Mẫu 1 quá mờ -> bỏ qua, vẫn đủ 3 mẫu hợp lệ từ 4 mẫu gửi lên.
                ->push([
                    'success' => false,
                    'message' => 'Ảnh mờ.',
                    'code' => 'LOW_QUALITY',
                ], 422)
                ->push([
                    'success' => true,
                    'data' => [
                        'embedding' => [0.1, 0.2, 0.3, 0.4],
                        'quality_score' => 0.85,
                        'liveness_passed' => true,
                    ],
                ])
                ->push([
                    'success' => true,
                    'data' => [
                        'embedding' => [0.1, 0.2, 0.3, 0.4],
                        'quality_score' => 0.85,
                        'liveness_passed' => true,
                    ],
                ])
                ->push([
                    'success' => true,
                    'data' => [
                        'embedding' => [0.1, 0.2, 0.3, 0.4],
                        'quality_score' => 0.85,
                        'liveness_passed' => true,
                    ],
                ]),
        ]);

        $member = $this->createMember($this->orgA, 'SV-A');

        $result = app(FaceEnrollmentService::class)->enroll($this->orgA, $member, ['a', 'b', 'c', 'd']);

        $this->assertTrue($result['ok'], $result['message']);

        // Mẫu lỗi vẫn được ghi vào nhật ký truy cập sinh trắc học.
        $this->assertDatabaseHas('biometric_access_logs', [
            'member_id' => $member->getKey(),
            'result' => 'failed',
            'action' => 'enroll',
        ]);
    }

    public function test_dang_ky_khuon_mat_qua_nhieu_mau_chat_luong_ke_bi_thieu(): void
    {
        Http::fake([
            '*/api/v1/enroll' => Http::response([
                'success' => false,
                'message' => 'Ảnh mờ.',
                'code' => 'LOW_QUALITY',
            ], 422),
        ]);

        $member = $this->createMember($this->orgA, 'SV-A');

        $result = app(FaceEnrollmentService::class)->enroll($this->orgA, $member, ['a', 'b', 'c']);

        $this->assertFalse($result['ok']);
        $this->assertSame('LOW_QUALITY', $result['code']);
    }

    // ---------------------------------------------------------------------
    // Xác minh & điểm danh
    // ---------------------------------------------------------------------

    public function test_xac_minh_khuon_mat_thanh_cong(): void
    {
        $this->fakeAiSuccess();

        $member = $this->createMember($this->orgA, 'SV-A');

        /** @var FaceEnrollmentService $enrollments */
        $enrollments = app(FaceEnrollmentService::class);
        $enrollments->enroll($this->orgA, $member, ['a', 'b', 'c']);

        /** @var FaceVerificationService $verifications */
        $verifications = app(FaceVerificationService::class);

        $result = $verifications->verify($this->orgA, $member, 'image-data', ['f1', 'f2']);

        $this->assertTrue($result['ok'], $result['message']);
        $this->assertEqualsWithDelta(0.87, $result['similarity'], 0.001);
        $this->assertTrue($result['liveness_passed']);
    }

    public function test_xac_minh_khuon_mat_khong_da_dang_ky_bi_tu_choi(): void
    {
        $this->fakeAiSuccess();

        $member = $this->createMember($this->orgA, 'SV-A');

        $result = app(FaceVerificationService::class)->verify($this->orgA, $member, 'image-data');

        $this->assertFalse($result['ok']);
        $this->assertSame('FACE_NOT_ENROLLED', $result['code']);
    }

    public function test_xac_minh_khuon_mat_khong_khop_bi_tu_choi(): void
    {
        $this->fakeAiSuccess(['verified' => false, 'similarity' => 0.31]);

        $member = $this->createMember($this->orgA, 'SV-A');

        app(FaceEnrollmentService::class)->enroll($this->orgA, $member, ['a', 'b', 'c']);

        $result = app(FaceVerificationService::class)->verify($this->orgA, $member, 'image-data');

        $this->assertFalse($result['ok']);
        $this->assertSame('FACE_NOT_MATCHED', $result['code']);
    }

    public function test_xac_minh_khuon_mat_liveness_that_bai_bi_tu_choi(): void
    {
        Http::fake([
            '*/api/v1/enroll' => Http::response([
                'success' => true,
                'data' => ['embedding' => [0.5, 0.5, 0.5, 0.5], 'quality_score' => 0.9, 'liveness_passed' => true],
            ]),
            '*/api/v1/verify' => Http::response([
                'success' => true,
                'data' => ['verified' => true, 'similarity' => 0.9, 'quality_score' => 0.9],
            ]),
            '*/api/v1/liveness' => Http::response([
                'success' => true,
                'data' => ['liveness_passed' => false, 'reason' => 'BLINK_NOT_DETECTED'],
            ]),
        ]);

        $member = $this->createMember($this->orgA, 'SV-A');

        app(FaceEnrollmentService::class)->enroll($this->orgA, $member, ['a', 'b', 'c']);

        $result = app(FaceVerificationService::class)->verify($this->orgA, $member, 'image-data', ['f1']);

        $this->assertFalse($result['ok']);
        $this->assertSame('LIVENESS_FAILED', $result['code']);
    }

    public function test_diem_danh_bang_khuon_mat_tao_bao_gi_co_mat(): void
    {
        $this->fakeAiSuccess();

        $member = $this->createMember($this->orgA, 'SV-A');
        [$session, $sessions] = $this->createSession($this->orgA, ['participant_ids' => [$member->getKey()]]);
        $sessions->open($session);

        app(FaceEnrollmentService::class)->enroll($this->orgA, $member, ['a', 'b', 'c']);

        $result = app(FaceVerificationService::class)->checkIn(
            $this->orgA,
            $session,
            $member,
            'image-data',
            ['f1', 'f2'],
        );

        $this->assertTrue($result['ok'], $result['message']);

        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'present',
            'method' => 'face',
            'liveness_passed' => true,
        ]);

        $this->assertEqualsWithDelta(0.87, (float) $result['record']->face_similarity, 0.001);
    }

    public function test_diem_danh_bang_khuon_mat_vao_phien_to_chuc_khac_bi_tu_choi(): void
    {
        $this->fakeAiSuccess();

        $memberA = $this->createMember($this->orgA, 'SV-A');
        [$sessionB, $sessionsB] = $this->createSession($this->orgB);
        $sessionsB->open($sessionB);

        app(FaceEnrollmentService::class)->enroll($this->orgA, $memberA, ['a', 'b', 'c']);

        $result = app(FaceVerificationService::class)->checkIn(
            $this->orgA,
            $sessionB,
            $memberA,
            'image-data',
            ['f1'],
        );

        $this->assertFalse($result['ok']);
        $this->assertSame('TENANT_MISMATCH', $result['code']);

        $this->assertDatabaseMissing('attendance_records', [
            'session_id' => $sessionB->getKey(),
            'member_id' => $memberA->getKey(),
        ]);
    }

    public function test_diem_danh_bang_khuon_mat_ai_service_hong_bi_tu_choi(): void
    {
        Http::fake([
            '*/api/v1/enroll' => Http::response([
                'success' => true,
                'data' => ['embedding' => [0.5, 0.5], 'quality_score' => 0.9, 'liveness_passed' => true],
            ]),
            '*/api/v1/verify' => Http::response([
                'success' => false,
                'message' => 'Model chưa sẵn sàng.',
                'code' => 'MODEL_NOT_READY',
            ], 503),
        ]);

        $member = $this->createMember($this->orgA, 'SV-A');
        [$session, $sessions] = $this->createSession($this->orgA, ['participant_ids' => [$member->getKey()]]);
        $sessions->open($session);

        app(FaceEnrollmentService::class)->enroll($this->orgA, $member, ['a', 'b', 'c']);

        $result = app(FaceVerificationService::class)->checkIn(
            $this->orgA,
            $session,
            $member,
            'image-data',
            ['f1'],
        );

        $this->assertFalse($result['ok']);
        $this->assertSame('MODEL_NOT_READY', $result['code']);

        $this->assertDatabaseMissing('attendance_records', [
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'present',
        ]);
    }

    public function test_diem_danh_bang_khuon_mat_idempotent(): void
    {
        $this->fakeAiSuccess();

        $member = $this->createMember($this->orgA, 'SV-A');
        [$session, $sessions] = $this->createSession($this->orgA, ['participant_ids' => [$member->getKey()]]);
        $sessions->open($session);

        app(FaceEnrollmentService::class)->enroll($this->orgA, $member, ['a', 'b', 'c']);

        /** @var FaceVerificationService $verifications */
        $verifications = app(FaceVerificationService::class);

        $verifications->checkIn($this->orgA, $session, $member, 'image-data', ['f1']);
        $verifications->checkIn($this->orgA, $session, $member, 'image-data', ['f1']);

        $this->assertSame(1, AttendanceRecord::query()
            ->where('session_id', $session->getKey())
            ->where('member_id', $member->getKey())
            ->count());
    }

    public function test_xac_minh_ghi_log_suy_luan_khong_luu_anh_goc(): void
    {
        $this->fakeAiSuccess();

        $member = $this->createMember($this->orgA, 'SV-A');

        app(FaceEnrollmentService::class)->enroll($this->orgA, $member, ['a', 'b', 'c']);
        app(FaceVerificationService::class)->verify($this->orgA, $member, 'image-data', ['f1']);

        $this->assertDatabaseHas('ai_inference_logs', [
            'member_id' => $member->getKey(),
            'action' => 'verify',
            'matched' => true,
        ]);

        // Chỉ lưu hash, không lưu ảnh gốc.
        $log = \DB::table('ai_inference_logs')->where('member_id', $member->getKey())->first();

        $this->assertNotNull($log->image_hash);
        $this->assertSame(hash('sha256', 'image-data'), $log->image_hash);
    }

    public function test_xoa_khuon_mat_dat_lai_ho_so_thanh_vien(): void
    {
        $this->fakeAiSuccess();

        $member = $this->createMember($this->orgA, 'SV-A');

        app(FaceEnrollmentService::class)->enroll($this->orgA, $member, ['a', 'b', 'c']);

        $result = app(FaceEnrollmentService::class)->revoke($this->orgA, $member);

        $this->assertTrue($result['ok']);

        $member->refresh();

        $this->assertSame('none', $member->face_status);
        $this->assertNull($member->face_enrolled_at);

        $this->assertSame(0, FaceTemplate::query()->where('is_active', true)->count());
    }

    // ---------------------------------------------------------------------
    // Giao diện & phân quyền
    // ---------------------------------------------------------------------

    public function test_trang_dang_ky_khuon_mat_cho_thanh_vien(): void
    {
        $member = $this->createMember($this->orgA, 'SV-A');

        $student = $this->userWithRole($this->orgA, 'student');

        // Gắn tài khoản đăng nhập với thành viên.
        $member->forceFill(['user_id' => $student->getKey()])->save();

        $this->actingAs($student)
            ->get('/organization/biometric/face')
            ->assertOk()
            ->assertSee('Đăng ký khuôn mặt');
    }

    public function test_trang_dang_ky_khuon_mat_bi_tu_choi_khi_user_khong_co_thanh_vien(): void
    {
        // User thuộc tổ chức A nhưng chưa được liên kết với thành viên nào.
        $student = $this->userWithRole($this->orgA, 'student');

        $this->actingAs($student)
            ->get('/organization/biometric/face')
            ->assertRedirect();
    }

    public function test_vai_tro_khong_co_quyen_enroll_bi_tu_choi(): void
    {
        // Tạo user không có role nào.
        $user = User::factory()->create([
            'email' => 'norole@example.test',
            'organization_id' => $this->orgA->getKey(),
        ]);

        $this->actingAs($user)
            ->get('/organization/biometric/face')
            ->assertForbidden();
    }
}
