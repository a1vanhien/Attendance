<?php

namespace App\Http\Controllers;

use App\Services\Operations\HealthCheckService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * GĐ9 — hạng mục 9.8: endpoint kiểm tra sức khoẻ hệ thống.
 *
 *  - `/livez`  — liveness probe (không gọi dependency).
 *  - `/readyz` — readiness probe (DB + cache).
 *  - `/healthz` — kiểm tra đầy đủ (DB, cache, queue, disk, AI service).
 *  - `/metrics` — chỉ số vận hành dạng JSON.
 *
 * Tất cả endpoint đều KHÔNG yêu cầu đăng nhập (để load balancer / orchestrator
 * gọi được) nhưng chỉ trả về thông tin không nhạy cảm.
 */
class HealthController extends Controller
{
    public function __construct(
        protected HealthCheckService $health,
    ) {}

    /**
     * Liveness probe — tiến trình còn sống hay không.
     */
    public function live(): JsonResponse
    {
        return response()->json($this->health->live());
    }

    /**
     * Readiness probe — đã sẵn sàng nhận traffic chưa.
     */
    public function ready(): JsonResponse
    {
        $result = $this->health->ready();

        return response()->json($result, $this->httpStatus($result['status']));
    }

    /**
     * Health check đầy đủ.
     */
    public function health(): JsonResponse
    {
        $result = $this->health->health();

        return response()->json($result, $this->httpStatus($result['status']));
    }

    /**
     * Chỉ số vận hành.
     */
    public function metrics(Request $request): Response
    {
        $result = [
            'metrics' => $this->health->metrics(),
            'timestamp' => now()->toIso8601String(),
        ];

        // Cho phép xuất dạng Prometheus nếu client yêu cầu.
        if ($request->header('Accept') === 'text/plain') {
            return response($this->toPrometheus($result['metrics']), 200, [
                'Content-Type' => 'text/plain; version=0.0.4',
            ]);
        }

        return response()->json($result);
    }

    /**
     * Ánh xạ trạng thái sang HTTP code.
     */
    protected function httpStatus(string $status): int
    {
        return match ($status) {
            HealthCheckService::STATUS_OK => 200,
            HealthCheckService::STATUS_DEGRADED => 200,
            default => 503,
        };
    }

    /**
     * Chuyển metrics sang định dạng Prometheus text.
     *
     * @param  array<string, mixed>  $metrics
     */
    protected function toPrometheus(array $metrics): string
    {
        $lines = [];

        $flatten = function (array $data, string $prefix) use (&$flatten, &$lines): void {
            foreach ($data as $key => $value) {
                $name = $prefix.'_'.$key;

                if (is_array($value)) {
                    $flatten($value, $name);

                    continue;
                }

                if (is_numeric($value)) {
                    $lines[] = $name.' '.$value;
                }
            }
        };

        $flatten($metrics, 'sap');

        return implode("\n", $lines)."\n";
    }
}
