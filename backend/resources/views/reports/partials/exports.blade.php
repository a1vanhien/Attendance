{{--
    Tab "Xuất Excel" — tạo báo cáo Excel theo bộ lọc & danh sách lần xuất.
--}}
<div class="row g-3">
    <div class="col-12 col-xl-5">
        <div class="sap-card">
            <div class="sap-card-header">
                <h2 class="sap-card-title mb-0">Tạo báo cáo mới</h2>
            </div>
            <div class="sap-card-body">
                <form method="POST" action="{{ route('reports.exports.store') }}">
                    @csrf

                    <div class="mb-3">
                        <label class="form-label small mb-1">Loại báo cáo</label>
                        <select name="report_type" class="form-select form-select-sm">
                            <option value="attendance">Báo cáo điểm danh (chi tiết + tổng hợp)</option>
                        </select>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small mb-1">Từ ngày</label>
                            <input type="date" name="from" value="{{ request('from') }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">Đến ngày</label>
                            <input type="date" name="to" value="{{ request('to') }}" class="form-control form-control-sm">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small mb-1">Lọc theo trạng thái</label>
                        <select name="status" class="form-select form-select-sm">
                            <option value="">Tất cả</option>
                            @foreach (\App\Support\ReportFilter::STATUSES as $status)
                                <option value="{{ $status }}" @selected(request('status') === $status)>
                                    {{ \App\Models\AttendanceRecord::statusLabel($status) }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small mb-1">Lọc theo phương thức</label>
                        <select name="method" class="form-select form-select-sm">
                            <option value="">Tất cả</option>
                            @foreach (\App\Support\ReportFilter::METHODS as $method)
                                <option value="{{ $method }}" @selected(request('method') === $method)>
                                    {{ \App\Models\AttendanceMethod::methodLabel($method) }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <button class="btn btn-primary btn-sm w-100" type="submit">
                        <i class="bi bi-file-earmark-excel me-1"></i>Tạo báo cáo
                    </button>

                    <p class="text-muted small mb-0 mt-3">
                        Báo cáo được tạo nền bằng queue worker. Bạn sẽ nhận thông báo
                        trong ứng dụng và email khi file sẵn sàng để tải xuống.
                    </p>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-7">
        <div class="sap-card">
            <div class="sap-card-header">
                <h2 class="sap-card-title mb-0">Lịch sử xuất</h2>
                <span class="badge text-bg-light border">{{ $jobs->count() }} lần</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Loại báo cáo</th>
                            <th>Trạng thái</th>
                            <th>Thời điểm</th>
                            <th class="text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($jobs as $job)
                            @php
                                $tone = match ($job->status) {
                                    'completed' => 'text-bg-success',
                                    'failed' => 'text-bg-danger',
                                    'processing' => 'text-bg-info',
                                    default => 'text-bg-secondary',
                                };
                            @endphp
                            <tr>
                                <td>
                                    {{ \App\Models\ExportJob::reportTypeLabel($job->report_type) }}
                                    @if ($job->error_message)
                                        <div class="small text-danger">{{ $job->error_message }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $tone }}">{{ $job->statusLabel($job->status) }}</span>
                                </td>
                                <td class="small text-muted">{{ $job->created_at?->format('d/m/Y H:i') }}</td>
                                <td class="text-end">
                                    <x-action-menu id="export-{{ $job->id }}">
                                        @if ($job->isReady())
                                            <a class="dropdown-item"
                                               href="{{ route('reports.exports.download', $job) }}">
                                                <i class="bi bi-download me-2"></i>Tải xuống
                                            </a>
                                        @endif

                                        @if ($job->isReady())
                                            <hr class="dropdown-divider">
                                        @endif

                                        <form method="POST" action="{{ route('reports.exports.destroy', $job) }}"
                                              onsubmit="return confirm('Xoá lần xuất này?');">
                                            @csrf
                                            @method('DELETE')
                                            <button class="dropdown-item text-danger" type="submit">
                                                <i class="bi bi-trash me-2"></i>Xoá lần xuất
                                            </button>
                                        </form>
                                    </x-action-menu>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">
                                    Chưa có lần xuất báo cáo nào.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
