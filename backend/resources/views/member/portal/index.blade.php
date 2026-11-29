@extends('layouts.app')

@section('title', 'Cổng thành viên')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Xin chào, {{ $member->full_name }}</h1>
            <p class="text-muted small mb-0">
                Mã thành viên <strong>{{ $member->member_code }}</strong>
                · {{ $member->role?->name ?? '—' }}
                @if ($member->department)
                    · {{ $member->department->name }}
                @endif
            </p>
        </div>

        <div class="d-flex gap-2">
            <a href="{{ route('organization.attendance.member.checkin.index') }}" class="btn btn-sm btn-primary">
                <i class="bi bi-upc-scan me-1"></i>Điểm danh
            </a>
            <a href="{{ route('member.history.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-clock-history me-1"></i>Lịch sử
            </a>
        </div>
    </div>

    {{-- ============ BANNER ĐIỂM DANH NỔI BẬT + ĐỒNG HỒ ĐẾM NGƯỢC ============ --}}
    @if ($checkInBanners->isNotEmpty())
        <div class="sap-checkin-banner-wrap mb-3">
            @foreach ($checkInBanners as $banner)
                <div class="sap-checkin-banner"
                     data-late-deadline="{{ $banner['late_at_timestamp'] }}"
                     data-end-deadline="{{ $banner['end_at_timestamp'] ?? '' }}">
                    <div class="sap-checkin-banner-glow" aria-hidden="true"></div>

                    <div class="sap-checkin-banner-body">
                        <div class="sap-checkin-banner-icon">
                            <i class="bi bi-broadcast"></i>
                        </div>

                        <div class="sap-checkin-banner-info">
                            <span class="sap-checkin-banner-kicker">
                                <i class="bi bi-record-circle me-1"></i>Phiên điểm danh đang mở
                            </span>

                            <h2 class="sap-checkin-banner-title">
                                {{ $banner['title'] }}
                            </h2>

                            <div class="sap-checkin-banner-meta">
                                @if ($banner['class_name'])
                                    <span><i class="bi bi-people me-1"></i>{{ $banner['class_name'] }}</span>
                                @endif
                                <span><i class="bi bi-upc me-1"></i>{{ $banner['session_code'] }}</span>
                                <span>
                                    <i class="bi bi-clock me-1"></i>
                                    {{ $banner['start_time']?->format('H:i') ?? '—' }}
                                    @if ($banner['session_date'])
                                        · {{ $banner['session_date']->format('d/m/Y') }}
                                    @endif
                                </span>
                            </div>
                        </div>

                        <div class="sap-checkin-banner-countdown">
                            <span class="sap-checkin-banner-countdown-label">
                                Còn <span class="sap-countdown" data-countdown>--:--</span> để không bị muộn
                            </span>
                            <span class="sap-checkin-banner-countdown-warn d-none" data-countdown-warn>
                                <i class="bi bi-exclamation-triangle-fill me-1"></i>Sắp bị tính là muộn!
                            </span>
                        </div>
                    </div>

                    <div class="sap-checkin-banner-actions">
                        @if ($banner['closed'])
                            <button class="btn btn-secondary btn-lg w-100" disabled>
                                <i class="bi bi-lock me-1"></i>Phiên đã đóng
                            </button>
                        @else
                            <a class="btn btn-checkin btn-lg w-100"
                               href="{{ $banner['check_in_url'] }}">
                                <i class="bi bi-upc-scan me-1"></i>ĐIỂM DANH NGAY
                            </a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="row g-3 mb-3">
        @php
            $cards = [
                ['Tổng phiên', $summary['total'], 'bi-calendar2-week', 'is-blue'],
                ['Chuyên cần', $summary['present'], 'bi-check-circle', 'is-green'],
                ['Đi muộn', $summary['late'], 'bi-clock', 'is-amber'],
                ['Vắng mặt', $summary['absent'], 'bi-x-circle', 'is-red'],
                ['Tỷ lệ có mặt', $summary['attendance_rate'].'%', 'bi-graph-up-arrow', 'is-slate'],
            ];
        @endphp

        @foreach ($cards as [$label, $value, $icon, $tone])
            <div class="col-6 col-md-4 col-xl">
                <div class="sap-card h-100">
                    <div class="sap-card-body d-flex align-items-center gap-2">
                        <span class="sap-stat-icon {{ $tone }}"><i class="bi {{ $icon }}"></i></span>
                        <div class="sap-stat">
                            <span class="sap-stat-label">{{ $label }}</span>
                            <span class="sap-stat-value">{{ is_numeric($value) ? number_format((float) $value, 0) : $value }}</span>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-8">
            <div class="sap-card mb-3">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Phiên đang mở</h2>
                    <span class="badge text-bg-light border">{{ $openSessions->count() }} phiên</span>
                </div>
                <div class="sap-card-body">
                    @forelse ($openSessions as $session)
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 border-bottom">
                            <div>
                                <span class="fw-medium">{{ $session->title }}</span><br>
                                <small class="text-muted">
                                    Mã {{ $session->session_code }}
                                    · {{ $session->session_date?->format('d/m/Y') }}
                                    · {{ $session->start_time?->format('H:i') }}
                                    @if ($session->class)
                                        · {{ $session->class->name }}
                                    @endif
                                </small>
                            </div>
                            <div class="d-flex gap-2">
                                @php
                                    $sessionMethods = $session->allowed_methods;
                                    $hasQr = in_array('qr', $sessionMethods, true);
                                    $hasGps = in_array('gps', $sessionMethods, true);
                                    $hasFace = in_array('face', $sessionMethods, true);
                                    $hasManual = in_array('manual', $sessionMethods, true);
                                @endphp

                                @if ($hasQr || $hasGps || $hasFace)
                                    {{-- Luồng điểm danh hợp nhất: hệ thống tự chạy đúng
                                         các bước theo yêu cầu của phiên. --}}
                                    <a href="{{ route('organization.attendance.member.checkin.session', $session) }}"
                                       class="btn btn-sm btn-primary">
                                        <i class="bi bi-check2-circle me-1"></i>Điểm danh
                                    </a>
                                @endif

                                @if ($hasManual)
                                    <span class="badge text-bg-secondary align-self-center">
                                        Điểm danh thủ công
                                    </span>
                                @endif
                            </div>                        </div>
                    @empty
                        <p class="text-muted small mb-0">Hiện chưa có phiên điểm danh nào đang mở.</p>
                    @endforelse
                </div>
            </div>

            <div class="sap-card mb-3">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Kết quả gần đây</h2>
                    <a href="{{ route('member.history.index') }}" class="small text-decoration-none">Xem tất cả</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Phiên</th>
                                <th>Trạng thái</th>
                                <th>Phương thức</th>
                                <th>Thời điểm</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($recentRecords as $record)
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
                                    $method = match ($record->method) {
                                        'qr' => 'QR',
                                        'face' => 'Khuôn mặt',
                                        'gps' => 'GPS',
                                        'manual' => 'Thủ công',
                                        default => '—',
                                    };
                                @endphp
                                <tr>
                                    <td>{{ $record->session?->title ?? '—' }}</td>
                                    <td><span class="badge {{ $tone }}">{{ $label }}</span></td>
                                    <td class="small text-muted">{{ $method }}</td>
                                    <td class="small text-muted">{{ $record->checked_in_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">Chưa có kết quả điểm danh nào.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Yêu cầu điều chỉnh gần đây</h2>
                    <a href="{{ route('member.adjustments.index') }}" class="small text-decoration-none">Gửi yêu cầu</a>
                </div>
                <div class="sap-card-body">
                    @forelse ($recentRequests as $request)
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 border-bottom">
                            <div>
                                <span class="fw-medium">
                                    {{ \App\Models\AdjustmentRequest::attendanceStatusLabel($request->requested_status) }}
                                </span>
                                <small class="text-muted d-block">{{ Str::limit($request->reason, 80) }}</small>
                            </div>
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
                    @empty
                        <p class="text-muted small mb-0">Bạn chưa gửi yêu cầu điều chỉnh nào.</p>
                    @endforelse
                </div>
            </div>

            {{-- Card gửi yêu cầu điều chỉnh ngay tại cổng thành viên --}}
            <div class="sap-card mt-3">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">
                        <i class="bi bi-pencil-square me-1"></i>Gửi yêu cầu điều chỉnh
                    </h2>
                    @if (($adjustableSessions ?? collect())->isNotEmpty())
                        <span class="badge text-bg-warning">
                            {{ $adjustableSessions->flatten()->count() }} buổi có thể gửi
                        </span>
                    @endif
                </div>
                <div class="sap-card-body">
                    @forelse ($adjustableSessions ?? collect() as $sessionRecords)
                        @php
                            $record = $sessionRecords->first();
                            $session = $record?->session;
                        @endphp
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 border-bottom">
                            <div>
                                <span class="fw-medium">{{ $session?->title ?? 'Phiên' }}</span>
                                <small class="text-muted d-block">
                                    {{ $session?->session_date?->format('d/m/Y') }} ·
                                    {{ \App\Models\AdjustmentRequest::attendanceStatusLabel($record?->status) }}
                                </small>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary"
                                    data-bs-toggle="modal"
                                    data-bs-target="#member-adjust-modal"
                                    data-record-id="{{ $record->id }}"
                                    data-session-title="{{ $session?->title }}"
                                    data-session-date="{{ $session?->session_date?->format('d/m/Y') }}"
                                    data-current-status="{{ $record?->status }}">
                                <i class="bi bi-send me-1"></i>Gửi yêu cầu
                            </button>
                        </div>
                    @empty
                        <p class="text-muted small mb-0">
                            Không có buổi học nào bạn đã vắng mặt / đi muộn để gửi yêu cầu.
                        </p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="sap-card mb-3">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Cơ cấu trạng thái (14 ngày)</h2>
                </div>
                <div class="sap-card-body">
                    <div style="height: 260px;">
                        <canvas id="sap-member-doughnut"></canvas>
                    </div>
                </div>
            </div>

            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Phương thức điểm danh</h2>
                </div>
                <div class="sap-card-body">
                    <div style="height: 260px;">
                        <canvas id="sap-member-method"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal gửi yêu cầu điều chỉnh ngay tại cổng thành viên --}}
    <div class="modal fade" id="member-adjust-modal" tabindex="-1" aria-hidden="true"
         aria-labelledby="member-adjust-modal-label">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="{{ route('member.adjustments.store') }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="record_id" id="member-adjust-record-id" value="">

                    <div class="modal-header">
                        <h5 class="modal-title" id="member-adjust-modal-label">Gửi yêu cầu điều chỉnh</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body">
                        <p class="small text-muted" id="member-adjust-session-label"></p>

                        <div class="mb-3">
                            <label for="member-adjust-status" class="form-label small fw-medium">
                                Trạng thái đề xuất <span class="text-danger">*</span>
                            </label>
                            <select name="requested_status" id="member-adjust-status" class="form-select" required>
                                <option value="present">Chuyên cần</option>
                                <option value="late">Đi muộn</option>
                                <option value="absent">Vắng mặt</option>
                                <option value="excused">Được miễn</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="member-adjust-reason" class="form-label small fw-medium">
                                Lý do <span class="text-danger">*</span>
                            </label>
                            <textarea name="reason" id="member-adjust-reason" rows="3" class="form-control"
                                      placeholder="Mô tả rõ lý do điều chỉnh (ít nhất 10 ký tự)..." required></textarea>
                        </div>

                        <div class="mb-3">
                            <label for="member-adjust-attachments" class="form-label small fw-medium">
                                Bằng chứng (tối đa 5 tệp)
                            </label>
                            <input type="file" name="attachments[]" id="member-adjust-attachments" multiple
                                   class="form-control" accept=".jpg,.jpeg,.png,.pdf,.webp">
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Huỷ</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-send me-1"></i>Gửi yêu cầu
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    @php
        $statusLabels = ['Chuyên cần', 'Đi muộn', 'Vắng mặt', 'Miễn'];
        $statusValues = [
            $summary['present'],
            $summary['late'],
            $summary['absent'],
            $summary['excused'],
        ];
    @endphp
    <script type="module">
        window.sapCharts?.initDoughnutChart(
            'sap-member-doughnut',
            @json($statusLabels),
            @json($statusValues)
        );

        window.sapCharts?.initDoughnutChart(
            'sap-member-method',
            @json($methods['labels']),
            @json($methods['data'])
        );

        // ---------------------------------------------------------------
        // ĐỒNG HỒ ĐẾM NGƯỢC tới mốc bị tính muộn
        // ---------------------------------------------------------------
        // Dùng `data-late-deadline` (Unix timestamp do server gửi) để tránh
        // lệch thời gian vì đồng hồ của thiết bị.
        const banners = document.querySelectorAll('.sap-checkin-banner[data-late-deadline]');

        banners.forEach((banner) => {
            const deadline = parseInt(banner.dataset.lateDeadline || '0', 10);
            const endDeadline = parseInt(banner.dataset.endDeadline || '0', 10);
            const counterEl = banner.querySelector('[data-countdown]');
            const warnEl = banner.querySelector('[data-countdown-warn]');
            const checkinBtn = banner.querySelector('.btn-checkin');

            if (! deadline || ! counterEl) return;

            const tick = () => {
                const now = Math.floor(Date.now() / 1000);
                let remaining = deadline - now;

                // Phiên đã kết thúc -> ẩn nút điểm danh.
                if (endDeadline && now > endDeadline) {
                    remaining = 0;

                    if (checkinBtn) {
                        checkinBtn.classList.add('disabled');
                        checkinBtn.setAttribute('aria-disabled', 'true');
                        checkinBtn.innerHTML = '<i class="bi bi-lock me-1"></i>Phiên đã đóng';
                    }
                }

                if (remaining <= 0) {
                    counterEl.textContent = '00:00';
                    banner.classList.add('is-overdue');
                    banner.classList.remove('is-urgent');

                    if (warnEl) warnEl.classList.remove('d-none');

                    return;
                }

                const hours = Math.floor(remaining / 3600);
                const minutes = Math.floor((remaining % 3600) / 60);
                const seconds = remaining % 60;

                const mm = String(minutes).padStart(2, '0');
                const ss = String(seconds).padStart(2, '0');

                counterEl.textContent = hours > 0
                    ? `${hours}:${mm}:${ss}`
                    : `${mm}:${ss}`;

                banner.classList.toggle('is-urgent', remaining <= 60);

                if (warnEl) warnEl.classList.toggle('d-none', remaining > 60);
            };

            tick();
            window.setInterval(tick, 1000);
        });

        // ---------------------------------------------------------------
        // GỬI YÊU CẦU ĐIỀU CHỈNH NGAY TẠI CỔNG THÀNH VIÊN
        // ---------------------------------------------------------------
        const adjustModal = document.getElementById('member-adjust-modal');

        document.querySelectorAll('[data-bs-target="#member-adjust-modal"]').forEach((button) => {
            button.addEventListener('click', () => {
                if (!adjustModal) return;

                const recordId = button.dataset.recordId || '';
                const title = button.dataset.sessionTitle || '';
                const date = button.dataset.sessionDate || '';
                const current = button.dataset.currentStatus || '';

                const recordInput = document.getElementById('member-adjust-record-id');
                const label = document.getElementById('member-adjust-session-label');
                const statusSelect = document.getElementById('member-adjust-status');

                if (recordInput) recordInput.value = recordId;
                if (label) label.textContent = `${title}${date ? ' — ' + date : ''}`;

                // Mặc định đề xuất "chuyên cần" khi đang vắng mặt.
                if (statusSelect && current === 'absent') {
                    statusSelect.value = 'present';
                }
            });
        });
    </script>
@endpush
