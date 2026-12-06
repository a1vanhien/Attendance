@extends('layouts.app')

@section('title', 'Yêu cầu điều chỉnh')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Yêu cầu điều chỉnh</h1>
            <p class="text-muted small mb-0">
                Danh sách các yêu cầu điều chỉnh kết quả điểm danh của bạn.
            </p>
        </div>
    </div>

    <div class="sap-card">
        <div class="sap-card-header">
            <h2 class="sap-card-title mb-0">Yêu cầu của bạn</h2>
            <span class="badge text-bg-light border">{{ $requests instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator ? $requests->total() : $requests->count() }} yêu cầu</span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Ngày gửi</th>
                        <th>Phiên</th>
                        <th>Đề xuất</th>
                        <th>Lý do</th>
                        <th>Trạng thái</th>
                        <th></th>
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
                            <td class="small text-muted">{{ $request->created_at?->format('d/m/Y H:i') }}</td>
                            <td class="small">{{ $request->record?->session?->title ?? '—' }}</td>
                            <td class="small">
                                {{ \App\Models\AdjustmentRequest::attendanceStatusLabel($request->requested_status) }}
                                @if ($request->current_status)
                                    <small class="text-muted d-block">
                                        từ {{ \App\Models\AdjustmentRequest::attendanceStatusLabel($request->current_status) }}
                                    </small>
                                @endif
                            </td>
                            <td class="small text-muted">{{ Str::limit($request->reason, 60) }}</td>
                            <td>
                                <span class="badge {{ $badge }}">
                                    {{ \App\Models\AdjustmentRequest::statusLabel($request->status) }}
                                </span>
                            </td>
                            <td class="text-end">
                                <a href="{{ route('member.adjustments.show', $request) }}"
                                   class="btn btn-sm btn-link p-0">Chi tiết</a>
                                @if ($request->isPending())
                                    <form method="POST" action="{{ route('member.adjustments.cancel', $request) }}"
                                          class="d-inline"
                                          onsubmit="return confirm('Huỷ yêu cầu điều chỉnh này?');">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-link text-danger p-0">Huỷ</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">Bạn chưa gửi yêu cầu điều chỉnh nào.</td>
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
