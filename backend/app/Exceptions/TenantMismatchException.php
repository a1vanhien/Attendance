<?php

namespace App\Exceptions;

use Exception;

/**
 * Ném ra khi truy cập dữ liệu thuộc tổ chức khác.
 *
 * Mặc định trả 404 để không rò rỉ sự tồn tại của dữ liệu.
 */
class TenantMismatchException extends Exception
{
    public function __construct(string $message = 'Không tìm thấy tài nguyên.')
    {
        parent::__construct($message, config('tenant.cross_tenant_status', 404));
    }
}
