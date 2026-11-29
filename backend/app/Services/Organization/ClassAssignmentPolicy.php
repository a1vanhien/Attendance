<?php

namespace App\Services\Organization;

use App\Models\Organization;
use App\Models\OrganizationProfile;

/**
 * Cấu hình giới hạn lớp phụ trách cho giảng viên.
 *
 * Mỗi giảng viên chỉ được phụ trách tối đa N lớp — N do tổ chức cấu hình
 * trong tab "Cài đặt tổ chức" → "Cấu trúc" (mặc định: 1).
 *
 * Ngược lại, mỗi LỚP có thể có tối đa M giảng viên chủ nhiệm / phụ trách —
 * M cũng do tổ chức cấu hình (mặc định: 1).
 *
 * Cấu hình được lưu trong `organization_profiles.settings_json` (cùng chỗ
 * với cờ `avatar_auto_from_face`) — không cần migration mới.
 */
class ClassAssignmentPolicy
{
    /**
     * Key cấu hình trong `organization_profiles.settings_json`.
     */
    public const SETTING_KEY = 'max_classes_per_teacher';

    /**
     * Key cấu hình số giảng viên chủ nhiệm tối đa mỗi lớp trong
     * `organization_profiles.settings_json`.
     */
    public const SETTING_MAX_TEACHERS_PER_CLASS = 'max_teachers_per_class';

    /**
     * Giá trị mặc định khi tổ chức chưa cấu hình.
     */
    public const DEFAULT_MAX = 1;

    /**
     * Giá trị tối đa cho phép cấu hình.
     */
    public const MAX_ALLOWED = 50;

    /**
     * Giá trị tối đa cho phép cấu hình số giảng viên mỗi lớp.
     */
    public const MAX_TEACHERS_PER_CLASS_ALLOWED = 10;

    /**
     * Số lớp tối đa mà 1 giảng viên được phụ trách.
     *
     * Đọc trực tiếp qua quan hệ để tránh cache cũ.
     */
    public function maxClassesPerTeacher(Organization $organization): int
    {
        $settings = $organization->profile()->first()?->settings_json ?? [];

        $value = is_array($settings) ? ($settings[self::SETTING_KEY] ?? null) : null;

        if (! is_numeric($value)) {
            return self::DEFAULT_MAX;
        }

        return max(1, min(self::MAX_ALLOWED, (int) $value));
    }

    /**
     * Lưu cấu hình số lớp tối đa.
     */
    public function setMaxClassesPerTeacher(Organization $organization, int $max): void
    {
        $profile = $organization->profile()->first();

        if ($profile === null) {
            $profile = new OrganizationProfile([
                'organization_id' => $organization->getKey(),
                'primary_color' => '#1e3a8a',
                'secondary_color' => '#2563eb',
            ]);
        }

        $settings = $profile->settings_json ?? [];
        $settings[self::SETTING_KEY] = max(1, min(self::MAX_ALLOWED, $max));

        $profile->settings_json = $settings;
        $profile->save();
    }

    /**
     * Số giảng viên chủ nhiệm / phụ trách TỐI ĐA mà 1 lớp được có.
     *
     * Mặc định là 1 — tổ chức có thể cấu hình trong tab "Cài đặt tổ chức"
     * → "Cấu trúc" (cho phép 1 lớp có nhiều giảng viên chủ nhiệm).
     */
    public function maxTeachersPerClass(Organization $organization): int
    {
        $settings = $organization->profile()->first()?->settings_json ?? [];

        $value = is_array($settings) ? ($settings[self::SETTING_MAX_TEACHERS_PER_CLASS] ?? null) : null;

        if (! is_numeric($value)) {
            return self::DEFAULT_MAX;
        }

        return max(1, min(self::MAX_TEACHERS_PER_CLASS_ALLOWED, (int) $value));
    }

    /**
     * Lưu cấu hình số giảng viên chủ nhiệm tối đa mỗi lớp.
     */
    public function setMaxTeachersPerClass(Organization $organization, int $max): void
    {
        $profile = $organization->profile()->first();

        if ($profile === null) {
            $profile = new OrganizationProfile([
                'organization_id' => $organization->getKey(),
                'primary_color' => '#1e3a8a',
                'secondary_color' => '#2563eb',
            ]);
        }

        $settings = $profile->settings_json ?? [];
        $settings[self::SETTING_MAX_TEACHERS_PER_CLASS] = max(
            1,
            min(self::MAX_TEACHERS_PER_CLASS_ALLOWED, $max)
        );

        $profile->settings_json = $settings;
        $profile->save();
    }

    /**
     * Kiểm tra giảng viên có vượt quá giới hạn lớp phụ trách không.
     *
     * @param  int  $count  Số lớp đang được chọn.
     * @return string|null Thông báo lỗi, hoặc `null` nếu hợp lệ.
     */
    public function validateCount(Organization $organization, int $count): ?string
    {
        $max = $this->maxClassesPerTeacher($organization);

        if ($count <= $max) {
            return null;
        }

        return 'Mỗi '.$organization->vertical()->teacherLabel.' chỉ được phụ trách tối đa '
            .$max.' lớp. Bạn đã chọn '.$count.' lớp.';
    }

    /**
     * Kiểm tra sinh viên có vượt quá giới hạn lớp không.
     *
     * Mỗi sinh viên chỉ thuộc **1 lớp** — có thể học nhiều học phần trong
     * lớp đó, nhưng không thuộc 2 lớp cùng lúc.
     *
     * @param  int  $count  Số lớp đang được chọn.
     * @return string|null Thông báo lỗi, hoặc `null` nếu hợp lệ.
     */
    public function validateStudentClassCount(int $count): ?string
    {
        if ($count <= 1) {
            return null;
        }

        return 'Mỗi sinh viên chỉ được thuộc 1 lớp. Bạn đã chọn '.$count.' lớp.';
    }

    /**
     * Kiểm tra số giảng viên chủ nhiệm của lớp có vượt quá giới hạn không.
     *
     * @param  int  $count  Số giảng viên đang phụ trách lớp (đã tính cả người mới).
     * @return string|null Thông báo lỗi, hoặc `null` nếu hợp lệ.
     */
    public function validateClassTeacherCount(Organization $organization, int $count): ?string
    {
        $max = $this->maxTeachersPerClass($organization);

        if ($count <= $max) {
            return null;
        }

        return 'Mỗi lớp chỉ được có tối đa '.$max.' '
            .strtolower($organization->vertical()->teacherLabel)
            .' đồng chủ nhiệm. Lớp này đã đủ '.$max.' người.';
    }
}
