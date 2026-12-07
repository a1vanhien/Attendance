<?php

namespace App\Services\Payment;

use App\Models\Organization;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Payment\Contracts\PaymentGateway;
use App\Services\Payment\Data\PaymentContext;
use App\Services\Payment\Data\PaymentResult;
use App\Services\Payment\Gateways\ManualGateway;
use App\Services\Payment\Gateways\MomoGateway;
use App\Services\Payment\Gateways\ZaloPayGateway;
use App\Services\Subscription\InvoiceService;
use App\Services\Subscription\SubscriptionActivationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Điều phối thanh toán.
 *
 * Trách nhiệm:
 * - Tạo giao dịch thanh toán cho một gói dịch vụ (kèm hóa đơn).
 * - Nhận & xác thực thông báo (webhook) từ cổng thanh toán.
 * - Kích hoạt gói sau khi thanh toán thành công (idempotent — webhook có thể
 *   được gửi lại nhiều lần).
 */
class PaymentService
{
    /**
     * Map khoá cổng → implementation.
     *
     * @var array<string, class-string<PaymentGateway>>
     */
    protected const GATEWAYS = [
        Payment::GATEWAY_MOMO => MomoGateway::class,
        Payment::GATEWAY_ZALOPAY => ZaloPayGateway::class,
        Payment::GATEWAY_MANUAL => ManualGateway::class,
    ];

    public function __construct(
        protected InvoiceService $invoices,
        protected SubscriptionActivationService $activation,
    ) {}

    /**
     * Danh sách cổng thanh toán đang khả dụng.
     *
     * @return array<int, string>
     */
    public static function availableGateways(): array
    {
        return array_keys(self::GATEWAYS);
    }

    /**
     * Cổng thanh toán đã được cấu hình đầy đủ thông tin (có thể gọi API thật).
     *
     * Cổng chưa có credential sẽ KHÔNG xuất hiện trên UI — tránh việc tổ chức
     * bấm "Thanh toán" rồi mới nhận ra là chưa cấu hình.
     *
     * Nguồn cấu hình: bảng `payment_gateway_configs` (Super Admin cài trên web)
     * → fallback `.env` nếu DB chưa có cấu hình.
     *
     * `manual` luôn khả dụng (chuyển khoản thủ công) nên tổ chức vẫn có
     * đường thanh toán khi chưa bật cổng online nào.
     *
     * @return array<int, string>
     */
    public static function configuredGateways(): array
    {
        return app(PaymentGatewayConfigService::class)->activeGateways();
    }

    /**
     * Cổng MoMo đã có đủ credential chưa?
     */
    public static function momoConfigured(): bool
    {
        return app(PaymentGatewayConfigService::class)->isUsable(Payment::GATEWAY_MOMO);
    }

    /**
     * Cổng ZaloPay đã có đủ credential chưa?
     */
    public static function zalopayConfigured(): bool
    {
        return app(PaymentGatewayConfigService::class)->isUsable(Payment::GATEWAY_ZALOPAY);
    }

    /**
     * Cổng thanh toán mặc định.
     *
     * Ưu tiên cổng Super Admin đánh dấu mặc định trên web → fallback `.env`.
     * Nếu cổng đó chưa cấu hình đầy đủ → dùng `manual` để tổ chức vẫn
     * thanh toán được bằng chuyển khoản thủ công.
     */
    public function defaultGateway(): string
    {
        $gateway = app(PaymentGatewayConfigService::class)->defaultGateway();

        if (! array_key_exists($gateway, self::GATEWAYS)) {
            return Payment::GATEWAY_MANUAL;
        }

        if ($gateway !== Payment::GATEWAY_MANUAL && ! in_array($gateway, self::configuredGateways(), true)) {
            Log::warning('Cổng thanh toán mặc định chưa được cấu hình đầy đủ — dùng luồng thủ công.', [
                'gateway' => $gateway,
            ]);

            return Payment::GATEWAY_MANUAL;
        }

        return $gateway;
    }

    /**
     * Cổng thanh toán được phép dùng cho gói này.
     *
     * Gói có `allowed_gateways` rỗng/null → cho phép mọi cổng **đã cấu hình**.
     *
     * @return array<int, string>
     */
    public function gatewaysForPlan(Plan $plan): array
    {
        $available = self::configuredGateways();

        $allowed = $plan->allowed_gateways;

        if (! is_array($allowed) || $allowed === []) {
            return $available;
        }

        return array_values(array_filter(
            array_map('strval', $allowed),
            fn (string $gateway): bool => in_array($gateway, $available, true),
        ));
    }

