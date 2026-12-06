@extends('layouts.app')

@section('title', 'Xét duyệt yêu cầu điều chỉnh')

@section('content')
    <div class="mb-4">
        <a href="{{ route('organization.adjustments.index') }}" class="small text-decoration-none">
            <i class="bi bi-arrow-left me-1"></i>Quay lại danh sách
        </a>
        <h1 class="h4 mt-2 mb-1 fw-semibold">Yêu cầu điều chỉnh #{{ $request->id }}</h1>
        <p class="text-muted small mb-0">
            {{ $request->member?->full_name }} · {{ $request->created_at?->format('d/m/Y H:i') }}
        </p>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <div class="sap-card mb-3">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Chi tiết</h2>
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
                        <dt class="col-sm-4 text-muted">Thành viên</dt>
                        <dd class="col-sm-8">
                            {{ $request->member?->full_name }}
                            <small class="text-muted">({{ $request->member?->member_code }})</small>
                        </dd>

                        <dt class="col-sm-4 text-muted">Lớp</dt>
                        <dd class="col-sm-8">{{ $request->member?->classes?->first()?->name ?? '—' }}</dd>

                        <dt class="col-sm-4 text-muted">Phiên</dt>
                        <dd class="col-sm-8">{{ $request->record?->session?->title ?? '—' }}</dd>

                        <dt class="col-sm-4 text-muted">Ngày</dt>
                        <dd class="col-sm-8">{{ $request->record?->session?->session_date?->format('d/m/Y') ?? '—' }}</dd>

                        <dt class="col-sm-4 text-muted">Phương thức điểm danh</dt>
                        <dd class="col-sm-8">
                            @php
                                $method = match ($request->record?->method) {
                                    'qr' => 'QR',
                                    'face' => 'Khuôn mặt',
                                    'gps' => 'GPS',
                                    'manual' => 'Thủ công',
                                    default => '—',
                                };
                            @endphp
                            {{ $method }}
                        </dd>

                        <dt class="col-sm-4 text-muted">Trạng thái hiện tại</dt>
                        <dd class="col-sm-8">
                            {{ \App\Models\AdjustmentRequest::attendanceStatusLabel($request->current_status) }}
                        </dd>

                        <dt class="col-sm-4 text-muted">Trạng thái đề xuất</dt>
                        <dd class="col-sm-8 fw-semibold">
                            {{ \App\Models\AdjustmentRequest::attendanceStatusLabel($request->requested_status) }}
                        </dd>

                        @if ($request->wasAdjusted())
                            <dt class="col-sm-4 text-muted">Giáo viên đã điều chỉnh</dt>
                            <dd class="col-sm-8">
                                <span class="badge text-bg-warning me-1">
                                    <i class="bi bi-pencil-square me-1"></i>Đã điều chỉnh
                                </span>
                                <strong>{{ \App\Models\AdjustmentRequest::attendanceStatusLabel($request->final_status) }}</strong>
                            </dd>
                        @endif

                        <dt class="col-sm-4 text-muted">Lý do</dt>
                        <dd class="col-sm-8">{!! nl2br(e($request->reason)) !!}</dd>
                    </dl>
                </div>
            </div>

            @if ($request->isPending())
                <div class="sap-card">
                    <div class="sap-card-header">
                        <h2 class="sap-card-title mb-0">Xét duyệt</h2>
                    </div>
                    <div class="sap-card-body">
                        <form method="POST" action="{{ route('organization.adjustments.approve', $request) }}" class="mb-3">
                            @csrf
                            <div class="mb-3">
                                <span class="form-label small fw-medium d-block">Hành động</span>

                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="approve_mode" id="mode_approve"
                                           value="approve" @checked(old('approve_mode', 'approve') === 'approve')>
                                    <label class="form-check-label small" for="mode_approve">
                                        Duyệt đúng đề xuất
                                        <span class="text-muted">
                                            ({{ \App\Models\AdjustmentRequest::attendanceStatusLabel($request->requested_status) }})
                                        </span>
                                    </label>
                                </div>

                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="approve_mode" id="mode_adjust"
                                           value="adjust" @checked(old('approve_mode') === 'adjust')>
                                    <label class="form-check-label small" for="mode_adjust">
                                        Điều chỉnh sang trạng thái khác
                                    </label>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="final_status" class="form-label small fw-medium">
                                    Trạng thái áp dụng thực tế
                                </label>
                                <select name="final_status" id="final_status"
                                        class="form-select form-select-sm @error('final_status') is-invalid @enderror">
                                    @foreach ($allowedStatuses ?? ['present', 'late', 'absent', 'excused'] as $status)
                                        <option value="{{ $status }}"
                                            @selected(old('final_status', $request->requested_status) === $status)>
                                            {{ \App\Models\AdjustmentRequest::attendanceStatusLabel($status) }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('final_status')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <small class="text-muted">
                                    Nếu chọn "Duyệt đúng đề xuất", trạng thái gởi đi sẽ là trạng thái học sinh đề xuất.
                                </small>
                            </div>

                            <div class="mb-3">
                                <label for="approve_note" class="form-label small fw-medium">Ghi chú (không bắt buộc)</label>
                                <textarea name="review_note" id="approve_note" rows="2"
                                          class="form-control @error('review_note') is-invalid @enderror"
                                          placeholder="Ghi chú kèm theo khi duyệt...">{{ old('review_note') }}</textarea>
                                @error('review_note')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <button type="submit" class="btn btn-success">
                                <i class="bi bi-check-lg me-1"></i>Duyệt & cập nhật kết quả
                            </button>
                        </form>

                        <hr>

                        <form method="POST" action="{{ route('organization.adjustments.reject', $request) }}">
                            @csrf
                            <div class="mb-3">
                                <label for="reject_note" class="form-label small fw-medium">Lý do từ chối (bắt buộc)</label>
                                <textarea name="review_note" id="reject_note" rows="2"
                                          class="form-control @error('review_note') is-invalid @enderror"
                                          placeholder="Nêu rõ lý do từ chối để thành viên hiểu...">{{ old('reject_note') }}</textarea>
                                @error('review_note')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <button type="submit" class="btn btn-outline-danger">
                                <i class="bi bi-x-lg me-1"></i>Từ chối
                            </button>
                        </form>
                    </div>
                </div>
            @else
                <div class="sap-card">
                    <div class="sap-card-header">
                        <h2 class="sap-card-title mb-0">Kết quả xét duyệt</h2>
                    </div>
                    <div class="sap-card-body">
                        <dl class="row mb-0 small">
                            <dt class="col-sm-4 text-muted">Người xét duyệt</dt>
                            <dd class="col-sm-8">{{ $request->reviewer?->name ?? '—' }}</dd>

                            <dt class="col-sm-4 text-muted">Thời điểm</dt>
                            <dd class="col-sm-8">{{ $request->reviewed_at?->format('d/m/Y H:i') ?? '—' }}</dd>

                            <dt class="col-sm-4 text-muted">Ghi chú</dt>
                            <dd class="col-sm-8">{{ $request->review_note ?? '—' }}</dd>
                        </dl>
                    </div>
                </div>
            @endif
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
