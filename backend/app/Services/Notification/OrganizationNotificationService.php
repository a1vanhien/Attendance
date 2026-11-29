<?php

namespace App\Services\Notification;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Gửi thông báo nội bộ của tổ chức tới nhóm thành viên (GĐ9 — bổ sung).
 *
 * Khác với `PlatformBroadcastService` (Super Admin phát từ nền tảng xuống),
 * service này cho QUẢN TRỊ TỔ CHỨC tự gửi thông báo tới thành viên của
 * tổ chức mình — ví dụ thông báo thay đổi lịch điểm danh, nhắc nhở hồ sơ.
 *
 * Nhóm đối tượng được chọn theo nhóm người (`member_kind`) hoặc theo slug vai trò.
 */
class OrganizationNotificationService
{
    public function __construct(
        protected NotificationService $notifications,
    ) {}

    /**
     * Gửi thông báo tới nhóm người dùng trong tổ chức.
     *
     * @param  array<int, string>  $memberKinds  nhóm người (student / teacher / staff)
     * @param  array<int, string>  $roleSlugs  slug vai trò
     * @return int số người dùng đã nhận
     */
    public function broadcast(
        Organization $organization,
        string $title,
        string $body,
        string $severity = 'info',
        array $memberKinds = [],
        array $roleSlugs = [],
        ?string $actionUrl = null,
    ): int {
        $userIds = $this->resolveAudience($organization, $memberKinds, $roleSlugs);

        if ($userIds === []) {
            return 0;
        }

        foreach ($userIds as $userId) {
            $this->notifications->notify(
                $organization,
                $userId,
                'organization.broadcast',
                $title,
                $body,
                $actionUrl,
                $severity,
            );
        }

        return count($userIds);
    }

    /**
     * Xác định danh sách user id thuộc nhóm đối tượng.
     *
     * @param  array<int, string>  $memberKinds
     * @param  array<int, string>  $roleSlugs
     * @return array<int, int>
     */
    public function resolveAudience(
        Organization $organization,
        array $memberKinds = [],
        array $roleSlugs = [],
    ): array {
        $query = User::query()
            ->where('organization_id', $organization->getKey())
            ->where('is_platform_admin', false);

        // Lọc theo nhóm người (student / teacher / staff) của vai trò.
        if ($memberKinds !== []) {
            $query->whereHas('member', function ($builder) use ($memberKinds): void {
                $builder->whereHas('role', fn ($roleQuery) => $roleQuery->whereIn('member_kind', $memberKinds));
            });
        }

        // Lọc theo slug vai trò.
        if ($roleSlugs !== []) {
            $query->whereHas('roles', function ($builder) use ($roleSlugs): void {
                $builder->whereIn('slug', $roleSlugs);
            });
        }

        return $query->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Các nhóm đối tượng có sẵn để chọn.
     *
     * @return array<string, array{label: string, member_kinds: array<int, string>}>
     */
    public function audienceGroups(): array
    {
        return [
            'all' => [
                'label' => 'Tất cả thành viên',
                'member_kinds' => [],
            ],
            'students' => [
                'label' => 'Sinh viên / Học viên',
                'member_kinds' => ['student'],
            ],
            'lecturers' => [
                'label' => 'Giảng viên / Trưởng đơn vị',
                'member_kinds' => ['teacher'],
            ],
            'staff' => [
                'label' => 'Nhân sự / Quản lý',
                'member_kinds' => ['staff'],
            ],
        ];
    }

    /**
     * Vai trò có sẵn trong tổ chức (để chọn theo slug).
     *
     * @return Collection<int, Role>
     */
    public function roles(Organization $organization)
    {
        return Role::query()
            ->where('organization_id', $organization->getKey())
            ->orderByDesc('hierarchy_level')
            ->orderBy('name')
            ->get();
    }
}
