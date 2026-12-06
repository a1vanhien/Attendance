{{--
    Trang Thống kê — 1 trang duy nhất.

    Bộ lọc LIÊN KẾT: Khoa → Ngành → Lớp → Học phần (+ Khóa).
    Chọn ở cấp nào thì cấp dưới chỉ hiện thuộc cấp đã chọn.

    Bảng kết quả hiển thị theo mức NHỎ NHẤT đang lọc:
      - Không lọc gì             → tất cả các lớp.
      - Chọn Khoa / Ngành / Khóa → tất cả các lớp trong phạm vi đó.
      - Chọn Lớp                 → tất cả các sinh viên trong lớp đó.
--}}
@php
    // Bảng cột hiển thị theo TIÊU CHÍ thống kê.
    $columns = match ($groupBy) {
        'member' => [
            ['name', $vertical->studentLabel ?? 'Sinh viên', 'text'],
            ['code', 'Mã', 'text'],
            ['department', $vertical->unitLabel ?? 'Khoa', 'text'],
        ],
        default => [
            ['name', $vertical->classLabel ?? 'Lớp', 'text'],
            ['code', 'Mã', 'text'],
        ],
    };

    // Dữ liệu biểu đồ (giới hạn 12 mục để biểu đồ dễ đọc).
    $chartItems = array_slice($rows, 0, 12);

    $chartLabels = array_map(fn (array $item): string => (string) ($item['name'] ?? '—'), $chartItems);
    $chartPresent = array_map(fn (array $item): int => (int) ($item['present'] ?? 0), $chartItems);
    $chartLate = array_map(fn (array $item): int => (int) ($item['late'] ?? 0), $chartItems);
    $chartAbsent = array_map(fn (array $item): int => (int) ($item['absent_without_permission'] ?? 0), $chartItems);
    $chartExcused = array_map(fn (array $item): int => (int) ($item['excused'] ?? 0), $chartItems);

    // Tên bảng.
    $tableTitle = $groupBy === 'member'
        ? 'Tỷ lệ đúng giờ theo ' . strtolower($vertical->studentLabel ?? 'sinh viên')
        : 'Tỷ lệ đúng giờ theo ' . strtolower($vertical->classLabel ?? 'lớp');

    // Số liệu tổng quan (gộp 1 dòng nhỏ dưới tiêu đề bảng).
    $summary = [
        'Tổng phiên: '.number_format($overview['total_sessions']),
        'Bản ghi: '.number_format($overview['total_records']),
        'Đúng giờ: '.number_format($overview['present']),
        'Đi muộn: '.number_format($overview['late']),
        'Vắng không phép: '.number_format($overview['absent_without_permission']),
        'Vắng có phép: '.number_format($overview['excused']),
        'Có mặt: '.$overview['attendance_rate'].'%',
    ];
@endphp

