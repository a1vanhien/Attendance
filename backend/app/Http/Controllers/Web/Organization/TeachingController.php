<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Models\AdjustmentRequest;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassRoom;
use App\Models\Organization;
use App\Services\Organization\AdjustmentReviewScope;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Màn hình "Lớp của tôi" dành cho giáo viên.
 *
 * Giáo viên thấy ngay các lớp mình được phân công phụ trách, phiên điểm
 * danh đang mở / sắp diễn ra, số yêu cầu điều chỉnh đang chờ duyệt và
 * thống kê nhanh tỉ lệ đúng giờ / muộn / vắng của từng lớp.
*/
class TeachingController extends Controller
{
    public function __construct(
        protected AdjustmentReviewScope $scope,
    ) {}

    public function index(Request $request): View
    {
        $organization = $this->organization($request);
        $user = $request->user();

        $classIds = $this->scope->classIds($user, $organization);

        $classes = ClassRoom::query()
            ->where('organization_id', $organization->getKey())
            ->whereIn('id', $classIds)
            ->with(['department', 'course'])
            ->orderBy('name')
            ->get();

        // Phiên đang mở / sắp diễn ra có sinh viên thuộc lớp mình phụ trách.
        // (Phiên điểm danh KHÔNG gắn lớp — danh sách tham gia chọn thủ công.)
        $sessions = AttendanceSession::query()
            ->where('organization_id', $organization->getKey())
            ->whereExists(function ($exists) use ($classIds): void {
                $exists->select('attendance_records.id')
                    ->from('attendance_records')
                    ->whereColumn('attendance_records.session_id', 'attendance_sessions.id')
                    ->whereExists(function ($member) use ($classIds): void {
                        $member->select('class_members.id')
                            ->from('class_members')
                            ->whereColumn('class_members.member_id', 'attendance_records.member_id')
                            ->whereIn('class_members.class_id', $classIds);
                    });
            })
            ->with('teachingCourse')
            ->where(function ($query): void {
                $query->where('status', 'open')
                    ->orWhere(function ($inner): void {
                        $inner->where('status', 'scheduled')
                            ->where('session_date', '>=', now()->toDateString());
                    });
            })
            ->orderBy('session_date')
            ->orderBy('start_time')
            ->get();

        // Số yêu cầu điều chỉnh đang chờ duyệt của các lớp mình phụ trách.
        $pendingByClass = $this->pendingAdjustmentsByClass($organization, $classIds);

        // Thống kê nhanh theo lớp.
        $statsByClass = $this->statisticsByClass($organization, $classIds);

        return view('organization.teaching.index', [
            'organization' => $organization,
            'classes' => $classes,
            'sessions' => $sessions,
            'pendingByClass' => $pendingByClass,
            'statsByClass' => $statsByClass,
            'totalPending' => array_sum($pendingByClass),
            'studentCounts' => $this->studentCounts($organization, $classIds),
        ]);
    }

    /**
     * Số yêu cầu điều chỉnh đang chờ duyệt, gom theo lớp.
     *
     * @param  array<int, int>  $classIds
     * @return array<int, int>
    */
    protected function pendingAdjustmentsByClass(Organization $organization, array $classIds): array
    {
        if ($classIds === []) {
            return [];
        }

        return AdjustmentRequest::query()
            ->where('organization_id', $organization->getKey())
            ->where('status', AdjustmentRequest::STATUS_PENDING)
            ->whereIn('record_id', function ($sub) use ($classIds): void {
                $sub->select('attendance_records.id')
                    ->from('attendance_records')
                    ->whereExists(function ($exists) use ($classIds): void {
                        $exists->select('class_members.id')
                            ->from('class_members')
                            ->whereColumn('class_members.member_id', 'attendance_records.member_id')
                            ->whereIn('class_members.class_id', $classIds);
                    });
            })
            ->with('record')
            ->get()
            ->groupBy(function (AdjustmentRequest $request) use ($classIds): int {
                $memberId = (int) ($request->record?->member_id ?? 0);

                return (int) (ClassRoom::query()
                    ->whereHas('members', fn ($query) => $query->where('organization_members.id', $memberId))
                    ->whereIn('classes.id', $classIds)
                    ->orderBy('classes.id')
                    ->value('classes.id') ?? 0);
            })
            ->map(fn ($group): int => $group->count())
            ->all();
    }

    /**
     * Thống kê trạng thái điểm danh theo lớp.
     *
     * @param  array<int, int>  $classIds
     * @return array<int, array<string, int>>
    */
    protected function statisticsByClass(Organization $organization, array $classIds): array
    {
        if ($classIds === []) {
            return [];
        }

        $rows = AttendanceRecord::query()
            ->where('attendance_records.organization_id', $organization->getKey())
            ->whereExists(function ($exists) use ($classIds): void {
                $exists->select('class_members.id')
                    ->from('class_members')
                    ->whereColumn('class_members.member_id', 'attendance_records.member_id')
                    ->whereIn('class_members.class_id', $classIds);
            })
            ->join('class_members', 'class_members.member_id', '=', 'attendance_records.member_id')
            ->whereIn('class_members.class_id', $classIds)
            ->selectRaw('class_members.class_id as class_id, attendance_records.status as status, COUNT(*) as total')
            ->groupBy('class_members.class_id', 'attendance_records.status')
            ->get();

        $stats = [];

        foreach ($rows as $row) {
            $classId = (int) $row->class_id;

            $stats[$classId] ??= ['present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0, 'total' => 0];

            $status = (string) $row->status;

            if (array_key_exists($status, $stats[$classId])) {
                $stats[$classId][$status] += (int) $row->total;
            }

            $stats[$classId]['total'] += (int) $row->total;
        }

        return $stats;
    }

    /**
     * Số học sinh trong từng lớp.
     *
     * @param  array<int, int>  $classIds
     * @return array<int, int>
    */
    protected function studentCounts(Organization $organization, array $classIds): array
    {
        if ($classIds === []) {
            return [];
        }

        return \Illuminate\Support\Facades\DB::table('class_members')
            ->whereIn('class_id', $classIds)
            ->where('role', 'student')
            ->groupBy('class_id')
            ->selectRaw('class_id, COUNT(*) as total')
            ->pluck('total', 'class_id')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    /**
     * Tổ chức hiện tại của request.
    */
    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
