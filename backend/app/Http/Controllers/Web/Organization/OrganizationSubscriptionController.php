<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Payment\PaymentService;
use App\Services\Subscription\SubscriptionLifecycleService;
use App\Services\Subscription\SubscriptionRequestService;
use App\Services\Subscription\QuotaService;
use App\Services\Subscription\QuotaUpgradeService;
use App\Services\Subscription\StorageQuotaService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Gói dịch vụ & hạn mức của tổ chức (GĐ8 — hạng mục 8.3).
 *
 * Quyền: `organization.subscription.view`.
 *
 * Tổ chức có thể:
 * - Xem gói hiện tại & hạn mức sử dụng.
 * - Thanh toán online (MoMo / ZaloPay) để kích hoạt / gia hạn / nâng cấp gói.
 * - Gửi yêu cầu thuê bao thủ công (fallback khi chưa cấu hình cổng).
 * - Bật / tắt tự gia hạn.
 */
class OrganizationSubscriptionController extends Controller
{
    public function __construct(
        protected SubscriptionLifecycleService $lifecycle,
        protected SubscriptionRequestService $requests,
        protected PaymentService $payments,
        protected QuotaService $quotas,
        protected QuotaUpgradeService $quotaUpgrades,
    ) {}

    public function index(Request $request): View
    {
        $organization = $this->organization($request);

        $subscription = $organization->activeSubscription();

        $pending = $organization->subscriptions()
            ->where('status', Subscription::STATUS_PENDING)
            ->with('plan')
            ->orderByDesc('created_at')
            ->first();

        $plans = Plan::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('price')
            ->get();

        return view('organization.subscription.index', [
            'organization' => $organization,
            'subscription' => $subscription,
            'pendingSubscription' => $pending,
            'usage' => $this->lifecycle->usageStatus($organization),
            'plans' => $plans,
            'gateways' => PaymentService::configuredGateways(),
            'defaultGateway' => $this->payments->defaultGateway(),
            'recentPayments' => $this->recentPayments($organization),
            'storageUsage' => $this->storageUsage($organization),
            'quotaResources' => $this->quotaUpgrades->availableResources($organization),
        ]);
    }

    /**
     * Tình trạng dung lượng lưu trữ so với hạn mức của gói.
     *
     * @return array{used: int, used_mb: float, limit_mb: int|null, ratio: float|null, exceeded: bool}
     */
    protected function storageUsage(Organization $organization): array
    {
        $storage = app(StorageQuotaService::class);

        $used = $storage->usedBytes($organization);
        $limitBytes = $storage->limitBytes($organization);
        $limitMb = $limitBytes === null ? null : (int) round($limitBytes / 1024 / 1024);

        return [
            'used' => $used,
            'used_mb' => round($used / 1024 / 1024, 2),
            'limit_mb' => $limitMb,
            'ratio' => ($limitMb === null || $limitMb <= 0) ? null : round($used / (int) $limitBytes, 4),
            'exceeded' => $limitBytes !== null && $used >= $limitBytes,
        ];
    }

