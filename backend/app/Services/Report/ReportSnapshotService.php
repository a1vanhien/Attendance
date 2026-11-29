<?php

namespace App\Services\Report;

use App\Models\Organization;
use App\Models\ReportSnapshot;
use App\Support\ReportFilter;
use Illuminate\Support\Collection;

/**
 * Quản lý ảnh chụp số liệu báo cáo (GĐ7 — hạng mục 7.6).
 *
 * Snapshot cho phép:
 *  - Tính báo cáo một lần và đọc lại nhiều lần (giảm tải truy vấn nặng).
 *  - So sánh số liệu giữa 2 kỳ báo cáo.
 */
class ReportSnapshotService
{
    public function __construct(
        protected ReportService $reports,
    ) {}

    /**
     * Tạo snapshot mới từ bộ lọc hiện tại.
     *
     * @return array{snapshot: ReportSnapshot, data: array<string, mixed>}
     */
    public function capture(Organization $organization, ReportFilter $filter, string $reportType = 'attendance', ?string $name = null): array
    {
        $data = $this->buildData($organization, $filter, $reportType);

        $snapshot = ReportSnapshot::query()->create([
            'organization_id' => $organization->getKey(),
            'name' => $name ?? $this->defaultName($organization, $filter, $reportType),
            'report_type' => $reportType,
            'filters_json' => $filter->toArray(),
            'data_json' => $data,
            'generated_at' => now(),
        ]);

        return ['snapshot' => $snapshot, 'data' => $data];
    }

    /**
     * Dữ liệu của một snapshot.
     *
     * @return array<string, mixed>
     */
    public function data(ReportSnapshot $snapshot): array
    {
        return (array) ($snapshot->data_json ?? []);
    }

    /**
     * Snapshot mới nhất theo loại báo cáo.
     */
    public function latest(Organization $organization, string $reportType = 'attendance'): ?ReportSnapshot
    {
        return ReportSnapshot::query()
            ->latestOfType($reportType)
            ->first();
    }

    /**
     * Danh sách snapshot của tổ chức.
     *
     * @return Collection<int, ReportSnapshot>
     */
    public function list(Organization $organization, string $reportType = 'attendance', int $limit = 20): Collection
    {
        return ReportSnapshot::query()
            ->where('report_type', $reportType)
            ->orderByDesc('generated_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Xoá snapshot.
     */
    public function delete(ReportSnapshot $snapshot): void
    {
        $snapshot->delete();
    }

    /**
     * So sánh hai snapshot (cùng loại báo cáo) để tính chênh lệch.
     *
     * @return array<string, array{current: float, previous: float, delta: float, delta_percent: float|null}>
     */
    public function compare(ReportSnapshot $current, ReportSnapshot $previous): array
    {
        $currentData = $this->data($current);
        $previousData = $this->data($previous);

        $keys = ['total_sessions', 'total_records', 'present', 'late', 'absent', 'attendance_rate'];

        $result = [];

        foreach ($keys as $key) {
            $now = (float) ($currentData['overview'][$key] ?? 0);
            $before = (float) ($previousData['overview'][$key] ?? 0);

            $delta = round($now - $before, 2);

            $result[$key] = [
                'current' => $now,
                'previous' => $before,
                'delta' => $delta,
                'delta_percent' => $before != 0.0 ? round(($delta / abs($before)) * 100, 1) : null,
            ];
        }

        return $result;
    }

    /**
     * Dữ liệu đầy đủ của một loại báo cáo.
     *
     * @return array<string, mixed>
     */
    protected function buildData(Organization $organization, ReportFilter $filter, string $reportType): array
    {
        $data = [
            'overview' => $this->reports->overview($organization, $filter),
            'status_breakdown' => $this->reports->statusBreakdown($organization, $filter),
            'method_breakdown' => $this->reports->methodBreakdown($organization, $filter),
            'ai_metrics' => $this->reports->aiMetrics($organization, $filter),
            'generated_at' => now()->toIso8601String(),
        ];

        if ($reportType === 'attendance') {
            $data['series'] = $this->reports->dailySeries($organization, $filter);
            $data['departments'] = $this->reports->byDepartment($organization, $filter);
            $data['classes'] = $this->reports->byClass($organization, $filter);
            $data['courses'] = $this->reports->byTeachingCourse($organization, $filter);
            $data['teachers'] = $this->reports->byTeacher($organization, $filter);
        }

        return $data;
    }

    /**
     * Tên mặc định của snapshot.
     */
    protected function defaultName(Organization $organization, ReportFilter $filter, string $reportType): string
    {
        $from = $filter->from?->format('d/m/Y') ?? '—';
        $to = $filter->to?->format('d/m/Y') ?? '—';

        return sprintf(
            '%s (%s — %s)',
            ReportSnapshot::reportTypeLabel($reportType),
            $from,
            $to
        );
    }
}
