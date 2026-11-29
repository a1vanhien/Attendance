<?php

namespace App\Support\Vertical;

use App\Models\Organization;

/**
 * Bộ định nghĩa các "vertical" (nhóm nghiệp vụ) của nền tảng.
 *
 * Hệ thống có 3 nhóm nghiệp vụ được mở cho đăng ký công khai:
 *
 *   1. Tổ chức chung  — doanh nghiệp, trung tâm đào tạo, tổ chức phi lợi nhuận…
 *   2. Trường Đại học — đại học, cao đẳng
 *   3. Trường phổ thông
 *
 * Mỗi loại tổ chức (`organizations.type`) ánh xạ về một vertical; vertical
 * quyết định nhãn hiển thị và các module được bật (Khóa học / Lớp học / Học kỳ).
 *
 * "Loại thành viên" đã được gộp vào vai trò (`roles.member_kind`) — vertical
 * không còn quyết định loại thành viên hay vai trò mặc định nữa.
 */
final class OrganizationVertical
{
    public const KEY_ORGANIZATION = 'organization';

    public const KEY_UNIVERSITY = 'university';

    public const KEY_SCHOOL = 'school';

    /**
     * Map `organizations.type` → vertical key.
     *
     * @var array<string, string>
     */
    private const TYPE_MAP = [
        Organization::TYPE_SCHOOL => self::KEY_SCHOOL,
        Organization::TYPE_UNIVERSITY => self::KEY_UNIVERSITY,
        Organization::TYPE_COLLEGE => self::KEY_UNIVERSITY,
        Organization::TYPE_TRAINING_CENTER => self::KEY_ORGANIZATION,
        Organization::TYPE_COMPANY => self::KEY_ORGANIZATION,
        Organization::TYPE_OTHER => self::KEY_ORGANIZATION,
    ];

    /**
     * Các loại tổ chức mở cho đăng ký công khai (3 lựa chọn).
     *
     * @return array<int, string>
     */
    public static function registrationTypes(): array
    {
        return [
            Organization::TYPE_OTHER,
            Organization::TYPE_UNIVERSITY,
            Organization::TYPE_SCHOOL,
        ];
    }

    /**
     * Hồ sơ vertical của một tổ chức.
     */
    public static function for(Organization $organization): VerticalProfile
    {
        return self::forType((string) $organization->type);
    }

    /**
     * Hồ sơ vertical theo loại tổ chức.
     */
    public static function forType(?string $type): VerticalProfile
    {
        $key = self::TYPE_MAP[$type ?? ''] ?? self::KEY_ORGANIZATION;

        return match ($key) {
            self::KEY_SCHOOL => self::school(),
            self::KEY_UNIVERSITY => self::university(),
            default => self::organization(),
        };
    }

    /**
     * Vertical "Tổ chức chung" — doanh nghiệp / trung tâm đào tạo.
     */
    public static function organization(): VerticalProfile
    {
        return new VerticalProfile(
            key: self::KEY_ORGANIZATION,
            label: 'Tổ chức chung',
            studentLabel: 'Nhân viên',
            teacherLabel: 'Nhân sự',
            managerLabel: 'Quản lý',
            staffLabel: 'Nhân viên',
            classLabel: 'Tổ nhóm',
            unitLabel: 'Phòng ban',
            courseLabel: 'Chuyên đề',
            termLabel: 'Kỳ làm việc',
            yearLabel: 'Năm làm việc',
            hasCourses: false,
            hasClasses: false,
            hasTerms: false,
            departmentTypes: [
                'faculty' => 'Phòng ban / Khối',
                'department' => 'Bộ phận',
                'division' => 'Ban / Chi nhánh',
                'team' => 'Nhóm / Đội',
            ],
            courseTypes: [],
        );
    }