    /**
     * Tổ chức gửi yêu cầu thuê bao (luồng thủ công — fallback).
     */
    public function request(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'plan_id.required' => 'Vui lòng chọn gói dịch vụ mong muốn.',
        ]);

        $plan = Plan::query()->findOrFail((int) $data['plan_id']);

        $this->requests->request(
            $organization,
            $plan,
            $request->user(),
            $data['notes'] ?? null,
        );

        return back()->with('status', 'Đã gửi yêu cầu thuê bao gói "'.$plan->name.'". Yêu cầu đang chờ Super Admin duyệt.');
    }

    /**
     * Tạo giao dịch thanh toán & chuyển hướng sang cổng thanh toán.
     */
    public function checkout(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'gateway' => ['nullable', 'string', 'in:'.implode(',', PaymentService::configuredGateways())],
        ], [
            'plan_id.required' => 'Vui lòng chọn gói dịch vụ mong muốn.',
            'gateway.in' => 'Cổng thanh toán không hợp lệ.',
        ]);

        $plan = Plan::query()->where('is_active', true)->findOrFail((int) $data['plan_id']);

        $subscription = $this->ensureSubscription($organization, $plan);

        try {
            $payment = $this->payments->createForSubscription(
                $organization,
                $subscription,
                $plan,
                $request->user(),
                [
                    'gateway' => $data['gateway'] ?? null,
                ],
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        if ($payment->redirect_url !== null && $payment->redirect_url !== '') {
            return redirect()->away($payment->redirect_url);
        }

        // Cổng thủ công — không có URL chuyển hướng.
        return redirect()
            ->route('organization.subscription.payment-return', ['order_id' => $payment->order_id])
            ->with('status', 'Đã tạo giao dịch '.$payment->order_id.'. Vui lòng chuyển khoản theo hướng dẫn.');
    }

    /**
     * Nâng cấp / đổi gói — tạo giao dịch thanh toán cho gói mới.
     */
    public function upgrade(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'gateway' => ['nullable', 'string', 'in:'.implode(',', PaymentService::configuredGateways())],
        ], [
            'plan_id.required' => 'Vui lòng chọn gói dịch vụ mong muốn.',
        ]);

        $plan = Plan::query()->where('is_active', true)->findOrFail((int) $data['plan_id']);

        $subscription = $organization->activeSubscription()
            ?? $organization->subscriptions()->orderByDesc('id')->first();

        if ($subscription === null) {
            // Chưa có thuê bao nào → tạo mới (giống checkout).
            return $this->checkout($request);
        }

        try {
            $payment = $this->payments->createForSubscription(
                $organization,
                $subscription,
                $plan,
                $request->user(),
                [
                    'gateway' => $data['gateway'] ?? null,
                    'note' => 'Nâng cấp lên gói '.$plan->name.'.',
                ],
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        if ($payment->redirect_url !== null && $payment->redirect_url !== '') {
            return redirect()->away($payment->redirect_url);
        }

        return redirect()
            ->route('organization.subscription.payment-return', ['order_id' => $payment->order_id])
            ->with('status', 'Đã tạo giao dịch nâng cấp '.$payment->order_id.'.');
    }

    /**
     * Trang "đang chờ xác nhận thanh toán".
     *
     * Cổng thanh toán chuyển người dùng về đây sau khi họ thanh toán.
     * Webhook mới là nguồn chân lý — trang này chỉ hiển thị & polling.
     */
    public function paymentReturn(Request $request): View
    {
        $organization = $this->organization($request);

        $orderId = (string) $request->query('order_id', '');

        $payment = $orderId !== ''
            ? Payment::query()->forOrganization($organization)->where('order_id', $orderId)->first()
            : null;

        return view('organization.subscription.payment-result', [
            'organization' => $organization,
            'payment' => $payment,
            'orderId' => $orderId,
        ]);
    }

    /**
     * Polling trạng thái giao dịch.
     */
    public function paymentStatus(Request $request, string $orderId): JsonResponse
    {
        $organization = $this->organization($request);

        $payment = Payment::query()
            ->forOrganization($organization)
            ->where('order_id', $orderId)
            ->first();

        if ($payment === null) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy giao dịch.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'status' => $payment->status,
            'status_label' => Payment::statusLabel($payment->status),
            'order_id' => $payment->order_id,
            'amount' => (float) $payment->amount,
            'currency' => $payment->currency,
            'gateway' => $payment->gateway,
            'gateway_label' => Payment::gatewayLabel($payment->gateway),
            'paid_at' => $payment->paid_at?->toIso8601String(),
            'failure_reason' => $payment->failure_reason,
            'redirect_url' => route('organization.subscription.index'),
        ]);
    }

    /**
     * Bật / tắt tự gia hạn.
     */
    public function toggleAutoRenew(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'auto_renew' => ['required', 'boolean'],
        ]);

        $subscription = $organization->activeSubscription();

        if ($subscription === null) {
            return back()->with('error', 'Tổ chức chưa có gói dịch vụ đang hoạt động.');
        }

        $subscription->update([
            'auto_renew' => (bool) $data['auto_renew'],
        ]);

        return back()->with('status', $data['auto_renew']
            ? 'Đã bật tự gia hạn. Hệ thống sẽ gửi thông báo khi đến hạn gia hạn.'
            : 'Đã tắt tự gia hạn.');
    }

    /**
     * Lịch sử thanh toán (JSON) — dùng cho bảng ở trang gói.
     */
    public function payments(Request $request): JsonResponse
    {
        $organization = $this->organization($request);

        $payments = $this->recentPayments($organization, 50);

        return response()->json([
            'success' => true,
            'data' => $payments->map(fn (Payment $payment): array => [
                'order_id' => $payment->order_id,
                'gateway' => $payment->gateway,
                'gateway_label' => Payment::gatewayLabel($payment->gateway),
                'amount' => (float) $payment->amount,
                'currency' => $payment->currency,
                'status' => $payment->status,
                'status_label' => Payment::statusLabel($payment->status),
                'status_tone' => Payment::statusTone($payment->status),
                'paid_at' => $payment->paid_at?->toIso8601String(),
                'created_at' => $payment->created_at?->toIso8601String(),
                'invoice_id' => $payment->invoice_id,
            ])->all(),
        ]);
    }

    /**
     * Danh sách tài nguyên tổ chức được phép mua thêm hạn mức + báo giá.
     */
    public function quotaUpgrades(Request $request): JsonResponse
    {
        $organization = $this->organization($request);

        $resources = $this->quotaUpgrades->availableResources($organization);

        return response()->json([
            'success' => true,
            'customizable' => $resources !== [],
            'data' => collect($resources)->map(fn (array $meta, string $key): array => $meta + [
                'resource' => $key,
                'current_limit' => $this->quotas->limitFor($organization, $key),
            ])->all(),
        ]);
    }

    /**
     * Mua thêm hạn mức — tạo giao dịch thanh toán cho phần hạn mức vượt.
     */
    public function buyQuotaUpgrade(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'resource' => ['required', 'string'],
            'amount' => ['required', 'integer', 'min:1'],
            'gateway' => ['nullable', 'string', 'in:'.implode(',', PaymentService::configuredGateways())],
        ], [
            'resource.required' => 'Vui lòng chọn hạn mức cần mua thêm.',
            'amount.required' => 'Vui lòng nhập số lượng cần mua thêm.',
        ]);

        $resource = (string) $data['resource'];
        $amount = (int) $data['amount'];

        try {
            $price = $this->quotaUpgrades->price($organization, $resource, $amount);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        $subscription = $organization->activeSubscription();

        if ($subscription === null) {
            return back()->with('error', 'Tổ chức chưa có gói dịch vụ đang hoạt động.');
        }

        $plan = $subscription->plan;

        if ($plan === null) {
            return back()->with('error', 'Không tìm thấy gói dịch vụ hiện tại.');
        }

        try {
            $payment = $this->payments->createForSubscription(
                $organization,
                $subscription,
                $plan,
                $request->user(),
                [
                    'gateway' => $data['gateway'] ?? null,
                    'note' => 'Mua thêm hạn mức: '.$amount.' '.$this->quotaUpgrades->unitLabel($resource).'.',
                    'amount' => $price,
                    'items' => [[
                        'description' => 'Mua thêm hạn mức '.$this->quotaUpgrades->unitLabel($resource),
                        'quantity' => $amount,
                        'unit_price' => round($price / max($amount, 1), 2),
                    ]],
                    'meta' => [
                        'type' => 'quota_upgrade',
                        'resource' => $resource,
                        'amount' => $amount,
                    ],
                ],
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        if ($payment->redirect_url !== null && $payment->redirect_url !== '') {
            return redirect()->away($payment->redirect_url);
        }

        return redirect()
            ->route('organization.subscription.payment-return', ['order_id' => $payment->order_id])
            ->with('status', 'Đã tạo giao dịch mua thêm hạn mức '.$payment->order_id.'.');
    }

    /**
     * Lấy (hoặc tạo) thuê bao cho gói đang thanh toán.
     *
     * Thanh toán là quyết định của tổ chức → không cần Super Admin duyệt.
     * Thue bao tạo ở trạng thái `pending` và sẽ chuyển `active` ngay khi
     * webhook xác nhận thanh toán thành công.
     */
    protected function ensureSubscription(Organization $organization, Plan $plan): Subscription
    {
        $subscription = $organization->activeSubscription();

        if ($subscription !== null) {
            return $subscription;
        }

        $pending = $organization->subscriptions()
            ->where('status', Subscription::STATUS_PENDING)
            ->orderByDesc('id')
            ->first();

        if ($pending !== null) {
            return $pending;
        }

        $subscription = Subscription::query()->create([
            'organization_id' => $organization->getKey(),
            'plan_id' => $plan->getKey(),
            'status' => Subscription::STATUS_PENDING,
            'source' => Subscription::SOURCE_ORGANIZATION,
            'requested_by_user_id' => auth()->id(),
            'starts_at' => now()->toDateString(),
            'ends_at' => now()->addDays((int) $plan->duration_days)->toDateString(),
            'auto_renew' => false,
        ]);

        return $subscription;
    }

    /**
     * Danh sách giao dịch gần đây của tổ chức.
     */
    protected function recentPayments(Organization $organization, int $limit = 10)
    {
        return Payment::query()
            ->forOrganization($organization)
            ->with('plan')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
