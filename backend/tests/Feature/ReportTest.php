<?php

namespace Tests\Feature;

use App\Jobs\GenerateAttendanceExportJob;
use App\Models\AiInferenceLog;
use App\Models\AttendanceRecord;
use App\Models\ClassRoom;
use App\Models\Course;
use App\Models\Department;
use App\Models\ExportJob;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\ReportSnapshot;
use App\Models\Role;
use App\Models\TeachingCourse;
use App\Models\TeachingCourseMember;
use App\Models\User;
use App\Services\Attendance\AttendanceSessionService;
use App\Services\Report\ExcelExportService;
use App\Services\Report\ReportService;
use App\Services\Report\ReportSnapshotService;
use App\Support\PermissionCatalog;
use App\Support\ReportFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Kiểm tra báo cáo & xuất Excel (Giai đoạn 7).
 *
 * Trọng tâm:
 *  1. `ReportService` — tổng hợp theo đơn vị / lớp / khóa học / thành viên.
 *  2. Bộ lọc thời gian & trạng thái.
 *  3. Báo cáo AI — tỷ lệ khớp mặt, liveness thất bại.
 *  4. Phân quyền phạm vi báo cáo (toàn tổ chức / đơn vị / cá nhân).
 *  5. Xuất Excel — job nền, file sinh ra, tải & cô lập tenant.
 */
