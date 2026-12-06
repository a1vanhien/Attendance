<?php

namespace Database\Seeders;

use App\Models\AttendanceMethod;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassRoom;
use App\Models\Course;
use App\Models\CourseProgram;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\OrganizationProfile;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * GĐ9 — hạng mục 9.1: dữ liệu mẫu quy mô lớn.
 *
 * Mục tiêu: tạo dữ liệu đủ lớn để
 * - kiểm thử hiệu năng báo cáo (9.2),
 * - UAT với tổ chức thật (9.3),
 * - kiểm thử bảo mật ở quy mô nhiều tenant (9.7).
 *
 * Cấu hình qua biến môi trường (mặc định hợp lý cho dev):
 * SEED_ORG_COUNT=5              số tổ chức
 * SEED_MEMBERS_PER_ORG=1000     số thành viên mỗi tổ chức
 * SEED_SESSIONS_PER_ORG=200      số phiên điểm danh mỗi tổ chức
 * SEED_SEEDER_CHUNK=500         kích thước lô khi chèn
*/
class DemoDataSeeder extends Seeder
{
    /**
     * Cấu hình các tổ chức mẫu (tên, loại, gói dịch vụ, trạng thái).
     *
     * @var array<int, array{name: string, slug: string, type: string, plan: string, status: string}>
    */
    private const ORGANIZATIONS = [
        ['name' => 'Trường Đại học Bách Khoa Hà Nội', 'slug' => 'dai-hoc-bach-khoa', 'type' => 'university', 'plan' => 'enterprise', 'status' => Organization::STATUS_ACTIVE],
        ['name' => 'Trường Đại học Quốc Gia TP.HCM', 'slug' => 'dai-hoc-quoc-gia', 'type' => 'university', 'plan' => 'professional', 'status' => Organization::STATUS_ACTIVE],
        ['name' => 'Trung tâm Đào tạo VinFast', 'slug' => 'vinfast-training', 'type' => 'training_center', 'plan' => 'professional', 'status' => Organization::STATUS_ACTIVE],
        ['name' => 'Công ty Công nghệ FPT', 'slug' => 'fpt-technology', 'type' => 'company', 'plan' => 'basic', 'status' => Organization::STATUS_ACTIVE],
        ['name' => 'Học viện Kỹ năng Số', 'slug' => 'hoc-vien-ky-nang-so', 'type' => 'training_center', 'plan' => 'trial', 'status' => Organization::STATUS_PENDING],
    ];

    /**
     * Tỉ lệ phân bố vai trò trong tổ chức.
     *
     * @var array<string, float>
    */
    private const ROLE_SLUG_WEIGHTS = [
        'student' => 0.84,
        'instructor' => 0.16,
    ];

    public function run(): void
    {
        $orgCount = (int) env('SEED_ORG_COUNT', 5);
        $membersPerOrg = (int) env('SEED_MEMBERS_PER_ORG', 1000);
        $sessionsPerOrg = (int) env('SEED_SESSIONS_PER_ORG', 200);
        $chunk = max(100, (int) env('SEED_SEEDER_CHUNK', 500));

        $this->command?->info('=== GĐ9-9.1: Dữ liệu mẫu quy mô lớn ===');
        $this->command?->info("  Tổ chức: {$orgCount} | Thành viên/tổ chức: {$membersPerOrg} | Phiên/tổ chức: {$sessionsPerOrg}");

        $permissions = Permission::pluck('id', 'name');
        $plans = Plan::query()->pluck('id', 'code');

        $organizations = collect(self::ORGANIZATIONS)
            ->take($orgCount)
            ->map(fn (array $config): Organization => $this->seedOrganization($config, $permissions, $plans));

        foreach ($organizations as $organization) {
            $this->seedOrganizationContent($organization, $membersPerOrg, $sessionsPerOrg, $chunk);
        }

        $this->command?->info('=== Hoàn tất ===');
        $this->report();
    }

