<?php

namespace App\Services\Payment\Data;

/**
 * Dữ liệu đầu vào để tạo một giao dịch thanh toán.
 *
 * Được dựng bởi `PaymentService` và truyền vào `PaymentGateway::createPayment()`.
 */
class PaymentContext
{
    /**
     * @param  string  $orderId  mã đơn hàng nội bộ (duy nhất)
     * @param  float  $amount  số tiền
     * @param  string  $currency  mã tiền tệ (VND)
     * @param  string  $description  mô tả giao dịch hiển thị cho người trả
     * @param  string|null  $payerName  tên người trả
     * @param  string|null  $payerEmail  email người trả
     * @param  string|null  $payerPhone  số điện thoại người trả
     * @param  string|null  $returnUrl  URL quay lại sau khi thanh toán
     * @param  string|null  $notifyUrl  URL webhook nhận thông báo
     * @param  array<string, mixed>  $meta  dữ liệu bổ sung
     */
    public function __construct(
        public readonly string $orderId,
        public readonly float $amount,
        public readonly string $currency,
        public readonly string $description,
        public readonly ?string $payerName = null,
        public readonly ?string $payerEmail = null,
        public readonly ?string $payerPhone = null,
        public readonly ?string $returnUrl = null,
        public readonly ?string $notifyUrl = null,
        public readonly array $meta = [],
    ) {}

    /**
     * Số tiền làm tròn theo quy tắc của cổng thanh toán.
     *
     * VND không có phần thập phân → làm tròn về số nguyên. Các cổng khác
     * giữ 2 chữ số thập phân.
     */
    public function roundedAmount(): float
    {
        return $this->currency === 'VND'
            ? round($this->amount)
            : round($this->amount, 2);
    }
}
