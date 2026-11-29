<?php

namespace App\Http\Controllers\Web\Member;

use App\Http\Controllers\Controller;
use App\Models\AdjustmentRequest;
use App\Models\AttendanceSession;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Attendance\MemberAttendanceStatsService;
use App\Services\Notification\NotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Trang chủ cổng thành viên (GĐ6 — hạng mục 6.2 & 6.3).
 *
 * Tổng hợp: phiên đang mở, thống kê cá nhân, yêu cầu điều chỉnh gần đây
 * và số thông báo chưa đọc.
 */
class MemberPortalController extends Controller
{
    public function __construct(
        protected MemberAttendanceStatsService $stats,
        protected NotificationService $notifications,
    ) {}

    public function index(Request $request): View
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        $openSessions = AttendanceSession::query()
            ->where('organization_id', $organization->getKey())
            ->where('status', 'open')
            ->whereIn('class_id', $member->classes()->pluck('classes.id'))
            ->orderBy('session_date')
            ->get();

        // Phiên đang mở mà thành viên CHƯA điểm danh -> dùng cho banner
        // nổi bật + đồng hồ đếm ngược tới mốc bị tính muộn.
        $pendingSessions = $openSessions
            ->reject(fn (AttendanceSession $session): bool => $session->records()
                ->where('member_id', $member->getKey())
                ->whereIn('status', ['present', 'late', 'excused'])
                ->exists())
            ->values();

        // Chuẩn bị dữ liệu banner (mốc muộn, thời gian còn lại, link điểm danh).
        $checkInBanners = $pendingSessions->map(function (AttendanceSession $session) use ($member): array {
            $lateAt = $session->lateThreshold();
            $endsAt = $session->end_time?->copy();
            $now = now();

            return [
                'session' => $session,
                'title' => $session->title,
                'class_name' => $session->class?->name,
                'session_code' => $session->session_code,
                'session_date' => $session->session_date,
                'start_time' => $session->start_time,
                'late_at' => $lateAt,
                'late_at_timestamp' => $lateAt->getTimestamp(),
                'seconds_to_late' => (int) max(0, $now->diffInSeconds($lateAt, false)),
                'seconds_to_end' => $endsAt !== null ? (int) max(0, $now->diffInSeconds($endsAt, false)) : null,
                'end_at_timestamp' => $endsAt?->getTimestamp(),
                'closed' => $endsAt !== null && $endsAt->lessThanOrEqualTo($now),
                'check_in_url' => route('organization.attendance.member.checkin.session', $session),
            ];
        })->values();

        $summary = $this->stats->summary($member);
        $series = $this->stats->dailySeries($member, 14);
        $methods = $this->stats->methodBreakdown($member);

        $recentRequests = AdjustmentRequest::query()
            ->with('record.session')
            ->where('member_id', $member->getKey())
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        $user = $request->user();

        // Các phiên đã đóng mà học sinh VẮNG MẶT / ĐI MUỘN — cho phép gửi
        // yêu cầu điều chỉnh ngay tại cổng thành viên.
        $adjustableSessions = $this->adjustableSessions($organization, $member);

        return view('member.portal.index', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'member' => $member,
            'openSessions' => $openSessions,
            'checkInBanners' => $checkInBanners,
            'summary' => $summary,
            'series' => $series,
            'methods' => $methods,
            'recentRequests' => $recentRequests,
            'recentRecords' => $this->stats->recentRecords($member, 6),
            'adjustableSessions' => $adjustableSessions,
            'unreadCount' => $user !== null
                ? $this->notifications->unreadCount($organization, (int) $user->getKey())
                : 0,
        ]);
    }

    /**
     * Phiên đã đóng mà học sinh có kết quả "vắng mặt" hoặc "đi muộn".
     *
     * @return \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, AttendanceRecord>>
     */
    protected function adjustableSessions(Organization $organization, OrganizationMember $member)
    {
        $records = \App\Models\AttendanceRecord::query()
            ->with('session')
            ->where('organization_id', $organization->getKey())
            ->where('member_id', $member->getKey())
            ->whereIn('status', ['absent', 'late'])
            ->whereHas('session', function ($query): void {
                $query->where('status', '!=', 'open');
            })
            ->orderBySessionDateDesc()
            ->limit(20)
            ->get();

        // Bỏ các bản ghi đã có yêu cầu đang chờ.
        $pendingRecordIds = AdjustmentRequest::query()
            ->where('member_id', $member->getKey())
            ->where('status', AdjustmentRequest::STATUS_PENDING)
            ->pluck('record_id')
            ->all();

        return $records
            ->reject(fn ($record): bool => in_array((int) $record->id, $pendingRecordIds, true))
            ->groupBy(fn ($record): int => (int) $record->session_id)
            ->map(fn ($group) => $group->values());
    }

    protected function member(Request $request): OrganizationMember
    {
        $user = $request->user();

        abort_if($user === null, 401);

        $member = OrganizationMember::query()
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->first();

        abort_if($member === null, 403, 'Tài khoản của bạn chưa được liên kết với thành viên nào.');

        return $member;
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
