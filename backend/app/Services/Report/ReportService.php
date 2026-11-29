<?php

namespace App\Services\Report;

use App\Models\AiInferenceLog;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassRoom;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\TeachingCourse;
use App\Models\TeachingCourseMember;
use App\Support\ReportFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Truy vấn tổng hợp cho báo cáo (GĐ7 — hạng mục 7.1).
 *
 * Mọi truy vấn đều chạy trong phạm vi một tổ chức (tenant) và áp dụng bộ
 * lọc `ReportFilter` (khoảng thời gian, đơn vị, lớp, khóa học, giảng viên,
 * thành viên, trạng thái, phương thức điểm danh).
 *
 * Mô hình dữ liệu được phản ánh đúng thực tế giảng dạy:
 *
 *   LỚP       — lớp học do tổ chức tạo (có giáo viên chủ nhiệm).
 *   KHÓA HỌC  — khóa học do giảng viên quản lý; gom sinh viên từ NHIỀU
 *                lớp (`teaching_course_members.source_class_id`), nên một
 *                khóa học có thể chứa sinh viên của nhiều lớp khác nhau.
 *                Một giảng viên có thể dạy NHIỀU khóa học.
 *   PHIÊN     — mở từ lớp HOẶC từ khóa học.
 *
 * Báo cáo AI (hạng mục 7.3) được tính từ `ai_inference_logs` — chỉ đọc
 * metadata, không đọc ảnh.
 */
class ReportService
{
    /**
     * Tổng quan: số phiên, số bản ghi, tỷ lệ chuyên cần.
     *
     * @return array{total_sessions: int, total_records: int, present: int, late: int, absent: int, excused: int, pending: int, attendance_rate: float, total_members: int, avg_similarity: float|null, liveness_failure_rate: float|null}
     */
    public function overview(Organization $organization, ReportFilter $filter): array
    {
        $counts = $this->recordQuery($organization, $filter)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $present = (int) ($counts['present'] ?? 0);
        $late = (int) ($counts['late'] ?? 0);
        $absent = (int) ($counts['absent'] ?? 0);
        $excused = (int) ($counts['excused'] ?? 0);
        $pending = (int) ($counts['pending'] ?? 0);

        $concluded = $present + $late + $absent;

        $totalSessions = $this->sessionQuery($organization, $filter)->count();

        $ai = $this->aiMetrics($organization, $filter);

        return [
            'total_sessions' => $totalSessions,
            'total_records' => $present + $late + $absent + $excused + $pending,
            'present' => $present,
            'late' => $late,
            'absent' => $absent,
            'excused' => $excused,
            'pending' => $pending,
            'attendance_rate' => $concluded > 0 ? round((($present + $late) / $concluded) * 100, 1) : 0.0,
            'total_members' => $this->memberQuery($organization, $filter)->count(),
            'avg_similarity' => $ai['avg_similarity'],
            'liveness_failure_rate' => $ai['liveness_failure_rate'],
        ];
    }

    /**
     * Chuỗi dữ liệu theo ngày — dùng vẽ biểu đồ cột / đường.
     *
     * @return array{labels: array<int, string>, present: array<int, int>, late: array<int, int>, absent: array<int, int>, rate: array<int, float>}
     */
    public function dailySeries(Organization $organization, ReportFilter $filter, int $days = 30): array
    {
        $to = $filter->to ?? now()->endOfDay();
        $from = $filter->from ?? $to->copy()->subDays($days - 1)->startOfDay();

        $days = max(1, min(365, $from->diffInDays($to) + 1));

        $rows = $this->recordQuery($organization, $filter)
            ->get(['status', 'checked_in_at', 'created_at'])
            ->groupBy(fn (AttendanceRecord $record): string => ($record->checked_in_at ?? $record->created_at)?->toDateString() ?? 'unknown');

        $labels = [];
        $present = [];
        $late = [];
        $absent = [];
        $rate = [];

        for ($offset = 0; $offset < $days; $offset++) {
            $date = $from->copy()->addDays($offset);
            $key = $date->toDateString();

            $dayRows = $rows->get($key, collect());

            $dayPresent = $dayRows->where('status', 'present')->count();
            $dayLate = $dayRows->where('status', 'late')->count();
            $dayAbsent = $dayRows->where('status', 'absent')->count();

            $concluded = $dayPresent + $dayLate + $dayAbsent;

            $labels[] = $date->format('d/m');
            $present[] = $dayPresent;
            $late[] = $dayLate;
            $absent[] = $dayAbsent;
            $rate[] = $concluded > 0 ? round((($dayPresent + $dayLate) / $concluded) * 100, 1) : 0.0;
        }

        return [
            'labels' => $labels,
            'present' => $present,
            'late' => $late,
            'absent' => $absent,
            'rate' => $rate,
        ];
    }

