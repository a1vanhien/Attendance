<?php

namespace Tests\Feature;

use App\Models\ClassRoom;
use App\Models\Course;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Navigation;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Menu phải đúng theo tầng vai trò:
 *
 *   Super Admin  → Quản trị nền tảng.
 *   Tổ chức     → Nhân sự · Cơ cấu & cấu hình · Điểm danh · Báo cáo · Cá nhân.
 *   Giảng viên  → Giảng dạy · Điểm danh · Báo cáo · Cá nhân (KHÔNG có menu quản trị).
 *   Sinh viên   → Cổng thành viên · Cá nhân (KHÔNG có menu quản trị).
 *
 * Đồng thời: không được có 2 mục trỏ cùng một route (gây rối menu).
 */
class MenuByRoleTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (PermissionCatalog::PERMISSIONS as $name => $meta) {
            Permission::firstOrCreate(['name' => $name], ['module' => $meta['module']]);
        }

        $this->org = Organization::create([
            'name' => 'Trường THPT Menu',
            'slug' => 'truong-thpt-menu',
            'type' => Organization::TYPE_SCHOOL,
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => 'menu@example.test',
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
            'email' => $roleSlug.'.'.uniqid().'@menu.test',
            'organization_id' => $this->org->getKey(),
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

        foreach (Navigation::forUser($user) as $section) {
            foreach ($section['items'] as $group) {
                foreach ($group['items'] ?? [] as $item) {
                    if (isset($item['route'])) {
                        $routes[] = $item['route'];
                    }
                }
            }
        }

        return $routes;
    }

    public function test_super_admin_chi_thay_menu_quan_tri_no_tang(): void
    {
        $admin = User::factory()->create([
            'email' => 'root@menu.test',
            'is_platform_admin' => true,
        ]);

        $routes = $this->menuRoutes($admin);

        $this->assertContains('platform.organizations.index', $routes);
        $this->assertContains('platform.plans.index', $routes);

        // Super Admin không cần menu quản trị tổ chức.
        $this->assertNotContains('organization.members.index', $routes);
    }

    public function test_to_chuc_thay_menu_quan_tri_va_co_muc_giao_vien(): void
    {
        $owner = $this->userWithRole('org-owner');
        $routes = $this->menuRoutes($owner);

        // Giáo viên + Sinh viên + Tài khoản quản trị đã gộp vào 1 trang "Tài khoản".
        $this->assertContains('organization.members.index', $routes);
        $this->assertNotContains('organization.teachers.index', $routes);
        $this->assertNotContains('organization.students.index', $routes);
        $this->assertNotContains('organization.accounts.index', $routes);
        $this->assertNotContains('organization.invitations.index', $routes);
        $this->assertContains('organization.classes.index', $routes);
        $this->assertContains('organization.courses.index', $routes);

        // Không thấy menu giảng viên.
        $this->assertNotContains('organization.teaching-courses.index', $routes);
        $this->assertNotContains('organization.teaching.index', $routes);
    }

    public function test_giang_vien_chi_thay_4_nhom_va_khong_thay_menu_quan_tri(): void
    {
        $instructor = $this->userWithRole('instructor');

        $sections = Navigation::forUser($instructor);
        $labels = array_column($sections, 'label');

        $this->assertCount(1, $sections);
        $this->assertSame('Giảng viên', $labels[0]);

        // Menu giảng viên PHẲNG — không dùng accordion.
        $this->assertSame('flat', $sections[0]['style']);

        $groupLabels = array_column($sections[0]['items'], 'label');

        $this->assertSame(
            ['Giảng dạy', 'Điểm danh', 'Theo dõi', 'Cá nhân'],
            $groupLabels,
        );

        $routes = $this->menuRoutes($instructor);

        $this->assertContains('organization.teaching-courses.index', $routes);
        $this->assertContains('organization.teaching.index', $routes);
        // "Sinh viên của tôi" trỏ vào trang Tài khoản (lọc tab Học sinh).
        $this->assertContains('organization.members.index', $routes);

        // KHÔNG lộ menu quản trị tổ chức.
        $this->assertNotContains('organization.teachers.index', $routes);
        $this->assertNotContains('organization.departments.index', $routes);
        $this->assertNotContains('organization.roles.index', $routes);
        $this->assertNotContains('organization.invitations.index', $routes);
        $this->assertNotContains('organization.accounts.index', $routes);
    }

    public function test_menu_giang_vien_phang_khong_co_muc_con(): void
    {
        $instructor = $this->userWithRole('instructor');

        foreach (Navigation::forUser($instructor) as $section) {
            foreach ($section['items'] as $group) {
                $this->assertArrayNotHasKey('children', $group, 'Menu phẳng không được có mục con.');
                $this->assertArrayHasKey('items', $group);
                $this->assertNotEmpty($group['items']);
            }
        }
    }

    public function test_to_chuc_van_dung_menu_phang(): void
    {
        $owner = $this->userWithRole('org-owner');

        $sections = Navigation::forUser($owner);

        // Menu tổ chức PHẲNG theo 4 nhóm — 1 lần bấm là tới đích.
        $this->assertSame('flat', $sections[0]['style']);

        $groupLabels = array_column($sections[0]['items'], 'label');

        $this->assertSame(
            ['Nhân sự', 'Điểm danh', 'Báo cáo', 'Cấu hình'],
            $groupLabels,
        );
    }

    public function test_menu_to_chuc_gom_trang_cai_dat_vao_hub(): void
    {
        $owner = $this->userWithRole('org-owner');
        $routes = $this->menuRoutes($owner);

        // Hub cài đặt tổ chức thay cho các trang cấu hình rải rác.
        $this->assertContains('organization.settings.index', $routes);

        $this->assertNotContains('organization.profile.edit', $routes);
        $this->assertNotContains('organization.branding.edit', $routes);
        $this->assertNotContains('organization.security.edit', $routes);
        $this->assertNotContains('organization.methods.edit', $routes);
        $this->assertNotContains('organization.roles.index', $routes);
        $this->assertNotContains('organization.departments.index', $routes);
        $this->assertNotContains('organization.notifications.index', $routes);

        // Nhóm "Cá nhân" đã bị gỡ khỏi menu tổ chức (chuyển sang menu tài khoản).
        $this->assertNotContains('notifications.index', $routes);
    }

    public function test_sinh_vien_chi_thay_cong_thanh_vien(): void
    {
        $student = $this->userWithRole('student');

        $sections = Navigation::forUser($student);
        $routes = $this->menuRoutes($student);

        $this->assertContains('member.portal.index', $routes);
        $this->assertContains('member.history.index', $routes);
        $this->assertContains('member.adjustments.index', $routes);

        // Hộp thư & Hồ sơ của tôi nằm ở thanh đầu (menu tài khoản), không lặp trong sidebar.
        $this->assertNotContains('notifications.index', $routes);
        $this->assertNotContains('account.settings', $routes);

        $this->assertNotContains('organization.attendance.sessions.index', $routes);
        $this->assertNotContains('organization.members.index', $routes);
        $this->assertNotContains('organization.teachers.index', $routes);
        $this->assertNotContains('organization.teaching-courses.index', $routes);
    }

    public function test_hinh_va_hop_thu_khong_b_lap_trong_sidebar(): void
    {
        $users = [
            $this->userWithRole('org-owner'),
            $this->userWithRole('org-owner'),
            $this->userWithRole('dept-head'),
            $this->userWithRole('instructor'),
            $this->userWithRole('student'),
        ];

        foreach ($users as $user) {
            $routes = $this->menuRoutes($user);

            $this->assertNotContains('account.settings', $routes, 'Hồ sơ của tôi chỉ nằm ở menu tài khoản góc trên phải.');
            $this->assertNotContains('notifications.index', $routes, 'Hộp thư chỉ nằm ở menu tài khoản góc trên phải.');
        }
    }

    public function test_menu_khong_co_route_trung_lap(): void
    {
        $users = [
            $this->userWithRole('org-owner'),
            $this->userWithRole('org-owner'),
            $this->userWithRole('dept-head'),
            $this->userWithRole('instructor'),
            $this->userWithRole('student'),
        ];

        foreach ($users as $user) {
            $routes = $this->menuRoutes($user);

            $this->assertSame(
                count($routes),
                count(array_unique($routes)),
                'Menu có route trùng lặp cho vai trò '.$user->email.'.',
            );
        }
    }

    public function test_menu_khong_chua_route_khong_ton_tai(): void
    {
        $users = [
            $this->userWithRole('org-owner'),
            $this->userWithRole('org-owner'),
            $this->userWithRole('dept-head'),
            $this->userWithRole('instructor'),
            $this->userWithRole('student'),
        ];

        foreach ($users as $user) {
            foreach ($this->menuRoutes($user) as $route) {
                $this->assertTrue(
                    \Illuminate\Support\Facades\Route::has($route),
                    "Route [{$route}] không tồn tại (vai trò: {$user->email}).",
                );
            }
        }
    }

    public function test_giang_vien_khong_co_quyen_quan_tri_to_chuc(): void
    {
        $instructor = $this->userWithRole('instructor');

        $this->assertFalse($instructor->can('organization.roles.view'));
        $this->assertFalse($instructor->can('organization.departments.view'));
        $this->assertTrue($instructor->can('organization.teaching_courses.view'));
        $this->assertTrue($instructor->can('organization.teaching_courses.manage'));
    }
}
