<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Bộ lọc báo cáo (GĐ7 — hạng mục 7.1).
 *
 * Được tạo từ query string của trang báo cáo, dùng chung cho:
 * - `ReportService` (truy vấn tổng hợp),
 * - `TabReportExportService` (xuất Excel/PDF theo đúng bộ lọc đang chọn),
 * - `ReportController` (hiển thị lại bộ lọc trên form).
 *
 * Bộ lọc luôn được chuẩn hoá: khoảng thời gian có `from <= to`, giá trị rỗng
 * được chuyển thành `null` để truy vấn không áp điều kiện thừa.
 *
 * Mô hình dữ liệu của báo cáo:
 * - LỚP (`classes`)          — lớp học do tổ chức tạo, có giáo viên chủ nhiệm.
 * - KHÓA (`course_programs`) — khóa học của trường; lớp học thuộc 1 khóa.
 * - KHÓA HỌC (`teaching_courses`) — khóa học do giảng viên quản lý, gom sinh
 * viên từ NHIỀU lớp; một giảng viên có thể dạy NHIỀU khóa học.
 * - PHIÊN (`attendance_sessions`) — mở từ lớp HOẶC từ khóa học.
*/
final class ReportFilter
{
    public const STATUSES = ['present', 'late', 'absent', 'excused', 'pending'];

    public const METHODS = ['face', 'gps', 'manual'];

    /**
     * Các tiêu chí thống kê (gom nhóm bản ghi điểm danh).
    */
    public const GROUP_BY = ['department', 'class', 'course_program', 'session'];

    /**
     * @param  array<int, int>  $departmentIds  các đơn vị được phép xem (null = không giới hạn)
     * @param  array<int, int>  $memberIds  các thành viên được phép xem (null = không giới hạn)
    */
    public function __construct(
        public readonly ?Carbon $from = null,
        public readonly ?Carbon $to = null,
        public readonly ?int $departmentId = null,
        public readonly ?int $majorId = null,
        public readonly ?int $classId = null,
        public readonly ?int $teachingCourseId = null,
        public readonly ?int $teacherId = null,
        public readonly ?int $memberId = null,
        public readonly ?string $status = null,
        public readonly ?string $method = null,
        public readonly ?int $courseProgramId = null,
        public readonly ?int $courseId = null,
        public readonly ?string $groupBy = null,
        public readonly ?array $departmentIds = null,
        public readonly ?array $memberIds = null,
    ) {}

    /**
     * Tạo bộ lọc từ request (đã được validate trước đó).
    */
    public static function fromRequest(Request $request): self
    {
        $from = $request->filled('from')
            ? Carbon::parse((string) $request->input('from'))->startOfDay()
            : null;

        $to = $request->filled('to')
            ? Carbon::parse((string) $request->input('to'))->endOfDay()
            : null;

        // Nếu người dùng nhập ngược (from > to) thì hoán đổi cho nhau.
        if ($from !== null && $to !== null && $from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return new self(
            from: $from,
            to: $to,
            departmentId: self::intOrNull($request->input('department_id')),
            majorId: self::intOrNull($request->input('major_id')),
            classId: self::intOrNull($request->input('class_id')),
            teachingCourseId: self::intOrNull($request->input('teaching_course_id')),
            teacherId: self::intOrNull($request->input('teacher_id')),
            memberId: self::intOrNull($request->input('member_id')),
            status: self::stringOrNull($request->input('status')),
            method: self::stringOrNull($request->input('method')),
            courseProgramId: self::intOrNull($request->input('course_program_id')),
            courseId: self::intOrNull($request->input('course_id')),
            groupBy: self::stringOrNull($request->input('group_by')),
        );
    }

    /**
     * Bản sao đã giới hạn theo phạm vi quyền của người dùng.
     *
     * @param  array<int, int>|null  $departmentIds
     * @param  array<int, int>|null  $memberIds
    */
    public function withScope(?array $departmentIds, ?array $memberIds): self
    {
        return new self(
            from: $this->from,
            to: $this->to,
            departmentId: $this->departmentId,
            majorId: $this->majorId,
            classId: $this->classId,
            teachingCourseId: $this->teachingCourseId,
            teacherId: $this->teacherId,
            memberId: $this->memberId,
            status: $this->status,
            method: $this->method,
            courseProgramId: $this->courseProgramId,
            courseId: $this->courseId,
            groupBy: $this->groupBy,
            departmentIds: $departmentIds,
            memberIds: $memberIds,
        );
    }

    /**
     * Quy tắc validate dùng cho form báo cáo.
     *
     * @return array<string, array<int, mixed>>
    */
    public static function validationRules(): array
    {
        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'department_id' => ['nullable', 'integer'],
            'major_id' => ['nullable', 'integer'],
            'class_id' => ['nullable', 'integer'],
            'teaching_course_id' => ['nullable', 'integer'],
            'teacher_id' => ['nullable', 'integer'],
            'member_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'method' => ['nullable', Rule::in(self::METHODS)],
            'course_program_id' => ['nullable', 'integer'],
            'course_id' => ['nullable', 'integer'],
            'group_by' => ['nullable', Rule::in(self::GROUP_BY)],
        ];
    }