    /**
     * Tổng hợp theo đơn vị (khoa / phòng ban).
     *
     * @return array<int, array{id: int, name: string, code: string, total: int, present: int, late: int, absent: int, attendance_rate: float}>
     */
    public function byDepartment(Organization $organization, ReportFilter $filter): array
    {
        $rows = $this->recordQuery($organization, $filter)
            ->join('organization_members', 'organization_members.id', '=', 'attendance_records.member_id')
            ->join('departments', 'departments.id', '=', 'organization_members.department_id')
            ->selectRaw('departments.id as department_id, departments.name as department_name, departments.code as department_code, attendance_records.status, COUNT(*) as total')
            ->groupBy('departments.id', 'departments.name', 'departments.code', 'attendance_records.status')
            ->get();

        $grouped = $rows->groupBy('department_id');

        $result = [];

        foreach ($grouped as $departmentId => $departmentRows) {
            $counts = $departmentRows->pluck('total', 'status');

            $present = (int) ($counts['present'] ?? 0);
            $late = (int) ($counts['late'] ?? 0);
            $absent = (int) ($counts['absent'] ?? 0);
            $concluded = $present + $late + $absent;

            $first = $departmentRows->first();

            $result[] = [
                'id' => (int) $departmentId,
                'name' => (string) $first->department_name,
                'code' => (string) $first->department_code,
                'total' => (int) $departmentRows->sum('total'),
                'present' => $present,
                'late' => $late,
                'absent' => $absent,
                'attendance_rate' => $concluded > 0 ? round((($present + $late) / $concluded) * 100, 1) : 0.0,
            ];
        }

        usort($result, fn (array $a, array $b): int => $b['attendance_rate'] <=> $a['attendance_rate']);

        return $result;
    }

    /**
     * Tổng hợp theo lớp học.
     *
     * @return array<int, array{id: int, name: string, code: string, total: int, present: int, late: int, absent: int, attendance_rate: float}>
     */
    public function byClass(Organization $organization, ReportFilter $filter): array
    {
        $rows = $this->recordQuery($organization, $filter)
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.session_id')
            ->join('classes', 'classes.id', '=', 'attendance_sessions.class_id')
            ->selectRaw('classes.id as class_id, classes.name as class_name, classes.code as class_code, attendance_records.status, COUNT(*) as total')
            ->groupBy('classes.id', 'classes.name', 'classes.code', 'attendance_records.status')
            ->get();

        $grouped = $rows->groupBy('class_id');

        $result = [];

        foreach ($grouped as $classId => $classRows) {
            $counts = $classRows->pluck('total', 'status');

            $present = (int) ($counts['present'] ?? 0);
            $late = (int) ($counts['late'] ?? 0);
            $absent = (int) ($counts['absent'] ?? 0);
            $concluded = $present + $late + $absent;

            $first = $classRows->first();

            $result[] = [
                'id' => (int) $classId,
                'name' => (string) $first->class_name,
                'code' => (string) $first->class_code,
                'total' => (int) $classRows->sum('total'),
                'present' => $present,
                'late' => $late,
                'absent' => $absent,
                'attendance_rate' => $concluded > 0 ? round((($present + $late) / $concluded) * 100, 1) : 0.0,
            ];
        }

        usort($result, fn (array $a, array $b): int => $b['attendance_rate'] <=> $a['attendance_rate']);

        return $result;
    }

