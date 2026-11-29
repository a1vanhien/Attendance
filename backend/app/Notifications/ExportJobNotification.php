<?php

namespace App\Notifications;

use App\Models\ExportJob;
use App\Services\Notification\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/**
 * Thông báo kết quả xuất báo cáo Excel (GĐ7 — hạng mục 7.5).
 *
 * Kênh: `database` (thông báo trong ứng dụng) + `mail`.
 */
class ExportJobNotification extends Notification
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public ExportJob $exportJob,
        public string $outcome,
        public ?string $errorMessage = null,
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
            'export_job_id' => $this->exportJob->getKey(),
            'outcome' => $this->outcome,
            'report_type' => $this->exportJob->report_type,
            'error_message' => $this->errorMessage,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->greeting('Xin chào '.$notifiable->name.'!');

        if ($this->outcome === 'completed') {
            return $message
                ->subject('Báo cáo Excel đã được tạo')
                ->line('Báo cáo "'.ExportJob::reportTypeLabel($this->exportJob->report_type).'" đã sẵn sàng.')
                ->action('Tải báo cáo', route('reports.exports.download', $this->exportJob));
        }

        return $message
            ->subject('Không thể tạo báo cáo Excel')
            ->line('Đã xảy ra lỗi khi tạo báo cáo.')
            ->line('Chi tiết: '.($this->errorMessage ?? 'Không rõ nguyên nhân.'));
    }

    /**
     * Gửi thông báo cho người yêu cầu xuất báo cáo.
     */
    public static function sendToRequester(ExportJob $job, string $outcome, ?string $errorMessage = null): void
    {
        $title = $outcome === 'completed'
            ? 'Báo cáo Excel đã được tạo'
            : 'Không thể tạo báo cáo Excel';

        $body = $outcome === 'completed'
            ? ExportJob::reportTypeLabel($job->report_type).' đã sẵn sàng để tải xuống.'
            : 'Đã xảy ra lỗi khi tạo báo cáo: '.($errorMessage ?? 'không rõ nguyên nhân.');

        app(NotificationService::class)->notify(
            (int) $job->organization_id,
            (int) $job->user_id,
            'report.export.'.$outcome,
            $title,
            $body,
            route('reports.exports.index'),
            $outcome === 'completed' ? 'info' : 'critical',
            ['export_job_id' => $job->getKey()],
        );
    }
}
