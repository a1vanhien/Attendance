@extends('layouts.app')

@section('title', 'Thuê bao')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Thuê bao</h1>
            <p class="text-muted small mb-0">
                Quản lý gói dịch vụ & thời hạn của từng tổ chức.
                @if ($pendingCount > 0)
                    <span class="badge text-bg-warning ms-1">{{ $pendingCount }} yêu cầu chờ duyệt</span>
                @endif
            </p>
        </div>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#subscriptionModal">
            <i class="bi bi-plus-lg"></i> Thêm thuê bao
        </button>
    </div>

    <div class="sap-card">
        <div class="sap-card-header">
            <form method="GET" class="row g-2 flex-grow-1" style="max-width: 620px;">
                <div class="col-5">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Tất cả trạng thái</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-4">
                    <select name="source" class="form-select form-select-sm">
                        <option value="">Mọi nguồn</option>
                        @foreach ($sources as $value => $label)
                            <option value="{{ $value }}" @selected(request('source') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-3">
                    <button class="btn btn-sm btn-primary w-100" type="submit"><i class="bi bi-funnel"></i> Lọc</button>
                </div>
            </form>
        </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Tổ chức</th>
                                <th>Gói</th>
                                <th>Nguồn</th>
                                <th>Bắt đầu</th>
                                <th>Kết thúc</th>
                                <th>Còn</th>
                                <th>Hạn mức</th>
                                <th>Tự gia hạn</th>
                                <th>Trạng thái</th>
                                <th class="text-end">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                    @forelse ($subscriptions as $subscription)
                        @php
                            $daysLeft = $subscription->daysUntilExpiry();
                            $usage = app(\App\Services\Subscription\SubscriptionLifecycleService::class)->usageStatus(
                                $subscription->organization
                            );
                        @endphp
                        <tr>
                            <td class="fw-medium">{{ $subscription->organization?->name ?? '—' }}</td>
                            <td>
                                <span class="badge text-bg-light border">{{ $subscription->plan?->name ?? '—' }}</span>
                                @if ($subscription->is_trial)
                                    <span class="badge text-bg-info ms-1">Dùng thử</span>
                                @endif
                            </td>
                            <td class="small text-muted">
                                {{ $sources[$subscription->source] ?? $subscription->source }}
                                @if ($subscription->requester)
                                    <br><span class="text-muted">bởi {{ $subscription->requester->name }}</span>
                                @endif
                            </td>
                            <td class="text-muted small">{{ $subscription->starts_at?->format('d/m/Y') }}</td>
                            <td class="text-muted small">{{ $subscription->ends_at?->format('d/m/Y') }}</td>
                            <td>
                                @if ($daysLeft < 0)
                                    <span class="badge text-bg-danger">Quá hạn</span>
                                @elseif ($daysLeft <= 7)
                                    <span class="badge text-bg-warning">{{ $daysLeft }} ngày</span>
                                @else
                                    <span class="badge text-bg-light border">{{ $daysLeft }} ngày</span>
                                @endif
                            </td>
                            <td class="small text-muted">
                                @if (($usage['members']['limit'] ?? null) !== null)
                                    Thành viên {{ $usage['members']['used'] }}/{{ $usage['members']['limit'] }}
                                @else
                                    <span class="text-muted">Không giới hạn</span>
                                @endif
                            </td>
                            <td>
                                <i class="bi {{ $subscription->auto_renew ? 'bi-check-circle text-success' : 'bi-x-circle text-muted' }}"></i>
                            </td>
                            <td>
                                @php
                                    $tone = match ($subscription->status) {
                                        'active' => 'text-bg-success',
                                        'pending' => 'text-bg-warning',
                                        'expired', 'cancelled', 'suspended' => 'text-bg-danger',
                                        default => 'text-bg-secondary',
                                    };
                                @endphp
                                <span class="badge {{ $tone }}">{{ ucfirst($subscription->status) }}</span>
                            </td>
                            <td class="text-end">
                                <x-action-menu id="platform-subscription-{{ $subscription->id }}">
                                    @if ($subscription->status === 'pending')
                                        <form method="POST" action="{{ route('platform.subscriptions.approve', $subscription) }}">
                                            @csrf
                                            <button class="dropdown-item text-success" type="submit">
                                                <i class="bi bi-check-lg me-2"></i>Duyệt
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('platform.subscriptions.reject', $subscription) }}">
                                            @csrf
                                            <button class="dropdown-item text-danger" type="submit">
                                                <i class="bi bi-x-lg me-2"></i>Từ chối
                                            </button>
                                        </form>
                                    @else
                                        <button class="dropdown-item" type="button" data-bs-toggle="modal"
                                                data-bs-target="#renewModal"
                                                data-sub-id="{{ $subscription->id }}"
                                                data-sub-plan="{{ $subscription->plan?->name ?? '' }}">
                                            <i class="bi bi-arrow-repeat me-2"></i>Gia hạn
                                        </button>
                                    @endif

                                    @if ($subscription->status !== 'pending')
                                        <hr class="dropdown-divider">

                                        <button class="dropdown-item" type="button" data-bs-toggle="modal"
                                                data-bs-target="#upgradeModal"
                                                data-sub-id="{{ $subscription->id }}"
                                                data-sub-plan="{{ $subscription->plan?->name ?? '' }}">
                                            <i class="bi bi-arrow-up-circle me-2"></i>Nâng cấp / Đổi gói
                                        </button>

                                        <button class="dropdown-item" type="button" data-bs-toggle="modal"
                                                data-bs-target="#extendModal"
                                                data-sub-id="{{ $subscription->id }}"
                                                data-sub-plan="{{ $subscription->plan?->name ?? '' }}">
                                            <i class="bi bi-calendar-plus me-2"></i>Gia hạn thêm
                                        </button>

                                        <form method="POST" action="{{ route('platform.subscriptions.toggle-auto-renew', $subscription) }}">
                                            @csrf
                                            <button class="dropdown-item" type="submit">
                                                <i class="bi bi-{{ $subscription->auto_renew ? 'toggle-on' : 'toggle-off' }} me-2"></i>
                                                {{ $subscription->auto_renew ? 'Tắt tự gia hạn' : 'Bật tự gia hạn' }}
                                            </button>
                                        </form>

                                        <form method="POST" action="{{ route('platform.subscriptions.cancel', $subscription) }}"
                                              data-sap-confirm="Huỷ thuê bao của {{ $subscription->organization?->name ?? 'tổ chức' }}? Tự gia hạn sẽ bị tắt."
                                              data-sap-confirm-title="Huỷ thuê bao"
                                              data-sap-confirm-ok="Huỷ thuê bao"
                                              data-sap-confirm-variant="danger">
                                            @csrf
                                            <button class="dropdown-item text-danger" type="submit">
                                                <i class="bi bi-x-octagon me-2"></i>Huỷ thuê bao
                                            </button>
                                        </form>
                                    @endif

                                    @if ($subscription->status === 'active')
                                        <hr class="dropdown-divider">

                                        <form method="POST" action="{{ route('platform.subscriptions.suspend', $subscription) }}">
                                            @csrf
                                            <button class="dropdown-item text-danger" type="submit">
                                                <i class="bi bi-pause me-2"></i>Tạm dừng
                                            </button>
                                        </form>
                                    @elseif ($subscription->status !== 'pending')
                                        <hr class="dropdown-divider">

                                        <form method="POST" action="{{ route('platform.subscriptions.reactivate', $subscription) }}">
                                            @csrf
                                            <button class="dropdown-item text-success" type="submit">
                                                <i class="bi bi-play me-2"></i>Kích hoạt lại
                                            </button>
                                        </form>
                                    @endif
                                </x-action-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="p-0 border-0">
                                <x-empty-state :message="'Chưa có thuê bao nào.'" icon="bi-arrow-repeat" :colspan="10" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($subscriptions instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $subscriptions->hasPages())
            @if ($subscriptions instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                <div class="sap-card-body border-top">{{ $subscriptions->links() }}</div>
            @endif
        @endif
    </div>

    {{-- Modal thêm thuê bao --}}
    <div class="modal fade" id="subscriptionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" method="POST" action="{{ route('platform.subscriptions.store') }}">
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title fs-5">Thêm thuê bao</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small">Tổ chức <span class="text-danger">*</span></label>
                        <select name="organization_id" class="form-select form-select-sm" required>
                            <option value="">-- Chọn tổ chức --</option>
                            @foreach ($organizations as $org)
                                <option value="{{ $org->id }}">{{ $org->name }} ({{ $org->slug }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small">Gói dịch vụ <span class="text-danger">*</span></label>
                        <select name="plan_id" class="form-select form-select-sm" required>
                            <option value="">-- Chọn gói --</option>
                            @foreach ($plans as $plan)
                                <option value="{{ $plan->id }}" data-duration="{{ $plan->duration_days }}">
                                    {{ $plan->name }} — {{ $plan->duration_days }} ngày
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="row g-3">
                        <div class="col-6">
                            <label class="form-label small">Bắt đầu <span class="text-danger">*</span></label>
                            <input type="date" name="starts_at" value="{{ now()->toDateString() }}"
                                   class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Kết thúc <span class="text-danger">*</span></label>
                            <input type="date" name="ends_at" value="{{ now()->addYear()->toDateString() }}"
                                   class="form-control form-control-sm" required>
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input type="checkbox" name="auto_renew" value="1" class="form-check-input" id="autoRenew">
                                <label class="form-check-label small" for="autoRenew">Tự động gia hạn</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-sm btn-primary">Tạo</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal gia hạn --}}
    <div class="modal fade" id="renewModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" method="POST" id="renewForm">
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title fs-5">Gia hạn thuê bao</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <p class="text-muted small mb-3" id="renewPlanLabel"></p>

                    <label class="form-label small">Số ngày gia hạn</label>
                    <input type="number" name="duration_days" value="365" min="1"
                           class="form-control form-control-sm" required>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-sm btn-primary">Gia hạn</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal nâng cấp / đổi gói --}}
    <div class="modal fade" id="upgradeModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" method="POST" id="upgradeForm">
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title fs-5">Nâng cấp / Đổi gói</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <p class="text-muted small mb-3" id="upgradePlanLabel"></p>

                    <label class="form-label small">Gói dịch vụ mới <span class="text-danger">*</span></label>
                    <select name="plan_id" class="form-select form-select-sm" required>
                        <option value="">-- Chọn gói --</option>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}" data-duration="{{ $plan->duration_days }}">
                                {{ $plan->name }} — {{ $plan->duration_days }} ngày
                            </option>
                        @endforeach
                    </select>

                    <div class="form-text">
                        Bộ đếm hạn mức của kỳ hiện tại sẽ được đặt lại vì gói đã thay đổi.
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-sm btn-primary">Nâng cấp</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal gia hạn thêm (Super Admin) --}}
    <div class="modal fade" id="extendModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" method="POST" id="extendForm">
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title fs-5">Gia hạn thêm</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <p class="text-muted small mb-3" id="extendPlanLabel"></p>

                    <label class="form-label small">Số ngày gia hạn <span class="text-danger">*</span></label>
                    <input type="number" name="duration_days" value="365" min="1"
                           class="form-control form-control-sm" required>

                    <div class="form-check mt-3">
                        <input type="checkbox" name="create_invoice" value="1" class="form-check-input" id="extendInvoice">
                        <label class="form-check-label small" for="extendInvoice">Ghi nhận hóa đơn 0đ</label>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-sm btn-primary">Gia hạn thêm</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script type="module">
        const renewModal = document.getElementById('renewModal');
        const renewForm = document.getElementById('renewForm');
        const renewPlanLabel = document.getElementById('renewPlanLabel');

        renewModal?.addEventListener('show.bs.modal', (event) => {
            const button = event.relatedTarget;
            const id = button?.dataset.subId;
            const plan = button?.dataset.subPlan ?? '';

            renewForm.action = `/platform/subscriptions/${id}/renew`;
            renewPlanLabel.textContent = `Gói hiện tại: ${plan}`;
        });

        // ---- Nâng cấp / đổi gói ----
        const upgradeModal = document.getElementById('upgradeModal');
        const upgradeForm = document.getElementById('upgradeForm');
        const upgradePlanLabel = document.getElementById('upgradePlanLabel');

        upgradeModal?.addEventListener('show.bs.modal', (event) => {
            const button = event.relatedTarget;
            const id = button?.dataset.subId;
            const plan = button?.dataset.subPlan ?? '';

            upgradeForm.action = `/platform/subscriptions/${id}/upgrade`;
            upgradePlanLabel.textContent = `Gói hiện tại: ${plan}`;
        });

        // ---- Gia hạn thêm ----
        const extendModal = document.getElementById('extendModal');
        const extendForm = document.getElementById('extendForm');
        const extendPlanLabel = document.getElementById('extendPlanLabel');

        extendModal?.addEventListener('show.bs.modal', (event) => {
            const button = event.relatedTarget;
            const id = button?.dataset.subId;
            const plan = button?.dataset.subPlan ?? '';

            extendForm.action = `/platform/subscriptions/${id}/extend`;
            extendPlanLabel.textContent = `Gói hiện tại: ${plan}`;
        });
    </script>
@endpush
