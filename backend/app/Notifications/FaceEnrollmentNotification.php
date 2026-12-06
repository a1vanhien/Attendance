<?php

namespace App\Notifications;

use App\Models\FaceTemplate;
use App\Services\Notification\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/**
 * Thông báo trạng thái đăng ký / duyệt khuôn mặt cho SINH VIÊN.
 *
 * Kênh: `database` (hộp thư trong ứng dụng) + `mail` (nếu có mailer).
 *
 * Ba sự kiện được thông báo:
 *   - `pending`  : đăng ký thành công, đang chờ giảng viên xác minh.
 *   - `approved` : giảng viên đã xác minh → dùng để điểm danh được.
 *   - `rejected` : giảng viên đã từ chối → phải đăng ký lại.
 */
class FaceEnrollmentNotification extends Notification
{
    use Queueable;
    use SerializesModels;

    /**
     * @param  string  $outcome  'pending' | 'approved' | 'rejected'
     */
    public function __construct(
        public FaceTemplate $template,
        public string $outcome,
        public ?string $reason = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'face_template_id' => $this->template->getKey(),
            'outcome' => $this->outcome,
            'approval_status' => $this->template->approval_status,
            'reason' => $this->reason,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject($this->title())
            ->greeting('Xin chào '.$notifiable->name.'!')
            ->line($this->body());

        if ($this->reason !== null && trim($this->reason) !== '') {
            $message->line('Lý do: '.$this->reason);
        }

        return $message;
    }

    /**
     * Tiêu đề thông báo.
     */
    public function title(): string
    {
        return match ($this->outcome) {
            'approved' => 'Khuôn mặt đã được duyệt',
            'rejected' => 'Khuôn mặt bị từ chối',
            default => 'Đăng ký khuôn mặt thành công — chờ duyệt',
        };
    }

    /**
     * Nội dung thông báo.
     */
    public function body(): string
    {
        return match ($this->outcome) {
            'approved' => 'Khuôn mặt của bạn đã được giảng viên xác minh. '
                .'Bạn có thể dùng khuôn mặt để điểm danh từ bây giờ.',
            'rejected' => 'Khuôn mặt của bạn đã bị từ chối. '
                .'Vui lòng chụp lại khi chất lượng ảnh tốt hơn rồi đăng ký lại.',
            default => 'Bạn đã đăng ký khuôn mặt thành công. Hệ thống đang chờ giảng viên '
                .'xác minh — bạn sẽ nhận được thông báo ngay khi có kết quả. '
                .'Trong lúc chờ, bạn chưa thể điểm danh bằng khuôn mặt.',
        };
    }

    /**
     * Gửi thông báo cho sinh viên khi đăng ký xong (đang chờ duyệt).
     */
    public static function sendPending(FaceTemplate $template, int $userId): void
    {
        self::send($template, $userId, 'pending');
    }

    /**
     * Gửi thông báo cho sinh viên khi giảng viên duyệt / từ chối.
     */
    public static function sendReviewResult(FaceTemplate $template, int $userId, bool $approved, ?string $reason = null): void
    {
        self::send($template, $userId, $approved ? 'approved' : 'rejected', $reason);
    }

    /**
     * Gửi thông báo vào hộp thư trong ứng dụng.
     */
    protected static function send(FaceTemplate $template, int $userId, string $outcome, ?string $reason = null): void
    {
        $notification = new self($template, $outcome, $reason);

        app(NotificationService::class)->notify(
            (int) $template->organization_id,
            $userId,
            'biometric.face.'.$outcome,
            $notification->title(),
            $notification->body(),
            route('organization.biometric.face.index'),
            $outcome === 'rejected' ? 'warning' : 'info',
            [
                'face_template_id' => $template->getKey(),
                'outcome' => $outcome,
            ],
        );
    }
}
