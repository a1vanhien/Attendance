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
 * Cổng thanh toán ZaloPay v2.
 *
 * Tài liệu: https://zalo.me/business/portal
 *
 * - Tạo đơn: `POST /v2/order/create` với `mac` = HMAC-SHA256 của chuỗi
 *   `app_id|app_secret|amount|app_id|description|app_id|bank_code|bank_id|bill_type|name|order_id|phone|email|address|city|country|shipping_fee|discount|request_id`.
 * - Webhook: ZaloPay gửi `data` + `checksum` = HMAC-SHA256 của
 *   `data|app_id|app_secret`.
 */
class ZaloPayGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'zalopay';
    }

    public function createPayment(PaymentContext $context): PaymentIntent
    {
        $config = $this->config();

        $appId = (string) ($config['app_id'] ?? '');
        $appSecret = (string) ($config['app_secret'] ?? '');
        $amount = (string) (int) $context->roundedAmount();
        $orderId = $context->orderId;
        $description = $context->description;

        $payload = [
            'app_id' => $appId,
            'app_secret' => $appSecret,
            'amount' => $amount,
            'app_id' => $appId,
            'description' => $description,
            'app_id' => $appId,
            'bank_code' => '',
            'bank_id' => '',
            'bill_type' => 'default',
            'name' => (string) ($context->payerName ?? config('app.name', 'Smart Attendance')),
            'order_id' => $orderId,
            'phone' => (string) ($context->payerPhone ?? ''),
            'email' => (string) ($context->payerEmail ?? ''),
            'address' => '',
            'city' => '',
            'country' => 'VN',
            'shipping_fee' => '0',
            'discount' => '0',
            'request_id' => $this->requestId(),
        ];

        // ZaloPay MAC chỉ dùng các trường cố định, không dùng `mac`/`callback_url`.
        $macData = implode('|', [
            $appId,
            $appSecret,
            $amount,
            $appId,
            $description,
            $appId,
            '',            // bank_code
            '',            // bank_id
            'default',     // bill_type
            (string) ($context->payerName ?? config('app.name', 'Smart Attendance')),
            $orderId,
            (string) ($context->payerPhone ?? ''),
            (string) ($context->payerEmail ?? ''),
            '',            // address
            '',            // city
            'VN',          // country
            '0',           // shipping_fee
            '0',           // discount
            $payload['request_id'],
        ]);

        $payload['mac'] = $this->sign($macData, $appSecret);
        $payload['callback_url'] = (string) ($context->notifyUrl ?? $config['notify_url']);
        $payload['redirect_url'] = (string) ($context->returnUrl ?? $config['return_url']);

        $response = $this->client()
            ->post(rtrim((string) $config['api_url'], '/').'/v2/order/create', $payload);

        $body = $response->json() ?? [];
        $code = (int) ($body['code'] ?? -1);

        if (! $response->successful() || $code !== 1) {
            Log::warning('ZaloPay từ chối tạo giao dịch.', [
                'order_id' => $context->orderId,
                'status' => $response->status(),
                'body' => $body,
            ]);

            return new PaymentIntent(
                gateway: $this->key(),
                gatewayTransactionId: isset($body['apptranid']) ? (string) $body['apptranid'] : null,
                raw: is_array($body) ? $body : ['body' => $response->body()],
            );
        }

        return new PaymentIntent(
            gateway: $this->key(),
            redirectUrl: isset($body['order_url']) ? (string) $body['order_url'] : null,
            gatewayTransactionId: isset($body['apptranid']) ? (string) $body['apptranid'] : null,
            expiresAt: now()->addMinutes((int) config('payment.expires_in_minutes', 15)),
            raw: is_array($body) ? $body : [],
        );
    }

    public function verifyNotification(Request $request): bool
    {
        $payload = $request->json()->all();

        if (! is_array($payload) || $payload === []) {
            $payload = $request->all();
        }

        $data = (string) ($payload['data'] ?? '');
        $checksum = (string) ($payload['checksum'] ?? '');

        if ($data === '' || $checksum === '') {
            return false;
        }

        $config = $this->config();
        $appId = (string) ($config['app_id'] ?? '');
        $appSecret = (string) ($config['app_secret'] ?? '');

        $expected = $this->sign($data.'|'.$appId.'|'.$appSecret, $appSecret);

        return hash_equals($expected, $checksum);
    }

    public function parseNotification(Request $request): PaymentResult
    {
        $payload = $request->json()->all();

        if (! is_array($payload) || $payload === []) {
            $payload = $request->all();
        }

        $data = (string) ($payload['data'] ?? '');

        $decoded = $data === '' ? [] : (json_decode($data, true) ?: []);
        $decoded = is_array($decoded) ? $decoded : [];

        $status = (int) ($decoded['status'] ?? -1);
        $success = $status === 1;

        return new PaymentResult(
            success: $success,
            transactionId: isset($decoded['apptranid']) ? (string) $decoded['apptranid'] : null,
            amount: isset($decoded['amount']) ? (float) $decoded['amount'] : null,
            message: isset($decoded['message']) ? (string) $decoded['message'] : null,
            raw: $payload,
        );
    }

    /**
     * Mã request id giao dịch.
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
