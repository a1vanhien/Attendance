<?php

namespace App\Services\Organization;

use App\Models\ClassRoom;
use App\Models\Organization;
use App\Models\OrganizationProfile;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Cấu hình phạm vi lớp học mà giảng viên được gom sinh viên vào khóa học.
 *
 * Cấu hình nằm trong `organization_profiles.settings_json` — dùng chung cơ chế
 * với `ClassAssignmentPolicy` (không cần migration mới).
 *
 * Ba chế độ:
 *   - `assigned` (mặc định): giảng viên chỉ gom sinh viên từ lớp được phân
 *     công phụ trách. An toàn nhất — tránh lấy nhầm danh sách sinh viên.
 *   - `all`               : giảng viên gom được từ MỌI lớp của tổ chức.
 *   - `custom`            : chỉ gom được từ một danh sách lớp cụ thể do
 *     tổ chức chọn (quản trị tổ chức cấu hình ở tab "Cài đặt" → "Cấu trúc").
 *
 * Quản trị tổ chức (`organization.members.manage`) LUÔN thấy tất cả lớp.
 */
class TeachingCourseEnrollmentPolicy
{
    /**
     * Key cấu hình trong `organization_profiles.settings_json`.
     */
    public const SETTING_KEY = 'teaching_course_enrollment_scope';

    /**
     * Key danh sách lớp cụ thể (chế độ `custom`).
     */
    public const SETTING_CLASS_IDS = 'teaching_course_enrollment_class_ids';

    /**
     * Chế độ mặc định.
     */
    public const DEFAULT_SCOPE = 'assigned';

    /**
     * Tất cả các chế độ hợp lệ.
     *
     * @return array<int, string>
     */
    public static function scopes(): array
    {
        return ['assigned', 'all', 'custom'];
    }

    /**
     * Nhãn tiếng Việt của chế độ.
     */
    public static function scopeLabel(?string $scope): string
    {
        return match ($scope) {
            'assigned' => 'Lớp được phân công phụ trách',
            'all' => 'Tất cả lớp của tổ chức',
            'custom' => 'Danh sách lớp do tổ chức chọn',
            default => '—',
        };
    }

    /**
     * Mô tả chi tiết chế độ (hiển thị cạnh label trong form cài đặt).
     */
    public static function scopeDescription(?string $scope): string
    {
        return match ($scope) {
            'assigned' => 'Giảng viên chỉ gom sinh viên từ những lớp được phân công phụ trách.',
            'all' => 'Giảng viên gom được sinh viên từ mọi lớp trong tổ chức.',
            'custom' => 'Chỉ gom sinh viên từ các lớp được tổ chức chọn ở trang cài đặt.',
            default => '—',
        };
    }

    /**
     * Đọc chế độ hiện tại của tổ chức.
     */
    public function scope(Organization $organization): string
    {
        $settings = $this->settings($organization);

        $value = $settings[self::SETTING_KEY] ?? null;

        if (! is_string($value) || ! in_array($value, self::scopes(), true)) {
            return self::DEFAULT_SCOPE;
        }

        return $value;
    }

    /**
     * Lưu chế độ + danh sách lớp tùy chọn.
     *
     * @param  array<int, int>  $classIds
     */
    public function save(Organization $organization, string $scope, array $classIds = []): void
    {
        $profile = $this->profile($organization);

        $settings = $profile->settings_json ?? [];

        $settings[self::SETTING_KEY] = in_array($scope, self::scopes(), true)
            ? $scope
            : self::DEFAULT_SCOPE;

        $settings[self::SETTING_CLASS_IDS] = array_values(array_unique(array_map(
            'intval',
            $classIds
        )));

        $profile->settings_json = $settings;
        $profile->save();
    }

    /**
     * Danh sách lớp giảng viên được gom sinh viên theo cấu hình của tổ chức.
     *
     * @return Collection<int, ClassRoom>
     */
    public function assignableClasses(User $user, Organization $organization): Collection
    {
        $query = ClassRoom::query()
            ->where('organization_id', $organization->getKey())
            ->orderBy('name');

        // Quản trị tổ chức luôn thấy tất cả.
        if ($user->can('organization.members.manage')) {
            return $query->get();
        }

        $memberId = $user->member?->getKey();

        if ($memberId === null) {
            return collect();
        }

        $scope = $this->scope($organization);

        if ($scope === 'all') {
            return $query->get();
        }

        if ($scope === 'custom') {
            $classIds = $this->customClassIds($organization);

            if ($classIds === []) {
                return collect();
            }

            return $query->whereIn('id', $classIds)->get();
        }

        // 'assigned': chỉ lớp được phân công phụ trách.
        return $query
            ->whereHas('teachingAssignments', fn ($q) => $q->where('member_id', $memberId))
            ->get();
    }

    /**
     * Danh sách id lớp cấu hình cho chế độ `custom`.
     *
     * @return array<int, int>
     */
    public function customClassIds(Organization $organization): array
    {
        $settings = $this->settings($organization);

        $value = $settings[self::SETTING_CLASS_IDS] ?? [];

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', array_filter(
            $value,
            fn ($item): bool => is_numeric($item)
        ))));
    }

    /**
     * Toàn bộ lớp của tổ chức (dùng cho form cấu hình `custom`).
     *
     * @return Collection<int, ClassRoom>
     */
    public function allClasses(Organization $organization): Collection
    {
        return ClassRoom::query()
            ->where('organization_id', $organization->getKey())
            ->orderBy('name')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    protected function settings(Organization $organization): array
    {
        $settings = $organization->profile()->first()?->settings_json ?? [];

        return is_array($settings) ? $settings : [];
    }

    protected function profile(Organization $organization): OrganizationProfile
    {
        $profile = $organization->profile()->first();

        if ($profile !== null) {
            return $profile;
        }

        return new OrganizationProfile([
            'organization_id' => $organization->getKey(),
            'primary_color' => '#1e3a8a',
            'secondary_color' => '#2563eb',
        ]);
    }
}
