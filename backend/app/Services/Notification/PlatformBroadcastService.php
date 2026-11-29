<?php

namespace App\Services\Notification;

use App\Models\Organization;
use App\Models\PlatformNotification;
use App\Models\PlatformNotificationDelivery;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Phát thông báo nền tảng tới nhóm người dùng trong tổ chức (GĐ8 — hạng mục 8.7).
 *
 * Khác với `PlatformNotification` (thông báo "broadcast" hiển thị ở khu vực
 * nền tảng), cơ chế này **gửi thông báo vào hộp thư của từng người dùng**
 * trong ứng dụng (kênh `database`) và ghi vết để không gửi trùng.
 *
 * Nhóm đối tượng được định nghĩa bằng `audience`:
 *  - `all`             : mọi thành viên của tổ chức.
 *  - `admins`          : chủ tổ chức (org-owner).
 *  - `staff`           : giảng viên / nhân sự / trưởng đơn vị.
 *  - `students`        : sinh viên, học viên, nhân viên.
 *  - `custom:<role>`   : theo slug vai trò cụ thể.
 */
class PlatformBroadcastService
{
    public function __construct(
        protected NotificationService $notifications,
    ) {}

    /**
     * Phát thông báo cho một nhóm người dùng trong tổ chức.
     *
     * @param  array<int, string>  $roles  giới hạn theo slug vai trò (rỗng = mọi vai trò)
     * @return int số người dùng đã nhận
     */
    public function broadcast(
        Organization $organization,
        string $title,
        string $body,
        string $severity = 'info',
        array $roles = [],
        ?string $actionUrl = null,
    ): int {
        $userIds = $this->resolveAudience($organization, $roles);

        if ($userIds === []) {
            return 0;
        }

        $notification = DB::transaction(function () use ($organization, $title, $body, $severity, $userIds, $actionUrl): PlatformNotification {
            $notification = PlatformNotification::query()->create([
                'title' => $title,
                'body' => $body,
                'severity' => in_array($severity, ['info', 'warning', 'critical'], true) ? $severity : 'info',
                'audience' => 'organization:'.$organization->getKey(),
                'status' => 'published',
                'published_at' => now(),
                'metadata_json' => ['organization_id' => $organization->getKey()],
            ]);

            foreach ($userIds as $userId) {
                PlatformNotificationDelivery::query()->create([
                    'platform_notification_id' => $notification->getKey(),
                    'organization_id' => $organization->getKey(),
                    'user_id' => $userId,
                    'delivered_at' => now(),
                ]);

                $this->notifications->notify(
                    $organization,
                    $userId,
                    'platform.broadcast',
                    $title,
                    $body,
                    $actionUrl,
                    $severity,
                    ['platform_notification_id' => $notification->getKey()]
                );
            }

            return $notification;
        });

        return count($userIds);
    }

    /**
     * Phát thông báo tới nhiều tổ chức cùng lúc.
     *
     * @param  array<int, int>  $organizationIds
     * @return int tổng số người dùng đã nhận
     */
    public function broadcastToOrganizations(
        array $organizationIds,
        string $title,
        string $body,
        string $severity = 'info',
        array $roles = [],
    ): int {
        $delivered = 0;

        foreach ($organizationIds as $organizationId) {
            $organization = Organization::query()->find($organizationId);

            if ($organization === null || $organization->status !== Organization::STATUS_ACTIVE) {
                continue;
            }

            $delivered += $this->broadcast($organization, $title, $body, $severity, $roles);
        }

        return $delivered;
    }

    /**
     * Xác định danh sách user id thuộc nhóm đối tượng.
     *
     * @param  array<int, string>  $roles
     * @return array<int, int>
     */
    public function resolveAudience(Organization $organization, array $roles = []): array
    {
        $query = User::query()
            ->where('organization_id', $organization->getKey())
            ->where('is_platform_admin', false);

        if ($roles !== []) {
            $query->whereHas('roles', function ($builder) use ($roles): void {
                $builder->whereIn('slug', $roles);
            });
        }

        return $query->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Số người dùng đã nhận & chưa đọc một thông báo.
     */
    public function unreadCount(PlatformNotification $notification): int
    {
        return PlatformNotificationDelivery::query()
            ->where('platform_notification_id', $notification->getKey())
            ->whereNull('read_at')
            ->count();
    }
}
