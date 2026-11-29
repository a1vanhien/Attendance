@extends('layouts.app')

@section('title', 'Chi tiết ảnh chụp báo cáo')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">{{ $snapshot->name }}</h1>
            <p class="text-muted small mb-0">
                {{ \App\Models\ReportSnapshot::reportTypeLabel($snapshot->report_type) }}
                · Tạo lúc {{ $snapshot->generated_at?->format('d/m/Y H:i') }}
            </p>
        </div>

        <div class="d-flex gap-2">
            <a href="{{ route('reports.overview', ['tab' => 'snapshots']) }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i>Danh sách
            </a>
            <a href="{{ route('reports.snapshots.download', $snapshot) }}" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-download me-1"></i>Tải JSON
            </a>
        </div>
    </div>

    @if (! empty($comparison))
        <div class="sap-card mb-3">
            <div class="sap-card-header">
                <h2 class="sap-card-title mb-0">So sánh với ảnh chụp trước</h2>
                @if ($previous)
                    <span class="small text-muted">{{ $previous->name }}</span>
                @endif
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Chỉ số</th>
                            <th class="text-center">Hiện tại</th>
                            <th class="text-center">Trước</th>
                            <th class="text-center">Chênh lệch</th>
                            <th class="text-center">%</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            $labels = [
                                'total_sessions' => 'Tổng phiên',
                                'total_records' => 'Tổng bản ghi',
                                'present' => 'Chuyên cần',
                                'late' => 'Đi muộn',
                                'absent' => 'Vắng mặt',
                                'attendance_rate' => 'Tỷ lệ có mặt (%)',
                            ];
                        @endphp

                        @foreach ($comparison as $key => $item)
                            <tr>
                                <td>{{ $labels[$key] ?? $key }}</td>
                                <td class="text-center">{{ number_format($item['current']) }}</td>
                                <td class="text-center text-muted">{{ number_format($item['previous']) }}</td>
                                <td class="text-center">
                                    <span class="fw-semibold {{ $item['delta'] > 0 ? 'text-success' : ($item['delta'] < 0 ? 'text-danger' : '') }}">
                                        {{ $item['delta'] > 0 ? '+' : '' }}{{ number_format($item['delta']) }}
                                    </span>
                                </td>
                                <td class="text-center small">
                                    @if ($item['delta_percent'] !== null)
                                        {{ $item['delta_percent'] > 0 ? '+' : '' }}{{ $item['delta_percent'] }}%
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
    @endif

    @php
        $overview = $data['overview'] ?? [];
        $status = $data['status_breakdown'] ?? ['labels' => [], 'data' => []];
        $method = $data['method_breakdown'] ?? ['labels' => [], 'data' => []];
        $ai = $data['ai_metrics'] ?? [];
    @endphp

    <div class="row g-3 mb-3">
        @php
            $cards = [
                ['Tổng phiên', number_format($overview['total_sessions'] ?? 0), 'bi-calendar2-week', 'is-blue'],
                ['Tổng bản ghi', number_format($overview['total_records'] ?? 0), 'bi-journal-text', 'is-slate'],
                ['Chuyên cần', number_format($overview['present'] ?? 0), 'bi-check-circle', 'is-green'],
                ['Đi muộn', number_format($overview['late'] ?? 0), 'bi-clock', 'is-amber'],
                ['Vắng mặt', number_format($overview['absent'] ?? 0), 'bi-x-circle', 'is-red'],
                ['Tỷ lệ có mặt', ($overview['attendance_rate'] ?? 0).'%', 'bi-graph-up-arrow', 'is-slate'],
            ];
        @endphp

        @foreach ($cards as [$label, $value, $icon, $tone])
            <div class="col-6 col-md-4 col-xl">
                <div class="sap-card h-100">
                    <div class="sap-card-body d-flex align-items-center gap-2">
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

    <div class="row g-3">
        <div class="col-12 col-xl-6">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Cơ cấu trạng thái</h2>
                </div>
                <div class="sap-card-body">
                    <div style="height: 280px;">
                        <canvas id="sap-snapshot-status"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-6">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Cơ cấu phương thức</h2>
                </div>
                <div class="sap-card-body">
                    <div style="height: 280px;">
                        <canvas id="sap-snapshot-method"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script type="module">
        window.sapCharts?.initDoughnutChart(
            'sap-snapshot-status',
            @json($status['labels']),
            @json($status['data'])
        );

        window.sapCharts?.initDoughnutChart(
            'sap-snapshot-method',
            @json($method['labels']),
            @json($method['data'])
        );
    </script>
@endpush
