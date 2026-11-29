<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * `users.email` là UNIQUE TOÀN HỆ THỐNG (không giới hạn theo tổ chức).
 *
 * Bài test bảo đảm mọi luồng tạo/sửa/import thành viên đều báo lỗi thân
 * thiện thay vì ném `UniqueConstraintViolationException` (HTTP 500).
 */
class MemberEmailUniquenessTest extends TestCase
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

    protected function ownerOf(Organization $organization): User
    {
        $definition = PermissionCatalog::ORGANIZATION_ROLES['org-owner'];

        $role = Role::updateOrCreate(
            [
                'organization_id' => $organization->getKey(),
                'slug' => 'org-owner',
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

        $role->permissions()->sync(
            Permission::whereIn('name', PermissionCatalog::expand($definition['permissions']))->pluck('id')->all()
        );

        $user = User::factory()->create([
            'email' => 'owner-'.$organization->slug.'@example.test',
            'organization_id' => $organization->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    public function test_them_thanh_vien_voi_email_da_ton_tai_bi_loi_validation(): void
    {
        User::factory()->create(['email' => 'a1vanhien@gmail.com']);

        $owner = $this->ownerOf($this->orgA);

        $response = $this->actingAs($owner)->post('/organization/members', [
            'full_name' => 'Tòng Văn Hiến',
            'email' => 'a1vanhien@gmail.com',
            'dob' => '2003-05-12',
            'status' => 'active',
            'department_id' => $this->departmentOf($this->orgA)->getKey(),
        ]);

        $response->assertSessionHasErrors('email');

        $this->assertSame(
            'Email này đã được sử dụng bởi một tài khoản khác trong hệ thống.',
            session('errors')->first('email')
        );

        // Không được tạo thành viên nào.
        $this->assertDatabaseCount('organization_members', 0);
    }

    public function test_email_trung_o_to_chuc_khac_van_bi_loi(): void
    {
        User::factory()->create([
            'email' => 'shared@example.test',
            'organization_id' => $this->orgB->getKey(),
        ]);

        $owner = $this->ownerOf($this->orgA);

        $this->actingAs($owner)->post('/organization/members', [
            'full_name' => 'Trùng email',
            'email' => 'shared@example.test',
            'dob' => '2003-05-12',
            'status' => 'active',
            'department_id' => $this->departmentOf($this->orgA)->getKey(),
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseCount('organization_members', 0);
    }

    public function test_sua_thanh_vien_gi_nguyen_email_cua_ho_duoc_phep(): void
    {
        $member = $this->createMember($this->orgA, 'SV-A', 'keep@example.test');
        $classCode = $this->createClassroom($this->orgA);

        $owner = $this->ownerOf($this->orgA);

        $this->actingAs($owner)
            ->put('/organization/members/'.$member->getKey(), [
                'full_name' => 'Tên đã đổi',
                'email' => 'keep@example.test',
                'dob' => '2003-05-12',
                'status' => 'active',
                'department_id' => $this->departmentOf($this->orgA)->getKey(),
                'classes' => [$classCode],
            ])
            ->assertRedirect(route('organization.members.index'));

        $this->assertDatabaseHas('organization_members', [
            'id' => $member->getKey(),
            'full_name' => 'Tên đã đổi',
        ]);
    }

    public function test_sua_thanh_vien_sang_email_cua_nguoi_khac_bi_loi(): void
    {
        $member = $this->createMember($this->orgA, 'SV-A', 'own@example.test');

        User::factory()->create(['email' => 'taken@example.test']);

        $owner = $this->ownerOf($this->orgA);

        $this->actingAs($owner)
            ->put('/organization/members/'.$member->getKey(), [
                'full_name' => 'Tên đã đổi',
                'email' => 'taken@example.test',
                'dob' => '2003-05-12',
                'status' => 'active',
                'department_id' => $this->departmentOf($this->orgA)->getKey(),
            ])
            ->assertSessionHasErrors('email');

        $this->assertDatabaseHas('organization_members', [
            'id' => $member->getKey(),
            'full_name' => 'Thành viên SV-A',
        ]);
    }

    public function test_import_csv_bao_loi_thay_vi_500(): void
    {
        User::factory()->create(['email' => 'dup@example.test']);

        $owner = $this->ownerOf($this->orgA);

        $csv = "full_name,member_code,email\n";
        $csv .= "Nguyễn Văn B,SV-IMP,dup@example.test\n";

        $this->actingAs($owner)
            ->post('/organization/members/import', [
                'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('members.csv', $csv),
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('organization_members', 0);
    }

    public function test_service_cho_phep_dung_email_trung_khong_bang_loi_500(): void
    {
        User::factory()->create(['email' => 'svc@example.test']);

        $this->expectException(ValidationException::class);

        app(\App\Services\Organization\MemberService::class)->create($this->orgA, [
            'member_code' => 'SV-SVC',
            'full_name' => 'Trùng qua service',
            'email' => 'svc@example.test',
            'dob' => '2003-05-12',
            'status' => 'active',
        ]);
    }

    public function test_cap_nhat_email_khong_ghi_de_email_noi_bo(): void
    {
        $member = $this->createMember($this->orgA, 'SV-NOPH', 'orga-sv-noph@placeholder.local');
        $classCode = $this->createClassroom($this->orgA);

        $owner = $this->ownerOf($this->orgA);

        $this->actingAs($owner)
            ->put('/organization/members/'.$member->getKey(), [
                'full_name' => 'Không có email',
                'email' => null,
                'dob' => '2003-05-12',
                'status' => 'active',
                'department_id' => $this->departmentOf($this->orgA)->getKey(),
                'classes' => [$classCode],
            ])
            ->assertRedirect(route('organization.members.index'));

        // `users.email` là NOT NULL — phải giữ email nội bộ.
        $this->assertNotNull($member->fresh()->user->email);
        $this->assertStringEndsWith('@placeholder.local', $member->fresh()->user->email);
    }

    public function test_mat_khau_tao_duoc_sinh_tu_ngay_sinh_ddmmyyyy(): void
    {
        $owner = $this->ownerOf($this->orgA);
        $classCode = $this->createClassroom($this->orgA);

        $this->actingAs($owner)->post('/organization/members', [
            'group' => 'students',
            'full_name' => 'Nguyễn Văn A',
            'email' => 'nguyenvana@example.test',
            'role' => 'student',
            'dob' => '2003-05-12',
            'status' => 'active',
            'department_id' => $this->departmentOf($this->orgA)->getKey(),
            'classes' => [$classCode],
        ])->assertRedirect(route('organization.members.index', ['group' => 'students']));

        $member = OrganizationMember::where('organization_id', $this->orgA->getKey())
            ->where('full_name', 'Nguyễn Văn A')
            ->firstOrFail();

        $user = $member->user;

        // Mật khẩu = ngày sinh dạng ddmmyyyy.
        $this->assertTrue(Hash::check('12052003', $user->password));
        $this->assertTrue($user->must_change_password);
    }

    public function test_thanh_vien_moi_duoc_gan_vai_tro_mac_dinh_theo_loai(): void
    {
        $owner = $this->ownerOf($this->orgA);
        $classCode = $this->createClassroom($this->orgA);

        $this->actingAs($owner)->post('/organization/members', [
            'group' => 'students',
            'full_name' => 'Sinh viên Mới',
            'email' => 'sinhvienmoi@example.test',
            'role' => 'student',
            'dob' => '2003-05-12',
            'status' => 'active',
            'department_id' => $this->departmentOf($this->orgA)->getKey(),
            'classes' => [$classCode],
        ])->assertRedirect(route('organization.members.index', ['group' => 'students']));

        $member = OrganizationMember::where('organization_id', $this->orgA->getKey())
            ->where('full_name', 'Sinh viên Mới')
            ->firstOrFail();

        // Không có role thì không vào được cổng thành viên.
        $this->assertSame(['student'], $member->user->roles()->pluck('slug')->all());
        $this->assertTrue($member->user->can('member.portal.access'));
    }

    public function test_thanh_vien_giang_vien_duoc_gan_vai_tro_instructor(): void
    {
        $owner = $this->ownerOf($this->orgA);

        $this->actingAs($owner)->post('/organization/members', [
            'full_name' => 'Giảng viên Mới',
            'email' => 'giangvienmoi@example.test',
            'role' => 'instructor',
            'dob' => '1988-11-03',
            'status' => 'active',
            'department_id' => $this->departmentOf($this->orgA)->getKey(),
        ])->assertRedirect(route('organization.members.index'));

        $member = OrganizationMember::where('organization_id', $this->orgA->getKey())
            ->where('full_name', 'Giảng viên Mới')
            ->firstOrFail();

        $this->assertSame(['instructor'], $member->user->roles()->pluck('slug')->all());
    }

    public function test_thanh_vien_moi_truy_cap_duoc_cong_thanh_vien(): void
    {
        $owner = $this->ownerOf($this->orgA);
        $classCode = $this->createClassroom($this->orgA);

        $this->actingAs($owner)->post('/organization/members', [
            'full_name' => 'Sinh viên Cổng',
            'email' => 'sinhviencong@example.test',
            'role' => 'student',
            'dob' => '2003-05-12',
            'status' => 'active',
            'department_id' => $this->departmentOf($this->orgA)->getKey(),
            'classes' => [$classCode],
        ]);

        $member = OrganizationMember::where('organization_id', $this->orgA->getKey())
            ->where('full_name', 'Sinh viên Cổng')
            ->firstOrFail();

        // Giả lập đã đổi mật khẩu lần đầu để vào được cổng thành viên.
        $member->user->forceFill(['must_change_password' => false])->save();

        $this->actingAs($member->user)
            ->get(route('member.portal.index'))
            ->assertOk();

        $this->actingAs($member->user)
            ->get(route('member.history.index'))
            ->assertOk();

        $this->actingAs($member->user)
            ->get(route('member.adjustments.index'))
            ->assertOk();

        $this->actingAs($member->user)
            ->get(route('member.notifications.index'))
            ->assertOk();
    }

    public function test_dang_nhap_duoc_bang_mat_khau_ngay_sinh(): void
    {
        $owner = $this->ownerOf($this->orgA);
        $classCode = $this->createClassroom($this->orgA);

        $this->actingAs($owner)->post('/organization/members', [
            'full_name' => 'Nguyễn Văn Đăng Nhập',
            'email' => 'dangnhap@example.test',
            'role' => 'student',
            'dob' => '2003-05-12',
            'status' => 'active',
            'department_id' => $this->departmentOf($this->orgA)->getKey(),
            'classes' => [$classCode],
        ]);

        // Đăng xuất admin rồi đăng nhập bằng tài khoản thành viên.
        $this->post('/logout');

        $this->post('/login', [
            'email' => 'dangnhap@example.test',
            'password' => '12052003',
        ])->assertRedirect();

        $this->assertAuthenticated();

        // Vì `must_change_password` bật, mọi trang đều chuyển tới đổi mật khẩu.
        $this->get('/dashboard')->assertRedirect(route('password.change'));
    }

    public function test_ngay_sinh_lai_bat_buoc_khi_tao_thanh_vien(): void
    {
        $owner = $this->ownerOf($this->orgA);

        $this->actingAs($owner)->post('/organization/members', [
            'full_name' => 'Thiếu ngày sinh',
            'status' => 'active',
            'department_id' => $this->departmentOf($this->orgA)->getKey(),
        ])->assertSessionHasErrors('dob');

        $this->assertDatabaseCount('organization_members', 0);
    }

    public function test_doi_ngay_sinh_thi_mat_khau_ban_dau_doi_theo(): void
    {
        $member = $this->createMember($this->orgA, 'SV-DOB', 'dob@example.test');
        $user = $member->user;
        $user->forceFill(['password' => Hash::make('12052003'), 'must_change_password' => true])->save();
        $classCode = $this->createClassroom($this->orgA);

        $owner = $this->ownerOf($this->orgA);

        $this->actingAs($owner)
            ->put('/organization/members/'.$member->getKey(), [
                'full_name' => 'Thành viên SV-DOB',
                'email' => 'dob@example.test',
                'dob' => '1999-11-03',
                'status' => 'active',
                'department_id' => $this->departmentOf($this->orgA)->getKey(),
                'classes' => [$classCode],
            ])
            ->assertRedirect(route('organization.members.index'));

        $user = $user->fresh();
        $this->assertTrue(Hash::check('03111999', $user->password));
    }

    public function test_doi_ngay_sinh_khong_xoa_mat_khau_nguoi_dung_da_tu_dat(): void
    {
        $member = $this->createMember($this->orgA, 'SV-KEEP', 'keep2@example.test');
        $user = $member->user;
        $user->forceFill(['password' => Hash::make('mat-khau-cua-toi'), 'must_change_password' => false])->save();
        $classCode = $this->createClassroom($this->orgA);

        $owner = $this->ownerOf($this->orgA);

        $this->actingAs($owner)
            ->put('/organization/members/'.$member->getKey(), [
                'full_name' => 'Thành viên SV-KEEP',
                'email' => 'keep2@example.test',
                'dob' => '1999-11-03',
                'status' => 'active',
                'department_id' => $this->departmentOf($this->orgA)->getKey(),
                'classes' => [$classCode],
            ])
            ->assertRedirect(route('organization.members.index'));

        $user = $user->fresh();
        $this->assertTrue(Hash::check('mat-khau-cua-toi', $user->password));
    }

    public function test_dat_lai_mat_khau_thanh_vien_theo_ngay_sinh(): void
    {
        $member = $this->createMember($this->orgA, 'SV-RST', 'rst@example.test');
        $member->forceFill(['dob' => '2003-05-12'])->save();

        $owner = $this->ownerOf($this->orgA);

        $this->actingAs($owner)
            ->post('/organization/members/'.$member->getKey().'/reset-password')
            ->assertRedirect(route('organization.members.index'));

        $user = $member->fresh()->user;
        $this->assertTrue(Hash::check('12052003', $user->password));
        $this->assertTrue($user->must_change_password);
    }

    public function test_dat_lai_mat_khau_that_bai_khi_thanh_vien_chua_co_ngay_sinh(): void
    {
        $member = $this->createMember($this->orgA, 'SV-NODOB', 'nodob@example.test');

        $owner = $this->ownerOf($this->orgA);

        $this->actingAs($owner)
            ->post('/organization/members/'.$member->getKey().'/reset-password')
            ->assertSessionHas('error');

        $this->assertStringContainsString('ngày sinh', (string) session('error'));
    }

    protected function createMember(Organization $organization, string $code, ?string $email): OrganizationMember
    {        $user = User::factory()->create([
            'email' => $email ?? strtolower($code).'@'.str_replace('-', '', $organization->slug).'.test',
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
     * Tạo một lớp học cho tổ chức — sinh viên BẮT BUỘC phải thuộc lớp.
     */
    protected function createClassroom(Organization $organization, string $code = 'LOP-01'): string
    {
        \App\Models\ClassRoom::query()->create([
            'organization_id' => $organization->getKey(),
            'department_id' => $this->departmentOf($organization)->getKey(),
            'code' => $code,
            'name' => 'Lớp '.$code,
            'status' => 'active',
        ]);

        return $code;
    }

    /**
     * Khoa của tổ chức — thành viên BẮT BUỘC thuộc 1 khoa.
     */
    protected function departmentOf(Organization $organization): Department
    {
        return Department::query()->firstOrCreate(
            ['organization_id' => $organization->getKey(), 'code' => 'KHOA'],
            ['name' => 'Khoa '.$organization->slug, 'type' => 'faculty', 'sort_order' => 0],
        );
    }
}
