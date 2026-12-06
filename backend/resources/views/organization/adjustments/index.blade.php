@extends('layouts.app')

@section('title', 'Duyệt yêu cầu điều chỉnh')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Yêu cầu điều chỉnh</h1>
            <p class="text-muted small mb-0">Xét duyệt các yêu cầu sửa kết quả điểm danh của thành viên.</p>
        </div>
    </div>

    <div class="row g-3 mb-3">
        @php
            $cards = [
                ['Đang chờ', $counts['pending'], 'bi-hourglass-split', 'is-amber'],
                ['Đã duyệt', $counts['approved'], 'bi-check-circle', 'is-green'],
                ['Đã từ chối', $counts['rejected'], 'bi-x-circle', 'is-red'],
                ['Đã huỷ', $counts['cancelled'], 'bi-slash-circle', 'is-slate'],
            ];
        @endphp

        @foreach ($cards as [$label, $value, $icon, $tone])
            <div class="col-6 col-md-3">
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
            <h2 class="sap-card-title mb-0">Danh sách yêu cầu</h2>

            <form method="GET" class="d-flex">
                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">Tất cả trạng thái</option>
                    @foreach (['pending' => 'Đang chờ duyệt', 'approved' => 'Đã duyệt', 'rejected' => 'Đã từ chối', 'cancelled' => 'Đã huỷ'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Thành viên</th>
                        <th>Lớp</th>
                        <th>Phiên</th>
                        <th>Hiện tại → Đề xuất</th>
                        <th>Lý do</th>
                        <th>Trạng thái</th>
                        <th>Ngày gửi</th>
                        <th class="text-end"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($requests as $request)
                        @php
                            $badge = match ($request->status) {
                                'approved' => 'text-bg-success',
                                'rejected' => 'text-bg-danger',
                                'cancelled' => 'text-bg-secondary',
                                default => 'text-bg-warning',
                            };
                        @endphp
                        <tr>
                            <td>
                                <span class="fw-medium">{{ $request->member?->full_name ?? '—' }}</span><br>
                                <small class="text-muted">{{ $request->member?->member_code }}</small>
                            </td>
                            <td class="small">
                                {{ $request->member?->classes?->first()?->name ?? '—' }}
                                @if (! $isUnrestricted)
                                    <br><small class="text-muted"><i class="bi bi-eye me-1"></i>Lớp của tôi</small>
                                @endif
                            </td>
                            <td class="small">
                                {{ $request->record?->session?->title ?? '—' }}<br>
                                <small class="text-muted">{{ $request->record?->session?->session_date?->format('d/m/Y') }}</small>
                            </td>
                            <td class="small">
                                <span class="text-muted">{{ \App\Models\AdjustmentRequest::attendanceStatusLabel($request->current_status) }}</span>
                                <i class="bi bi-arrow-right mx-1"></i>
                                <span class="fw-semibold">{{ \App\Models\AdjustmentRequest::attendanceStatusLabel($request->requested_status) }}</span>
                                @if ($request->wasAdjusted())
                                    <br><span class="badge text-bg-warning mt-1">
                                        <i class="bi bi-pencil-square me-1"></i>Đã điều chỉnh: {{ \App\Models\AdjustmentRequest::attendanceStatusLabel($request->final_status) }}
                                    </span>
                                @endif
                            </td>
                            <td class="small text-muted">{{ Str::limit($request->reason, 70) }}</td>
                            <td><span class="badge {{ $badge }}">{{ \App\Models\AdjustmentRequest::statusLabel($request->status) }}</span></td>
                            <td class="small text-muted">{{ $request->created_at?->format('d/m/Y H:i') }}</td>
                            <td class="text-end">
                                <a href="{{ route('organization.adjustments.show', $request) }}"
                                   class="btn btn-sm btn-link p-0">Xử lý</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-0 border-0">
                                <x-empty-state :message="'Chưa có yêu cầu điều chỉnh nào.'" icon="bi-chat-square-text" :colspan="8" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($requests instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $requests->hasPages())
            <div class="sap-card-body border-top">
                @if ($requests instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                    {{ $requests->links() }}
                @endif
            </div>
        @endif
    </div>
@endsection
