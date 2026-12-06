<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Web\Concerns\RendersUnpaginatedLists;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Payment;
use App\Services\Payment\PaymentService;
use App\Services\Subscription\SubscriptionActivationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Quản lý giao dịch thanh toán online (nền tảng).
 *
 * - Danh sách giao dịch, lọc theo cổng / trạng thái / tổ chức / thời gian.
 * - Thống kê doanh thu theo cổng & theo tháng.
 * - Đối soát lại giao dịch (khi cổng gửi lại webhook do lỗi mạng).
 * - Đánh dấu thất bại / hoàn tiền.
 */
class PaymentController extends Controller
{
    use RendersUnpaginatedLists;

    public function index(Request $request): View
    {
        $payments = Payment::query()
            ->withoutGlobalScopes()
            ->with(['organization', 'plan', 'subscription'])
            ->when($request->filled('gateway'), fn ($query) => $query->where('gateway', $request->string('gateway')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('organization_id'), fn ($query) => $query->where('organization_id', $request->integer('organization_id')))
            ->when($request->filled('from'), fn ($query) => $query->where('created_at', '>=', $request->date('from')->startOfDay()))
            ->when($request->filled('to'), fn ($query) => $query->where('created_at', '<=', $request->date('to')->endOfDay()))
            ->when($request->string('search')->isNotEmpty(), function ($query) use ($request) {
                $search = '%'.$request->string('search')->trim().'%';

                $query->where(function ($q) use ($search) {
                    $q->where('order_id', 'like', $search)
                        ->orWhere('gateway_transaction_id', 'like', $search);
                });
            })
            ->orderByDesc('created_at');

        $payments = $this->listResults($payments);

        return view('platform.payments.index', [
            'payments' => $payments,
            'gateways' => PaymentService::availableGateways(),
            'statuses' => [
                Payment::STATUS_PENDING,
                Payment::STATUS_PROCESSING,
                Payment::STATUS_SUCCEEDED,
                Payment::STATUS_FAILED,
                Payment::STATUS_CANCELLED,
                Payment::STATUS_REFUNDED,
            ],
            'organizations' => Organization::query()->orderBy('name')->get(),
            'revenueByGateway' => $this->revenueByGateway(),
            'revenueByMonth' => $this->revenueByMonth(),
            'summary' => $this->summary(),
        ]);
    }

    /**
     * Đối soát lại một giao dịch — dùng khi cổng gửi lại webhook do lỗi
     * mạng, hoặc khi cần kích hoạt gói thủ công sau khi đã xác minh.
     */
    public function reconcile(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate([
            'gateway_transaction_id' => ['nullable', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'min:0'],
        ], [
            'amount.required' => 'Vui lòng nhập số tiền thực tế đã thanh toán.',
        ]);

        if ($payment->isSucceeded()) {
            return back()->with('error', 'Giao dịch đã thành công — không cần đối soát lại.');
        }

        // Số tiền phải khớp hóa đơn để không kích hoạt gói sai giá.
        $invoice = $payment->invoice;

        if ($invoice !== null && abs((float) $data['amount'] - (float) $invoice->total) > 0.01) {
            return back()->with('error', sprintf(
                'Số tiền (%s) không khớp tổng hóa đơn (%s). Không thể đối soát.',
                number_format((float) $data['amount'], 0, ',', '.'),
                number_format((float) $invoice->total, 0, ',', '.'),
            ));
        }

        DB::transaction(function () use ($payment, $data): void {
            $payment->update([
                'status' => Payment::STATUS_SUCCEEDED,
                'amount' => (float) $data['amount'],
                'gateway_transaction_id' => $data['gateway_transaction_id'] ?? $payment->gateway_transaction_id,
                'paid_at' => now(),
                'failure_reason' => null,
            ]);

            app(SubscriptionActivationService::class)->activateForPayment($payment->fresh());
        });

        return back()->with('status', 'Đã đối soát & kích hoạt gói cho giao dịch '.$payment->order_id.'.');
    }

    /**
     * Đánh dấu giao dịch thất bại (dùng khi khách huỷ thanh toán).
     */
    public function markFailed(Request $request, Payment $payment): RedirectResponse
    {
        if ($payment->isSucceeded()) {
            return back()->with('error', 'Không thể đánh dấu thất bại cho giao dịch đã thành công.');
        }

        $data = $request->validate([
            'failure_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $payment->update([
            'status' => Payment::STATUS_FAILED,
            'failure_reason' => $data['failure_reason'] ?? 'Đánh dấu thất bại thủ công bởi Super Admin.',
        ]);

        return back()->with('status', 'Đã đánh dấu giao dịch '.$payment->order_id.' là thất bại.');
    }

    /**
     * Đánh dấu hoàn tiền.
     */
    public function refund(Request $request, Payment $payment): RedirectResponse
    {
        if (! $payment->isSucceeded()) {
            return back()->with('error', 'Chỉ hoàn tiền được giao dịch đã thành công.');
        }

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $payment->update([
            'status' => Payment::STATUS_REFUNDED,
            'failure_reason' => $data['reason'] ?? null,
        ]);

        return back()->with('status', 'Đã đánh dấu hoàn tiền giao dịch '.$payment->order_id.'.');
    }

    /**
     * Doanh thu theo cổng thanh toán.
     *
     * @return array<string, array{count: int, total: float}>
     */
    protected function revenueByGateway(): array
    {
        $rows = Payment::query()
            ->withoutGlobalScopes()
            ->where('status', Payment::STATUS_SUCCEEDED)
            ->selectRaw('gateway, COUNT(*) as total_count, SUM(amount) as total_amount')
            ->groupBy('gateway')
            ->get();

        $result = [];

        foreach (PaymentService::availableGateways() as $gateway) {
            $result[$gateway] = ['count' => 0, 'total' => 0.0];
        }

        foreach ($rows as $row) {
            $result[$row->gateway] = [
                'count' => (int) $row->total_count,
                'total' => (float) $row->total_amount,
            ];
        }

        return $result;
    }

    /**
     * Doanh thu theo tháng (12 tháng gần nhất).
     *
     * @return array<int, array{month: string, label: string, total: float, count: int}>
     */
    protected function revenueByMonth(): array
    {
        $rows = Payment::query()
            ->withoutGlobalScopes()
            ->where('status', Payment::STATUS_SUCCEEDED)
            ->where('paid_at', '>=', now()->subMonths(11)->startOfMonth())
            ->selectRaw($this->monthKeyExpression().' as month_key, SUM(amount) as total_amount')
            ->groupBy('month_key')
            ->pluck('total_amount', 'month_key');

        $counts = Payment::query()
            ->withoutGlobalScopes()
            ->where('status', Payment::STATUS_SUCCEEDED)
            ->where('paid_at', '>=', now()->subMonths(11)->startOfMonth())
            ->selectRaw($this->monthKeyExpression().' as month_key, COUNT(*) as total_count')
            ->groupBy('month_key')
            ->pluck('total_count', 'month_key');

        $result = [];

        for ($i = 11; $i >= 0; $i--) {
            $date = now()->subMonths($i)->startOfMonth();
            $key = $date->format('Y-m');

            $result[] = [
                'month' => $key,
                'label' => $date->format('m/Y'),
                'total' => (float) ($rows[$key] ?? 0),
                'count' => (int) ($counts[$key] ?? 0),
            ];
        }

        return $result;
    }

    /**
     * Biểu thức SQL sinh khoá tháng (`Y-m`), tương thích cả MySQL và SQLite.
     */
    protected function monthKeyExpression(): string
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return "STRFTIME('%Y-%m', paid_at)";
        }

        return "DATE_FORMAT(paid_at, '%Y-%m')";
    }

    /**
     * Tổng quan nhanh.
     *
     * @return array<string, mixed>
     */
    protected function summary(): array
    {
        $rows = Payment::query()
            ->withoutGlobalScopes()
            ->selectRaw('status, COUNT(*) as total_count, SUM(amount) as total_amount')
            ->groupBy('status')
            ->get();

        $summary = [
            'total' => 0,
            'total_amount' => 0.0,
            'succeeded' => 0,
            'succeeded_amount' => 0.0,
            'pending' => 0,
            'failed' => 0,
        ];

        foreach ($rows as $row) {
            $count = (int) $row->total_count;
            $amount = (float) $row->total_amount;

            $summary['total'] += $count;
            $summary['total_amount'] += $amount;

            if (isset($summary[$row->status])) {
                $summary[$row->status] = $count;
            }

            if ($row->status === Payment::STATUS_SUCCEEDED) {
                $summary['succeeded_amount'] = $amount;
            }
        }

        return $summary;
    }
}