class ReportTest extends TestCase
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
    }

    /* ================================================================
     | 1. ReportService — tổng hợp
     * ==============================================================*/

    public function test_tong_quan_bao_cao_dung_so_lieu(): void
    {
        $member = $this->createMember($this->orgA, 'SV01');
        $this->createRecord($this->orgA, $member, 'present');
        $this->createRecord($this->orgA, $member, 'late');
        $this->createRecord($this->orgA, $member, 'absent');

        $overview = app(ReportService::class)->overview($this->orgA, new ReportFilter);

        $this->assertSame(3, $overview['total_records']);
        $this->assertSame(1, $overview['present']);
        $this->assertSame(1, $overview['late']);
        $this->assertSame(1, $overview['absent']);
        $this->assertSame(66.7, $overview['attendance_rate']);
    }

    public function test_tong_hop_theo_don_vi(): void
    {
        $faculty = $this->createDepartment($this->orgA, 'KHOA', 'Khoa Công nghệ');
        $department = $this->createDepartment($this->orgA, 'BM', 'Bộ môn CNTT', $faculty);

        $memberA = $this->createMember($this->orgA, 'SV02', $faculty);
        $memberB = $this->createMember($this->orgA, 'SV03', $department);

        $this->createRecord($this->orgA, $memberA, 'present');
        $this->createRecord($this->orgA, $memberB, 'absent');

        $rows = app(ReportService::class)->byDepartment($this->orgA, new ReportFilter);

        $this->assertCount(2, $rows);

        $byCode = collect($rows)->keyBy('code');

        $this->assertSame(100.0, $byCode['KHOA']['attendance_rate']);
        $this->assertSame(0.0, $byCode['BM']['attendance_rate']);
    }

    public function test_tong_hop_theo_lop_khoa_hoc_va_giang_vien(): void
    {
        $teacher = $this->createTeacher($this->orgA, 'GV01');
        $otherTeacher = $this->createTeacher($this->orgA, 'GV02');

        $classA = ClassRoom::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'code' => 'WEB01',
            'name' => 'Lớp Web 01',
            'status' => 'active',
        ]);

        $classB = ClassRoom::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'code' => 'WEB02',
            'name' => 'Lớp Web 02',
            'status' => 'active',
        ]);

        // Khóa học gom sinh viên từ NHIỀU lớp.
        $course = TeachingCourse::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'teacher_member_id' => $teacher->getKey(),
            'code' => 'KH-WEB',
            'name' => 'Lập trình Web',
            'status' => 'active',
        ]);

        $memberA = $this->createMember($this->orgA, 'SV04');
        $memberB = $this->createMember($this->orgA, 'SV05');

        TeachingCourseMember::query()->create([
            'teaching_course_id' => $course->getKey(),
            'member_id' => $memberA->getKey(),
            'source_class_id' => $classA->getKey(),
        ]);

        TeachingCourseMember::query()->create([
            'teaching_course_id' => $course->getKey(),
            'member_id' => $memberB->getKey(),
            'source_class_id' => $classB->getKey(),
        ]);

        $this->createTeachingCourseSession($this->orgA, $course, [
            ['member' => $memberA, 'status' => 'present'],
            ['member' => $memberB, 'status' => 'absent'],
        ]);

        $service = app(ReportService::class);

        $courses = $service->byTeachingCourse($this->orgA, new ReportFilter);
        $teachers = $service->byTeacher($this->orgA, new ReportFilter);
        $sourceClasses = $service->bySourceClass($this->orgA, new ReportFilter);

        $this->assertCount(1, $courses);
        $this->assertSame('KH-WEB', $courses[0]['code']);
        $this->assertSame('Lập trình Web', $courses[0]['name']);
        $this->assertSame($teacher->full_name, $courses[0]['teacher']);
        $this->assertSame(2, $courses[0]['total']);
        $this->assertSame(50.0, $courses[0]['attendance_rate']);

        // Giảng viên dạy 1 khóa học (gom sinh viên từ 2 lớp).
        $this->assertCount(1, $teachers);
        $this->assertSame($teacher->full_name, $teachers[0]['name']);
        $this->assertSame(1, $teachers[0]['courses']);
        $this->assertSame(2, $teachers[0]['total']);

        // Lớp gốc của sinh viên trong khóa học.
        $this->assertCount(2, $sourceClasses);
        $this->assertSame(['WEB01', 'WEB02'], collect($sourceClasses)->pluck('code')->sort()->values()->all());
    }

    public function test_mot_giang_vien_day_nhieu_khoa_hoc(): void
    {
        $teacher = $this->createTeacher($this->orgA, 'GV10');

        $courseA = TeachingCourse::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'teacher_member_id' => $teacher->getKey(),
            'code' => 'KH-A',
            'name' => 'Khóa A',
            'status' => 'active',
        ]);

        $courseB = TeachingCourse::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'teacher_member_id' => $teacher->getKey(),
            'code' => 'KH-B',
            'name' => 'Khóa B',
            'status' => 'active',
        ]);

        $member = $this->createMember($this->orgA, 'SV06');

        $this->createTeachingCourseRecord($this->orgA, $member, $courseA, 'present');
        $this->createTeachingCourseRecord($this->orgA, $member, $courseB, 'present');

        $teachers = app(ReportService::class)->byTeacher($this->orgA, new ReportFilter);

        $this->assertCount(1, $teachers);
        $this->assertSame(2, $teachers[0]['courses']);
        $this->assertSame(2, $teachers[0]['total']);
        $this->assertSame(100.0, $teachers[0]['attendance_rate']);
    }

    public function test_bo_loc_trang_thai_va_phuong_thuc(): void
    {
        $member = $this->createMember($this->orgA, 'SV05');
        $this->createRecord($this->orgA, $member, 'present', null, 'qr');
        $this->createRecord($this->orgA, $member, 'absent', null, 'manual');

        $service = app(ReportService::class);

        $onlyPresent = $service->overview($this->orgA, new ReportFilter(status: 'present'));
        $this->assertSame(1, $onlyPresent['total_records']);

        $onlyQr = $service->overview($this->orgA, new ReportFilter(method: 'qr'));
        $this->assertSame(1, $onlyQr['total_records']);
    }

    public function test_bo_loc_khoang_thoi_gian(): void
    {
        $member = $this->createMember($this->orgA, 'SV06');

        $this->createRecord($this->orgA, $member, 'present', null, 'qr', now()->subDays(40));
        $this->createRecord($this->orgA, $member, 'present', null, 'qr', now());

        $filter = new ReportFilter(
            from: now()->subDays(7)->startOfDay(),
            to: now()->endOfDay(),
        );

        $overview = app(ReportService::class)->overview($this->orgA, $filter);

        $this->assertSame(1, $overview['total_records']);
    }

    public function test_bao_cao_ai(): void
    {
        AiInferenceLog::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'action' => 'verify',
            'model_name' => 'buffalo_l',
            'matched' => true,
            'similarity' => 0.8123,
            'liveness_passed' => true,
        ]);

        AiInferenceLog::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'action' => 'verify',
            'model_name' => 'buffalo_l',
            'matched' => false,
            'similarity' => 0.3210,
            'liveness_passed' => false,
        ]);

        $metrics = app(ReportService::class)->aiMetrics($this->orgA, new ReportFilter);

        $this->assertSame(2, $metrics['attempts']);
        $this->assertSame(1, $metrics['matched']);
        $this->assertSame(50.0, $metrics['match_rate']);
        $this->assertSame(1, $metrics['liveness_failed']);
        $this->assertSame(50.0, $metrics['liveness_failure_rate']);
    }

    /* ================================================================
     | 2. Trang báo cáo & phân quyền
     * ==============================================================*/

    public function test_trang_bao_cao_hien_thi(): void
    {
        $member = $this->createMember($this->orgA, 'SV07');
        $this->createRecord($this->orgA, $member, 'present');

        $hr = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($hr)
            ->get(route('reports.overview'))
            ->assertOk()
            ->assertViewHas('overview')
            ->assertViewHas('series')
            ->assertViewHas('departments');
    }

    public function test_trang_bao_cao_co_tab_tong_quan_xuat_excel_anh_chup(): void
    {
        $member = $this->createMember($this->orgA, 'SV-TAB');
        $this->createRecord($this->orgA, $member, 'present');

        $admin = $this->userWithRole($this->orgA, 'org-owner');

        // Tab tổng quan (mặc định).
        $this->actingAs($admin)
            ->get(route('reports.overview'))
            ->assertOk()
            ->assertViewHas('tab', 'overview')
            ->assertSee('Tổng quan')
            ->assertSee('Xuất Excel')
            ->assertSee('Ảnh chụp');

        // Tab xuất Excel.
        $this->actingAs($admin)
            ->get(route('reports.overview', ['tab' => 'exports']))
            ->assertOk()
            ->assertViewHas('tab', 'exports')
            ->assertViewHas('jobs');

        // Tab ảnh chụp.
        $this->actingAs($admin)
            ->get(route('reports.overview', ['tab' => 'snapshots']))
            ->assertOk()
            ->assertViewHas('tab', 'snapshots')
            ->assertViewHas('snapshots');

        // Tab không hợp lệ -> rơi về tổng quan.
        $this->actingAs($admin)
            ->get(route('reports.overview', ['tab' => 'khong-hop-le']))
            ->assertOk()
            ->assertViewHas('tab', 'overview');
    }

    public function test_thanh_vien_chi_thay_bao_cao_ca_nhan(): void
    {
        $own = $this->createMember($this->orgA, 'SV08');
        $other = $this->createMember($this->orgA, 'SV09');

        $this->createRecord($this->orgA, $own, 'present');
        $this->createRecord($this->orgA, $other, 'absent');

        $response = $this->actingAs($own->user)
            ->get(route('reports.overview'))
            ->assertOk();

        $members = $response->viewData('members');

        $this->assertCount(1, $members);
        $this->assertSame((int) $own->getKey(), $members[0]['id']);
    }

    public function test_bao_cao_khong_leak_sang_to_chuc_khac(): void
    {
        $memberB = $this->createMember($this->orgB, 'SV10');
        $this->createRecord($this->orgB, $memberB, 'present');

        $hrA = $this->userWithRole($this->orgA, 'org-owner');

        $overview = app(ReportService::class)->overview($this->orgA, new ReportFilter);

        $this->assertSame(0, $overview['total_records']);
        $this->assertSame(1, app(ReportService::class)->overview($this->orgB, new ReportFilter)['total_records']);

        $this->actingAs($hrA)->get(route('reports.overview'))->assertOk();
    }

    public function test_trang_bao_bao_bao_loi_khong_co_quyen(): void
    {
        $member = $this->createMember($this->orgA, 'SV11');

        // Thành viên chỉ có `reports.view.own` — vẫn được xem báo cáo cá nhân.
        $this->actingAs($member->user)->get(route('reports.overview'))->assertOk();

        // Người dùng không thuộc tổ chức & không có quyền báo cáo -> bị chặn.
        $outsider = User::factory()->create(['email' => 'outsider@example.test']);

        $this->actingAs($outsider)->get(route('reports.overview'))->assertForbidden();
    }

    /* ================================================================
     | 3. Xuất Excel
     * ==============================================================*/

    public function test_tao_export_job_va_dispatch_job_nen(): void
    {
        Queue::fake();

        $hr = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($hr)
            ->post(route('reports.exports.store'), [
                'report_type' => 'attendance',
                'from' => now()->subDays(7)->toDateString(),
                'to' => now()->toDateString(),
            ])
            ->assertRedirect(route('reports.overview', ['tab' => 'exports']))
            ->assertSessionHas('status');

        $job = ExportJob::query()->firstOrFail();

        $this->assertSame(ExportJob::STATUS_PENDING, $job->status);
        $this->assertSame('attendance', $job->report_type);
        $this->assertSame((int) $this->orgA->getKey(), (int) $job->organization_id);
        $this->assertSame((int) $hr->getKey(), (int) $job->user_id);

        Queue::assertPushed(GenerateAttendanceExportJob::class);
    }

    public function test_job_xuat_tao_file_va_thong_bao(): void
    {
        $member = $this->createMember($this->orgA, 'SV12');
        $this->createRecord($this->orgA, $member, 'present');

        $hr = $this->userWithRole($this->orgA, 'org-owner');

        $job = ExportJob::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'user_id' => $hr->getKey(),
            'report_type' => 'attendance',
            'status' => ExportJob::STATUS_PENDING,
            'filters_json' => (new ReportFilter(
                from: now()->subDays(7)->startOfDay(),
                to: now()->endOfDay(),
            ))->toArray(),
        ]);

        (new GenerateAttendanceExportJob($job))->handle(app(ExcelExportService::class));

        $job->refresh();

        $this->assertSame(ExportJob::STATUS_COMPLETED, $job->status);
        $this->assertNotNull($job->file_path);
        $this->assertNotNull($job->completed_at);

        $absolute = ExcelExportService::absolutePath($this->orgA, (string) $job->file_path);
        $this->assertFileExists($absolute);
        $this->assertStringEndsWith('.xlsx', $absolute);

        $this->assertDatabaseHas('notifications', [
            'organization_id' => $this->orgA->getKey(),
            'user_id' => $hr->getKey(),
            'type' => 'report.export.completed',
        ]);
    }

    public function test_tai_file_export(): void
    {
        $hr = $this->userWithRole($this->orgA, 'org-owner');

        $job = ExportJob::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'user_id' => $hr->getKey(),
            'report_type' => 'attendance',
            'status' => ExportJob::STATUS_COMPLETED,
            'file_path' => 'exports/'.$this->orgA->getKey().'/demo.xlsx',
        ]);

        $path = ExcelExportService::absolutePath($this->orgA, (string) $job->file_path);
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        file_put_contents($path, 'demo');

        $this->actingAs($hr)
            ->get(route('reports.exports.download', $job))
            ->assertOk();

        @unlink($path);
    }

    public function test_khong_tai_duoc_export_cua_nguoi_khac(): void
    {
        $hrA = $this->userWithRole($this->orgA, 'org-owner');
        $hrB = $this->userWithRole($this->orgB, 'org-owner');

        $job = ExportJob::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'user_id' => $hrA->getKey(),
            'report_type' => 'attendance',
            'status' => ExportJob::STATUS_COMPLETED,
            'file_path' => 'exports/'.$this->orgA->getKey().'/demo.xlsx',
        ]);

        // Khác tổ chức -> route model binding + tenant scope không tìm thấy job -> 404
        // (không rò rỉ sự tồn tại của job thuộc tổ chức khác).
        $this->actingAs($hrB)
            ->get(route('reports.exports.download', $job))
            ->assertNotFound();

        // Cùng tổ chức nhưng khác người yêu cầu -> 403.
        $colleague = $this->userWithRole($this->orgA, 'org-owner', 'hr-colleague');

        $this->actingAs($colleague)
            ->get(route('reports.exports.download', $job))
            ->assertForbidden();
    }

    public function test_export_job_that_bai_ghi_nhan_loi(): void
    {
        $hr = $this->userWithRole($this->orgA, 'org-owner');

        $job = ExportJob::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'user_id' => $hr->getKey(),
            'report_type' => 'attendance',
            'status' => ExportJob::STATUS_PENDING,
        ]);

        $job->update(['status' => ExportJob::STATUS_FAILED, 'error_message' => 'Lỗi giả lập.']);

        $this->actingAs($hr)->get(route('reports.exports.index'))->assertRedirect(route('reports.overview', ['tab' => 'exports']));

        $this->assertSame(ExportJob::STATUS_FAILED, $job->fresh()->status);
    }

    public function test_xoa_export_job(): void
    {
        $hr = $this->userWithRole($this->orgA, 'org-owner');

        $job = ExportJob::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'user_id' => $hr->getKey(),
            'report_type' => 'attendance',
            'status' => ExportJob::STATUS_PENDING,
        ]);

        $this->actingAs($hr)
            ->delete(route('reports.exports.destroy', $job))
            ->assertRedirect(route('reports.overview', ['tab' => 'exports']));

        $this->assertSame(0, ExportJob::query()->count());
    }

    public function test_thanh_vien_khong_co_quyen_export_bi_tu_choi(): void
    {
        $member = $this->createMember($this->orgA, 'SV13');

        $this->actingAs($member->user)
            ->get(route('reports.exports.index'))
            ->assertForbidden();

        $this->actingAs($member->user)
            ->post(route('reports.exports.store'), ['report_type' => 'attendance'])
            ->assertForbidden();
    }

    public function test_endpoint_json_bao_cao(): void
    {
        $member = $this->createMember($this->orgA, 'SV14');
        $this->createRecord($this->orgA, $member, 'present');

        $hr = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($hr)
            ->get(route('reports.data'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => ['overview', 'series', 'status_breakdown', 'method_breakdown', 'ai_metrics'],
            ]);
    }

    /* ================================================================
     | 4. Ảnh chụp số liệu (hạng mục 7.6)
     * ==============================================================*/

    public function test_tao_anh_chup_bao_cao(): void
    {
        $member = $this->createMember($this->orgA, 'SV15');
        $this->createRecord($this->orgA, $member, 'present');

        $admin = $this->userWithRole($this->orgA, 'org-owner');

        $this->actingAs($admin)
            ->post(route('reports.snapshots.store'), [
                'report_type' => 'attendance',
                'from' => now()->subDays(7)->toDateString(),
                'to' => now()->toDateString(),
            ])
            ->assertRedirect(route('reports.overview', ['tab' => 'snapshots']))
            ->assertSessionHas('status');

        $snapshot = ReportSnapshot::query()->firstOrFail();

        $this->assertSame((int) $this->orgA->getKey(), (int) $snapshot->organization_id);
        $this->assertSame('attendance', $snapshot->report_type);
        $this->assertNotNull($snapshot->generated_at);
        $this->assertSame(1, $snapshot->data_json['overview']['present']);
    }

    public function test_danh_sach_va_chi_tiet_anh_chup(): void
    {
        $member = $this->createMember($this->orgA, 'SV16');
        $this->createRecord($this->orgA, $member, 'present');

        $admin = $this->userWithRole($this->orgA, 'org-owner');

        app(ReportSnapshotService::class)->capture($this->orgA, new ReportFilter);

        $this->actingAs($admin)->get(route('reports.snapshots.index'))->assertRedirect(route('reports.overview', ['tab' => 'snapshots']));

        $snapshot = ReportSnapshot::query()->firstOrFail();

        $this->actingAs($admin)
            ->get(route('reports.snapshots.show', $snapshot))
            ->assertOk()
            ->assertViewHas('snapshot')
            ->assertViewHas('data');
    }

    public function test_anh_chup_cua_to_chuc_khac_bi_404(): void
    {
        $adminA = $this->userWithRole($this->orgA, 'org-owner');
        $adminB = $this->userWithRole($this->orgB, 'org-owner');

        $snapshot = ReportSnapshot::query()->create([
            'organization_id' => $this->orgA->getKey(),
            'name' => 'Của tổ chức A',
            'report_type' => 'attendance',
            'data_json' => ['overview' => []],
            'generated_at' => now(),
        ]);

        $this->actingAs($adminB)
            ->get(route('reports.snapshots.show', $snapshot))
            ->assertNotFound();

        $this->actingAs($adminB)
            ->delete(route('reports.snapshots.destroy', $snapshot))
            ->assertNotFound();

        $this->assertNotNull($snapshot->fresh());
    }

    public function test_thanh_vien_khong_co_quyen_snapshot_bi_tu_choi(): void
    {
        $member = $this->createMember($this->orgA, 'SV17');

        $this->actingAs($member->user)
            ->get(route('reports.snapshots.index'))
            ->assertForbidden();

        $this->actingAs($member->user)
            ->post(route('reports.snapshots.store'), ['report_type' => 'attendance'])
            ->assertForbidden();
    }

    public function test_so_sanh_hai_anh_chup(): void
    {
        $member = $this->createMember($this->orgA, 'SV18');
        $this->createRecord($this->orgA, $member, 'present');

        $service = app(ReportSnapshotService::class);

        $first = $service->capture($this->orgA, new ReportFilter)['snapshot'];

        $this->createRecord($this->orgA, $member, 'absent');

        $second = $service->capture($this->orgA, new ReportFilter)['snapshot'];

        $comparison = $service->compare($second, $first);

        $this->assertSame(2.0, $comparison['total_records']['current']);
        $this->assertSame(1.0, $comparison['total_records']['previous']);
        $this->assertSame(1.0, $comparison['total_records']['delta']);
    }

    /* ================================================================
     | 5. Tiện ích
     * ==============================================================*/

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

    protected function createDepartment(Organization $organization, string $code, string $name, ?Department $parent = null): Department
    {
        return Department::query()->create([
            'organization_id' => $organization->getKey(),
            'parent_id' => $parent?->getKey(),
            'code' => $code,
            'name' => $name,
            'type' => 'faculty',
            'sort_order' => 0,
        ]);
    }

    protected function createMember(Organization $organization, string $code, ?Department $department = null): OrganizationMember
    {
        $user = User::factory()->create([
            'email' => strtolower($code).'.'.str_replace('-', '', $organization->slug).'@test',
            'organization_id' => $organization->getKey(),
        ]);

        $member = OrganizationMember::query()->create([
            'organization_id' => $organization->getKey(),
            'user_id' => $user->getKey(),
            'member_code' => $code,
            'full_name' => 'Thành viên '.$code,
            'status' => 'active',
            'department_id' => $department?->getKey(),
        ]);

        $member->roles()->attach($this->roleFor($organization, 'student')->getKey(), ['granted_at' => now()]);

        return $member->fresh();
    }

    protected function createRecord(
        Organization $organization,
        OrganizationMember $member,
        string $status = 'present',
        ?ClassRoom $classroom = null,
        string $method = 'qr',
        ?Carbon $checkedInAt = null,
    ): AttendanceRecord {
        $service = app(AttendanceSessionService::class);

        $creator = User::query()
            ->where('organization_id', $organization->getKey())
            ->first();

        $session = $service->create($organization, [
            'class_id' => $classroom?->getKey(),
            'title' => 'Buổi học GĐ7',
            'session_date' => ($checkedInAt ?? now())->toDateString(),
            'start_time' => $checkedInAt ?? now(),
            'allowed_methods' => ['qr', 'manual'],
        ], $creator?->getKey());

        $session = $service->open($session);

        return AttendanceRecord::query()->create([
            'organization_id' => $organization->getKey(),
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => $status,
            'method' => $method,
            'source' => 'self',
            'checked_in_at' => $checkedInAt ?? now(),
        ]);
    }

    /**
     * Tạo giảng viên (vai trò `instructor`).
     */
    protected function createTeacher(Organization $organization, string $code): OrganizationMember
    {
        $user = User::factory()->create([
            'email' => strtolower($code).'.'.str_replace('-', '', $organization->slug).'@test',
            'organization_id' => $organization->getKey(),
        ]);

        $role = $this->roleFor($organization, 'instructor');

        $member = OrganizationMember::query()->create([
            'organization_id' => $organization->getKey(),
            'user_id' => $user->getKey(),
            'role_id' => $role->getKey(),
            'member_code' => $code,
            'full_name' => 'Giảng viên '.$code,
            'status' => 'active',
        ]);

        $member->roles()->attach($role->getKey(), ['granted_at' => now()]);

        return $member->fresh();
    }

    /**
     * Tạo bản ghi điểm danh trong phiên mở từ KHÓA HỌC của giảng viên.
     *
     * Nhiều thành viên dùng chung một phiên (đúng thực tế: một buổi học của
     * khóa học có đông sinh viên).
     *
     * @param  array<int, array{member: OrganizationMember, status: string}>  $entries
     */
    protected function createTeachingCourseRecord(
        Organization $organization,
        OrganizationMember $member,
        TeachingCourse $course,
        string $status = 'present',
        string $method = 'qr',
        ?Carbon $checkedInAt = null,
    ): AttendanceRecord {
        return $this->createTeachingCourseSession($organization, $course, [
            ['member' => $member, 'status' => $status, 'method' => $method],
        ], $checkedInAt)[0];
    }

    /**
     * Tạo phiên điểm danh từ khóa học + ghi nhận điểm danh cho từng thành viên.
     *
     * @param  array<int, array{member: OrganizationMember, status: string, method?: string}>  $entries
     * @return array<int, AttendanceRecord>
     */
    protected function createTeachingCourseSession(
        Organization $organization,
        TeachingCourse $course,
        array $entries,
        ?Carbon $checkedInAt = null,
    ): array {
        $service = app(AttendanceSessionService::class);

        $creator = User::query()
            ->where('organization_id', $organization->getKey())
            ->first();

        $session = $service->create($organization, [
            'teaching_course_id' => $course->getKey(),
            'class_id' => null,
            'title' => 'Buổi học khóa '.$course->code,
            'session_date' => ($checkedInAt ?? now())->toDateString(),
            'start_time' => $checkedInAt ?? now(),
            'allowed_methods' => ['qr', 'manual'],
        ], $creator?->getKey());

        $session = $service->open($session);

        $records = [];

        foreach ($entries as $entry) {
            $member = $entry['member'];
            $record = AttendanceRecord::query()
                ->where('session_id', $session->getKey())
                ->where('member_id', $member->getKey())
                ->first();

            if ($record === null) {
                $record = AttendanceRecord::query()->create([
                    'organization_id' => $organization->getKey(),
                    'session_id' => $session->getKey(),
                    'member_id' => $member->getKey(),
                    'status' => $entry['status'],
                    'method' => $entry['method'] ?? 'qr',
                    'source' => 'self',
                    'checked_in_at' => $checkedInAt ?? now(),
                ]);
            } else {
                $record->forceFill([
                    'status' => $entry['status'],
                    'method' => $entry['method'] ?? 'qr',
                    'checked_in_at' => $checkedInAt ?? now(),
                ])->save();
            }

            $records[] = $record;
        }

        return $records;
    }
}
