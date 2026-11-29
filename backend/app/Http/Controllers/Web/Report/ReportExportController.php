<?php

namespace App\Http\Controllers\Web\Report;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateAttendanceExportJob;
use App\Models\ExportJob;
use App\Models\Organization;
use App\Services\Report\ExcelExportService;
use App\Services\Report\ReportScopeResolver;
use App\Support\ReportFilter;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Xuất báo cáo Excel (GĐ7 — hạng mục 7.4 & 7.5).
 *
 * Luồng:
 *  1. Người dùng chọn bộ lọc & bấm "Xuất Excel" -> tạo `export_jobs` (pending).
 *  2. Job `GenerateAttendanceExportJob` chạy nền, sinh file trên disk private.
 *  3. Người dùng nhận thông báo & tải file từ trang danh sách export.
 */
class ReportExportController extends Controller
{
    public function __construct(
        protected ReportScopeResolver $scope,
        protected ExcelExportService $exporter,
    ) {}

    /**
     * Trang quản lý các lần xuất báo cáo.
     *
     * Đã gộp vào tab "Xuất Excel" của trang Báo cáo — route cũ chỉ còn làm
     * redirect để link cũ không chết.
     */
    public function index(Request $request): RedirectResponse
    {
        return redirect()->route('reports.overview', ['tab' => 'exports']);
    }

    /**
     * Yêu cầu xuất báo cáo.
     */
    public function store(Request $request)
    {
        $organization = $this->organization($request);

        $request->validate(ReportFilter::validationRules(), [], ReportFilter::validationAttributes());

        $filter = ReportFilter::fromRequest($request);
        $filter = $this->scope->apply($request->user(), $organization, $filter);

        $job = ExportJob::query()->create([
            'organization_id' => $organization->getKey(),
            'user_id' => $request->user()->getKey(),
            'report_type' => (string) $request->input('report_type', 'attendance'),
            'status' => ExportJob::STATUS_PENDING,
            'filters_json' => $filter->toArray(),
        ]);

        GenerateAttendanceExportJob::dispatch($job);

        return redirect()
            ->route('reports.overview', ['tab' => 'exports'])
            ->with('status', 'Đã gửi yêu cầu xuất báo cáo. Bạn sẽ nhận thông báo khi file sẵn sàng.');
    }

    /**
     * Tải file đã xuất.
     */
    public function download(Request $request, ExportJob $exportJob): BinaryFileResponse|Response
    {
        $organization = $this->organization($request);

        abort_unless((int) $exportJob->organization_id === (int) $organization->getKey(), 404);
        abort_unless((int) $exportJob->user_id === (int) $request->user()->getKey(), 403);
        abort_unless($exportJob->isReady(), 404);

        $relativePath = (string) $exportJob->file_path;
        $absolutePath = ExcelExportService::absolutePath($organization, $relativePath);

        abort_unless(is_file($absolutePath), 404);

        $filename = basename($relativePath);

        return response()->download($absolutePath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Xoá một lần xuất (và file tương ứng).
     */
    public function destroy(Request $request, ExportJob $exportJob)
    {
        $organization = $this->organization($request);

        abort_unless((int) $exportJob->organization_id === (int) $organization->getKey(), 404);
        abort_unless((int) $exportJob->user_id === (int) $request->user()->getKey(), 403);

        if ($exportJob->file_path !== null) {
            Storage::disk('local')->delete((string) $exportJob->file_path);
        }

        $exportJob->delete();

        return redirect()
            ->route('reports.overview', ['tab' => 'exports'])
            ->with('status', 'Đã xoá lần xuất báo cáo.');
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
