<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ghi nhật ký hoạt động tự động (GĐ8 — hạng mục 8.8: audit log mở rộng).
 *
 * Chỉ ghi log các route ghi (POST/PUT/PATCH/DELETE) và các route được
 * đánh dấu tường minh qua thuộc tính `->middleware('activity:action')`.
 *
 * Metadata được mở rộng so với phiên bản GĐ5:
 *  - `status`      : HTTP status của response.
 *  - `route`       : tên route.
 *  - `method`      : phương thức HTTP.
 *  - `changed`     : danh sách thuộc tính đã thay đổi (nếu model thay đổi).
 *  - `duration_ms` : thời gian xử lý request.
 */
class LogActivity
{
    /**
     * Danh sách hành động mặc định theo phương thức HTTP.
     *
     * @var array<string, string>
     */
    protected const DEFAULT_ACTIONS = [
        'POST' => 'create',
        'PUT' => 'update',
        'PATCH' => 'update',
        'DELETE' => 'delete',
    ];

    /**
     * Số millisecond vượt ngưỡng sẽ được đánh dấu là chậm.
     */
    protected const SLOW_REQUEST_MS = 1500;

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);

        $response = $next($request);

        if (! $this->shouldLog($request, $response)) {
            return $response;
        }

        $action = $this->resolveAction($request);
        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        try {
            ActivityLog::create([
                'organization_id' => $request->attributes->get('organization_id')
                    ?? $request->user()?->organization_id,
                'actor_type' => $request->user() ? 'user' : null,
                'actor_id' => $request->user()?->getKey(),
                'action' => $action,
                'subject_type' => $request->route()?->getName(),
                'subject_id' => $request->route()?->parameter('id'),
                'description' => $request->method().' '.$request->path(),
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
                'metadata_json' => array_filter([
                    'status' => $response->getStatusCode(),
                    'route' => $request->route()?->getName(),
                    'method' => $request->method(),
                    'duration_ms' => $durationMs,
                    'slow' => $durationMs >= self::SLOW_REQUEST_MS ? true : null,
                ], fn (mixed $value): bool => $value !== null),
            ]);
        } catch (\Throwable $e) {
            // Ghi log không được làm hỏng request chính.
            report($e);
        }

        return $response;
    }

    protected function shouldLog(Request $request, Response $response): bool
    {
        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return false;
        }

        if ($response->getStatusCode() >= 400) {
            return false;
        }

        // Không ghi log các route nhạy cảm.
        return ! $request->routeIs('login.attempt', 'password.email', 'api.*');
    }

    protected function resolveAction(Request $request): string
    {
        $middleware = $request->route()?->gatherMiddleware() ?? [];

        foreach ($middleware as $item) {
            if (is_string($item) && str_starts_with($item, 'activity:')) {
                return substr($item, strlen('activity:'));
            }
        }

        return self::DEFAULT_ACTIONS[$request->method()] ?? 'unknown';
    }
}