    /**
     * Tạo 1 tổ chức kèm vai trò chuẩn, hồ sơ, gói dịch vụ và tài khoản chủ.
     *
     * @param  array{name: string, slug: string, type: string, plan: string, status: string}  $config
     * @param  Collection<string, int>  $permissions
     * @param  Collection<string, int>  $plans
    */
    private function seedOrganization(array $config, $permissions, $plans): Organization
    {
        $organization = Organization::query()->updateOrCreate(
            ['slug' => $config['slug']],
            [
                'name' => $config['name'],
                'type' => $config['type'],
                'status' => $config['status'],
                'contact_email' => Str::slug($config['name'], '.').'@example.com',
                'contact_phone' => '09'.substr(md5($config['slug'].'-phone'), 0, 8),
                'address' => $this->deterministicAddress($config['slug'], $this->deterministicRandom($config['slug'])),
                'tax_code' => substr(md5($config['slug'].'-tax'), 0, 10),
                'timezone' => 'Asia/Ho_Chi_Minh',
                'locale' => 'vi',
                'approved_at' => $config['status'] !== Organization::STATUS_PENDING ? now() : null,
                'activated_at' => $config['status'] === Organization::STATUS_ACTIVE ? now() : null,
            ],
        );

        // Hồ sơ mở rộng.
        OrganizationProfile::query()->updateOrCreate(
            ['organization_id' => $organization->getKey()],
            [
                'description' => $config['name'].' — đơn vị sử dụng nền tảng quản lý điểm danh thông minh.',
                'primary_color' => ['#1e3a8a', '#0f766e', '#7c2d12', '#4c1d95', '#9a3412'][$this->deterministicRandom($config['slug'])->getInt(0, 4)],
                'secondary_color' => ['#2563eb', '#0d9488', '#ea580c', '#7c3aed', '#c2410c'][$this->deterministicRandom($config['slug'].'-2')->getInt(0, 4)],
                'support_email' => 'support@'.$config['slug'].'.example.com',
                'support_phone' => '1900'.substr(md5($config['slug'].'-support'), 0, 4),
                'website' => 'https://'.$config['slug'].'.example.com',
                'attendance_notice' => 'Vui lòng điểm danh đúng giờ bằng khuôn mặt hoặc GPS.',
            ],
        );

        // Vai trò chuẩn.
        $this->syncRoles($organization, $permissions);

        // Gói dịch vụ + thuê bao.
        $planId = $plans->get($config['plan']);
        if ($planId !== null) {
            Subscription::query()->updateOrCreate(
                ['organization_id' => $organization->getKey(), 'plan_id' => $planId, 'status' => Subscription::STATUS_ACTIVE],
                [
                    'starts_at' => now()->subMonths(6)->toDateString(),
                    'ends_at' => now()->addMonths(6)->toDateString(),
                    'auto_renew' => true,
                    'auto_renew_days' => 14,
                ],
            );
        }

        // Phương thức điểm danh.
        foreach (['face', 'gps', 'manual'] as $method) {
            AttendanceMethod::query()->updateOrCreate(
                ['organization_id' => $organization->getKey(), 'method' => $method],
                [
                    'is_enabled' => true,
                    'is_default' => $method === 'face',
                    'config_json' => $method === 'gps' ? ['radius_m' => 150] : [],
                ],
            );
        }

        // Tài khoản chủ tổ chức.
        $owner = User::query()->updateOrCreate(
            ['email' => 'owner@'.$config['slug'].'.example.com'],
            [
                'name' => 'Chủ tổ chức '.$config['name'],
                'password' => bcrypt('password'),
                'organization_id' => $organization->getKey(),
                'email_verified_at' => now(),
            ],
        );

        $organization->update(['owner_user_id' => $owner->getKey()]);

        $ownerRole = Role::query()
            ->where('organization_id', $organization->getKey())
            ->where('slug', 'org-owner')
            ->first();

        if ($ownerRole !== null) {
            DB::table('user_roles')->updateOrInsert(
                ['user_id' => $owner->getKey(), 'role_id' => $ownerRole->getKey()],
                ['granted_at' => now()],
            );
        }

        $this->command?->info("  ✓ Tổ chức: {$organization->name} [{$organization->status}]");

        return $organization;
    }

