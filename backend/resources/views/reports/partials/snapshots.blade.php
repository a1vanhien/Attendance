{{--
    Tab "Ảnh chụp" — lưu & đối chiếu ảnh chụp số liệu báo cáo.
--}}
<div class="row g-3">
    <div class="col-12 col-xl-4">
        <div class="sap-card">
            <div class="sap-card-header">
                <h2 class="sap-card-title mb-0">Tạo ảnh chụp mới</h2>
            </div>
            <div class="sap-card-body">
                <form method="POST" action="{{ route('reports.snapshots.store') }}">
                    @csrf

                    <div class="mb-3">
                        <label class="form-label small mb-1">Loại báo cáo</label>
                        <select name="report_type" class="form-select form-select-sm">
                            <option value="attendance">Báo cáo điểm danh</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small mb-1">Tên (không bắt buộc)</label>
                        <input type="text" name="name" class="form-control form-control-sm"
                               placeholder="Ví dụ: Tổng kết học kỳ 1">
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
                        <i class="bi bi-camera me-1"></i>Lưu ảnh chụp
                    </button>

                    <p class="text-muted small mb-0 mt-3">
                        Ảnh chụp giữ nguyên số liệu tại thời điểm tạo, không tự cập nhật
                        khi dữ liệu điểm danh thay đổi.
                    </p>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-8">
        <div class="sap-card">
            <div class="sap-card-header">
                <h2 class="sap-card-title mb-0">Danh sách ảnh chụp</h2>
                <span class="badge text-bg-light border">{{ $snapshots->count() }} bản</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Tên</th>
                            <th>Loại</th>
                            <th>Thời điểm tạo</th>
                            <th class="text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($snapshots as $snapshot)
                            <tr>
                                <td>
                                    <a href="{{ route('reports.snapshots.show', $snapshot) }}" class="text-decoration-none">
                                        {{ $snapshot->name }}
                                    </a>
                                    @if ($snapshot->is($latest))
                                        <span class="badge text-bg-success ms-1">Mới nhất</span>
                                    @endif
                                </td>
                                <td class="small">{{ \App\Models\ReportSnapshot::reportTypeLabel($snapshot->report_type) }}</td>
                                <td class="small text-muted">{{ $snapshot->generated_at?->format('d/m/Y H:i') }}</td>
                                <td class="text-end">
                                    <x-action-menu id="snapshot-{{ $snapshot->id }}">
                                        <a class="dropdown-item"
                                           href="{{ route('reports.snapshots.show', $snapshot) }}">
                                            <i class="bi bi-eye me-2"></i>Xem
                                        </a>
                                        <a class="dropdown-item"
                                           href="{{ route('reports.snapshots.download', $snapshot) }}">
                                            <i class="bi bi-download me-2"></i>Tải JSON
                                        </a>

                                        <hr class="dropdown-divider">

                                        <form method="POST" action="{{ route('reports.snapshots.destroy', $snapshot) }}"
                                              onsubmit="return confirm('Xoá ảnh chụp này?');">
                                            @csrf
                                            @method('DELETE')
                                            <button class="dropdown-item text-danger" type="submit">
                                                <i class="bi bi-trash me-2"></i>Xoá ảnh chụp
                                            </button>
                                        </form>
                                    </x-action-menu>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">
                                    Chưa có ảnh chụp báo cáo nào.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
