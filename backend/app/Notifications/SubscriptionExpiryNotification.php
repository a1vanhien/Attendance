<?php

namespace App\Notifications;

use App\Models\Subscription;
use App\Services\Notification\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/**
 * Cảnh báo hết hạn thuê bao (GĐ8 — hạng mục 8.4).
 *
 * Kênh: `database` (hộp thư trong ứng dụng) + `mail`.
 *
 * Dùng cho cảnh báo trước hạn (7 / 3 / 1 ngày) và thông báo đã hết hạn.
 */
class SubscriptionExpiryNotification extends Notification
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public Subscription $subscription,
        public int $daysLeft,
        public bool $expired = false,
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
            'subscription_id' => $this->subscription->getKey(),
            'plan' => $this->subscription->plan?->name,
            'ends_at' => $this->subscription->ends_at?->toDateString(),
            'days_left' => $this->daysLeft,
            'expired' => $this->expired,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $planName = $this->subscription->plan?->name ?? 'gói dịch vụ';
        $endsAt = $this->subscription->ends_at
            ? Carbon::parse($this->subscription->ends_at)->format('d/m/Y')
            : '—';

        $subject = $this->expired
            ? 'Gói dịch vụ đã hết hạn'
            : 'Gói dịch vụ sắp hết hạn ('.$this->daysLeft.' ngày)';

        $message = (new MailMessage)
            ->subject($subject)
            ->greeting('Xin chào '.$notifiable->name.'!');

        if ($this->expired) {
            $message->line('Gói "'.$planName.'" của tổ chức đã hết hạn ngày '.$endsAt.'.')
                ->line('Tổ chức đã bị tạm khoá và không thể tiếp tục sử dụng dịch vụ.')
                ->line('Vui lòng liên hệ quản trị viên nền tảng để gia hạn.');
        } else {
            $message->line('Gói "'.$planName.'" của tổ chức sẽ hết hạn sau '.$this->daysLeft.' ngày (ngày '.$endsAt.').')
                ->line('Vui lòng gia hạn kịp thời để không bị gián đoạn dịch vụ.');
        }

        return $message;
    }

    /**
     * Gửi cảnh báo tới một người dùng (kênh database + email).
     */
    public static function sendTo(
        Subscription $subscription,
        int $userId,
        int $daysLeft,
        bool $expired = false,
    ): void {
        $organization = $subscription->organization;

        if ($organization === null) {
            return;
        }

        $title = $expired
            ? 'Gói dịch vụ đã hết hạn'
            : 'Gói dịch vụ sắp hết hạn';

        $body = $expired
            ? 'Gói dịch vụ của tổ chức đã hết hạn và bị tạm khoá. Vui lòng liên hệ quản trị viên nền tảng để gia hạn.'
            : sprintf(
                'Gói dịch vụ sẽ hết hạn sau %d ngày. Vui lòng gia hạn kịp thời để không bị gián đoạn.',
                $daysLeft
            );

        app(NotificationService::class)->notify(
            $organization,
            $userId,
            $expired ? 'subscription.expired' : 'subscription.expiring',
            $title,
            $body,
            null,
            $expired ? 'critical' : 'warning',
            [
                'subscription_id' => $subscription->getKey(),
                'days_left' => $daysLeft,
            ]
        );
    }
}
