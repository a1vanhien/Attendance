<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Web\Concerns\RendersUnpaginatedLists;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\InvoiceEvidence;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Subscription\InvoiceService;
use App\Services\Subscription\SubscriptionLifecycleService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Quản lý hóa đơn & thanh toán thủ công (GĐ8 — hạng mục 8.1 & 8.2).
 * /
 */
class InvoiceController extends Controller
{
    use RendersUnpaginatedLists;

    public function __construct(
        protected InvoiceService $invoices,
        protected SubscriptionLifecycleService $subscriptions,
    ) {}

    public function index(Request $request): View
    {
        $invoices = Invoice::query()
            ->acrossOrganizations()
            ->with('organization')
            ->when($request->filled('status'), fn ($query) => $query->where('payment_status', $request->string('status')))
            ->when($request->string('search')->isNotEmpty(), function ($query) use ($request) {
                $search = '%'.$request->string('search')->trim().'%';

                $query->where(function ($q) use ($search) {
                    $q->where('invoice_no', 'like', $search)
                        ->orWhere('reference_code', 'like', $search);
                });
            })
            ->orderByDesc('created_at');

        $invoices = $this->listResults($invoices);

        return view('platform.invoices.index', [
            'invoices' => $invoices,
            'statuses' => [
                Invoice::STATUS_DRAFT,
                Invoice::STATUS_ISSUED,
                Invoice::STATUS_PAID,
                Invoice::STATUS_OVERDUE,
                Invoice::STATUS_CANCELLED,
                Invoice::STATUS_REFUNDED,
            ],
            'organizations' => Organization::query()->orderBy('name')->get(),
            'subscriptions' => Subscription::query()->acrossOrganizations()->with('plan')->get(),
            'plans' => Plan::query()->where('is_active', true)->orderBy('code')->get(),
        ]);
    }

    /**
     * Tạo hóa đơn thủ công (giai đoạn đầu chưa có cổng thanh toán tự động).
     * /
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'subscription_id' => ['nullable', 'integer', 'exists:subscriptions,id'],
            'period_start' => ['nullable', 'date'],
            'period_end' => ['nullable', 'date'],
            'amount' => ['required', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['required', 'in:bank_transfer,cash,other'],
            'due_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $amount = (float) $data['amount'];
        $discount = (float) ($data['discount'] ?? 0);
        $tax = (float) ($data['tax_amount'] ?? 0);

        Invoice::create($data + [
            'invoice_no' => $this->invoices->nextInvoiceNumber(),
            'total' => max($amount - $discount + $tax, 0),
            'currency' => (string) config('subscription.default_currency', 'VND'),
            'payment_status' => Invoice::STATUS_ISSUED,
            'issued_at' => now(),
            'created_by' => $request->user()?->getKey(),
        ]);

        return back()->with('status', 'Đã tạo hóa đơn.');
    }

    /**
     * Ghi nhận thanh toán thủ công + đính kèm biên nhận.
     * /
     */
    public function markPaid(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'reference_code' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
            'renew_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ], [
            'evidence.mimes' => 'Biên nhận phải là ảnh JPG/PNG hoặc file PDF.',
            'evidence.max' => 'Kích thước biên nhận tối đa 5 MB.',
        ]);

        $this->invoices->markPaid($invoice, $data, $request->user()?->getKey());

        if ($request->hasFile('evidence')) {
            $this->invoices->attachEvidence(
                $invoice,
                $request->file('evidence'),
                $request->user()?->getKey()
            );
        }

        return back()->with('status', 'Đã ghi nhận thanh toán hóa đơn '.$invoice->invoice_no.'.');
    }

    /**
     * Tải biên nhận thanh toán.
     * /
     */
    public function downloadEvidence(Request $request, InvoiceEvidence $evidence): BinaryFileResponse
    {
        $invoice = $evidence->invoice;

        abort_if($invoice === null, 404);

        $path = InvoiceService::evidencePath($evidence);

        abort_unless(is_file($path), 404);

        return response()->download($path, $evidence->original_name ?? basename($evidence->path));
    }

    /**
     * Xoá biên nhận.
     * /
     */
    public function destroyEvidence(Request $request, InvoiceEvidence $evidence): RedirectResponse
    {
        $invoice = $evidence->invoice;

        abort_if($invoice === null, 404);

        Storage::disk('local')->delete($evidence->path);

        $evidence->delete();

        return back()->with('status', 'Đã xoá biên nhận.');
    }
}
