<?php

namespace App\Services\Report;

use App\Models\AiInferenceLog;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassRoom;
use App\Models\Course;
use App\Models\CourseProgram;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\TeachingCourse;
use App\Models\TeachingCourseMember;
use App\Support\AttendanceStatusLabels;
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
 * LỚP       — lớp học do tổ chức tạo (có giáo viên chủ nhiệm).
 * KHÓA HỌC  — khóa học do giảng viên quản lý; gom sinh viên từ NHIỀU
 * lớp (`teaching_course_members.source_class_id`), nên một
 * khóa học có thể chứa sinh viên của nhiều lớp khác nhau.
 * Một giảng viên có thể dạy NHIỀU khóa học.
 * PHIÊN     — mở từ lớp HOẶC từ khóa học.
 *
 * Báo cáo AI (hạng mục 7.3) được tính từ `ai_inference_logs` — chỉ đọc
 * metadata, không đọc ảnh.
*/
class ReportService
{
    /**
     * Gom số đếm theo trạng thái mà KHÔNG làm mất dữ liệu.
     *
     * `pluck('total', 'status')` GIỮ ĐÈ khi cùng một status xuất hiện ở
     * nhiều dòng (ví dụ giảng viên dạy 2 khóa → 2 dòng `present`) → sai số.
     * Hàm này gom thành `status => [total1, total2, ...]` để cộng dồn.
     *
     * @param  \Illuminate\Support\Collection<int, mixed>  $rows
     * @return \Illuminate\Support\Collection<string, array<int, int>>
     */
    protected function countByStatus($rows)
    {
        return $rows
            ->groupBy('status')
            ->map(fn ($group): array => $group->map(fn ($row): int => (int) $row->total)->all());
    }

    /**
     * Chuẩn hoá số đếm theo trạng thái thành các nhóm hiển thị.
     *
     * - `present`  → ĐÚNG GIỜ
     * - `late`     → ĐI MUỘN
     * - `absent`   → VẮNG MẶT (gộp cả vắng KHÔNG phép + vắng CÓ phép)
     * - `excused`  → VẮNG CÓ PHÉP (chi tiết riêng)
     * - `pending`  → CHƯA ĐIỂM DANH
     *
     * `concluded` = đúng giờ + đi muộn + vắng mặt (KHÔNG tính chưa điểm danh)
     * → dùng làm mẫu số cho tỷ lệ có mặt.
     *
     * `$counts` là map `status => total`. Do một nhóm có thể gồm NHIỀU dòng
     * (ví dụ giảng viên dạy 2 khóa, mỗi khóa có bản ghi `present` riêng),
     * các giá trị trùng status được CỘNG DỒN — không giữ đè như `pluck`.
     *
     * @param  \Illuminate\Support\Collection<string, int|array<int, int>>  $counts
     * @return array{present: int, late: int, absent: int, absent_without_permission: int, excused: int, pending: int, total: int, concluded: int, attendance_rate: float}
     */
    protected function composeCounts($counts): array
    {
        // Cộng dồn mọi giá trị của cùng một status (pluck giữ đè → mất dữ liệu).
        $sum = function (string $status) use ($counts): int {
            $value = $counts[$status] ?? 0;

            if (is_array($value)) {
                return (int) array_sum($value);
            }

            return (int) $value;
        };

        $present = $sum('present');
        $late = $sum('late');
        $absentWithoutPermission = $sum('absent');
        $excused = $sum('excused');
        $pending = $sum('pending');

        // "Vắng mặt" = không phép + có phép.
        $absent = $absentWithoutPermission + $excused;

        $concluded = $present + $late + $absent;

        return [
            'present' => $present,
            'late' => $late,
            'absent' => $absent,
            'absent_without_permission' => $absentWithoutPermission,
            'excused' => $excused,
            'pending' => $pending,
            'total' => $present + $late + $absentWithoutPermission + $excused + $pending,
            'concluded' => $concluded,
            'attendance_rate' => $concluded > 0 ? round((($present + $late) / $concluded)   * 100, 1) : 0.0,
        ];
    }

