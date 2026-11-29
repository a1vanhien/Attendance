@extends('layouts.app')

@section('title', 'Lịch sử điểm danh')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Lịch sử điểm danh</h1>
            <p class="text-muted small mb-0">Thống kê cá nhân của {{ $member->full_name }}.</p>
        </div>
    </div>

    <div class="sap-card mb-3">
        <div class="sap-card-body">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-6 col-md-3">
                    <label class="form-label small mb-1">Từ ngày</label>
                    <input type="date" name="from" value="{{ $from->toDateString() }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small mb-1">Đến ngày</label>
                    <input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small mb-1">Trạng thái</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Tất cả</option>
                        @foreach (['present' => 'Chuyên cần', 'late' => 'Đi muộn', 'absent' => 'Vắng mặt', 'excused' => 'Được miễn'] as $value => $label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">Lớp</label>
                    <select name="class_id" class="form-select form-select-sm">
                        <option value="">Tất cả</option>
                        @foreach ($classes as $classroom)
                            <option value="{{ $classroom->id }}" @selected((int) request('class_id') === (int) $classroom->id)>
                                {{ $classroom->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-1">
                    <button class="btn btn-sm btn-primary w-100" type="submit">Lọc</button>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-3">
        @php
            $cards = [
                ['Tổng phiên', $summary['total'], 'bi-calendar2-week', 'is-blue'],
                ['Chuyên cần', $summary['present'], 'bi-check-circle', 'is-green'],
                ['Đi muộn', $summary['late'], 'bi-clock', 'is-amber'],
                ['Vắng mặt', $summary['absent'], 'bi-x-circle', 'is-red'],
                ['Tỷ lệ có mặt', $summary['attendance_rate'].'%', 'bi-graph-up-arrow', 'is-slate'],
            ];
        @endphp

        @foreach ($cards as [$label, $value, $icon, $tone])
            <div class="col-6 col-md-4 col-xl">
                <div class="sap-card h-100">
                    <div class="sap-card-body d-flex align-items-center gap-2">
                        <span class="sap-stat-icon {{ $tone }}"><i class="bi {{ $icon }}"></i></span>
                        <div class="sap-stat">
                            <span class="sap-stat-label">{{ $label }}</span>
                            <span class="sap-stat-value">{{ is_numeric($value) ? number_format((float) $value, 0) : $value }}</span>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-8">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Xu hướng 14 ngày</h2>
                </div>
                <div class="sap-card-body">
                    <div style="height: 280px;">
                        <canvas id="sap-history-bar"></canvas>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-xl-4">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Cơ cấu trạng thái</h2>
                </div>
                <div class="sap-card-body">
                    <div style="height: 280px;">
                        <canvas id="sap-history-doughnut"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="sap-card">
        <div class="sap-card-header">
            <h2 class="sap-card-title mb-0">Danh sách kết quả</h2>
            <span class="badge text-bg-light border">{{ $records->total() }} bản ghi</span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Ngày</th>
                        <th>Phiên</th>
                        <th>Lớp</th>
                        <th>Trạng thái</th>
                        <th>Phương thức</th>
                        <th>Thời điểm</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($records as $record)
                        @php
                            $tone = match ($record->status) {
                                'present' => 'text-bg-success',
                                'late' => 'text-bg-warning',
                                'absent' => 'text-bg-danger',
                                'excused' => 'text-bg-info',
                                default => 'text-bg-secondary',
                            };
                            $label = match ($record->status) {
                                'present' => 'Chuyên cần',
                                'late' => 'Đi muộn',
                                'absent' => 'Vắng mặt',
                                'excused' => 'Được miễn',
                                default => 'Chưa điểm danh',
                            };
                            $method = match ($record->method) {
                                'qr' => 'QR',
                                'face' => 'Khuôn mặt',
                                'gps' => 'GPS',
                                'manual' => 'Thủ công',
                                default => '—',
                            };
                        @endphp
                        <tr>
                            <td class="small text-muted">{{ $record->session?->session_date?->format('d/m/Y') ?? '—' }}</td>
                            <td>{{ $record->session?->title ?? '—' }}</td>
                            <td class="small text-muted">{{ $record->session?->class?->name ?? '—' }}</td>
                            <td><span class="badge {{ $tone }}">{{ $label }}</span></td>
                            <td class="small text-muted">{{ $method }}</td>
                            <td class="small text-muted">{{ $record->checked_in_at?->format('H:i') ?? '—' }}</td>
                            <td class="text-end">
                                <a href="{{ route('member.adjustments.index') }}" class="btn btn-sm btn-link p-0">Yêu cầu điều chỉnh</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">Không có kết quả điểm danh nào trong khoảng thời gian đã chọn.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($records->hasPages())
            <div class="sap-card-body border-top">
                {{ $records->links() }}
            </div>
        @endif
    </div>
@endsection

@push('scripts')
    @php
        $statusLabels = ['Chuyên cần', 'Đi muộn', 'Vắng mặt', 'Miễn'];
        $statusValues = [
            $summary['present'],
            $summary['late'],
            $summary['absent'],
            $summary['excused'],
        ];
    @endphp
    <script type="module">
        window.sapCharts?.initAttendanceChart(
            'sap-history-bar',
            @json($series['labels']),
            [
                { label: 'Chuyên cần', data: @json($series['present']), backgroundColor: '#16a34a' },
                { label: 'Đi muộn', data: @json($series['late']), backgroundColor: '#f59e0b' },
                { label: 'Vắng mặt', data: @json($series['absent']), backgroundColor: '#dc2626' },
            ]
        );

        window.sapCharts?.initDoughnutChart(
            'sap-history-doughnut',
            @json($statusLabels),
            @json($statusValues)
        );
    </script>
@endpush
