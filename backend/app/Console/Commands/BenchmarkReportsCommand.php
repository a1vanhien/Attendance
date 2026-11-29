<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Report\ReportService;
use App\Support\ReportFilter;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * GĐ9 — hạng mục 9.2: đo hiệu năng truy vấn báo cáo trên dữ liệu quy mô lớn.
 *
 * Chạy:
 *   php artisan attendance:benchmark --organization=dai-hoc-bach-khoa
 *   php artisan attendance:benchmark --iterations=20 --days=90
 *
 * Kết quả in ra: p50 / p90 / p95 / p99 của từng phương thức tổng hợp,
 * kèm số lượng bản ghi thực tế để đối chiếu với SLO.
 */
class BenchmarkReportsCommand extends Command
{
    protected $signature = 'attendance:benchmark
        {--organization= : Slug tổ chức cần đo (mặc định: tổ chức đầu tiên)}
        {--iterations=10 : Số lần chạy mỗi phương thức}
        {--days=90 : Khoảng thời gian tính báo cáo (ngày)}
        {--json= : Ghi kết quả ra file JSON để đối chiếu CI}';

    protected $description = 'Đo p50/p90/p95/p99 của các truy vấn báo cáo (GĐ9-9.2)';

    /**
     * Ngưỡng SLO (ms) cho từng phương thức.
     */
    private const SLO = [
        'overview' => 1500,
        'daily_series' => 2500,
        'by_department' => 2000,
        'by_class' => 2000,
        'by_member' => 2500,
        'ai_metrics' => 1500,
        'records_export' => 3000,
    ];

    public function handle(): int
    {
        $organization = $this->resolveOrganization();

        if ($organization === null) {
            $this->error('Không tìm thấy tổ chức để đo. Chạy `php artisan db:seed --class=DemoDataSeeder` trước.');

            return self::FAILURE;
        }

        $iterations = max(1, (int) $this->option('iterations'));
        $days = max(1, (int) $this->option('days'));

        $filter = new ReportFilter(
            from: Carbon::now()->subDays($days)->startOfDay(),
            to: Carbon::now()->endOfDay(),
        );

        $service = app(ReportService::class);

        $this->info("=== GĐ9-9.2: Benchmark báo cáo — {$organization->name} ===");
        $this->line(sprintf(
            '  Khoảng thời gian: %d ngày | Số lần chạy: %d',
            $days,
            $iterations,
        ));
        $this->line('  '.$this->datasetSummary($organization));
        $this->newLine();

        $results = [];

        $scenarios = [
            'overview' => fn (): mixed => $service->overview($organization, $filter),
            'daily_series' => fn (): mixed => $service->dailySeries($organization, $filter, $days),
            'by_department' => fn (): mixed => $service->byDepartment($organization, $filter),
            'by_class' => fn (): mixed => $service->byClass($organization, $filter),
            'by_member' => fn (): mixed => $service->byMember($organization, $filter),
            'ai_metrics' => fn (): mixed => $service->aiMetrics($organization, $filter),
            'records_export' => fn (): mixed => $service->records($organization, $filter, 5000)->count(),
        ];

        $rows = [];

        foreach ($scenarios as $name => $scenario) {
            // Warm-up: bỏ qua lần chạy đầu (cold cache).
            $scenario();

            $durations = [];

            for ($i = 0; $i < $iterations; $i++) {
                $start = microtime(true);
                $scenario();
                $durations[] = (microtime(true) - $start) * 1000;
            }

            sort($durations);

            $p50 = $this->percentile($durations, 50);
            $p90 = $this->percentile($durations, 90);
            $p95 = $this->percentile($durations, 95);
            $p99 = $this->percentile($durations, 99);

            $slo = self::SLO[$name] ?? null;
            $passed = $slo === null || $p95 <= $slo;

            $results[$name] = [
                'p50' => round($p50, 1),
                'p90' => round($p90, 1),
                'p95' => round($p95, 1),
                'p99' => round($p99, 1),
                'max' => round(max($durations), 1),
                'slo_ms' => $slo,
                'passed' => $passed,
            ];

            $rows[] = sprintf(
                '  %-16s p50=%8.1f  p90=%8.1f  p95=%8.1f  p99=%8.1f  SLO=%-6s %s',
                $name,
                $p50,
                $p90,
                $p95,
                $p99,
                $slo === null ? '—' : $slo.'ms',
                $passed ? '✅' : '❌',
            );
        }

        foreach ($rows as $row) {
            $this->line($row);
        }

        $failed = array_filter($results, fn (array $r): bool => ! $r['passed']);

        $this->newLine();
        $this->info($failed === []
            ? '✅ Tất cả phương thức đều đạt SLO p95.'
            : '❌ '.count($failed).' phương thức KHÔNG đạt SLO: '.implode(', ', array_keys($failed)));

        $jsonPath = $this->option('json');
        if (is_string($jsonPath) && $jsonPath !== '') {
            file_put_contents($jsonPath, json_encode([
                'organization' => $organization->slug,
                'days' => $days,
                'iterations' => $iterations,
                'results' => $results,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $this->line("Đã ghi kết quả: {$jsonPath}");
        }

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Tìm tổ chức cần đo.
     */
    private function resolveOrganization(): ?Organization
    {
        $slug = $this->option('organization');

        if (is_string($slug) && $slug !== '') {
            return Organization::query()->where('slug', $slug)->first();
        }

        return Organization::query()
            ->where('status', Organization::STATUS_ACTIVE)
            ->orderBy('id')
            ->first();
    }

    /**
     * Tóm tắt quy mô dữ liệu.
     */
    private function datasetSummary(Organization $organization): string
    {
        $orgId = $organization->getKey();

        $sessions = DB::table('attendance_sessions')->where('organization_id', $orgId)->count();
        $records = DB::table('attendance_records')->where('organization_id', $orgId)->count();
        $members = OrganizationMember::query()->withoutGlobalScopes()->where('organization_id', $orgId)->count();

        return sprintf(
            'Dữ liệu: %d phiên | %s bản ghi điểm danh | %d thành viên',
            $sessions,
            number_format($records),
            $members,
        );
    }

    /**
     * Tính phân vị của mảng thời gian đã sắp xếp tăng dần.
     *
     * @param  array<int, float>  $sorted
     */
    private function percentile(array $sorted, float $percentile): float
    {
        $count = count($sorted);

        if ($count === 0) {
            return 0.0;
        }

        $index = (int) ceil(($percentile / 100) * $count) - 1;
        $index = max(0, min($count - 1, $index));

        return $sorted[$index];
    }
}
