<?php

namespace App\Exceptions;

use Exception;

/**
 * Tổ chức đã hết hạn thuê bao.
 */
class SubscriptionExpiredException extends Exception
{
    public function __construct(string $message = 'Gói dịch vụ đã hết hạn.')
    {
        parent::__construct($message, 403);
    }
}
