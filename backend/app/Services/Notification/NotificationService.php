<?php

namespace App\Services\Notification;

use App\Models\Notification;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Gửi thông báo trong ứng dụng (hạng mục 6.6).
 *
 * Thông báo được lưu vào bảng `notifications` (kênh `database`). Frontend
 * cổng thành viên đọc danh sách này, đánh dấu đã đọc / chưa đọc và
 * deep-link tới `action_url`.
 */
class NotificationService
{
    /**
     * Tạo một thông báo cho một người dùng.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function notify(
        Organization|int $organization,
        ?int $userId,
        string $type,
        string $title,
        string $body,
        ?string $actionUrl = null,
        string $severity = 'info',
        array $metadata = [],
    ): Notification {
        $organizationId = $organization instanceof Organization
            ? (int) $organization->getKey()
            : (int) $organization;

        return DB::transaction(function () use ($organizationId, $userId, $type, $title, $body, $actionUrl, $severity, $metadata): Notification {
            return Notification::query()->create([
                'organization_id' => $organizationId,
                'user_id' => $userId,
                'type' => $type,
                'title' => Str::limit($title, 190, ''),
                'body' => $body,
                'action_url' => $actionUrl !== null ? Str::limit($actionUrl, 255, '') : null,
                'severity' => in_array($severity, ['info', 'warning', 'critical'], true) ? $severity : 'info',
                'metadata_json' => $metadata === [] ? null : $metadata,
            ]);
        });
    }

    /**
     * Số thông báo chưa đọc của người dùng.
     */
    public function unreadCount(Organization|int $organization, int $userId): int
    {
        $organizationId = $organization instanceof Organization
            ? (int) $organization->getKey()
            : (int) $organization;

        return Notification::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->count();
    }

    /**
     * Đánh dấu đã đọc.
     */
    public function markAsRead(Organization|int $organization, int $userId, int $notificationId): bool
    {
        $organizationId = $organization instanceof Organization
            ? (int) $organization->getKey()
            : (int) $organization;

        return Notification::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->whereKey($notificationId)
            ->update(['read_at' => now()]) > 0;
    }

    /**
     * Đánh dấu đã đọc toàn bộ.
     */
    public function markAllAsRead(Organization|int $organization, int $userId): int
    {
        $organizationId = $organization instanceof Organization
            ? (int) $organization->getKey()
            : (int) $organization;

        return Notification::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
