<?php

namespace App\Http\Controllers\Web\Member;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\ClassRoom;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Attendance\MemberAttendanceStatsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Lịch sử điểm danh & thống kê cá nhân (GĐ6 — hạng mục 6.3).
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

        $from = $request->filled('from')
            ? Carbon::parse($request->input('from'))->startOfDay()
            : now()->subDays(29)->startOfDay();

        $to = $request->filled('to')
            ? Carbon::parse($request->input('to'))->endOfDay()
            : now()->endOfDay();

        $records = AttendanceRecord::query()
            ->with(['session', 'session.class'])
            ->where('organization_id', $organization->getKey())
            ->where('member_id', $member->getKey())
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('method'), fn ($query) => $query->where('method', $request->input('method')))
            ->when($request->filled('class_id'), fn ($query) => $query->whereHas(
                'session',
                fn ($inner) => $inner->where('class_id', $request->input('class_id'))
            ))
            ->where(function ($query) use ($from, $to): void {
                $query->whereBetween('checked_in_at', [$from, $to])
                    ->orWhere(function ($inner) use ($from, $to): void {
                        $inner->whereNull('checked_in_at')
                            ->whereBetween('created_at', [$from, $to]);
                    });
            })
            ->orderByDesc('checked_in_at')
            ->orderByDesc('created_at')
            ->paginate(config('attendance.per_page', 20))
            ->withQueryString();

        $summary = $this->stats->summary($member, $from, $to);
        $series = $this->stats->dailySeries($member, 14);
        $methods = $this->stats->methodBreakdown($member, $from, $to);

        $classes = ClassRoom::query()
            ->where('organization_id', $organization->getKey())
            ->whereHas('members', fn ($query) => $query->where('organization_members.id', $member->getKey()))
            ->orderBy('name')
            ->get();

        return view('member.history.index', [
            'organization' => $organization,
            'member' => $member,
            'records' => $records,
            'summary' => $summary,
            'series' => $series,
            'methods' => $methods,
            'classes' => $classes,
            'from' => $from,
            'to' => $to,
        ]);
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
