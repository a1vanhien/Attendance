<?php

namespace App\Services\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\OrganizationMember;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Thống kê cá nhân của thành viên cho cổng thành viên (GĐ6 — hạng mục 6.3).
 *
 * Cung cấp:
 *  - Tổng hợp trạng thái điểm danh theo khoảng thời gian.
 *  - Chuỗi dữ liệu theo ngày để vẽ biểu đồ (Chart.js).
 *  - Tỷ lệ chuyên cần / muộn / vắng mặt.
 */
class MemberAttendanceStatsService
{
    /**
     * Thống kê tổng quan theo khoảng thời gian.
     *
     * @return array{total: int, present: int, late: int, absent: int, excused: int, pending: int, attendance_rate: float}
     */
    public function summary(OrganizationMember $member, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $counts = $this->baseQuery($member, $from, $to)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $present = (int) ($counts['present'] ?? 0);
        $late = (int) ($counts['late'] ?? 0);
        $absent = (int) ($counts['absent'] ?? 0);
        $excused = (int) ($counts['excused'] ?? 0);
        $pending = (int) ($counts['pending'] ?? 0);
        $total = (int) $counts->sum();

        // Tỷ lệ chuyên cần tính trên tổng phiên đã có kết luận
        // (không tính các bản ghi chưa điểm danh).
        $concluded = $present + $late + $absent;

        return [
            'total' => $total,
            'present' => $present,
            'late' => $late,
            'absent' => $absent,
            'excused' => $excused,
            'pending' => $pending,
            'attendance_rate' => $concluded > 0
                ? round((($present + $late) / $concluded) * 100, 1)
                : 0.0,
        ];
    }

    /**
     * Chuỗi dữ liệu theo ngày — dùng vẽ biểu đồ cột.
     *
     * @return array{labels: array<int, string>, present: array<int, int>, late: array<int, int>, absent: array<int, int>}
     */
    public function dailySeries(OrganizationMember $member, int $days = 14): array
    {
        $days = max(1, min(90, $days));

        $from = now()->subDays($days - 1)->startOfDay();

        $rows = $this->baseQuery($member, $from, null)
            ->get(['status', 'checked_in_at'])
            ->groupBy(fn (AttendanceRecord $record): string => ($record->checked_in_at ?? $record->created_at)?->toDateString() ?? 'unknown');

        $labels = [];
        $present = [];
        $late = [];
        $absent = [];

        for ($offset = 0; $offset < $days; $offset++) {
            $date = $from->copy()->addDays($offset);
            $key = $date->toDateString();

            $dayRows = $rows->get($key, collect());

            $labels[] = $date->format('d/m');
            $present[] = $dayRows->where('status', 'present')->count();
            $late[] = $dayRows->where('status', 'late')->count();
            $absent[] = $dayRows->where('status', 'absent')->count();
        }

        return [
            'labels' => $labels,
            'present' => $present,
            'late' => $late,
            'absent' => $absent,
        ];
    }

    /**
     * Tỷ lệ theo phương thức điểm danh — dùng vẽ biểu đồ tròn.
     *
     * @return array{labels: array<int, string>, data: array<int, int>}
     */
    public function methodBreakdown(OrganizationMember $member, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $counts = $this->baseQuery($member, $from, $to)
            ->whereNotNull('method')
            ->selectRaw('method, COUNT(*) as total')
            ->groupBy('method')
            ->pluck('total', 'method');

        $labels = [];
        $data = [];

        foreach (['qr' => 'QR', 'face' => 'Khuôn mặt', 'gps' => 'GPS', 'manual' => 'Thủ công'] as $method => $label) {
            $labels[] = $label;
            $data[] = (int) ($counts[$method] ?? 0);
        }

        return ['labels' => $labels, 'data' => $data];
    }

    /**
     * Chuỗi thời gian điểm danh gần nhất (dùng cho danh sách lịch sử).
     *
     * @return Collection<int, AttendanceRecord>
     */
    public function recentRecords(OrganizationMember $member, int $limit = 10): Collection
    {
        return AttendanceRecord::query()
            ->with('session')
            ->where('member_id', $member->getKey())
            ->orderByDesc('checked_in_at')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Số phiên đã diễn ra của thành viên.
     */
    public function sessionCount(OrganizationMember $member): int
    {
        return AttendanceSession::query()
            ->where('organization_id', $member->organization_id)
            ->whereHas('records', fn ($query) => $query->where('member_id', $member->getKey()))
            ->count();
    }

    /**
     * Truy vấn gốc, đã giới hạn theo thành viên và khoảng thời gian.
     */
    protected function baseQuery(OrganizationMember $member, ?Carbon $from, ?Carbon $to)
    {
        $query = AttendanceRecord::query()
            ->where('organization_id', $member->organization_id)
            ->where('member_id', $member->getKey());

        if ($from !== null) {
            $query->where(function ($inner) use ($from): void {
                $inner->where('checked_in_at', '>=', $from)
                    ->orWhere(function ($fallback) use ($from): void {
                        $fallback->whereNull('checked_in_at')
                            ->where('created_at', '>=', $from);
                    });
            });
        }

        if ($to !== null) {
            $query->where(function ($inner) use ($to): void {
                $inner->where('checked_in_at', '<=', $to)
                    ->orWhere(function ($fallback) use ($to): void {
                        $fallback->whereNull('checked_in_at')
                            ->where('created_at', '<=', $to);
                    });
            });
        }

        return $query;
    }
}
