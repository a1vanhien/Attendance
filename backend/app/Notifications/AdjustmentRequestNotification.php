<?php

namespace App\Notifications;

use App\Models\AdjustmentRequest;
use App\Services\Notification\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/**
 * Thông báo cho yêu cầu điều chỉnh (GĐ6 — hạng mục 6.5 & 6.6).
 *
 * Kênh: `database` (thông báo trong ứng dụng) + `mail` (gửi email nếu có
 * cấu hình mailer; mặc định mailer `log` trong môi trường phát triển).
 */
class AdjustmentRequestNotification extends Notification
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public AdjustmentRequest $adjustmentRequest,
        public string $outcome,
        public ?string $note = null,
    ) {}

    /**
     * Kênh gửi.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * Dữ liệu thông báo trong ứng dụng.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $request = $this->adjustmentRequest;

        return [
            'adjustment_request_id' => $request->getKey(),
            'outcome' => $this->outcome,
            'requested_status' => $request->requested_status,
            'final_status' => $request->final_status,
            'was_adjusted' => $request->wasAdjusted(),
            'current_status' => $request->current_status,
            'reason' => $request->reason,
            'review_note' => $this->note,
        ];
    }

    /**
     * Nội dung email.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $request = $this->adjustmentRequest;

        $subject = $this->outcome === 'approved'
            ? 'Yêu cầu điều chỉnh điểm danh đã được duyệt'
            : 'Yêu cầu điều chỉnh điểm danh bị từ chối';

        $message = (new MailMessage)
            ->subject($subject)
            ->greeting('Xin chào '.$notifiable->name.'!')
            ->line('Lý do yêu cầu: '.$request->reason)
            ->line('Trạng thái đề xuất: '.AdjustmentRequest::attendanceStatusLabel($request->requested_status));

        if ($this->outcome === 'approved' && $request->appliedStatus() !== null) {
            $message->line('Trạng thái cuối cùng: '.AdjustmentRequest::attendanceStatusLabel($request->appliedStatus()));

            if ($request->wasAdjusted()) {
                $message->line('Giáo viên đã điều chỉnh trạng thái so với đề xuất của bạn.');
            }
        }

        if ($this->note !== null && trim($this->note) !== '') {
            $message->line('Ý kiến xét duyệt: '.$this->note);
        }

        return $message->line('Trạng thái hiện tại: '.AdjustmentRequest::statusLabel($this->outcome));
    }

    /**
     * Gửi thông báo cho người duyệt trong tổ chức.
     */
    public static function sendToReviewers(AdjustmentRequest $request, int $userId): void
    {
        app(NotificationService::class)->notify(
            (int) $request->organization_id,
            $userId,
            'adjustment.request.created',
            'Có yêu cầu điều chỉnh mới',
            'Thành viên '.$request->member?->full_name.' yêu cầu đổi trạng thái điểm danh sang "'
                .AdjustmentRequest::attendanceStatusLabel($request->requested_status).'".',
            route('organization.adjustments.show', $request),
            'warning',
            ['adjustment_request_id' => $request->getKey()],
        );
    }

    /**
     * Gửi kết quả xét duyệt cho thành viên gửi yêu cầu.
     */
    public static function sendToMember(AdjustmentRequest $request, int $userId, string $outcome, ?string $note): void
    {
        $title = $outcome === 'approved'
            ? 'Yêu cầu điều chỉnh đã được duyệt'
            : 'Yêu cầu điều chỉnh bị từ chối';

        $body = $outcome === 'approved'
            ? 'Kết quả điểm danh của bạn đã được cập nhật thành "'
                .AdjustmentRequest::attendanceStatusLabel((string) $request->appliedStatus()).'".'
                .($request->wasAdjusted() ? ' Giáo viên đã điều chỉnh khác với đề xuất của bạn.' : '')
            : 'Yêu cầu điều chỉnh của bạn đã bị từ chối.'.($note !== null ? ' Lý do: '.$note : '');

        app(NotificationService::class)->notify(
            (int) $request->organization_id,
            $userId,
            'adjustment.request.'.$outcome,
            $title,
            $body,
            route('member.adjustments.index'),
            $outcome === 'approved' ? 'info' : 'warning',
            ['adjustment_request_id' => $request->getKey()],
        );
    }
}