    /**
     * Tổng hợp theo KHÓA HỌC (khóa học của giảng viên).
     *
     * Một khóa học gom sinh viên từ nhiều lớp nên tỷ lệ ở đây là tỷ lệ
     * chuyên cần của toàn bộ sinh viên trong khóa (không phải theo lớp).
     *
     * @return array<int, array{id: int, name: string, code: string, teacher: string|null, total: int, present: int, late: int, absent: int, attendance_rate: float}>
     */
    public function byTeachingCourse(Organization $organization, ReportFilter $filter): array
    {
        $rows = $this->recordQuery($organization, $filter)
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.session_id')
            ->join('teaching_courses', 'teaching_courses.id', '=', 'attendance_sessions.teaching_course_id')
            ->leftJoin('organization_members', 'organization_members.id', '=', 'teaching_courses.teacher_member_id')
            ->selectRaw('teaching_courses.id as course_id, teaching_courses.name as course_name, teaching_courses.code as course_code, organization_members.full_name as teacher_name, attendance_records.status, COUNT(*) as total')
            ->groupBy('teaching_courses.id', 'teaching_courses.name', 'teaching_courses.code', 'organization_members.full_name', 'attendance_records.status')
            ->get();

        $grouped = $rows->groupBy('course_id');

        $result = [];

        foreach ($grouped as $courseId => $courseRows) {
            $counts = $courseRows->pluck('total', 'status');

            $present = (int) ($counts['present'] ?? 0);
            $late = (int) ($counts['late'] ?? 0);
            $absent = (int) ($counts['absent'] ?? 0);
            $concluded = $present + $late + $absent;

            $first = $courseRows->first();

            $result[] = [
                'id' => (int) $courseId,
                'name' => (string) $first->course_name,
                'code' => (string) $first->course_code,
                'teacher' => $first->teacher_name !== null ? (string) $first->teacher_name : null,
                'total' => (int) $courseRows->sum('total'),
                'present' => $present,
                'late' => $late,
                'absent' => $absent,
                'attendance_rate' => $concluded > 0 ? round((($present + $late) / $concluded) * 100, 1) : 0.0,
            ];
        }

        usort($result, fn (array $a, array $b): int => $b['attendance_rate'] <=> $a['attendance_rate']);

        return $result;
    }

    /**
     * Tổng hợp theo GIẢNG VIÊN (người dạy).
     *
     * Một giảng viên có thể dạy nhiều khóa học — mỗi khóa lại có thể gom
     * sinh viên từ nhiều lớp — nên đây là tổng hợp theo toàn bộ hoạt động
     * dạy của giảng viên đó.
     *
     * @return array<int, array{id: int, name: string, code: string, courses: int, total: int, present: int, late: int, absent: int, attendance_rate: float}>
     */
    public function byTeacher(Organization $organization, ReportFilter $filter): array
    {
        $rows = $this->recordQuery($organization, $filter)
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.session_id')
            ->join('teaching_courses', 'teaching_courses.id', '=', 'attendance_sessions.teaching_course_id')
            ->join('organization_members', 'organization_members.id', '=', 'teaching_courses.teacher_member_id')
            ->selectRaw('organization_members.id as teacher_id, organization_members.full_name as teacher_name, organization_members.member_code as teacher_code, teaching_courses.id as course_id, attendance_records.status, COUNT(*) as total')
            ->groupBy('organization_members.id', 'organization_members.full_name', 'organization_members.member_code', 'teaching_courses.id', 'attendance_records.status')
            ->get();

        $grouped = $rows->groupBy('teacher_id');

        $result = [];

        foreach ($grouped as $teacherId => $teacherRows) {
            $counts = $teacherRows->pluck('total', 'status');

            $present = (int) ($counts['present'] ?? 0);
            $late = (int) ($counts['late'] ?? 0);
            $absent = (int) ($counts['absent'] ?? 0);
            $concluded = $present + $late + $absent;

            $first = $teacherRows->first();

            $result[] = [
                'id' => (int) $teacherId,
                'name' => (string) $first->teacher_name,
                'code' => (string) $first->teacher_code,
                // Số khóa học mà giảng viên đang dạy (có dữ liệu trong bộ lọc).
                'courses' => $teacherRows->pluck('course_id')->unique()->count(),
                'total' => (int) $teacherRows->sum('total'),
                'present' => $present,
                'late' => $late,
                'absent' => $absent,
                'attendance_rate' => $concluded > 0 ? round((($present + $late) / $concluded) * 100, 1) : 0.0,
            ];
        }

        usort($result, fn (array $a, array $b): int => [$b['attendance_rate'], $b['total']] <=> [$a['attendance_rate'], $a['total']]);

        return $result;
    }

