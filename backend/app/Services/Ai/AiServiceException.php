<?php

namespace App\Services\Ai;

use RuntimeException;
use Throwable;

/**
 * Lỗi trả về từ AI service (mã lỗi nghiệp vụ, không phải lỗi hệ thống).
*/
class AiServiceException extends RuntimeException
{
    public function __construct(
        string $message,
        protected string $errorCode = 'AI_SERVICE_ERROR',
        protected int $status = 422,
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