    /**
     * Đồng bộ 7 vai trò chuẩn + permission cho tổ chức.
     *
     * @param  Collection<string, int>  $permissions
    */
    private function syncRoles(Organization $organization, $permissions): void
    {
        DB::transaction(function () use ($organization, $permissions): void {
            foreach (PermissionCatalog::ORGANIZATION_ROLES as $slug => $definition) {
                $role = Role::query()->updateOrCreate(
                    ['organization_id' => $organization->getKey(), 'slug' => $slug],
                    [
                        'name' => $definition['name'],
                        'description' => 'Vai trò mặc định của tổ chức',
                        'is_system' => true,
                        'hierarchy_level' => $definition['level'],
                        'scope_level' => $definition['scope'],
                        'member_kind' => $definition['kind'],
                        'is_owner' => $definition['owner'],
                    ],
                );

                $names = PermissionCatalog::expand($definition['permissions']);
                $role->permissions()->sync($permissions->only($names)->all());
            }
        });
    }

    /**
     * Sinh cơ cấu tổ chức + thành viên + lớp + phiên + kết quả điểm danh.
    */
    private function seedOrganizationContent(
        Organization $organization,
        int $membersPerOrg,
        int $sessionsPerOrg,
        int $chunk,
    ): void {
        $orgId = $organization->getKey();

        // --- Đơn vị ---
        // Mã đơn vị/lớp/khóa học PHẢI tất định (deterministic) để seeder chạy
        // lại nhiều lần không vi phạm ràng buộc duy nhất `(organization_id, code)`.
        // Faker `lexify` không đủ dung lượng khi seed nhiều tổ chức.
        $departments = $this->seedDepartments($organization);
        $courses = $this->seedCourses($organization, $departments);
        $coursePrograms = $this->seedCoursePrograms($organization, $departments);
        $classes = $this->seedClasses($organization, $departments, $coursePrograms);

        // --- Thành viên ---
        $members = $this->seedMembers($organization, $membersPerOrg, $chunk, $departments);

        // --- Gán lớp ---
        $this->seedClassMemberships($classes, $members);

        // --- Phiên điểm danh + kết quả ---
        $this->seedSessions($organization, $sessionsPerOrg, $chunk, $classes, $members);

        $this->command?->info(sprintf(
            '    - %d đơn vị, %d khóa học, %d lớp, %d thành viên, %d phiên',
            $departments->count(),
            $coursePrograms->count(),
            $classes->count(),
            $members->count(),
            AttendanceSession::query()->withoutGlobalScopes()->where('organization_id', $orgId)->count(),
        ));
    }

    /**
     * Sinh cây đơn vị (5 gốc × 2 đơn vị con) với mã tất định.
     *
     * @return Collection<int, Department>
    */
    private function seedDepartments(Organization $organization)
    {
        $orgId = $organization->getKey();
        $slug = $organization->slug;

        // Cấu trúc 2 tầng: Khoa → Ngành.
        $rootNames = [
            'Khoa Toán Tin',
            'Khoa Cơ khí',
            'Khoa Điện tử',
            'Khoa Hoá học',
            'Khoa Kinh tế',
        ];
        $majorNames = ['Ngành', 'Chuyên ngành'];

        $departments = collect();

        foreach ($rootNames as $i => $rootName) {
            $code = 'DV'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT);

            $root = Department::query()->updateOrCreate(
                ['organization_id' => $orgId, 'code' => $code],
                [
                    'parent_id' => null,
                    'name' => $rootName,
                    'type' => 'faculty',
                    'sort_order' => $i,
                ],
            );

            $departments->push($root);

            foreach ($majorNames as $j => $majorName) {
                $majorCode = $code.'.'.($j + 1);

                $major = Department::query()->updateOrCreate(
                    ['organization_id' => $orgId, 'code' => $majorCode],
                    [
                        'parent_id' => $root->getKey(),
                        'name' => $majorName.' '.$rootName,
                        'type' => 'major',
                        'sort_order' => $j,
                    ],
                );

                $departments->push($major);
            }
        }

        unset($slug);