    /**
     * Tổng hợp theo LỚP GỐC của sinh viên trong khóa học.
     *
     * Cho phép thấy "khóa học này gồm những lớp nào" — hữu ích khi một khóa
     * học gom sinh viên từ nhiều lớp.
     *
     * @return array<int, array{id: int, name: string, code: string, students: int, total: int, present: int, late: int, absent: int, attendance_rate: float}>
     */
    public function bySourceClass(Organization $organization, ReportFilter $filter): array
    {
        $rows = $this->recordQuery($organization, $filter)
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.session_id')
            ->join('teaching_courses', 'teaching_courses.id', '=', 'attendance_sessions.teaching_course_id')
            ->join('teaching_course_members', function ($join): void {
                $join->on('teaching_course_members.teaching_course_id', '=', 'teaching_courses.id')
                    ->on('teaching_course_members.member_id', '=', 'attendance_records.member_id');
            })
            ->join('classes', 'classes.id', '=', 'teaching_course_members.source_class_id')
            ->selectRaw('classes.id as class_id, classes.name as class_name, classes.code as class_code, COUNT(DISTINCT attendance_records.member_id) as students, attendance_records.status, COUNT(*) as total')
            ->groupBy('classes.id', 'classes.name', 'classes.code', 'attendance_records.status')
            ->get();

        $grouped = $rows->groupBy('class_id');

        $result = [];

        foreach ($grouped as $classId => $classRows) {
            $counts = $classRows->pluck('total', 'status');

            $present = (int) ($counts['present'] ?? 0);
            $late = (int) ($counts['late'] ?? 0);
            $absent = (int) ($counts['absent'] ?? 0);
            $concluded = $present + $late + $absent;

            $first = $classRows->first();

            $result[] = [
                'id' => (int) $classId,
                'name' => (string) $first->class_name,
                'code' => (string) $first->class_code,
                'students' => (int) $first->students,
                'total' => (int) $classRows->sum('total'),
                'present' => $present,
                'late' => $late,
                'absent' => $absent,
                'attendance_rate' => $concluded > 0 ? round((($present + $late) / $concluded) * 100, 1) : 0.0,
            ];
        }

        usort($result, fn (array $a, array $b): int => $b['attendance_rate'] <=> $a['attendance_rate']);

        return $result;
    }

    /**
     * Tổng hợp theo thành viên (dùng cho bảng xếp hạng chuyên cần).
     *
     * @return array<int, array{id: int, name: string, code: string, department: string|null, total: int, present: int, late: int, absent: int, attendance_rate: float}>
     */
    public function byMember(Organization $organization, ReportFilter $filter, int $limit = 100): array
    {
        $rows = $this->recordQuery($organization, $filter)
            ->join('organization_members', 'organization_members.id', '=', 'attendance_records.member_id')
            ->leftJoin('departments', 'departments.id', '=', 'organization_members.department_id')
            ->selectRaw('organization_members.id as member_id, organization_members.full_name as member_name, organization_members.member_code as member_code, departments.name as department_name, attendance_records.status, COUNT(*) as total')
            ->groupBy('organization_members.id', 'organization_members.full_name', 'organization_members.member_code', 'departments.name', 'attendance_records.status')
            ->get();

        $grouped = $rows->groupBy('member_id');

        $result = [];

        foreach ($grouped as $memberId => $memberRows) {
            $counts = $memberRows->pluck('total', 'status');

            $present = (int) ($counts['present'] ?? 0);
            $late = (int) ($counts['late'] ?? 0);
            $absent = (int) ($counts['absent'] ?? 0);
            $concluded = $present + $late + $absent;

            $first = $memberRows->first();

            $result[] = [
                'id' => (int) $memberId,
                'name' => (string) $first->member_name,
                'code' => (string) $first->member_code,
                'department' => $first->department_name !== null ? (string) $first->department_name : null,
                'total' => (int) $memberRows->sum('total'),
                'present' => $present,
                'late' => $late,
                'absent' => $absent,
                'attendance_rate' => $concluded > 0 ? round((($present + $late) / $concluded) * 100, 1) : 0.0,
            ];
        }

        usort($result, fn (array $a, array $b): int => [$b['attendance_rate'], $b['total']] <=> [$a['attendance_rate'], $a['total']]);

        return array_slice($result, 0, $limit);
    }

