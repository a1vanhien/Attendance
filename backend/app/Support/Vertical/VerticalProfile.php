<?php

namespace App\Support\Vertical;

/**
 * Hồ sơ "vertical" của một tổ chức.
 *
 * Vertical là nhóm nghiệp vụ quyết định toàn bộ nhãn giao diện, cấu trúc
 * dữ liệu và tính năng được bật:
 *
 *   - `organization` — Doanh nghiệp / Trung tâm đào tạo / tổ chức chung:
 *     nhân viên + quản lý, cơ cấu Phòng ban, không có Lớp học / Khóa học.
 *   - `university`   — Trường đại học / Cao đẳng: sinh viên + giảng viên,
 *     Khoa / Viện → Lớp gắn Học phần, Năm học, Học kỳ.
 *   - `school`       — Trường phổ thông: học sinh + giáo viên,
 *     Khối → Lớp gắn Môn học, Năm học, Học kỳ.
 *
 * Đây là value object bất biến — được tạo một lần và truyền xuống view /
 * service để tránh việc mỗi nơi tự hardcode nhãn.
 */
final class VerticalProfile
{
    /**
     * @param  string  $key  Khóa vertical.
     * @param  array<string, string>  $departmentTypes  Map loại đơn vị → nhãn.
     * @param  array<string, string>  $courseTypes  Map loại khóa học → nhãn.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $studentLabel,
        public readonly string $teacherLabel,
        public readonly string $managerLabel,
        public readonly string $staffLabel,
        public readonly string $classLabel,
        public readonly string $unitLabel,
        public readonly string $courseLabel,
        public readonly string $termLabel,
        public readonly string $yearLabel,
        public readonly bool $hasCourses,
        public readonly bool $hasClasses,
        public readonly bool $hasTerms,
        public readonly array $departmentTypes,
        public readonly array $courseTypes,
    ) {}

    /**
     * Danh sách loại đơn vị (phòng ban / khoa / khối) kèm nhãn.
     *
     * @return array<string, string>
     */
    public function departmentTypes(): array
    {
        return $this->departmentTypes;
    }

    /**
     * Danh sách loại khóa học / môn học kèm nhãn.
     *
     * @return array<string, string>
     */
    public function courseTypes(): array
    {
        return $this->courseTypes;
    }
}
