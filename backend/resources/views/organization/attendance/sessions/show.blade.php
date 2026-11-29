@extends('layouts.app')

@section('title', 'Chi tiết phiên điểm danh')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">
                {{ $session->title }}
                <span class="badge text-bg-light border ms-1">{{ $session->session_code }}</span>
            </h1>
            <p class="text-muted small mb-0">
                <a href="{{ route('organization.attendance.sessions.index') }}" class="text-decoration-none">
                    <i class="bi bi-arrow-left me-1"></i>Quay lại danh sách
                </a>
                · {{ $session->class?->name ?? 'Không gắn lớp' }}
                · {{ $session->session_date?->format('d/m/Y') }}
            </p>
        </div>

        <div class="btn-group btn-group-sm">
            @can('attendance.sessions.update')
                @if ($session->status === 'scheduled')
                    <form method="POST" action="{{ route('organization.attendance.sessions.open', $session) }}">
                        @csrf
                        <button class="btn btn-success" type="submit">
                            <i class="bi bi-play-circle me-1"></i>Mở phiên
                        </button>
                    </form>
                @endif
            @endcan

            @can('attendance.sessions.close')
                @if ($session->status === 'open')
                    <form method="POST" action="{{ route('organization.attendance.sessions.close', $session) }}"
                          onsubmit="return confirm('Đóng phiên sẽ đánh dấu vắng mặt các thành viên chưa điểm danh. Tiếp tục?');">
                        @csrf
                        <button class="btn btn-warning" type="submit">
                            <i class="bi bi-lock me-1"></i>Đóng phiên
                        </button>
                    </form>
                @endif
            @endcan

            @can('attendance.sessions.cancel')
                @if (in_array($session->status, ['scheduled', 'open'], true))
                    <form method="POST" action="{{ route('organization.attendance.sessions.cancel', $session) }}"
                          onsubmit="return confirm('Huỷ phiên điểm danh này?');">
                        @csrf
                        <button class="btn btn-outline-danger" type="submit">
                            <i class="bi bi-x-circle me-1"></i>Huỷ
                        </button>
                    </form>
                @endif
            @endcan

            @can('attendance.qr.issue')
                @if ($session->status === 'open')
                    <a href="{{ route('organization.attendance.live.index', $session) }}" class="btn btn-primary">
                        <i class="bi bi-qr-code me-1"></i>Màn hình QR
                    </a>
                @endif
            @endcan
        </div>
    </div>

    <div class="row g-3 mb-3">
        @php
            $cards = [
                ['Tổng thành viên', $statistics['total'], 'bi-people', 'is-blue'],
                ['Chuyên cần', $statistics['present'], 'bi-check-circle', 'is-green'],
                ['Đi muộn', $statistics['late'], 'bi-clock', 'is-amber'],
                ['Vắng mặt', $statistics['absent'], 'bi-x-circle', 'is-red'],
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

    <div class="sap-card mb-3">
        <div class="sap-card-header">
            <h2 class="sap-card-title">
                <i class="bi bi-map me-1"></i>Vị trí điểm danh của phiên
            </h2>
        </div>

        <div class="sap-card-body">
            @php
                $showMapFences = $session->gps_latitude !== null
                    ? [[
                        'name' => $session->title,
                        'latitude' => (float) $session->gps_latitude,
                        'longitude' => (float) $session->gps_longitude,
                        'radius_m' => (int) $session->gps_radius_m,
                        'is_default' => true,
                    ]]
                    : $fences->map(fn ($f): array => [
                        'name' => $f->name,
                        'latitude' => (float) $f->latitude,
                        'longitude' => (float) $f->longitude,
                        'radius_m' => (int) $f->radius_m,
                        'is_default' => (bool) $f->is_default,
                    ])->values()->all();
            @endphp

            @if (count($showMapFences) > 0)
                <geo-map id="sap-session-show-map"
                         height="320px"
                         center-lat="{{ $showMapFences[0]['latitude'] }}"
                         center-lon="{{ $showMapFences[0]['longitude'] }}"
                         fences="{{ json_encode($showMapFences) }}"></geo-map>
            @else
                <p class="text-muted small mb-0">
                    <i class="bi bi-info-circle me-1"></i>
                    Phiên này chưa có vị trí riêng và tổ chức chưa cấu hình vị trí điểm danh.
                </p>
            @endif

            <p class="small text-muted mt-2 mb-0">
                @if ($session->gps_latitude !== null)
                    <i class="bi bi-geo-alt-fill me-1"></i>
                    Vị trí riêng của phiên —
                    Toạ độ: {{ number_format((float) $session->gps_latitude, 6) }},
                    {{ number_format((float) $session->gps_longitude, 6) }}
                    · Bán kính: {{ (int) $session->gps_radius_m }} m
                @else
                    <i class="bi bi-info-circle me-1"></i>
                    Phiên dùng vị trí điểm danh đã cấu hình của tổ chức.
                @endif
            </p>
        </div>
    </div>

    @can('attendance.manual.mark')
        <div class="sap-card mb-3">
            <div class="sap-card-header">
                <h2 class="sap-card-title">
                    <i class="bi bi-person-check me-1"></i>Ghi điểm danh thủ công
                </h2>
            </div>

            <div class="sap-card-body">
                @if (empty($markableMembers))
                    <p class="text-muted small mb-0">
                        Phiên này chưa có thành viên nào. Hãy gán lớp hoặc thêm thành viên vào lớp trước khi điểm danh.
                    </p>
                @else
                    <form method="POST" action="{{ route('organization.attendance.records.manual', $session) }}">
                        @csrf

                        <div class="row g-2 align-items-end">
                            <div class="col-12 col-md-5">
                                <label class="form-label small fw-medium" for="manual-member-id">Thành viên</label>
                                <select name="member_id" id="manual-member-id" class="form-select form-select-sm" required>
                                    <option value="">— Chọn thành viên —</option>
                                    @foreach ($markableMembers as $member)
                                        <option value="{{ $member->getKey() }}">
                                            {{ $member->full_name }} ({{ $member->member_code }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-6 col-md-3">
                                <label class="form-label small fw-medium" for="manual-status">Trạng thái</label>
                                <select name="status" id="manual-status" class="form-select form-select-sm" required>
                                    <option value="present">Chuyên cần</option>
                                    <option value="late">Đi muộn</option>
                                    <option value="absent">Vắng mặt</option>
                                    <option value="excused">Được miễn</option>
                                </select>
                            </div>

                            <div class="col-6 col-md-4">
                                <label class="form-label small fw-medium" for="manual-reason">Lý do <span class="text-danger">*</span></label>
                                <input type="text" name="reason" id="manual-reason" class="form-control form-control-sm"
                                       placeholder="Bắt buộc nhập lý do..." required
                                       maxlength="{{ config('attendance.manual.max_reason_length', 500) }}">
                            </div>
                        </div>

                        <button class="btn btn-primary btn-sm mt-3">
                            <i class="bi bi-check-lg me-1"></i>Ghi điểm danh
                        </button>

                        <p class="text-muted small mb-0 mt-2">
                            Bắt buộc nhập lý do — mọi thay đổi được ghi vào nhật ký.
                        </p>
                    </form>
                @endif
            </div>
        </div>
    @endcan

    <div class="sap-card">
        <div class="sap-card-header">
            <h2 class="sap-card-title">Kết quả điểm danh</h2>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Mã</th>
                        <th>Thành viên</th>
                        <th>Trạng thái</th>
                        <th>Phương thức</th>
                        <th>Thời điểm</th>
                        <th>Ghi chú</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($records as $record)
                        @php
                            $tone = match ($record->status) {
                                'present' => 'text-bg-success',
                                'late' => 'text-bg-warning',
                                'absent' => 'text-bg-danger',
                                'excused' => 'text-bg-info',
                                default => 'text-bg-secondary',
                            };
                            $label = match ($record->status) {
                                'present' => 'Chuyên cần',
                                'late' => 'Đi muộn',
                                'absent' => 'Vắng mặt',
                                'excused' => 'Được miễn',
                                default => 'Chưa điểm danh',
                            };
                        @endphp
                        <tr>
                            <td><code class="small">{{ $record->member?->member_code ?? '—' }}</code></td>
                            <td class="fw-medium">{{ $record->member?->full_name ?? '—' }}</td>
                            <td><span class="badge {{ $tone }}">{{ $label }}</span></td>
                            <td class="small text-muted">{{ $record->method ?? '—' }}</td>
                            <td class="small text-muted">{{ $record->checked_in_at?->format('d/m/Y H:i:s') ?? '—' }}</td>
                            <td class="small text-muted">{{ $record->note ?? '—' }}</td>
                            <td class="text-end">
                                @can('attendance.records.override')
                                    <x-action-menu id="record-{{ $record->getKey() }}">
                                        <button class="dropdown-item" type="button"
                                                data-bs-toggle="modal" data-bs-target="#override-{{ $record->getKey() }}">
                                            <i class="bi bi-pencil me-2"></i>Ghi đè trạng thái
                                        </button>
                                    </x-action-menu>

                                    <div class="modal fade" id="override-{{ $record->getKey() }}" tabindex="-1">
                                        <div class="modal-dialog">
                                            <form class="modal-content" method="POST"
                                                  action="{{ route('organization.attendance.records.override', [$session, $record]) }}">
                                                @csrf
                                                @method('PUT')
                                                <div class="modal-header">
                                                    <h5 class="modal-title">
                                                        Ghi đè trạng thái — {{ $record->member?->full_name }}
                                                    </h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <div class="mb-3">
                                                        <label class="form-label small fw-medium">Trạng thái mới</label>
                                                        <select name="status" class="form-select" required>
                                                            @foreach (['present', 'late', 'absent', 'excused'] as $option)
                                                                <option value="{{ $option }}"
                                                                    @selected($record->status === $option)>
                                                                    {{ $option }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                    <div class="mb-1">
                                                        <label class="form-label small fw-medium">
                                                            Lý do <span class="text-danger">*</span>
                                                        </label>
                                                        <textarea name="reason" class="form-control" rows="3" required
                                                                  placeholder="Nêu rõ lý do ghi đè trạng thái..."></textarea>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Huỷ</button>
                                                    <button type="submit" class="btn btn-primary">Lưu</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">Chưa có kết quả điểm danh.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($records->hasPages())
            <div class="sap-card-body border-top">
                {{ $records->links() }}
            </div>
        @endif
    </div>
@endsection
