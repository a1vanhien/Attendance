<?php

namespace App\Services\Ai;

use RuntimeException;

/**
 * Lỗi trả về từ AI service (mã lỗi nghiệp vụ, không phải lỗi hệ thống).
 */
class AiServiceException extends RuntimeException
{
    public function __construct(
        string $message,
        protected string $errorCode = 'AI_SERVICE_ERROR',
        protected int $status = 422,
    ) {
        parent::__construct($message);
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
