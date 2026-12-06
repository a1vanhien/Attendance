@extends('layouts.app')

@section('title', 'Cài đặt cổng thanh toán')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Cài đặt cổng thanh toán</h1>
            <p class="text-muted small mb-0">
                Cấu hình MoMo / ZaloPay để tổ chức thanh toán trực tuyến.
                Thông tin bí mật được mã hóa khi lưu vào cơ sở dữ liệu.
            </p>
        </div>
        <a href="{{ route('platform.plans.index') }}" class="btn btn-sm btn-light">
            <i class="bi bi-box-seam me-1"></i> Quản lý gói dịch vụ
        </a>
    </div>

    {{-- Trạng thái tổng quan --}}
    <div class="sap-card mb-4">
        <div class="sap-card-header">
            <h2 class="sap-card-title">Trạng thái</h2>
        </div>
        <div class="sap-card-body">
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <div class="small text-muted">Cổng đang hoạt động</div>
                    <div class="fw-semibold">
                        @forelse ($activeGateways as $gateway)
                            <span class="badge text-bg-success me-1">
                                {{ \App\Models\Payment::gatewayLabel($gateway) }}
                            </span>
                        @empty
                            <span class="badge text-bg-secondary">Chưa có</span>
                        @endforelse
                    </div>
                </div>
                <div class="col-12 col-md-6">
                    <div class="small text-muted">Cổng mặc định</div>
                    <div class="fw-semibold">
                        <span class="badge text-bg-primary">
                            {{ \App\Models\Payment::gatewayLabel($defaultGateway) }}
                        </span>
                    </div>
                </div>
            </div>

            <hr>

            <div class="alert alert-info small mb-0 d-flex gap-2">
                <i class="bi bi-info-circle flex-shrink-0"></i>
                <div>
                    <strong>Webhook (URL thông báo) phải là URL public HTTPS</strong> —
                    MoMo &amp; ZaloPay gọi từ máy chủ của họ.
                    URL được suy ra từ <code>APP_URL</code>:
                    <code>{{ rtrim(config('app.url'), '/') }}/payment/webhook/momo</code> và
                    <code>{{ rtrim(config('app.url'), '/') }}/payment/webhook/zalopay</code>.
                    Nếu chạy local, hãy dùng tunnel (ví dụ <code>cloudflared</code>) rồi
                    đặt lại <code>APP_URL</code>.
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        @foreach ($gateways as $gateway)
            @php
                $definition = $fields[$gateway['gateway']] ?? [];
                $credentials = $gateway['credentials'];
            @endphp
            <div class="col-12 col-xl-6">
                <div class="sap-card h-100">
                    <div class="sap-card-header">
                        <div>
                            <h2 class="sap-card-title">
                                <i class="bi bi-{{ $gateway['gateway'] === 'momo' ? 'phone' : 'chat-dots' }} me-1"></i>
                                {{ $gateway['label'] }}
                            </h2>
                            <small class="text-muted">
                                @if ($gateway['exists'])
                                    Cập nhật lần cuối:
                                    {{ $gateway['updated_at']?->format('d/m/Y H:i') ?? '—' }}
                                @else
                                    Chưa cấu hình — đang dùng giá trị trong <code>.env</code>
                                @endif
                            </small>
                        </div>
                        <div class="text-end">
                            @if ($gateway['is_default'])
                                <span class="badge text-bg-primary">Mặc định</span>
                            @endif
                            @if ($gateway['is_active'])
                                <span class="badge text-bg-success">Đang bật</span>
                            @else
                                <span class="badge text-bg-secondary">Đang tắt</span>
                            @endif
                            @if ($gateway['configured'])
                                <span class="badge text-bg-info">Đủ thông tin</span>
                            @else
                                <span class="badge text-bg-warning">Thiếu thông tin</span>
                            @endif
                        </div>
                    </div>

                    <div class="sap-card-body">
                        <form method="POST"
                              action="{{ route('platform.payment-gateways.update', $gateway['gateway']) }}"
                              id="sap-gateway-form-{{ $gateway['gateway'] }}">
                            @csrf
                            @method('PUT')

                            <div class="mb-3">
                                <label class="form-label small fw-medium"
                                       for="sap-gw-name-{{ $gateway['gateway'] }}">Tên hiển thị</label>
                                <input type="text" class="form-control @error('settings.'.$gateway['gateway'].'.name') is-invalid @enderror"
                                       id="sap-gw-name-{{ $gateway['gateway'] }}"
                                       name="settings[{{ $gateway['gateway'] }}][name]"
                                       value="{{ old('settings.'.$gateway['gateway'].'.name', $gateway['name']) }}"
                                       maxlength="100">
                                @error('settings.'.$gateway['gateway'].'.name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            @foreach ($definition as $field)
                                @php
                                    $value = $credentials[$field['key']] ?? '';
                                    // Ô mật khẩu không hiển thị lại giá trị đã lưu.
                                    $showValue = $field['secret'] ? '' : $value;
                                @endphp
                                <div class="mb-3">
                                    <label class="form-label small fw-medium"
                                           for="sap-gw-{{ $field['key'] }}-{{ $gateway['gateway'] }}">
                                        {{ $field['label'] }}
                                        @if ($field['required'])
                                            <span class="text-danger">*</span>
                                        @endif
                                    </label>
                                    <input type="{{ $field['type'] === 'password' ? 'password' : 'text' }}"
                                           class="form-control @error('credentials.'.$gateway['gateway'].'.'.$field['key']) is-invalid @enderror"
                                           id="sap-gw-{{ $field['key'] }}-{{ $gateway['gateway'] }}"
                                           name="credentials[{{ $gateway['gateway'] }}][{{ $field['key'] }}]"
                                           value="{{ $showValue }}"
                                           placeholder="{{ $field['placeholder'] }}"
                                           autocomplete="off"
                                           @if ($field['required']) required @endif>
                                    @error('credentials.'.$gateway['gateway'].'.'.$field['key'])
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                    @if ($field['secret'] && $value !== '')
                                        <div class="form-text">
                                            <i class="bi bi-lock-fill me-1"></i>
                                            Đã lưu — để trống nếu không muốn thay đổi.
                                        </div>
                                    @endif
                                </div>
                            @endforeach

                            <div class="mb-3">
                                <label class="form-label small fw-medium"
                                       for="sap-gw-notes-{{ $gateway['gateway'] }}">Ghi chú</label>
                                <textarea class="form-control @error('settings.'.$gateway['gateway'].'.notes') is-invalid @enderror"
                                          id="sap-gw-notes-{{ $gateway['gateway'] }}"
                                          name="settings[{{ $gateway['gateway'] }}][notes]"
                                          rows="2"
                                          maxlength="1000">{{ old('settings.'.$gateway['gateway'].'.notes', $gateway['notes']) }}</textarea>
                                @error('settings.'.$gateway['gateway'].'.notes')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="form-check form-switch mb-3">
                                <input class="form-check-input" type="checkbox" role="switch"
                                       id="sap-gw-active-{{ $gateway['gateway'] }}"
                                       name="settings[{{ $gateway['gateway'] }}][is_active]" value="1"
                                       @checked(old('settings.'.$gateway['gateway'].'.is_active', $gateway['is_active']))>
                                <label class="form-check-label small"
                                       for="sap-gw-active-{{ $gateway['gateway'] }}">
                                    Bật cổng này (tổ chức mới thấy lựa chọn này)
                                </label>
                            </div>

                            <div class="form-check form-switch mb-3">
                                <input class="form-check-input" type="checkbox" role="switch"
                                       id="sap-gw-default-{{ $gateway['gateway'] }}"
                                       name="settings[{{ $gateway['gateway'] }}][is_default]" value="1"
                                       @checked(old('settings.'.$gateway['gateway'].'.is_default', $gateway['is_default']))>
                                <label class="form-check-label small"
                                       for="sap-gw-default-{{ $gateway['gateway'] }}">
                                    Đặt làm cổng thanh toán mặc định
                                </label>
                            </div>

                            @error('credentials.'.$gateway['gateway'])
                                <div class="alert alert-danger small py-2">{{ $message }}</div>
                            @enderror

                            <div class="d-flex flex-wrap gap-2">
                                <button type="submit" class="btn btn-sm btn-primary">
                                    <i class="bi bi-save me-1"></i>Lưu cấu hình
                                </button>

                                <button type="button" class="btn btn-sm btn-outline-secondary"
                                        data-sap-gateway-test="{{ $gateway['gateway'] }}">
                                    <i class="bi bi-plug me-1"></i>Kiểm tra kết nối
                                </button>

                                @if ($gateway['is_default'])
                                    <button type="button" class="btn btn-sm btn-outline-primary"
                                            data-sap-gateway-default="{{ $gateway['gateway'] }}">
                                        <i class="bi bi-star me-1"></i>Đặt mặc định
                                    </button>
                                @endif

                                @if ($gateway['exists'])
                                    <button type="button" class="btn btn-sm btn-outline-danger"
                                            data-sap-gateway-delete="{{ $gateway['gateway'] }}"
                                            data-sap-gateway-name="{{ $gateway['label'] }}">
                                        <i class="bi bi-trash me-1"></i>Xoá cấu hình
                                    </button>
                                @endif
                            </div>
                        </form>

                        {{-- Form bật/tắt nhanh & xoá (ngoài form chính) --}}
                        @if ($gateway['exists'])
                            <hr>
                            <div class="d-flex flex-wrap gap-2">
                                <form method="POST"
                                      action="{{ route('platform.payment-gateways.toggle', $gateway['gateway']) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-light">
                                        <i class="bi bi-toggle-{{ $gateway['is_active'] ? 'on' : 'off' }} me-1"></i>
                                        {{ $gateway['is_active'] ? 'Tắt cổng' : 'Bật cổng' }}
                                    </button>
                                </form>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Hướng dẫn lấy credential --}}
    <div class="sap-card mt-4">
        <div class="sap-card-header">
            <h2 class="sap-card-title">Lấy thông tin cấu hình ở đâu?</h2>
        </div>
        <div class="sap-card-body">
            <div class="row g-3 small">
                <div class="col-12 col-lg-6">
                    <h3 class="h6 fw-semibold">MoMo (Partner API)</h3>
                    <ol class="mb-2 ps-3">
                        <li>Đăng ký tại <a href="https://partner.momo.vn" target="_blank" rel="noopener">partner.momo.vn</a> → tạo ứng dụng.</li>
                        <li>Chờ duyệt ứng dụng (mất vài ngày làm việc).</li>
                        <li>Vào mục <strong>Thông tin phát triển</strong> → lấy Partner Code, Access Token, Secret Key.</li>
                        <li>Để test, dùng API URL: <code>https://test-payment.momo.vn</code>.</li>
                    </ol>
                    <p class="text-muted mb-0">
                        Chữ ký tạo đơn:
                        <code>HMAC-SHA256(partnerCode|orderId|amount|notifyUrl|returnUrl|requestId|accessToken, secretKey)</code>.
                    </p>
                </div>
                <div class="col-12 col-lg-6">
                    <h3 class="h6 fw-semibold">ZaloPay v2</h3>
                    <ol class="mb-2 ps-3">
                        <li>Đăng ký tại <a href="https://zalo.me/business/portal" target="_blank" rel="noopener">zalo.me/business/portal</a>.</li>
                        <li>Mục <strong>Cấu hình cổng thanh toán</strong> → lấy App ID &amp; App Secret.</li>
                        <li>Để test, dùng API URL: <code>https://sandbox.zalopay.vn</code>.</li>
                    </ol>
                    <p class="text-muted mb-0">
                        Chữ ký webhook:
                        <code>HMAC-SHA256(data|app_id|app_secret, app_secret)</code>.
                    </p>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script type="module">
        // ---- Kiểm tra kết nối ----
        document.querySelectorAll('[data-sap-gateway-test]').forEach((button) => {
            button.addEventListener('click', async () => {
                const gateway = button.dataset.sapGatewayTest;
                const original = button.innerHTML;

                button.disabled = true;
                button.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Đang kiểm tra...';

                try {
                    const response = await fetch(`/platform/payment-gateways/${gateway}/test`, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                            'Accept': 'application/json',
                        },
                    });

                    const data = await response.json();

                    window.alert(data.message || (data.success ? 'Kết nối thành công.' : 'Không kết nối được.'));
                } catch (error) {
                    window.alert('Không kiểm tra được kết nối: ' + error.message);
                } finally {
                    button.disabled = false;
                    button.innerHTML = original;
                }
            });
        });

        // ---- Đặt mặc định ----
        document.querySelectorAll('[data-sap-gateway-default]').forEach((button) => {
            button.addEventListener('click', () => {
                const gateway = button.dataset.sapGatewayDefault;
                const form = document.getElementById(`sap-gateway-form-${gateway}`);

                if (! form) {
                    return;
                }

                form.querySelector('input[name*="[is_active]"]').checked = true;
                form.querySelector('input[name*="[is_default]"]').checked = true;
                form.submit();
            });
        });

        // ---- Xoá cấu hình ----
        document.querySelectorAll('[data-sap-gateway-delete]').forEach((button) => {
            button.addEventListener('click', () => {
                const gateway = button.dataset.sapGatewayDelete;
                const name = button.dataset.sapGatewayName ?? gateway;

                if (! window.confirm(`Xoá cấu hình ${name}? Hệ thống sẽ dùng lại giá trị trong .env.`)) {
                    return;
                }

                const form = document.createElement('form');
                form.method = 'POST';
                form.action = `/platform/payment-gateways/${gateway}`;

                form.innerHTML = `
                    <input type="hidden" name="_token" value="${document.querySelector('meta[name="csrf-token"]')?.content ?? ''}">
                    <input type="hidden" name="_method" value="DELETE">
                `;

                document.body.appendChild(form);
                form.submit();
            });
        });
    </script>
@endpush
