<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Subscription\SubscriptionLifecycleService;
use App\Services\Subscription\SubscriptionRequestService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Gói dịch vụ & hạn mức của tổ chức (GĐ8 — hạng mục 8.3).
 *
 * Quyền: `organization.subscription.view`.
 *
 * Tổ chức có thể tự chọn gói và gửi yêu cầu thuê bao; Super Admin duyệt
 * thì thuê bao chuyển sang `active` và tổ chức được kích hoạt.
 */
class OrganizationSubscriptionController extends Controller
{
    public function __construct(
        protected SubscriptionLifecycleService $lifecycle,
        protected SubscriptionRequestService $requests,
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

        return view('organization.subscription.index', [
            'organization' => $organization,
            'subscription' => $subscription,
            'pendingSubscription' => $pending,
            'usage' => $this->lifecycle->usageStatus($organization),
            'plans' => Plan::query()->where('is_active', true)->orderBy('price')->get(),
        ]);
    }

    /**
     * Tổ chức gửi yêu cầu thuê bao.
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

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
