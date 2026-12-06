@extends('layouts.app')

@section('title', 'Kết quả thanh toán')

@section('content')
    <div class="row justify-content-center">
        <div class="col-12 col-md-8 col-lg-6">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h1 class="h5 mb-0 fw-semibold">Kết quả thanh toán</h1>
                </div>

                <div class="sap-card-body text-center py-4" id="sap-result-body"
                     data-order-id="{{ $orderId }}"
                     data-status-url="{{ $orderId !== '' ? route('organization.subscription.payment-status', ['orderId' => $orderId]) : '' }}">
                    @if ($payment === null)
                        <i class="bi bi-info-circle text-muted fs-1"></i>
                        <p class="mt-3 mb-1 fw-medium">Không tìm thấy giao dịch</p>
                        <p class="text-muted small mb-0">
                            Mã đơn hàng <strong>{{ $orderId ?: '—' }}</strong> không tồn tại hoặc không thuộc tổ chức này.
                        </p>
                    @else
                        @php
                            $tone = \App\Models\Payment::statusTone($payment->status);
                            $icon = match ($payment->status) {
                                \App\Models\Payment::STATUS_SUCCEEDED => 'bi-check-circle',
                                \App\Models\Payment::STATUS_FAILED => 'bi-x-circle',
                                \App\Models\Payment::STATUS_CANCELLED => 'bi-slash-circle',
                                default => 'bi-hourglass-split',
                            };
                        @endphp
                        <i class="bi {{ $icon }} text-{{ $tone }} fs-1"></i>
                        <p class="mt-3 mb-1 fw-medium" id="sap-result-status">
                            {{ \App\Models\Payment::statusLabel($payment->status) }}
                        </p>
                        <p class="text-muted small mb-0" id="sap-result-message">
                            @if ($payment->isSucceeded())
                                Gói dịch vụ đã được kích hoạt. Bạn có thể quay lại trang gói dịch vụ.
                            @elseif ($payment->failure_reason)
                                {{ $payment->failure_reason }}
                            @else
                                Đang chờ cổng thanh toán xác nhận. Trang này sẽ tự cập nhật.
                            @endif
                        </p>
                    @endif
                </div>

                @if ($payment !== null)
                    <div class="sap-card-body border-top">
                        <dl class="row small mb-0">
                            <dt class="col-6 text-muted fw-normal">Mã đơn hàng</dt>
                            <dd class="col-6 text-end fw-medium">{{ $payment->order_id }}</dd>

                            <dt class="col-6 text-muted fw-normal">Cổng thanh toán</dt>
                            <dd class="col-6 text-end">{{ \App\Models\Payment::gatewayLabel($payment->gateway) }}</dd>

                            <dt class="col-6 text-muted fw-normal">Số tiền</dt>
                            <dd class="col-6 text-end fw-medium">
                                {{ number_format((float) $payment->amount, 0, ',', '.') }} {{ $payment->currency }}
                            </dd>

                            <dt class="col-6 text-muted fw-normal">Gói dịch vụ</dt>
                            <dd class="col-6 text-end">{{ $payment->plan?->name ?? '—' }}</dd>

                            <dt class="col-6 text-muted fw-normal">Thời điểm</dt>
                            <dd class="col-6 text-end">
                                {{ $payment->paid_at?->format('d/m/Y H:i') ?? $payment->created_at?->format('d/m/Y H:i') }}
                            </dd>

                            @if ($payment->gateway_transaction_id)
                                <dt class="col-6 text-muted fw-normal">Mã giao dịch cổng</dt>
                                <dd class="col-6 text-end small">{{ $payment->gateway_transaction_id }}</dd>
                            @endif
                        </dl>
                    </div>
                @endif

                <div class="sap-card-body border-top d-flex gap-2">
                    <a href="{{ route('organization.subscription.index') }}" class="btn btn-sm btn-primary flex-grow-1">
                        <i class="bi bi-arrow-left me-1"></i>Về trang gói dịch vụ
                    </a>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script type="module">
        const resultBody = document.getElementById('sap-result-body');
        const statusUrl = resultBody?.dataset.statusUrl || '';
        const orderId = resultBody?.dataset.orderId || '';
        const statusEl = document.getElementById('sap-result-status');
        const messageEl = document.getElementById('sap-result-message');

        const ICONS = {
            succeeded: 'bi-check-circle text-success',
            failed: 'bi-x-circle text-danger',
            cancelled: 'bi-slash-circle text-secondary',
            pending: 'bi-hourglass-split text-warning',
            processing: 'bi-hourglass-split text-info',
            refunded: 'bi-arrow-counterclockwise text-secondary',
        };

        function applyStatus(data) {
            if (! statusEl || ! messageEl) {
                return;
            }

            statusEl.textContent = data.status_label || data.status;

            if (data.status === 'succeeded') {
                messageEl.textContent = 'Gói dịch vụ đã được kích hoạt. Bạn có thể quay lại trang gói dịch vụ.';
            } else if (data.failure_reason) {
                messageEl.textContent = data.failure_reason;
            } else {
                messageEl.textContent = 'Đang chờ cổng thanh toán xác nhận. Trang này sẽ tự cập nhật.';
            }

            const icon = resultBody?.querySelector('i.bi');
            const classes = ICONS[data.status] || ICONS.pending;

            if (icon) {
                icon.className = 'bi ' + classes + ' fs-1';
            }
        }

        if (statusUrl && orderId) {
            let stopped = false;

            const poll = async () => {
                if (stopped) {
                    return;
                }

                try {
                    const response = await fetch(statusUrl, {
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin',
                    });

                    if (! response.ok) {
                        stopped = true;
                        return;
                    }

                    const data = await response.json();

                    applyStatus(data);

                    // Dừng polling khi giao dịch đã có trạng thái cuối.
                    if (['succeeded', 'failed', 'cancelled', 'refunded'].includes(data.status)) {
                        stopped = true;
                        return;
                    }
                } catch (error) {
                    // Lỗi mạng tạm thời — thử lại ở vòng kế tiếp.
                }

                if (! stopped) {
                    setTimeout(poll, 3000);
                }
            };

            setTimeout(poll, 1500);
        }
    </script>
@endpush
