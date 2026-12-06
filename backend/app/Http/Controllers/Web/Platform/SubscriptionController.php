<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Web\Concerns\RendersUnpaginatedLists;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Subscription\QuotaService;
use App\Services\Subscription\SubscriptionLifecycleService;
use App\Services\Subscription\SubscriptionRequestService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Quản lý thuê bao (GĐ8 — hạng mục 8.1).
 *
 * - Danh sách thuê bao kèm trạng thái hạn dùng & mức sử dụng.
 * - Gia hạn thủ công (kéo dài từ ngày hết hạn hiện tại).
 * - Tạm dừng / kích hoạt lại.
 * /
 */
class SubscriptionController extends Controller
{
    use RendersUnpaginatedLists;

    public function __construct(
        protected SubscriptionLifecycleService $lifecycle,
        protected QuotaService $quotas,
        protected SubscriptionRequestService $requests,
    ) {}

    public function index(Request $request): View
    {
        $subscriptions = Subscription::query()
            ->acrossOrganizations()
            ->with(['organization', 'plan', 'requester'])
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('source'), fn ($query) => $query->where('source', $request->string('source')))
            ->orderByDesc('created_at');

        $subscriptions = $this->listResults($subscriptions);

        return view('platform.subscriptions.index', [
            'subscriptions' => $subscriptions,
            'statuses' => [
                Subscription::STATUS_PENDING,
                Subscription::STATUS_ACTIVE,
                Subscription::STATUS_EXPIRED,
                Subscription::STATUS_CANCELLED,
                Subscription::STATUS_SUSPENDED,
            ],
            'sources' => [
                Subscription::SOURCE_ORGANIZATION => 'Tổ chức tự xin',
                Subscription::SOURCE_PLATFORM => 'Super Admin gán',
            ],
            'pendingCount' => Subscription::query()
                ->acrossOrganizations()
                ->where('status', Subscription::STATUS_PENDING)
                ->count(),
            'organizations' => Organization::query()->orderBy('name')->get(),
            'plans' => Plan::query()->where('is_active', true)->orderBy('code')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after_or_equal:starts_at'],
            'auto_renew' => ['boolean'],
        ]);

        Subscription::create($data + [
            'status' => Subscription::STATUS_ACTIVE,
            'source' => Subscription::SOURCE_PLATFORM,
        ]);

