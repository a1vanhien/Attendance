@extends('layouts.app')

@section('title', 'Gói dịch vụ')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Gói dịch vụ</h1>
            <p class="text-muted small mb-0">Cấu hình hạn mức và tính năng cho từng gói thuê bao.</p>
        </div>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#planModal"
                id="sap-plan-add-open">
            <i class="bi bi-plus-lg"></i> Thêm gói
        </button>
    </div>

    @if (count($configuredGateways) <= 1)
        <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2">
            <i class="bi bi-exclamation-triangle"></i>
            <div class="flex-grow-1">
                <strong>Cổng thanh toán trực tuyến chưa được cấu hình.</strong>
                Hiện tổ chức chỉ thanh toán được bằng chuyển khoản thủ công.
                Để bật MoMo / ZaloPay, điền các biến sau trong file <code>backend/.env</code>
                rồi chạy <code>php artisan config:clear</code>:
            </div>
            <ul class="small mb-0 ps-3 w-100">
                <li><code>MOMO_PARTNER_CODE</code>, <code>MOMO_ACCESS_TOKEN</code>, <code>MOMO_SECRET_KEY</code></li>
                <li><code>ZALOPAY_APP_ID</code>, <code>ZALOPAY_APP_SECRET</code></li>
                <li>Đặt <code>PAYMENT_GATEWAY=momo</code> (hoặc <code>zalopay</code>) để chọn cổng mặc định.</li>
            </ul>
        </div>
    @endif

    <div class="row g-3">
        @forelse ($plans as $plan)
            @php
                $activeCount = $plan->subscriptions_count ?? 0;
                $gateways = $plan->gatewayList();
            @endphp
            <div class="col-12 col-md-6 col-xl-4">
                <div class="sap-card h-100 {{ $plan->is_active ? '' : 'opacity-75' }}">
                    <div class="sap-card-header">
                        <div>
                            <h2 class="sap-card-title">{{ $plan->name }}</h2>
                            <small class="text-muted">{{ strtoupper($plan->code) }}</small>
                        </div>
                        <span class="badge {{ $plan->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">
                            {{ $plan->is_active ? 'Đang bán' : 'Ngừng bán' }}
                        </span>
                    </div>

                    <div class="sap-card-body">
                        <div class="d-flex align-items-baseline gap-1 mb-3">
                            <span class="fs-3 fw-bold">{{ number_format((float) $plan->price, 0, ',', '.') }}</span>
                            <span class="text-muted small">{{ $plan->currency }}</span>
                            <span class="text-muted small">/ {{ \App\Models\Plan::billingPeriodLabel($plan->billing_period) }}</span>
                        </div>

                        <p class="text-muted small">{{ $plan->description ?: 'Chưa có mô tả.' }}</p>

                        <dl class="row small mb-0">
                            <dt class="col-6 text-muted fw-normal">Thời hạn</dt>
                            <dd class="col-6">{{ $plan->duration_days }} ngày</dd>

                            <dt class="col-6 text-muted fw-normal">Tối đa thành viên</dt>
                            <dd class="col-6">{{ $plan->max_members ?? 'Không giới hạn' }}</dd>

                            <dt class="col-6 text-muted fw-normal">Phiên điểm danh/tháng</dt>
                            <dd class="col-6">{{ $plan->max_sessions_per_month ?? 'Không giới hạn' }}</dd>

                            <dt class="col-6 text-muted fw-normal">Lượt điểm danh/tháng</dt>
                            <dd class="col-6">{{ $plan->max_attempts_per_month ?? 'Không giới hạn' }}</dd>

                            <dt class="col-6 text-muted fw-normal">Lượt nhận diện AI/tháng</dt>
                            <dd class="col-6">{{ $plan->max_ai_recognitions_per_month ?? 'Không giới hạn' }}</dd>

                            <dt class="col-6 text-muted fw-normal">Đăng ký khuôn mặt/tháng</dt>
                            <dd class="col-6">{{ $plan->max_face_enrollments_per_month ?? 'Không giới hạn' }}</dd>

                            <dt class="col-6 text-muted fw-normal">Dung lượng</dt>
                            <dd class="col-6">
                                {{ $plan->max_storage_mb !== null ? number_format((int) $plan->max_storage_mb).' MB' : 'Không giới hạn' }}
                            </dd>

                            <dt class="col-6 text-muted fw-normal">Dùng thử</dt>
                            <dd class="col-6">{{ $plan->trial_days !== null ? $plan->trial_days.' ngày' : 'Không' }}</dd>
                        </dl>

                        <div class="d-flex flex-wrap gap-1 mt-3">
                            @if ($plan->is_customizable)
                                <span class="badge text-bg-info">Cho phép tùy chỉnh</span>
                            @endif
                            @if ($gateways === [])
                                <span class="badge text-bg-light text-dark">Mọi cổng thanh toán</span>
                            @else
                                @foreach ($gateways as $gateway)
                                    <span class="badge text-bg-light text-dark">{{ \App\Models\Payment::gatewayLabel($gateway) }}</span>
                                @endforeach
                            @endif
                        </div>

                        @if ($activeCount > 0)
                            <div class="alert alert-warning py-2 px-3 small mt-3 mb-0">
                                <i class="bi bi-exclamation-triangle me-1"></i>
                                Còn <strong>{{ $activeCount }}</strong> thuê bao đang dùng gói này — không thể xoá.
                            </div>
                        @endif

                        @if ($plan->features_json)
                            <ul class="list-unstyled small mt-3 mb-0">
                                @foreach ($plan->features_json as $feature)
                                    <li><i class="bi bi-check-circle text-success me-1"></i>{{ $feature }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    <div class="sap-card-body border-top d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary"
                                data-plan-edit
                                data-plan="{{ json_encode([
                                    'id' => $plan->id,
                                    'code' => $plan->code,
                                    'name' => $plan->name,
                                    'description' => $plan->description,
                                    'price' => (float) $plan->price,
                                    'currency' => $plan->currency,
                                    'billing_period' => $plan->billing_period,
                                    'duration_days' => $plan->duration_days,
                                    'max_members' => $plan->max_members,
                                    'max_sessions_per_month' => $plan->max_sessions_per_month,
                                    'max_attempts_per_month' => $plan->max_attempts_per_month,
                                    'max_ai_recognitions_per_month' => $plan->max_ai_recognitions_per_month,
                                    'max_face_enrollments_per_month' => $plan->max_face_enrollments_per_month,
                                    'max_storage_mb' => $plan->max_storage_mb,
                                    'trial_days' => $plan->trial_days,
                                    'sort_order' => $plan->sort_order,
                                    'is_customizable' => (bool) $plan->is_customizable,
                                    'is_active' => (bool) $plan->is_active,
                                    'allowed_gateways' => $plan->allowed_gateways,
                                    'features_json' => $plan->features_json,
                                ], JSON_HEX_APOS | JSON_HEX_QUOT) }}">
                            <i class="bi bi-pencil me-1"></i> Sửa
                        </button>

                        <form method="POST" action="{{ route('platform.plans.duplicate', $plan) }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-secondary" type="submit">
                                <i class="bi bi-copy me-1"></i> Nhân bản
                            </button>
                        </form>

                        <form method="POST" action="{{ route('platform.plans.toggle', $plan) }}" class="flex-grow-1">
                            @csrf
                            <button class="btn btn-sm btn-outline-secondary w-100" type="submit">
                                {{ $plan->is_active ? 'Ngừng bán' : 'Kích hoạt' }}
                            </button>
                        </form>

                        <form method="POST" action="{{ route('platform.plans.destroy', $plan) }}"
                              data-sap-confirm="Xoá gói '{{ $plan->name }}'? Gói sẽ được ẩn khỏi danh sách."
                              data-sap-confirm-title="Xoá gói dịch vụ"
                              data-sap-confirm-ok="Xoá gói"
                              data-sap-confirm-variant="danger">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger" type="submit">
                                <i class="bi bi-trash me-1"></i> Xoá
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="sap-card">
                    <div class="sap-card-body text-center text-muted py-5">
                        Chưa có gói dịch vụ nào. Hãy tạo gói đầu tiên.
                    </div>
                </div>
            </div>
        @endforelse
    </div>

    {{-- Modal thêm / sửa gói (dùng chung) --}}
    <div class="modal fade" id="planModal" tabindex="-1" aria-hidden="true"
         data-store-url-template="{{ route('platform.plans.store') }}"
         data-update-url-template="{{ route('platform.plans.update', ['plan' => '__PLAN_ID__']) }}">
        <div class="modal-dialog modal-lg">
            <form class="modal-content" method="POST" action="{{ route('platform.plans.store') }}" id="sap-plan-form">
                @csrf
                <input type="hidden" name="_method" id="sap-plan-method" value="POST">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="sap-plan-modal-title">Thêm gói dịch vụ</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small">Mã gói <span class="text-danger">*</span></label>
                            <input type="text" name="code" id="sap-plan-code" class="form-control form-control-sm" required
                                   placeholder="enterprise">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small">Tên gói <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="sap-plan-name" class="form-control form-control-sm" required
                                   placeholder="Gói Doanh nghiệp">
                        </div>

                        <div class="col-12">
                            <label class="form-label small">Mô tả</label>
                            <textarea name="description" id="sap-plan-description" rows="2"
                                      class="form-control form-control-sm"></textarea>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small">Giá <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0" name="price" id="sap-plan-price" value="0"
                                   class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Tiền tệ</label>
                            <input type="text" name="currency" id="sap-plan-currency" value="VND" maxlength="3"
                                   class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Kỳ thanh toán</label>
                            <select name="billing_period" id="sap-plan-billing" class="form-select form-select-sm">
                                <option value="monthly">Tháng</option>
                                <option value="quarterly">Quý</option>
                                <option value="yearly" selected>Năm</option>
                                <option value="lifetime">Trọn đời</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small">Thời hạn (ngày)</label>
                            <input type="number" min="1" name="duration_days" id="sap-plan-duration" value="365"
                                   class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Số ngày dùng thử</label>
                            <input type="number" min="0" name="trial_days" id="sap-plan-trial"
                                   class="form-control form-control-sm" placeholder="Không dùng thử">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Thứ tự hiển thị</label>
                            <input type="number" min="0" name="sort_order" id="sap-plan-sort" value="0"
                                   class="form-control form-control-sm">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small">Tối đa thành viên</label>
                            <input type="number" min="0" name="max_members" id="sap-plan-members"
                                   class="form-control form-control-sm" placeholder="Không giới hạn">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Phiên điểm danh/tháng</label>
                            <input type="number" min="0" name="max_sessions_per_month" id="sap-plan-sessions"
                                   class="form-control form-control-sm" placeholder="Không giới hạn">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Lượt điểm danh/tháng</label>
                            <input type="number" min="0" name="max_attempts_per_month" id="sap-plan-attempts"
                                   class="form-control form-control-sm" placeholder="Không giới hạn">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small">Lượt nhận diện AI/tháng</label>
                            <input type="number" min="0" name="max_ai_recognitions_per_month" id="sap-plan-ai"
                                   class="form-control form-control-sm" placeholder="Không giới hạn">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small">Đăng ký khuôn mặt/tháng</label>
                            <input type="number" min="0" name="max_face_enrollments_per_month" id="sap-plan-face"
                                   class="form-control form-control-sm" placeholder="Không giới hạn">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small">Dung lượng (MB)</label>
                            <input type="number" min="0" name="max_storage_mb" id="sap-plan-storage"
                                   class="form-control form-control-sm" placeholder="Không giới hạn">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small">Tính năng (mỗi dòng một tính năng)</label>
                            <textarea name="features_text" id="sap-plan-features" rows="3"
                                      class="form-control form-control-sm"
                                      placeholder="Xuất báo cáo Excel&#10;Nhận diện khuôn mặt"></textarea>
                            <div id="sap-plan-features-json"></div>
                        </div>

                        <div class="col-12">
                            <label class="form-label small">Cổng thanh toán được phép</label>
                            <div class="d-flex flex-wrap gap-3">
                                @foreach ($gateways as $gateway)
                                    <div class="form-check">
                                        <input type="checkbox" name="allowed_gateways[]" value="{{ $gateway }}"
                                               id="sap-plan-gateway-{{ $gateway }}"
                                               class="form-check-input sap-plan-gateway">
                                        <label class="form-check-label small" for="sap-plan-gateway-{{ $gateway }}">
                                            {{ \App\Models\Payment::gatewayLabel($gateway) }}
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                            <small class="text-muted">Không chọn cổng nào = cho phép tất cả.</small>
                        </div>

                        <div class="col-md-6 d-flex align-items-end gap-4">
                            <div class="form-check">
                                <input type="checkbox" name="is_active" value="1" id="sap-plan-active" checked
                                       class="form-check-input">
                                <label class="form-check-label small" for="sap-plan-active">Đang bán</label>
                            </div>
                            <div class="form-check">
                                <input type="checkbox" name="is_customizable" value="1" id="sap-plan-customizable"
                                       class="form-check-input">
                                <label class="form-check-label small" for="sap-plan-customizable">Cho phép tùy chỉnh</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-sm btn-primary" id="sap-plan-submit">
                        <i class="bi bi-check-lg me-1"></i> Tạo gói
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            const planModalEl = document.getElementById('planModal');
            const planForm = document.getElementById('sap-plan-form');
            const planTitle = document.getElementById('sap-plan-modal-title');
            const planSubmit = document.getElementById('sap-plan-submit');
            const planMethod = document.getElementById('sap-plan-method');

            const fields = {
                code: document.getElementById('sap-plan-code'),
                name: document.getElementById('sap-plan-name'),
                description: document.getElementById('sap-plan-description'),
                price: document.getElementById('sap-plan-price'),
                currency: document.getElementById('sap-plan-currency'),
                billing: document.getElementById('sap-plan-billing'),
                duration: document.getElementById('sap-plan-duration'),
                trial: document.getElementById('sap-plan-trial'),
                sort: document.getElementById('sap-plan-sort'),
                members: document.getElementById('sap-plan-members'),
                sessions: document.getElementById('sap-plan-sessions'),
                attempts: document.getElementById('sap-plan-attempts'),
                ai: document.getElementById('sap-plan-ai'),
                face: document.getElementById('sap-plan-face'),
                storage: document.getElementById('sap-plan-storage'),
                features: document.getElementById('sap-plan-features'),
                active: document.getElementById('sap-plan-active'),
                customizable: document.getElementById('sap-plan-customizable'),
            };

            const gatewayBoxes = Array.from(document.querySelectorAll('.sap-plan-gateway'));

            function setValue(el, value) {
                if (! el) return;
                el.value = value === null || value === undefined ? '' : value;
            }

            function resetPlanForm() {
                if (planForm) {
                    planForm.action = planForm.dataset.storeUrl || planForm.action;
                    planForm.reset();
                }

                if (planMethod) planMethod.value = 'POST';

                setValue(fields.code, '');
                setValue(fields.name, '');
                setValue(fields.description, '');
                setValue(fields.price, '0');
                setValue(fields.currency, 'VND');
                setValue(fields.billing, 'yearly');
                setValue(fields.duration, '365');
                setValue(fields.trial, '');
                setValue(fields.sort, '0');
                setValue(fields.members, '');
                setValue(fields.sessions, '');
                setValue(fields.attempts, '');
                setValue(fields.ai, '');
                setValue(fields.face, '');
                setValue(fields.storage, '');
                setValue(fields.features, '');

                if (fields.active) fields.active.checked = true;
                if (fields.customizable) fields.customizable.checked = false;

                gatewayBoxes.forEach((box) => { box.checked = false; });

                if (planTitle) planTitle.textContent = 'Thêm gói dịch vụ';
                if (planSubmit) planSubmit.innerHTML = '<i class="bi bi-check-lg me-1"></i>Tạo gói';
            }

            // Nút "Thêm gói" → luôn mở modal ở chế độ tạo mới.
            const addButton = document.getElementById('sap-plan-add-open');

            if (addButton) {
                addButton.addEventListener('click', () => {
                    const template = planModalEl?.dataset.storeUrlTemplate;

                    if (template && planForm) {
                        planForm.action = template;
                    }
                });
            }

            // Nút "Sửa" → nạp dữ liệu gói qua JSON.
            document.querySelectorAll('[data-plan-edit]').forEach((button) => {
                button.addEventListener('click', () => {
                    const instance = window.bootstrap?.Modal?.getOrCreateInstance(planModalEl);

                    instance?.show(button);
                });
            });

            planModalEl?.addEventListener('show.bs.modal', (event) => {
                const trigger = event.relatedTarget;

                resetPlanForm();

                if (! trigger?.dataset.plan) {
                    return;
                }

                let data;

                try {
                    data = JSON.parse(trigger.dataset.plan);
                } catch (error) {
                    return;
                }

                const template = planModalEl?.dataset.updateUrlTemplate || '';

                if (planForm && template) {
                    planForm.action = template.replace('__PLAN_ID__', data.id);
                }

                if (planMethod) planMethod.value = 'PUT';

                setValue(fields.code, data.code);
                setValue(fields.name, data.name);
                setValue(fields.description, data.description);
                setValue(fields.price, data.price);
                setValue(fields.currency, data.currency);
                setValue(fields.billing, data.billing_period);
                setValue(fields.duration, data.duration_days);
                setValue(fields.trial, data.trial_days);
                setValue(fields.sort, data.sort_order);
                setValue(fields.members, data.max_members);
                setValue(fields.sessions, data.max_sessions_per_month);
                setValue(fields.attempts, data.max_attempts_per_month);
                setValue(fields.ai, data.max_ai_recognitions_per_month);
                setValue(fields.face, data.max_face_enrollments_per_month);
                setValue(fields.storage, data.max_storage_mb);
                setValue(fields.features, Array.isArray(data.features_json) ? data.features_json.join('\n') : '');

                if (fields.active) fields.active.checked = !! data.is_active;
                if (fields.customizable) fields.customizable.checked = !! data.is_customizable;

                const allowed = Array.isArray(data.allowed_gateways) ? data.allowed_gateways : [];

                gatewayBoxes.forEach((box) => { box.checked = allowed.includes(box.value); });

                if (planTitle) planTitle.textContent = 'Sửa gói — ' + (data.name ?? '');
                if (planSubmit) planSubmit.innerHTML = '<i class="bi bi-check-lg me-1"></i>Lưu thay đổi';
            });

            // Chuyển danh sách tính năng (mỗi dòng) thành mảng cho input `features_json[]`.
            planForm?.addEventListener('submit', () => {
                const hidden = document.getElementById('sap-plan-features-json');
                const lines = (fields.features?.value || '').split('\n').map((line) => line.trim()).filter(Boolean);

                if (hidden) {
                    hidden.innerHTML = '';

                    lines.forEach((line) => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'features_json[]';
                        input.value = line;
                        hidden.appendChild(input);
                    });
                }
            });
        })();
    </script>
@endpush
