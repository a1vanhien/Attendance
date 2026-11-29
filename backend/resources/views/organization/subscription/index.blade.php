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
                    Vui lòng chọn gói và gửi yêu cầu — Super Admin sẽ duyệt và kích hoạt tổ chức.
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
                        <h3 class="h6 mb-1">{{ $subscription->plan?->name ?? '—' }}</h3>
                        <p class="text-muted small mb-3">
                            {{ $subscription->plan?->description ?? '' }}
                        </p>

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
                                             role="progressbar" style="width: {{ $percent }}%"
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
                                vui lòng liên hệ quản trị viên nền tảng để nâng cấp.
                            </div>
                        @endif
                    </div>
                </div>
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

    @can('organization.subscription.request')
        <div class="sap-card mt-3">
            <div class="sap-card-header">
                <h2 class="sap-card-title">{{ $subscription === null ? 'Đăng ký gói dịch vụ' : 'Gia hạn / đổi gói' }}</h2>
            </div>
            <div class="sap-card-body">
                <form method="POST" action="{{ route('organization.subscription.request') }}">
                    @csrf

                    <div class="mb-3">
                        <label for="plan_id" class="form-label small fw-medium">
                            Chọn gói <span class="text-danger">*</span>
                        </label>
                        <select name="plan_id" id="plan_id"
                                class="form-select @error('plan_id') is-invalid @enderror" required>
                            <option value="">-- Chọn gói dịch vụ --</option>
                            @foreach ($plans as $plan)
                                <option value="{{ $plan->getKey() }}" @selected((int) old('plan_id') === (int) $plan->getKey())>
                                    {{ $plan->name }} — {{ $plan->duration_days }} ngày
                                    @if ($plan->max_members !== null)
                                        (tối đa {{ $plan->max_members }} thành viên)
                                    @else
                                        (không giới hạn)
                                    @endif
                                </option>
                            @endforeach
                        </select>
                        @error('plan_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="notes" class="form-label small fw-medium">Ghi chú cho Super Admin</label>
                        <textarea name="notes" id="notes" rows="3"
                                  class="form-control @error('notes') is-invalid @enderror"
                                  placeholder="VD: số lượng học sinh dự kiến, thời gian sử dụng…">{{ old('notes') }}</textarea>
                        @error('notes')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-send me-1"></i>Gửi yêu cầu thuê bao
                    </button>
                </form>
            </div>
        </div>
    @endcan
@endsection
