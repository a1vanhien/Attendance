<?php

namespace App\Http\Controllers\Web\Report;

use App\Http\Controllers\Controller;
use App\Models\ExportJob;
use App\Models\Organization;
use App\Services\Report\ReportScopeResolver;
use App\Services\Report\ReportService;
use App\Services\Report\ReportSnapshotService;
use App\Support\ReportFilter;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Trang Báo cáo (GĐ7 — hạng mục 7.2).
 *
 * Trang báo cáo được gộp thành 1 hub với 3 tab:
 *  - `overview`  : tổng quan theo đơn vị / lớp / khóa học / thành viên + báo cáo AI.
 *  - `exports`   : xuất Excel theo bộ lọc đang chọn.
 *  - `snapshots` : ảnh chụp số liệu báo cáo.
 *
 * Báo cáo được lọc theo thời gian, đơn vị, lớp, khóa học, thành viên, trạng
 * thái và phương thức điểm danh. Phạm vi dữ liệu được giới hạn theo quyền
 * của người dùng (`ReportScopeResolver`).
 */
class ReportController extends Controller
{
    /**
     * Các tab hợp lệ của trang Báo cáo.
     *
     * @var array<int, string>
     */
    public const TABS = ['overview', 'exports', 'snapshots'];

    public function __construct(
        protected ReportService $reports,
        protected ReportScopeResolver $scope,
        protected ReportSnapshotService $snapshots,
    ) {}

    public function index(Request $request): View
    {
        $organization = $this->organization($request);
        $user = $request->user();

        $tab = $this->resolveTab($request);

        $request->validate(ReportFilter::validationRules(), [], ReportFilter::validationAttributes());

        $filter = ReportFilter::fromRequest($request);
        $filter = $this->scope->apply($user, $organization, $filter);

        $data = [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'tab' => $tab,
            'tabs' => $this->tabs($user),
            'filter' => $filter,
        ];

        // Tab tổng quan — nặng nhất nên chỉ nạp khi thật sự cần.
        if ($tab === 'overview') {
            $data += [
                'overview' => $this->reports->overview($organization, $filter),
                'series' => $this->reports->dailySeries($organization, $filter),
                'departments' => $this->reports->byDepartment($organization, $filter),
                'classes' => $this->reports->byClass($organization, $filter),
                'courses' => $this->reports->byTeachingCourse($organization, $filter),
                'teachers' => $this->reports->byTeacher($organization, $filter),
                'sourceClasses' => $this->reports->bySourceClass($organization, $filter),
                'members' => $this->reports->byMember($organization, $filter, 50),
                'statusBreakdown' => $this->reports->statusBreakdown($organization, $filter),
                'methodBreakdown' => $this->reports->methodBreakdown($organization, $filter),
                'aiMetrics' => $this->reports->aiMetrics($organization, $filter),
                'filterDepartments' => $this->scope->visibleDepartments($user, $organization),
                'filterClasses' => $this->reports->classes($organization),
                'filterCourses' => $this->reports->teachingCourses($organization),
                'filterTeachers' => $this->reports->teachers($organization),
                'filterMembers' => $this->scope->visibleMembers($user, $organization),
            ];
        }

        // Tab xuất Excel — danh sách lần xuất của chính người dùng.
        if ($tab === 'exports') {
            $data['jobs'] = ExportJob::query()
                ->where('organization_id', $organization->getKey())
                ->where('user_id', $user->getKey())
                ->orderByDesc('created_at')
                ->limit(50)
                ->get();
        }

        // Tab ảnh chụp số liệu.
        if ($tab === 'snapshots') {
            $reportType = (string) $request->input('report_type', 'attendance');

            $data['reportType'] = $reportType;
            $data['snapshots'] = $this->snapshots->list($organization, $reportType);
            $data['latest'] = $this->snapshots->latest($organization, $reportType);
        }

        return view('reports.index', $data);
    }

    /**
     * Dữ liệu JSON cho biểu đồ (dùng khi đổi bộ lọc không cần tải lại trang).
     */
    public function data(Request $request)
    {
        $organization = $this->organization($request);

        $request->validate(ReportFilter::validationRules(), [], ReportFilter::validationAttributes());

        $filter = ReportFilter::fromRequest($request);
        $filter = $this->scope->apply($request->user(), $organization, $filter);

        return response()->json([
            'success' => true,
            'data' => [
                'overview' => $this->reports->overview($organization, $filter),
                'series' => $this->reports->dailySeries($organization, $filter),
                'status_breakdown' => $this->reports->statusBreakdown($organization, $filter),
                'method_breakdown' => $this->reports->methodBreakdown($organization, $filter),
                'ai_metrics' => $this->reports->aiMetrics($organization, $filter),
            ],
        ]);
    }

    /**
     * Tab hiện tại (mặc định `overview`).
     */
    protected function resolveTab(Request $request): string
    {
        $tab = (string) $request->input('tab', 'overview');

        return in_array($tab, self::TABS, true) ? $tab : 'overview';
    }

    /**
     * Danh sách tab mà người dùng được phép xem.
     *
     * @return array<int, array<string, string>>
     */
    protected function tabs($user): array
    {
        $tabs = [
            ['key' => 'overview', 'label' => 'Tổng quan', 'icon' => 'bi-graph-up-arrow'],
        ];

        if ($user?->can('reports.export')) {
            $tabs[] = ['key' => 'exports', 'label' => 'Xuất Excel', 'icon' => 'bi-file-earmark-excel'];
        }

        if ($user?->can('reports.snapshot.manage')) {
            $tabs[] = ['key' => 'snapshots', 'label' => 'Ảnh chụp', 'icon' => 'bi-camera'];
        }

        return $tabs;
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
