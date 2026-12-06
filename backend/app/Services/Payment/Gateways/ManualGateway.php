<?php

namespace App\Services\Payment\Gateways;

use App\Services\Payment\Contracts\PaymentGateway;
use App\Services\Payment\Data\PaymentContext;
use App\Services\Payment\Data\PaymentIntent;
use App\Services\Payment\Data\PaymentResult;
use Illuminate\Http\Request;

/**
 * Cổng "thanh toán thủ công" — chuyển khoản ngân hàng / tiền mặt.
 *
 * Không có API cổng: giao dịch được Super Admin đối soát và ghi nhận
 * (`InvoiceController::markPaid`). Cổng này cho phép hệ thống chạy được
 * đầy đủ khi chưa cấu hình MoMo/ZaloPay.
 */
class ManualGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'manual';
    }

    public function createPayment(PaymentContext $context): PaymentIntent
    {
        // Không có URL chuyển hướng — tổ chức chuyển khoản thủ công rồi
        // Super Admin xác nhận. Giao dịch vẫn được tạo ở trạng thái `pending`.
        return new PaymentIntent(
            gateway: $this->key(),
            redirectUrl: null,
            gatewayTransactionId: null,
            expiresAt: null,
            raw: [
                'amount' => $context->roundedAmount(),
                'currency' => $context->currency,
                'description' => $context->description,
            ],
        );
    }

    public function verifyNotification(Request $request): bool
    {
        // Cổng thủ công không có webhook.
        return false;
    }

    public function parseNotification(Request $request): PaymentResult
    {
        return PaymentResult::failed('Cổng thanh toán thủ công không nhận thông báo tự động.');
    }
}
