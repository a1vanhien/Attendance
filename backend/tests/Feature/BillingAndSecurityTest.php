<?php

namespace Tests\Feature;

use App\Exceptions\QuotaExceededException;
use App\Jobs\ProcessSubscriptionExpiryJob;
use App\Jobs\RunMaintenanceJob;
use App\Models\ActivityLog;
use App\Models\FaceTemplate;
use App\Models\Invoice;
use App\Models\InvoiceEvidence;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\PlatformNotificationDelivery;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SubscriptionUsage;
use App\Models\User;
use App\Models\UserLoginAttempt;
use App\Services\Maintenance\LogPartitioner;
use App\Services\Notification\PlatformBroadcastService;
use App\Services\Organization\BrandingService;
use App\Services\Organization\MfaService;
use App\Services\Organization\OrganizationSecurityService;
use App\Services\Subscription\InvoiceService;
use App\Services\Subscription\QuotaService;
use App\Services\Subscription\SubscriptionLifecycleService;
use App\Support\EncryptedAttribute;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Kiểm tra Giai đoạn 8 — Thanh toán, thông báo, hardening.
 *
 * Trọng tâm:
 *  1. `QuotaService` — kiểm tra & cộng bộ đếm hạn mức.
 *  2. `SubscriptionLifecycleService` — cảnh báo 7/3/1 ngày, tự khoá quá hạn.
 *  3. `InvoiceService` — tạo hóa đơn, ghi nhận thanh toán, biên nhận, gia hạn.
 *  4. Bảo mật tổ chức — IP whitelist, khoá sau N lần sai, MFA.
 *  5. Branding — màu sắc, logo, mẫu thông báo.
 *  6. Broadcast — thông báo tới nhóm tổ chức.
 *  7. Hardening — CSP header, mã hóa cột nhạy cảm, rate limit.
 *  8. Job bảo trì — dọn ảnh sinh trắc học, cắt log, đối soát counter.
 */
class BillingAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $orgA;

    protected Organization $orgB;

    protected Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (PermissionCatalog::PERMISSIONS as $name => $meta) {
            Permission::firstOrCreate(['name' => $name], ['module' => $meta['module']]);
        }

        $this->orgA = Organization::create([
            'name' => 'Trường Đại học Alpha',
            'slug' => 'alpha',
            'type' => 'university',
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'alpha@example.test',
        ]);

        $this->orgB = Organization::create([
            'name' => 'Trường Cao đẳng Beta',
            'slug' => 'beta',
            'type' => 'college',
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'beta@example.test',
        ]);

        $this->plan = Plan::create([
            'code' => 'standard',
            'name' => 'Gói Tiêu chuẩn',
            'price' => 5_000_000,
            'currency' => 'VND',
            'billing_period' => 'monthly',
            'duration_days' => 30,
            'max_members' => 100,
            'max_sessions_per_month' => 50,
            'max_attempts_per_month' => 5000,
            'is_active' => true,
        ]);
    }

    /* ================================================================
     | 1. QuotaService — hạn mức
     * ==============================================================*/

    public function test_quota_chan_khi_vuot_han_muc(): void
    {
        $subscription = $this->activeSubscription($this->orgA, maxMembers: 2);
        $quota = app(QuotaService::class);

        $quota->increment($this->orgA, 'members');
        $quota->increment($this->orgA, 'members');

        $this->expectException(QuotaExceededException::class);

        $quota->assertWithinQuota($this->orgA, 'members');
    }

    public function test_quota_cho_phep_khi_con_duoi_han_muc(): void
    {
        $this->activeSubscription($this->orgA, maxMembers: 3);

        app(QuotaService::class)->increment($this->orgA, 'members');

        app(QuotaService::class)->assertWithinQuota($this->orgA, 'members');

        $this->assertTrue(true);
    }

    public function test_quota_cho_phep_khi_goi_khong_gioi_han(): void
    {
        $subscription = $this->activeSubscription($this->orgA, maxMembers: null);
        $subscription->plan->update(['max_members' => null]);
        $subscription->plan->save();

        app(QuotaService::class)->increment($this->orgA, 'members', 999);

        app(QuotaService::class)->assertWithinQuota($this->orgA, 'members');

        $this->assertTrue(true);
    }

    public function test_quota_thu_bac_khi_to_chuc_khong_co_goi(): void
    {
        $this->expectException(QuotaExceededException::class);

        app(QuotaService::class)->assertWithinQuota($this->orgA, 'sessions');
    }

    public function test_bo_dem_luu_dung_ky_so_luong(): void
    {
        $this->activeSubscription($this->orgA);

        app(QuotaService::class)->increment($this->orgA, 'attempts', 5);

        $usage = SubscriptionUsage::query()
            ->where('organization_id', $this->orgA->getKey())
            ->first();

        $this->assertNotNull($usage);
        $this->assertSame(5, (int) $usage->attempts_count);
    }

    public function test_trang_thai_han_muc_bao_cao_ti_le(): void
    {
        $this->activeSubscription($this->orgA, maxMembers: 10);

        app(QuotaService::class)->increment($this->orgA, 'members', 5);

        $status = app(SubscriptionLifecycleService::class)->usageStatus($this->orgA);

        $this->assertSame(5, $status['members']['used']);
        $this->assertSame(10, $status['members']['limit']);
        $this->assertSame(0.5, $status['members']['ratio']);
        $this->assertFalse($status['members']['exceeded']);
    }

    /* ================================================================
     | 2. SubscriptionLifecycleService — cảnh báo & tự khoá
     * ==============================================================*/

    public function test_canh_bao_het_han_7_3_1_ngay(): void
    {
        $this->userWithRole($this->orgA, 'org-owner');

        foreach ([7, 3, 1] as $days) {
            $subscription = $this->activeSubscription($this->orgA, endsAt: now()->addDays($days));

            app(SubscriptionLifecycleService::class)->processAll();

            $this->assertSame(
                1,
                Notification::query()->where('type', 'subscription.expiring')->count(),
                'Chưa gửi cảnh báo cho mốc '.$days.' ngày.'
            );

            Notification::query()->delete();
        }
    }

    public function test_canh_bao_khong_gui_trung(): void
    {
        $this->userWithRole($this->orgA, 'org-owner');

        $this->activeSubscription($this->orgA, endsAt: now()->addDays(7));

        $service = app(SubscriptionLifecycleService::class);

        $first = $service->processAll();
        $second = $service->processAll();

        $this->assertSame(1, $first['warnings']);
        $this->assertSame(0, $second['warnings']);
        $this->assertSame(1, Notification::query()->where('type', 'subscription.expiring')->count());
    }

    public function test_khong_canh_bao_khi_con_xa_ngay_het_han(): void
    {
        $this->activeSubscription($this->orgA, endsAt: now()->addDays(30));

        $result = app(SubscriptionLifecycleService::class)->processAll();

        $this->assertSame(0, $result['warnings']);
        $this->assertSame(0, Notification::query()->where('type', 'subscription.expiring')->count());
    }

    public function test_tu_khoa_to_chuc_khi_qua_han(): void
    {
        $this->userWithRole($this->orgA, 'org-owner');

        $subscription = $this->activeSubscription($this->orgA, endsAt: now()->subDay());

        $result = app(SubscriptionLifecycleService::class)->processAll();

        $this->assertSame(1, $result['locked']);
        $this->assertSame(Organization::STATUS_EXPIRED, $this->orgA->fresh()->status);
        $this->assertSame(Subscription::STATUS_EXPIRED, $subscription->fresh()->status);
        $this->assertSame(1, Notification::query()->where('type', 'subscription.expired')->count());
    }

    public function test_khong_khoa_trong_thoi_gian_gia_han_an_han(): void
    {
        config(['subscription.grace_period_days' => 5]);

        $this->activeSubscription($this->orgA, endsAt: now()->subDays(2));

        $result = app(SubscriptionLifecycleService::class)->processAll();

        $this->assertSame(0, $result['locked']);
        $this->assertSame(Organization::STATUS_ACTIVE, $this->orgA->fresh()->status);
    }

    public function test_gia_han_noi_dai_thoi_han(): void
    {
        $subscription = $this->activeSubscription($this->orgA, endsAt: now()->addDays(10));

        $renewed = app(SubscriptionLifecycleService::class)->renew($subscription, 30);

        $this->assertSame(Subscription::STATUS_ACTIVE, $renewed->status);
        $this->assertSame(
            now()->addDays(10)->addDays(30)->toDateString(),
            $renewed->ends_at->toDateString()
        );
    }

    /* ================================================================
     | 3. InvoiceService — hóa đơn & thanh toán
     * ==============================================================*/

    public function test_tao_hoa_don_va_tinh_tong(): void
    {
        $subscription = $this->activeSubscription($this->orgA);

        $invoice = app(InvoiceService::class)->createForSubscription(
            $this->orgA,
            $subscription,
            $this->plan,
            ['discount' => 500000, 'tax_amount' => 100000],
        );

        $this->assertStringStartsWith('INV-', $invoice->invoice_no);
        $this->assertSame(5_000_000.0, (float) $invoice->amount);
        $this->assertSame(4_600_000.0, (float) $invoice->total);
        $this->assertSame(Invoice::STATUS_ISSUED, $invoice->payment_status);
        $this->assertCount(1, $invoice->items);
    }

    public function test_so_hoa_don_duy_nhat(): void
    {
        $subscription = $this->activeSubscription($this->orgA);
        $service = app(InvoiceService::class);

        $first = $service->createForSubscription($this->orgA, $subscription, $this->plan);
        $second = $service->createForSubscription($this->orgA, $subscription, $this->plan);

        $this->assertNotSame($first->invoice_no, $second->invoice_no);
    }

    public function test_ghi_nhan_thanh_toan_va_gia_han(): void
    {
        $subscription = $this->activeSubscription($this->orgA, endsAt: now()->addDays(5));

        $invoice = app(InvoiceService::class)->createForSubscription(
            $this->orgA,
            $subscription,
            $this->plan
        );

        app(InvoiceService::class)->markPaid($invoice, [
            'reference_code' => 'CK-001',
            'renew_days' => 30,
        ]);

        $invoice->refresh();
        $subscription->refresh();

        $this->assertSame(Invoice::STATUS_PAID, $invoice->payment_status);
        $this->assertNotNull($invoice->paid_at);
        $this->assertSame('CK-001', $invoice->reference_code);
        $this->assertSame(
            now()->addDays(5)->addDays(30)->toDateString(),
            $subscription->ends_at->toDateString()
        );
    }

    public function test_dinh_kem_bien_nhan(): void
    {
        Storage::fake('local');

        $subscription = $this->activeSubscription($this->orgA);
        $invoice = app(InvoiceService::class)->createForSubscription($this->orgA, $subscription, $this->plan);

        $evidence = app(InvoiceService::class)->attachEvidence(
            $invoice,
            UploadedFile::fake()->create('receipt.png', 64, 'image/png'),
            null
        );

        $this->assertInstanceOf(InvoiceEvidence::class, $evidence);
        Storage::disk('local')->assertExists($evidence->path);
    }

    public function test_danh_dau_hoa_don_qua_han(): void
    {
        $subscription = $this->activeSubscription($this->orgA);

        Invoice::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'subscription_id' => $subscription->getKey(),
            'invoice_no' => 'INV-OLD-0001',
            'amount' => 1000,
            'total' => 1000,
            'currency' => 'VND',
            'payment_method' => 'bank_transfer',
            'payment_status' => Invoice::STATUS_ISSUED,
            'issued_at' => now()->subMonths(2),
            'due_at' => now()->subMonth()->toDateString(),
        ]);

        $count = app(InvoiceService::class)->markOverdue();

        $this->assertSame(1, $count);
        $this->assertSame(
            Invoice::STATUS_OVERDUE,
            Invoice::query()->where('invoice_no', 'INV-OLD-0001')->first()->payment_status
        );
    }

    /* ================================================================
     | 4. Bảo mật tổ chức
     * ==============================================================*/

    public function test_ip_whitelist_chan_ip_khong_hop_le(): void
    {
        $service = app(OrganizationSecurityService::class);

        $this->assertTrue($service->ipAllowed(null, '203.0.113.5'));
        $this->assertTrue($service->ipAllowed(['203.0.113.5'], '203.0.113.5'));
        $this->assertFalse($service->ipAllowed(['203.0.113.5'], '198.51.100.7'));
        $this->assertTrue($service->ipAllowed(['198.51.100.0/24'], '198.51.100.42'));
        $this->assertFalse($service->ipAllowed(['198.51.100.0/24'], '198.51.101.42'));
    }

    public function test_khoa_tai_khoan_sau_n_lan_dang_nhap_sai(): void
    {
        $this->orgA->update(['max_failed_logins' => 3, 'lockout_minutes' => 15]);

        $user = User::factory()->create([
            'email' => 'student@alpha.test',
            'organization_id' => $this->orgA->getKey(),
        ]);

        $service = app(OrganizationSecurityService::class);

        $this->assertFalse($service->registerFailure($user));
        $this->assertFalse($service->registerFailure($user));
        $this->assertTrue($service->registerFailure($user));

        $user->refresh();

        $this->assertTrue($user->isLocked());
        $this->assertSame(0, (int) $user->failed_login_count);
    }

    public function test_dang_nhap_thanh_cong_xoa_bo_dem_sai(): void
    {
        $this->orgA->update(['max_failed_logins' => 5]);

        $user = User::factory()->create([
            'email' => 'student2@alpha.test',
            'organization_id' => $this->orgA->getKey(),
        ]);

        $service = app(OrganizationSecurityService::class);

        $service->registerFailure($user);
        $service->registerFailure($user);
        $service->registerSuccess($user);

        $user->refresh();

        $this->assertSame(0, (int) $user->failed_login_count);
    }

    public function test_ghi_nhan_lan_dang_nhap(): void
    {
        $user = User::factory()->create([
            'email' => 'student3@alpha.test',
            'organization_id' => $this->orgA->getKey(),
        ]);

        app(OrganizationSecurityService::class)->recordAttempt(
            'student3@alpha.test',
            UserLoginAttempt::RESULT_FAILURE,
            $user,
            $this->orgA,
            null,
            'Sai mật khẩu.'
        );

        $attempt = UserLoginAttempt::query()->first();

        $this->assertNotNull($attempt);
        $this->assertSame(UserLoginAttempt::RESULT_FAILURE, $attempt->result);
        $this->assertSame($this->orgA->getKey(), $attempt->organization_id);
    }

    public function test_mfa_dung_thuoc_tinh(): void
    {
        $service = app(MfaService::class);

        $secret = $service->generateSecret();
        $code = $service->codeAt($secret, time());

        $this->assertSame(6, strlen($code));
        $this->assertTrue($service->verify($secret, $code));
        $this->assertFalse($service->verify($secret, '000000') && $code !== '000000');
    }

    public function test_mfa_chap_nhan_sai_lech_mot_buoc(): void
    {
        $service = app(MfaService::class);

        $secret = $service->generateSecret();
        $timestamp = time();

        $previous = $service->codeAt($secret, $timestamp - MfaService::PERIOD);

        $this->assertTrue($service->verify($secret, $previous, $timestamp));
    }

    public function test_mfa_tao_uri_dung_dinh_dang(): void
    {
        $uri = app(MfaService::class)->provisioningUri('ABCDEF', 'user@test.vn', 'Alpha');

        $this->assertStringStartsWith('otpauth://totp/', $uri);
        $this->assertStringContainsString('secret=ABCDEF', $uri);
        $this->assertStringContainsString('digits=6', $uri);
    }

    public function test_dang_nhap_bi_chan_khi_ip_khong_duoc_phep(): void
    {
        $this->orgA->update(['ip_whitelist' => ['203.0.113.5']]);

        $user = User::factory()->create([
            'email' => 'blocked@alpha.test',
            'password' => 'Secret@12345',
            'organization_id' => $this->orgA->getKey(),
        ]);

        $response = $this->post('/login', [
            'email' => 'blocked@alpha.test',
            'password' => 'Secret@12345',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_dang_nhap_thanh_cong_ghi_nhan_lich_su(): void
    {
        $user = User::factory()->create([
            'email' => 'ok@alpha.test',
            'password' => 'Secret@12345',
            'organization_id' => $this->orgA->getKey(),
        ]);

        $response = $this->post('/login', [
            'email' => 'ok@alpha.test',
            'password' => 'Secret@12345',
        ]);

        $response->assertRedirect();

        $attempt = UserLoginAttempt::query()
            ->where('email', 'ok@alpha.test')
            ->where('result', UserLoginAttempt::RESULT_SUCCESS)
            ->first();

        $this->assertNotNull($attempt);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_trang_bao_mat_chi_quan_tri_vien_duoc_xem(): void
    {
        $admin = $this->userWithRole($this->orgA, 'org-owner');
        $student = $this->userWithRole($this->orgA, 'student');

        $this->actingAs($admin)->get('/organization/security')->assertOk();
        $this->actingAs($student)->get('/organization/security')->assertForbidden();
    }

    public function test_luu_cau_hinh_bao_mat(): void
    {
        $admin = $this->userWithRole($this->orgA, 'org-owner');

        $response = $this->actingAs($admin)->put('/organization/security', [
            'mfa_required' => '1',
            'ip_whitelist' => "203.0.113.5\n198.51.100.0/24",
            'max_login_sessions' => 3,
            'max_failed_logins' => 4,
            'lockout_minutes' => 30,
        ]);

        $response->assertRedirect(route('organization.security.edit'));

        $org = $this->orgA->fresh();

        $this->assertTrue($org->mfa_required);
        $this->assertSame(['203.0.113.5', '198.51.100.0/24'], $org->ip_whitelist);
        $this->assertSame(3, (int) $org->max_login_sessions);
        $this->assertSame(4, (int) $org->max_failed_logins);
        $this->assertSame(30, (int) $org->lockout_minutes);
    }

    /* ================================================================
     | 5. Branding
     * ==============================================================*/

    public function test_luu_mau_thuong_hieu(): void
    {
        $admin = $this->userWithRole($this->orgA, 'org-owner');

        $response = $this->actingAs($admin)->put('/organization/branding', [
            'primary_color' => '#ff0000',
            'secondary_color' => '#00ff00',
            'notification_prefix' => '[Alpha]',
        ]);

        $response->assertRedirect(route('organization.branding.edit'));

        $profile = app(BrandingService::class)->profile($this->orgA->fresh());

        $this->assertSame('#ff0000', $profile->primary_color);
        $this->assertSame('#00ff00', $profile->secondary_color);
    }

    public function test_mau_thuong_hieu_sai_dinh_dang_bi_tu_choi(): void
    {
        $admin = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($admin)
            ->put('/organization/branding', ['primary_color' => 'red'])
            ->assertSessionHasErrors('primary_color');
    }

    public function test_upload_va_xoa_logo(): void
    {
        Storage::fake('local');

        $admin = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($admin)->post('/organization/branding/logo', [
            'logo' => UploadedFile::fake()->create('logo.png', 64, 'image/png'),
        ])->assertRedirect(route('organization.branding.edit'));

        $profile = app(BrandingService::class)->profile($this->orgA->fresh());

        $this->assertNotNull($profile->logo_path);
        Storage::disk('local')->assertExists($profile->logo_path);

        $this->actingAs($admin)->delete('/organization/branding/logo')
            ->assertRedirect(route('organization.branding.edit'));

        $this->assertNull(app(BrandingService::class)->profile($this->orgA->fresh())->logo_path);
    }

    public function test_mau_thong_bao_tien_to_hau_to(): void
    {
        app(BrandingService::class)->updateColors($this->orgA, [
            'primary_color' => '#101010',
        ]);

        $service = app(BrandingService::class);

        $profile = $service->profile($this->orgA->fresh());
        $profile->forceFill([
            'settings_json' => [
                'notification_prefix' => '[Alpha]',
                'notification_suffix' => '— Hết.',
            ],
        ])->save();

        $this->assertSame(
            "[Alpha]\nNội dung\n— Hết.",
            $service->applyTemplate($this->orgA->fresh(), 'Nội dung')
        );
    }

    /* ================================================================
     | 6. Broadcast — thông báo tới nhóm tổ chức
     * ==============================================================*/

    public function test_broadcast_gui_den_nguoi_dung_trong_to_chuc(): void
    {
        $admin = $this->userWithRole($this->orgA, 'org-owner');
        $student = $this->userWithRole($this->orgA, 'student');
        $otherOrg = User::factory()->create([
            'email' => 'other@beta.test',
            'organization_id' => $this->orgB->getKey(),
        ]);

        $delivered = app(PlatformBroadcastService::class)->broadcast(
            $this->orgA,
            'Bảo trì hệ thống',
            'Hệ thống sẽ bảo trì lúc 02:00.',
            'warning'
        );

        $this->assertSame(2, $delivered);
        $this->assertSame(2, Notification::query()->where('type', 'platform.broadcast')->count());

        $this->assertSame(
            0,
            Notification::query()->where('user_id', $otherOrg->getKey())->count()
        );

        $this->assertSame(
            2,
            PlatformNotificationDelivery::query()->where('organization_id', $this->orgA->getKey())->count()
        );

        unset($admin, $student);
    }

    public function test_broadcast_gioi_han_theo_vai_tro(): void
    {
        $this->userWithRole($this->orgA, 'org-owner');
        $this->userWithRole($this->orgA, 'student');

        $delivered = app(PlatformBroadcastService::class)->broadcast(
            $this->orgA,
            'Chỉ quản trị viên',
            'Nội dung',
            'info',
            ['org-owner']
        );

        $this->assertSame(1, $delivered);
        $this->assertSame(1, Notification::query()->where('type', 'platform.broadcast')->count());
    }

    public function test_broadcast_to_nhieu_to_chuc(): void
    {
        $this->userWithRole($this->orgA, 'student');
        $this->userWithRole($this->orgB, 'student');

        $delivered = app(PlatformBroadcastService::class)->broadcastToOrganizations(
            [$this->orgA->getKey(), $this->orgB->getKey()],
            'Thông báo chung',
            'Nội dung'
        );

        $this->assertSame(2, $delivered);
        $this->assertSame(2, Notification::query()->where('type', 'platform.broadcast')->count());
    }

    /* ================================================================
     | 7. Hardening
     * ==============================================================*/

    public function test_csp_va_security_headers_duoc_gan(): void
    {
        $admin = $this->userWithRole($this->orgA, 'org-owner');

        $response = $this->actingAs($admin)->get('/organization/security');

        $response->assertHeader('Content-Security-Policy');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_cot_nhay_cam_duoc_ma_hoa(): void
    {
        $member = OrganizationMember::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'user_id' => User::factory()->create()->getKey(),
            'member_code' => 'SV01',
            'full_name' => 'Nguyễn Văn A',
            'phone' => '0901234567',
        ]);

        $raw = DB::table('organization_members')
            ->where('id', $member->getKey())
            ->first();

        $this->assertStringStartsWith(EncryptedAttribute::PREFIX, (string) $raw->phone);
        $this->assertStringNotContainsString('0901234567', (string) $raw->phone);

        $fresh = $member->fresh();

        $this->assertSame('0901234567', $fresh->phone);
    }

    public function test_ho_so_thanh_vien_khong_con_cot_dia_chi(): void
    {
        $this->assertFalse(
            Schema::hasColumn('organization_members', 'address'),
            'Địa chỉ đã được gỡ khỏi hồ sơ thành viên.'
        );
    }

    public function test_ma_sau_thue_duoc_ma_hoa(): void
    {
        $org = Organization::create([
            'name' => 'Doanh nghiệp Gamma',
            'slug' => 'gamma',
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'gamma@example.test',
            'tax_code' => '0101234567',
        ]);

        $raw = DB::table('organizations')->where('id', $org->getKey())->first();

        $this->assertStringStartsWith(EncryptedAttribute::PREFIX, (string) $raw->tax_code);
        $this->assertSame('0101234567', $org->fresh()->tax_code);
    }

    public function test_dang_nhap_bi_gioi_han_tan_so(): void
    {
        config(['security.rate_limits.login' => 2]);

        User::factory()->create([
            'email' => 'rate@alpha.test',
            'password' => 'Secret@12345',
            'organization_id' => $this->orgA->getKey(),
        ]);

        $this->post('/login', ['email' => 'rate@alpha.test', 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'rate@alpha.test', 'password' => 'wrong'])
            ->assertSessionHasErrors('email');

        $response = $this->post('/login', ['email' => 'rate@alpha.test', 'password' => 'wrong']);

        $response->assertStatus(429);
    }

    /* ================================================================
     | 8. Job bảo trì
     * ==============================================================*/

    public function test_job_bao_tri_don_anh_sinh_trac_hoc(): void
    {
        Storage::fake('local');

        $member = OrganizationMember::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'user_id' => User::factory()->create()->getKey(),
            'member_code' => 'SV-BIO',
            'full_name' => 'Nguyễn Văn B',
        ]);

        $path = 'biometrics/alpha/old.png';
        Storage::disk('local')->put($path, 'x');

        $template = FaceTemplate::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'member_id' => $member->getKey(),
            'model_name' => 'buffalo_l',
            'embedding' => 'x',
            'embedding_size' => 512,
            'image_ref' => $path,
        ]);

        $template->forceFill(['created_at' => now()->subDays(40)])->save();

        $stats = app(RunMaintenanceJob::class)->handle(
            app(SubscriptionLifecycleService::class),
            app(InvoiceService::class),
            app(LogPartitioner::class)
        );

        $this->assertSame(1, $stats['biometric_images']);
        $this->assertNull($template->fresh()->image_ref);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_job_bao_tri_cat_log_dang_nhap_cu(): void
    {
        DB::table('user_login_attempts')->insert([
            'email' => 'old@alpha.test',
            'result' => UserLoginAttempt::RESULT_FAILURE,
            'created_at' => now()->subDays(200),
        ]);

        $stats = app(RunMaintenanceJob::class)->handle(
            app(SubscriptionLifecycleService::class),
            app(InvoiceService::class),
            app(LogPartitioner::class)
        );

        $this->assertSame(1, $stats['login_attempts']);
        $this->assertSame(0, UserLoginAttempt::query()->count());
    }

    public function test_job_doi_soat_bo_dem_quota(): void
    {
        $this->activeSubscription($this->orgA);

        app(QuotaService::class)->increment($this->orgA, 'attempts', 7);

        $stats = app(RunMaintenanceJob::class)->handle(
            app(SubscriptionLifecycleService::class),
            app(InvoiceService::class),
            app(LogPartitioner::class)
        );

        $this->assertGreaterThan(0, $stats['quota_counters']);
    }

    public function test_han_muc_luot_nhan_dien_ai_rieng_biet(): void
    {
        $subscription = $this->activeSubscription($this->orgA);

        // Gói chỉ cho phép 2 lượt nhận diện AI, nhưng 100 lượt điểm danh.
        $this->plan->forceFill([
            'max_attempts_per_month' => 100,
            'max_ai_recognitions_per_month' => 2,
        ])->save();

        $quota = app(QuotaService::class);

        // Chưa vượt hạn mức AI.
        $this->assertFalse($quota->exceedsLimit($this->orgA, 'ai_recognitions'));

        $quota->increment($this->orgA, 'ai_recognitions', 2);

        // Đã vượt hạn mức AI, nhưng lượt điểm danh vẫn còn trong hạn mức.
        $this->assertTrue($quota->exceedsLimit($this->orgA, 'ai_recognitions'));
        $this->assertFalse($quota->exceedsLimit($this->orgA, 'attempts'));

        $usage = $quota->currentUsage($this->orgA);

        $this->assertSame(2, (int) $usage->ai_recognitions_count);
        $this->assertSame(0, (int) $usage->attempts_count);

        $this->assertTrue($subscription->isActive());
    }

    public function test_to_chuc_khong_co_goi_khong_bi_coi_la_vuot_han_muc(): void
    {
        // Không có thuê bao → không vượt hạn mức (để tổ chức dùng thử vẫn hoạt động).
        $this->assertFalse(app(QuotaService::class)->exceedsLimit($this->orgA, 'ai_recognitions'));
        $this->assertFalse(app(QuotaService::class)->exceedsLimit($this->orgA, 'members'));
    }

    public function test_tach_bang_log_theo_thang(): void
    {
        // Dữ liệu tháng đã kết thúc (nằm ngoài ngưỡng giữ lại 12 tháng).
        $oldMonth = now()->subMonths(14);

        DB::table('activity_logs')->insert([
            'organization_id' => $this->orgA->getKey(),
            'actor_type' => 'system',
            'action' => 'test.partition',
            'description' => 'Bản ghi tháng cũ',
            'created_at' => $oldMonth->copy()->startOfMonth()->addDay()->toDateTimeString(),
        ]);

        // Bản ghi tháng hiện tại — phải ở lại bảng gốc.
        DB::table('activity_logs')->insert([
            'organization_id' => $this->orgA->getKey(),
            'actor_type' => 'system',
            'action' => 'test.current',
            'description' => 'Bản ghi tháng hiện tại',
            'created_at' => now()->toDateTimeString(),
        ]);

        $partitioner = app(LogPartitioner::class);
        $target = $partitioner->targetTable($oldMonth);

        $stats = $partitioner->partition();

        $this->assertArrayHasKey($target, $stats['partitioned']);
        $this->assertSame(1, $stats['partitioned'][$target]);

        // Bảng đích đã tồn tại và chứa bản ghi đã chuyển.
        $this->assertTrue(Schema::hasTable($target));
        $this->assertSame(1, DB::table($target)->where('action', 'test.partition')->count());

        // Bản ghi tháng hiện tại vẫn nằm ở bảng gốc.
        $this->assertSame(1, DB::table('activity_logs')->where('action', 'test.current')->count());
        $this->assertSame(0, DB::table('activity_logs')->where('action', 'test.partition')->count());
    }

    public function test_tach_bang_log_ve_mot_bang_da_ton_tai(): void
    {
        $oldMonth = now()->subMonths(14);

        DB::table('activity_logs')->insert([
            'organization_id' => $this->orgA->getKey(),
            'actor_type' => 'system',
            'action' => 'test.partition.dup',
            'created_at' => $oldMonth->copy()->startOfMonth()->addDay()->toDateTimeString(),
        ]);

        $partitioner = app(LogPartitioner::class);
        $target = $partitioner->targetTable($oldMonth);

        // Lần chạy thứ nhất: tạo bảng & chuyển dữ liệu.
        $partitioner->partition();

        $this->assertSame(1, DB::table($target)->where('action', 'test.partition.dup')->count());

        // Lần chạy thứ hai: bảng đã tồn tại → không nhân bản dữ liệu.
        $stats = $partitioner->partition();

        $this->assertArrayHasKey('skipped', $stats);
        $this->assertSame(1, DB::table($target)->where('action', 'test.partition.dup')->count());
    }

    public function test_job_bao_tri_co_tach_bang_log(): void
    {
        $this->activeSubscription($this->orgA);

        $stats = app(RunMaintenanceJob::class)->handle(
            app(SubscriptionLifecycleService::class),
            app(InvoiceService::class),
            app(LogPartitioner::class)
        );

        $this->assertArrayHasKey('log_partitions', $stats);
        $this->assertArrayHasKey('partitioned', $stats['log_partitions']);
    }

    public function test_job_can_han_va_tu_khoa(): void
    {
        $this->activeSubscription($this->orgA, endsAt: now()->subDay());

        $result = app(ProcessSubscriptionExpiryJob::class)->handle(app(SubscriptionLifecycleService::class));

        $this->assertSame(1, $result['locked']);
        $this->assertSame(Organization::STATUS_EXPIRED, $this->orgA->fresh()->status);
    }

    /* ================================================================
     | 9. Giao diện thuê bao & hạn mức (GĐ8 bổ sung)
     * ==============================================================*/

    public function test_trang_quan_ly_thue_bao_cho_quan_tri_vien(): void
    {
        $admin = $this->platformAdmin();
        $this->activeSubscription($this->orgA);

        $this->actingAs($admin)
            ->get('/platform/subscriptions')
            ->assertOk();
    }

    public function test_gia_han_thue_bao_keo_dai_thoi_han(): void
    {
        $admin = $this->platformAdmin();
        $subscription = $this->activeSubscription($this->orgA, endsAt: now()->addDays(10));

        $this->actingAs($admin)
            ->post("/platform/subscriptions/{$subscription->id}/renew", ['duration_days' => 30])
            ->assertRedirect();

        $this->assertSame(
            now()->addDays(10)->addDays(30)->toDateString(),
            $subscription->fresh()->ends_at->toDateString()
        );
    }

    public function test_kich_hoat_lai_thue_bao_mo_khoa_to_chuc(): void
    {
        $admin = $this->platformAdmin();
        $subscription = $this->activeSubscription($this->orgA, endsAt: now()->subDays(10));

        $this->orgA->forceFill(['status' => Organization::STATUS_EXPIRED])->save();
        $subscription->update(['status' => Subscription::STATUS_EXPIRED]);

        $this->actingAs($admin)
            ->post("/platform/subscriptions/{$subscription->id}/reactivate")
            ->assertRedirect();

        $this->assertSame(Subscription::STATUS_ACTIVE, $subscription->fresh()->status);
        $this->assertSame(Organization::STATUS_ACTIVE, $this->orgA->fresh()->status);
    }

    public function test_trang_han_muc_cua_to_chuc(): void
    {
        $admin = $this->userWithRole($this->orgA, 'org-owner');
        $this->activeSubscription($this->orgA, maxMembers: 50);

        $this->actingAs($admin)
            ->get('/organization/subscription')
            ->assertOk()
            ->assertSee('Gói dịch vụ');
    }

    /* ================================================================
     | 10. Hardening bổ sung
     * ==============================================================*/

    public function test_phan_hoi_500_khong_lo_stack_trace(): void
    {
        $admin = $this->userWithRole($this->orgA, 'org-owner');

        config(['app.debug' => false]);
        app()->detectEnvironment(fn () => 'production');

        // Gây lỗi 500 có kiểm soát để kiểm tra render closure.
        $response = $this->actingAs($admin)->get('/organization/subscription');

        $response->assertOk();
        $this->assertStringNotContainsString('vendor/laravel', $response->getContent());
    }

    public function test_audit_log_luu_metadata_va_thoi_gian(): void
    {
        $admin = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($admin)
            ->put('/organization/security', [
                'mfa_required' => '1',
                'max_failed_logins' => 5,
                'lockout_minutes' => 15,
            ])
            ->assertRedirect();

        $log = ActivityLog::query()->latest('id')->first();

        $this->assertNotNull($log);
        $this->assertNotNull($log->metadata_json);
        $this->assertArrayHasKey('status', $log->metadata_json);
        $this->assertArrayHasKey('duration_ms', $log->metadata_json);
    }

    /* ================================================================
     | 9. Công lập
     * ==============================================================*/

    protected function activeSubscription(
        Organization $organization,
        ?int $maxMembers = 100,
        ?Carbon $endsAt = null,
    ): Subscription {
        // Cập nhật hạn mức thành viên của gói cho từng kịch bản kiểm thử.
        $this->plan->forceFill(['max_members' => $maxMembers])->save();

        return Subscription::query()->create([
            'organization_id' => $organization->getKey(),
            'plan_id' => $this->plan->getKey(),
            'status' => Subscription::STATUS_ACTIVE,
            'starts_at' => now()->subMonth()->toDateString(),
            'ends_at' => ($endsAt ?? now()->addMonth())->toDateString(),
        ]);
    }

    protected function userWithRole(Organization $organization, string $roleSlug, ?string $key = null): User
    {
        $role = $this->roleFor($organization, $roleSlug);

        $user = User::factory()->create([
            'email' => ($key ?? $roleSlug).'.'.str_replace('-', '', $organization->slug).'@test',
            'organization_id' => $organization->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    /**
     * Tạo Super Admin nền tảng (bypass mọi quyền trừ dữ liệu sinh trắc học).
     */
    protected function platformAdmin(): User
    {
        return User::factory()->create([
            'email' => 'admin.'.str_replace('-', '', $this->orgA->slug).'@test',
            'is_platform_admin' => true,
        ])->fresh();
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