    /**
     * Nhãn tiếng Việt cho các trường bộ lọc.
     *
     * @return array<string, string>
    */
    public static function validationAttributes(): array
    {
        return [
            'from' => 'từ ngày',
            'to' => 'đến ngày',
            'department_id' => 'đơn vị',
            'major_id' => 'ngành',
            'class_id' => 'lớp',
            'teaching_course_id' => 'khóa học',
            'teacher_id' => 'giảng viên',
            'member_id' => 'thành viên',
            'status' => 'trạng thái',
            'method' => 'phương thức',
            'course_program_id' => 'khóa',
            'course_id' => 'học phần',
            'group_by' => 'tiêu chí thống kê',
        ];
    }

    /**
     * Tham số để tái tạo lại URL có bộ lọc.
     *
     * @return array<string, mixed>
    */
    public function toQuery(): array
    {
        return array_filter([
            'from' => $this->from?->toDateString(),
            'to' => $this->to?->toDateString(),
            'department_id' => $this->departmentId,
            'major_id' => $this->majorId,
            'class_id' => $this->classId,
            'teaching_course_id' => $this->teachingCourseId,
            'teacher_id' => $this->teacherId,
            'member_id' => $this->memberId,
            'status' => $this->status,
            'method' => $this->method,
            'course_program_id' => $this->courseProgramId,
            'course_id' => $this->courseId,
            'group_by' => $this->groupBy,
        ], fn ($value): bool => $value !== null && $value !== '');
    }

    /**
     * Bộ lọc dạng mảng để lưu vào `export_jobs.filters_json`.
     *
     * @return array<string, mixed>
    */
    public function toArray(): array
    {
        return [
            'from' => $this->from?->toDateString(),
            'to' => $this->to?->toDateString(),
            'department_id' => $this->departmentId,
            'major_id' => $this->majorId,
            'class_id' => $this->classId,
            'teaching_course_id' => $this->teachingCourseId,
            'teacher_id' => $this->teacherId,
            'member_id' => $this->memberId,
            'status' => $this->status,
            'method' => $this->method,
            'course_program_id' => $this->courseProgramId,
            'course_id' => $this->courseId,
            'group_by' => $this->groupBy,
        ];
    }

    /**
     * Dựng lại bộ lọc từ dữ liệu đã lưu (job export chạy sau).
     *
     * @param  array<string, mixed>  $data
    */
    public static function fromArray(array $data): self
    {
        return new self(
            from: ! empty($data['from']) ? Carbon::parse((string) $data['from'])->startOfDay() : null,
            to: ! empty($data['to']) ? Carbon::parse((string) $data['to'])->endOfDay() : null,
            departmentId: isset($data['department_id']) ? (int) $data['department_id'] : null,
            majorId: isset($data['major_id']) ? (int) $data['major_id'] : null,
            classId: isset($data['class_id']) ? (int) $data['class_id'] : null,
            teachingCourseId: isset($data['teaching_course_id']) ? (int) $data['teaching_course_id'] : null,
            teacherId: isset($data['teacher_id']) ? (int) $data['teacher_id'] : null,
            memberId: isset($data['member_id']) ? (int) $data['member_id'] : null,
            status: ! empty($data['status']) ? (string) $data['status'] : null,
            method: ! empty($data['method']) ? (string) $data['method'] : null,
            courseProgramId: isset($data['course_program_id']) ? (int) $data['course_program_id'] : null,
            courseId: isset($data['course_id']) ? (int) $data['course_id'] : null,
            groupBy: ! empty($data['group_by']) ? (string) $data['group_by'] : null,
        );
    }

    protected static function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return (int) $value;
    }

    protected static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }
}
