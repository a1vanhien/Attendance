@extends('layouts.app')

@section('title', 'Gói dịch vụ &amp; hạn mức')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Gói dịch vụ &amp; hạn mức</h1>
            <p class="text-muted small mb-0">
                Thông tin gói đang dùng &amp; mức sử dụng của <strong>{{ $organization->name }}</strong>.
            </p>
        </div>
    </div>

    @if ($subscription === null)
        <div class="sap-card mb-3">
            <div class="sap-card-body text-center py-5">
                <i class="bi bi-exclamation-triangle text-warning fs-2"></i>
                <p class="mt-3 mb-1 fw-medium">Tổ chức chưa có gói dịch vụ đang hoạt động.</p>
                <p class="text-muted small mb-0">
                    Chọn gói bên dưới để thanh toán trực tiếp — gói được kích hoạt ngay khi thanh toán thành công.
                </p>
            </div>
        </div>
    @else
        <div class="row g-3">
            <div class="col-12 col-lg-4">
                <div class="sap-card">
                    <div class="sap-card-header">
                        <h2 class="sap-card-title">Gói hiện tại</h2>
                    </div>
                    <div class="sap-card-body">
                        <h3 class="h6 mb-1">
                            {{ $subscription->plan?->name ?? '—' }}
                            @if ($subscription->is_trial)
                                <span class="badge text-bg-info">Dùng thử</span>
                            @endif
                        </h3>
                        <p class="text-muted small mb-3">
                            {{ $subscription->plan?->description ?? '' }}
                        </p>

                        @if ($subscription->is_trial)
                            <div class="alert alert-info py-2 px-3 small">
                                <i class="bi bi-info-circle me-1"></i>
                                Đây là gói dùng thử. Hết thời gian dùng thử, bạn cần thanh toán để tiếp tục sử dụng.
                            </div>
                        @endif

                        <dl class="row small mb-0">
                            <dt class="col-6 text-muted fw-normal">Bắt đầu</dt>
                            <dd class="col-6 text-end">{{ $subscription->starts_at?->format('d/m/Y') }}</dd>

                            <dt class="col-6 text-muted fw-normal">Kết thúc</dt>
                            <dd class="col-6 text-end">{{ $subscription->ends_at?->format('d/m/Y') }}</dd>

                            <dt class="col-6 text-muted fw-normal">Còn lại</dt>
                            <dd class="col-6 text-end">
                                @php $days = $subscription->daysUntilExpiry(); @endphp
                                @if ($days < 0)
                                    <span class="badge text-bg-danger">Quá hạn</span>
                                @elseif ($days <= 7)
                                    <span class="badge text-bg-warning">{{ $days }} ngày</span>
                                @else
                                    <span class="badge text-bg-success">{{ $days }} ngày</span>
                                @endif
                            </dd>

                            <dt class="col-6 text-muted fw-normal">Tự gia hạn</dt>
                            <dd class="col-6 text-end">
                                <i class="bi {{ $subscription->auto_renew ? 'bi-check-circle text-success' : 'bi-x-circle text-muted' }}"></i>
                            </dd>
                        </dl>
                    </div>

                    @can('organization.subscription.manage')
                        <div class="sap-card-body border-top">
                            <form method="POST" action="{{ route('organization.subscription.auto-renew') }}">
                                @csrf
                                <input type="hidden" name="auto_renew" value="{{ $subscription->auto_renew ? '0' : '1' }}">
                                <div class="form-check form-switch">
                                    <input type="checkbox" class="form-check-input" id="autoRenewToggle"
                                           {{ $subscription->auto_renew ? 'checked' : '' }}
                                           onchange="this.form.submit()">
                                    <label class="form-check-label small" for="autoRenewToggle">
                                        Tự động gia hạn khi đến hạn
                                    </label>
                                </div>
                                <div class="form-text">
                                    Khi bật, hệ thống sẽ gửi thông báo &amp; tạo giao dịch gia hạn cho bạn.
                                </div>
                            </form>
                        </div>
                    @endcan

                    <div class="sap-card-body border-top d-flex flex-wrap gap-2">
                        @can('organization.subscription.pay')
                            <a href="#sap-checkout-form" class="btn btn-sm btn-primary">
                                <i class="bi bi-credit-card me-1"></i> Thanh toán ngay
                            </a>

                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal"
                                    data-bs-target="#upgradeModal">
                                <i class="bi bi-arrow-up-circle me-1"></i> Nâng cấp / Đổi gói
                            </button>

                            @if (count($quotaResources) > 0)
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal"
                                        data-bs-target="#quotaUpgradeModal">
                                    <i class="bi bi-plus-circle me-1"></i> Mua thêm hạn mức
                                </button>
                            @endif
                        @endcan
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-8">
                <div class="sap-card">
                    <div class="sap-card-header">
                        <h2 class="sap-card-title">Mức sử dụng tháng này</h2>
                    </div>

                    <div class="sap-card-body">
                        @php
                            $labels = [
                                'members' => 'Thành viên',
                                'sessions' => 'Phiên điểm danh',
                                'attempts' => 'Lượt điểm danh',
                                'ai_recognitions' => 'Lượt nhận diện AI',
                                'face_enrollments' => 'Lượt đăng ký khuôn mặt',
                            ];
                        @endphp

                        @foreach ($usage as $resource => $item)
                            @php
                                $limit = $item['limit'];
                                $percent = $limit !== null && $limit > 0
                                    ? min(100, round($item['used'] / $limit * 100))
                                    : null;
                                $tone = $item['exceeded']
                                    ? 'danger'
                                    : ($percent !== null && $percent >= 80 ? 'warning' : 'success');
                            @endphp
                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="small fw-medium">{{ $labels[$resource] ?? $resource }}</span>
                                    <span class="small text-muted">
                                        @if ($limit === null)
                                            {{ $item['used'] }} — Không giới hạn
                                        @else
                                            {{ $item['used'] }}/{{ $limit }}
                                        @endif
                                    </span>
                                </div>

                                @if ($percent !== null)
                                    <div class="progress" style="height: 6px;">
                                        <div class="progress-bar bg-{{ $tone }}" style="width: {{ $percent }}%"
                                             role="progressbar"
                                             aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100"></div>
                                    </div>
                                @else
                                    <div class="progress" style="height: 6px;">
                                        <div class="progress-bar bg-secondary" style="width: 100%"></div>
                                    </div>
                                @endif
                            </div>
                        @endforeach

                        @if (collect($usage)->contains(fn ($item) => $item['exceeded']))
                            <div class="alert alert-warning mb-0">
                                <i class="bi bi-exclamation-triangle me-1"></i>
                                Bạn đã vượt hạn mức của gói dịch vụ. Một số chức năng sẽ bị chặn —
                                vui lòng nâng cấp gói để tiếp tục sử dụng.
                            </div>
                        @endif
                    </div>
                </div>

                @if ($storageUsage['limit_mb'] !== null)
                    <div class="sap-card mt-3">
                        <div class="sap-card-header">
                            <h2 class="sap-card-title">Dung lượng lưu trữ</h2>
                        </div>
                        <div class="sap-card-body">
                            @php
                                $storagePercent = $storageUsage['ratio'] === null
                                    ? null
                                    : min(100, round($storageUsage['ratio'] * 100));
                                $storageTone = $storageUsage['exceeded']
                                    ? 'danger'
                                    : ($storagePercent !== null && $storagePercent >= 80 ? 'warning' : 'success');
                            @endphp
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="small fw-medium">Ảnh &amp; tệp lưu trữ</span>
                                <span class="small text-muted">
                                    {{ number_format($storageUsage['used_mb'], 2) }} MB /
                                    {{ number_format($storageUsage['limit_mb']) }} MB
                                </span>
                            </div>
                            <div class="progress" style="height: 6px;">
                                <div class="progress-bar bg-{{ $storageTone }}" style="width: {{ $storagePercent ?? 0 }}%"
                                     role="progressbar"
                                     aria-valuenow="{{ $storagePercent ?? 0 }}" aria-valuemin="0" aria-valuemax="100"></div>
                            </div>

                            @if ($storageUsage['exceeded'])
                                <div class="alert alert-warning mt-3 mb-0">
                                    <i class="bi bi-exclamation-triangle me-1"></i>
                                    Bạn đã vượt hạn mức dung lượng lưu trữ. Tệp mới sẽ không được tải lên —
                                    vui lòng nâng cấp gói để tiếp tục sử dụng.
                                </div>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </div>
    @endif

    @if ($pendingSubscription !== null)
        <div class="alert alert-info mt-3 mb-0">
            <i class="bi bi-hourglass-split me-1"></i>
            Yêu cầu thuê bao gói <strong>{{ $pendingSubscription->plan?->name }}</strong>
            đang chờ Super Admin duyệt
            (gửi lúc {{ $pendingSubscription->created_at?->format('d/m/Y H:i') }}).
        </div>
    @endif

    {{-- ============ Thanh toán / Đăng ký gói ============ --}}
    @if ($plans->isNotEmpty())
        @if (count($gateways) <= 1 && in_array('manual', $gateways, true))
            <div class="alert alert-warning mt-3 mb-0">
                <i class="bi bi-exclamation-triangle me-1"></i>
                Cổng thanh toán trực tuyến (MoMo / ZaloPay) chưa được cấu hình.
                Hiện tại hệ thống chỉ nhận thanh toán qua chuyển khoản thủ công —
                Super Admin sẽ gửi thông tin chuyển khoản sau khi nhận yêu cầu.
            </div>
        @endif

        <div class="sap-card mt-3">
            <div class="sap-card-header">
                <h2 class="sap-card-title">
                    {{ $subscription === null ? 'Đăng ký gói dịch vụ' : 'Gia hạn / Đổi gói' }}
                </h2>
            </div>
            <div class="sap-card-body">
                @can('organization.subscription.pay')
                    <form method="POST" action="{{ route('organization.subscription.checkout') }}" id="sap-checkout-form">
                        @csrf

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="plan_id" class="form-label small fw-medium">
                                    Chọn gói <span class="text-danger">*</span>
                                </label>
                                <select name="plan_id" id="plan_id"
                                        class="form-select @error('plan_id') is-invalid @enderror" required>
                                    <option value="">-- Chọn gói dịch vụ --</option>
                                    @foreach ($plans as $plan)
                                        <option value="{{ $plan->getKey() }}"
                                                data-price="{{ (float) $plan->price }}"
                                                data-currency="{{ $plan->currency }}"
                                                @selected((int) old('plan_id') === (int) $plan->getKey())>
                                            {{ $plan->name }} — {{ number_format((float) $plan->price, 0, ',', '.') }} {{ $plan->currency }}
                                            ({{ $plan->duration_days }} ngày)
                                        </option>
                                    @endforeach
                                </select>
                                @error('plan_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-6">
                                <label for="gateway" class="form-label small fw-medium">
                                    Phương thức thanh toán <span class="text-danger">*</span>
                                </label>
                                <select name="gateway" id="gateway" class="form-select @error('gateway') is-invalid @enderror" required>
                                    @foreach ($gateways as $gateway)
                                        <option value="{{ $gateway }}" @selected($gateway === $defaultGateway)>
                                            {{ \App\Models\Payment::gatewayLabel($gateway) }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('gateway')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-3 mt-3">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-credit-card me-1"></i>Thanh toán ngay
                            </button>

                            <span class="small text-muted">
                                Tổng thanh toán:
                                <strong id="sap-checkout-amount">—</strong>
                            </span>
                        </div>

                        <div class="form-text mt-2">
                            Gói sẽ được kích hoạt tự động ngay khi thanh toán thành công.
                        </div>
                    </form>
                @endcan

                @can('organization.subscription.request')
                    <hr>

                    <details>
                        <summary class="small fw-medium" style="cursor: pointer;">
                            Gửi yêu cầu thủ công cho Super Admin (thay vì thanh toán online)
                        </summary>

                        <form method="POST" action="{{ route('organization.subscription.request') }}" class="mt-3">
                            @csrf

                            <div class="mb-3">
                                <label for="request_plan_id" class="form-label small fw-medium">
                                    Chọn gói <span class="text-danger">*</span>
                                </label>
                                <select name="plan_id" id="request_plan_id" class="form-select" required>
                                    <option value="">-- Chọn gói dịch vụ --</option>
                                    @foreach ($plans as $plan)
                                        <option value="{{ $plan->getKey() }}">
                                            {{ $plan->name }} — {{ $plan->duration_days }} ngày
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="mb-3">
                                <label for="notes" class="form-label small fw-medium">Ghi chú cho Super Admin</label>
                                <textarea name="notes" id="notes" rows="3" class="form-control"
                                          placeholder="VD: số lượng học sinh dự kiến, thời gian sử dụng…">{{ old('notes') }}</textarea>
                            </div>

                            <button type="submit" class="btn btn-outline-secondary">
                                <i class="bi bi-send me-1"></i>Gửi yêu cầu thuê bao
                            </button>
                        </form>
                    </details>
                @endcan
            </div>
        </div>
    @endif

    {{-- ============ Lịch sử thanh toán ============ --}}
    <div class="sap-card mt-3">
        <div class="sap-card-header">
            <h2 class="sap-card-title">Lịch sử thanh toán</h2>
        </div>

        @if ($recentPayments->isEmpty())
            <div class="sap-card-body text-center text-muted py-4">
                Chưa có giao dịch thanh toán nào.
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Mã đơn</th>
                            <th>Gói</th>
                            <th>Cổng</th>
                            <th class="text-end">Số tiền</th>
                            <th>Trạng thái</th>
                            <th>Thời điểm</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recentPayments as $payment)
                            <tr>
                                <td class="small fw-medium">{{ $payment->order_id }}</td>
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
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="sap-card-body border-top">
                <a href="{{ route('organization.subscription.payments') }}" class="small" target="_blank"
                   rel="noopener">Xem toàn bộ lịch sử (JSON)</a>
            </div>
        @endif
    </div>

    {{-- ============ Modal nâng cấp / đổi gói ============ --}}
    @can('organization.subscription.pay')
        @if ($subscription !== null)
            <div class="modal fade" id="upgradeModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <form class="modal-content" method="POST" action="{{ route('organization.subscription.upgrade') }}">
                        @csrf

                        <div class="modal-header">
                            <h2 class="modal-title fs-5">Nâng cấp / Đổi gói</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>

                        <div class="modal-body">
                            <p class="text-muted small mb-3">
                                Gói hiện tại: <strong>{{ $subscription->plan?->name }}</strong>
                                (hết hạn {{ $subscription->ends_at?->format('d/m/Y') }})
                            </p>

                            <div class="mb-3">
                                <label for="upgrade_plan_id" class="form-label small fw-medium">
                                    Gói mới <span class="text-danger">*</span>
                                </label>
                                <select name="plan_id" id="upgrade_plan_id" class="form-select" required>
                                    <option value="">-- Chọn gói --</option>
                                    @foreach ($plans as $plan)
                                        @if ((int) $plan->getKey() !== (int) $subscription->plan_id)
                                            <option value="{{ $plan->getKey() }}"
                                                    data-price="{{ (float) $plan->price }}"
                                                    data-currency="{{ $plan->currency }}">
                                                {{ $plan->name }} — {{ number_format((float) $plan->price, 0, ',', '.') }} {{ $plan->currency }}
                                            </option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>

                            <div class="mb-3">
                                <label for="upgrade_gateway" class="form-label small fw-medium">
                                    Phương thức thanh toán <span class="text-danger">*</span>
                                </label>
                                <select name="gateway" id="upgrade_gateway" class="form-select" required>
                                    @foreach ($gateways as $gateway)
                                        <option value="{{ $gateway }}" @selected($gateway === $defaultGateway)>
                                            {{ \App\Models\Payment::gatewayLabel($gateway) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="form-text">
                                Thanh toán thành công sẽ đổi sang gói mới và kéo dài thời hạn từ ngày hết hạn hiện tại.
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Hủy</button>
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="bi bi-credit-card me-1"></i>Thanh toán &amp; nâng cấp
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        {{-- Modal mua thêm hạn mức --}}
        @if (count($quotaResources) > 0)
            <div class="modal fade" id="quotaUpgradeModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <form class="modal-content" method="POST"
                          action="{{ route('organization.subscription.quota-upgrades.buy') }}">
                        @csrf

                        <div class="modal-header">
                            <h2 class="modal-title fs-5">Mua thêm hạn mức</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>

                        <div class="modal-body">
                            <p class="text-muted small mb-3">
                                Gói hiện tại cho phép mua thêm hạn mức. Hạn mức mua thêm sẽ
                                được cộng dồn vào hạn mức của gói và có hiệu lực ngay.
                            </p>

                            <div class="mb-3">
                                <label for="quota_resource" class="form-label small fw-medium">
                                    Hạn mức <span class="text-danger">*</span>
                                </label>
                                <select name="resource" id="quota_resource" class="form-select" required>
                                    <option value="">-- Chọn hạn mức --</option>
                                    @foreach ($quotaResources as $key => $meta)
                                        <option value="{{ $key }}"
                                                data-unit="{{ $meta['unit'] }}"
                                                data-price="{{ (float) $meta['unit_price'] }}"
                                                data-min="{{ (int) $meta['min'] }}">
                                            {{ $meta['label'] }} — {{ number_format((float) $meta['unit_price'], 0, ',', '.') }} {{ $subscription?->plan?->currency ?? 'VND' }}/{{ $meta['unit'] }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="mb-3">
                                <label for="quota_amount" class="form-label small fw-medium">
                                    Số lượng <span class="text-danger">*</span>
                                </label>
                                <input type="number" name="amount" id="quota_amount" class="form-control"
                                       min="1" step="1" value="1" required>
                                <div class="form-text" id="quota-amount-hint"></div>
                            </div>

                            <div class="mb-3">
                                <label for="quota_gateway" class="form-label small fw-medium">
                                    Phương thức thanh toán <span class="text-danger">*</span>
                                </label>
                                <select name="gateway" id="quota_gateway" class="form-select" required>
                                    @foreach ($gateways as $gateway)
                                        <option value="{{ $gateway }}" @selected($gateway === $defaultGateway)>
                                            {{ \App\Models\Payment::gatewayLabel($gateway) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="alert alert-primary py-2 small mb-0">
                                Tổng thanh toán: <strong id="quota-total">—</strong>
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Hủy</button>
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="bi bi-credit-card me-1"></i>Thanh toán
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endcan
@endsection

@push('scripts')
    <script type="module">
        const planSelect = document.getElementById('plan_id');
        const amountLabel = document.getElementById('sap-checkout-amount');

        function formatAmount(value, currency) {
            return new Intl.NumberFormat('vi-VN').format(value) + ' ' + (currency || 'VND');
        }

        function refreshAmount() {
            if (! planSelect || ! amountLabel) {
                return;
            }

            const option = planSelect.options[planSelect.selectedIndex];

            if (! option || ! option.value) {
                amountLabel.textContent = '—';
                return;
            }

            amountLabel.textContent = formatAmount(Number(option.dataset.price || 0), option.dataset.currency);
        }

        planSelect?.addEventListener('change', refreshAmount);
        refreshAmount();

        // ---- Mua thêm hạn mức ----
        const quotaResource = document.getElementById('quota_resource');
        const quotaAmount = document.getElementById('quota_amount');
        const quotaTotal = document.getElementById('quota-total');
        const quotaHint = document.getElementById('quota-amount-hint');

        function refreshQuotaTotal() {
            if (! quotaResource || ! quotaTotal) {
                return;
            }

            const option = quotaResource.options[quotaResource.selectedIndex];

            if (! option || ! option.value) {
                quotaTotal.textContent = '—';

                return;
            }

            const unit = option.dataset.unit || 'đơn vị';
            const price = Number(option.dataset.price || 0);
            const min = Number(option.dataset.min || 1);
            const amount = Math.max(Number(quotaAmount?.value || 0), 0);

            if (quotaHint) {
                quotaHint.textContent = 'Tối thiểu ' + min + ' ' + unit + '.';
            }

            quotaTotal.textContent = formatAmount(price * amount, 'VND');
        }

        quotaResource?.addEventListener('change', refreshQuotaTotal);
        quotaAmount?.addEventListener('input', refreshQuotaTotal);
        refreshQuotaTotal();
    </script>
@endpush
