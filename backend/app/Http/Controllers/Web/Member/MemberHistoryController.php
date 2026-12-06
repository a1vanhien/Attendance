<?php

namespace App\Http\Controllers\Web\Member;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Attendance\MemberAttendanceStatsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Lịch sử điểm danh & thống kê cá nhân (GĐ6 — hạng mục 6.3).
 *
 * Trang hiển thị theo dạng LỊCH THÁNG: mỗi ô là 1 ngày, tô màu theo trạng thái
 * điểm danh. Không có bộ lọc / danh sách chi tiết — người dùng xem lịch là biết
 * ngay ngày nào có mặt, ngày nào vắng, ngày nào đi muộn.
*/
class MemberHistoryController extends Controller
{
    public function __construct(
        protected MemberAttendanceStatsService $stats,
    ) {}

    public function index(Request $request): View
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        // Tháng đang xem (mặc định = tháng hiện tại).
        $month = $request->filled('month')
            ? Carbon::parse($request->input('month'))->startOfMonth()
            : now()->startOfMonth();

        $calendar = $this->stats->calendar($member, $month);

        // Thống kê tổng quan của đúng tháng đang xem — lọc theo NGÀY PHIÊN
        // để khớp với lịch (không lọc theo `checked_in_at`/`created_at`).
        $summary = $this->stats->summaryBySessionDate(
            $member,
            $month->copy()->startOfMonth(),
            $month->copy()->endOfMonth()
        );

        return view('member.history.index', [
            'organization' => $organization,
            'member' => $member,
            'calendar' => $calendar,
            'summary' => $summary,
        ]);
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
