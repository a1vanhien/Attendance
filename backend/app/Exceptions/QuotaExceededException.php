<?php

namespace App\Exceptions;

use Exception;

/**
 * Vượt hạn mức sử dụng của gói dịch vụ.
 */
class QuotaExceededException extends Exception
{
    public function __construct(
        string $message = 'Đã vượt hạn mức sử dụng của gói dịch vụ.',
        public array $meta = [],
    ) {
        parent::__construct($message);
    }
}
