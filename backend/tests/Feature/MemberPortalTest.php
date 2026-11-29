<?php

namespace Tests\Feature;

use App\Models\AdjustmentAttachment;
use App\Models\AdjustmentRequest;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Attendance\AdjustmentRequestService;
use App\Services\Attendance\AttendanceSessionService;
use App\Services\Attendance\MemberAttendanceStatsService;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Kiểm tra cổng thành viên & yêu cầu điều chỉnh (Giai đoạn 6).
 *
 * Trọng tâm:
 *  1. Thành viên gửi yêu cầu điều chỉnh kèm lý do + bằng chứng.
 *  2. Luồng duyệt / từ chối — cập nhật trạng thái `attendance_records`.
 *  3. Cô lập tenant — không xem/gửi được yêu cầu của tổ chức khác.
 *  4. Thông báo trong ứng dụng (đọc / chưa đọc).
 *  5. Lời mời thành viên — sinh mã, kích hoạt tài khoản, hết hạn.
 *  6. Phân quyền — route yêu cầu đúng permission.
 */
class MemberPortalTest extends TestCase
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
        $role = $this->roleFor($organization, $roleSlug);

        $user = User::factory()->create([
            'email' => $roleSlug.'.'.str_replace('-', '', $organization->slug).'@test',
            'organization_id' => $organization->getKey(),
        ]);

        $user->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $user->fresh();
    }

    /**
     * Lấy (hoặc tạo) role chuẩn của tổ chức.
     */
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

    protected function createMember(Organization $organization, string $code, ?User $user = null): OrganizationMember
    {
        $user ??= User::factory()->create([
            'email' => strtolower($code).'.'.str_replace('-', '', $organization->slug).'@test',
            'organization_id' => $organization->getKey(),
        ]);

        $member = OrganizationMember::create([
            'organization_id' => $organization->getKey(),
            'user_id' => $user->getKey(),
            'member_code' => $code,
            'full_name' => 'Thành viên '.$code,
            'status' => 'active',
        ]);

        // Thành viên nhận quyền cổng thành viên qua vai trò gắn ở hồ sơ.
        $member->roles()->attach($this->roleFor($organization, 'student')->getKey(), ['granted_at' => now()]);

        return $member->fresh();
    }

    protected function createSession(Organization $organization, array $attributes = []): AttendanceSession
    {
        $service = app(AttendanceSessionService::class);

        $creator = User::query()
            ->where('organization_id', $organization->getKey())
            ->first();

        $session = $service->create($organization, array_merge([
            'title' => 'Buổi học GĐ6',
            'session_date' => now()->toDateString(),
            'start_time' => now()->subMinutes(5),
            'allowed_methods' => ['qr', 'manual'],
        ], $attributes), $creator?->getKey());

        return $service->open($session);
    }

    protected function createRecord(Organization $organization, OrganizationMember $member, string $status = 'absent'): AttendanceRecord
    {
        $session = $this->createSession($organization);

        return AttendanceRecord::query()->create([
            'organization_id' => $organization->getKey(),
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => $status,
            'method' => 'qr',
            'source' => 'self',
            'checked_in_at' => now(),
        ]);
    }

    /* ================================================================
     | 1. Thành viên gửi yêu cầu điều chỉnh
     * ==============================================================*/

    public function test_thanh_vien_gui_yeu_cau_dieu_chinh_thanh_cong(): void
    {
        $member = $this->createMember($this->orgA, 'SV01');
        $record = $this->createRecord($this->orgA, $member, 'absent');

        $response = $this->actingAs($member->user)
            ->post(route('member.adjustments.store'), [
                'record_id' => $record->getKey(),
                'requested_status' => 'excused',
                'reason' => 'Tôi xin nghỉ phép vì lý do sức khoẻ, có giấy tờ bác sĩ đính kèm.',
            ]);

        $response->assertRedirect(route('member.adjustments.index'));
        $response->assertSessionHas('status');

        $request = AdjustmentRequest::query()->firstOrFail();

        $this->assertSame('excused', $request->requested_status);
        $this->assertSame('absent', $request->current_status);
        $this->assertSame(AdjustmentRequest::STATUS_PENDING, $request->status);
        $this->assertSame((int) $this->orgA->getKey(), (int) $request->organization_id);
        $this->assertSame((int) $member->getKey(), (int) $request->member_id);
    }

    public function test_yeu_cau_dieu_chinh_luu_bang_chung(): void
    {
        Storage::fake('local');

        $member = $this->createMember($this->orgA, 'SV02');
        $record = $this->createRecord($this->orgA, $member, 'absent');

        $this->actingAs($member->user)
            ->post(route('member.adjustments.store'), [
                'record_id' => $record->getKey(),
                'requested_status' => 'excused',
                'reason' => 'Xin nghỉ phép có giấy tờ bác sĩ kèm theo bản chụp.',
                'attachments' => [
                    UploadedFile::fake()->create('giay-to.pdf', 120, 'application/pdf'),
                ],
            ])
            ->assertRedirect(route('member.adjustments.index'));

        $request = AdjustmentRequest::query()->firstOrFail();
        $attachment = AdjustmentAttachment::query()->firstOrFail();

        $this->assertSame((int) $request->getKey(), (int) $attachment->adjustment_request_id);
        $this->assertSame((int) $this->orgA->getKey(), (int) $attachment->organization_id);
        $this->assertNotNull($attachment->path);

        Storage::disk('local')->assertExists($attachment->path);
    }

    public function test_yeu_cau_dieu_chinh_thi_ly_do(): void
    {
        $member = $this->createMember($this->orgA, 'SV03');
        $record = $this->createRecord($this->orgA, $member);

        $this->actingAs($member->user)
            ->post(route('member.adjustments.store'), [
                'record_id' => $record->getKey(),
                'requested_status' => 'present',
                'reason' => 'ngắn',
            ])
            ->assertSessionHasErrors('reason');
    }

    public function test_khong_tao_duoc_hai_yeu_cau_cho_mot_ban_ghi(): void
    {
        $member = $this->createMember($this->orgA, 'SV04');
        $record = $this->createRecord($this->orgA, $member);

        $payload = [
            'record_id' => $record->getKey(),
            'requested_status' => 'excused',
            'reason' => 'Lý do đủ dài để vượt qua kiểm tra tối thiểu mười ký tự.',
        ];

        $this->actingAs($member->user)
            ->post(route('member.adjustments.store'), $payload)
            ->assertRedirect(route('member.adjustments.index'));

        $this->actingAs($member->user)
            ->post(route('member.adjustments.store'), $payload)
            ->assertSessionHas('error');

        $this->assertSame(1, AdjustmentRequest::query()->count());
    }

    public function test_khong_gui_duoc_yeu_cau_cho_ban_ghi_cua_nguoi_khac(): void
    {
        $owner = $this->createMember($this->orgA, 'SV05');
        $other = $this->createMember($this->orgA, 'SV06');
        $record = $this->createRecord($this->orgA, $owner);

        $this->actingAs($other->user)
            ->post(route('member.adjustments.store'), [
                'record_id' => $record->getKey(),
                'requested_status' => 'present',
                'reason' => 'Cố gắng sửa kết quả của một thành viên khác trong cùng tổ chức.',
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, AdjustmentRequest::query()->count());
    }

    public function test_khong_gui_duoc_yeu_cau_cho_ban_ghi_tenant_khac(): void
    {
        $memberA = $this->createMember($this->orgA, 'SV07');
        $recordB = $this->createRecord($this->orgB, $this->createMember($this->orgB, 'SV08'));

        $this->actingAs($memberA->user)
            ->post(route('member.adjustments.store'), [
                'record_id' => $recordB->getKey(),
                'requested_status' => 'present',
                'reason' => 'Cố gắng sửa kết quả của một tổ chức khác hoàn toàn.',
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, AdjustmentRequest::query()->count());
    }

    /* ================================================================
     | 2. Duyệt / từ chối
     * ==============================================================*/

    public function test_duyet_yeu_cau_cap_nhat_trang_thai_ban_ghi(): void
    {
        $member = $this->createMember($this->orgA, 'SV09');
        $record = $this->createRecord($this->orgA, $member, 'absent');
        $reviewer = $this->userWithRole($this->orgA, 'instructor');

        $request = AdjustmentRequest::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'record_id' => $record->getKey(),
            'member_id' => $member->getKey(),
            'requested_status' => 'excused',
            'current_status' => 'absent',
            'reason' => 'Xin nghỉ phép có giấy tờ bác sĩ.',
            'status' => AdjustmentRequest::STATUS_PENDING,
        ]);

        $this->actingAs($reviewer)
            ->post(route('organization.adjustments.approve', $request), [
                'review_note' => 'Đã kiểm tra giấy tờ, hợp lệ.',
            ])
            ->assertSessionHas('status');

        $request->refresh();
        $record->refresh();

        $this->assertSame(AdjustmentRequest::STATUS_APPROVED, $request->status);
        $this->assertSame((int) $reviewer->getKey(), (int) $request->reviewer_id);
        $this->assertNotNull($request->reviewed_at);
        $this->assertSame('excused', $record->status);
        $this->assertSame('adjustment', $record->source);
    }

    public function test_duyet_yeu_cau_ghi_log_thay_doi(): void
    {
        $member = $this->createMember($this->orgA, 'SV10');
        $record = $this->createRecord($this->orgA, $member, 'absent');
        $reviewer = $this->userWithRole($this->orgA, 'instructor');

        $request = AdjustmentRequest::query()->create([
            'organization_id' => $this->orgKey(),
            'record_id' => $record->getKey(),
            'member_id' => $member->getKey(),
            'requested_status' => 'present',
            'current_status' => 'absent',
            'reason' => 'Tôi đã có mặt nhưng quét QR quá muộn.',
            'status' => AdjustmentRequest::STATUS_PENDING,
        ]);

        $this->actingAs($reviewer)
            ->post(route('organization.adjustments.approve', $request));

        $this->assertDatabaseHas('attendance_record_logs', [
            'record_id' => $record->getKey(),
            'from_status' => 'absent',
            'to_status' => 'present',
        ]);
    }

    public function test_tu_choi_yeu_cau_khong_doi_trang_thai_ban_ghi(): void
    {
        $member = $this->createMember($this->orgA, 'SV11');
        $record = $this->createRecord($this->orgA, $member, 'absent');
        $reviewer = $this->userWithRole($this->orgA, 'instructor');

        $request = AdjustmentRequest::query()->create([
            'organization_id' => $this->orgKey(),
            'record_id' => $record->getKey(),
            'member_id' => $member->getKey(),
            'requested_status' => 'present',
            'current_status' => 'absent',
            'reason' => 'Tôi đã đến lớp nhưng bị ghi vắng do lỗi hệ thống.',
            'status' => AdjustmentRequest::STATUS_PENDING,
        ]);

        $this->actingAs($reviewer)
            ->post(route('organization.adjustments.reject', $request), [
                'review_note' => 'Không tìm thấy bằng chứng hợp lệ.',
            ])
            ->assertSessionHas('status');

        $request->refresh();
        $record->refresh();

        $this->assertSame(AdjustmentRequest::STATUS_REJECTED, $request->status);
        $this->assertSame('Không tìm thấy bằng chứng hợp lệ.', $request->review_note);
        $this->assertSame('absent', $record->status);
    }

    public function test_tu_choi_yeu_cau_bat_buoc_co_ly_do(): void
    {
        $member = $this->createMember($this->orgA, 'SV12');
        $record = $this->createRecord($this->orgA, $member);
        $reviewer = $this->userWithRole($this->orgA, 'instructor');

        $request = AdjustmentRequest::query()->create([
            'organization_id' => $this->orgKey(),
            'record_id' => $record->getKey(),
            'member_id' => $member->getKey(),
            'requested_status' => 'present',
            'current_status' => 'absent',
            'reason' => 'Lý do đủ dài.',
            'status' => AdjustmentRequest::STATUS_PENDING,
        ]);

        $this->actingAs($reviewer)
            ->post(route('organization.adjustments.reject', $request))
            ->assertSessionHasErrors('review_note');

        $this->assertSame(AdjustmentRequest::STATUS_PENDING, $request->fresh()->status);
    }

    public function test_yeu_cau_da_xu_ly_khong_duoc_duyet_lai(): void
    {
        $member = $this->createMember($this->orgA, 'SV13');
        $record = $this->createRecord($this->orgA, $member);
        $reviewer = $this->userWithRole($this->orgA, 'instructor');

        $request = AdjustmentRequest::query()->create([
            'organization_id' => $this->orgKey(),
            'record_id' => $record->getKey(),
            'member_id' => $member->getKey(),
            'requested_status' => 'present',
            'current_status' => 'absent',
            'reason' => 'Lý do đủ dài.',
            'status' => AdjustmentRequest::STATUS_APPROVED,
            'reviewer_id' => $reviewer->getKey(),
            'reviewed_at' => now(),
        ]);

        $this->actingAs($reviewer)
            ->post(route('organization.adjustments.approve', $request))
            ->assertSessionHas('error');
    }

    public function test_thanh_vien_huy_duoc_yeu_cua_ho(): void
    {
        $member = $this->createMember($this->orgA, 'SV14');
        $record = $this->createRecord($this->orgA, $member);

        $request = AdjustmentRequest::query()->create([
            'organization_id' => $this->orgKey(),
            'record_id' => $record->getKey(),
            'member_id' => $member->getKey(),
            'requested_status' => 'present',
            'current_status' => 'absent',
            'reason' => 'Lý do đủ dài.',
            'status' => AdjustmentRequest::STATUS_PENDING,
        ]);

        $this->actingAs($member->user)
            ->post(route('member.adjustments.cancel', $request))
            ->assertSessionHas('status');

        $this->assertSame(AdjustmentRequest::STATUS_CANCELLED, $request->fresh()->status);
    }

    public function test_thanh_vien_khong_huy_duoc_yeu_cau_cua_nguoi_khac(): void
    {
        $owner = $this->createMember($this->orgA, 'SV15');
        $other = $this->createMember($this->orgA, 'SV16');
        $record = $this->createRecord($this->orgA, $owner);

        $request = AdjustmentRequest::query()->create([
            'organization_id' => $this->orgKey(),
            'record_id' => $record->getKey(),
            'member_id' => $owner->getKey(),
            'requested_status' => 'present',
            'current_status' => 'absent',
            'reason' => 'Lý do đủ dài.',
            'status' => AdjustmentRequest::STATUS_PENDING,
        ]);

        $this->actingAs($other->user)
            ->post(route('member.adjustments.cancel', $request))
            ->assertSessionHas('error');

        $this->assertSame(AdjustmentRequest::STATUS_PENDING, $request->fresh()->status);
    }

    /* ================================================================
     | 3. Cô lập tenant
     * ==============================================================*/

    public function test_nguoi_duyet_cua_to_chuc_khong_xem_yeu_cau_to_chuc_khac(): void
    {
        $memberB = $this->createMember($this->orgB, 'SV17');
        $recordB = $this->createRecord($this->orgB, $memberB);
        $reviewerA = $this->userWithRole($this->orgA, 'instructor');

        $request = AdjustmentRequest::query()->create([
            'organization_id' => $this->orgB->getKey(),
            'record_id' => $recordB->getKey(),
            'member_id' => $memberB->getKey(),
            'requested_status' => 'present',
            'current_status' => 'absent',
            'reason' => 'Lý do đủ dài.',
            'status' => AdjustmentRequest::STATUS_PENDING,
        ]);

        $this->actingAs($reviewerA)
            ->get(route('organization.adjustments.show', $request))
            ->assertNotFound();

        $this->actingAs($reviewerA)
            ->post(route('organization.adjustments.approve', $request))
            ->assertNotFound();

        $this->assertSame(AdjustmentRequest::STATUS_PENDING, $request->fresh()->status);
    }

    public function test_trang_thanh_vien_chi_thay_yeu_cau_cua_ho(): void
    {
        $memberA = $this->createMember($this->orgA, 'SV18');
        $memberB = $this->createMember($this->orgA, 'SV19');

        $recordA = $this->createRecord($this->orgA, $memberA);

        AdjustmentRequest::query()->create([
            'organization_id' => $this->orgKey(),
            'record_id' => $recordA->getKey(),
            'member_id' => $memberA->getKey(),
            'requested_status' => 'present',
            'current_status' => 'absent',
            'reason' => 'Lý do đủ dài.',
            'status' => AdjustmentRequest::STATUS_PENDING,
        ]);

        $this->actingAs($memberB->user)
            ->get(route('member.adjustments.show', AdjustmentRequest::query()->firstOrFail()))
            ->assertNotFound();
    }

    /* ================================================================
     | 4. Thông báo
     * ==============================================================*/

    public function test_gui_yeu_cau_tao_thong_bao_cho_nguoi_duyet(): void
    {
        $member = $this->createMember($this->orgA, 'SV20');
        $record = $this->createRecord($this->orgA, $member);
        $reviewer = $this->userWithRole($this->orgA, 'instructor');

        $this->actingAs($member->user)
            ->post(route('member.adjustments.store'), [
                'record_id' => $record->getKey(),
                'requested_status' => 'excused',
                'reason' => 'Xin nghỉ phép có giấy tờ bác sĩ đính kèm.',
            ]);

        $this->assertDatabaseHas('notifications', [
            'organization_id' => $this->orgKey(),
            'user_id' => $reviewer->getKey(),
            'type' => 'adjustment.request.created',
        ]);
    }

    public function test_duyet_yeu_cau_tao_thong_bao_cho_thanh_vien(): void
    {
        $member = $this->createMember($this->orgA, 'SV21');
        $record = $this->createRecord($this->orgA, $member, 'absent');
        $reviewer = $this->userWithRole($this->orgA, 'instructor');

        $request = AdjustmentRequest::query()->create([
            'organization_id' => $this->orgKey(),
            'record_id' => $record->getKey(),
            'member_id' => $member->getKey(),
            'requested_status' => 'excused',
            'current_status' => 'absent',
            'reason' => 'Lý do đủ dài.',
            'status' => AdjustmentRequest::STATUS_PENDING,
        ]);

        $this->actingAs($reviewer)
            ->post(route('organization.adjustments.approve', $request));

        $this->assertDatabaseHas('notifications', [
            'organization_id' => $this->orgKey(),
            'user_id' => $member->user_id,
            'type' => 'adjustment.request.approved',
        ]);
    }

    public function test_danh_dau_thong_bao_da_doc(): void
    {
        $member = $this->createMember($this->orgA, 'SV22');

        $notification = Notification::query()->create([
            'organization_id' => $this->orgKey(),
            'user_id' => $member->user_id,
            'type' => 'test',
            'title' => 'Thông báo thử nghiệm',
            'body' => 'Nội dung',
            'severity' => 'info',
        ]);

        $this->actingAs($member->user)
            ->post(route('member.notifications.read', $notification))
            ->assertJson(['success' => true]);

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_danh_dau_tat_ca_thong_bao_da_doc(): void
    {
        $member = $this->createMember($this->orgA, 'SV23');

        Notification::query()->create([
            'organization_id' => $this->orgKey(),
            'user_id' => $member->user_id,
            'type' => 'test',
            'title' => 'Một',
            'body' => 'Nội dung',
        ]);

        Notification::query()->create([
            'organization_id' => $this->orgKey(),
            'user_id' => $member->user_id,
            'type' => 'test',
            'title' => 'Hai',
            'body' => 'Nội dung',
        ]);

        $this->actingAs($member->user)
            ->post(route('member.notifications.read-all'))
            ->assertSessionHas('status');

        $this->assertSame(0, Notification::query()->whereNull('read_at')->count());
    }

    public function test_thong_bao_cua_nguoi_khac_bi_chan(): void
    {
        $memberA = $this->createMember($this->orgA, 'SV24');
        $memberB = $this->createMember($this->orgA, 'SV25');

        $notification = Notification::query()->create([
            'organization_id' => $this->orgKey(),
            'user_id' => $memberA->user_id,
            'type' => 'test',
            'title' => 'Riêng tư',
            'body' => 'Nội dung',
        ]);

        $this->actingAs($memberB->user)
            ->post(route('member.notifications.read', $notification))
            ->assertNotFound();
    }

    /* ================================================================
     | 6. Phân quyền
     * ==============================================================*/

    public function test_thanh_vien_khong_duoc_duyet_yeu_cau(): void
    {
        $member = $this->createMember($this->orgA, 'SV31');
        $record = $this->createRecord($this->orgA, $member);

        $request = AdjustmentRequest::query()->create([
            'organization_id' => $this->orgKey(),
            'record_id' => $record->getKey(),
            'member_id' => $member->getKey(),
            'requested_status' => 'present',
            'current_status' => 'absent',
            'reason' => 'Lý do đủ dài.',
            'status' => AdjustmentRequest::STATUS_PENDING,
        ]);

        $this->actingAs($member->user)
            ->get(route('organization.adjustments.index'))
            ->assertForbidden();

        $this->actingAs($member->user)
            ->post(route('organization.adjustments.approve', $request))
            ->assertForbidden();
    }

    public function test_cac_trang_cua_cong_thanh_vien_yeu_cau_quyen(): void
    {
        $member = $this->createMember($this->orgA, 'SV32');

        $this->actingAs($member->user)->get(route('member.portal.index'))->assertOk();
        $this->actingAs($member->user)->get(route('member.history.index'))->assertOk();
        $this->actingAs($member->user)->get(route('member.adjustments.index'))->assertOk();
        $this->actingAs($member->user)->get(route('member.notifications.index'))->assertOk();
    }

    /* ================================================================
     | 7. Thống kê cá nhân
     * ==============================================================*/

    public function test_thong_ke_ca_nhan_tinh_dung(): void
    {
        $member = $this->createMember($this->orgA, 'SV33');

        $this->createRecord($this->orgA, $member, 'present');
        $this->createRecord($this->orgA, $member, 'late');
        $this->createRecord($this->orgA, $member, 'absent');

        $stats = app(MemberAttendanceStatsService::class)->summary($member);

        $this->assertSame(3, $stats['total']);
        $this->assertSame(1, $stats['present']);
        $this->assertSame(1, $stats['late']);
        $this->assertSame(1, $stats['absent']);
        $this->assertEqualsWithDelta(66.7, $stats['attendance_rate'], 0.1);
    }

    public function test_thong_ke_ca_nhan_chi_tinh_ban_ghi_cua_rieng_thanh_vien(): void
    {
        $memberA = $this->createMember($this->orgA, 'SV34');
        $memberB = $this->createMember($this->orgA, 'SV35');

        $this->createRecord($this->orgA, $memberA, 'present');
        $this->createRecord($this->orgA, $memberB, 'present');
        $this->createRecord($this->orgA, $memberB, 'present');

        $stats = app(MemberAttendanceStatsService::class)->summary($memberA);

        $this->assertSame(1, $stats['total']);
    }

    public function test_chuoi_du_lieu_theo_ngay_dung_so_luong(): void
    {
        $member = $this->createMember($this->orgA, 'SV36');

        $this->createRecord($this->orgA, $member, 'present');

        $series = app(MemberAttendanceStatsService::class)->dailySeries($member, 14);

        $this->assertCount(14, $series['labels']);
        $this->assertCount(14, $series['present']);
        $this->assertSame(1, array_sum($series['present']));
    }

    /* ================================================================
     | 8. Service
     * ==============================================================*/

    public function test_service_approve_bao_loi_khi_yeu_cau_da_xu_ly(): void
    {
        $member = $this->createMember($this->orgA, 'SV37');
        $record = $this->createRecord($this->orgA, $member);
        $reviewer = $this->userWithRole($this->orgA, 'instructor');

        $request = AdjustmentRequest::query()->create([
            'organization_id' => $this->orgKey(),
            'record_id' => $record->getKey(),
            'member_id' => $member->getKey(),
            'requested_status' => 'present',
            'current_status' => 'absent',
            'reason' => 'Lý do đủ dài.',
            'status' => AdjustmentRequest::STATUS_REJECTED,
        ]);

        $result = app(AdjustmentRequestService::class)->approve($request, $reviewer);

        $this->assertFalse($result['ok']);
        $this->assertSame('ALREADY_REVIEWED', $result['code']);
    }

    public function test_service_submit_tao_yeu_cau(): void
    {
        $member = $this->createMember($this->orgA, 'SV38');
        $record = $this->createRecord($this->orgA, $member, 'absent');

        $result = app(AdjustmentRequestService::class)->submit($member, [
            'record_id' => $record->getKey(),
            'requested_status' => 'excused',
            'reason' => 'Xin nghỉ phép có giấy tờ bác sĩ.',
        ]);

        $this->assertTrue($result['ok']);
        $this->assertNotNull($result['request']);
        $this->assertSame(1, AdjustmentRequest::query()->count());
    }

    /**
     * Id tổ chức A — tiện khi tạo dữ liệu cho nhiều test.
     */
    protected function orgKey(): int
    {
        return (int) $this->orgA->getKey();
    }

    /* ================================================================
     | 9. PWA
     * ==============================================================*/

    public function test_manifest_pwa_phuc_vu_dung_dinh_dang_manifest(): void
    {
        $response = $this->get(route('pwa.manifest'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/manifest+json');

        $manifest = json_decode(
            (string) file_get_contents(public_path('manifest.webmanifest')),
            true,
        );

        $this->assertSame('Smart Attendance Platform', $manifest['name']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertNotEmpty($manifest['icons']);
    }

    public function test_trang_offline_phuc_vu_cho_service_worker(): void
    {
        $this->get(route('pwa.offline'))->assertOk();
    }

    public function test_service_worker_va_manifest_duoc_phuc_vu_tai_public(): void
    {
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('manifest.webmanifest'));

        // Icon nằm trong thư mục `pwa/` chứ không phải `icons/` — Apache của
        // XAMPP khai báo `Alias /icons/` trỏ sang thư mục hệ thống nên thư mục
        // `icons/` của dự án bị che khuất (404).
        $this->assertFileExists(public_path('pwa/icon-192.svg'));
        $this->assertFileExists(public_path('pwa/icon-512.svg'));
        $this->assertFileExists(public_path('pwa/icon-maskable.svg'));

        // Manifest phải trỏ tới đúng đường dẫn đang phục vụ được.
        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true);

        foreach ($manifest['icons'] as $icon) {
            $this->assertStringStartsWith('/pwa/', $icon['src']);
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
    }
}
