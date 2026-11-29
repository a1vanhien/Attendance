@extends('layouts.app')

@section('title', 'Bảng điều khiển vận hành')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Bảng điều khiển vận hành</h1>
            <p class="text-muted small mb-0">
                Tình trạng hệ thống, doanh thu & cảnh báo sớm — cập nhật theo thời gian thực.
            </p>
        </div>

        <div class="d-flex align-items-center gap-2">
            @php
                $healthTone = match ($health['status'] ?? 'ok') {
                    'ok' => ['success', 'check-circle', 'Toàn bộ hệ thống hoạt động bình thường'],
                    'degraded' => ['warning', 'exclamation-triangle', 'Có thành phần đang suy giảm'],
                    default => ['danger', 'x-octagon', 'Có thành phần không hoạt động'],
                };
            @endphp
            <span class="badge text-bg-{{ $healthTone[0] }} d-inline-flex align-items-center gap-1">
                <i class="bi bi-{{ $healthTone[1] }}"></i> {{ $healthTone[2] }}
            </span>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="location.reload()">
                <i class="bi bi-arrow-clockwise"></i> Làm mới
            </button>
        </div>
    </div>

    {{-- ============ Chỉ số chính ============ --}}
    <div class="row g-3 mb-4">
        @php
            $cards = [
                [
                    'Tổ chức hoạt động',
                    ($metrics['organizations']['active'] ?? 0) . ' / ' . ($metrics['organizations']['total'] ?? 0),
                    'bi-building',
                    'is-blue',
                ],
                ['Thành viên hoạt động', number_format($metrics['members_active'] ?? 0), 'bi-people', 'is-green'],
                [
                    'Bản ghi điểm danh',
                    number_format($metrics['attendance_records']['total'] ?? 0),
                    'bi-clipboard-check',
                    'is-violet',
                ],
                ['Phiên đang mở', number_format($metrics['open_sessions'] ?? 0), 'bi-broadcast', 'is-amber'],
                [
                    'Yêu cầu điều chỉnh chờ',
                    number_format($metrics['pending_adjustments'] ?? 0),
                    'bi-hourglass-split',
                    'is-slate',
                ],
                [
                    'Đăng nhập sai (24h)',
                    number_format($metrics['security']['failed_logins_24h'] ?? 0),
                    'bi-shield-exclamation',
                    'is-red',
                ],
            ];
        @endphp
        @foreach ($cards as [$label, $value, $icon, $tone])
            <div class="col-6 col-xl-4">
                <div class="sap-card h-100">
                    <div class="sap-card-body d-flex align-items-center gap-3">
                        <span class="sap-stat-icon {{ $tone }}"><i class="bi {{ $icon }}"></i></span>
                        <div class="sap-stat">
                            <span class="sap-stat-label">{{ $label }}</span>
                            <span class="sap-stat-value">{{ $value }}</span>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3 mb-4">
        {{-- ============ Sức khoẻ dịch vụ ============ --}}
        <div class="col-lg-7">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="h6 mb-0 fw-semibold">Sức khoẻ dịch vụ</h2>
                </div>
                <div class="sap-card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Thành phần</th>
                                    <th>Trạng thái</th>
                                    <th>Độ trễ</th>
                                    <th>Chi tiết</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($health['checks'] as $name => $check)
                                    @php
                                        $tone = match ($check['status'] ?? 'ok') {
                                            'ok' => 'text-bg-success',
                                            'degraded' => 'text-bg-warning',
                                            default => 'text-bg-danger',
                                        };
                                        $label = \Illuminate\Support\Str::headline($name);
                                    @endphp
                                    <tr>
                                        <td class="fw-medium">{{ $label }}</td>
                                        <td>
                                            <span class="badge {{ $tone }}">{{ $check['status'] ?? '—' }}</span>
                                        </td>
                                        <td class="text-muted small">
                                            @if (isset($check['latency_ms']))
                                                {{ $check['latency_ms'] }} ms
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="text-muted small">
                                            @if (isset($check['driver']))
                                                Driver: {{ $check['driver'] }}
                                            @elseif (isset($check['store']))
                                                Store: {{ $check['store'] }}
                                            @elseif (isset($check['connection']))
                                                {{ $check['connection'] }}
                                                @if (isset($check['pending_jobs']))
                                                    — {{ $check['pending_jobs'] }} job chờ
                                                @endif
                                            @elseif (isset($check['used_percent']))
                                                Đã dùng {{ $check['used_percent'] }}%
                                            @elseif (isset($check['detail']))
                                                {{ $check['detail'] }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="sap-card-body border-top">
                    <a href="{{ url('/ops/healthz') }}" target="_blank" class="small">
                        <i class="bi bi-box-arrow-up-right"></i> Xem JSON đầy đủ
                    </a>
                    <span class="text-muted small"> · {{ $health['timestamp'] ?? '' }}</span>
                </div>
            </div>
        </div>

        {{-- ============ Tổ chức theo trạng thái ============ --}}
        <div class="col-lg-5">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="h6 mb-0 fw-semibold">Tổ chức theo trạng thái</h2>
                </div>
                <div class="sap-card-body">
                    @php
                        $statusLabels = [
                            'active' => ['Đang hoạt động', 'text-bg-success'],
                            'pending' => ['Chờ duyệt', 'text-bg-warning'],
                            'suspended' => ['Tạm khóa', 'text-bg-danger'],
                            'expired' => ['Hết hạn', 'text-bg-secondary'],
                        ];
                        $maxCount = max(1, max($byStatus ?: [1]));
                    @endphp
                    @forelse ($statusLabels as $key => [$label, $tone])
                        @php $count = $byStatus[$key] ?? 0; @endphp
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="badge {{ $tone }}">{{ $label }}</span>
                                <span class="fw-semibold">{{ number_format($count) }}</span>
                            </div>
                            <div class="progress" style="height: 6px;" role="progressbar"
                                 aria-valuenow="{{ $count }}" aria-valuemin="0" aria-valuemax="{{ $maxCount }}">
                                <div class="progress-bar bg-{{ $key === 'active' ? 'success' : ($key === 'pending' ? 'warning' : 'danger') }}"
                                     style="width: {{ round($count / $maxCount * 100, 1) }}%"></div>
                            </div>
                        </div>
                    @empty
                        <p class="text-muted small mb-0">Chưa có dữ liệu tổ chức.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{-- ============ Cảnh báo ============ --}}
    <div class="row g-3 mb-4">
        <div class="col-lg-4">
            <div class="sap-card h-100 border-danger">
                <div class="sap-card-header">
                    <h2 class="h6 mb-0 fw-semibold text-danger">
                        <i class="bi bi-exclamation-octagon"></i> Quá hạn ({{ $expired->count() }})
                    </h2>
                </div>
                <div class="sap-card-body p-0">
                    @forelse ($expired as $subscription)
                        <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center gap-2">
                            <div class="text-truncate">
                                <a href="{{ route('platform.organizations.show', $subscription->organization) }}"
                                   class="text-decoration-none d-block text-truncate">
                                    {{ $subscription->organization?->name ?? '—' }}
                                </a>
                                <small class="text-danger">
                                    Hết hạn {{ $subscription->ends_at?->format('d/m/Y') }}
                                </small>
                            </div>
                            <span class="badge text-bg-light border text-nowrap">{{ $subscription->plan?->name ?? '—' }}</span>
                        </div>
                    @empty
                        <div class="px-3 py-4 text-center text-muted small">Không có tổ chức quá hạn.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="sap-card h-100 border-warning">
                <div class="sap-card-header">
                    <h2 class="h6 mb-0 fw-semibold text-warning-emphasis">
                        <i class="bi bi-hourglass-split"></i> Sắp hết hạn 30 ngày ({{ $expiringSoon->count() }})
                    </h2>
                </div>
                <div class="sap-card-body p-0">
                    @forelse ($expiringSoon as $subscription)
                        <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center gap-2">
                            <div class="text-truncate">
                                <a href="{{ route('platform.organizations.show', $subscription->organization) }}"
                                   class="text-decoration-none d-block text-truncate">
                                    {{ $subscription->organization?->name ?? '—' }}
                                </a>
                                <small class="text-muted">
                                    Còn {{ (int) now()->diffInDays($subscription->ends_at, false) }} ngày
                                    ({{ $subscription->ends_at?->format('d/m/Y') }})
                                </small>
                            </div>
                            <span class="badge text-bg-light border text-nowrap">{{ $subscription->plan?->name ?? '—' }}</span>
                        </div>
                    @empty
                        <div class="px-3 py-4 text-center text-muted small">Không có tổ chức sắp hết hạn.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="sap-card h-100 border-info">
                <div class="sap-card-header">
                    <h2 class="h6 mb-0 fw-semibold text-info-emphasis">
                        <i class="bi bi-speedometer2"></i> Sắp đạt hạn mức ({{ $nearQuota->count() }})
                    </h2>
                </div>
                <div class="sap-card-body p-0">
                    @forelse ($nearQuota as $subscription)
                        @php
                            $used = \Illuminate\Support\Facades\DB::table('organization_members')
                                ->where('organization_id', $subscription->organization_id)->count();
                            $limit = (int) ($subscription->plan?->max_members ?? 0);
                            $ratio = $limit > 0 ? round($used / $limit * 100) : 0;
                        @endphp
                        <div class="px-3 py-2 border-bottom">
                            <div class="d-flex justify-content-between align-items-center gap-2">
                                <a href="{{ route('platform.organizations.show', $subscription->organization) }}"
                                   class="text-decoration-none text-truncate">
                                    {{ $subscription->organization?->name ?? '—' }}
                                </a>
                                <span class="badge text-bg-{{ $ratio >= 95 ? 'danger' : 'warning' }} text-nowrap">
                                    {{ $used }}/{{ $limit }} ({{ $ratio }}%)
                                </span>
                            </div>
                            <div class="progress mt-1" style="height: 4px;">
                                <div class="progress-bar bg-{{ $ratio >= 95 ? 'danger' : 'warning' }}"
                                     style="width: {{ min(100, $ratio) }}%"></div>
                            </div>
                        </div>
                    @empty
                        <div class="px-3 py-4 text-center text-muted small">Không có tổ chức sắp đạt hạn mức.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{-- ============ Biểu đồ ============ --}}
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="h6 mb-0 fw-semibold">Bản ghi điểm danh 14 ngày</h2>
                </div>
                <div class="sap-card-body">
                    @php
                        $maxDay = max(1, max($attendanceSeries ?: [1]));
                        $days = collect(range(0, 13))->map(function (int $offset) {
                            return now()->subDays(13 - $offset)->format('Y-m-d');
                        });
                    @endphp
                    <div class="d-flex align-items-end gap-1" style="height: 160px;">
                        @foreach ($days as $day)
                            @php $value = $attendanceSeries[$day] ?? 0; @endphp
                            <div class="flex-fill d-flex flex-column align-items-center justify-content-end h-100"
                                 title="{{ $day }}: {{ number_format($value) }} bản ghi">
                                <small class="text-muted" style="font-size:.6rem;">{{ number_format($value) }}</small>
                                <div class="w-100 bg-primary rounded-top"
                                     style="height: {{ max(2, round($value / $maxDay * 100)) }}%;"></div>
                            </div>
                        @endforeach
                    </div>
                    <div class="d-flex justify-content-between mt-2">
                        <small class="text-muted">{{ now()->subDays(13)->format('d/m') }}</small>
                        <small class="text-muted">{{ now()->format('d/m') }}</small>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="h6 mb-0 fw-semibold">Doanh thu 12 tháng</h2>
                </div>
                <div class="sap-card-body">
                    @php
                        $maxRevenue = max(1, max($revenueSeries ?: [1]));
                        $months = collect(range(11, 0))->map(function (int $offset) {
                            return now()->subMonths($offset)->format('Y-m');
                        });
                    @endphp
                    <div class="d-flex align-items-end gap-1" style="height: 160px;">
                        @foreach ($months as $month)
                            @php $value = $revenueSeries[$month] ?? 0; @endphp
                            <div class="flex-fill d-flex flex-column align-items-center justify-content-end h-100"
                                 title="{{ $month }}: {{ number_format($value) }} đ">
                                <div class="w-100 bg-success rounded-top"
                                     style="height: {{ max(2, round($value / $maxRevenue * 100)) }}%;"></div>
                            </div>
                        @endforeach
                    </div>
                    <div class="d-flex justify-content-between mt-2">
                        <small class="text-muted">{{ now()->subMonths(11)->format('m/Y') }}</small>
                        <small class="text-muted">{{ now()->format('m/Y') }}</small>
                    </div>
                    <div class="mt-3 pt-3 border-top d-flex justify-content-between">
                        <span class="text-muted small">Tổng 12 tháng</span>
                        <span class="fw-semibold">
                            {{ number_format(array_sum($revenueSeries)) }} đ
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