        return $departments;
    }

    /**
     * Sinh khóa học / môn học với mã tất định.
     *
     * @param  Collection<int, Department>  $departments
     * @return Collection<int, Course>
    */
    private function seedCourses(Organization $organization, $departments)
    {
        $orgId = $organization->getKey();

        $names = [
            'Lập trình hướng đối tượng', 'Cấu trúc dữ liệu & Giải thuật',
            'Cơ sở dữ liệu', 'Mạng máy tính', 'Hệ điều hành',
            'Kiểm thử phần mềm', 'Phân tích thiết kế hệ thống', 'Trí tuệ nhân tạo',
            'An toàn thông tin', 'Lập trình web', 'Lập trình mobile', 'Phân tích dữ liệu lớn',
        ];

        $courses = collect();

        foreach ($names as $i => $name) {
            $code = 'MH'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT);
            $department = $departments->get($i % max(1, $departments->count()));

            $course = Course::query()->updateOrCreate(
                ['organization_id' => $orgId, 'code' => $code],
                [
                    'department_id' => $department?->getKey(),
                    'name' => $name,
                    'description' => $name.' — môn học trong chương trình đào tạo.',
                    'credit_hours' => [2, 3, 4, 5][$i % 4],
                    'type' => 'subject',
                    'is_active' => true,
                ],
            );

            $courses->push($course);
        }

        return $courses;
    }

    /**
     * Sinh KHÓA (chương trình đào tạo) — tên + ngày bắt đầu + ngày kết thúc.
     *
     * @param  Collection<int, Department>  $departments
     * @return Collection<int, CourseProgram>
    */
    private function seedCoursePrograms(Organization $organization, $departments)
    {
        $orgId = $organization->getKey();

        $definitions = [
            ['Kỹ thuật phần mềm', '2021-09-01', '2025-06-30'],
            ['Kỹ thuật hệ thống', '2022-09-01', '2026-06-30'],
            ['Điện tử viễn thông', '2023-09-01', '2027-06-30'],
            ['Kỹ thuật cơ khí', '2021-09-01', '2025-06-30'],
        ];

        $programs = collect();

        foreach ($definitions as [$name, $startDate, $endDate]) {
            $programs->push(CourseProgram::query()->updateOrCreate(
                [
                    'organization_id' => $orgId,
                    'name' => $name,
                    'start_date' => $startDate,
                ],
                [
                    'end_date' => $endDate,
                    'is_active' => true,
                ],
            ));
        }

        return $programs;
    }

    /**
     * Sinh lớp học với mã tất định.
     *
     * @param  Collection<int, Department>  $departments
     * @param  Collection<int, CourseProgram>  $coursePrograms
     * @return Collection<int, ClassRoom>
    */
    private function seedClasses(Organization $organization, $departments, $coursePrograms)
    {
        $orgId = $organization->getKey();

        // Lớp học luôn thuộc 1 NGÀNH (cấp 2) — không phải khoa.
        $majors = $departments->where('type', 'major')->values();

        if ($majors->isEmpty()) {
            $majors = $departments->values();
        }

        $classes = collect();

        for ($i = 1; $i <= 20; $i++) {
            $code = 'LH'.str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            $department = $majors->get($i % max(1, $majors->count()));
            $program = $coursePrograms->get($i % max(1, $coursePrograms->count()));

            $classes->push(ClassRoom::query()->updateOrCreate(
                ['organization_id' => $orgId, 'code' => $code],
                [
                    'department_id' => $department?->getKey(),
                    'course_program_id' => $program?->getKey(),
                    'name' => 'Lớp '.$code,
                    'status' => 'active',
                ],
            ));
        }

        return $classes;
    }

    /**
     * Tạo thành viên + user tương ứng, chèn theo lô.
     *
     * @param  Collection<int, Department>  $departments
     * @return Collection<int, OrganizationMember>
    */
    private function seedMembers(
        Organization $organization,
        int $count,
        int $chunk,
        $departments,
    ) {
        $orgId = $organization->getKey();
        $roles = Role::query()->where('organization_id', $orgId)->pluck('id', 'slug');

        $members = collect();

        for ($offset = 0; $offset < $count; $offset += $chunk) {
            $size = min($chunk, $count - $offset);

            $rows = [];

            for ($i = 0; $i < $size; $i++) {
                $seq = $offset + $i;
                $seed = $organization->slug.'-member-'.$seq;
                $rng = $this->deterministicRandom($seed);

                $roleSlug = $this->pickRoleSlug($rng);
                $fullName = $this->deterministicName($seed, $rng);
                $email = 'member'.$seq.'.'.$organization->slug.'@example.com';

                // `organization_members.user_id` là NOT NULL — phải tạo user
                // TRƯỚC rồi mới tạo member. Dùng `updateOrCreate` để seeder
                // chạy lại nhiều lần vẫn an toàn (email là duy nhất toàn cục).
                $user = User::query()->updateOrCreate(
                    ['email' => $email],
                    [
                        'name' => $fullName,
                        'email_verified_at' => now(),
                        'password' => bcrypt('password'),
                        'organization_id' => $orgId,
                    ],
                );

                $rows[] = [
                    'organization_id' => $orgId,
                    'user_id' => $user->getKey(),
                    // Mã thành viên PHẢI tất định để seeder chạy lại không
                    // sinh trùng (`member_org_code_uniq` + `member_org_user_uniq`).
                    'member_code' => strtoupper(substr(md5($seed), 0, 8)),
                    'full_name' => $fullName,
                    'email' => $email,
                    'phone' => '09'.str_pad((string) $rng->getInt(0, 99999999), 8, '0', STR_PAD_LEFT),
                    'role_id' => $roles->get($roleSlug),
                    'department_id' => $departments[$rng->getInt(0, $departments->count() - 1)]->getKey(),
                    // LƯU Ý: cột `status` là ENUM
                    // ('active','suspended','graduated','resigned') — không có
                    // 'invited' (giá trị đó thuộc về `organization_invitations`).
                    'status' => ['active', 'active', 'active', 'active', 'graduated', 'resigned', 'suspended'][$rng->getInt(0, 6)],
                    'joined_at' => $this->deterministicDate('joined-'.$seed, 1460)->format('Y-m-d'),
                    'dob' => $this->deterministicDate('dob-'.$seed, 3650)->format('Y-m-d'),
                    'gender' => ['male', 'female', 'other', 'unknown'][$rng->getInt(0, 3)],
                    'face_status' => ['none', 'none', 'none', 'enrolled'][$rng->getInt(0, 3)],
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            DB::transaction(function () use ($rows, &$members): void {
                foreach ($rows as $row) {
                    // Khoá nhận diện tất định: (organization_id, user_id).
                    // `member_code` có thể đổi giữa các lần seed nên không
                    // dùng làm khoá — nếu không sẽ vi phạm `member_org_user_uniq`.
                    $members->push(OrganizationMember::query()->updateOrCreate(
                        [
                            'organization_id' => $row['organization_id'],
                            'user_id' => $row['user_id'],
                        ],
                        $row,
                    ));
                }
            });

            // Gán vai trò tương ứng cho user vừa tạo (1 tài khoản = 1 vai trò).
            foreach ($members->slice(-$size) as $member) {
                $roleId = $member->role_id;

                if ($roleId !== null && $member->user_id !== null) {
                    DB::table('user_roles')->insertOrIgnore([
                        'user_id' => $member->user_id,
                        'role_id' => $roleId,
                        'granted_at' => now(),
                    ]);
                }
            }
        }

        return $members;
    }

    /**
     * Chọn vai trò (slug) theo trọng số (tất định).
    */
    private function pickRoleSlug(Randomizer $rng): string
    {
        $roll = $rng->getInt(1, 1000) / 1000;
        $cumulative = 0.0;

        foreach (self::ROLE_SLUG_WEIGHTS as $slug => $weight) {
            $cumulative += $weight;

            if ($roll <= $cumulative) {
                return $slug;
            }
        }

        return 'student';
    }

    /**
     * Sinh tên người tất định từ danh sách họ + tên (tiếng Việt).
    */
    private function deterministicName(string $seed, Randomizer $rng): string
    {
        $ho = [
            'Nguyễn', 'Trần', 'Lê', 'Phạm', 'Hoàng', 'Vũ', 'Đặng', 'Bùi',
            'Đỗ', 'Hồ', 'Ngô', 'Dương', 'Lý', 'Đinh', 'Trịnh', 'Cao',
            'Đinh', 'Mai', 'Lưu', 'Tô', 'Hà', 'Kiều', 'Quách', 'Tạ',
        ];

        $ten = [
            'Văn An', 'Thị Bình', 'Hữu Cường', 'Thị Dung', 'Văn Em', 'Quốc Huy',
            'Thị Hà', 'Đức Anh', 'Minh Khoa', 'Thị Lan', 'Hữu Long', 'Thị Mai',
            'Văn Nam', 'Hữu Phúc', 'Thị Quỳnh', 'Văn Sơn', 'Thị Tâm', 'Đức Thắng',
            'Hữu Tuấn', 'Thị Vân', 'Ngọc Yến', 'Đình Anh', 'Hoài An', 'Minh Châu',
        ];

        return $ho[$rng->getInt(0, count($ho) - 1)].' '.$ten[$rng->getInt(0, count($ten) - 1)];
    }

    /**
     * Sinh địa chỉ tất định.
    */
    private function deterministicAddress(string $seed, Randomizer $rng): string
    {
        $duong = [
            'Nguyễn Huệ', 'Lê Lợi', 'Trần Hưng Đạo', 'Hai Bà Trưng', 'Lý Thường Kiệt',
            'Nguyễn Trung Trực', 'Phan Chu Trinh', 'Điện Biên Phủ', 'Cách Mạng Tháng 8',
            'Lê Thánh Tôn', 'Pasteur', 'Nam Kỳ Khởi Nghĩa', 'Trường Chinh', 'Ba Tháng Hai',
        ];

        $quan = [
            'Quận 1', 'Quận 3', 'Quận 5', 'Quận 7', 'Quận Bình Thạnh', 'Quận Thanh Xuân',
            'Quận Cầu Giấy', 'Quận Hà Đông', 'Quận Ngũ Hành Sơn', 'Quận Hai Bà Trưng',
        ];

        return sprintf(
            '%s %d, %s, TP. Hồ Chí Minh',
            $duong[$rng->getInt(0, count($duong) - 1)],
            $rng->getInt(1, 250),
            $quan[$rng->getInt(0, count($quan) - 1)],
        );
    }

    /**
     * Gán thành viên vào lớp (student) và giảng viên (lecturer).
     *
     * Đồng thời tạo bản ghi `teaching_assignments` cho giảng viên — nguồn sự
     * thật cho "giảng viên phụ trách lớp này" (mô hình trường học).
     *
     * @param  Collection<int, ClassRoom>  $classes
     * @param  Collection<int, OrganizationMember>  $members
    */
    private function seedClassMemberships($classes, $members): void
    {
        $students = $members->filter(fn (OrganizationMember $m): bool => $m->isStudent())->values();
        $lecturers = $members->filter(fn (OrganizationMember $m): bool => $m->isTeacher())->values();

        $rows = [];
        $teachingRows = [];

        foreach ($classes as $class) {
            $rng = $this->deterministicRandom('class-members-'.$class->code);

            // Sinh viên: 20–60 người / lớp. Chọn TẤT ĐỊNH theo hash(code, id)
            // để seeder chạy lại cho cùng tập thành viên.
            $studentCount = min(60, max(20, $students->count()));
            $take = min($studentCount, $students->count());

            $students
                ->sortBy(fn (OrganizationMember $m): int => crc32($class->code.'-student-'.$m->getKey()))
                ->take($take)
                ->each(function (OrganizationMember $member) use ($class, &$rows): void {
                    $rows[] = [
                        'class_id' => $class->getKey(),
                        'member_id' => $member->getKey(),
                        'role' => 'student',
                        'joined_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                });

            // Giảng viên: 1–3 người / lớp.
            $takeLecturers = min($rng->getInt(1, 3), max(1, $lecturers->count()));

            $lecturers
                ->sortBy(fn (OrganizationMember $m): int => crc32($class->code.'-lecturer-'.$m->getKey()))
                ->take($takeLecturers)
                ->each(function (OrganizationMember $member) use ($class, &$rows, &$teachingRows): void {
                    $rows[] = [
                        'class_id' => $class->getKey(),
                        'member_id' => $member->getKey(),
                        'role' => 'lecturer',
                        'joined_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];

                    // Phân công phụ trách lớp (nguồn sự thật cho phạm vi duyệt).
                    $teachingRows[] = [
                        'organization_id' => $class->organization_id,
                        'class_id' => $class->getKey(),
                        'member_id' => $member->getKey(),
                        'starts_on' => now()->toDateString(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                });
        }

        foreach (array_chunk($rows, 1000) as $batch) {
            DB::table('class_members')->insertOrIgnore($batch);
        }

        foreach (array_chunk($teachingRows, 1000) as $batch) {
            DB::table('teaching_assignments')->insertOrIgnore($batch);
        }
    }

    /**
     * Sinh phiên điểm danh + kết quả.
     *
     * @param  Collection<int, ClassRoom>  $classes
     * @param  Collection<int, OrganizationMember>  $members
    */
    private function seedSessions(
        Organization $organization,
        int $count,
        int $chunk,
        $classes,
        $members,
    ): void {
        $orgId = $organization->getKey();
        $owner = User::query()->where('organization_id', $orgId)->first();

        $sessionIds = [];
        $sessionSeq = 0;

        for ($offset = 0; $offset < $count; $offset += $chunk) {
            $size = min($chunk, $count - $offset);

            $rows = [];

            for ($i = 0; $i < $size; $i++) {
                $seq = $offset + $i;
                $sessionSeq++;

                // Toàn bộ giá trị ngẫu nhiên được SINH TẤT ĐỊNH từ hash của
                // (slug, seq) để seeder chạy lại cho kết quả giống hệt —
                // nếu không, mỗi lần chạy sẽ sinh dữ liệu khác và tích luỹ
                // bản ghi trùng.
                $seed = $organization->slug.'-session-'.$seq;
                $rng = $this->deterministicRandom($seed);

                $start = $this->deterministicDate($seed, 120);

                $rows[] = [
                    'organization_id' => $orgId,
                    // `attendance_sessions.class_id` đã được gỡ — liên kết lớp
                    // nay không còn trên phiên.
                    'teaching_course_id' => null,
                    'session_code' => strtoupper(substr(md5($seed), 0, 6)),
                    'title' => 'Phiên điểm danh '.$seq,
                    'session_date' => $start->format('Y-m-d'),
                    'start_time' => $start->format('Y-m-d H:i:s'),
                    'end_time' => (clone $start)->modify('+3 hours')->format('Y-m-d H:i:s'),
                    'late_after_minutes' => [5, 10, 15][$rng->getInt(0, 2)],
                    'allowed_methods' => 'face,gps,manual',
                    'require_face' => $rng->getInt(1, 100) <= 20,
                    'require_gps' => $rng->getInt(1, 100) <= 15,
                    'gps_radius_m' => 150,
                    'status' => ['closed', 'closed', 'closed', 'open', 'scheduled', 'cancelled'][$rng->getInt(0, 5)],
                    'created_by' => $owner?->getKey() ?? 1,
                    'closed_at' => (clone $start)->modify('+3 hours')->format('Y-m-d H:i:s'),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            DB::transaction(function () use ($rows, &$sessionIds): void {
                foreach ($rows as $row) {
                    $sessionIds[] = AttendanceSession::query()->updateOrCreate(
                        [
                            'organization_id' => $row['organization_id'],
                            'session_code' => $row['session_code'],
                        ],
                        $row,
                    )->getKey();
                }
            });
        }

        // Kết quả điểm danh: mỗi phiên 20–80 bản ghi.
        $recordRows = [];

        // `attendance_sessions.class_id` đã được gỡ — danh sách sinh viên
        // của phiên nay lấy theo LỚP CỦA SINH VIÊN (bảng `class_members`),
        // nên chọn TẤT ĐỊNH một lớp theo hash(session_code).
        foreach ($sessionIds as $sessionId) {
            $session = AttendanceSession::query()->withoutGlobalScopes()->find($sessionId);
            if ($session === null) {
                continue;
            }

            $classId = $classes[$this->deterministicRandom('class-'.$session->session_code)->getInt(0, $classes->count() - 1)]->getKey();

            $sessionMembers = DB::table('class_members')
                ->where('class_id', $classId)
                ->where('role', 'student')
                ->pluck('member_id');

            if ($sessionMembers->isEmpty()) {
                continue;
            }

            // Chọn tập thành viên TẤT ĐỊNH theo hash(session_code) để
            // seeder chạy lại không sinh thêm bản ghi mới.
            $rng = $this->deterministicRandom('records-'.$session->session_code);
            $take = min($sessionMembers->count(), $rng->getInt(20, 80));

            $selected = $sessionMembers
                ->sortBy(fn (int $id): int => crc32($session->session_code.'-'.$id))
                ->take($take)
                ->values();

            foreach ($selected as $memberId) {
                $memberSeed = 'record-'.$session->session_code.'-'.$memberId;
                $memberRng = $this->deterministicRandom($memberSeed);

                $status = [
                    'present', 'present', 'present', 'present', 'present',
                    'late', 'late',
                    'absent',
                    'excused',
                ][$memberRng->getInt(0, 8)];

                $method = $status === 'absent'
                    ? null
                    : ['face', 'face', 'gps', 'manual'][$memberRng->getInt(0, 3)];

                $checkedInAt = $status === 'absent' || $status === 'excused'
                    ? null
                    : (clone $session->start_time)->modify('+'.$memberRng->getInt(-10, 45).' minutes');

                $recordRows[] = [
                    'organization_id' => $orgId,
                    'session_id' => $session->getKey(),
                    'member_id' => $memberId,
                    'status' => $status,
                    'method' => $method,
                    'face_similarity' => $method === 'face'
                        ? round(0.55 + ($memberRng->getInt(0, 4400) / 10000), 4)
                        : null,
                    'liveness_passed' => $method === 'face' ? $memberRng->getInt(1, 100) <= 90 : null,
                    'distance_m' => $method === 'gps' ? $memberRng->getInt(5, 180) : null,
                    'checked_in_at' => $checkedInAt?->format('Y-m-d H:i:s'),
                    'source' => $method === 'manual' ? 'instructor' : 'self',
                    'note' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        foreach (array_chunk($recordRows, 1000) as $batch) {
            DB::table('attendance_records')->insertOrIgnore($batch);
        }

        unset($recordRows);
    }

    /**
     * Tạo PRNG tất định từ chuỗi seed.
     *
     * Dùng `mt_srand()` với hash của seed để mọi lần chạy seeder cho ra
     * cùng một chuỗi số ngẫu nhiên — điều kiện cần để seeder idempotent.
    */
    private function deterministicRandom(string $seed): Randomizer
    {
        return new Randomizer(
            new Mt19937(crc32($seed)),
        );
    }

    /**
     * Ngày giờ tất định trong khoảng `days` ngày gần nhất.
    */
    private function deterministicDate(string $seed, int $days): \DateTimeImmutable
    {
        $rng = $this->deterministicRandom('date-'.$seed);
        $offsetDays = $rng->getInt(0, $days * 10) / 10;

        // `DateTimeImmutable::modify()` không chấp nhận số thập phân trong
        // chuỗi thời gian ("-2836.6 days") — phải dùng số nguyên.
        return (new \DateTimeImmutable('now'))
            ->modify(sprintf('-%d days', (int) round($offsetDays)))
            ->setTime($rng->getInt(7, 20), $rng->getInt(0, 59));
    }

    /**
     * In báo cáo tổng kết.
    */
    private function report(): void
    {
        $rows = [
            'organizations' => Organization::query()->count(),
            'members' => OrganizationMember::query()->withoutGlobalScopes()->count(),
            'classes' => ClassRoom::query()->withoutGlobalScopes()->count(),
            'sessions' => AttendanceSession::query()->withoutGlobalScopes()->count(),
            'records' => AttendanceRecord::query()->withoutGlobalScopes()->count(),
            'users' => User::query()->count(),
        ];

        foreach ($rows as $label => $count) {
            $this->command?->info(sprintf('  %-14s %s', $label, number_format($count)));
        }
    }
}