    /**
     * Tổng quan: số phiên, số bản ghi, tỷ lệ đúng giờ.
     *
     * @return array{total_sessions: int, total_records: int, present: int, late: int, absent: int, absent_without_permission: int, excused: int, pending: int, attendance_rate: float, total_members: int, avg_similarity: float|null, liveness_failure_rate: float|null}
    */
    public function overview(Organization $organization, ReportFilter $filter): array
    {
        $counts = $this->recordQuery($organization, $filter)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $stats = $this->composeCounts($counts);

        $totalSessions = $this->sessionQuery($organization, $filter)->count();

        $ai = $this->aiMetrics($organization, $filter);

        return [
            'total_sessions' => $totalSessions,
            'total_records' => $stats['total'],
            'present' => $stats['present'],
            'late' => $stats['late'],
            'absent' => $stats['absent'],
            'absent_without_permission' => $stats['absent_without_permission'],
            'excused' => $stats['excused'],
            'pending' => $stats['pending'],
            'attendance_rate' => $stats['attendance_rate'],
            'total_members' => $this->memberQuery($organization, $filter)->count(),
            'avg_similarity' => $ai['avg_similarity'],
            'liveness_failure_rate' => $ai['liveness_failure_rate'],
        ];
    }

    /**
     * Chuỗi dữ liệu theo ngày — dùng vẽ biểu đồ cột / đường.
     *
     * `absent` = vắng KHÔNG phép; `excused` = vắng CÓ phép.
     *
     * @return array{labels: array<int, string>, present: array<int, int>, late: array<int, int>, absent: array<int, int>, excused: array<int, int>, rate: array<int, float>}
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
        $excused = [];
        $rate = [];

        for ($offset = 0; $offset < $days; $offset++) {
            $date = $from->copy()->addDays($offset);
            $key = $date->toDateString();

            $dayRows = $rows->get($key, collect());

            $dayPresent = $dayRows->where('status', 'present')->count();
            $dayLate = $dayRows->where('status', 'late')->count();
            $dayAbsent = $dayRows->where('status', 'absent')->count();
            $dayExcused = $dayRows->where('status', 'excused')->count();

            // "Vắng mặt" = không phép + có phép.
            $dayAbsentTotal = $dayAbsent + $dayExcused;

            $concluded = $dayPresent + $dayLate + $dayAbsentTotal;

            $labels[] = $date->format('d/m');
            $present[] = $dayPresent;
            $late[] = $dayLate;
            $absent[] = $dayAbsent;
            $excused[] = $dayExcused;
            $rate[] = $concluded > 0 ? round((($dayPresent + $dayLate) / $concluded)   * 100, 1) : 0.0;
        }

        return [
            'labels' => $labels,
            'present' => $present,
            'late' => $late,
            'absent' => $absent,
            'excused' => $excused,
            'rate' => $rate,
        ];
    }

    /**
     * Tổng hợp theo đơn vị (khoa / phòng ban).
     *
     * @return array<int, array{id: int, name: string, code: string, total: int, present: int, late: int, absent: int, absent_without_permission: int, excused: int, attendance_rate: float}>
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
            $stats = $this->composeCounts($this->countByStatus($departmentRows));

            $first = $departmentRows->first();

            $result[] = [
                'id' => (int) $departmentId,
                'name' => (string) $first->department_name,
                'code' => (string) $first->department_code,
                'total' => $stats['total'],
                'present' => $stats['present'],
                'late' => $stats['late'],
                'absent' => $stats['absent'],
                'absent_without_permission' => $stats['absent_without_permission'],
                'excused' => $stats['excused'],
                'attendance_rate' => $stats['attendance_rate'],
            ];
        }

        usort($result, fn (array $a, array $b): int => $b['attendance_rate'] <=> $a['attendance_rate']);

        return $result;
    }

    /**
     * Tổng hợp theo lớp học.
     *
     * Phiên điểm danh KHÔNG gắn với lớp (danh sách sinh viên được chọn
     * thủ công) → nhóm theo LỚP CỦA SINH VIÊN thông qua bảng trung gian
     * `class_members`. Sinh viên chưa xếp lớp được gom nhóm "Chưa xếp lớp".
     *
     * @return array<int, array{id: int, name: string, code: string, total: int, present: int, late: int, absent: int, absent_without_permission: int, excused: int, attendance_rate: float}>
    */
    public function byClass(Organization $organization, ReportFilter $filter): array
    {
        $rows = $this->recordQuery($organization, $filter)
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.session_id')
            ->leftJoin('class_members', 'class_members.member_id', '=', 'attendance_records.member_id')
            ->leftJoin('classes', 'classes.id', '=', 'class_members.class_id')
            // Dùng ALIAS KHÁC (`sap_class_id`) cho cột nhóm: nếu đặt alias là
            // `class_id`, MySQL resolve nhầm thành cột `class_members.class_id`
            // (đã có trong FROM) → lỗi 1055 "isn't in GROUP BY".
            ->selectRaw('COALESCE(classes.id, 0) as sap_class_id, COALESCE(classes.name, "Chưa xếp lớp") as sap_class_name, COALESCE(classes.code, "-") as sap_class_code, attendance_records.status, COUNT(*) as total')
            ->groupBy('sap_class_id', 'sap_class_name', 'sap_class_code', 'attendance_records.status')
            ->get();

        $grouped = $rows->groupBy('sap_class_id');

        $result = [];

        foreach ($grouped as $classId => $classRows) {
            $stats = $this->composeCounts($this->countByStatus($classRows));

            $first = $classRows->first();

            $result[] = [
                'id' => (int) $classId,
                'name' => (string) $first->sap_class_name,
                'code' => (string) $first->sap_class_code,
                'total' => $stats['total'],
                'present' => $stats['present'],
                'late' => $stats['late'],
                'absent' => $stats['absent'],
                'absent_without_permission' => $stats['absent_without_permission'],
                'excused' => $stats['excused'],
                'attendance_rate' => $stats['attendance_rate'],
            ];
        }

        usort($result, fn (array $a, array $b): int => $b['attendance_rate'] <=> $a['attendance_rate']);

        return $result;
    }

