<?php

namespace App\Http\Controllers\Web\Member;

use App\Http\Controllers\Controller;
use App\Models\AdjustmentRequest;
use App\Models\AttendanceSession;
use App\Models\CheckInReview;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Attendance\MemberAttendanceStatsService;
use App\Services\Notification\NotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Trang chủ cổng thành viên (GĐ6 — hạng mục 6.2 & 6.3).
 *
 * Tổng hợp: phiên đang mở, thống kê cá nhân, danh sách phiên có thể gửi
 * yêu cầu điều chỉnh và số thông báo chưa đọc.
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

        // Phiên đang mở mà thành viên ĐƯỢC CHỌN tham gia (bản ghi `pending`).
        // Phiên điểm danh KHÔNG gắn lớp — danh sách tham gia chọn thủ công.
        $openSessions = AttendanceSession::query()
            ->where('organization_id', $organization->getKey())
            ->where('status', 'open')
            ->whereExists(function ($exists) use ($member): void {
                $exists->select('attendance_records.id')
                    ->from('attendance_records')
                    ->whereColumn('attendance_records.session_id', 'attendance_sessions.id')
                    ->where('attendance_records.member_id', $member->getKey());
            })
            ->orderBy('session_date')
            ->get();

        // Phiên đang mở mà thành viên CHƯA điểm danh -> popup BẮT BUỘC
        // chặn toàn bộ thao tác cho tới khi điểm danh xong.
        //
        // Phiên đã hết giờ (end_time <= now) không thể điểm danh nữa nên
        // không chặn — tránh kẹt người dùng vô hạn trong popup.
        $now = now();

        $pendingSessions = $openSessions
            ->reject(fn (AttendanceSession $session): bool => $session->records()
                ->where('member_id', $member->getKey())
                ->whereIn('status', ['present', 'late', 'excused'])
                ->exists())
            ->reject(fn (AttendanceSession $session): bool => $session->end_time !== null
                && $session->end_time->lessThanOrEqualTo($now))
            ->values();

        // Chuẩn bị dữ liệu popup (mốc muộn, thời gian còn lại).
        //
        // KHÔNG có link điểm danh trực tiếp: thành viên chỉ điểm danh được
        // bằng cách QUÉT MÃ QR trên màn hình giảng viên. Popup chỉ nhắc nhở
        // phiên nào đang mở + hạn chót, không có nút bấm để vào thẳng.
        $checkInBanners = $pendingSessions->map(function (AttendanceSession $session) use ($member, $now): array {
            $lateAt = $session->lateThreshold();
            $endsAt = $session->end_time?->copy();

            return [
                'session' => $session,
                'title' => $session->title,
                'class_name' => $session->teachingCourse?->name,
                'session_code' => $session->session_code,
                'session_date' => $session->session_date,
                'start_time' => $session->start_time,
                'late_at' => $lateAt,
                'late_at_timestamp' => $lateAt->getTimestamp(),
                'seconds_to_late' => (int) max(0, $now->diffInSeconds($lateAt, false)),
                'seconds_to_end' => $endsAt !== null ? (int) max(0, $now->diffInSeconds($endsAt, false)) : null,
                'end_at_timestamp' => $endsAt?->getTimestamp(),
                'closed' => $endsAt !== null && $endsAt->lessThanOrEqualTo($now),
                // Phiên này có bật phương thức QR không — quét mới điểm danh được.
                'uses_qr' => in_array('qr', $session->allowed_methods, true),
            ];
        })->values();

        $summary = $this->stats->summary($member);
        $series = $this->stats->dailySeries($member, 14);
        $methods = $this->stats->methodBreakdown($member);

        $user = $request->user();

        // Các phiên đã đóng mà học sinh VẮNG MẶT / ĐI MUỘN — cho phép gửi
        // yêu cầu điều chỉnh ngay tại cổng thành viên.
        $adjustableSessions = $this->adjustableSessions($organization, $member);

        // Yêu cầu xác nhận thủ công đang chờ giảng viên (GPS / khuôn mặt).
        $pendingReviews = CheckInReview::query()
            ->with('session')
            ->where('organization_id', $organization->getKey())
            ->where('member_id', $member->getKey())
            ->where('status', CheckInReview::STATUS_PENDING)
            ->latest('created_at')
            ->get();

        return view('member.portal.index', [
            'organization' => $organization,
            'vertical' => $organization->vertical(),
            'member' => $member,
            'checkInBanners' => $checkInBanners,
            'summary' => $summary,
            'series' => $series,
            'methods' => $methods,
            'recentRecords' => $this->stats->recentRecords($member, 6),
            'adjustableSessions' => $adjustableSessions,
            'pendingReviews' => $pendingReviews,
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
            ->whereIn('status', OrganizationMember::accessibleStatuses())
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
