@extends('layouts.app')

@section('title', 'Yêu cầu điều chỉnh')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Yêu cầu điều chỉnh</h1>
            <p class="text-muted small mb-0">
                Gửi yêu cầu kèm lý do và bằng chứng khi kết quả điểm danh chưa chính xác.
            </p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-5">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Gửi yêu cầu mới</h2>
                </div>
                <div class="sap-card-body">
                    <form method="POST" action="{{ route('member.adjustments.store') }}" enctype="multipart/form-data">
                        @csrf

                        <div class="mb-3">
                            <label for="record_id" class="form-label small fw-medium">Kết quả điểm danh</label>
                            <select name="record_id" id="record_id" class="form-select @error('record_id') is-invalid @enderror">
                                <option value="">— Chọn kết quả —</option>
                                @foreach ($adjustableRecords as $record)
                                    <option value="{{ $record->id }}" @selected((int) old('record_id') === (int) $record->id)>
                                        {{ $record->session?->session_date?->format('d/m/Y') ?? '—' }} —
                                        {{ $record->session?->title ?? 'Phiên' }} —
                                        {{ \App\Models\AdjustmentRequest::attendanceStatusLabel($record->status) }}
                                    </option>
                                @endforeach
                            </select>
                            @error('record_id')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            @if ($adjustableRecords->isEmpty())
                                <div class="form-text">Hiện không có kết quả nào để điều chỉnh.</div>
                            @endif
                        </div>

                        @if (($closedSessions ?? collect())->isNotEmpty())
                            <div class="mb-3">
                                <label for="session_id" class="form-label small fw-medium">
                                    Hoặc chọn buổi học đã đóng mà bạn chưa có bản ghi
                                </label>
                                <select name="session_id" id="session_id" class="form-select @error('session_id') is-invalid @enderror">
                                    <option value="">— Chọn buổi học —</option>
                                    @foreach ($closedSessions as $session)
                                        <option value="{{ $session->id }}" @selected((int) old('session_id') === (int) $session->id)>
                                            {{ $session->session_date?->format('d/m/Y') ?? '—' }} — {{ $session->title }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('session_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <div class="form-text">
                                    Hệ thống sẽ ghi nhận vắng mặt và gửi yêu cầu điều chỉnh tới giáo viên phụ trách.
                                </div>
                            </div>
                        @endif

                        <div class="mb-3">
                            <label for="requested_status" class="form-label small fw-medium">Trạng thái đề xuất</label>
                            <select name="requested_status" id="requested_status" class="form-select @error('requested_status') is-invalid @enderror" required>
                                <option value="">— Chọn trạng thái —</option>
                                @foreach ($statuses as $status)
                                    <option value="{{ $status }}" @selected(old('requested_status') === $status)>
                                        {{ \App\Models\AdjustmentRequest::attendanceStatusLabel($status) }}
                                    </option>
                                @endforeach
                            </select>
                            @error('requested_status')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label for="reason" class="form-label small fw-medium">Lý do</label>
                            <textarea name="reason" id="reason" rows="4"
                                      class="form-control @error('reason') is-invalid @enderror"
                                      placeholder="Mô tả rõ lý do điều chỉnh (ít nhất 10 ký tự)..."
                                      required>{{ old('reason') }}</textarea>
                            @error('reason')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label for="attachments" class="form-label small fw-medium">Bằng chứng (tối đa 5 tệp)</label>
                            <input type="file" name="attachments[]" id="attachments" multiple
                                   class="form-control @error('attachments') is-invalid @enderror"
                                   accept=".jpg,.jpeg,.png,.pdf,.webp">
                            @error('attachments')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            @error('attachments.*')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                            <div class="form-text">JPG, PNG, WEBP hoặc PDF — tối đa {{ config('attendance.adjustment.max_upload_kb', 5120) }} KB mỗi tệp.</div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100"
                                @disabled($adjustableRecords->isEmpty() && ($closedSessions ?? collect())->isEmpty())>
                            <i class="bi bi-send me-1"></i>Gửi yêu cầu
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-7">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Yêu cầu của bạn</h2>
                    <span class="badge text-bg-light border">{{ $requests->total() }} yêu cầu</span>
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

                @if ($requests->hasPages())
                    <div class="sap-card-body border-top">
                        {{ $requests->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