    /**
     * Cơ cấu trạng thái — dùng vẽ biểu đồ tròn.
     *
     * @return array{labels: array<int, string>, data: array<int, int>}
     */
    public function statusBreakdown(Organization $organization, ReportFilter $filter): array
    {
        $counts = $this->recordQuery($organization, $filter)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $labels = [];
        $data = [];

        foreach (ReportFilter::STATUSES as $status) {
            $labels[] = match ($status) {
                'present' => 'Chuyên cần',
                'late' => 'Đi muộn',
                'absent' => 'Vắng mặt',
                'excused' => 'Được miễn',
                default => 'Chưa điểm danh',
            };
            $data[] = (int) ($counts[$status] ?? 0);
        }

        return ['labels' => $labels, 'data' => $data];
    }

    /**
     * Cơ cấu phương thức điểm danh.
     *
     * @return array{labels: array<int, string>, data: array<int, int>}
     */
    public function methodBreakdown(Organization $organization, ReportFilter $filter): array
    {
        $counts = $this->recordQuery($organization, $filter)
            ->whereNotNull('method')
            ->selectRaw('method, COUNT(*) as total')
            ->groupBy('method')
            ->pluck('total', 'method');

        $labels = [];
        $data = [];

        foreach (ReportFilter::METHODS as $method) {
            $labels[] = match ($method) {
                'qr' => 'QR',
                'face' => 'Khuôn mặt',
                'gps' => 'GPS',
                default => 'Thủ công',
            };
            $data[] = (int) ($counts[$method] ?? 0);
        }

        return ['labels' => $labels, 'data' => $data];
    }

    /**
     * Báo cáo AI (hạng mục 7.3): tỷ lệ khớp mặt & tỷ lệ liveness thất bại.
     *
     * @return array{attempts: int, matched: int, match_rate: float, avg_similarity: float|null, liveness_passed: int, liveness_failed: int, liveness_failure_rate: float|null}
     */
    public function aiMetrics(Organization $organization, ReportFilter $filter): array
    {
        $query = AiInferenceLog::query()
            ->where('organization_id', $organization->getKey());

        if ($filter->from !== null) {
            $query->where('created_at', '>=', $filter->from);
        }

        if ($filter->to !== null) {
            $query->where('created_at', '<=', $filter->to);
        }

        if ($filter->memberId !== null) {
            $query->where('member_id', $filter->memberId);
        }

        $rows = $query->get(['matched', 'similarity', 'liveness_passed']);

        $attempts = $rows->count();
        $matched = $rows->where('matched', true)->count();
        $livenessPassed = $rows->where('liveness_passed', true)->count();
        $livenessFailed = $rows->where('liveness_passed', false)->count();

        $similarities = $rows
            ->filter(fn ($row): bool => $row->similarity !== null)
            ->map(fn ($row): float => (float) $row->similarity);

        return [
            'attempts' => $attempts,
            'matched' => $matched,
            'match_rate' => $attempts > 0 ? round(($matched / $attempts) * 100, 1) : 0.0,
            'avg_similarity' => $similarities->isNotEmpty() ? round($similarities->avg(), 4) : null,
            'liveness_passed' => $livenessPassed,
            'liveness_failed' => $livenessFailed,
            'liveness_failure_rate' => ($livenessPassed + $livenessFailed) > 0
                ? round(($livenessFailed / ($livenessPassed + $livenessFailed)) * 100, 1)
                : null,
        ];
    }

