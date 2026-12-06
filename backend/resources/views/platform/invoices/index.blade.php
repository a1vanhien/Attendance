@extends('layouts.app')

@section('title', 'Thanh toán')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Hóa đơn &amp; thanh toán</h1>
            <p class="text-muted small mb-0">Ghi nhận và theo dõi các khoản thanh toán của tổ chức.</p>
        </div>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#invoiceModal">
            <i class="bi bi-plus-lg"></i> Tạo hóa đơn
        </button>
    </div>

    <div class="sap-card">
        <div class="sap-card-header sap-list-filter">
            <form method="GET" class="row g-2 flex-grow-1" style="max-width: 640px;" data-list-filter>
                <div class="col-md-6">
                    <input type="search" name="search" value="{{ request('search') }}"
                           class="form-control form-control-sm" placeholder="Tìm số hóa đơn, mã tham chiếu...">
                </div>
                <div class="col-md-4">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Tất cả trạng thái</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <button class="btn btn-sm btn-primary w-100" type="submit"><i class="bi bi-funnel"></i> Lọc</button>
                </div>
            </form>
        </div>

        <div class="table-responsive" data-live-search>
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Số hóa đơn</th>
                        <th>Tổ chức</th>
                        <th>Kỳ thanh toán</th>
                        <th class="text-end">Tổng tiền</th>
                        <th>Phương thức</th>
                        <th>Trạng thái</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($invoices as $invoice)
                        <tr>
                            <td class="fw-medium">{{ $invoice->invoice_no }}</td>
                            <td>{{ $invoice->organization?->name ?? '—' }}</td>
                            <td class="text-muted small">
                                {{ $invoice->period_start?->format('d/m/Y') ?? '—' }}
                                →
                                {{ $invoice->period_end?->format('d/m/Y') ?? '—' }}
                            </td>
                            <td class="text-end fw-medium">
                                {{ number_format((float) $invoice->total, 0, ',', '.') }} {{ $invoice->currency }}
                            </td>
                            <td class="small">{{ str_replace('_', ' ', $invoice->payment_method) }}</td>
                            <td>
                                @php
                                    $tone = match ($invoice->payment_status) {
                                        'paid' => 'text-bg-success',
                                        'issued' => 'text-bg-info',
                                        'overdue' => 'text-bg-danger',
                                        'draft' => 'text-bg-secondary',
                                        default => 'text-bg-warning',
                                    };
                                @endphp
                                <span class="badge {{ $tone }}">{{ ucfirst($invoice->payment_status) }}</span>
                                @if ($invoice->payment_status === 'paid' && $invoice->paid_at)
                                    <div class="small text-muted mt-1">{{ $invoice->paid_at->format('d/m/Y') }}</div>
                                @endif
                            </td>
                            <td class="text-end">
                                <x-action-menu id="platform-invoice-{{ $invoice->id }}">
                                    @if ($invoice->payment_status !== 'paid')
                                        <button class="dropdown-item" type="button" data-bs-toggle="modal"
                                                data-bs-target="#paidModal"
                                                data-inv-id="{{ $invoice->id }}"
                                                data-inv-no="{{ $invoice->invoice_no }}">
                                            <i class="bi bi-check-lg me-2"></i>Ghi nhận thanh toán
                                        </button>
                                    @endif
                                </x-action-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-0 border-0">
                                <x-empty-state :message="'Chưa có hóa đơn nào.'" icon="bi-receipt" :colspan="7" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($invoices instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $invoices->hasPages())
            @if ($invoices instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                <div class="sap-card-body border-top">{{ $invoices->links() }}</div>
            @endif
        @endif
    </div>

    {{-- Modal tạo hóa đơn --}}
    <div class="modal fade" id="invoiceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" method="POST" action="{{ route('platform.invoices.store') }}">
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title fs-5">Tạo hóa đơn</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small">Tổ chức <span class="text-danger">*</span></label>
                        <select name="organization_id" class="form-select form-select-sm" required>
                            <option value="">-- Chọn tổ chức --</option>
                            @foreach ($organizations as $org)
                                <option value="{{ $org->id }}">{{ $org->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small">Gói dịch vụ <span class="text-danger">*</span></label>
                        <select name="plan_id" class="form-select form-select-sm" required>
                            <option value="">-- Chọn gói --</option>
                            @foreach ($plans as $plan)
                                <option value="{{ $plan->id }}" data-price="{{ $plan->price }}">
                                    {{ $plan->name }} — {{ number_format((float) $plan->price, 0, ',', '.') }} {{ $plan->currency }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small">Thuê bao liên kết</label>
                        <select name="subscription_id" class="form-select form-select-sm">
                            <option value="">-- Không liên kết --</option>
                            @foreach ($subscriptions as $subscription)
                                <option value="{{ $subscription->id }}">
                                    {{ $subscription->organization?->name ?? '—' }} — {{ $subscription->plan?->name ?? '—' }}
                                    (hết hạn {{ $subscription->ends_at?->format('d/m/Y') }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="row g-3">
                        <div class="col-6">
                            <label class="form-label small">Kỳ bắt đầu</label>
                            <input type="date" name="period_start" class="form-control form-control-sm">
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Kỳ kết thúc</label>
                            <input type="date" name="period_end" class="form-control form-control-sm">
                        </div>

                        <div class="col-6">
                            <label class="form-label small">Số tiền <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0" name="amount" value="0"
                                   class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Chiết khấu</label>
                            <input type="number" step="0.01" min="0" name="discount" value="0"
                                   class="form-control form-control-sm">
                        </div>

                        <div class="col-6">
                            <label class="form-label small">Thuế</label>
                            <input type="number" step="0.01" min="0" name="tax_amount" value="0"
                                   class="form-control form-control-sm">
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Phương thức <span class="text-danger">*</span></label>
                            <select name="payment_method" class="form-select form-select-sm" required>
                                <option value="bank_transfer">Chuyển khoản</option>
                                <option value="cash">Tiền mặt</option>
                                <option value="other">Khác</option>
                            </select>
                        </div>

                        <div class="col-6">
                            <label class="form-label small">Hạn thanh toán</label>
                            <input type="date" name="due_at" class="form-control form-control-sm">
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Ghi chú</label>
                            <input type="text" name="note" class="form-control form-control-sm">
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-sm btn-primary">Tạo hóa đơn</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal ghi nhận thanh toán --}}
    <div class="modal fade" id="paidModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" method="POST" id="paidForm">
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title fs-5">Ghi nhận thanh toán</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <p class="text-muted small mb-3" id="paidInvLabel"></p>

                    <label class="form-label small">Mã tham chiếu</label>
                    <input type="text" name="reference_code" class="form-control form-control-sm"
                           placeholder="Số tiền nhận / mã giao dịch">

                    <label class="form-label small mt-3">Biên nhận (JPG / PNG / PDF, tối đa 5 MB)</label>
                    <input type="file" name="evidence" class="form-control form-control-sm"
                           accept=".jpg,.jpeg,.png,.pdf">

                    <label class="form-label small mt-3">Gia hạn thuê bao (số ngày)</label>
                    <input type="number" name="renew_days" class="form-control form-control-sm"
                           min="0" max="3650" value="0"
                           placeholder="0 = không gia hạn">
                    <div class="form-text">Để trống hoặc 0 nếu chỉ ghi nhận thanh toán mà chưa gia hạn.</div>

                    <label class="form-label small mt-3">Ghi chú</label>
                    <input type="text" name="note" class="form-control form-control-sm">
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-sm btn-primary">Xác nhận</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script type="module">
        const paidModal = document.getElementById('paidModal');
        const paidForm = document.getElementById('paidForm');
        const paidInvLabel = document.getElementById('paidInvLabel');

        paidModal?.addEventListener('show.bs.modal', (event) => {
            const button = event.relatedTarget;
            const id = button?.dataset.invId;
            const no = button?.dataset.invNo ?? '';

            paidForm.action = `/platform/invoices/${id}/mark-paid`;
            paidInvLabel.textContent = `Hóa đơn: ${no}`;
        });
    </script>
@endpush
