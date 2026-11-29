<?php

namespace App\Jobs;

use App\Models\ExportJob;
use App\Models\Organization;
use App\Notifications\ExportJobNotification;
use App\Services\Report\ExcelExportService;
use App\Support\ReportFilter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Sinh file Excel báo cáo điểm danh (GĐ7 — hạng mục 7.5).
 *
 * Job chạy ngoài request để không chặn người dùng khi dữ liệu lớn. Sau khi
 * hoàn tất, người yêu cầu nhận được thông báo trong ứng dụng + email và
 * có thể tải file từ trang "Xuất Excel".
 */
class GenerateAttendanceExportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * Số giây tối đa job được chạy.
     */
    public int $timeout = 600;

    /**
     * Số lần thử lại tối đa.
     */
    public int $tries = 2;

    public function __construct(
        public ExportJob $exportJob,
    ) {}

    public function handle(ExcelExportService $exporter): void
    {
        $job = $this->exportJob;
        $organization = Organization::query()->find((int) $job->organization_id);

        if ($organization === null) {
            $this->failJob('Không tìm thấy tổ chức của báo cáo.');

            return;
        }

        $job->update(['status' => ExportJob::STATUS_PROCESSING]);

        try {
            $filter = ReportFilter::fromArray((array) ($job->filters_json ?? []));

            $result = $exporter->generate($organization, $filter, (string) $job->report_type);

            $job->update([
                'status' => ExportJob::STATUS_COMPLETED,
                'file_path' => ExcelExportService::relativePath($organization, $result['filename']),
                'completed_at' => now(),
                'error_message' => null,
            ]);

            ExportJobNotification::sendToRequester($job->fresh() ?? $job, 'completed');
        } catch (\Throwable $e) {
            Log::error('Không thể tạo báo cáo Excel.', [
                'export_job_id' => $job->getKey(),
                'error' => $e->getMessage(),
            ]);

            $this->failJob($e->getMessage());
        }
    }

    /**
     * Ghi nhận trạng thái thất bại & thông báo cho người yêu cầu.
     */
    public function failed(?\Throwable $exception): void
    {
        $this->failJob($exception?->getMessage() ?? 'Không xác định được lỗi.');
    }

    protected function failJob(string $message): void
    {
        $job = $this->exportJob;

        $job->update([
            'status' => ExportJob::STATUS_FAILED,
            'error_message' => Str::limit($message, 500, ''),
            'completed_at' => now(),
        ]);

        ExportJobNotification::sendToRequester($job->fresh() ?? $job, 'failed', $message);
    }
}