        return back()->with('status', 'Đã tạo thuê bao.');
    }

    /**
     * Duyệt yêu cầu thuê bao do tổ chức gửi.
     * /
     */
    public function approve(Request $request, Subscription $subscription): RedirectResponse
    {
        abort_unless($subscription->status === Subscription::STATUS_PENDING, 422, 'Yêu cầu này không còn ở trạng thái chờ duyệt.');

        $this->requests->approve($subscription, $request->user()?->getKey());

        return back()->with('status', 'Đã duyệt thuê bao và kích hoạt tổ chức.');
    }

    /**
     * Từ chối yêu cầu thuê bao.
     * /
     */
    public function reject(Request $request, Subscription $subscription): RedirectResponse
    {
        abort_unless($subscription->status === Subscription::STATUS_PENDING, 422, 'Yêu cầu này không còn ở trạng thái chờ duyệt.');

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->requests->reject($subscription, $data['reason'] ?? null);

        return back()->with('status', 'Đã từ chối yêu cầu thuê bao.');
    }

    /**
     * Gia hạn thuê bao thêm một kỳ theo gói hiện tại.
     * /
     */
    public function renew(Request $request, Subscription $subscription): RedirectResponse
    {
        $request->validate([
            'duration_days' => ['required', 'integer', 'min:1'],
        ]);

        $days = (int) $request->integer('duration_days');

        $this->lifecycle->renew($subscription, $days);

        return back()->with('status', 'Đã gia hạn thuê bao thêm '.$days.' ngày.');
    }

    /**
     * Gia hạn theo đúng thời hạn mặc định của gói (1 click).
     * /
     */
    public function renewByPlan(Request $request, Subscription $subscription): RedirectResponse
    {
        $days = (int) ($subscription->plan?->duration_days ?? 30);

        $this->lifecycle->renew($subscription, $days);

        return back()->with('status', 'Đã gia hạn thuê bao thêm '.$days.' ngày theo gói.');
    }

    public function suspend(Request $request, Subscription $subscription): RedirectResponse
    {
        $subscription->update(['status' => Subscription::STATUS_SUSPENDED]);

        return back()->with('status', 'Đã tạm dừng thuê bao.');
    }

    /**
     * Kích hoạt lại thuê bao đã bị tạm dừng / hết hạn.
     * /
     */
    public function reactivate(Request $request, Subscription $subscription): RedirectResponse
    {
        $subscription->update(['status' => Subscription::STATUS_ACTIVE]);

        $organization = $subscription->organization;

        if ($organization !== null && $organization->status === Organization::STATUS_EXPIRED) {
            $organization->forceFill(['status' => Organization::STATUS_ACTIVE])->save();
        }

        return back()->with('status', 'Đã kích hoạt lại thuê bao.');
    }

    /**
     * Nâng cấp / đổi gói trực tiếp (Super Admin).
     *
     * Đổi `plan_id`, kéo dài `ends_at` theo kỳ hạn của gói mới và đặt lại
     * bộ đếm hạn mức của kỳ hiện tại.
     */
    public function upgrade(Request $request, Subscription $subscription): RedirectResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
        ], [
            'plan_id.required' => 'Vui lòng chọn gói dịch vụ mới.',
        ]);

        $plan = Plan::query()->findOrFail((int) $data['plan_id']);

        $this->lifecycle->upgrade($subscription, $plan);

        return back()->with('status', 'Đã nâng cấp lên gói "'.$plan->name.'".');
    }

    /**
     * Gia hạn thêm N ngày (Super Admin) — tuỳ chọn ghi nhận hóa đơn 0đ cho
     * thuê bao nội bộ.
     */
    public function extend(Request $request, Subscription $subscription): RedirectResponse
    {
        $data = $request->validate([
            'duration_days' => ['required', 'integer', 'min:1'],
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'create_invoice' => ['nullable', 'boolean'],
        ], [
            'duration_days.required' => 'Vui lòng nhập số ngày gia hạn.',
        ]);

        $days = (int) $data['duration_days'];

        // Nếu chọn gói mới → nâng cấp (đổi gói + kéo dài theo kỳ hạn gói).
        if (! empty($data['plan_id'])) {
            $plan = Plan::query()->findOrFail((int) $data['plan_id']);

            $this->lifecycle->upgrade($subscription, $plan);
            $this->lifecycle->renew($subscription, $days);

            return back()->with('status', sprintf(
                'Đã nâng cấp lên gói "%s" và gia hạn thêm %d ngày.',
                $plan->name,
                $days,
            ));
        }

        $this->lifecycle->renew($subscription, $days);

        if ($request->boolean('create_invoice')) {
            $this->createInternalInvoice($subscription);
        }

        return back()->with('status', 'Đã gia hạn thuê bao thêm '.$days.' ngày.');
    }

    /**
     * Huỷ thuê bao & tắt tự gia hạn (Super Admin).
     */
    public function cancel(Request $request, Subscription $subscription): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $subscription->update([
            'status' => Subscription::STATUS_CANCELLED,
            'auto_renew' => false,
            'cancelled_at' => now(),
            'notes' => $data['reason'] ?? $subscription->notes,
        ]);

        return back()->with('status', 'Đã huỷ thuê bao và tắt tự gia hạn.');
    }

    /**
     * Bật / tắt tự gia hạn (Super Admin).
     */
    public function toggleAutoRenew(Request $request, Subscription $subscription): RedirectResponse
    {
        $enabled = ! $subscription->auto_renew;

        $subscription->update(['auto_renew' => $enabled]);

        return back()->with('status', $enabled
            ? 'Đã bật tự gia hạn cho thuê bao này.'
            : 'Đã tắt tự gia hạn cho thuê bao này.');
    }

    /**
     * Tạo hóa đơn 0đ cho thuê bao nội bộ (Super Admin gia hạn trực tiếp).
     */
    protected function createInternalInvoice(Subscription $subscription): void
    {
        $organization = $subscription->organization;
        $plan = $subscription->plan;

        if ($organization === null || $plan === null) {
            return;
        }

        app(\App\Services\Subscription\InvoiceService::class)->createForSubscription(
            $organization,
            $subscription,
            $plan,
            [
                'payment_method' => 'other',
                'note' => 'Gia hạn trực tiếp bởi Super Admin.',
            ],
            auth()->id(),
        );
    }
}