    /**
     * Vertical "Trường Đại học" — đại học / cao đẳng.
     */
    public static function university(): VerticalProfile
    {
        return new VerticalProfile(
            key: self::KEY_UNIVERSITY,
            label: 'Trường Đại học',
            studentLabel: 'Sinh viên',
            teacherLabel: 'Giảng viên',
            managerLabel: 'Trưởng khoa',
            staffLabel: 'Cán bộ',
            classLabel: 'Lớp',
            unitLabel: 'Khoa',
            courseLabel: 'Học phần',
            termLabel: 'Học kỳ',
            yearLabel: 'Năm học',
            hasCourses: true,
            hasClasses: true,
            hasTerms: true,
            departmentTypes: [
                'faculty' => 'Khoa',
                'department' => 'Bộ môn',
                'division' => 'Ban / Trung tâm',
                'team' => 'Nhóm nghiên cứu',
            ],
            courseTypes: [
                'subject' => 'Học phần',
                'course' => 'Chương trình đào tạo',
                'program' => 'Ngành / Chuyên ngành',
            ],
        );
    }

    /**
     * Vertical "Trường phổ thông".
     */
    public static function school(): VerticalProfile
    {
        return new VerticalProfile(
            key: self::KEY_SCHOOL,
            label: 'Trường phổ thông',
            studentLabel: 'Học sinh',
            teacherLabel: 'Giáo viên',
            managerLabel: 'Hiệu trưởng',
            staffLabel: 'Cán bộ',
            classLabel: 'Lớp',
            unitLabel: 'Khối',
            courseLabel: 'Môn học',
            termLabel: 'Học kỳ',
            yearLabel: 'Năm học',
            hasCourses: true,
            hasClasses: true,
            hasTerms: true,
            departmentTypes: [
                'faculty' => 'Khối',
                'department' => 'Bộ môn',
                'division' => 'Tổ chuyên môn',
                'team' => 'Nhóm lớp',
            ],
            courseTypes: [
                'subject' => 'Môn học',
            ],
        );
    }

    /**
     * Nhãn hiển thị của loại tổ chức trong form đăng ký.
     */
    public static function labelFor(?string $type): string
    {
        return match ($type) {
            Organization::TYPE_SCHOOL => 'Trường phổ thông',
            Organization::TYPE_UNIVERSITY => 'Trường Đại học',
            Organization::TYPE_COLLEGE => 'Trường Cao đẳng',
            Organization::TYPE_TRAINING_CENTER => 'Trung tâm đào tạo',
            Organization::TYPE_COMPANY => 'Doanh nghiệp',
            Organization::TYPE_OTHER => 'Tổ chức chung',
            default => '—',
        };
    }

    /**
     * Mô tả ngắn giúp người đăng ký hiểu loại tổ chức đang chọn.
     */
    public static function descriptionFor(?string $type): string
    {
        return match (self::forType($type)->key) {
            self::KEY_SCHOOL => 'Trường phổ thông: quản lý Khối – Lớp, môn học theo học kỳ, giáo viên chủ nhiệm và học sinh điểm danh trên lớp.',
            self::KEY_UNIVERSITY => 'Trường đại học / cao đẳng: quản lý Khoa – Lớp, học phần theo học kỳ, giảng viên phụ trách lớp và sinh viên điểm danh.',
            default => 'Tổ chức chung (doanh nghiệp, trung tâm đào tạo…): quản lý Phòng ban – Nhóm, nhân viên và quản lý điểm danh theo ca.',
        };
    }

    /**
     * Cấu hình mặc định (`settings_json`) của tổ chức mới theo vertical.
     *
     * @return array<string, mixed>
     */
    public static function defaultSettings(?string $type): array
    {
        $vertical = self::forType($type);

        return [
            'vertical' => $vertical->key,
            'education_level' => $vertical->key === self::KEY_ORGANIZATION ? null : $vertical->key,
            'allow_teacher_self_service' => $vertical->key !== self::KEY_ORGANIZATION,
            'has_courses' => $vertical->hasCourses,
            'has_classes' => $vertical->hasClasses,
            'has_terms' => $vertical->hasTerms,
        ];
    }
}
