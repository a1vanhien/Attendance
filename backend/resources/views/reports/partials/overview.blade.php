{{--
    Tab "Tổng quan" — báo cáo điểm danh theo đơn vị / lớp / khóa học / thành viên.
--}}
{{-- Bộ lọc --}}
<div class="sap-card mb-3">
    <div class="sap-card-body">
        <form method="GET" class="row g-2 align-items-end">
            <input type="hidden" name="tab" value="overview">
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Từ ngày</label>
                <input type="date" name="from" value="{{ $filter->from?->toDateString() }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Đến ngày</label>
                <input type="date" name="to" value="{{ $filter->to?->toDateString() }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">{{ $vertical->unitLabel ?? 'Đơn vị' }}</label>
                <select name="department_id" class="form-select form-select-sm">
                    <option value="">Tất cả</option>
                    @foreach ($filterDepartments as $department)
                        <option value="{{ $department->getKey() }}" @selected($filter->departmentId === (int) $department->getKey())>
                            {{ $department->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">{{ $vertical->classLabel ?? 'Lớp' }}</label>
                <select name="class_id" class="form-select form-select-sm">
                    <option value="">Tất cả</option>
                    @foreach ($filterClasses as $classroom)
                        <option value="{{ $classroom->getKey() }}" @selected($filter->classId === (int) $classroom->getKey())>
                            {{ $classroom->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Khóa học</label>
                <select name="teaching_course_id" class="form-select form-select-sm">
                    <option value="">Tất cả</option>
                    @foreach ($filterCourses as $course)
                        <option value="{{ $course->getKey() }}" @selected($filter->teachingCourseId === (int) $course->getKey())>
                            {{ $course->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Giảng viên</label>
                <select name="teacher_id" class="form-select form-select-sm">
                    <option value="">Tất cả</option>
                    @foreach ($filterTeachers as $teacher)
                        <option value="{{ $teacher->getKey() }}" @selected($filter->teacherId === (int) $teacher->getKey())>
                            {{ $teacher->full_name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Thành viên</label>
                <select name="member_id" class="form-select form-select-sm">
                    <option value="">Tất cả</option>
                    @foreach ($filterMembers as $member)
                        <option value="{{ $member->getKey() }}" @selected($filter->memberId === (int) $member->getKey())>
                            {{ $member->full_name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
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
            <div class="col-6 col-md-2">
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
            <div class="col-12 col-md-2 d-flex gap-2">
                <button class="btn btn-sm btn-primary flex-fill" type="submit">
                    <i class="bi bi-funnel me-1"></i>Lọc
                </button>
                <a href="{{ route('reports.overview', ['tab' => 'overview']) }}" class="btn btn-sm btn-outline-secondary">Xoá</a>
            </div>
        </form>
    </div>
</div>

{{-- Thẻ số liệu --}}
<div class="row g-3 mb-3">
    @php
        $cards = [
            ['Tổng phiên', number_format($overview['total_sessions']), 'bi-calendar2-week', 'is-blue'],
            ['Tổng bản ghi', number_format($overview['total_records']), 'bi-journal-text', 'is-slate'],
            ['Chuyên cần', number_format($overview['present']), 'bi-check-circle', 'is-green'],
            ['Đi muộn', number_format($overview['late']), 'bi-clock', 'is-amber'],
            ['Vắng mặt', number_format($overview['absent']), 'bi-x-circle', 'is-red'],
            ['Tỷ lệ có mặt', $overview['attendance_rate'].'%', 'bi-graph-up-arrow', 'is-slate'],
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

{{-- Biểu đồ --}}
<div class="row g-3 mb-3">
    <div class="col-12 col-xl-8">
        <div class="sap-card h-100">
            <div class="sap-card-header">
                <h2 class="sap-card-title mb-0">Xu hướng điểm danh</h2>
            </div>
            <div class="sap-card-body">
                <div style="height: 300px;">
                    <canvas id="sap-report-trend"></canvas>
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
                <div style="height: 300px;">
                    <canvas id="sap-report-status"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-12 col-xl-6">
        <div class="sap-card h-100">
            <div class="sap-card-header">
                <h2 class="sap-card-title mb-0">Cơ cấu phương thức điểm danh</h2>
            </div>
            <div class="sap-card-body">
                <div style="height: 260px;">
                    <canvas id="sap-report-method"></canvas>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-xl-6">
        <div class="sap-card h-100">
            <div class="sap-card-header">
                <h2 class="sap-card-title mb-0">Báo cáo AI</h2>
            </div>
            <div class="sap-card-body">
                <div class="row g-3">
                    <div class="col-6">
                        <div class="sap-stat">
                            <span class="sap-stat-label">Lượt nhận diện</span>
                            <span class="sap-stat-value">{{ number_format($aiMetrics['attempts']) }}</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="sap-stat">
                            <span class="sap-stat-label">Tỷ lệ khớp mặt</span>
                            <span class="sap-stat-value">{{ $aiMetrics['match_rate'] }}%</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="sap-stat">
                            <span class="sap-stat-label">Độ tương đồng TB</span>
                            <span class="sap-stat-value">
                                {{ $aiMetrics['avg_similarity'] !== null ? number_format((float) $aiMetrics['avg_similarity'], 3) : '—' }}
                            </span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="sap-stat">
                            <span class="sap-stat-label">Liveness thất bại</span>
                            <span class="sap-stat-value">
                                {{ $aiMetrics['liveness_failure_rate'] !== null ? $aiMetrics['liveness_failure_rate'].'%' : '—' }}
                            </span>
                        </div>
                    </div>
                </div>
                <p class="text-muted small mb-0 mt-3">
                    Số liệu lấy từ log suy luận AI (chỉ đọc metadata, không lưu ảnh).
                </p>
            </div>
        </div>
    </div>
</div>

{{-- Bảng theo đơn vị --}}
<div class="sap-card mb-3">
    <div class="sap-card-header">
        <h2 class="sap-card-title mb-0">Tỷ lệ chuyên cần theo đơn vị</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Đơn vị</th>
                    <th>Mã</th>
                    <th class="text-center">Tổng</th>
                    <th class="text-center">Chuyên cần</th>
                    <th class="text-center">Đi muộn</th>
                    <th class="text-center">Vắng mặt</th>
                    <th class="text-center">Tỷ lệ</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($departments as $item)
                    <tr>
                        <td>{{ $item['name'] }}</td>
                        <td><code class="small">{{ $item['code'] }}</code></td>
                        <td class="text-center">{{ number_format($item['total']) }}</td>
                        <td class="text-center text-success">{{ number_format($item['present']) }}</td>
                        <td class="text-center text-warning">{{ number_format($item['late']) }}</td>
                        <td class="text-center text-danger">{{ number_format($item['absent']) }}</td>
                        <td class="text-center fw-semibold">{{ $item['attendance_rate'] }}%</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Không có dữ liệu theo đơn vị.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Bảng theo lớp --}}
<div class="sap-card mb-3">
    <div class="sap-card-header">
        <h2 class="sap-card-title mb-0">Tỷ lệ chuyên cần theo lớp</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Lớp</th>
                    <th>Mã</th>
                    <th class="text-center">Tổng</th>
                    <th class="text-center">Chuyên cần</th>
                    <th class="text-center">Đi muộn</th>
                    <th class="text-center">Vắng mặt</th>
                    <th class="text-center">Tỷ lệ</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($classes as $item)
                    <tr>
                        <td>{{ $item['name'] }}</td>
                        <td><code class="small">{{ $item['code'] }}</code></td>
                        <td class="text-center">{{ number_format($item['total']) }}</td>
                        <td class="text-center text-success">{{ number_format($item['present']) }}</td>
                        <td class="text-center text-warning">{{ number_format($item['late']) }}</td>
                        <td class="text-center text-danger">{{ number_format($item['absent']) }}</td>
                        <td class="text-center fw-semibold">{{ $item['attendance_rate'] }}%</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Không có dữ liệu theo lớp.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Bảng theo khóa học (khóa học của giảng viên — gom sinh viên nhiều lớp) --}}
<div class="sap-card mb-3">
    <div class="sap-card-header">
        <h2 class="sap-card-title mb-0">Tỷ lệ chuyên cần theo khóa học</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Khóa học</th>
                    <th>Mã</th>
                    <th>Giảng viên</th>
                    <th class="text-center">Tổng</th>
                    <th class="text-center">Chuyên cần</th>
                    <th class="text-center">Đi muộn</th>
                    <th class="text-center">Vắng mặt</th>
                    <th class="text-center">Tỷ lệ</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($courses as $item)
                    <tr>
                        <td>{{ $item['name'] }}</td>
                        <td><code class="small">{{ $item['code'] }}</code></td>
                        <td class="small text-muted">{{ $item['teacher'] ?? '—' }}</td>
                        <td class="text-center">{{ number_format($item['total']) }}</td>
                        <td class="text-center text-success">{{ number_format($item['present']) }}</td>
                        <td class="text-center text-warning">{{ number_format($item['late']) }}</td>
                        <td class="text-center text-danger">{{ number_format($item['absent']) }}</td>
                        <td class="text-center fw-semibold">{{ $item['attendance_rate'] }}%</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">Không có dữ liệu theo khóa học.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Bảng theo giảng viên (mỗi GV có thể dạy nhiều khóa học) --}}
<div class="sap-card mb-3">
    <div class="sap-card-header">
        <h2 class="sap-card-title mb-0">Tỷ lệ chuyên cần theo giảng viên</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Giảng viên</th>
                    <th>Mã</th>
                    <th class="text-center">Khóa học</th>
                    <th class="text-center">Tổng</th>
                    <th class="text-center">Chuyên cần</th>
                    <th class="text-center">Đi muộn</th>
                    <th class="text-center">Vắng mặt</th>
                    <th class="text-center">Tỷ lệ</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($teachers as $item)
                    <tr>
                        <td>{{ $item['name'] }}</td>
                        <td><code class="small">{{ $item['code'] }}</code></td>
                        <td class="text-center">{{ number_format($item['courses']) }}</td>
                        <td class="text-center">{{ number_format($item['total']) }}</td>
                        <td class="text-center text-success">{{ number_format($item['present']) }}</td>
                        <td class="text-center text-warning">{{ number_format($item['late']) }}</td>
                        <td class="text-center text-danger">{{ number_format($item['absent']) }}</td>
                        <td class="text-center fw-semibold">{{ $item['attendance_rate'] }}%</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">Không có dữ liệu theo giảng viên.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Bảng lớp gốc của sinh viên trong các khóa học --}}
<div class="sap-card mb-3">
    <div class="sap-card-header">
        <h2 class="sap-card-title mb-0">Lớp gốc của sinh viên trong khóa học</h2>
        <span class="text-muted small">Khóa học gom sinh viên từ nhiều lớp</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Lớp gốc</th>
                    <th>Mã</th>
                    <th class="text-center">Số sinh viên</th>
                    <th class="text-center">Tổng</th>
                    <th class="text-center">Chuyên cần</th>
                    <th class="text-center">Đi muộn</th>
                    <th class="text-center">Vắng mặt</th>
                    <th class="text-center">Tỷ lệ</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($sourceClasses as $item)
                    <tr>
                        <td>{{ $item['name'] }}</td>
                        <td><code class="small">{{ $item['code'] }}</code></td>
                        <td class="text-center">{{ number_format($item['students']) }}</td>
                        <td class="text-center">{{ number_format($item['total']) }}</td>
                        <td class="text-center text-success">{{ number_format($item['present']) }}</td>
                        <td class="text-center text-warning">{{ number_format($item['late']) }}</td>
                        <td class="text-center text-danger">{{ number_format($item['absent']) }}</td>
                        <td class="text-center fw-semibold">{{ $item['attendance_rate'] }}%</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">Không có dữ liệu lớp gốc.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Bảng theo thành viên --}}
<div class="sap-card">
    <div class="sap-card-header">
        <h2 class="sap-card-title mb-0">Xếp hạng chuyên cần</h2>
        <span class="badge text-bg-light border">Top {{ count($members) }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Thành viên</th>
                    <th>Mã</th>
                    <th>Đơn vị</th>
                    <th class="text-center">Tổng</th>
                    <th class="text-center">Chuyên cần</th>
                    <th class="text-center">Đi muộn</th>
                    <th class="text-center">Vắng mặt</th>
                    <th class="text-center">Tỷ lệ</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($members as $index => $item)
                    <tr>
                        <td class="text-muted small">{{ $index + 1 }}</td>
                        <td>{{ $item['name'] }}</td>
                        <td><code class="small">{{ $item['code'] }}</code></td>
                        <td class="small text-muted">{{ $item['department'] ?? '—' }}</td>
                        <td class="text-center">{{ number_format($item['total']) }}</td>
                        <td class="text-center text-success">{{ number_format($item['present']) }}</td>
                        <td class="text-center text-warning">{{ number_format($item['late']) }}</td>
                        <td class="text-center text-danger">{{ number_format($item['absent']) }}</td>
                        <td class="text-center fw-semibold">{{ $item['attendance_rate'] }}%</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="text-center text-muted py-4">Không có dữ liệu điểm danh.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@push('scripts')
    @php
        $trendLabels = $series['labels'];
        $statusLabels = $statusBreakdown['labels'];
        $statusValues = $statusBreakdown['data'];
        $methodLabels = $methodBreakdown['labels'];
        $methodValues = $methodBreakdown['data'];
    @endphp
    <script type="module">
        window.sapCharts?.initAttendanceChart(
            'sap-report-trend',
            @json($trendLabels),
            [
                { label: 'Chuyên cần', data: @json($series['present']), backgroundColor: '#16a34a' },
                { label: 'Đi muộn', data: @json($series['late']), backgroundColor: '#f59e0b' },
                { label: 'Vắng mặt', data: @json($series['absent']), backgroundColor: '#dc2626' },
            ]
        );

        window.sapCharts?.initDoughnutChart(
            'sap-report-status',
            @json($statusLabels),
            @json($statusValues)
        );

        window.sapCharts?.initDoughnutChart(
            'sap-report-method',
            @json($methodLabels),
            @json($methodValues)
        );
    </script>
@endpush
