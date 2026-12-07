<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Subscription;
use App\Services\Operations\HealthCheckService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * GĐ9 — hạng mục 9.6: bảng điều khiển vận hành (Operational Dashboard).
 *
 * Dành cho Super Admin: theo dõi tình trạng hệ thống, tổ chức, doanh thu,
 * sức khoẻ dịch vụ và cảnh báo sớm (tổ chức sắp hết hạn, hạn mức sắp đầy).
*/
class OperationsDashboardController extends Controller
{
    public function __construct(
        protected HealthCheckService $health,
    ) {}

    public function index(): View
    {
        $metrics = $this->health->metrics();
        $healthStatus = $this->health->health();

        $now = Carbon::now();

        // Tổ chức sắp hết hạn trong 30 ngày.
        $expiringSoon = Subscription::query()
            ->with('organization', 'plan')
            ->where('status', 'active')
            ->whereNotNull('ends_at')
            ->where('ends_at', '>=', $now)
            ->where('ends_at', '<=', $now->copy()->addDays(30))
            ->orderBy('ends_at')
            ->limit(10)
            ->get();

        // Tổ chức đã quá hạn.
        $expired = Subscription::query()
            ->with('organization', 'plan')
            ->where('status', 'active')
            ->whereNotNull('ends_at')
            ->where('ends_at', '<', $now)
            ->orderBy('ends_at')
            ->limit(10)
            ->get();

        // Hạn mức sắp đầy (>= 80%).
        $nearQuota = Subscription::query()
            ->with('organization', 'plan')
            ->where('status', 'active')
            ->get()
            ->filter(function (Subscription $subscription) use ($now): bool {
                if ($subscription->ends_at === null || $subscription->ends_at->lt($now)) {
                    return false;
                }

                $plan = $subscription->plan;

                if ($plan === null || $plan->max_members === null) {
                    return false;
                }

                $used = (int) DB::table('organization_members')
                    ->where('organization_id', $subscription->organization_id)
                    ->count();

                return $used >= (int) ($plan->max_members * 0.8);
            })
            ->take(10)
            ->values();

        // Tổ chức theo trạng thái.
        $byStatus = Organization::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        // Doanh thu 12 tháng gần nhất.
        //
        // GĐ9 (C-03): `invoices.paid_at` và `invoices.total` đã bị xoá (là
        // cột trùng/derived — nguồn sự thật là `payments`). Vì vậy doanh thu
        // được tính từ `payments` (đã `succeeded`).
        $revenueSeries = DB::table('payments')
            ->where('status', 'succeeded')
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $now->copy()->subMonths(12)->startOfMonth())
            ->selectRaw("DATE_FORMAT(paid_at, '%Y-%m') as period, SUM(amount) as total")
            ->groupBy('period')
            ->orderBy('period')
            ->pluck('total', 'period')
            ->all();

        // Bản ghi điểm danh 14 ngày gần nhất.
        $attendanceSeries = DB::table('attendance_records')
            ->where('created_at', '>=', $now->copy()->subDays(13)->startOfDay())
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day')
            ->all();

        return view('platform.operations.index', [
            'metrics' => $metrics,
            'health' => $healthStatus,
            'byStatus' => $byStatus,
            'expiringSoon' => $expiringSoon,
            'expired' => $expired,
            'nearQuota' => $nearQuota,
            'revenueSeries' => $revenueSeries,
            'attendanceSeries' => $attendanceSeries,
        ]);
    }
}
