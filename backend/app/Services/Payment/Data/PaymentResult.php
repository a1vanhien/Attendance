<?php

namespace App\Services\Payment\Data;

/**
 * Kết quả phân tích thông báo (webhook) từ cổng thanh toán.
 */
class PaymentResult
{
    /**
     * @param  bool  $success  giao dịch đã thành công
     * @param  string|null  $transactionId  mã giao dịch bên cổng
     * @param  float|null  $amount  số tiền cổng báo đã thanh toán
     * @param  string|null  $message  thông điệp từ cổng
     * @param  array<string, mixed>  $raw  payload thô
     */
    public function __construct(
        public readonly bool $success,
        public readonly ?string $transactionId = null,
        public readonly ?float $amount = null,
        public readonly ?string $message = null,
        public readonly array $raw = [],
    ) {}

    /**
     * Kết quả thất bại với thông điệp cho sẵn.
     */
    public static function failed(?string $message = null, array $raw = []): self
    {
        return new self(false, null, null, $message, $raw);
    }
}
