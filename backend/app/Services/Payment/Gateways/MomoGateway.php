<?php

namespace App\Services\Payment\Gateways;

use App\Services\Payment\Contracts\PaymentGateway;
use App\Services\Payment\Data\PaymentContext;
use App\Services\Payment\Data\PaymentIntent;
use App\Services\Payment\Data\PaymentResult;
use App\Services\Payment\PaymentGatewayConfigService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cổng thanh toán MoMo (Partner API).
 *
 * Tài liệu: https://partner.momo.vn
 *
 * - Tạo đơn: `POST /v2/gateway/api/creates` với `signature` = HMAC-SHA256
 *   của chuỗi `partnerCode|orderId|amount|notifyUrl|returnUrl|requestId|accessToken`.
 * - Webhook: MoMo gửi `notificationCallback` kèm `signature` =
 *   HMAC-SHA256 của `accessToken` với dữ liệu callback.
 */
class MomoGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'momo';
    }

    public function createPayment(PaymentContext $context): PaymentIntent
    {
        $config = $this->config();

        $partnerCode = (string) ($config['partner_code'] ?? '');
        $accessToken = (string) ($config['access_token'] ?? '');
        $secretKey = (string) ($config['secret_key'] ?? '');

        $amount = (string) (int) $context->roundedAmount();
        $notifyUrl = (string) ($context->notifyUrl ?? $config['notify_url']);
        $returnUrl = (string) ($context->returnUrl ?? $config['return_url']);
        $requestId = $this->requestId();

        $signature = $this->sign(implode('', [
            $partnerCode,
            $context->orderId,
            $amount,
            $notifyUrl,
            $returnUrl,
            $requestId,
            $accessToken,
        ]), $secretKey);

        $payload = [
            'partnerCode' => $partnerCode,
            'partnerName' => config('app.name', 'Smart Attendance'),
            'partnerTransId' => $context->orderId,
            'orderId' => $context->orderId,
            'requestId' => $requestId,
            'amount' => $amount,
            'orderInfo' => $context->description,
            'customerInfo' => $this->customerInfo($context),
            'redirectUrl' => $returnUrl,
            'notifyUrl' => $notifyUrl,
            'extraData' => $this->extraData($context),
            'signature' => $signature,
        ];

        $response = $this->client()
            ->post(rtrim((string) $config['api_url'], '/').'/v2/gateway/api/creates', $payload);

        $body = $response->json() ?? [];

        // MoMo trả `resultCode` = 0 khi tạo đơn thành công.
        if (! $response->successful() || (int) ($body['resultCode'] ?? -1) !== 0) {
            Log::warning('MoMo từ chối tạo giao dịch.', [
                'order_id' => $context->orderId,
                'status' => $response->status(),
                'body' => $body,
            ]);

            return new PaymentIntent(
                gateway: $this->key(),
                gatewayTransactionId: isset($body['transId']) ? (string) $body['transId'] : null,
                raw: is_array($body) ? $body : ['body' => $response->body()],
            );
        }

        return new PaymentIntent(
            gateway: $this->key(),
            redirectUrl: isset($body['payUrl']) ? (string) $body['payUrl'] : null,
            gatewayTransactionId: isset($body['transId']) ? (string) $body['transId'] : null,
            expiresAt: now()->addMinutes((int) config('payment.expires_in_minutes', 15)),
            raw: is_array($body) ? $body : [],
        );
    }

    public function verifyNotification(Request $request): bool
    {
        $payload = $request->json()->all();

        if (! is_array($payload) || $payload === []) {
            // MoMo có thể gửi form-encoded ở một số kịch bản.
            $payload = $request->all();
        }

        $signature = (string) ($payload['signature'] ?? '');
        $callback = (string) ($payload['callbackData'] ?? '');

        if ($signature === '' || $callback === '') {
            return false;
        }

        $config = $this->config();
        $accessToken = (string) ($config['access_token'] ?? '');
        $secretKey = (string) ($config['secret_key'] ?? '');

        $expected = $this->sign($callback.$accessToken, $secretKey);

        return hash_equals($expected, $signature);
    }

    public function parseNotification(Request $request): PaymentResult
    {
        $payload = $request->json()->all();

        if (! is_array($payload) || $payload === []) {
            $payload = $request->all();
        }

        $resultCode = (int) ($payload['resultCode'] ?? -1);
        $success = $resultCode === 0;

        return new PaymentResult(
            success: $success,
            transactionId: isset($payload['transId']) ? (string) $payload['transId'] : null,
            amount: isset($payload['amount']) ? (float) $payload['amount'] : null,
            message: isset($payload['message']) ? (string) $payload['message'] : null,
            raw: is_array($payload) ? $payload : [],
        );
    }

    /**
     * Thông tin khách hàng gửi lên MoMo.
     *
     * @return array<string, string>
     */
    protected function customerInfo(PaymentContext $context): array
    {
        return array_filter([
            'name' => (string) ($context->payerName ?? ''),
            'email' => (string) ($context->payerEmail ?? ''),
            'phoneNumber' => (string) ($context->payerPhone ?? ''),
        ], fn (string $value): bool => $value !== '');
    }

    /**
     * `extraData` phải là JSON object (chuỗi rỗng nếu không có).
     */
    protected function extraData(PaymentContext $context): string
    {
        if ($context->meta === []) {
            return '';
        }

        return json_encode($context->meta, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * Mã request id giao dịch (MoMo yêu cầu duy nhất trong 1 phút).
     */
    protected function requestId(): string
    {
        return now()->format('YmdHis').'-'.str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Ký HMAC-SHA256.
     */
    protected function sign(string $data, string $secretKey): string
    {
        return hash_hmac('sha256', $data, $secretKey);
    }

    /**
     * Cấu hình cổng (ưu tiên giá trị Super Admin cài trên web, fallback `.env`).
     *
     * @return array<string, mixed>
     */
    protected function config(): array
    {
        return app(PaymentGatewayConfigService::class)->config($this->key());
    }

    protected function client(): PendingRequest
    {
        $http = (array) config('payment.http', []);

        return Http::acceptJson()
            ->asJson()
            ->connectTimeout((int) ($http['timeout'] ?? 15))
            ->timeout((int) ($http['timeout'] ?? 15))
            ->retry((int) ($http['retries'] ?? 2), 250)
            ->withOptions(['verify' => (bool) ($http['verify_ssl'] ?? true)]);
    }
}
