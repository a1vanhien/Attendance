<?php

namespace App\Http\Controllers\Web\Platform;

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
 */
class SubscriptionController extends Controller
{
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
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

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
     */
    public function approve(Request $request, Subscription $subscription): RedirectResponse
    {
        abort_unless($subscription->status === Subscription::STATUS_PENDING, 422, 'Yêu cầu này không còn ở trạng thái chờ duyệt.');

        $this->requests->approve($subscription, $request->user()?->getKey());

        return back()->with('status', 'Đã duyệt thuê bao và kích hoạt tổ chức.');
    }

    /**
     * Từ chối yêu cầu thuê bao.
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
}
