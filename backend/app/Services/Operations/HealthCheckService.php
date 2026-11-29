<?php

namespace App\Services\Operations;

use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * GĐ9 — hạng mục 9.8: kiểm tra sức khoẻ hệ thống (health check).
 *
 * Cung cấp 3 mức probe chuẩn Kubernetes / load balancer:
 *  - `/livez`  — tiến trình còn sống (liveness). KHÔNG gọi dependency.
 *  - `/readyz` — sẵn sàng nhận traffic (readiness). Kiểm tra DB + cache.
 *  - `/healthz` — kiểm tra đầy đủ (DB, cache, AI service, disk, queue).
 *
 * Nguyên tắc: liveness KHÔNG được phụ thuộc dependency, nếu không sẽ khiến
 * orchestrator restart toàn bộ pod chỉ vì DB chậm.
 */
class HealthCheckService
{
    /**
     * Trạng thái tổng thể: ok | degraded | down.
     */
    public const STATUS_OK = 'ok';

    public const STATUS_DEGRADED = 'degraded';

    public const STATUS_DOWN = 'down';

    /**
     * Liveness — tiến trình còn sống.
     *
     * KHÔNG gọi bất kỳ dependency nào (DB, Redis, AI) vì liveness chỉ trả lời
     * "tiến trình còn chạy hay không".
     *
     * @return array<string, mixed>
     */
    public function live(): array
    {
        return [
            'status' => self::STATUS_OK,
            'checks' => [
                'app' => [
                    'status' => self::STATUS_OK,
                    'detail' => 'Laravel '.app()->version(),
                    'env' => app()->environment(),
                    'uptime_seconds' => (int) (microtime(true) - (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true))),
                ],
            ],
            'timestamp' => Carbon::now()->toIso8601String(),
        ];
    }

    /**
     * Readiness — sẵn sàng nhận traffic.
     *
     * Kiểm tra tối thiểu: kết nối DB + cache store. Đây là những thứ mà
     * mọi request đều cần.
     *
     * @return array<string, mixed>
     */
    public function ready(): array
    {
        $checks = [];

        $checks['database'] = $this->checkDatabase();
        $checks['cache'] = $this->checkCache();

        $status = $this->aggregateStatus($checks, ['database']);

        return [
            'status' => $status,
            'checks' => $checks,
            'timestamp' => Carbon::now()->toIso8601String(),
        ];
    }

    /**
     * Health check đầy đủ.
     *
     * @return array<string, mixed>
     */
    public function health(): array
    {
        $checks = [];

        $checks['database'] = $this->checkDatabase();
        $checks['cache'] = $this->checkCache();
        $checks['queue'] = $this->checkQueue();
        $checks['disk'] = $this->checkDisk();
        $checks['ai_service'] = $this->checkAiService();

        $status = $this->aggregateStatus($checks, ['database', 'cache']);

        return [
            'status' => $status,
            'checks' => $checks,
            'metrics' => $this->metrics(),
            'timestamp' => Carbon::now()->toIso8601String(),
        ];
    }

    /**
     * Chỉ số vận hành (GĐ9-9.6).
     *
     * @return array<string, mixed>
     */
    public function metrics(): array
    {
        try {
            $organizations = Organization::query()->count();
            $activeOrganizations = Organization::query()
                ->where('status', Organization::STATUS_ACTIVE)
                ->count();

            $records = DB::table('attendance_records')->count();
            $records24h = DB::table('attendance_records')
                ->where('created_at', '>=', Carbon::now()->subDay())
                ->count();

            $sessions = DB::table('attendance_sessions')
                ->where('status', 'open')
                ->count();

            $members = DB::table('organization_members')
                ->where('status', 'active')
                ->count();

            $pendingAdjustments = DB::table('adjustment_requests')
                ->where('status', 'pending')
                ->count();

            $failedLogins24h = DB::table('user_login_attempts')
                ->where('result', '!=', 'success')
                ->where('created_at', '>=', Carbon::now()->subDay())
                ->count();

            $actions24h = DB::table('activity_logs')
                ->where('created_at', '>=', Carbon::now()->subDay())
                ->count();

            return [
                'organizations' => [
                    'total' => $organizations,
                    'active' => $activeOrganizations,
                ],
                'members_active' => $members,
                'attendance_records' => [
                    'total' => $records,
                    'last_24h' => $records24h,
                ],
                'open_sessions' => $sessions,
                'pending_adjustments' => $pendingAdjustments,
                'security' => [
                    'failed_logins_24h' => $failedLogins24h,
                    'activity_log_entries_24h' => $actions24h,
                ],
            ];
        } catch (Throwable $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Kiểm tra kết nối cơ sở dữ liệu.
     *
     * @return array<string, mixed>
     */
    protected function checkDatabase(): array
    {
        $start = microtime(true);

        try {
            DB::select('select 1');

            return [
                'status' => self::STATUS_OK,
                'driver' => DB::connection()->getDriverName(),
                'latency_ms' => round((microtime(true) - $start) * 1000, 1),
            ];
        } catch (Throwable $e) {
            return [
                'status' => self::STATUS_DOWN,
                'detail' => $e->getMessage(),
                'latency_ms' => round((microtime(true) - $start) * 1000, 1),
            ];
        }
    }

    /**
     * Kiểm tra cache store.
     *
     * @return array<string, mixed>
     */
    protected function checkCache(): array
    {
        $start = microtime(true);

        try {
            $store = config('cache.default');
            $probe = 'health:probe:'.bin2hex(random_bytes(4));

            cache()->put($probe, '1', 10);

            if (! cache()->has($probe)) {
                throw new \RuntimeException('Cache store không trả lại giá trị vừa ghi.');
            }

            cache()->forget($probe);

            return [
                'status' => self::STATUS_OK,
                'store' => $store,
                'latency_ms' => round((microtime(true) - $start) * 1000, 1),
            ];
        } catch (Throwable $e) {
            return [
                'status' => self::STATUS_DEGRADED,
                'detail' => $e->getMessage(),
                'latency_ms' => round((microtime(true) - $start) * 1000, 1),
            ];
        }
    }

    /**
     * Kiểm tra hàng đợi (job đang chờ xử lý).
     *
     * @return array<string, mixed>
     */
    protected function checkQueue(): array
    {
        try {
            $connection = config('queue.default');
            $pending = 0;

            if ($connection === 'redis') {
                $pending = (int) Redis::llen('queues:default');
            } else {
                $pending = (int) DB::table('jobs')->count();
            }

            return [
                'status' => $pending > 1000 ? self::STATUS_DEGRADED : self::STATUS_OK,
                'connection' => $connection,
                'pending_jobs' => $pending,
            ];
        } catch (Throwable $e) {
            return [
                'status' => self::STATUS_DEGRADED,
                'detail' => $e->getMessage(),
            ];
        }
    }

    /**
     * Kiểm tra dung lượng đĩa.
     *
     * @return array<string, mixed>
     */
    protected function checkDisk(): array
    {
        try {
            $path = storage_path('app');
            $free = @disk_free_space($path);

            if ($free === false) {
                return ['status' => self::STATUS_OK, 'detail' => 'Không xác định được dung lượng.'];
            }

            $total = @disk_total_space($path);
            $usedPercent = $total > 0 ? round((($total - $free) / $total) * 100, 1) : 0.0;

            // Cảnh báo khi vượt 85%.
            $status = $usedPercent >= 95
                ? self::STATUS_DOWN
                : ($usedPercent >= 85 ? self::STATUS_DEGRADED : self::STATUS_OK);

            return [
                'status' => $status,
                'path' => $path,
                'used_percent' => $usedPercent,
                'free_bytes' => $free,
            ];
        } catch (Throwable $e) {
            return ['status' => self::STATUS_DEGRADED, 'detail' => $e->getMessage()];
        }
    }

    /**
     * Kiểm tra AI microservice (FastAPI).
     *
     * @return array<string, mixed>
     */
    protected function checkAiService(): array
    {
        $url = rtrim((string) config('services.ai.url', env('AI_SERVICE_URL', '')), '/').'/health';

        if ($url === '/health') {
            return [
                'status' => self::STATUS_OK,
                'detail' => 'AI service chưa được cấu hình (không bắt buộc).',
            ];
        }

        $start = microtime(true);

        try {
            $context = stream_context_create([
                'http' => [
                    'timeout' => 3,
                    'ignore_errors' => true,
                    'header' => "Accept: application/json\r\n",
                ],
            ]);

            $body = @file_get_contents($url, false, $context);
            $status = $http_response_header[0] ?? '';

            if ($body === false) {
                return [
                    'status' => self::STATUS_DEGRADED,
                    'detail' => 'Không kết nối được AI service.',
                    'latency_ms' => round((microtime(true) - $start) * 1000, 1),
                ];
            }

            $ok = str_contains($status, '200');

            return [
                'status' => $ok ? self::STATUS_OK : self::STATUS_DEGRADED,
                'url' => $url,
                'http_status' => $status,
                'latency_ms' => round((microtime(true) - $start) * 1000, 1),
            ];
        } catch (Throwable $e) {
            return [
                'status' => self::STATUS_DEGRADED,
                'detail' => $e->getMessage(),
                'latency_ms' => round((microtime(true) - $start) * 1000, 1),
            ];
        }
    }

    /**
     * Tổng hợp trạng thái.
     *
     * @param  array<string, array<string, mixed>>  $checks
     * @param  array<int, string>  $critical  các check bắt buộc phải ok
     */
    protected function aggregateStatus(array $checks, array $critical): string
    {
        foreach ($critical as $name) {
            if (($checks[$name]['status'] ?? null) === self::STATUS_DOWN) {
                return self::STATUS_DOWN;
            }
        }

        foreach ($checks as $check) {
            if (($check['status'] ?? null) === self::STATUS_DOWN) {
                return self::STATUS_DEGRADED;
            }

            if (($check['status'] ?? null) === self::STATUS_DEGRADED) {
                return self::STATUS_DEGRADED;
            }
        }

        return self::STATUS_OK;
    }
}
