@extends('layouts.app')

@section('title', 'Chi tiết yêu cầu điều chỉnh')

@section('content')
    <div class="mb-4">
        <a href="{{ route('member.adjustments.index') }}" class="small text-decoration-none">
            <i class="bi bi-arrow-left me-1"></i>Quay lại danh sách
        </a>
        <h1 class="h4 mt-2 mb-1 fw-semibold">Yêu cầu điều chỉnh #{{ $request->id }}</h1>
        <p class="text-muted small mb-0">Gửi lúc {{ $request->created_at?->format('d/m/Y H:i') }}</p>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <div class="sap-card mb-3">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Nội dung yêu cầu</h2>
                    @php
                        $badge = match ($request->status) {
                            'approved' => 'text-bg-success',
                            'rejected' => 'text-bg-danger',
                            'cancelled' => 'text-bg-secondary',
                            default => 'text-bg-warning',
                        };
                    @endphp
                    <span class="badge {{ $badge }}">{{ \App\Models\AdjustmentRequest::statusLabel($request->status) }}</span>
                </div>
                <div class="sap-card-body">
                    <dl class="row mb-0 small">
                        <dt class="col-sm-4 text-muted">Phiên điểm danh</dt>
                        <dd class="col-sm-8">{{ $request->record?->session?->title ?? '—' }}</dd>

                        <dt class="col-sm-4 text-muted">Ngày</dt>
                        <dd class="col-sm-8">{{ $request->record?->session?->session_date?->format('d/m/Y') ?? '—' }}</dd>

                        <dt class="col-sm-4 text-muted">Trạng thái hiện tại</dt>
                        <dd class="col-sm-8">
                            {{ \App\Models\AdjustmentRequest::attendanceStatusLabel($request->current_status) }}
                        </dd>

                        <dt class="col-sm-4 text-muted">Trạng thái đề xuất</dt>
                        <dd class="col-sm-8 fw-semibold">
                            {{ \App\Models\AdjustmentRequest::attendanceStatusLabel($request->requested_status) }}
                        </dd>

                        <dt class="col-sm-4 text-muted">Lý do</dt>
                        <dd class="col-sm-8">{!! nl2br(e($request->reason)) !!}</dd>

                        @if ($request->review_note)
                            <dt class="col-sm-4 text-muted">Ý kiến xét duyệt</dt>
                            <dd class="col-sm-8">{!! nl2br(e($request->review_note)) !!}</dd>
                        @endif

                        @if ($request->reviewer)
                            <dt class="col-sm-4 text-muted">Người xét duyệt</dt>
                            <dd class="col-sm-8">
                                {{ $request->reviewer->name }}
                                @if ($request->reviewed_at)
                                    <small class="text-muted">· {{ $request->reviewed_at->format('d/m/Y H:i') }}</small>
                                @endif
                            </dd>
                        @endif
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Bằng chứng</h2>
                    <span class="badge text-bg-light border">{{ $request->attachments->count() }}</span>
                </div>
                <div class="sap-card-body">
                    @forelse ($request->attachments as $attachment)
                        <div class="d-flex align-items-center gap-2 py-2 border-bottom">
                            <i class="bi bi-paperclip"></i>
                            <div class="flex-grow-1">
                                <div class="small text-truncate">{{ $attachment->original_name ?? basename($attachment->path) }}</div>
                                <div class="small text-muted">
                                    {{ $attachment->mime_type }}
                                    @if ($attachment->size_bytes)
                                        · {{ number_format($attachment->size_bytes / 1024, 1) }} KB
                                    @endif
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="text-muted small mb-0">Không có bằng chứng đính kèm.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection
