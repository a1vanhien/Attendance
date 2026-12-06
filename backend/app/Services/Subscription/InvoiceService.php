<?php

namespace App\Services\Subscription;

use App\Models\Invoice;
use App\Models\InvoiceEvidence;
use App\Models\InvoiceItem;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Hóa đơn & thanh toán thủ công (GĐ8 — hạng mục 8.2).
 *
 * Giai đoạn đầu không có cổng thanh toán tự động: Super Admin tạo hóa đơn,
 * tổ chức chuyển khoản, Super Admin ghi nhận thanh toán kèm biên nhận.
 *
 * Quy tắc:
 * - Số hóa đơn `INV-{yyyymm}-{seq}` — duy nhất toàn hệ thống.
 * - Biên nhận lưu trên disk `local` (private), tải xuống qua route có
 * kiểm tra quyền (không phục vụ trực tiếp qua `public/`).
 * - Ghi nhận thanh toán tự động gia hạn thuê bao nếu hóa đơn gắn với
 * một subscription đang hoạt động.
*/
class InvoiceService
{
    /**
     * Định dạng số tiền theo chuẩn VND.
    */
    public static function formatAmount(float $amount, string $currency = 'VND'): string
    {
        if ($currency === 'VND') {
            return number_format($amount, 0, ',', '.');
        }

        return number_format($amount, 2, '.', ',');
    }

    /**
     * Tạo hóa đơn từ gói dịch vụ.
     *
     * @param  array{items?: array<int, array{description: string, quantity?: int, unit_price?: float}>, period_start?: string|null, period_end?: string|null, due_at?: string|null, discount?: float|null, tax_amount?: float|null, payment_method?: string|null, note?: string|null, subscription_id?: int|null}  $data
    */
    public function createForSubscription(
        Organization $organization,
        Subscription $subscription,
        Plan $plan,
        array $data = [],
        ?int $createdBy = null,
    ): Invoice {
        return DB::transaction(function () use ($organization, $subscription, $plan, $data, $createdBy): Invoice {
            $items = $data['items'] ?? [[
                'description' => 'Gói dịch vụ '.$plan->name,
                'quantity' => 1,
                'unit_price' => (float) $plan->price,
            ]];

            $amount = 0.0;

            foreach ($items as $item) {
                $amount += (float) ($item['unit_price'] ?? 0) * (int) ($item['quantity'] ?? 1);
            }

            $discount = (float) ($data['discount'] ?? 0);
            $tax = (float) ($data['tax_amount'] ?? 0);
            $total = max($amount - $discount + $tax, 0);

            $invoice = Invoice::query()->create([
                'organization_id' => $organization->getKey(),
                'subscription_id' => $subscription->getKey(),
                'invoice_no' => $this->nextInvoiceNumber(),
                'period_start' => $data['period_start'] ?? $subscription->starts_at?->toDateString(),
                'period_end' => $data['period_end'] ?? $subscription->ends_at?->toDateString(),
                'amount' => $amount,
                'discount' => $discount,
                'tax_amount' => $tax,
                'total' => $total,
                'currency' => (string) config('subscription.default_currency', 'VND'),
                'payment_method' => $data['payment_method'] ?? 'bank_transfer',
                'payment_status' => Invoice::STATUS_ISSUED,
                'issued_at' => now(),
                'due_at' => $data['due_at'] ?? now()->addDays((int) config('subscription.invoice_due_days', 14))->toDateString(),
                'note' => $data['note'] ?? null,
                'created_by' => $createdBy,
            ]);

            foreach ($items as $item) {
                $quantity = (int) ($item['quantity'] ?? 1);
                $unitPrice = (float) ($item['unit_price'] ?? 0);

                InvoiceItem::query()->create([
                    'invoice_id' => $invoice->getKey(),
                    'description' => (string) $item['description'],
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'amount' => $unitPrice * $quantity,
                ]);
            }

            return $invoice->fresh();
        });
    }

