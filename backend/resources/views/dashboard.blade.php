@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Xin chào, {{ auth()->user()?->name ?? 'bạn' }}</h1>
            <p class="text-muted small mb-0">
                Tổ chức: <strong>{{ $organization?->name ?? '—' }}</strong>
                @if ($organization)
                    · Múi giờ: {{ $organization->timezone }}
                @endif
            </p>
        </div>
        <span class="badge text-bg-light border">
            <i class="bi bi-shield-check me-1"></i>Phiên bản {{ config('app.version', '1.0.0') }}
        </span>
    </div>

    <div class="row g-3 mb-4">
        @php
            $cards = array_values($stats ?? [
                ['label' => 'Thành viên', 'value' => '0', 'icon' => 'bi-people', 'tone' => 'is-green', 'hint' => 'Chưa có dữ liệu'],
                ['label' => 'Đơn vị', 'value' => '0', 'icon' => 'bi-diagram-2', 'tone' => 'is-blue', 'hint' => 'Chưa có dữ liệu'],
                ['label' => 'Lớp đang hoạt động', 'value' => '0', 'icon' => 'bi-journal-bookmark', 'tone' => 'is-amber', 'hint' => 'Chưa có dữ liệu'],
                ['label' => 'Lượt điểm danh', 'value' => '—', 'icon' => 'bi-qr-code-scan', 'tone' => 'is-slate', 'hint' => 'Sẽ có dữ liệu sau Giai đoạn 3'],
            ]);
        @endphp

        @foreach ($cards as $card)
            @php
                $label = $card['label'];
                $value = $card['value'];
                $icon = $card['icon'];
                $tone = $card['tone'];
                $hint = $card['hint'];
            @endphp
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="sap-card h-100">
                    <div class="sap-card-body d-flex align-items-center gap-3">
                        <span class="sap-stat-icon {{ $tone }}"><i class="bi {{ $icon }}"></i></span>
                        <div class="sap-stat">
                            <span class="sap-stat-label">{{ $label }}</span>
                            <span class="sap-stat-value">{{ $value }}</span>
                            <small class="text-muted">{{ $hint }}</small>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Biểu đồ điểm danh theo thời gian</h2>
                    <span class="badge text-bg-light border">Chart.js</span>
                </div>
                <div class="sap-card-body">
                    <div style="height: 300px;">
                        <canvas id="chart-attendance"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Trạng thái nền tảng</h2>
                </div>
                <div class="sap-card-body">
                    <ul class="list-unstyled d-flex flex-column gap-3 mb-0">
                        @php
                            $checks = [
                                ['Laravel', 'Đang hoạt động', true],
                                ['Cơ sở dữ liệu', 'Đã cấu hình', true],
                                ['Redis', 'Chưa cấu hình', false],
                                ['AI Service', 'Chưa cấu hình', false],
                                ['Reverb (WebSocket)', 'Chưa cấu hình', false],
                            ];
                        @endphp
                        @foreach ($checks as [$name, $status, $ok])
                            <li class="d-flex justify-content-between align-items-center">
                                <span class="small fw-medium">{{ $name }}</span>
                                <span class="badge {{ $ok ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $status }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script type="module">
        window.sapCharts?.initAttendanceChart('chart-attendance');
    </script>
@endpush
