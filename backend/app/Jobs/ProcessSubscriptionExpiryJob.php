<?php

namespace App\Jobs;

use App\Services\Subscription\SubscriptionLifecycleService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Cảnh báo hết hạn & tự khoá tổ chức (GĐ8 — hạng mục 8.4).
 *
 * Chạy hàng ngày: gửi cảnh báo ở các mốc 7 / 3 / 1 ngày trước khi hết hạn
 * và khoá tổ chức khi đã quá hạn (kể cả sau thời gian gia hạn ân hạn).
 */
class ProcessSubscriptionExpiryJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 300;

    public int $tries = 2;

    /**
     * @return array{warnings: int, locked: int}
     */
    public function handle(SubscriptionLifecycleService $lifecycle): array
    {
        return $lifecycle->processAll();
    }
}
