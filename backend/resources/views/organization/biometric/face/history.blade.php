@extends('layouts.app')

@section('title', 'Lịch sử duyệt khuôn mặt')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">
                <i class="bi bi-clock-history me-1"></i>Lịch sử duyệt khuôn mặt
            </h1>
            <p class="text-muted small mb-0">Mọi lần hệ thống tự duyệt, giảng viên xác minh hoặc thu hồi khuôn mặt.</p>
        </div>

        <a class="btn btn-outline-secondary btn-sm" href="{{ route('organization.biometric.face.manage') }}">
            <i class="bi bi-arrow-left me-1"></i>Quay lại danh sách
        </a>
    </div>

    <div class="sap-card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Thời điểm</th>
                        <th>Sinh viên</th>
                        <th>Hành động</th>
                        <th>Kết quả</th>
                        <th>Chất lượng</th>
                        <th>Người thực hiện</th>
                        <th>Ghi chú</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($approvals as $approval)
                        <tr>
                            <td class="small text-muted" style="white-space: nowrap;">
                                {{ $approval->created_at?->format('d/m/Y H:i') }}
                            </td>
                            <td class="small fw-medium">{{ $approval->member?->full_name ?? '—' }}</td>
                            <td class="small">
                                <span class="badge text-bg-light border">
                                    {{ \App\Models\FaceApproval::actionLabel($approval->action) }}
                                </span>
                            </td>
                            <td>
                                <span class="badge {{ match ($approval->result) {
                                    'approved' => 'text-bg-success',
                                    'rejected' => 'text-bg-danger',
                                    'revoked' => 'text-bg-secondary',
                                    default => 'text-bg-light border',
                                } }}">
                                    {{ \App\Models\FaceApproval::resultLabel($approval->result) }}
                                </span>
                            </td>
                            <td class="small">
                                {{ $approval->quality_score !== null ? number_format((float) $approval->quality_score, 2) : '—' }}
                            </td>
                            <td class="small text-muted">
                                @if ($approval->actor_type === 'system')
                                    <i class="bi bi-cpu me-1"></i>Hệ thống
                                @else
                                    {{ $approval->actor_id ?? '—' }}
                                @endif
                            </td>
                            <td class="small text-muted">
                                {{ $approval->reason ?? ($approval->metadata_json['note'] ?? '—') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                <i class="bi bi-inbox me-1"></i>Chưa có lịch sử duyệt khuôn mặt.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($approvals instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $approvals->hasPages())
            <div class="sap-card-body border-top">
                @if ($approvals instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                    {{ $approvals->links() }}
                @endif
            </div>
        @endif
    </div>
@endsection