    /**
     * Tạo giao dịch thanh toán cho một gói.
     *
     * @param  array<string, mixed>  $options  `gateway`, `period_start`, `period_end`, `note`, `meta`
     */
    public function createForSubscription(
        Organization $organization,
        Subscription $subscription,
        Plan $plan,
        ?User $payer = null,
        array $options = [],
    ): Payment {
        $gateway = (string) ($options['gateway'] ?? $this->defaultGateway());

        if (! array_key_exists($gateway, self::GATEWAYS)) {
            throw ValidationException::withMessages([
                'gateway' => 'Cổng thanh toán không hợp lệ.',
            ]);
        }

        if (! in_array($gateway, $this->gatewaysForPlan($plan), true)) {
            throw ValidationException::withMessages([
                'gateway' => 'Gói dịch vụ này không hỗ trợ cổng thanh toán đã chọn.',
            ]);
        }

        $amount = isset($options['amount'])
            ? round((float) $options['amount'], 2)
            : (float) $plan->price;
        $currency = (string) ($plan->currency ?: config('payment.currency', 'VND'));

        $orderId = $this->nextOrderId();

        // Tạo hóa đơn trước — hóa đơn là chứng từ tài chính gắn với giao dịch.
        $invoice = $this->invoices->createForSubscription(
            $organization,
            $subscription,
            $plan,
            [
                'items' => $options['items'] ?? null,
                'period_start' => $options['period_start'] ?? $subscription->starts_at?->toDateString(),
                'period_end' => $options['period_end'] ?? $subscription->ends_at?->toDateString(),
                'payment_method' => $gateway === Payment::GATEWAY_MANUAL ? 'bank_transfer' : $gateway,
                'note' => $options['note'] ?? null,
            ],
        );

        $payment = Payment::query()->create([
            'organization_id' => $organization->getKey(),
            'subscription_id' => $subscription->getKey(),
            'invoice_id' => $invoice->getKey(),
            'plan_id' => $plan->getKey(),
            'gateway' => $gateway,
            'method' => $gateway === Payment::GATEWAY_MANUAL ? 'bank_transfer' : $gateway,
            'order_id' => $orderId,
            'amount' => $amount,
            'currency' => $currency,
            'status' => Payment::STATUS_PENDING,
            'expires_at' => now()->addMinutes((int) config('payment.expires_in_minutes', 15)),
            'metadata_json' => ($options['meta'] ?? []) !== [] ? $options['meta'] : null,
        ]);

        $context = new PaymentContext(
            orderId: $orderId,
            amount: $amount,
            currency: $currency,
            description: 'Gói dịch vụ '.$plan->name,
            payerName: $payer?->name ?? $organization->name,
            payerEmail: $payer?->email ?? $organization->contact_email,
            payerPhone: $payer?->phone ?? $organization->contact_phone,
            returnUrl: $this->returnUrl($gateway, $payment),
            notifyUrl: $this->notifyUrl($gateway),
            meta: (array) ($options['meta'] ?? []),
        );

        $intent = $this->resolveGateway($gateway)->createPayment($context);

        $payment->update([
            'redirect_url' => $intent->redirectUrl,
            'gateway_transaction_id' => $intent->gatewayTransactionId,
            'status' => $intent->requiresRedirect() ? Payment::STATUS_PROCESSING : Payment::STATUS_PENDING,
            'gateway_response' => $intent->raw !== [] ? $intent->raw : null,
            'expires_at' => $intent->expiresAt ?? $payment->expires_at,
        ]);

        return $payment->fresh();
    }

