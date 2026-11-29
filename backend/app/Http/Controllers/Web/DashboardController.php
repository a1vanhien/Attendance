<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassRoom;
use App\Models\Course;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Support\PostLoginRedirect;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        protected PostLoginRedirect $redirects,
    ) {}

    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        // Tài khoản chỉ dùng được cổng thành viên (sinh viên / học viên)
        // không được xem thống kê quản trị của tổ chức.
        if ($user !== null && $this->redirects->isMemberOnly($user)) {
            return redirect()->route('member.portal.index');
        }

        $organization = $request->attributes->get('organization');

        return view('dashboard', [
            'organization' => $organization,
            'stats' => $organization !== null ? $this->stats($organization) : [],
        ]);
    }

    /**
     * Số liệu tổng quan của tổ chức hiện tại.
     *
     * @return list<array{label: string, value: string, icon: string, tone: string, hint: string}>
     */
    protected function stats(Organization $organization): array
    {
        $members = OrganizationMember::query()
            ->where('organization_id', $organization->getKey())
            ->where('status', 'active')
            ->count();

        $students = OrganizationMember::query()
            ->where('organization_id', $organization->getKey())
            ->where('status', 'active')
            ->whereHas('role', fn ($query) => $query->where('member_kind', 'student'))
            ->count();

        $departments = Department::query()
            ->where('organization_id', $organization->getKey())
            ->count();

        $classes = ClassRoom::query()
            ->where('organization_id', $organization->getKey())
            ->where('status', 'active')
            ->count();

        $courses = Course::query()
            ->where('organization_id', $organization->getKey())
            ->where('is_active', true)
            ->count();

        $sessions = AttendanceSession::query()
            ->where('organization_id', $organization->getKey())
            ->count();

        $attendance = AttendanceRecord::query()
            ->where('organization_id', $organization->getKey())
            ->count();

        return [
            [
                'label' => 'Thành viên',
                'value' => number_format($members),
                'icon' => 'bi-people',
                'tone' => 'is-green',
                'hint' => number_format($students).' sinh viên / học viên',
            ],
            [
                'label' => 'Đơn vị',
                'value' => number_format($departments),
                'icon' => 'bi-diagram-2',
                'tone' => 'is-blue',
                'hint' => 'Khoa / phòng ban / bộ môn',
            ],
            [
                'label' => 'Lớp đang hoạt động',
                'value' => number_format($classes),
                'icon' => 'bi-journal-bookmark',
                'tone' => 'is-amber',
                'hint' => number_format($courses).' khóa học / môn học',
            ],
            [
                'label' => 'Lượt điểm danh',
                'value' => number_format($attendance),
                'icon' => 'bi-qr-code-scan',
                'tone' => 'is-slate',
                'hint' => number_format($sessions).' phiên điểm danh',
            ],
        ];
    }
}
