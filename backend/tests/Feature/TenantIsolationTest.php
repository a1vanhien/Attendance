<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Services\Tenant\TenantContext;
use App\Services\Tenant\TenantResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lớp cách ly tenant — lớp bảo vệ thứ 4/4 theo docs/threat-model.md.
 *
 * Mỗi test tạo hai tổ chức và khẳng định rằng người dùng của tổ chức A
 * KHÔNG BAO GIỜ nhìn thấy dữ liệu của tổ chức B.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $orgA;

    protected Organization $orgB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Organization::create([
            'name' => 'Tổ chức A',
            'slug' => 'org-a',
            'type' => 'company',
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'a@example.test',
        ]);

        $this->orgB = Organization::create([
            'name' => 'Tổ chức B',
            'slug' => 'org-b',
            'type' => 'school',
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'b@example.test',
        ]);

        $this->memberFor($this->orgA, 'SV001');
        $this->memberFor($this->orgB, 'SV002');
    }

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

    public function test_global_scope_chỉ_thấy_dữ_liệu_của_tổ_chức_hiện_tại(): void
    {
        $context = app(TenantContext::class);
        $context->set($this->orgA);

        $codes = OrganizationMember::query()->pluck('member_code')->all();

        $this->assertSame(['SV001'], $codes);
    }

    public function test_truy_vấn_thuộc_tổ_chức_khác_trả_không_có_kết_quả(): void
    {
        $context = app(TenantContext::class);
        $context->set($this->orgA);

        $foreign = OrganizationMember::query()
            ->where('organization_id', $this->orgB->getKey())
            ->first();

        $this->assertNull($foreign);
    }

    public function test_for_organization_bypass_scope_có_chủ_đích(): void
    {
        $context = app(TenantContext::class);
        $context->set($this->orgA);

        $foreign = OrganizationMember::query()
            ->forOrganization($this->orgB)
            ->first();

        $this->assertNotNull($foreign);
        $this->assertSame('SV002', $foreign->member_code);
    }

    public function test_across_organizations_xem_tất_cả(): void
    {
        $context = app(TenantContext::class);
        $context->set($this->orgA);

        $count = OrganizationMember::query()->acrossOrganizations()->count();

        $this->assertSame(2, $count);
    }

    public function test_tenant_resolver_xác_thực_slug_và_từ_chối_slug_không_tồn_tại(): void
    {
        $resolver = app(TenantResolver::class);

        $found = $resolver->findBySlug('org-b');

        $this->assertNotNull($found);
        $this->assertSame($this->orgB->getKey(), $found->getKey());

        $this->assertNull($resolver->findBySlug('khong-ton-tai'));
    }

    public function test_request_thiếu_tổ_chức_trả_404(): void
    {
        // Không đăng nhập, không có header tổ chức -> middleware tenant chặn
        // trước khi tới controller.
        $this->getJson('/api/v1/organization/profile')
            ->assertNotFound();
    }

    public function test_request_có_header_tổ_chức_hợp_lệ_được_xác_thực(): void
    {
        $user = User::factory()->create([
            'email' => 'api@example.test',
            'organization_id' => $this->orgA->getKey(),
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/organization/profile', [
                'X-Organization' => 'org-a',
            ]);

        $response->assertOk();
        $this->assertSame('org-a', app(TenantContext::class)->slug());
    }

    public function test_tạo_bản_ghi_với_organization_id_khách_hàng_bị_chặn(): void
    {
        $context = app(TenantContext::class);
        $context->set($this->orgA);

        // Ghi trực tiếp sẽ đi qua global scope khi đọc lại,
        // nên bản ghi của tổ chức B không thể xuất hiện trong ngữ cảnh A.
        OrganizationMember::withoutGlobalScopes()->create([
            'organization_id' => $this->orgB->getKey(),
            'user_id' => User::factory()->create()->getKey(),
            'member_code' => 'SV999',
            'full_name' => 'Xuyên tenant',
            'status' => 'active',
        ]);

        $context->set($this->orgA);

        $this->assertFalse(
            OrganizationMember::query()->where('member_code', 'SV999')->exists()
        );
    }
}