    /**
     * Danh sách bản ghi chi tiết theo bộ lọc (dùng cho export Excel).
     *
     * @return EloquentCollection<int, AttendanceRecord>
     */
    public function records(Organization $organization, ReportFilter $filter, int $limit = 5000): EloquentCollection
    {
        return $this->recordQuery($organization, $filter)
            ->with(['session.class', 'session.teachingCourse', 'member'])
            ->orderBy('attendance_records.checked_in_at')
            ->orderBy('attendance_records.id')
            ->limit($limit)
            ->get();
    }

    /**
     * Truy vấn gốc cho bảng `attendance_records` đã áp bộ lọc.
     *
     * @return Builder<AttendanceRecord>
     */
    protected function recordQuery(Organization $organization, ReportFilter $filter): Builder
    {
        $query = AttendanceRecord::query()
            ->where('attendance_records.organization_id', $organization->getKey());

        if ($filter->from !== null) {
            $query->where(function ($inner) use ($filter): void {
                $inner->where('attendance_records.checked_in_at', '>=', $filter->from)
                    ->orWhere(function ($fallback) use ($filter): void {
                        $fallback->whereNull('attendance_records.checked_in_at')
                            ->where('attendance_records.created_at', '>=', $filter->from);
                    });
            });
        }

        if ($filter->to !== null) {
            $query->where(function ($inner) use ($filter): void {
                $inner->where('attendance_records.checked_in_at', '<=', $filter->to)
                    ->orWhere(function ($fallback) use ($filter): void {
                        $fallback->whereNull('attendance_records.checked_in_at')
                            ->where('attendance_records.created_at', '<=', $filter->to);
                    });
            });
        }

        if ($filter->status !== null) {
            $query->where('attendance_records.status', $filter->status);
        }

        if ($filter->method !== null) {
            $query->where('attendance_records.method', $filter->method);
        }

        if ($filter->memberId !== null) {
            $query->where('attendance_records.member_id', $filter->memberId);
        }

        // Phạm vi quyền: giới hạn theo đơn vị / thành viên được phép xem.
        if ($filter->departmentIds !== null) {
            $query->whereIn(
                'attendance_records.member_id',
                OrganizationMember::query()
                    ->select('id')
                    ->where('organization_id', $organization->getKey())
                    ->whereIn('department_id', $filter->departmentIds)
            );
        }

        if ($filter->memberIds !== null) {
            $query->whereIn('attendance_records.member_id', $filter->memberIds);
        }

        if ($filter->departmentId !== null) {
            $query->whereIn(
                'attendance_records.member_id',
                OrganizationMember::query()
                    ->select('id')
                    ->where('organization_id', $organization->getKey())
                    ->where('department_id', $filter->departmentId)
            );
        }

        if ($filter->classId !== null) {
            $query->whereIn(
                'attendance_records.session_id',
                AttendanceSession::query()
                    ->select('id')
                    ->where('organization_id', $organization->getKey())
                    ->where('class_id', $filter->classId)
            );
        }

        // Lọc theo KHÓA HỌC của giảng viên (phiên mở từ khóa học).
        if ($filter->teachingCourseId !== null) {
            $query->whereIn(
                'attendance_records.session_id',
                AttendanceSession::query()
                    ->select('id')
                    ->where('organization_id', $organization->getKey())
                    ->where('teaching_course_id', $filter->teachingCourseId)
            );
        }

        // Lọc theo GIẢNG VIÊN — gồm mọi khóa học giảng viên đó phụ trách.
        if ($filter->teacherId !== null) {
            $query->whereIn(
                'attendance_records.session_id',
                AttendanceSession::query()
                    ->select('id')
                    ->where('organization_id', $organization->getKey())
                    ->whereIn('teaching_course_id', TeachingCourse::query()
                        ->select('id')
                        ->where('organization_id', $organization->getKey())
                        ->where('teacher_member_id', $filter->teacherId))
            );
        }

        return $query;
    }

