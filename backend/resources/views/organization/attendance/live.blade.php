@extends('layouts.app')

@section('title', 'Điểm danh trực tiếp')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">
                Điểm danh trực tiếp
                <span class="badge text-bg-light border ms-1">{{ $session->session_code }}</span>
            </h1>
            <p class="text-muted small mb-0">
                <a href="{{ route('organization.attendance.sessions.show', $session) }}" class="text-decoration-none">
                    <i class="bi bi-arrow-left me-1"></i>Quay lại phiên
                </a>
                · {{ $session->title }}
                @if ($session->teachingCourse)
                    · {{ $session->teachingCourse->name }}
                @endif
            </p>
        </div>

        <div class="btn-group btn-group-sm">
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

            <a href="{{ route('organization.attendance.records.index', $session) }}" class="btn btn-outline-secondary">
                <i class="bi bi-table me-1"></i>Kết quả
            </a>
        </div>
    </div>

    @if ($session->status !== 'open')
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-1"></i>
            Phiên này hiện không mở — mã QR sẽ không được phát hành.
        </div>
    @endif

    <div class="row g-3">
        <div class="col-12 col-lg-6">
                <div class="sap-card h-100">
                    <div class="sap-card-header">
                        <h2 class="sap-card-title">Mã QR điểm danh</h2>
                        <span class="badge text-bg-light border">
                            Tự làm mới mỗi {{ (int) $session->qr_ttl_seconds }}s
                        </span>
                    </div>

                    <div class="sap-card-body">
                        <div class="alert alert-info small">
                            <i class="bi bi-info-circle me-1"></i>
                            Thành viên quét mã này bằng <strong>camera điện thoại</strong> sẽ được
                            dẫn thẳng tới trang điểm danh
                            của phiên <strong>{{ $session->title }}</strong>. Trang đó tự động
                            chạy đúng các bước theo yêu cầu của phiên
                            @if (in_array('gps', $session->allowed_methods, true))
                                (kiểm tra vị trí)
                            @endif
                            @if (in_array('face', $session->allowed_methods, true))
                                (xác minh khuôn mặt)
                            @endif
                            — không cần chọn phương thức.
                            <br>
                            <i class="bi bi-clock-history me-1"></i>
                            Mã QR là <strong>mã động</strong>: tự đổi mã sau
                            <strong>{{ (int) $session->qr_ttl_seconds }} giây</strong>.
                            Khi có mã mới thì <strong>mã cũ hết hạn ngay</strong> —
                            thành viên phải quét lại mã mới.
                            <br>
                            <i class="bi bi-person-lock me-1"></i>
                            Trang điểm danh <strong>yêu cầu đăng nhập</strong> —
                            người quét phải có tài khoản thành viên trong tổ chức.
                        </div>

                        <div class="sap-qr-stage sap-qr-pulse">
                            <canvas id="sap-qr-canvas" class="sap-qr-canvas" width="340" height="340"></canvas>

                            <div class="mt-3">
                                <span class="sap-qr-countdown" id="sap-qr-countdown">--</span>
                                <span class="text-muted small ms-1">còn hiệu lực</span>
                            </div>

                            <p class="small text-muted mt-2 mb-0" id="sap-qr-status">Đang tải mã QR...</p>

                            <input type="hidden" id="sap-qr-token" value="">
                        </div>

                        {{-- Tuỳ chỉnh chu kỳ xoay mã --}}
                        <div class="mt-3 pt-3 border-top">
                            <label class="form-label small fw-medium d-flex justify-content-between"
                                   for="sap-live-ttl-slider">
                                <span>
                                    <i class="bi bi-clock-history me-1"></i>Thời gian hiệu lực của mã QR
                                </span>
                                <strong id="sap-live-ttl-value">{{ (int) $session->qr_ttl_seconds }}s</strong>
                            </label>

                            <input type="range" class="form-range" id="sap-live-ttl-slider"
                                   min="{{ config('attendance.qr.min_ttl_seconds', 10) }}"
                                   max="{{ config('attendance.qr.max_ttl_seconds', 300) }}"
                                   step="5"
                                   value="{{ (int) $session->qr_ttl_seconds }}">

                            <input type="hidden" id="sap-live-ttl-input"
                                   value="{{ (int) $session->qr_ttl_seconds }}">

                            <p class="small text-muted mt-1 mb-0">
                                Tuỳ chỉnh áp dụng cho phiên này. Mã cũ sẽ hết hạn ngay khi
                                mã mới được phát hành.
                            </p>
                        </div>

                        <details class="mt-3">
                            <summary class="small text-muted">Mã phiên (nhập thủ công)</summary>
                            <div class="mt-2">
                                <code class="fs-4 fw-bold">{{ $session->session_code }}</code>
                            </div>
                        </details>
                    </div>
                </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Thống kê tức thì</h2>
                </div>

                <div class="sap-card-body">
                    <div class="row g-3">
                        @php
                            $cards = [
                                ['Chuyên cần', $statistics['present'], 'bi-check-circle', 'is-green'],
                                ['Đi muộn', $statistics['late'], 'bi-clock', 'is-amber'],
                                ['Vắng mặt', $statistics['absent'], 'bi-x-circle', 'is-red'],
                                ['Chưa điểm danh', $statistics['pending'], 'bi-hourglass-split', 'is-slate'],
                            ];
                        @endphp

                        @foreach ($cards as [$label, $value, $icon, $tone])
                            <div class="col-6">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="sap-stat-icon {{ $tone }}"><i class="bi {{ $icon }}"></i></span>
                                    <div class="sap-stat">
                                        <span class="sap-stat-label">{{ $label }}</span>
                                        <span class="sap-stat-value">{{ number_format((int) $value) }}</span>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <hr>

                    {{-- ============ PANEL ĐIỂM DANH THỦ CÔNG ============ --}}
                    <div class="sap-manual-panel">
                        <div class="sap-manual-panel-head">
                            <h3 class="h6 fw-semibold mb-0">
                                <i class="bi bi-person-check me-1"></i>Điểm danh thủ công
                            </h3>
                            <span class="badge text-bg-light border">Dành cho giảng viên</span>
                        </div>

                        <p class="small text-muted">
                            Dùng khi thành viên không thể quét QR. Bắt buộc nhập lý do — mọi thay đổi được ghi vào nhật ký.
                        </p>

                        @can('attendance.manual.mark')
                            {{-- Danh sách nhanh: bấm 1 chạm để điểm danh chuyên cần --}}
                            @if ($pendingMembers->isNotEmpty())
                                <div class="sap-manual-quick mb-3">
                                    <span class="sap-manual-quick-label">
                                        Chưa điểm danh ({{ $pendingMembers->count() }})
                                    </span>

                                    <div class="sap-manual-quick-list">
                                        @foreach ($pendingMembers as $record)
                                            <div class="sap-manual-quick-item"
                                                 data-member-id="{{ $record->member->getKey() }}"
                                                 data-member-name="{{ $record->member->full_name }}">
                                                <span class="sap-manual-quick-name">
                                                    {{ $record->member->full_name }}
                                                    <small class="text-muted">{{ $record->member->member_code }}</small>
                                                </span>

                                                <span class="sap-manual-quick-actions">
                                                    <button type="button"
                                                            class="btn btn-sm btn-success"
                                                            data-quick-status="present"
                                                            title="Điểm danh chuyên cần">
                                                        <i class="bi bi-check-lg"></i>
                                                    </button>
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-warning"
                                                            data-quick-status="late"
                                                            title="Điểm danh muộn">
                                                        <i class="bi bi-clock"></i>
                                                    </button>
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-danger"
                                                            data-quick-status="absent"
                                                            title="Đánh dấu vắng mặt">
                                                        <i class="bi bi-x-lg"></i>
                                                    </button>
                                                </span>
                                            </div>
                                        @endforeach
                                    </div>

                                    <div class="form-text">
                                        Bấm nút để ghi nhanh. Hệ thống sẽ dùng lý do mặc định
                                        tương ứng với trạng thái — có thể sửa lại trong form đầy đủ bên dưới.
                                    </div>
                                </div>
                            @endif

                            <details @if ($pendingMembers->isEmpty()) open @endif>
                                <summary class="small fw-medium">
                                    <i class="bi bi-pencil-square me-1"></i>Form đầy đủ (chọn trạng thái &amp; lý do)
                                </summary>

                                <form method="POST" action="{{ route('organization.attendance.records.manual', $session) }}"
                                      id="sap-manual-form"
                                      class="mt-2">
                                    @csrf

                                    <div class="mb-2">
                                        <label class="form-label small fw-medium" for="sap-manual-member">Thành viên</label>
                                        <select name="member_id" id="sap-manual-member" class="form-select form-select-sm" required>
                                            <option value="">— Chọn thành viên —</option>
                                            @foreach ($session->records()->with('member')->get() as $record)
                                                @if ($record->member)
                                                    <option value="{{ $record->member->getKey() }}">
                                                        {{ $record->member->full_name }} ({{ $record->member->member_code }})
                                                    </option>
                                                @endif
                                            @endforeach
                                        </select>
                                    </div>

                                    <div class="row g-2">
                                        <div class="col-5">
                                            <select name="status" id="sap-manual-status" class="form-select form-select-sm" required>
                                                <option value="present">Chuyên cần</option>
                                                <option value="late">Đi muộn</option>
                                                <option value="absent">Vắng mặt</option>
                                                <option value="excused">Được miễn</option>
                                            </select>
                                        </div>
                                        <div class="col-7">
                                            <input type="text" name="reason" class="form-control form-control-sm"
                                                   placeholder="Lý do (bắt buộc)*" required maxlength="500">
                                        </div>
                                    </div>

                                    <button type="submit" class="btn btn-primary btn-sm mt-2">
                                        <i class="bi bi-check-lg me-1"></i>Ghi điểm danh
                                    </button>
                                </form>
                            </details>
                        @else
                            <p class="small text-muted mb-0">Bạn không có quyền điểm danh thủ công.</p>
                        @endcan
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script type="module">
        window.sapQrLive?.({
            endpoint: @json($qrEndpoint),
            ttlEndpoint: @json($qrTtlEndpoint ?? null),
            ttlSeconds: {{ (int) $session->qr_ttl_seconds }},
        });

        // ---------------------------------------------------------------
        // ĐIỂM DANH THỦ CÔNG — bấm 1 chạm
        // ---------------------------------------------------------------
        // Nút nhanh điền sẵn thành viên + trạng thái vào form đầy đủ, sau
        // đó gửi đi. Lý do được đặt sẵn theo trạng thái (bắt buộc theo
        // quy tắc của hệ thống) và vẫn có thể sửa tay.
        const manualForm = document.getElementById('sap-manual-form');
        const memberSelect = document.getElementById('sap-manual-member');
        const statusSelect = document.getElementById('sap-manual-status');
        const reasonInput = manualForm?.querySelector('input[name="reason"]');
        const manualDetails = manualForm?.closest('details');

        const QUICK_REASONS = {
            present: 'Điểm danh trực tiếp tại lớp bởi giảng viên.',
            late: 'Điểm danh trực tiếp tại lớp bởi giảng viên (đi muộn).',
            absent: 'Đánh dấu vắng mặt bởi giảng viên.',
            excused: 'Được miễn điểm danh theo xác nhận của giảng viên.',
        };

        document.querySelectorAll('.sap-manual-quick-item').forEach((item) => {
            item.querySelectorAll('[data-quick-status]').forEach((button) => {
                button.addEventListener('click', () => {
                    if (! manualForm || ! memberSelect || ! statusSelect) return;

                    const memberId = item.dataset.memberId;
                    const status = button.dataset.quickStatus;

                    memberSelect.value = memberId;
                    statusSelect.value = status;

                    if (reasonInput) {
                        reasonInput.value = QUICK_REASONS[status] ?? QUICK_REASONS.present;
                    }

                    if (manualDetails) manualDetails.open = true;

                    manualForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    reasonInput?.focus();
                });
            });
        });
    </script>
@endpush
