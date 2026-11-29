<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Navigation;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Kiểm tra menu điều hướng & hộp thư thông báo theo từng vai trò (GĐ9 — bổ sung).
 *
 * Mô hình 4 tầng được kiểm chứng:
 *  1. Super Admin  -> khu vực nền tảng.
 *  2. Chủ tổ chức / Quản trị viên -> quản lý toàn tổ chức.
 *  3. Giảng viên / Nhân sự -> điểm danh lớp, báo cáo đơn vị.
 *  4. Sinh viên -> chỉ cổng thành viên.
 */
class NavigationAndNotificationTest extends TestCase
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
            'email' => $roleSlug.'@'.str_replace('-', '', $organization->slug).'.test',
            'organization_id' => $organization->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    protected function superAdmin(): User
    {
        return User::factory()->create([
            'email' => 'superadmin@example.test',
            'is_platform_admin' => true,
            'organization_id' => null,
        ]);
    }

    protected function studentOf(Organization $organization, string $email): User
    {
        $user = User::factory()->create([
            'email' => $email,
            'organization_id' => $organization->getKey(),
        ]);

        OrganizationMember::updateOrCreate(
            ['organization_id' => $organization->getKey(), 'user_id' => $user->getKey()],
            [
                'member_code' => 'SV-'.strtoupper(substr(md5($email), 0, 6)),
                'full_name' => $user->name,
                'status' => 'active',
            ]
        );

        // Sinh viên chỉ có vai trò `student` trong tổ chức.
        $role = Role::updateOrCreate(
            ['organization_id' => $organization->getKey(), 'slug' => 'student'],
            [
                'name' => 'Sinh viên',
                'is_system' => true,
                'hierarchy_level' => 5,
            ]
        );

        $names = PermissionCatalog::expand(PermissionCatalog::ORGANIZATION_ROLES['student']['permissions']);
        $role->permissions()->sync(Permission::whereIn('name', $names)->pluck('id')->all());

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    /**
     * @return array<int, string>
     */
    protected function routeNames(array $sections): array
    {
        $routes = [];

        foreach ($sections as $section) {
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

    // ---------------------------------------------------------------------
    // Menu theo vai trò
    // ---------------------------------------------------------------------

    public function test_super_admin_thay_menu_quan_tri_no_tang(): void
    {
        $sections = Navigation::forUser($this->superAdmin());
        $routes = $this->routeNames($sections);

        $this->assertContains('platform.organizations.index', $routes);
        $this->assertContains('platform.plans.index', $routes);
        $this->assertContains('platform.subscriptions.index', $routes);
        $this->assertContains('platform.notifications.index', $routes);
        $this->assertContains('platform.logs.index', $routes);
    }

    public function test_quan_tri_to_chuc_thay_menu_quan_ly_to_chuc(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');
        $routes = $this->routeNames(Navigation::forUser($owner));

        $this->assertContains('organization.members.index', $routes);
        $this->assertNotContains('organization.accounts.index', $routes);
        $this->assertNotContains('organization.invitations.index', $routes);
        $this->assertContains('organization.classes.index', $routes);
        $this->assertContains('organization.subscription.index', $routes);

        // Hub cài đặt tổ chức thay cho các trang cấu hình rải rác.
        $this->assertContains('organization.settings.index', $routes);
        $this->assertNotContains('organization.roles.index', $routes);
        $this->assertNotContains('organization.profile.edit', $routes);

        // Nhóm "Cá nhân" đã gỡ khỏi menu tổ chức.
        $this->assertNotContains('notifications.index', $routes);
    }

    public function test_giang_vien_khong_thay_menu_quan_ly_keo_dai(): void
    {
        $instructor = $this->userWithRole($this->orgA, 'instructor');
        $routes = $this->routeNames(Navigation::forUser($instructor));

        // Giảng viên được điểm danh lớp & xem báo cáo đơn vị.
        $this->assertContains('organization.attendance.sessions.index', $routes);
        $this->assertContains('reports.overview', $routes);

        // Giảng viên KHÔNG được quản lý tài khoản quản trị / gửi lời mời.
        // (Giảng viên vẫn xem được danh sách thành viên & vai trò để phối hợp lớp học.)
        $this->assertNotContains('organization.accounts.index', $routes);
        $this->assertNotContains('organization.invitations.index', $routes);
    }

    public function test_sinh_vien_thay_menu_cong_thanh_vien(): void
    {
        $student = $this->studentOf($this->orgA, 'sv@dai-hoc-a.test');
        $routes = $this->routeNames(Navigation::forUser($student));

        $this->assertContains('member.portal.index', $routes);
        $this->assertContains('member.history.index', $routes);

        // Hộp thư & Hồ sơ của tôi ở thanh đầu, không lặp trong sidebar.
        $this->assertNotContains('member.notifications.index', $routes);
        $this->assertNotContains('notifications.index', $routes);
        $this->assertNotContains('account.settings', $routes);

        // Sinh viên KHÔNG thấy menu quản trị.
        $this->assertNotContains('organization.members.index', $routes);
        $this->assertNotContains('organization.attendance.sessions.index', $routes);
        $this->assertNotContains('organization.accounts.index', $routes);
    }

    public function test_khong_dang_nhap_thi_khong_co_menu(): void
    {
        $this->assertSame([], Navigation::forUser(null));
    }

    public function test_menu_khong_chua_route_khong_ton_tai(): void
    {
        foreach ([$this->superAdmin(), $this->userWithRole($this->orgA, 'org-owner'), $this->userWithRole($this->orgA, 'instructor')] as $user) {
            foreach ($this->routeNames(Navigation::forUser($user)) as $route) {
                $this->assertTrue(
                    Route::has($route),
                    "Route [{$route}] không tồn tại."
                );
            }
        }
    }

    // ---------------------------------------------------------------------
    // Hộp thư thông báo
    // ---------------------------------------------------------------------

    public function test_moi_vai_tro_da_dang_nhap_dau_xem_duoc_hop_thu_thong_bao(): void
    {
        $superAdmin = $this->superAdmin();
        $owner = $this->userWithRole($this->orgA, 'org-owner');
        $student = $this->studentOf($this->orgA, 'sv2@dai-hoc-a.test');

        $this->actingAs($superAdmin)->get('/notifications')->assertOk();
        $this->actingAs($owner)->get('/notifications')->assertOk();
        $this->actingAs($student)->get('/notifications')->assertOk();
    }

    public function test_badge_dem_dung_thong_bao_chua_doc(): void
    {
        $student = $this->studentOf($this->orgA, 'sv3@dai-hoc-a.test');

        Notification::create([
            'organization_id' => $this->orgA->getKey(),
            'user_id' => $student->getKey(),
            'type' => 'test',
            'title' => 'Thông báo 1',
            'body' => 'Nội dung',
        ]);

        Notification::create([
            'organization_id' => $this->orgA->getKey(),
            'user_id' => $student->getKey(),
            'type' => 'test',
            'title' => 'Thông báo 2',
            'body' => 'Nội dung',
        ]);

        $response = $this->actingAs($student)->get('/notifications/unread-count');

        $response->assertOk();
        $this->assertSame(2, $response->json('data.unread_count'));
    }

    public function test_danh_dau_tat_ca_thong_bao_da_doc(): void
    {
        $student = $this->studentOf($this->orgA, 'sv4@dai-hoc-a.test');

        $notification = Notification::create([
            'organization_id' => $this->orgA->getKey(),
            'user_id' => $student->getKey(),
            'type' => 'test',
            'title' => 'Thông báo',
            'body' => 'Nội dung',
        ]);

        $this->actingAs($student)
            ->post('/notifications/read-all')
            ->assertRedirect();

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_khong_danh_dau_duoc_thong_bao_cua_nguoi_khac(): void
    {
        $student = $this->studentOf($this->orgA, 'sv5@dai-hoc-a.test');
        $other = $this->studentOf($this->orgA, 'sv6@dai-hoc-a.test');

        $notification = Notification::create([
            'organization_id' => $this->orgA->getKey(),
            'user_id' => $other->getKey(),
            'type' => 'test',
            'title' => 'Thông báo của người khác',
            'body' => 'Nội dung',
        ]);

        $this->actingAs($student)
            ->post('/notifications/'.$notification->getKey().'/read')
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_hop_thu_thong_bao_khong_leak_sang_to_chuc_khac(): void
    {
        $student = $this->studentOf($this->orgA, 'sv7@dai-hoc-a.test');

        Notification::create([
            'organization_id' => $this->orgB->getKey(),
            'user_id' => $student->getKey(),
            'type' => 'test',
            'title' => 'Thông báo tổ chức khác',
            'body' => 'Không được thấy',
        ]);

        $response = $this->actingAs($student)->get('/notifications');

        $response->assertOk();
        $response->assertDontSee('Thông báo tổ chức khác');
    }

    // ---------------------------------------------------------------------
    // Tổ chức gửi thông báo tới nhóm thành viên
    // ---------------------------------------------------------------------

    public function test_quan_tri_to_chuc_gui_thong_bao_cho_nhom_sinh_vien(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');
        $student = $this->studentOf($this->orgA, 'sv8@dai-hoc-a.test');

        $this->actingAs($owner)
            ->post('/organization/notifications', [
                'title' => 'Thay đổi lịch điểm danh',
                'body' => 'Lớp sẽ học online tuần sau.',
                'severity' => 'info',
                'audience' => 'students',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('notifications', [
            'organization_id' => $this->orgA->getKey(),
            'user_id' => $student->getKey(),
            'type' => 'organization.broadcast',
            'title' => 'Thay đổi lịch điểm danh',
        ]);
    }

    public function test_thong_bao_to_chuc_khong_vuot_ra_ngoai_to_chuc(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');
        $foreignStudent = $this->studentOf($this->orgB, 'sv9@dai-hoc-b.test');

        $this->actingAs($owner)
            ->post('/organization/notifications', [
                'title' => 'Thông báo nội bộ',
                'body' => 'Chỉ dành cho tổ chức A.',
                'severity' => 'info',
                'audience' => 'all',
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('notifications', [
            'user_id' => $foreignStudent->getKey(),
            'title' => 'Thông báo nội bộ',
        ]);
    }

    public function test_giang_vien_khong_co_quyen_gui_thong_bao_to_chuc(): void
    {
        $instructor = $this->userWithRole($this->orgA, 'instructor');

        $this->actingAs($instructor)
            ->get('/organization/notifications')
            ->assertForbidden();

        $this->actingAs($instructor)
            ->post('/organization/notifications', [
                'title' => 'Cố gửi',
                'body' => 'Nội dung',
                'severity' => 'info',
                'audience' => 'all',
            ])
            ->assertForbidden();
    }

    public function test_thong_bao_voi_nghom_doi_tuong_khong_hop_le_bi_tu_choi(): void
    {
        $owner = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($owner)
            ->post('/organization/notifications', [
                'title' => 'Tiêu đề',
                'body' => 'Nội dung',
                'severity' => 'info',
                'audience' => 'khong-ton-tai',
            ])
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------------
    // Chống hồi quy: route yêu cầu đăng nhập phải chuyển hướng về /login
    // (không phải 404 và không rò dữ liệu cho khách).
    // ---------------------------------------------------------------------

    public function test_route_yeu_cau_dang_nhap_cha_khong_bi_404(): void
    {
        foreach ([
            '/dashboard',
            '/notifications',
            '/notifications/unread-count',
            '/notifications/recent',
            '/organization/notifications',
            '/organization/members',
            '/member',
        ] as $url) {
            $response = $this->get($url);

            $this->assertNotSame(404, $response->getStatusCode(), "Route [{$url}] trả 404 thay vì yêu cầu đăng nhập.");
            $this->assertContains(
                $response->getStatusCode(),
                [302, 401],
                "Route [{$url}] trả mã {$response->getStatusCode()} không mong đợi."
            );
        }
    }

    public function test_badge_thong_bao_khong_le_khong_so_luong_cho_khach(): void
    {
        $response = $this->get('/notifications/unread-count');

        $response->assertRedirect(route('login'));
    }
}
