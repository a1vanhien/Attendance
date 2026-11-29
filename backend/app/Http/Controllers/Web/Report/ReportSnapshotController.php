<?php

namespace App\Http\Controllers\Web\Report;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\ReportSnapshot;
use App\Services\Report\ReportScopeResolver;
use App\Services\Report\ReportSnapshotService;
use App\Support\ReportFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Quản lý ảnh chụp số liệu báo cáo (GĐ7 — hạng mục 7.6).
 *
 * Snapshot giúp tính báo cáo nặng một lần rồi đọc lại nhiều lần, tránh
 * truy vấn lặp lại trên tập dữ liệu lớn.
 */
class ReportSnapshotController extends Controller
{
    public function __construct(
        protected ReportSnapshotService $snapshots,
        protected ReportScopeResolver $scope,
    ) {}

    /**
     * Danh sách snapshot của tổ chức.
     *
     * Đã gộp vào tab "Ảnh chụp" của trang Báo cáo — route cũ chỉ còn làm
     * redirect để link cũ không chết.
     */
    public function index(Request $request): RedirectResponse
    {
        return redirect()->route('reports.overview', ['tab' => 'snapshots']);
    }

    /**
     * Tạo snapshot mới từ bộ lọc.
     */
    public function store(Request $request)
    {
        $organization = $this->organization($request);

        $request->validate(ReportFilter::validationRules(), [], ReportFilter::validationAttributes());

        $filter = ReportFilter::fromRequest($request);
        $filter = $this->scope->apply($request->user(), $organization, $filter);

        $result = $this->snapshots->capture(
            $organization,
            $filter,
            (string) $request->input('report_type', 'attendance'),
            $request->filled('name') ? (string) $request->input('name') : null
        );

        return redirect()
            ->route('reports.overview', ['tab' => 'snapshots'])
            ->with('status', 'Đã lưu ảnh chụp báo cáo: '.$result['snapshot']->name);
    }

    /**
     * Xem dữ liệu của một snapshot.
     */
    public function show(Request $request, ReportSnapshot $snapshot): View
    {
        $organization = $this->organization($request);

        abort_unless((int) $snapshot->organization_id === (int) $organization->getKey(), 404);

        $previous = ReportSnapshot::query()
            ->where('report_type', $snapshot->report_type)
            ->where('id', '<', $snapshot->getKey())
            ->orderByDesc('id')
            ->first();

        return view('reports.snapshots.show', [
            'organization' => $organization,
            'snapshot' => $snapshot,
            'data' => $this->snapshots->data($snapshot),
            'comparison' => $previous !== null ? $this->snapshots->compare($snapshot, $previous) : [],
            'previous' => $previous,
        ]);
    }

    /**
     * Xoá snapshot.
     */
    public function destroy(Request $request, ReportSnapshot $snapshot)
    {
        $organization = $this->organization($request);

        abort_unless((int) $snapshot->organization_id === (int) $organization->getKey(), 404);

        $this->snapshots->delete($snapshot);

        return redirect()
            ->route('reports.overview', ['tab' => 'snapshots'])
            ->with('status', 'Đã xoá ảnh chụp báo cáo.');
    }

    /**
     * Tải snapshot dưới dạng JSON (để tích hợp BI hoặc lưu trữ lâu dài).
     */
    public function download(Request $request, ReportSnapshot $snapshot): JsonResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $snapshot->organization_id === (int) $organization->getKey(), 404);

        return response()->json([
            'success' => true,
            'data' => [
                'snapshot' => [
                    'id' => $snapshot->getKey(),
                    'name' => $snapshot->name,
                    'report_type' => $snapshot->report_type,
                    'filters' => $snapshot->filters_json,
                    'generated_at' => $snapshot->generated_at?->toIso8601String(),
                ],
                'result' => $this->snapshots->data($snapshot),
            ],
        ]);
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
