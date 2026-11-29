<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Biometric\FaceEnrollmentService;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Trang "Cài đặt cá nhân" + ảnh đại diện.
 *
 * Trọng tâm:
 *  1. Truy cập được bởi mọi vai trò (chỉ cần đăng nhập).
 *  2. Upload ảnh đại diện → lưu file + cập nhật `avatar_path` (member & user).
 *  3. Xoá ảnh đại diện → gỡ file + clear cột.
 *  4. Đổi mật khẩu TỰ DO (không phải luồng bắt buộc).
 *  5. Ảnh khuôn mặt được dùng làm ảnh đại diện sau khi đăng ký sinh trắc học.
 */
class AccountSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (PermissionCatalog::PERMISSIONS as $name => $meta) {
            Permission::firstOrCreate(['name' => $name], ['module' => $meta['module']]);
        }

        Storage::fake('local');

        $this->org = Organization::create([
            'name' => 'Trường THPT Cài Đặt',
            'slug' => 'truong-thpt-cai-dat',
            'type' => Organization::TYPE_SCHOOL,
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'settings@example.test',
        ]);
    }

    protected function userWithRole(string $roleSlug): User
    {
        $definition = PermissionCatalog::ORGANIZATION_ROLES[$roleSlug];

        $role = Role::updateOrCreate(
            [
                'organization_id' => $this->org->getKey(),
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
            'email' => $roleSlug.'.'.uniqid().'@settings.test',
            'organization_id' => $this->org->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    protected function createMember(User $user, string $code = 'SV-001'): OrganizationMember
    {
        return OrganizationMember::create([
            'organization_id' => $this->org->getKey(),
            'user_id' => $user->getKey(),
            'member_code' => $code,
            'full_name' => $user->name,
            'status' => 'active',
        ]);
    }

    /**
     * JPEG 1x1 hợp lệ (base64).
     */
    protected function jpegBase64(): string
    {
        return 'data:image/jpeg;base64,'
            .base64_encode(hex2bin(
                'ffd8ffe000104a46494600010100000100010000ffdb004300'
                .'08060607060508070707090909080a0c140d0c0b0b0c191213'
                .'0f141d1a1f1e1d1a1c1c20242e2720222c231c1c2837292c30'
                .'313434341f27393d38323c2e333432ffc0000b080001000101011100'
                .'ffc40014000100000000000000000000000000000009ffda000801'
                .'0100010000013fffd9'
            ));
    }

    // ---------------------------------------------------------------------
    // Truy cập
    // ---------------------------------------------------------------------

    public function test_moi_vai_tro_deu_vao_duoc_trang_cai_dat_ca_nhan(): void
    {
        foreach (['org-owner', 'org-owner', 'instructor', 'student'] as $roleSlug) {
            $user = $this->userWithRole($roleSlug);

            $this->actingAs($user)
                ->get(route('account.settings'))
                ->assertOk()
                ->assertSee('Hồ sơ của tôi');
        }
    }

    public function test_khong_dang_nhap_thi_den_ve_trang_dang_nhap(): void
    {
        $this->get(route('account.settings'))->assertRedirect(route('login'));
    }

    /**
     * Quan hệ `faceTemplates` phải dùng cột `member_id` (không phải
     * `organization_member_id` do `hasMany` tự suy ra) — nếu sai, trang
     * "Cài đặt cá nhân" sẽ văng SQL error khi thành viên có template khuôn mặt.
     */
    public function test_quan_he_face_templates_dung_ten_cot_that(): void
    {
        $user = $this->userWithRole('student');
        $member = $this->createMember($user);

        $sql = $member->faceTemplates()->getQuery()->toSql();

        // Không phụ thuộc cách driver quote tên cột.
        $this->assertStringContainsString('face_templates', $sql);
        $this->assertStringContainsString('member_id', $sql);
        $this->assertStringNotContainsString('organization_member_id', $sql);

        // Truy vấn thật phải chạy được (không ném QueryException).
        $this->actingAs($user)
            ->get(route('account.settings'))
            ->assertOk();
    }

    // ---------------------------------------------------------------------
    // Ảnh đại diện
    // ---------------------------------------------------------------------

    public function test_upload_anh_dai_dien_luu_file_va_cap_nhat_avatar_path(): void
    {
        $user = $this->userWithRole('org-owner');
        $member = $this->createMember($user);

        $response = $this->actingAs($user)->postJson(route('account.avatar.store'), [
            'image_base64' => $this->jpegBase64(),
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        $member->refresh();

        $this->assertNotNull($member->avatar_path);
        $this->assertSame($member->avatar_path, $user->fresh()->avatar_path);

        Storage::disk('local')->assertExists($member->avatar_path);
    }

    public function test_upload_anh_dai_dien_file_thu_cong(): void
    {
        $user = $this->userWithRole('org-owner');
        $member = $this->createMember($user);

        $this->actingAs($user)
            ->postJson(route('account.avatar.store'), [
                'avatar' => UploadedFile::fake()->create('avatar.jpg', 20, 'image/jpeg'),
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $member->refresh();

        $this->assertNotNull($member->avatar_path);
        Storage::disk('local')->assertExists($member->avatar_path);
    }

    public function test_anh_dai_dien_khong_hop_le_bi_tu_choi(): void
    {
        $user = $this->userWithRole('org-owner');
        $member = $this->createMember($user);

        $this->actingAs($user)
            ->postJson(route('account.avatar.store'), [
                'image_base64' => base64_encode('khong-phai-anh'),
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertNull($member->fresh()->avatar_path);
    }

    public function test_xoa_anh_dai_dien_gos_file_va_clear_cot(): void
    {
        $user = $this->userWithRole('org-owner');
        $member = $this->createMember($user);

        $this->actingAs($user)->postJson(route('account.avatar.store'), [
            'image_base64' => $this->jpegBase64(),
        ])->assertOk();

        $member->refresh();
        $path = (string) $member->avatar_path;

        Storage::disk('local')->assertExists($path);

        $this->actingAs($user)
            ->deleteJson(route('account.avatar.destroy'))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertNull($member->fresh()->avatar_path);
        $this->assertNull($user->fresh()->avatar_path);

        Storage::disk('local')->assertMissing($path);
    }

    public function test_upload_anh_dai_dien_cho_tai_khoan_khong_co_member_record(): void
    {
        // Chủ tổ chức / Super Admin có thể KHÔNG có bản ghi organization_members.
        $user = $this->userWithRole('org-owner');

        $this->assertNull(
            OrganizationMember::query()->where('user_id', $user->getKey())->first()
        );

        $this->actingAs($user)->postJson(route('account.avatar.store'), [
            'image_base64' => $this->jpegBase64(),
        ])->assertOk()->assertJson(['success' => true]);

        $path = $user->fresh()->avatar_path;

        $this->assertNotNull($path);
        $this->assertStringStartsWith('avatars/users/', $path);

        Storage::disk('local')->assertExists($path);

        // Vẫn phục vụ được qua route của chính mình.
        $this->actingAs($user)
            ->get(route('account.avatar'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_xoa_anh_dai_dien_cho_tai_khoan_khong_co_member_record(): void
    {
        $user = $this->userWithRole('org-owner');

        $this->actingAs($user)->postJson(route('account.avatar.store'), [
            'image_base64' => $this->jpegBase64(),
        ])->assertOk();

        $path = (string) $user->fresh()->avatar_path;

        $this->assertNotNull($path);
        Storage::disk('local')->assertExists($path);

        $this->actingAs($user)
            ->deleteJson(route('account.avatar.destroy'))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertNull($user->fresh()->avatar_path);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_anh_dai_dien_duoc_phuc_vu_qua_route_rieng(): void
    {
        $user = $this->userWithRole('org-owner');
        $member = $this->createMember($user);

        $this->actingAs($user)->postJson(route('account.avatar.store'), [
            'image_base64' => $this->jpegBase64(),
        ])->assertOk();

        $this->actingAs($user)
            ->get(route('account.avatar'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }

    // ---------------------------------------------------------------------
    // Thông tin cá nhân
    // ---------------------------------------------------------------------

    public function test_cap_nhat_thong_tin_ca_nhan(): void
    {
        $user = $this->userWithRole('org-owner');
        $member = $this->createMember($user);

        $this->actingAs($user)
            ->put(route('account.settings.profile'), [
                'name' => 'Rodriguez Nguyễn',
                'phone' => '0900000000',
            ])
            ->assertRedirect();

        $user->refresh();

        $this->assertSame('Rodriguez Nguyễn', $user->name);
        $this->assertSame('Rodriguez Nguyễn', $member->fresh()->full_name);
    }

    // ---------------------------------------------------------------------
    // Đổi mật khẩu tự do
    // ---------------------------------------------------------------------

    public function test_doi_mat_khau_tu_do_khi_khong_bat_buoc(): void
    {
        $user = $this->userWithRole('org-owner');

        $this->assertFalse((bool) $user->must_change_password);

        $this->actingAs($user)
            ->post(route('account.password.update'), [
                'current_password' => 'password',
                'password' => 'mat-khau-moi-123',
                'password_confirmation' => 'mat-khau-moi-123',
            ])
            ->assertRedirect();

        $this->assertTrue(Hash::check('mat-khau-moi-123', $user->fresh()->password));
    }

    public function test_doi_mat_khau_tu_do_that_bai_khi_mat_khau_cu_sai(): void
    {
        $user = $this->userWithRole('org-owner');

        $this->actingAs($user)
            ->post(route('account.password.update'), [
                'current_password' => 'sai-mat-khau',
                'password' => 'mat-khau-moi-123',
                'password_confirmation' => 'mat-khau-moi-123',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_doi_mat_khau_tu_do_that_bai_khi_trung_mat_khau_cu(): void
    {
        $user = $this->userWithRole('org-owner');

        $this->actingAs($user)
            ->post(route('account.password.update'), [
                'current_password' => 'password',
                'password' => 'password',
                'password_confirmation' => 'password',
            ])
            ->assertSessionHasErrors('password');
    }

    public function test_luong_doi_mat_khau_buoc_van_hoat_dong(): void
    {
        $user = $this->userWithRole('org-owner');
        $user->forceFill(['must_change_password' => true])->save();

        $this->actingAs($user)
            ->get(route('password.change'))
            ->assertOk();

        $this->actingAs($user)
            ->post(route('password.change.store'), [
                'current_password' => 'password',
                'password' => 'mat-khau-moi-123',
                'password_confirmation' => 'mat-khau-moi-123',
            ])
            ->assertRedirect();

        $this->assertFalse((bool) $user->fresh()->must_change_password);
    }

    public function test_khong_bat_buoc_thi_luong_doi_mat_khau_buoc_chuyen_sang_cai_dat(): void
    {
        $user = $this->userWithRole('org-owner');

        $this->actingAs($user)
            ->get(route('password.change'))
            ->assertRedirect(route('account.settings').'#security');
    }

    // ---------------------------------------------------------------------
    // Ảnh đại diện từ khuôn mặt
    // ---------------------------------------------------------------------

    public function test_dang_ky_khuon_mat_thanh_cong_thi_anh_dai_dien_duoc_tu_dong_dat(): void
    {
        $this->fakeAiSuccess();

        $user = $this->userWithRole('student');
        $member = $this->createMember($user);

        $result = app(FaceEnrollmentService::class)->enroll(
            $this->org,
            $member,
            [$this->jpegBase64(), $this->jpegBase64(), $this->jpegBase64()],
        );

        $this->assertTrue($result['ok'], $result['message']);

        $member->refresh();

        $this->assertNotNull($member->avatar_path);
        Storage::disk('local')->assertExists($member->avatar_path);

        // Đồng bộ sang tài khoản người dùng.
        $this->assertSame($member->avatar_path, $user->fresh()->avatar_path);

        // Có dấu vết trong nhật ký sinh trắc học.
        $this->assertDatabaseHas('biometric_access_logs', [
            'member_id' => $member->getKey(),
            'action' => 'avatar_from_face',
        ]);
    }

    public function test_tat_co_avatar_auto_from_face_thi_khong_luu_anh(): void
    {
        $this->fakeAiSuccess();

        $user = $this->userWithRole('org-owner');
        $member = $this->createMember($user);

        $profile = new \App\Models\OrganizationProfile([
            'organization_id' => $this->org->getKey(),
        ]);

        $profile->settings_json = ['avatar_auto_from_face' => false];
        $profile->save();

        $this->assertFalse(
            app(\App\Services\Organization\AvatarService::class)->autoFromFaceEnabled($this->org->fresh())
        );

        app(FaceEnrollmentService::class)->enroll(
            $this->org,
            $member,
            [$this->jpegBase64(), $this->jpegBase64(), $this->jpegBase64()],
        );

        $this->assertNull($member->fresh()->avatar_path);
    }

    public function test_thu_hoi_khuon_mat_thi_gos_anh_dai_dien_lay_tu_khuon_mat(): void
    {
        $this->fakeAiSuccess();

        $user = $this->userWithRole('student');
        $member = $this->createMember($user);

        app(FaceEnrollmentService::class)->enroll(
            $this->org,
            $member,
            [$this->jpegBase64(), $this->jpegBase64(), $this->jpegBase64()],
        );

        $member->refresh();
        $path = (string) $member->avatar_path;

        $this->assertNotNull($path);

        app(FaceEnrollmentService::class)->revoke($this->org, $member);

        $this->assertNull($member->fresh()->avatar_path);
        Storage::disk('local')->assertMissing($path);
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
}
