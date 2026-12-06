@extends('layouts.app')

@section('title', 'Kết quả điểm danh')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">
                Kết quả điểm danh
                <span class="badge text-bg-light border ms-1">{{ $session->session_code }}</span>
            </h1>
            <p class="text-muted small mb-0">
                <a href="{{ route('organization.attendance.sessions.show', $session) }}" class="text-decoration-none">
                    <i class="bi bi-arrow-left me-1"></i>Quay lại phiên
                </a>
                · {{ $session->title }}
            </p>
        </div>
    </div>

    <div class="row g-3 mb-3">
        @php
            $cards = [
                ['Tổng', $statistics['total'], 'bi-people', 'is-blue'],
                ['Đúng giờ', $statistics['present'], 'bi-check-circle', 'is-green'],
                ['Đi muộn', $statistics['late'], 'bi-clock', 'is-amber'],
                ['Vắng không phép', $statistics['absent'], 'bi-x-circle', 'is-red'],
                ['Vắng có phép', $statistics['excused'], 'bi-calendar-check', 'is-slate'],
                ['Chưa điểm danh', $statistics['pending'], 'bi-hourglass-split', 'is-slate'],
            ];
        @endphp

        @foreach ($cards as [$label, $value, $icon, $tone])
            <div class="col-6 col-md-4 col-xl">
                <div class="sap-card h-100">
                    <div class="sap-card-body d-flex align-items-center gap-2">
                        <span class="sap-stat-icon {{ $tone }}"><i class="bi {{ $icon }}"></i></span>
                        <div class="sap-stat">
                            <span class="sap-stat-label">{{ $label }}</span>
                            <span class="sap-stat-value">{{ number_format((int) $value) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="sap-card">
        <div class="sap-card-header">
            <div class="d-flex align-items-center gap-2">
                <h2 class="sap-card-title mb-0">Danh sách</h2>
            </div>

            {{-- Thanh tìm kiếm + bộ lọc → đã hợp nhất vào overlay "Tìm kiếm nhanh".
                 Form VẪN giữ trong DOM để JS đọc được bộ lọc của trang này. --}}
            <form method="GET" class="row g-2 flex-grow-1 sap-list-filter" style="max-width: 620px;" data-list-filter>
                <div class="col-md-6">
                    <input type="search" name="search" value="{{ request('search') }}"
                           class="form-control form-control-sm" placeholder="Tìm theo tên thành viên...">
                </div>
                <div class="col-md-4">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Tất cả trạng thái</option>
                        @foreach (['present' => 'Đúng giờ', 'late' => 'Đi muộn', 'absent' => 'Vắng không phép', 'excused' => 'Vắng có phép', 'pending' => 'Chưa điểm danh'] as $value => $label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <button class="btn btn-sm btn-primary w-100" type="submit">Lọc</button>
                </div>
            </form>
        </div>

        <div class="table-responsive" data-live-search>
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Mã</th>
                        <th>Thành viên</th>
                        <th>Trạng thái</th>
                        <th>Phương thức</th>
                        <th>Nguồn</th>
                        <th>Thời điểm</th>
                        <th>Ghi chú</th>
                    </tr>
                </thead>
                <tbody id="sap-records-table">
                    @forelse ($records as $record)
                        @php
                            $tone = match ($record->status) {
                                'present' => 'text-bg-success',
                                'late' => 'text-bg-warning',
                                'absent' => 'text-bg-danger',
                                'excused' => 'text-bg-info',
                                default => 'text-bg-secondary',
                            };
                            $label = \App\Models\AttendanceRecord::statusLabel($record->status);
                        @endphp
                        <tr data-record-id="{{ $record->id }}">
                            <td><code class="small">{{ $record->member?->member_code ?? '—' }}</code></td>
                            <td class="fw-medium">{{ $record->member?->full_name ?? '—' }}</td>
                            <td><span class="badge {{ $tone }}">{{ $label }}</span></td>
                            <td class="small text-muted">{{ $record->method ?? '—' }}</td>
                            <td class="small text-muted">{{ $record->source }}</td>
                            <td class="small text-muted">{{ $record->checked_in_at?->format('d/m/Y H:i:s') ?? '—' }}</td>
                            <td class="small text-muted">{{ $record->note ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr id="sap-records-empty">
                            <td colspan="7" class="p-0 border-0">
                                <x-empty-state :message="'Chưa có kết quả điểm danh.'" icon="bi-clipboard-data" :colspan="7" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($records instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $records->hasPages())
            <div class="sap-card-body border-top">
                @if ($records instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                    {{ $records->links() }}
                @endif
            </div>
        @endif
    </div>
@endsection

@push('scripts')
    <script type="module">
        window.sapRealtimeTable?.({
            tableId: 'sap-records-table',
            emptyRowId: 'sap-records-empty',
            sessionId: @json((int) $session->id),
        });

        window.sapRealtime?.({
            sessionId: @json((int) $session->id),
            organizationId: @json((int) $organization->id),
            pollUrl: @json(route('organization.attendance.records.recent', $session)),
        });
    </script>
@endpush
