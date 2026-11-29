<?php

namespace App\Events;

use App\Models\AttendanceRecord;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Sự kiện phát sóng realtime khi có bản ghi điểm danh mới (GĐ5 — 5.5).
 *
 * Dùng `ShouldBroadcastNow` để sự kiện được phát sóng **đồng bộ** ngay trong
 * request (không cần worker queue), giúp độ trễ realtime < 2s theo yêu cầu
 * của GĐ5. Với hệ thống tải cao có thể chuyển sang `ShouldBroadcast` +
 * queue `realtime` để giảm tải web server.
 *
 * Kênh: `private-organization.{organizationId}` và
 *      `private-attendance.session.{sessionId}`.
 */
class RecordCheckedIn implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public AttendanceRecord $record,
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('organization.'.$this->record->organization_id),
            new PrivateChannel('attendance.session.'.$this->record->session_id),
        ];
    }

    /**
     * Tên sự kiện phát ra cho client.
     */
    public function broadcastAs(): string
    {
        return 'record.checked-in';
    }

    /**
     * Dữ liệu gửi kèm cho client.
     */
    public function broadcastWith(): array
    {
        $session = $this->record->session;
        $member = $this->record->member;

        return [
            'record_id' => $this->record->getKey(),
            'session_id' => $this->record->session_id,
            'organization_id' => $this->record->organization_id,
            'member_id' => $this->record->member_id,
            'member_name' => $member?->full_name,
            'member_code' => $member?->member_code,
            'status' => $this->record->status,
            'method' => $this->record->method,
            'source' => $this->record->source,
            'note' => $this->record->note,
            'checked_in_at' => $this->record->checked_in_at?->toIso8601String(),
            'session_title' => $session?->title,
            'session_code' => $session?->session_code,
        ];
    }
}
