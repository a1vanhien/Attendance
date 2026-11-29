<?php

namespace Tests\Feature;

use App\Models\ClassRoom;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\Organization\MemberImportService;
use App\Support\Navigation;
use App\Support\PermissionCatalog;
use App\Support\Vertical\OrganizationVertical;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Kiểm tra mô hình 4 TẦNG + 3 VERTICAL.
 *
 *   1. Super Admin      → duyệt tổ chức & thuê bao
 *   2. Tổ chức          → quản lý giáo viên / giảng viên / quản lý
 *   3. Giáo viên        → quản lý học sinh / sinh viên / nhân viên
 *   4. Học sinh         → cổng thành viên
 *
 * Vertical:
 *   - `organization` — Tổ chức chung (không Lớp học / Khóa học)
 *   - `university`   — Trường Đại học
 *   - `school`       — Trường phổ thông
 */
class VerticalOrganizationTest extends TestCase
{
    use RefreshDatabase;

    protected Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (PermissionCatalog::PERMISSIONS as $name => $meta) {
            Permission::firstOrCreate(['name' => $name], ['module' => $meta['module']]);
        }

        $this->plan = Plan::query()->create([
            'code' => 'basic',
            'name' => 'Cơ bản',
            'price' => 3_000_000,
            'currency' => 'VND',
            'billing_period' => 'yearly',
            'duration_days' => 365,
            'max_members' => 500,
            'is_active' => true,
        ]);
    }

    /* ================================================================
     | 1. Domain vertical
     * ==============================================================*/

    public function test_ba_vertical_co_nhan_nhan_tinh_nang(): void
    {
        $school = OrganizationVertical::school();
        $university = OrganizationVertical::university();
        $organization = OrganizationVertical::organization();

        // Nhãn thành viên.
        $this->assertSame('Học sinh', $school->studentLabel);
        $this->assertSame('Giáo viên', $school->teacherLabel);
        $this->assertSame('Sinh viên', $university->studentLabel);
        $this->assertSame('Giảng viên', $university->teacherLabel);
        $this->assertSame('Nhân viên', $organization->studentLabel);
        $this->assertSame('Quản lý', $organization->managerLabel);

        // Cấu trúc tổ chức.
        $this->assertSame('Khối', $school->unitLabel);
        $this->assertSame('Khoa', $university->unitLabel);
        $this->assertSame('Phòng ban', $organization->unitLabel);

        // Tính năng.
        $this->assertTrue($school->hasClasses);
        $this->assertTrue($school->hasCourses);
        $this->assertTrue($school->hasTerms);

        $this->assertTrue($university->hasClasses);
        $this->assertTrue($university->hasCourses);

        // Tổ chức chung: ẩn Lớp học / Khóa học / Học kỳ.
        $this->assertFalse($organization->hasClasses);
        $this->assertFalse($organization->hasCourses);
        $this->assertFalse($organization->hasTerms);
    }

    public function test_vai_tro_luon_co_du_5_vai_tro_chuan_theo_moi_vertical(): void
    {
        $school = OrganizationVertical::school();
        $organization = OrganizationVertical::organization();

        // Mọi vertical đều có đủ 5 vai trò cố định.
        $this->assertSame(
            ['org-owner', 'org-admin', 'dept-head', 'instructor', 'student'],
            \App\Support\PermissionCatalog::roleSlugsFor($school)
        );
        $this->assertSame(
            ['org-owner', 'org-admin', 'dept-head', 'instructor', 'student'],
            \App\Support\PermissionCatalog::roleSlugsFor($organization)
        );
    }

    public function test_organization_derive_dung_vertical_theo_type(): void
    {
        $school = $this->makeOrganization('TRUONG', Organization::TYPE_SCHOOL);
        $university = $this->makeOrganization('DAI-HOC', Organization::TYPE_UNIVERSITY);
        $college = $this->makeOrganization('CAO-DANG', Organization::TYPE_COLLEGE);
        $company = $this->makeOrganization('CONG-TY', Organization::TYPE_COMPANY);
        $training = $this->makeOrganization('TRUNG-TAM', Organization::TYPE_TRAINING_CENTER);

        $this->assertSame(OrganizationVertical::KEY_SCHOOL, $school->vertical()->key);
        $this->assertSame(OrganizationVertical::KEY_UNIVERSITY, $university->vertical()->key);
        $this->assertSame(OrganizationVertical::KEY_UNIVERSITY, $college->vertical()->key);
        $this->assertSame(OrganizationVertical::KEY_ORGANIZATION, $company->vertical()->key);
        $this->assertSame(OrganizationVertical::KEY_ORGANIZATION, $training->vertical()->key);
    }

    /* ================================================================
     | 2. Đăng ký tổ chức — 3 loại + chọn gói
     * ==============================================================*/

    public function test_trang_dang_ky_mo_ba_loai_to_chuc(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk();
        $response->assertSee('value="school"', false);
        $response->assertSee('value="university"', false);
        $response->assertSee('value="other"', false);
        $response->assertSee('Gói dịch vụ', false);
    }

    public function test_dang_ky_to_chuc_chung_tao_subscription_cho_duyet(): void
    {
        $this->post(route('register.store'), [
            'organization_name' => 'Công ty Minh Họa',
            'organization_type' => Organization::TYPE_OTHER,
            'contact_name' => 'Nguyễn Văn A',
            'contact_email' => 'contact@congty.test',
            'admin_name' => 'Giám đốc',
            'admin_email' => 'owner@congty.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'plan_id' => $this->plan->getKey(),
            'terms' => '1',
        ])->assertRedirect(route('register.pending'));

        $organization = Organization::query()->where('slug', 'cong-ty-minh-hoa')->firstOrFail();

        $this->assertSame(Organization::TYPE_OTHER, $organization->type);
        $this->assertSame(OrganizationVertical::KEY_ORGANIZATION, $organization->vertical()->key);
        $this->assertSame(Organization::STATUS_PENDING, $organization->status);

        $this->assertDatabaseHas('subscriptions', [
            'organization_id' => $organization->getKey(),
            'plan_id' => $this->plan->getKey(),
            'status' => Subscription::STATUS_PENDING,
            'source' => Subscription::SOURCE_ORGANIZATION,
        ]);
    }

    public function test_dang_ky_bat_buoc_chon_goi_dich_vu(): void
    {
        $this->post(route('register.store'), [
            'organization_name' => 'Trường Không Gói',
            'organization_type' => Organization::TYPE_SCHOOL,
            'contact_name' => 'Nguyễn Văn A',
            'contact_email' => 'contact@khonggoi.test',
            'admin_name' => 'Hiệu trưởng',
            'admin_email' => 'owner@khonggoi.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'terms' => '1',
        ])->assertSessionHasErrors('plan_id');

        $this->assertDatabaseMissing('organizations', ['slug' => 'truong-khong-goi']);
    }

    public function test_dang_ky_loai_to_chuc_khong_cong_khai_bi_tu_choi(): void
    {
        $this->post(route('register.store'), [
            'organization_name' => 'Công ty Nội Bộ',
            'organization_type' => Organization::TYPE_COMPANY,
            'contact_name' => 'Nguyễn Văn A',
            'contact_email' => 'contact@noibo.test',
            'admin_name' => 'Giám đốc',
            'admin_email' => 'owner@noibo.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'plan_id' => $this->plan->getKey(),
            'terms' => '1',
        ])->assertSessionHasErrors('organization_type');
    }

    /* ================================================================
     | 3. Luồng thuê bao: tổ chức xin → Super Admin duyệt
     * ==============================================================*/

    public function test_to_chuc_gui_yeu_cau_thue_bao_va_super_admin_duyet(): void
    {
        $organization = $this->makeOrganization('TRUONG', Organization::TYPE_SCHOOL);
        $owner = $this->userWithRole($organization, 'org-owner');

        // Yêu cầu thuê bao từ tổ chức.
        $this->actingAs($owner)
            ->post(route('organization.subscription.request'), ['plan_id' => $this->plan->getKey()])
            ->assertSessionHas('status');

        $subscription = Subscription::query()
            ->where('organization_id', $organization->getKey())
            ->where('status', Subscription::STATUS_PENDING)
            ->firstOrFail();

        $this->assertSame(Subscription::SOURCE_ORGANIZATION, $subscription->source);

        // Super Admin duyệt.
        $superAdmin = User::factory()->create([
            'email' => 'root@platform.test',
            'is_platform_admin' => true,
        ]);

        $this->actingAs($superAdmin)
            ->post(route('platform.subscriptions.approve', $subscription))
            ->assertSessionHas('status');

        $subscription->refresh();

        $this->assertSame(Subscription::STATUS_ACTIVE, $subscription->status);
        $this->assertTrue($subscription->isActive());

        // Hóa đơn được sinh kèm.
        $this->assertDatabaseHas('invoices', ['subscription_id' => $subscription->getKey()]);
    }

    public function test_super_admin_tu_choi_yeu_cau_thue_bao(): void
    {
        $organization = $this->makeOrganization('TRUONG', Organization::TYPE_SCHOOL);
        $owner = $this->userWithRole($organization, 'org-owner');

        $this->actingAs($owner)
            ->post(route('organization.subscription.request'), ['plan_id' => $this->plan->getKey()]);

        $subscription = Subscription::query()
            ->where('organization_id', $organization->getKey())
            ->where('status', Subscription::STATUS_PENDING)
            ->firstOrFail();

        $superAdmin = User::factory()->create([
            'email' => 'root@platform.test',
            'is_platform_admin' => true,
        ]);

        $this->actingAs($superAdmin)
            ->post(route('platform.subscriptions.reject', $subscription), ['reason' => 'Chưa đủ thông tin'])
            ->assertSessionHas('status');

        $subscription->refresh();

        $this->assertSame(Subscription::STATUS_CANCELLED, $subscription->status);
    }

    public function test_to_chuc_khong_gui_duoc_hai_yeu_cau_cho_duyet(): void
    {
        $organization = $this->makeOrganization('TRUONG', Organization::TYPE_SCHOOL);
        $owner = $this->userWithRole($organization, 'org-owner');

        $this->actingAs($owner)
            ->post(route('organization.subscription.request'), ['plan_id' => $this->plan->getKey()])
            ->assertSessionHas('status');

        $this->actingAs($owner)
            ->post(route('organization.subscription.request'), ['plan_id' => $this->plan->getKey()])
            ->assertSessionHasErrors('plan_id');
    }

    /* ================================================================
     | 4. Cấp tài khoản tự động
     | ==============================================================*/

    public function test_import_hoc_sinh_tao_mat_khau_theo_ngay_sinh(): void
    {
        $organization = $this->makeOrganization('TRUONG', Organization::TYPE_SCHOOL);

        $csv = "full_name,member_code,email,dob,role\n"
            ."Nguyễn Văn A,HS-001,hs001@test,12/05/2003,student\n";

        $result = app(MemberImportService::class)->import($organization, $csv);

        $this->assertSame(1, $result['created']);
        $this->assertSame([], $result['errors']);

        $member = OrganizationMember::query()->where('member_code', 'HS-001')->firstOrFail();

        $this->assertSame('student', $member->role?->slug);
        $this->assertSame('2003-05-12', $member->dob?->toDateString());

        // Mật khẩu = ngày sinh ddmmyyyy.
        $this->assertTrue(
            \Illuminate\Support\Facades\Hash::check('12052003', $member->user->password)
        );

        // Thành viên được buộc đổi mật khẩu.
        $this->assertTrue((bool) $member->user->must_change_password);
    }

    public function test_import_thieu_ngay_sinh_bi_bao_loi(): void
    {
        $organization = $this->makeOrganization('TRUONG', Organization::TYPE_SCHOOL);

        $csv = "full_name,member_code,email,dob,role\n"
            ."Nguyễn Văn B,HS-002,hs002@test,,student\n";

        $result = app(MemberImportService::class)->import($organization, $csv);

        $this->assertSame(0, $result['created']);
        $this->assertNotEmpty($result['errors']);
        $this->assertStringContainsString('ngày sinh', $result['errors'][0]);
    }

    public function test_import_giao_vien_co_role_va_lop(): void
    {
        $organization = $this->makeOrganization('TRUONG', Organization::TYPE_SCHOOL);

        $classroom = ClassRoom::query()->create([
            'organization_id' => $organization->getKey(),
            'name' => 'Lớp 10A',
            'code' => 'LOP-10A',
            'status' => 'active',
        ]);

        $csv = "full_name,member_code,email,dob,role,classes\n"
            ."Trần Thị B,GV-001,gv001@test,03/11/1988,instructor,LOP-10A\n";

        $result = app(MemberImportService::class)->import($organization, $csv);

        $this->assertSame(1, $result['created'], implode(' | ', $result['errors']));

        $member = OrganizationMember::query()->where('member_code', 'GV-001')->firstOrFail();

        // Vai trò theo cột `role`.
        $this->assertTrue($member->user->roles->contains('slug', 'instructor'));

        // Được phân công phụ trách lớp.
        $this->assertDatabaseHas('teaching_assignments', [
            'member_id' => $member->getKey(),
            'class_id' => $classroom->getKey(),
        ]);
    }

    public function test_import_vai_tro_khong_hop_le_bi_tu_choi(): void
    {
        $organization = $this->makeOrganization('CONG-TY', Organization::TYPE_COMPANY);

        $csv = "full_name,member_code,email,dob,role\n"
            ."Nguyễn Văn C,HS-003,hs003@test,12/05/2003,khong-ton-tai\n";

        $result = app(MemberImportService::class)->import($organization, $csv);

        $this->assertSame(0, $result['created']);
        $this->assertNotEmpty($result['errors']);
    }

    public function test_mau_import_theo_vertical(): void
    {
        $schoolCsv = MemberImportService::templateCsv(OrganizationVertical::school());
        $companyCsv = MemberImportService::templateCsv(OrganizationVertical::organization());

        // Mẫu CSV luôn dùng 4 vai trò chuẩn.
        $this->assertStringContainsString('GV-', $schoolCsv);
        $this->assertStringContainsString('instructor', $schoolCsv);
        $this->assertStringContainsString('instructor', $companyCsv);
    }

    /* ================================================================
     | 5. Giao diện động theo vertical
     | ==============================================================*/

    public function test_menu_an_khoa_hoc_lop_hoc_voi_to_chuc_chung(): void
    {
        $company = $this->makeOrganization('CONG-TY', Organization::TYPE_COMPANY);
        $owner = $this->userWithRole($company, 'org-owner');

        $routes = $this->menuRoutes($owner);

        $this->assertNotContains('organization.courses.index', $routes);
        $this->assertNotContains('organization.classes.index', $routes);
        $this->assertContains('organization.members.index', $routes);
    }

    public function test_menu_hien_khoa_hoc_lop_hoc_voi_truong_hoc(): void
    {
        $school = $this->makeOrganization('TRUONG', Organization::TYPE_SCHOOL);
        $owner = $this->userWithRole($school, 'org-owner');

        $routes = $this->menuRoutes($owner);

        $this->assertContains('organization.courses.index', $routes);
        $this->assertContains('organization.classes.index', $routes);
    }

    public function test_nhan_giang_vien_doi_theo_vertical(): void
    {
        $school = $this->makeOrganization('TRUONG', Organization::TYPE_SCHOOL);
        $university = $this->makeOrganization('DAI-HOC', Organization::TYPE_UNIVERSITY);

        $this->assertSame(
            'Giáo viên',
            \App\Support\PermissionCatalog::roleNameFor('instructor', $school->vertical())
        );
        $this->assertSame(
            'Giảng viên',
            \App\Support\PermissionCatalog::roleNameFor('instructor', $university->vertical())
        );
    }

    public function test_role_theo_vertical(): void
    {
        $school = $this->makeOrganization('TRUONG', Organization::TYPE_SCHOOL);
        $company = $this->makeOrganization('CONG-TY', Organization::TYPE_COMPANY);

        $schoolRoles = $this->roleSlugs($school);
        $companyRoles = $this->roleSlugs($company);

        // Mọi tổ chức đều có đủ 4 vai trò cố định.
        foreach (['org-owner', 'dept-head', 'instructor', 'student'] as $slug) {
            $this->assertContains($slug, $schoolRoles);
            $this->assertContains($slug, $companyRoles);
        }
    }

    public function test_helper_blade_vertical_dung_nhan_theo_vertical(): void
    {
        $school = $this->makeOrganization('TRUONG', Organization::TYPE_SCHOOL);
        $company = $this->makeOrganization('CONG-TY', Organization::TYPE_COMPANY);

        $schoolProfile = $school->vertical();
        $companyProfile = $company->vertical();

        // Helper Blade `@vertical('studentLabel')` đọc từ hồ sơ vertical hiện tại.
        $this->assertSame('Học sinh', $schoolProfile->studentLabel);
        $this->assertSame('Nhân viên', $companyProfile->studentLabel);
        $this->assertSame('Giáo viên', $schoolProfile->teacherLabel);
        $this->assertSame('Nhân sự', $companyProfile->teacherLabel);

        // Directive đã được đăng ký trong AppServiceProvider.
        $directives = Blade::getCustomDirectives();
        $this->assertArrayHasKey('vertical', $directives);
    }

    /* ================================================================
     | Helpers
     * ==============================================================*/

    protected function makeOrganization(string $slug, string $type): Organization
    {
        return Organization::create([
            'name' => Str::headline($slug),
            'slug' => Str::slug($slug),
            'type' => $type,
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => Str::slug($slug).'@test',
            'settings_json' => Organization::defaultSettingsFor($type),
        ]);
    }

    protected function userWithRole(Organization $organization, string $roleSlug): User
    {
        app(\App\Services\Rbac\OrganizationRoleService::class)->ensureRole($organization, $roleSlug);

        $role = Role::query()
            ->where('organization_id', $organization->getKey())
            ->where('slug', $roleSlug)
            ->firstOrFail();

        $user = User::factory()->create([
            'email' => $roleSlug.'.'.$organization->slug.'@test',
            'organization_id' => $organization->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    /**
     * @return array<int, string>
     */
    protected function menuRoutes(User $user): array
    {
        $routes = [];

        foreach (Navigation::forUser($user, $user->organization?->vertical()) as $section) {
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

    /**
     * @return array<int, string>
     */
    protected function roleSlugs(Organization $organization): array
    {
        app(\App\Services\Rbac\OrganizationRoleService::class)->ensureStandardRoles($organization);

        return Role::query()
            ->where('organization_id', $organization->getKey())
            ->pluck('slug')
            ->all();
    }
}
