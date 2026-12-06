<?php

namespace App\Http\Controllers\Web\Report;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\Report\ReportFilterOptionsService;
use App\Services\Report\ReportScopeResolver;
use App\Services\Report\ReportService;
use App\Services\Report\TabReportExportService;
use App\Support\ReportFilter;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Trang Thống kê — **1 trang duy nhất**.
 *
 * Bộ lọc LIÊN KẾT: **Khoa → Ngành → Lớp → Học phần** (+ Khóa).
 * Chọn ở cấp nào thì cấp dưới chỉ hiện thuộc cấp đã chọn.
 *
 * Bảng kết quả hiển thị theo mức NHỎ NHẤT đang lọc:
 * - Không lọc gì              → tất cả các **lớp**.
 * - Chọn Khoa / Ngành / Khóa   → tất cả các **lớp** trong phạm vi đó.
 * - Chọn Lớp                  → tất cả các **sinh viên** trong lớp đó.
 *
 * Màn hình: biểu đồ cột BÊN CẠNH bảng dữ liệu + nút tải xuống (Excel / PDF)
 * cho đúng danh sách đang xem.
 *
 * Phạm vi dữ liệu được giới hạn theo quyền của người dùng (`ReportScopeResolver`).
*/
class ReportController extends Controller
{
    public function __construct(
        protected ReportService $reports,
        protected ReportScopeResolver $scope,
        protected TabReportExportService $tabExports,
        protected ReportFilterOptionsService $options,
    ) {}

    public function index(Request $request): View
    {
        $organization = $this->organization($request);
        $user = $request->user();

        $request->validate(ReportFilter::validationRules(), [], ReportFilter::validationAttributes());

        $filter = ReportFilter::fromRequest($request);
        $filter = $this->scope->apply($user, $organization, $filter);

        $groupBy = $this->resolveGroupBy($filter);

        $rows = $this->tabExports->rows($groupBy, $organization, $filter);

        return view('reports.index', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'groupBy' => $groupBy,
            'groupByOptions' => $this->groupByOptions(),
            'filter' => $filter,
            'rows' => $rows,
            'overview' => $this->reports->overview($organization, $filter),
            'filterFaculties' => $this->options->faculties($organization),
            'filterMajors' => $this->options->majors($organization, $filter->departmentId),
            'filterClasses' => $this->options->classes(
                $organization,
                $filter->departmentId,
                $filter->majorId,
                $filter->courseProgramId,
            ),
            'filterCourses' => $this->options->courses(
                $organization,
                $filter->departmentId,
                $filter->majorId,
                $filter->classId,
            ),
            'filterPrograms' => $this->options->coursePrograms($organization),
        ]);
    }

    /**
     * Tải xuống danh sách đang hiển thị (Excel hoặc PDF).
    */
    public function download(Request $request)
    {
        $organization = $this->organization($request);

        $request->validate(
            ReportFilter::validationRules() + ['format' => ['required', 'in:excel,pdf']],
            [],
            ReportFilter::validationAttributes() + ['format' => 'định dạng'],
        );

        $format = (string) $request->input('format');

        $filter = ReportFilter::fromRequest($request);
        $filter = $this->scope->apply($request->user(), $organization, $filter);

        $groupBy = $this->resolveGroupBy($filter);

        $rows = $this->tabExports->rows($groupBy, $organization, $filter);

        $result = $format === 'pdf'
            ? $this->tabExports->generatePdf($groupBy, $organization, $filter, $rows)
            : $this->tabExports->generateExcel($groupBy, $organization, $filter, $rows);

        $contentType = $format === 'pdf'
            ? 'application/pdf'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return response()->download($result['path'], $result['filename'], [
            'Content-Type' => $contentType,
        ]);
    }

    /**
     * Mức nhỏ nhất đang lọc → quyết định bảng hiển thị lớp hay sinh viên.
     *
     * @return string `class` | `member`
    */
    protected function resolveGroupBy(ReportFilter $filter): string
    {
        // Đã chọn lớp → hiện sinh viên trong lớp.
        if ($filter->classId !== null) {
            return 'member';
        }

        return 'class';
    }

    /**
     * Danh sách tiêu chí thống kê (nhãn theo loại tổ chức).
     *
     * @return array<string, string>
    */
    protected function groupByOptions(): array
    {
        return [
            'class' => 'Theo lớp',
            'member' => 'Theo sinh viên',
        ];
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
