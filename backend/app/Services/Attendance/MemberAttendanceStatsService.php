<?php

namespace App\Services\Attendance;

use App\Models\AdjustmentRequest;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\OrganizationMember;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Thống kê cá nhân của thành viên cho cổng thành viên (GĐ6 — hạng mục 6.3).
 *
 * Cung cấp:
 * - Tổng hợp trạng thái điểm danh theo khoảng thời gian.
 * - Chuỗi dữ liệu theo ngày để vẽ biểu đồ (Chart.js).
 * - Tỷ lệ đúng giờ / muộn / vắng mặt (có phép + không phép).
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

        return $this->composeSummary($counts);
    }

    /**
     * Thống kê tổng quan theo NGÀY CỦA PHIÊN (không theo ngày điểm danh).
     *
     * Dùng cho trang "Lịch sử điểm danh" để thống kê KHỚP với lịch tháng
     * đang xem. Nếu lọc theo `checked_in_at` / `created_at` thì số liệu sẽ
     * lệch với lịch: một bản ghi điểm danh ngày 10/10 nhưng được tạo
     * ngày 03/12 sẽ rơi vào tháng 12 — trong khi lịch vẫn xếp ở tháng 10.
     *
     * @return array{total: int, present: int, late: int, absent: int, excused: int, pending: int, attendance_rate: float}
    */
    public function summaryBySessionDate(OrganizationMember $member, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $counts = $this->sessionDateQuery($member, $from, $to)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return $this->composeSummary($counts);
    }

    /**
     * Gom các số đếm theo trạng thái thành mảng thống kê + tỷ lệ có mặt.
     *
     * - `present` → Đúng giờ
     * - `late`    → Đi muộn
     * - `absent`  → Vắng không phép (chi tiết riêng)
     * - `excused` → Vắng có phép (chi tiết riêng)
     *
     * `absent` (tổng vắng) = vắng KHÔNG phép + vắng CÓ phép.
     *
     * @param  \Illuminate\Support\Collection<string, int>  $counts
     * @return array{total: int, present: int, late: int, absent: int, absent_without_permission: int, excused: int, pending: int, attendance_rate: float}
    */
    protected function composeSummary($counts): array
    {
        $present = (int) ($counts['present'] ?? 0);
        $late = (int) ($counts['late'] ?? 0);
        $absentWithoutPermission = (int) ($counts['absent'] ?? 0);
        $excused = (int) ($counts['excused'] ?? 0);
        $pending = (int) ($counts['pending'] ?? 0);
        $total = (int) $counts->sum();

        // "Vắng mặt" = không phép + có phép.
        $absent = $absentWithoutPermission + $excused;

        // Tỷ lệ có mặt tính trên tổng phiên đã có kết luận
        // (không tính các bản ghi chưa điểm danh).
        $concluded = $present + $late + $absent;

        return [
            'total' => $total,
            'present' => $present,
            'late' => $late,
            'absent' => $absent,
            'absent_without_permission' => $absentWithoutPermission,
            'excused' => $excused,
            'pending' => $pending,
            'attendance_rate' => $concluded > 0
                ? round((($present + $late) / $concluded)   * 100, 1)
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
     * Lịch điểm danh theo tháng — mỗi ô là 1 ngày, tô màu theo trạng thái.
     *
     * Mỗi ngày có thể có NHIỀU phiên điểm danh → mỗi phiên là 1 dòng nhỏ
     * trong ô, hiển thị đầy đủ thông tin:
     * - `present`  → "Đúng giờ" (+ "GV điểm danh" nếu giảng viên đánh dấu).
     * - `late`     → "Muộn N phút".
     * - `absent`   → "Vắng không phép".
     * - `excused`  → "Vắng có phép" (+ lý do nếu có).
     * - `pending`  → "Chưa điểm danh" (chỉ khi phiên ĐANG MỞ, bấm được).
     *
     * Màu nền ô = trạng thái "nặng" nhất trong ngày (vắng mặt > chưa điểm danh >
     * đi muộn > vắng có phép > đúng giờ).
     *
     * @return array{
     * month: string,
     * month_label: string,
     * prev_month: string,
     * next_month: string,
     * first_weekday: int,
     * days_in_month: int,
     * cells: array<int, array{
     * date: string|null,
     * day: int|null,
     * in_month: bool,
     * is_today: bool,
     * is_future: bool,
     * has_record: bool,
     * status: string|null,
     * count: int,
     * sessions: array<int, array{
     * title: string,
     * status: string,
     * label: string,
     * note: string|null,
     * source: string|null,
     * source_label: string,
     * late_minutes: int|null,
     * time: string|null,
     * session_id: int,
     * session_status: string,
     * is_open: bool,
     * checkin_url: string|null,
     * }>
     * }>
     * }
    */
    public function calendar(OrganizationMember $member, ?Carbon $month = null): array
    {
        $month = ($month ?? now())->copy()->startOfMonth();
        $monthLabel = 'Tháng '.$month->month.' năm '.$month->year;

        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();

        // Lấy bản ghi theo NGÀY CỦA PHIÊN (không phải ngày điểm danh) để các
        // bản ghi `pending` (chưa điểm danh) cũng xếp đúng vào ngày diễn ra.
        $records = $this->sessionDateQuery($member, $from, $to)
            ->with('session')
            ->get(['id', 'status', 'method', 'checked_in_at', 'created_at', 'session_id', 'note', 'source']);

        // Các bản ghi đã có yêu cầu điều chỉnh → không cho gửi thêm.
        $pendingRequestIds = AdjustmentRequest::query()
            ->where('member_id', $member->getKey())
            ->where('status', AdjustmentRequest::STATUS_PENDING)
            ->pluck('record_id')
            ->all();

        // Gom bản ghi theo ngày của phiên.
        $byDate = [];

        foreach ($records as $record) {
            $date = $record->session?->session_date?->toDateString();

            if ($date === null) {
                continue;
            }

            $byDate[$date][] = $record;
        }

        // Thứ tự ưu tiên trạng thái (số lớn = nghiêm trọng hơn).
        $priority = [
            'absent' => 5,
            'pending' => 4,
            'late' => 3,
            'excused' => 2,
            'present' => 1,
        ];

        $labels = [
            'present' => 'Đúng giờ',
            'late' => 'Đi muộn',
            'absent' => 'Vắng không phép',
            'excused' => 'Vắng có phép',
            'pending' => 'Chưa điểm danh',
        ];

        $methods = [
            'qr' => 'QR',
            'face' => 'Khuôn mặt',
            'gps' => 'GPS',
            'manual' => 'Thủ công',
        ];

        // Ô trống đầu tháng.
        //
        // `dayOfWeekIso` trả về 1 = Thứ Hai … 7 = Chủ Nhật. Lịch hiển thị
        // cột đầu tiên là THỨ HAI, nên ngày 1 của tháng rơi vào cột
        // `dayOfWeekIso - 1` → số ô trống phải bằng `dayOfWeekIso - 1`.
        //
        // (Trước đây dùng luôn `dayOfWeekIso` → thêm dư 1 ô trống, làm lệch
        // toàn bộ lịch sang phải: 01/12/2026 là Thứ Ba nhưng lại nằm ở cột T4.)
        $firstWeekday = $from->dayOfWeekIso - 1;

        $cells = [];

        for ($i = 0; $i < $firstWeekday; $i++) {
            $cells[] = [
                'date' => null,
                'day' => null,
                'in_month' => false,
                'is_today' => false,
                'is_future' => false,
                'has_record' => false,
                'status' => null,
                'count' => 0,
                'breakdown' => [],
                'sessions' => [],
            ];
        }

        for ($day = 1; $day <= $from->daysInMonth; $day++) {
            $date = $from->copy()->addDays($day - 1);
            $key = $date->toDateString();
            $dayRecords = $byDate[$key] ?? [];

            // "Chưa điểm danh" CHỈ hiển thị khi phiên ĐANG DIỄN RA.
            // Phiên đã kết thúc thì bản ghi đã được đánh dấu vắng mặt.
            $visible = [];

            foreach ($dayRecords as $record) {
                $isOpen = ($record->session?->status ?? 'closed') === 'open';

                if ($record->status === 'pending' && ! $isOpen) {
                    continue;
                }

                $visible[] = $record;
            }

            // Trạng thái của ngày = trạng thái nghiêm trọng nhất.
            $status = null;

            foreach ($visible as $record) {
                if ($status === null || ($priority[$record->status] ?? 0) > ($priority[$status] ?? 0)) {
                    $status = $record->status;
                }
            }

            $sessions = [];

            foreach ($visible as $record) {
                $session = $record->session;
                $sessionStatus = (string) ($session?->status ?? 'closed');
                $isOpen = $sessionStatus === 'open';

                // Số phút đi muộn = số phút sau giờ bắt đầu phiên.
                $lateMinutes = null;

                if ($record->status === 'late' && $record->checked_in_at !== null && $session?->start_time !== null) {
                    $lateMinutes = max(0, (int) round(
                        $record->checked_in_at->copy()->startOfMinute()
                            ->diffInMinutes($session->start_time->copy()->startOfMinute(), false)
                    ));
                }

                // Ghi chú = lý do (vắng có phép / vắng mặt do giảng viên ghi).
                $note = $record->note !== null && trim($record->note) !== '' ? trim($record->note) : null;

                $sessions[] = [
                    'record_id' => (int) $record->getKey(),
                    'title' => $session?->title ?? '—',
                    'status' => $record->status,
                    'label' => $labels[$record->status] ?? '—',
                    'note' => $note,
                    'source' => $record->source,
                    'source_label' => $record->source === 'instructor' ? 'GV điểm danh' : '',
                    'late_minutes' => $lateMinutes,
                    'time' => $record->checked_in_at?->format('H:i'),
                    'method' => $methods[$record->method] ?? '—',
                    'session_id' => (int) ($session?->getKey() ?? 0),
                    'session_status' => $sessionStatus,
                    'is_open' => $isOpen,
                    // Chỉ phiên ĐANG MỞ mới cho điểm danh được.
                    'checkin_url' => ($isOpen && $session !== null)
                        ? route('organization.attendance.member.checkin.session', $session)
                        : null,
                    // Đã có yêu cầu điều chỉnh đang chờ → không gửi thêm.
                    'has_pending_request' => in_array((int) $record->getKey(), $pendingRequestIds, true),
                ];
            }

            // Thống kê cơ cấu trạng thái TRONG NGÀY (để vẽ vòng tròn nhỏ).
            $breakdown = [
                'present' => 0,
                'late' => 0,
                'absent' => 0,
                'excused' => 0,
                'pending' => 0,
            ];

            foreach ($visible as $record) {
                if (isset($breakdown[$record->status])) {
                    $breakdown[$record->status]++;
                }
            }

            $cells[] = [
                'date' => $key,
                'day' => $day,
                'in_month' => true,
                'is_today' => $date->isToday(),
                'is_future' => $date->isFuture(),
                'has_record' => $visible !== [],
                'status' => $status,
                'count' => count($visible),
                'breakdown' => $breakdown,
                'sessions' => $sessions,
            ];
        }

        return [
            'month' => $from->toDateString(),
            'month_label' => $monthLabel,
            'prev_month' => $from->copy()->subMonth()->toDateString(),
            'next_month' => $from->copy()->addMonth()->toDateString(),
            'first_weekday' => $firstWeekday,
            'days_in_month' => $from->daysInMonth,
            'cells' => $cells,
        ];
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

    /**
     * Truy vấn lọc theo NGÀY CỦA PHIÊN (`attendance_sessions.session_date`).
     *
     * Dùng cho lịch tháng + thống kê đi kèm, để hai nguồn luôn khớp nhau.
    */
    protected function sessionDateQuery(OrganizationMember $member, ?Carbon $from, ?Carbon $to)
    {
        $query = AttendanceRecord::query()
            ->where('organization_id', $member->organization_id)
            ->where('member_id', $member->getKey());

        if ($from !== null || $to !== null) {
            $query->whereHas('session', function ($inner) use ($from, $to): void {
                if ($from !== null) {
                    $inner->whereDate('session_date', '>=', $from->toDateString());
                }

                if ($to !== null) {
                    $inner->whereDate('session_date', '<=', $to->toDateString());
                }
            });
        }

        return $query;
    }
}