    /**
     * Truy vấn gốc cho bảng `attendance_sessions` đã áp bộ lọc.
     */
    protected function sessionQuery(Organization $organization, ReportFilter $filter): Builder
    {
        $query = AttendanceSession::query()
            ->where('organization_id', $organization->getKey());

        if ($filter->from !== null) {
            $query->where('session_date', '>=', $filter->from->toDateString());
        }

        if ($filter->to !== null) {
            $query->where('session_date', '<=', $filter->to->toDateString());
        }

        if ($filter->classId !== null) {
            $query->where('class_id', $filter->classId);
        }

        if ($filter->teachingCourseId !== null) {
            $query->where('teaching_course_id', $filter->teachingCourseId);
        }

        if ($filter->teacherId !== null) {
            $query->whereIn('teaching_course_id', TeachingCourse::query()
                ->select('id')
                ->where('organization_id', $organization->getKey())
                ->where('teacher_member_id', $filter->teacherId));
        }

        if ($filter->departmentIds !== null || $filter->departmentId !== null) {
            $departmentIds = $filter->departmentIds ?? [$filter->departmentId];

            $query->whereIn('class_id', ClassRoom::query()
                ->select('id')
                ->where('organization_id', $organization->getKey())
                ->whereIn('department_id', $departmentIds));
        }

        return $query;
    }

    /**
     * Truy vấn gốc cho bảng `organization_members` đã áp bộ lọc.
     */
    protected function memberQuery(Organization $organization, ReportFilter $filter): Builder
    {
        $query = OrganizationMember::query()
            ->where('organization_id', $organization->getKey());

        if ($filter->departmentIds !== null) {
            $query->whereIn('department_id', $filter->departmentIds);
        }

        if ($filter->departmentId !== null) {
            $query->where('department_id', $filter->departmentId);
        }

        if ($filter->memberIds !== null) {
            $query->whereIn('id', $filter->memberIds);
        }

        if ($filter->memberId !== null) {
            $query->where('id', $filter->memberId);
        }

        if ($filter->classId !== null) {
            $query->whereIn('id', ClassRoom::query()
                ->select('members.member_id')
                ->join('class_members', 'class_members.class_id', '=', 'classes.id')
                ->where('classes.id', $filter->classId));
        }

        // Thành viên tham gia khóa học (gom từ nhiều lớp).
        if ($filter->teachingCourseId !== null) {
            $query->whereIn('id', TeachingCourseMember::query()
                ->select('member_id')
                ->where('teaching_course_id', $filter->teachingCourseId));
        }

        if ($filter->teacherId !== null) {
            $query->whereIn('id', TeachingCourseMember::query()
                ->select('teaching_course_members.member_id')
                ->join('teaching_courses', 'teaching_courses.id', '=', 'teaching_course_members.teaching_course_id')
                ->where('teaching_courses.organization_id', $organization->getKey())
                ->where('teaching_courses.teacher_member_id', $filter->teacherId));
        }

        return $query;
    }

    /**
     * Danh sách đơn vị dùng cho bộ lọc.
     *
     * @return Collection<int, Department>
     */
    public function departments(Organization $organization): Collection
    {
        return Department::query()
            ->where('organization_id', $organization->getKey())
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * Danh sách lớp dùng cho bộ lọc.
     *
     * @return Collection<int, ClassRoom>
     */
    public function classes(Organization $organization): Collection
    {
        return ClassRoom::query()
            ->where('organization_id', $organization->getKey())
            ->orderBy('name')
            ->get();
    }

    /**
     * Danh sách KHÓA HỌC (khóa học của giảng viên) dùng cho bộ lọc.
     *
     * @return Collection<int, TeachingCourse>
     */
    public function teachingCourses(Organization $organization): Collection
    {
        return TeachingCourse::query()
            ->where('organization_id', $organization->getKey())
            ->orderBy('name')
            ->get();
    }

    /**
     * Danh sách GIẢNG VIÊN (người dạy) dùng cho bộ lọc.
     *
     * @return Collection<int, OrganizationMember>
     */
    public function teachers(Organization $organization): Collection
    {
        return OrganizationMember::query()
            ->where('organization_id', $organization->getKey())
            ->whereIn('id', TeachingCourse::query()
                ->select('teacher_member_id')
                ->where('organization_id', $organization->getKey()))
            ->orderBy('full_name')
            ->get();
    }

    /**
     * Khoảng thời gian mặc định khi không có bộ lọc (30 ngày gần nhất).
     */
    public function defaultRange(): array
    {
        $to = now()->endOfDay();
        $from = $to->copy()->subDays(29)->startOfDay();

        return ['from' => $from, 'to' => $to];
    }
}
