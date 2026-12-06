<?php

namespace App\Services\Ai;

use RuntimeException;
use Throwable;

/**
 * AI service không phản hồi (mất kết nối, timeout, model chưa nạp xong...).
 *
 * Tách riêng khỏi `AiServiceException` (lỗi nghiệp vụ) để tầng trên có thể
 * hiển thị hướng dẫn cụ thể cho người dùng — ví dụ "hãy khởi động lại AI
 * service" — thay vì thông báo chung chung.
*/
class AiServiceUnavailableException extends RuntimeException
{
    public function __construct(
        string $message,
        protected string $errorCode = 'AI_UNAVAILABLE',
        protected int $status = 503,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function status(): int
    {
        return $this->status;
    }
}
