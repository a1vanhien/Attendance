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
            <a href="{{ route('member.history.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-clock-history me-1"></i>Lịch sử
            </a>
        </div>
    </div>

    {{-- ============ THẺ SỐ LIỆU ============ --}}
    @php
        $cards = [
            ['Tổng phiên', $summary['total'], 'bi-calendar2-week', 'is-blue'],
            ['Đúng giờ', $summary['present'], 'bi-check-circle', 'is-green'],
            ['Đi muộn', $summary['late'], 'bi-clock', 'is-amber'],
            ['Vắng không phép', $summary['absent_without_permission'] ?? ($summary['absent'] - ($summary['excused'] ?? 0)), 'bi-x-circle', 'is-red'],
            ['Tỷ lệ có mặt', $summary['attendance_rate'].'%', 'bi-graph-up-arrow', 'is-slate'],
        ];
    @endphp

    <div class="row g-2 mb-3">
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
            {{-- ============ KẾT QUẢ GẦN ĐÂY ============ --}}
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
                                    $label = \App\Models\AttendanceRecord::statusLabel($record->status);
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
                                    <td colspan="4" class="p-0 border-0">
                                        <x-empty-state :message="'Chưa có kết quả điểm danh nào.'" icon="bi-clipboard-data" :colspan="4" />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- ============ YÊU CẦU XÁC NHẬN ĐANG CHỜ ============ --}}
            @if (($pendingReviews ?? collect())->isNotEmpty())
                <div class="sap-card mb-3">
                    <div class="sap-card-header">
                        <h2 class="sap-card-title mb-0">
                            <i class="bi bi-hourglass-split me-1"></i>Đang chờ giảng viên xác nhận
                        </h2>
                        <span class="badge text-bg-warning">{{ $pendingReviews->count() }}</span>
                    </div>
                    <div class="sap-card-body">
                        @foreach ($pendingReviews as $review)
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 border-bottom">
                                <div>
                                    <span class="fw-medium">{{ $review->session?->title ?? 'Phiên' }}</span>
                                    <small class="text-muted d-block">
                                        {{ $review->session?->session_date?->format('d/m/Y') }} ·
                                        {{ \App\Models\CheckInReview::reasonLabel($review->reason_type) }} ·
                                        đã gửi {{ $review->created_at?->diffForHumans() }}
                                    </small>
                                </div>
                                <span class="badge text-bg-warning">
                                    <i class="bi bi-clock me-1"></i>Chờ xác nhận
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- ============ GỬI YÊU CẦU ĐIỀU CHỈNH ============ --}}
            <div class="sap-card">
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
            {{-- ============ BIỂU ĐỒ (gộp cơ cấu trạng thái + phương thức) ============ --}}
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Thống kê điểm danh</h2>
                    <span class="small text-muted">14 ngày gần nhất</span>
                </div>
                <div class="sap-card-body">
                    <ul class="nav nav-pills nav-fill mb-3" role="tablist">
                        <li class="nav-item">
                            <button class="nav-link active" type="button" role="tab"
                                    data-bs-toggle="pill" data-bs-target="#sap-member-tab-status"
                                    aria-controls="sap-member-tab-status" aria-selected="true">
                                Trạng thái
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" type="button" role="tab"
                                    data-bs-toggle="pill" data-bs-target="#sap-member-tab-method"
                                    aria-controls="sap-member-tab-method" aria-selected="false">
                                Phương thức
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content">
                        <div class="tab-pane fade show active" id="sap-member-tab-status" role="tabpanel">
                            <div style="height: 240px;">
                                <canvas id="sap-member-doughnut"></canvas>
                            </div>
                        </div>
                        <div class="tab-pane fade" id="sap-member-tab-method" role="tabpanel">
                            <div style="height: 240px;">
                                <canvas id="sap-member-method"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ============ MODAL: GỬI YÊU CẦU ĐIỀU CHỈNH ============ --}}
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
                                <option value="present">Đúng giờ</option>
                                <option value="late">Đi muộn</option>
                                <option value="absent">Vắng không phép</option>
                                <option value="excused">Vắng có phép</option>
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

    {{-- ============ MODAL: ĐIỂM DANH BẮT BUỘC ============ --}}
    {{-- Không đóng được (ESC / backdrop / nút X đều bị chặn).
         Chỉ khi điểm danh xong mới dùng được các thao tác khác. --}}
    @if ($checkInBanners->isNotEmpty())
        <div class="modal fade" id="sap-required-checkin-modal" tabindex="-1"
             aria-labelledby="sap-required-checkin-title" aria-hidden="true"
             data-bs-backdrop="static" data-bs-keyboard="false">
            <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="sap-required-checkin-title">
                            <i class="bi bi-broadcast me-1"></i>Phiên điểm danh đang mở
                        </h5>
                    </div>

                    <div class="modal-body">
                        @foreach ($checkInBanners as $banner)
                            <div class="sap-checkin-banner sap-checkin-modal-banner"
                                 data-late-deadline="{{ $banner['late_at_timestamp'] }}"
                                 data-end-deadline="{{ $banner['end_at_timestamp'] ?? '' }}">
                                <div class="sap-checkin-banner-glow" aria-hidden="true"></div>

                                <div class="sap-checkin-banner-body">
                                    <div class="sap-checkin-banner-icon">
                                        <i class="bi bi-record-circle"></i>
                                    </div>

                                    <div class="sap-checkin-banner-info">
                                        <span class="sap-checkin-banner-kicker">Bạn chưa điểm danh phiên này</span>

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
                                        {{-- Chỉ quét mã QR — KHÔNG có nút điểm danh trực tiếp. --}}
                                        <div class="alert alert-primary mb-0 py-2 px-3 small">
                                            <i class="bi bi-upc-scan me-1"></i>
                                            <strong>Quét mã QR</strong> trên màn hình giảng viên
                                            bằng camera điện thoại để điểm danh.
                                            @if (! $banner['uses_qr'])
                                                <br>
                                                <span class="text-danger">
                                                    Phiên này không bật phương thức QR —
                                                    vui lòng liên hệ giảng viên.
                                                </span>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach

                        <p class="small text-muted mb-0 mt-3">
                            <i class="bi bi-info-circle me-1"></i>
                            Bạn phải điểm danh trước khi sử dụng các chức năng khác của cổng thành viên.
                            Điểm danh <strong>chỉ thực hiện được bằng cách quét mã QR</strong> do
                            giảng viên chiếu trên màn hình — mã có thời gian hiệu lực ngắn nên
                            hãy quét mã mới nhất.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    @php
        $statusLabels = ['Đúng giờ', 'Đi muộn', 'Vắng không phép', 'Vắng có phép'];
        $statusValues = [
            $summary['present'],
            $summary['late'],
            // "Vắng mặt" = KHÔNG phép (đã gộp trong service, nên lấy phần
            // không phép để biểu đồ không tính trùng vắng có phép).
            $summary['absent_without_permission'] ?? ($summary['absent'] - $summary['excused']),
            $summary['excused'],
        ];
    @endphp
    <script type="module">
        const statusChart = window.sapCharts?.initDoughnutChart(
            'sap-member-doughnut',
            @json($statusLabels),
            @json($statusValues)
        );

        const methodChart = window.sapCharts?.initDoughnutChart(
            'sap-member-method',
            @json($methods['labels']),
            @json($methods['data'])
        );

        // ---------------------------------------------------------------
        // BIỂU ĐỒ TRONG TAB ẨN -> cần resize khi tab được hiển thị
        // ---------------------------------------------------------------
        // Chart.js không tự resize khi container chuyển từ `display: none`
        // sang hiển thị, nên phải gọi `resize()` thủ công.
        document.querySelectorAll('[data-bs-toggle="pill"]').forEach((tabButton) => {
            tabButton.addEventListener('shown.bs.tab', () => {
                const target = document.querySelector(tabButton.dataset.bsTarget);
                const canvas = target?.querySelector('canvas');

                if (!canvas) return;

                window.sapCharts?.resizeChart?.(canvas.id);
            });
        });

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
        // POPUP ĐIỂM DANH BẮT BUỘC
        // ---------------------------------------------------------------
        // Không cho đóng bằng ESC / backdrop; chỉ điểm danh xong mới thoát.
        @if ($checkInBanners->isNotEmpty())
            const requiredModalEl = document.getElementById('sap-required-checkin-modal');

            if (requiredModalEl) {
                const requiredModal = new window.bootstrap.Modal(requiredModalEl, {
                    backdrop: 'static',
                    keyboard: false,
                });

                // Bootstrap vẫn cho ESC đóng khi `keyboard: false` chưa áp dụng
                // → chặn thêm ở mức sự kiện.
                requiredModalEl.addEventListener('hide.bs.modal', (event) => {
                    event.preventDefault();
                });

                requiredModalEl.addEventListener('shown.bs.modal', () => {
                    requiredModalEl.focus();
                });

                requiredModal.show();
            }
        @endif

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

                // Mặc định đề xuất "Đúng giờ" khi đang vắng mặt.
                if (statusSelect && current === 'absent') {
                    statusSelect.value = 'present';
                }
            });
        });
    </script>
@endpush
