@extends('layouts.app')

@section('title', 'Giao dịch thanh toán')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Giao dịch thanh toán</h1>
            <p class="text-muted small mb-0">Theo dõi &amp; đối soát các giao dịch MoMo / ZaloPay.</p>
        </div>
    </div>

    {{-- Thống kê nhanh --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="sap-card h-100">
                <div class="sap-card-body">
                    <div class="text-muted small">Tổng giao dịch</div>
                    <div class="fs-4 fw-semibold">{{ number_format($summary['total']) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="sap-card h-100">
                <div class="sap-card-body">
                    <div class="text-muted small">Thành công</div>
                    <div class="fs-4 fw-semibold text-success">{{ number_format($summary['succeeded']) }}</div>
                    <div class="small text-muted">{{ number_format($summary['succeeded_amount'], 0, ',', '.') }} đ</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="sap-card h-100">
                <div class="sap-card-body">
                    <div class="text-muted small">Đang chờ</div>
                    <div class="fs-4 fw-semibold text-warning">{{ number_format($summary['pending']) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="sap-card h-100">
                <div class="sap-card-body">
                    <div class="text-muted small">Thất bại</div>
                    <div class="fs-4 fw-semibold text-danger">{{ number_format($summary['failed']) }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        {{-- Doanh thu theo cổng --}}
        <div class="col-12 col-lg-5">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Doanh thu theo cổng</h2>
                </div>
                <div class="sap-card-body">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr class="small text-muted">
                                <th>Cổng</th>
                                <th class="text-end">Số giao dịch</th>
                                <th class="text-end">Doanh thu</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($revenueByGateway as $gateway => $stats)
                                <tr>
                                    <td>{{ \App\Models\Payment::gatewayLabel($gateway) }}</td>
                                    <td class="text-end">{{ number_format($stats['count']) }}</td>
                                    <td class="text-end fw-medium">{{ number_format($stats['total'], 0, ',', '.') }} đ</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Doanh thu theo tháng --}}
        <div class="col-12 col-lg-7">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Doanh thu 12 tháng gần nhất</h2>
                </div>
                <div class="sap-card-body">
                    @php
                        $maxRevenue = max(1, max(array_map(fn ($row) => $row['total'], $revenueByMonth)));
                    @endphp
                    @foreach ($revenueByMonth as $row)
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <span class="small text-muted" style="width: 48px;">{{ $row['label'] }}</span>
                            <div class="flex-grow-1" style="height: 10px; background: var(--sap-surface-muted, #eef1f5); border-radius: 4px;">
                                <div style="height: 10px; width: {{ round($row['total'] / $maxRevenue * 100, 1) }}%; background: var(--bs-primary, #0d6efd); border-radius: 4px;"></div>
                            </div>
                            <span class="small text-end" style="width: 120px;">
                                {{ number_format($row['total'], 0, ',', '.') }} đ
                                <span class="text-muted">({{ $row['count'] }})</span>
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="sap-card">
        <div class="sap-card-header sap-list-filter">
            <form method="GET" class="row g-2 flex-grow-1" style="max-width: 860px;" data-list-filter>
                <div class="col-md-3">
                    <input type="search" name="search" value="{{ request('search') }}"
                           class="form-control form-control-sm" placeholder="Tìm mã đơn, mã giao dịch...">
                </div>
                <div class="col-md-2">
                    <select name="gateway" class="form-select form-select-sm">
                        <option value="">Mọi cổng</option>
                        @foreach ($gateways as $gateway)
                            <option value="{{ $gateway }}" @selected(request('gateway') === $gateway)>
                                {{ \App\Models\Payment::gatewayLabel($gateway) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Tất cả trạng thái</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>
                                {{ \App\Models\Payment::statusLabel($status) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <select name="organization_id" class="form-select form-select-sm">
                        <option value="">Mọi tổ chức</option>
                        @foreach ($organizations as $org)
                            <option value="{{ $org->id }}" @selected((int) request('organization_id') === $org->id)>
                                {{ $org->name }}
                            </option>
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
                        <th>Mã đơn</th>
                        <th>Tổ chức</th>
                        <th>Gói</th>
                        <th>Cổng</th>
                        <th class="text-end">Số tiền</th>
                        <th>Trạng thái</th>
                        <th>Thời điểm</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($payments as $payment)
                        <tr>
                            <td>
                                <span class="fw-medium small">{{ $payment->order_id }}</span>
                                @if ($payment->gateway_transaction_id)
                                    <div class="small text-muted">{{ $payment->gateway_transaction_id }}</div>
                                @endif
                            </td>
                            <td>{{ $payment->organization?->name ?? '—' }}</td>
                            <td>
                                <span class="badge text-bg-light border">{{ $payment->plan?->name ?? '—' }}</span>
                            </td>
                            <td class="small">{{ \App\Models\Payment::gatewayLabel($payment->gateway) }}</td>
                            <td class="text-end fw-medium">
                                {{ number_format((float) $payment->amount, 0, ',', '.') }} {{ $payment->currency }}
                            </td>
                            <td>
                                <span class="badge text-bg-{{ \App\Models\Payment::statusTone($payment->status) }}">
                                    {{ \App\Models\Payment::statusLabel($payment->status) }}
                                </span>
                                @if ($payment->failure_reason)
                                    <div class="small text-danger mt-1">{{ $payment->failure_reason }}</div>
                                @endif
                            </td>
                            <td class="text-muted small">
                                {{ $payment->paid_at?->format('d/m/Y H:i') ?? $payment->created_at?->format('d/m/Y H:i') }}
                            </td>
                            <td class="text-end">
                                <x-action-menu id="platform-payment-{{ $payment->id }}">
                                    @if (! $payment->isSucceeded())
                                        <button class="dropdown-item" type="button" data-bs-toggle="modal"
                                                data-bs-target="#reconcileModal"
                                                data-pay-id="{{ $payment->id }}"
                                                data-pay-order="{{ $payment->order_id }}"
                                                data-pay-amount="{{ (float) $payment->amount }}">
                                            <i class="bi bi-arrow-repeat me-2"></i>Đối soát &amp; kích hoạt
                                        </button>

                                        <form method="POST" action="{{ route('platform.payments.mark-failed', $payment) }}">
                                            @csrf
                                            <button class="dropdown-item text-danger" type="submit">
                                                <i class="bi bi-x-circle me-2"></i>Đánh dấu thất bại
                                            </button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('platform.payments.refund', $payment) }}"
                                              data-sap-confirm="Đánh dấu hoàn tiền giao dịch {{ $payment->order_id }}?"
                                              data-sap-confirm-title="Hoàn tiền"
                                              data-sap-confirm-ok="Hoàn tiền"
                                              data-sap-confirm-variant="danger">
                                            @csrf
                                            <button class="dropdown-item text-danger" type="submit">
                                                <i class="bi bi-arrow-counterclockwise me-2"></i>Đánh dấu hoàn tiền
                                            </button>
                                        </form>
                                    @endif
                                </x-action-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-0 border-0">
                                <x-empty-state :message="'Chưa có giao dịch thanh toán nào.'" icon="bi-credit-card" :colspan="8" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($payments instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $payments->hasPages())
            @if ($payments instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                <div class="sap-card-body border-top">{{ $payments->links() }}</div>
            @endif
        @endif
    </div>

    {{-- Modal đối soát giao dịch --}}
    <div class="modal fade" id="reconcileModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" method="POST" id="reconcileForm">
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title fs-5">Đối soát giao dịch</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <p class="text-muted small mb-3" id="reconcileLabel"></p>

                    <label class="form-label small">Mã giao dịch bên cổng</label>
                    <input type="text" name="gateway_transaction_id" class="form-control form-control-sm"
                           placeholder="transId / apptranid">

                    <label class="form-label small mt-3">Số tiền thực tế <span class="text-danger">*</span></label>
                    <input type="number" step="0.01" min="0" name="amount" id="reconcileAmount"
                           class="form-control form-control-sm" required>

                    <div class="form-text">
                        Số tiền phải khớp tổng hóa đơn, nếu không hệ thống sẽ từ chối đối soát.
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-sm btn-primary">Đối soát &amp; kích hoạt</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script type="module">
        const reconcileModal = document.getElementById('reconcileModal');
        const reconcileForm = document.getElementById('reconcileForm');
        const reconcileLabel = document.getElementById('reconcileLabel');
        const reconcileAmount = document.getElementById('reconcileAmount');

        reconcileModal?.addEventListener('show.bs.modal', (event) => {
            const button = event.relatedTarget;
            const id = button?.dataset.payId;
            const order = button?.dataset.payOrder ?? '';
            const amount = button?.dataset.payAmount ?? '0';

            reconcileForm.action = `/platform/payments/${id}/reconcile`;
            reconcileLabel.textContent = `Đơn hàng: ${order}`;
            reconcileAmount.value = amount;
        });
    </script>
@endpush
