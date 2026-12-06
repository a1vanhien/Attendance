<?php

namespace App\Services\Payment\Data;

/**
 * Kết quả tạo giao dịch thanh toán từ cổng.
 *
 * `redirectUrl` là nơi người dùng được chuyển tới để thanh toán.
 */
class PaymentIntent
{
    /**
     * @param  string  $gateway  khoá cổng ('momo' | 'zalopay' | 'manual')
     * @param  string|null  $redirectUrl  URL thanh toán
     * @param  string|null  $gatewayTransactionId  mã giao dịch bên cổng
     * @param  \DateTimeInterface|null  $expiresAt  thời điểm hết hạn
     * @param  array<string, mixed>  $raw  payload thô từ cổng
     */
    public function __construct(
        public readonly string $gateway,
        public readonly ?string $redirectUrl = null,
        public readonly ?string $gatewayTransactionId = null,
        public readonly ?\DateTimeInterface $expiresAt = null,
        public readonly array $raw = [],
    ) {}

    /**
     * Cổng có yêu cầu chuyển hướng sang trang thanh toán không.
     */
    public function requiresRedirect(): bool
    {
        return $this->redirectUrl !== null && $this->redirectUrl !== '';
    }
}