    /**
     * Ghi nhận thanh toán thủ công.
     *
     * @param  array{reference_code?: string|null, note?: string|null, renew_days?: int|null}  $data
    */
    public function markPaid(Invoice $invoice, array $data = [], ?int $paidBy = null): Invoice
    {
        DB::transaction(function () use ($invoice, $data): void {
            $invoice->update([
                'payment_status' => Invoice::STATUS_PAID,
                'paid_at' => now(),
                'reference_code' => $data['reference_code'] ?? $invoice->reference_code,
                'note' => $data['note'] ?? $invoice->note,
            ]);

            $subscription = $invoice->subscription;

            if ($subscription === null) {
                return;
            }

            $renewDays = (int) ($data['renew_days'] ?? $subscription->auto_renew_days ?? 0);

            if ($renewDays > 0) {
                app(SubscriptionLifecycleService::class)->renew($subscription, $renewDays);
            } elseif ($subscription->status !== Subscription::STATUS_ACTIVE) {
                $subscription->update(['status' => Subscription::STATUS_ACTIVE]);
            }
        });

        return $invoice->fresh();
    }

    /**
     * Đính kèm biên nhận thanh toán.
     *
     * @throws \App\Exceptions\QuotaExceededException khi vượt hạn mức dung
     *         lượng lưu trữ của gói dịch vụ.
     */
    public function attachEvidence(Invoice $invoice, UploadedFile $file, ?int $uploadedBy = null): InvoiceEvidence
    {
        $organization = $invoice->organization;

        if ($organization !== null) {
            app(StorageQuotaService::class)->assertCanStore($organization, (int) $file->getSize());
        }

        $path = $file->store('invoices/'.$invoice->getKey(), 'local');

        return InvoiceEvidence::query()->create([
            'invoice_id' => $invoice->getKey(),
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
            'uploaded_by' => $uploadedBy,
        ]);
    }

    /**
     * Danh sách biên nhận của hóa đơn.
     *
     * @return Collection<int, InvoiceEvidence>
    */
    public function evidences(Invoice $invoice): Collection
    {
        return InvoiceEvidence::query()
            ->where('invoice_id', $invoice->getKey())
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * Đường dẫn tuyệt đối của biên nhận trên disk private.
    */
    public static function evidencePath(InvoiceEvidence $evidence): string
    {
        return Storage::disk('local')->path($evidence->path);
    }

    /**
     * Đánh dấu hóa đơn quá hạn (job định kỳ).
    */
    public function markOverdue(int $graceDays = 0): int
    {
        $cutoff = now()->subDays($graceDays)->toDateString();

        return Invoice::query()
            ->acrossOrganizations()
            ->where('payment_status', Invoice::STATUS_ISSUED)
            ->whereNotNull('due_at')
            ->whereDate('due_at', '<', $cutoff)
            ->update(['payment_status' => Invoice::STATUS_OVERDUE]);
    }

    /**
     * Sinh số hóa đơn dạng INV-{yyyymm}-{seq}.
    */
    public function nextInvoiceNumber(): string
    {
        $prefix = 'INV-'.now()->format('Ym');
        $count = Invoice::query()->where('invoice_no', 'like', $prefix.'%')->count() + 1;

        do {
            $number = $prefix.'-'.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            $count++;
        } while (Invoice::query()->where('invoice_no', $number)->exists());

        return $number;
    }

    /**
     * Tổng hợp doanh thu theo tháng (dashboard nền tảng).
     *
     * @return array<string, float>
    */
    public function revenueByMonth(int $months = 6): array
    {
        $result = [];

        for ($offset = $months - 1; $offset >= 0; $offset--) {
            $month = Carbon::now()->subMonths($offset);
            $result[$month->format('Y-m')] = 0.0;
        }

        $rows = Invoice::query()
            ->acrossOrganizations()
            ->where('payment_status', Invoice::STATUS_PAID)
            ->where('paid_at', '>=', Carbon::now()->subMonths($months - 1)->startOfMonth())
            ->get(['paid_at', 'total']);

        foreach ($rows as $invoice) {
            $key = Carbon::parse($invoice->paid_at)->format('Y-m');

            if (isset($result[$key])) {
                $result[$key] += (float) $invoice->total;
            }
        }

        return $result;
    }
}
