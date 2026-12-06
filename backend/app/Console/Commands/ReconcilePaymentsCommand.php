<?php

namespace App\Console\Commands;

use App\Models\Payment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Đối soát giao dịch thanh toán treo.
 *
 * Giao dịch ở trạng thái `pending` / `processing` quá thời gian quy định
 * (mặc định 30 phút) mà không nhận được webhook → đánh dấu `failed` để
 * tránh rác trong báo cáo. Giao dịch thành công KHÔNG bị đụng tới.
 *
 * php artisan payments:reconcile
 */
class ReconcilePaymentsCommand extends Command
{
    protected $signature = 'payments:reconcile
        {--minutes= : Số phút treo trước khi đánh dấu thất bại (mặc định theo config)}
        {--dry-run : Chỉ xem, không cập nhật giao dịch nào}';

    protected $description = 'Đánh dấu thất bại các giao dịch thanh toán bị treo (quá hạn webhook).';

    public function handle(): int
    {
        $minutes = (int) ($this->option('minutes') ?: config('payment.reconcile_after_minutes', 30));

        $threshold = now()->subMinutes($minutes);

        $payments = Payment::query()
            ->withoutGlobalScopes()
            ->whereIn('status', [Payment::STATUS_PENDING, Payment::STATUS_PROCESSING])
            ->where('created_at', '<=', $threshold)
            ->get();

        if ($payments->isEmpty()) {
            $this->info('Không có giao dịch nào bị treo quá '.$minutes.' phút.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->info(sprintf('Có %d giao dịch sẽ bị đánh dấu thất bại (dry-run):', $payments->count()));

            foreach ($payments as $payment) {
                $this->line(sprintf(
                    '  - %s | %s | %s | %s đ',
                    $payment->order_id,
                    $payment->gateway,
                    Payment::statusLabel($payment->status),
                    number_format((float) $payment->amount, 0, ',', '.'),
                ));
            }

            return self::SUCCESS;
        }

        $failed = 0;

        foreach ($payments as $payment) {
            $payment->update([
                'status' => Payment::STATUS_FAILED,
                'failure_reason' => 'Giao dịch không nhận được xác nhận từ cổng thanh toán trong '
                    .$minutes.' phút.',
            ]);

            $failed++;
        }

        Log::info('Đã đối soát giao dịch thanh toán treo.', [
            'count' => $failed,
            'minutes' => $minutes,
        ]);

        $this->info('Đã đánh dấu '.$failed.' giao dịch là thất bại.');

        return self::SUCCESS;
    }
}