{{-- Bộ lọc LIÊN KẾT — 1 hàng --}}
<div class="sap-card mb-3">
    <div class="sap-card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-6 col-md-auto">
                <label class="form-label small mb-1">Từ</label>
                <input type="date" name="from" value="{{ $filter->from?->toDateString() }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-auto">
                <label class="form-label small mb-1">Đến</label>
                <input type="date" name="to" value="{{ $filter->to?->toDateString() }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-auto">
                <label class="form-label small mb-1">Khoa</label>
                <select name="department_id" class="form-select form-select-sm">
                    <option value="">Tất cả</option>
                    @foreach ($filterFaculties as $faculty)
                        <option value="{{ $faculty->getKey() }}" @selected($filter->departmentId === (int) $faculty->getKey())>
                            {{ $faculty->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-auto">
                <label class="form-label small mb-1">Ngành</label>
                <select name="major_id" class="form-select form-select-sm">
                    <option value="">Tất cả</option>
                    @foreach ($filterMajors as $major)
                        <option value="{{ $major->getKey() }}" @selected($filter->majorId === (int) $major->getKey())>
                            {{ $major->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-auto">
                <label class="form-label small mb-1">Lớp</label>
                <select name="class_id" class="form-select form-select-sm">
                    <option value="">Tất cả</option>
                    @foreach ($filterClasses as $classroom)
                        <option value="{{ $classroom->getKey() }}" @selected($filter->classId === (int) $classroom->getKey())>
                            {{ $classroom->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-auto">
                <label class="form-label small mb-1">Khóa</label>
                <select name="course_program_id" class="form-select form-select-sm">
                    <option value="">Tất cả</option>
                    @foreach ($filterPrograms as $program)
                        <option value="{{ $program->getKey() }}" @selected($filter->courseProgramId === (int) $program->getKey())>
                            {{ $program->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-auto">
                <label class="form-label small mb-1">Học phần</label>
                <select name="course_id" class="form-select form-select-sm">
                    <option value="">Tất cả</option>
                    @foreach ($filterCourses as $course)
                        <option value="{{ $course->getKey() }}" @selected($filter->courseId === (int) $course->getKey())>
                            {{ $course->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-auto">
                <label class="form-label small mb-1">Trạng thái</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Tất cả</option>
                    @foreach (\App\Support\ReportFilter::STATUSES as $status)
                        <option value="{{ $status }}" @selected($filter->status === $status)>
                            {{ \App\Models\AttendanceRecord::statusLabel($status) }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-auto">
                <label class="form-label small mb-1">Phương thức</label>
                <select name="method" class="form-select form-select-sm">
                    <option value="">Tất cả</option>
                    @foreach (\App\Support\ReportFilter::METHODS as $method)
                        <option value="{{ $method }}" @selected($filter->method === $method)>
                            {{ \App\Models\AttendanceMethod::methodLabel($method) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-auto d-flex gap-1 ms-md-auto">
                <button class="btn btn-sm btn-primary" type="submit">
                    <i class="bi bi-funnel me-1"></i>Lọc
                </button>
                <a href="{{ route('reports.overview') }}" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-x-lg"></i>
                </a>
            </div>
        </form>
    </div>
</div>

{{-- Biểu đồ (trái) + Bảng (phải) --}}
<div class="row g-3">
    <div class="col-12 col-xl-4">
        <div class="sap-card h-100">
            <div class="sap-card-header py-2">
                <h2 class="sap-card-title mb-0">Biểu đồ</h2>
                @if (count($rows) > 12)
                    <span class="badge text-bg-light border">Top 12 / {{ count($rows) }}</span>
                @endif
            </div>
            <div class="sap-card-body py-2">
                <div style="height: 300px;">
                    <canvas id="sap-report-chart"></canvas>
                </div>
                @if (empty($rows))
                    <p class="text-muted small text-center mb-0 mt-2">Không có dữ liệu để vẽ biểu đồ.</p>
                @endif
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-8">
        <div class="sap-card h-100">
            <div class="sap-card-header py-2">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h2 class="sap-card-title mb-0">{{ $tableTitle }}</h2>
                    <span class="badge text-bg-light border">{{ count($rows) }} mục</span>
                </div>
                <div class="small text-muted mt-1">
                    {{ implode(' · ', $summary) }}
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            @foreach ($columns as [, $label])
                                <th>{{ $label }}</th>
                            @endforeach
                            <th class="text-center">Tổng</th>
                            <th class="text-center">Đúng giờ</th>
                            <th class="text-center">Đi muộn</th>
                            <th class="text-center">Vắng không phép</th>
                            <th class="text-center">Vắng có phép</th>
                            <th class="text-center">Tỷ lệ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $item)
                            <tr>
                                @foreach ($columns as [$key, $label])
                                    <td @if ($key === 'name') class="fw-medium" @else class="small text-muted" @endif>
                                        @if ($key === 'code')
                                            <code class="small">{{ $item[$key] ?? '—' }}</code>
                                        @else
                                            {{ $item[$key] ?? '—' }}
                                        @endif
                                    </td>
                                @endforeach
                                <td class="text-center">{{ number_format($item['total'] ?? 0) }}</td>
                                <td class="text-center text-success">{{ number_format($item['present'] ?? 0) }}</td>
                                <td class="text-center text-warning">{{ number_format($item['late'] ?? 0) }}</td>
                                <td class="text-center text-danger">{{ number_format($item['absent_without_permission'] ?? 0) }}</td>
                                <td class="text-center text-secondary">{{ number_format($item['excused'] ?? 0) }}</td>
                                <td class="text-center fw-semibold">{{ $item['attendance_rate'] ?? 0 }}%</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ count($columns) + 7 }}" class="text-center text-muted py-4">
                                    Không có dữ liệu theo bộ lọc hiện tại.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@push('scripts')
    <script type="module">
        window.sapCharts?.initAttendanceChart(
            'sap-report-chart',
            @json($chartLabels),
            [
                { label: 'Đúng giờ', data: @json($chartPresent), backgroundColor: '#15803d' },
                { label: 'Đi muộn', data: @json($chartLate), backgroundColor: '#d97706' },
                { label: 'Vắng không phép', data: @json($chartAbsent), backgroundColor: '#b91c1c' },
                { label: 'Vắng có phép', data: @json($chartExcused), backgroundColor: '#db2777' },
            ]
        );
    </script>
@endpush
