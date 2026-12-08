@extends('layouts.app')

@section('title', 'Lịch sử điểm danh')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Lịch sử điểm danh</h1>
            <p class="text-muted small mb-0">Thống kê cá nhân của {{ $member->full_name }}.</p>
        </div>
    </div>

    <div class="row g-3">
        {{-- ============ LỊCH THÁNG (bên trái) ============ --}}
        <div class="col-12 col-xl-8">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <h2 class="sap-card-title mb-0">
                            <i class="bi bi-calendar3 me-1"></i>Lịch điểm danh — {{ $calendar['month_label'] }}
                        </h2>

                        <div class="d-flex align-items-center gap-1">
                            <a class="btn btn-sm btn-outline-secondary"
                               href="{{ route('member.history.index', ['month' => $calendar['prev_month']]) }}"
                               aria-label="Tháng trước">
                                <i class="bi bi-chevron-left"></i>
            </a>
                            <a class="btn btn-sm btn-outline-secondary"
                               href="{{ route('member.history.index') }}">Tháng này</a>
                            <a class="btn btn-sm btn-outline-secondary"
                               href="{{ route('member.history.index', ['month' => $calendar['next_month']]) }}"
                               aria-label="Tháng sau">
                                <i class="bi bi-chevron-right"></i>
                            </a>
                        </div>
                    </div>
                </div>

                <div class="sap-card-body sap-cal-body">
                    {{-- Thứ trong tuần --}}
                    <div class="sap-cal-week">
                        @foreach (['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'] as $dayName)
                            <div class="sap-cal-week-day">{{ $dayName }}</div>
                        @endforeach
                    </div>

                    {{-- Các ô ngày — vòng tròn biểu đồ tròn nhỏ --}}
                    <div class="sap-cal-grid">
                        @foreach ($calendar['cells'] as $cell)
                            @if (! $cell['in_month'])
                                <div class="sap-cal-cell is-blank" aria-hidden="true"></div>
                            @else
                                @php
                                    $breakdown = $cell['breakdown'] ?? [];
                                    $total = array_sum($breakdown);
                                    $tone = match ($cell['status']) {
                                        'present' => 'is-present',
                                        'late' => 'is-late',
                                        'absent' => 'is-absent',
                                        'excused' => 'is-excused',
                                        'pending' => 'is-pending',
                                        default => 'is-empty',
                                    };
                                @endphp

                                <div class="sap-cal-cell {{ $tone }} @if($cell['is_today']) is-today @endif @if($cell['is_future']) is-future @endif">
                                    <span class="sap-cal-cell-day">{{ $cell['day'] }}</span>

                                    @if ($total > 0)
                                        {{-- Vòng tròn: cơ cấu trạng thái trong ngày --}}
                                        <button type="button"
                                                class="sap-cal-donut"
                                                data-sap-cal-donut="{{ $cell['date'] }}"
                                                data-sap-cal-total="{{ $total }}"
                                                title="{{ $cell['date'] }} — {{ $total }} phiên">
                                            <svg viewBox="0 0 36 36" class="sap-cal-donut-svg" aria-hidden="true">
                                                <circle class="sap-cal-donut-track" cx="18" cy="18" r="15.9155"></circle>
                                                @php
                                                    // Vẽ từng phần trạng thái, mỗi phần là một vòng cung.
                                                    $offset = 0;
                                                    $colors = [
                                                        'present' => '#22c55e',
                                                        'late' => '#f59e0b',
                                                        'absent' => '#ef4444',
                                                        'excused' => '#ec4899',
                                                        'pending' => '#94a3b8',
                                                    ];
                                                @endphp
                                                @foreach ($breakdown as $key => $value)
                                                    @if ($value > 0)
                                                        <circle class="sap-cal-donut-seg is-{{ $key }}"
                                                                cx="18" cy="18" r="15.9155"
                                                                stroke-dasharray="{{ round($value / $total * 100, 3) }} {{ round(100 - $value / $total * 100, 3) }}"
                                                                stroke-dashoffset="{{ round(-$offset, 3) }}"></circle>
                                                        @php $offset += $value / $total * 100; @endphp
                                                    @endif
                                                @endforeach
                                            </svg>
                                            <span class="sap-cal-donut-value">{{ $total }}</span>
                                        </button>
                                    @else
                                        <span class="sap-cal-empty-dot"></span>
                                    @endif
                                </div>
                            @endif
                        @endforeach
                    </div>

                    {{-- Chú thích màu trạng thái (nằm ngang) --}}
                    <div class="sap-legend sap-legend-inline mt-3">
                        @foreach ([
                            ['present', 'Đúng giờ'],
                            ['late', 'Đi muộn'],
                            ['absent', 'Vắng không phép'],
                            ['excused', 'Vắng có phép'],
                            ['pending', 'Chưa điểm danh'],
                        ] as [$key, $label])
                            <span class="d-inline-flex align-items-center gap-1 small">
                                <span class="sap-legend-dot is-{{ $key }}"></span>{{ $label }}
                            </span>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        {{-- ============ THỐNG KÊ (bên phải) ============ --}}
        <div class="col-12 col-xl-4">
            <div class="sap-card mb-3">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Cơ cấu trạng thái — {{ $calendar['month_label'] }}</h2>
                </div>
                <div class="sap-card-body">
                    <div style="height: 240px;">
                        <canvas id="sap-history-doughnut"></canvas>
                    </div>
                </div>
            </div>

            @php
                $cards = [
                    ['Tổng phiên', $summary['total'], 'bi-calendar2-week', 'is-blue'],
                    ['Đúng giờ', $summary['present'], 'bi-check-circle', 'is-green'],
                    ['Đi muộn', $summary['late'], 'bi-clock', 'is-amber'],
                    ['Vắng không phép', $summary['absent_without_permission'] ?? ($summary['absent'] - ($summary['excused'] ?? 0)), 'bi-x-circle', 'is-red'],
                    ['Vắng có phép', $summary['excused'], 'bi-calendar-check', 'is-slate'],
                    ['Tỷ lệ có mặt', $summary['attendance_rate'].'%', 'bi-graph-up-arrow', 'is-slate'],
                ];
            @endphp

            <div class="row g-2">
                @foreach ($cards as [$label, $value, $icon, $tone])
                    <div class="col-6">
                        <div class="sap-card h-100">
                            <div class="sap-card-body d-flex align-items-center gap-2 p-2">
                                <span class="sap-stat-icon sap-stat-icon-sm {{ $tone }}"><i class="bi {{ $icon }}"></i></span>
                                <div class="sap-stat sap-stat-sm">
                                    <span class="sap-stat-label">{{ $label }}</span>
                                    <span class="sap-stat-value">{{ is_numeric($value) ? number_format((float) $value, 0) : $value }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- ============ MODAL: CHI TIẾT NGÀY ============ --}}
    <div class="modal fade" id="sap-cal-detail-modal" tabindex="-1"
         aria-labelledby="sap-cal-detail-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="sap-cal-detail-title">Chi tiết điểm danh</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>

                <div class="modal-body">
                    <div id="sap-cal-detail-body">
                        <p class="text-muted small mb-0">Đang tải…</p>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-link p-0 text-danger" id="sap-cal-detail-cancel"
                            hidden>Huỷ yêu cầu</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Đóng</button>
                </div>
            </div>
        </div>
    </div>

    {{-- ============ MODAL: GỬI YÊU CẦU ĐIỀU CHỈNH ============ --}}
    <div class="modal fade" id="sap-cal-adjust-modal" tabindex="-1"
         aria-labelledby="sap-cal-adjust-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route('member.adjustments.store') }}"
                  enctype="multipart/form-data">
                @csrf

                <input type="hidden" name="record_id" id="sap-cal-adjust-record">

                <div class="modal-header">
                    <h5 class="modal-title" id="sap-cal-adjust-title">
                        <i class="bi bi-pencil-square me-1"></i>Gửi yêu cầu điều chỉnh
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>

                <div class="modal-body">
                    <p class="small text-muted" id="sap-cal-adjust-context"></p>

                    <div class="mb-3">
                        <label for="sap-cal-adjust-status" class="form-label small fw-medium">Trạng thái đề xuất</label>
                        <select name="requested_status" id="sap-cal-adjust-status" class="form-select form-select-sm" required>
                            <option value="">— Chọn trạng thái —</option>
                            @foreach (\App\Services\Attendance\AdjustmentRequestService::ALLOWED_STATUSES as $status)
                                <option value="{{ $status }}">
                                    {{ \App\Models\AdjustmentRequest::attendanceStatusLabel($status) }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="sap-cal-adjust-reason" class="form-label small fw-medium">Lý do</label>
                        <textarea name="reason" id="sap-cal-adjust-reason" rows="3" class="form-control form-control-sm"
                                  placeholder="Mô tả rõ lý do điều chỉnh (ít nhất 10 ký tự)..." required></textarea>
                    </div>

                    <div>
                        <label for="sap-cal-adjust-files" class="form-label small fw-medium">Bằng chứng (tối đa 5 tệp)</label>
                        <input type="file" name="attachments[]" id="sap-cal-adjust-files" multiple
                               class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.pdf,.webp">
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Đóng</button>
                    <button type="submit" class="btn btn-sm btn-primary">
                        <i class="bi bi-send me-1"></i>Gửi yêu cầu
                    </button>
                </div>
            </form>
        </div>
    </div>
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
        window.sapCharts?.initDoughnutChart(
            'sap-history-doughnut',
            @json($statusLabels),
            @json($statusValues)
        );

        // ------------------------------------------------------------------
        // LỊCH VÒNG TRÌN: bấm vào vòng tròn → mở popup chi tiết ngày đó.
        // ------------------------------------------------------------------
        const calendarCells = @json($calendar['cells']);

        const detailModalEl = document.getElementById('sap-cal-detail-modal');
        const detailBody = document.getElementById('sap-cal-detail-body');
        const detailTitle = document.getElementById('sap-cal-detail-title');
        const detailCancel = document.getElementById('sap-cal-detail-cancel');

        const adjustModalEl = document.getElementById('sap-cal-adjust-modal');
        const adjustRecord = document.getElementById('sap-cal-adjust-record');
        const adjustContext = document.getElementById('sap-cal-adjust-context');

        const adjustModal = adjustModalEl ? new bootstrap.Modal(adjustModalEl) : null;
        const detailModal = detailModalEl ? new bootstrap.Modal(detailModalEl) : null;

        const escapeHtml = (value) => String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');

        const toneOf = (status) => ({
            present: 'is-present',
            late: 'is-late',
            absent: 'is-absent',
            excused: 'is-excused',
            pending: 'is-pending',
        }[status] ?? 'is-empty');

        const labelOf = (status) => ({
            present: 'Đúng giờ',
            late: 'Đi muộn',
            absent: 'Vắng không phép',
            excused: 'Vắng có phép',
            pending: 'Chưa điểm danh',
        }[status] ?? '—');

        // Chi tiết từng phiên trong ngày.
        //
        // Chỉ hiện: TÊN PHIÊN + GIỜ ĐIỂM DANH + badge trạng thái.
        // Nút tương tác:
        //  - `pending` (phiên đang mở) → nhắc QUÉT MÃ QR (không có link trực tiếp).
        //  - `late` / `absent` / `excused` → "Gửi yêu cầu điều chỉnh".
        //  - `present` → KHÔNG có nút nào.
        const renderSessions = (sessions) => sessions.map((session) => {
            const label = session.status === 'late' && session.late_minutes !== null
                ? `Muộn ${session.late_minutes} phút`
                : session.label;

            const actions = [];

            // Phiên ĐANG DIỄN RA → nhắc thành viên QUÉT MÃ QR.
            // (Không có nút vào thẳng trang điểm danh — chỉ quét QR mới
            //  điểm danh được.)
            if (session.status === 'pending' && session.is_open) {
                actions.push(
                    `<span class="badge text-bg-primary" title="Quét mã QR trên màn hình giảng viên để điểm danh">
                        <i class="bi bi-upc-scan me-1"></i>Quét mã QR để điểm danh
                    </span>`
                );
            }

            // Đã có yêu cầu đang chờ → không cho gửi thêm.
            if (session.has_pending_request) {
                actions.push(
                    `<span class="badge text-bg-warning">Đang chờ duyệt</span>`
                );
            } else if (['late', 'absent', 'excused'].includes(session.status)) {
                actions.push(
                    `<button type="button" class="btn btn-sm btn-outline-primary"
                        data-sap-adjust-record="${session.record_id}"
                        data-sap-adjust-context="${escapeHtml(session.title)} — ${escapeHtml(label)}">
                        <i class="bi bi-pencil-square me-1"></i>Gửi yêu cầu điều chỉnh
                    </button>`
                );
            }

            return `
                <div class="border rounded p-2 mb-2">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="min-w-0">
                            <div class="fw-semibold small">${escapeHtml(session.title)}</div>
                            <div class="text-muted" style="font-size:.75rem">
                                ${session.time ? escapeHtml(session.time) : '—'}
                            </div>
                        </div>
                        <span class="sap-cal-badge ${toneOf(session.status)}">${escapeHtml(label)}</span>
                    </div>
                    ${actions.length ? `<div class="d-flex flex-wrap gap-2 mt-2">${actions.join('')}</div>` : ''}
                </div>`;
        }).join('');

        document.querySelectorAll('[data-sap-cal-donut]').forEach((button) => {
            button.addEventListener('click', () => {
                const date = button.dataset.sapCalDonut;
                const cell = calendarCells.find((item) => item.date === date);

                if (! cell) {
                    return;
                }

                detailTitle.textContent = `Chi tiết điểm danh — ${date}`;

                detailBody.innerHTML = cell.sessions.length
                    ? renderSessions(cell.sessions)
                    : '<p class="text-muted mb-0">Không có phiên điểm danh nào trong ngày này.</p>';

                detailCancel.hidden = true;

                detailModal?.show();
            });
        });

        // ------------------------------------------------------------------
        // POPUP CHI TIẾT → MỞ FORM GỬI YÊU CẦU ĐIỀU CHỈNH
        // ------------------------------------------------------------------
        detailBody?.addEventListener('click', (event) => {
            const trigger = event.target.closest('[data-sap-adjust-record]');

            if (! trigger) {
                return;
            }

            adjustRecord.value = trigger.dataset.sapAdjustRecord ?? '';
            adjustContext.textContent = trigger.dataset.sapAdjustContext ?? '';

            detailModal?.hide();

            // Đợi modal chi tiết đóng hẳn rồi mới mở modal kế tiếp.
            setTimeout(() => adjustModal?.show(), 180);
        });
    </script>
@endpush
