<?php

namespace App\Http\Controllers\Web\Payment;

use App\Http\Controllers\Controller;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Webhook nhận thông báo thanh toán từ cổng (MoMo / ZaloPay).
 *
 * Route này nằm NGOÀI middleware `auth` và `csrf` vì cổng thanh toán gọi
 * trực tiếp từ server bên ngoài.
 *
 * Nguyên tắc bắt buộc:
 * - BẤT BUỘC xác thực chữ ký trước khi tin dữ liệu (xử lý trong
 *   `PaymentService::handleNotification()`).
 * - Phải trả HTTP 200 ngay khi đã xử lý xong — nếu trả 5xx, cổng sẽ
 *   gửi lại webhook liên tục trong thời gian dài.
 */
class PaymentWebhookController extends Controller
{
    public function __construct(
        protected PaymentService $payments,
    ) {}

    /**
     * Nhận & xử lý thông báo thanh toán.
     */
    public function handle(Request $request, string $gateway): JsonResponse
    {
        try {
            $payment = $this->payments->handleNotification($gateway, $request);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            // Lỗi chủ đích (chữ ký sai / không tìm thấy giao dịch) — log lại
            // rồi trả mã tương ứng để cổng biết là lỗi phía máy chủ.
            Log::warning('Webhook thanh toán bị từ chối.', [
                'gateway' => $gateway,
                'status' => $e->getStatusCode(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->getStatusCode());
        }

        return response()->json([
            'success' => true,
            'order_id' => $payment->order_id,
            'status' => $payment->status,
        ]);
    }
}