    /**
     * Tổng hợp theo KHÓA HỌC (khóa học của giảng viên).
     *
     * Một khóa học gom sinh viên từ nhiều lớp nên tỷ lệ ở đây là tỷ lệ
     * đúng giờ của toàn bộ sinh viên trong khóa (không phải theo lớp).
     *
     * @return array<int, array{id: int, name: string, code: string, teacher: string|null, total: int, present: int, late: int, absent: int, attendance_rate: float}>
    */
    public function byTeachingCourse(Organization $organization, ReportFilter $filter): array
    {
        $rows = $this->recordQuery($organization, $filter)
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.session_id')
            ->join('teaching_courses', 'teaching_courses.id', '=', 'attendance_sessions.teaching_course_id')
            ->leftJoin('organization_members', 'organization_members.id', '=', 'teaching_courses.teacher_member_id')
            // GĐ9 (C-01): tên nằm ở bảng `users`.
            ->leftJoin('users', 'users.id', '=', 'organization_members.user_id')
            ->selectRaw('teaching_courses.id as course_id, teaching_courses.name as course_name, teaching_courses.code as course_code, users.name as teacher_name, attendance_records.status, COUNT(*) as total')
            ->groupBy('teaching_courses.id', 'teaching_courses.name', 'teaching_courses.code', 'users.name', 'attendance_records.status')
            ->get();

        $grouped = $rows->groupBy('course_id');

        $result = [];

        foreach ($grouped as $courseId => $courseRows) {
            $stats = $this->composeCounts($this->countByStatus($courseRows));

            $first = $courseRows->first();

            $result[] = [
                'id' => (int) $courseId,
                'name' => (string) $first->course_name,
                'code' => (string) $first->course_code,
                'teacher' => $first->teacher_name !== null ? (string) $first->teacher_name : null,
                'total' => $stats['total'],
                'present' => $stats['present'],
                'late' => $stats['late'],
                'absent' => $stats['absent'],
                'absent_without_permission' => $stats['absent_without_permission'],
                'excused' => $stats['excused'],
                'attendance_rate' => $stats['attendance_rate'],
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
            // GĐ9 (C-01): tên nằm ở bảng `users`.
            ->join('users', 'users.id', '=', 'organization_members.user_id')
            ->selectRaw('organization_members.id as teacher_id, users.name as teacher_name, organization_members.member_code as teacher_code, teaching_courses.id as course_id, attendance_records.status, COUNT(*) as total')
            ->groupBy('organization_members.id', 'users.name', 'organization_members.member_code', 'teaching_courses.id', 'attendance_records.status')
            ->get();

        $grouped = $rows->groupBy('teacher_id');

        $result = [];

        foreach ($grouped as $teacherId => $teacherRows) {
            $stats = $this->composeCounts($this->countByStatus($teacherRows));

            $first = $teacherRows->first();

            $result[] = [
                'id' => (int) $teacherId,
                'name' => (string) $first->teacher_name,
                'code' => (string) $first->teacher_code,
                // Số khóa học mà giảng viên đang dạy (có dữ liệu trong bộ lọc).
                'courses' => $teacherRows->pluck('course_id')->unique()->count(),
                'total' => $stats['total'],
                'present' => $stats['present'],
                'late' => $stats['late'],
                'absent' => $stats['absent'],
                'absent_without_permission' => $stats['absent_without_permission'],
                'excused' => $stats['excused'],
                'attendance_rate' => $stats['attendance_rate'],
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
            $stats = $this->composeCounts($this->countByStatus($classRows));

            $first = $classRows->first();

            $result[] = [
                'id' => (int) $classId,
                'name' => (string) $first->class_name,
                'code' => (string) $first->class_code,
                'students' => (int) $first->students,
                'total' => $stats['total'],
                'present' => $stats['present'],
                'late' => $stats['late'],
                'absent' => $stats['absent'],
                'absent_without_permission' => $stats['absent_without_permission'],
                'excused' => $stats['excused'],
                'attendance_rate' => $stats['attendance_rate'],
            ];
        }

        usort($result, fn (array $a, array $b): int => $b['attendance_rate'] <=> $a['attendance_rate']);

        return $result;
    }

    /**
     * Tổng hợp theo KHÓA (`course_programs` — khóa học của trường).
     *
     * Lớp học thuộc 1 khóa (`classes.course_program_id`) → mỗi bản ghi điểm
     * danh được quy về khóa của lớp mà sinh viên đang học.
     *
     * @return array<int, array{id: int, name: string, code: string, classes: int, students: int, total: int, present: int, late: int, absent: int, attendance_rate: float}>
    */
    public function byCourseProgram(Organization $organization, ReportFilter $filter): array
    {
        $rows = $this->recordQuery($organization, $filter)
            ->join('class_members', 'class_members.member_id', '=', 'attendance_records.member_id')
            ->join('classes', 'classes.id', '=', 'class_members.class_id')
            ->join('course_programs', 'course_programs.id', '=', 'classes.course_program_id')
            ->selectRaw('course_programs.id as program_id, course_programs.name as program_name, COUNT(DISTINCT classes.id) as classes, COUNT(DISTINCT class_members.member_id) as students, attendance_records.status, COUNT(*) as total')
            ->groupBy('course_programs.id', 'course_programs.name', 'attendance_records.status')
            ->get();

        $grouped = $rows->groupBy('program_id');

        $result = [];

        foreach ($grouped as $programId => $programRows) {
            $stats = $this->composeCounts($this->countByStatus($programRows));

            $first = $programRows->first();

            $result[] = [
                'id' => (int) $programId,
                'name' => (string) $first->program_name,
                'code' => 'KH'.str_pad((string) $programId, 3, '0', STR_PAD_LEFT),
                'classes' => (int) $first->classes,
                'students' => (int) $first->students,
                'total' => $stats['total'],
                'present' => $stats['present'],
                'late' => $stats['late'],
                'absent' => $stats['absent'],
                'absent_without_permission' => $stats['absent_without_permission'],
                'excused' => $stats['excused'],
                'attendance_rate' => $stats['attendance_rate'],
            ];
        }

        usort($result, fn (array $a, array $b): int => [$b['attendance_rate'], $b['total']] <=> [$a['attendance_rate'], $a['total']]);

        return $result;
    }

    /**
     * Tổng hợp theo PHIÊN HỌC (buổi điểm danh).
     *
     * Mỗi phiên là 1 buổi học — hiển thị tỷ lệ đúng giờ của riêng phiên đó.
     *
     * @return array<int, array{id: int, name: string, code: string, date: string|null, teacher: string|null, total: int, present: int, late: int, absent: int, attendance_rate: float}>
    */
    public function bySession(Organization $organization, ReportFilter $filter, int $limit = 300): array
    {
        $rows = $this->recordQuery($organization, $filter)
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.session_id')
            ->leftJoin('teaching_courses', 'teaching_courses.id', '=', 'attendance_sessions.teaching_course_id')
            ->leftJoin('organization_members', 'organization_members.id', '=', 'teaching_courses.teacher_member_id')
            // GĐ9 (C-01): tên nằm ở bảng `users`.
            ->leftJoin('users', 'users.id', '=', 'organization_members.user_id')
            ->selectRaw('attendance_sessions.id as session_id, attendance_sessions.title as session_title, attendance_sessions.session_code as session_code, attendance_sessions.session_date as session_date, users.name as teacher_name, attendance_records.status, COUNT(*) as total')
            ->groupBy('attendance_sessions.id', 'attendance_sessions.title', 'attendance_sessions.session_code', 'attendance_sessions.session_date', 'users.name', 'attendance_records.status')
            ->get();

        $grouped = $rows->groupBy('session_id');

        $result = [];

        foreach ($grouped as $sessionId => $sessionRows) {
            $stats = $this->composeCounts($this->countByStatus($sessionRows));

            $first = $sessionRows->first();

            $result[] = [
                'id' => (int) $sessionId,
                'name' => (string) ($first->session_title ?: ('Phiên '.$first->session_code)),
                'code' => (string) $first->session_code,
                'date' => $first->session_date !== null ? (string) $first->session_date : null,
                'teacher' => $first->teacher_name !== null ? (string) $first->teacher_name : null,
                'total' => $stats['total'],
                'present' => $stats['present'],
                'late' => $stats['late'],
                'absent' => $stats['absent'],
                'absent_without_permission' => $stats['absent_without_permission'],
                'excused' => $stats['excused'],
                'attendance_rate' => $stats['attendance_rate'],
            ];
        }

        usort($result, fn (array $a, array $b): int => [$b['date'], $b['id']] <=> [$a['date'], $a['id']]);

        return array_slice($result, 0, $limit);
    }

    /**
     * Tổng hợp TOÀN TRƯỜNG — 1 dòng duy nhất chứa số liệu tổng thể.
     *
     * @return array<int, array{id: int, name: string, code: string, total: int, present: int, late: int, absent: int, absent_without_permission: int, excused: int, pending: int, attendance_rate: float}>
    */
    public function byWholeOrganization(Organization $organization, ReportFilter $filter): array
    {
        $counts = $this->recordQuery($organization, $filter)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $stats = $this->composeCounts($counts);

        $totalSessions = $this->sessionQuery($organization, $filter)->count();
        $totalMembers = $this->memberQuery($organization, $filter)->count();

        return [[
            'id' => 0,
            'name' => 'Toàn trường',
            'code' => '—',
            'total' => $stats['total'],
            'present' => $stats['present'],
            'late' => $stats['late'],
            'absent' => $stats['absent'],
            'absent_without_permission' => $stats['absent_without_permission'],
            'excused' => $stats['excused'],
            'pending' => $stats['pending'],
            'total_sessions' => $totalSessions,
            'total_members' => $totalMembers,
            'attendance_rate' => $stats['attendance_rate'],
        ]];
    }

    /**
     * Tổng hợp theo thành viên (dùng cho bảng xếp hạng đúng giờ).
     *
     * @return array<int, array{id: int, name: string, code: string, department: string|null, total: int, present: int, late: int, absent: int, attendance_rate: float}>
    */
    public function byMember(Organization $organization, ReportFilter $filter, int $limit = 100): array
    {
        $rows = $this->recordQuery($organization, $filter)
            ->join('organization_members', 'organization_members.id', '=', 'attendance_records.member_id')
            ->leftJoin('departments', 'departments.id', '=', 'organization_members.department_id')
            // GĐ9 (C-01): tên nằm ở bảng `users`.
            ->join('users', 'users.id', '=', 'organization_members.user_id')
            ->selectRaw('organization_members.id as member_id, users.name as member_name, organization_members.member_code as member_code, departments.name as department_name, attendance_records.status, COUNT(*) as total')
            ->groupBy('organization_members.id', 'users.name', 'organization_members.member_code', 'departments.name', 'attendance_records.status')
            ->get();

        $grouped = $rows->groupBy('member_id');

        $result = [];

        foreach ($grouped as $memberId => $memberRows) {
            $stats = $this->composeCounts($this->countByStatus($memberRows));

            $first = $memberRows->first();

            $result[] = [
                'id' => (int) $memberId,
                'name' => (string) $first->member_name,
                'code' => (string) $first->member_code,
                'department' => $first->department_name !== null ? (string) $first->department_name : null,
                'total' => $stats['total'],
                'present' => $stats['present'],
                'late' => $stats['late'],
                'absent' => $stats['absent'],
                'absent_without_permission' => $stats['absent_without_permission'],
                'excused' => $stats['excused'],
                'attendance_rate' => $stats['attendance_rate'],
            ];
        }

        usort($result, fn (array $a, array $b): int => [$b['attendance_rate'], $b['total']] <=> [$a['attendance_rate'], $a['total']]);

        return array_slice($result, 0, $limit);
    }

    /**
     * Cơ cấu trạng thái — dùng vẽ biểu đồ tròn.
     *
     * Nhãn chuẩn hoá: Đúng giờ · Đi muộn · Vắng không phép ·
     * Vắng có phép · Chưa điểm danh.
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
            $labels[] = AttendanceStatusLabels::label($status);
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
            'match_rate' => $attempts > 0 ? round(($matched / $attempts)   * 100, 1) : 0.0,
            'avg_similarity' => $similarities->isNotEmpty() ? round($similarities->avg(), 4) : null,
            'liveness_passed' => $livenessPassed,
            'liveness_failed' => $livenessFailed,
            'liveness_failure_rate' => ($livenessPassed + $livenessFailed) > 0
                ? round(($livenessFailed / ($livenessPassed + $livenessFailed))   * 100, 1)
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
            ->with(['session.teachingCourse', 'member.classes'])
            ->orderBy('attendance_records.checked_in_at')
            ->orderBy('attendance_records.id')
            ->limit($limit)
            ->get();
    }

    /**
     * Id của toàn bộ hậu duệ của một đơn vị.
     *
     * @return Collection<int, int>
    */
    protected function descendantDepartmentIds(Organization $organization, Department $department): Collection
    {
        $all = Department::query()
            ->where('organization_id', $organization->getKey())
            ->get(['id', 'parent_id']);

        $result = collect();
        $queue = collect([$department->getKey()]);

        while ($queue->isNotEmpty()) {
            $current = $queue->shift();

            // `parent_id` không có cast → so sánh lỏng để không lệch kiểu.
            foreach ($all->filter(
                fn ($unit): bool => (int) $unit->parent_id === (int) $current
            )->pluck('id') as $childId) {
                if (! $result->contains($childId)) {
                    $result->push($childId);
                    $queue->push($childId);
                }
            }
        }

        return $result;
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

        // Lọc theo KHOA (faculty) / NGÀNH (major) / LỚP (class).
        //
        // MÔ HÌNH ĐƠN VỊ: Trường → Khoa → Ngành → Lớp.
        //
        // - 1 sinh viên thuộc **1 lớp**  → `department_id` = NGÀNH của lớp đó.
        // - 1 lớp thuộc **1 ngành**     → `classes.department_id`.
        // - 1 ngành thuộc **1 khoa**     → `departments.parent_id`.
        //
        // LƯU Ý:
        // - Chọn KHOA  → phải lấy KHOA + toàn bộ NGÀNH con (cây con), KHÔNG
        //   phải chỉ `department_id = <khoa>` (SV thuộc ngành sẽ bị bỏ sót).
        // - Chọn NGÀNH → lấy NGÀNH + các đơn vị con của ngành.
        // - Khoa / Ngành / Lớp là các cấp của CÙNG một chuỗi → chọn cấp sâu
        //   hơn thì THAY THẾ cấp nông hơn, KHÔNG cộng dồn (cộng dồn sẽ ra 0
        //   vì SV không thuộc đồng thời khoa và ngành).
        if ($filter->departmentId !== null || $filter->majorId !== null) {
            // Ngành thay thế Khoa (nằm sâu hơn trong cùng chuỗi).
            $rootId = $filter->majorId ?? $filter->departmentId;

            $unit = Department::query()
                ->where('organization_id', $organization->getKey())
                ->find((int) $rootId);

            $departmentIds = $unit === null
                ? []
                : array_values(array_unique(array_merge(
                    [$unit->getKey()],
                    $this->descendantDepartmentIds($organization, $unit)->all(),
                )));

            // Thành viên thuộc các đơn vị đã chọn (khoa → ngành).
            $memberIds = OrganizationMember::query()
                ->select('id')
                ->where('organization_id', $organization->getKey())
                ->whereIn('department_id', $departmentIds)
                ->pluck('id')
                ->all();

            $query->whereIn('attendance_records.member_id', $memberIds);
        }

        // Lọc theo LỚP CỦA SINH VIÊN (phiên điểm danh không gắn lớp).
        if ($filter->classId !== null) {
            $query->whereIn(
                'attendance_records.member_id',
                ClassRoom::query()
                    ->select('class_members.member_id')
                    ->join('class_members', 'class_members.class_id', '=', 'classes.id')
                    ->where('classes.id', $filter->classId)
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

        // Lọc theo KHÓA (course_program) — lớp học thuộc khóa nào.
        if ($filter->courseProgramId !== null) {
            $query->whereIn(
                'attendance_records.member_id',
                ClassRoom::query()
                    ->select('class_members.member_id')
                    ->join('class_members', 'class_members.class_id', '=', 'classes.id')
                    ->where('classes.course_program_id', $filter->courseProgramId)
            );
        }

        // Lọc theo HỌC PHẦN — học phần thuộc đơn vị nào.
        if ($filter->courseId !== null) {
            $query->whereIn(
                'attendance_records.member_id',
                OrganizationMember::query()
                    ->select('id')
                    ->where('organization_id', $organization->getKey())
                    ->whereIn('department_id', Course::query()
                        ->select('department_id')
                        ->where('organization_id', $organization->getKey())
                        ->where('id', $filter->courseId))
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

        // Lọc theo LỚP CỦA SINH VIÊN tham gia phiên (phiên không gắn lớp).
        if ($filter->classId !== null) {
            $query->whereExists(function ($exists) use ($filter): void {
                $exists->select('attendance_records.id')
                    ->from('attendance_records')
                    ->whereColumn('attendance_records.session_id', 'attendance_sessions.id')
                    ->whereExists(function ($member) use ($filter): void {
                        $member->select('class_members.id')
                            ->from('class_members')
                            ->whereColumn('class_members.member_id', 'attendance_records.member_id')
                            ->where('class_members.class_id', $filter->classId);
                    });
            });
        }

        if ($filter->teachingCourseId !== null) {
            $query->where('teaching_course_id', $filter->teachingCourseId);
        }

        // Lọc theo KHÓA (course_program) — lớp học thuộc khóa nào.
        if ($filter->courseProgramId !== null) {
            $query->whereExists(function ($exists) use ($filter): void {
                $exists->select('attendance_records.id')
                    ->from('attendance_records')
                    ->whereColumn('attendance_records.session_id', 'attendance_sessions.id')
                    ->whereExists(function ($member) use ($filter): void {
                        $member->select('class_members.id')
                            ->from('class_members')
                            ->join('classes', 'classes.id', '=', 'class_members.class_id')
                            ->whereColumn('class_members.member_id', 'attendance_records.member_id')
                            ->where('classes.course_program_id', $filter->courseProgramId);
                    });
            });
        }

        if ($filter->teacherId !== null) {
            $query->whereIn('teaching_course_id', TeachingCourse::query()
                ->select('id')
                ->where('organization_id', $organization->getKey())
                ->where('teacher_member_id', $filter->teacherId));
        }

        if ($filter->departmentIds !== null || $filter->departmentId !== null) {
            $departmentIds = $filter->departmentIds ?? [$filter->departmentId];

            // `attendance_sessions.class_id` đã bị gỡ → lọc phiên theo LỚP
            // CỦA SINH VIÊN tham gia (bảng trung gian `class_members`).
            $query->whereExists(function ($exists) use ($departmentIds): void {
                $exists->select('attendance_records.id')
                    ->from('attendance_records')
                    ->whereColumn('attendance_records.session_id', 'attendance_sessions.id')
                    ->whereExists(function ($member) use ($departmentIds): void {
                        $member->select('class_members.id')
                            ->from('class_members')
                            ->join('classes', 'classes.id', '=', 'class_members.class_id')
                            ->whereColumn('class_members.member_id', 'attendance_records.member_id')
                            ->whereIn('classes.department_id', $departmentIds);
                    });
            });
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
                ->select('class_members.member_id')
                ->join('class_members', 'class_members.class_id', '=', 'classes.id')
                ->where('classes.id', $filter->classId));
        }

        // Thành viên tham gia khóa học (gom từ nhiều lớp).
        if ($filter->teachingCourseId !== null) {
            $query->whereIn('id', TeachingCourseMember::query()
                ->select('member_id')
                ->where('teaching_course_id', $filter->teachingCourseId));
        }

        // Thành viên thuộc lớp của khóa (course_program).
        if ($filter->courseProgramId !== null) {
            $query->whereIn('id', ClassRoom::query()
                ->select('class_members.member_id')
                ->join('class_members', 'class_members.class_id', '=', 'classes.id')
                ->where('classes.course_program_id', $filter->courseProgramId));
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
     * Danh sách KHÓA (`course_programs`) dùng cho bộ lọc.
     *
     * @return Collection<int, CourseProgram>
    */
    public function coursePrograms(Organization $organization): Collection
    {
        return CourseProgram::query()
            ->where('organization_id', $organization->getKey())
            ->orderByDesc('start_date')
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
            ->orderBy(\App\Models\User::query()->select('name')->whereColumn('users.id', 'organization_members.user_id')->limit(1))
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