    /**
     * Xử lý thông báo (webhook) từ cổng thanh toán.
     *
     * @throws ValidationException khi chữ ký sai hoặc dữ liệu không khớp.
     */
    public function handleNotification(string $gateway, Request $request): Payment
    {
        $gatewayClass = self::GATEWAYS[$gateway] ?? null;

        if ($gatewayClass === null) {
            abort(404, 'Cổng thanh toán không hợp lệ.');
        }

        $gatewayInstance = app($gatewayClass);

        // BẮT BUỘC xác thực chữ ký trước khi tin dữ liệu.
        if (! $gatewayInstance->verifyNotification($request)) {
            Log::warning('Webhook thanh toán có chữ ký không hợp lệ.', [
                'gateway' => $gateway,
                'ip' => $request->ip(),
            ]);

            abort(403, 'Chữ ký thanh toán không hợp lệ.');
        }

        $result = $gatewayInstance->parseNotification($request);

        $orderId = $this->extractOrderId($request, $result);

        $payment = Payment::query()
            ->withoutGlobalScopes()
            ->where('order_id', $orderId)
            ->first();

        if ($payment === null) {
            Log::warning('Webhook thanh toán không khớp đơn hàng nào.', [
                'gateway' => $gateway,
                'order_id' => $orderId,
            ]);

            abort(404, 'Không tìm thấy giao dịch.');
        }

        // Idempotency — webhook có thể được gửi lại nhiều lần.
        if ($payment->isSucceeded()) {
            return $payment;
        }

        if (! $result->success) {
            $payment->update([
                'status' => Payment::STATUS_FAILED,
                'failure_reason' => $result->message ?? 'Giao dịch không thành công.',
                'gateway_response' => $result->raw !== [] ? $result->raw : null,
            ]);

            return $payment->fresh();
        }

        // Đối soát số tiền — bỏ qua bước này là lỗ hổng kích hoạt gói miễn phí.
        if ($result->amount !== null && abs((float) $result->amount - (float) $payment->amount) > 0.01) {
            Log::warning('Webhook thanh toán sai số tiền.', [
                'gateway' => $gateway,
                'order_id' => $orderId,
                'expected' => (float) $payment->amount,
                'received' => (float) $result->amount,
            ]);

            $payment->update([
                'status' => Payment::STATUS_FAILED,
                'failure_reason' => 'Số tiền không khớp với giao dịch.',
                'gateway_response' => $result->raw !== [] ? $result->raw : null,
            ]);

            return $payment->fresh();
        }

        DB::transaction(function () use ($payment, $result): void {
            $payment->update([
                'status' => Payment::STATUS_SUCCEEDED,
                'gateway_transaction_id' => $result->transactionId ?? $payment->gateway_transaction_id,
                'paid_at' => now(),
                'failure_reason' => null,
                'gateway_response' => $result->raw !== [] ? $result->raw : $payment->gateway_response,
            ]);

            $this->activation->activateForPayment($payment->fresh());
        });

        return $payment->fresh();
    }

    /**
     * Lấy implementation của một cổng.
     */
    public function resolveGateway(string $key): PaymentGateway
    {
        $class = self::GATEWAYS[$key] ?? null;

        if ($class === null) {
            throw ValidationException::withMessages([
                'gateway' => 'Cổng thanh toán không hợp lệ.',
            ]);
        }

        return app($class);
    }

    /**
     * Sinh mã đơn hàng nội bộ: `SAP-PAY-{yyyymm}-{seq}`.
     */
    public function nextOrderId(): string
    {
        $prefix = 'SAP-PAY-'.now()->format('Ym');
        $count = Payment::query()->withoutGlobalScopes()->where('order_id', 'like', $prefix.'%')->count() + 1;

        do {
            $orderId = $prefix.'-'.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            $count++;
        } while (Payment::query()->withoutGlobalScopes()->where('order_id', $orderId)->exists());

        return $orderId;
    }

    /**
     * Lấy mã đơn hàng từ payload webhook.
     */
    protected function extractOrderId(Request $request, PaymentResult $result): string
    {
        $payload = $request->json()->all();

        if (! is_array($payload) || $payload === []) {
            $payload = $request->all();
        }

        $orderId = $payload['orderId']
            ?? $payload['order_id']
            ?? $payload['partnerTransId']
            ?? null;

        if (is_string($orderId) && $orderId !== '') {
            return $orderId;
        }

        // ZaloPay đặt mã đơn trong `data` (JSON).
        $data = (string) ($payload['data'] ?? '');

        if ($data !== '') {
            $decoded = json_decode($data, true);

            if (is_array($decoded) && isset($decoded['order_id'])) {
                return (string) $decoded['order_id'];
            }
        }

        return '';
    }

    /**
     * URL quay lại sau khi thanh toán (kèm mã đơn để tra cứu).
     */
    protected function returnUrl(string $gateway, Payment $payment): string
    {
        $base = (string) (config('payment.'.$gateway.'.return_url')
            ?: route('organization.subscription.payment-return'));

        return $base
            .(str_contains($base, '?') ? '&' : '?')
            .'order_id='.urlencode($payment->order_id);
    }

    /**
     * URL webhook của cổng.
     */
    protected function notifyUrl(string $gateway): string
    {
        return (string) (config('payment.'.$gateway.'.notify_url')
            ?: route('payment.webhook', ['gateway' => $gateway]));
    }
}
