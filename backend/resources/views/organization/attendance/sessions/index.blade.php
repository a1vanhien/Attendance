@extends('layouts.app')

@section('title', 'Phiên điểm danh')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Phiên điểm danh</h1>
            <p class="text-muted small mb-0">Quản lý các phiên điểm danh bằng QR và thủ công.</p>
        </div>

        @can('attendance.sessions.create')
            <button type="button" class="btn btn-primary btn-sm"
                    data-bs-toggle="modal"
                    data-bs-target="#sap-session-modal">
                <i class="bi bi-plus-lg me-1"></i>Tạo phiên
            </button>
        @endcan
    </div>

    <div class="sap-card">
        <div class="sap-card-header">
            <form method="GET" class="row g-2 flex-grow-1" style="max-width: 900px;">
                <div class="col-md-3">
                    <input type="search" name="search" value="{{ request('search') }}"
                           class="form-control form-control-sm" placeholder="Tìm tên hoặc mã phiên...">
                </div>
                <div class="col-md-3">
                    <select name="class_id" class="form-select form-select-sm">
                        <option value="">Tất cả lớp</option>
                        @foreach ($classes as $classroom)
                            <option value="{{ $classroom->getKey() }}" @selected((int) request('class_id') === $classroom->getKey())>
                                {{ $classroom->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Tất cả trạng thái</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>
                                {{ \App\Services\Attendance\AttendanceSessionService::statusLabel($status) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <input type="date" name="date" value="{{ request('date') }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <button class="btn btn-sm btn-primary w-100" type="submit">
                        <i class="bi bi-funnel me-1"></i>Lọc
                    </button>
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Mã phiên</th>
                        <th>Tiêu đề</th>
                        <th>Lớp</th>
                        <th>Thời gian</th>
                        <th>Phương thức</th>
                        <th>Trạng thái</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sessions as $session)
                        <tr>
                            <td><code class="small">{{ $session->session_code }}</code></td>
                            <td class="fw-medium">{{ $session->title }}</td>
                            <td class="small text-muted">{{ $session->class?->name ?? '—' }}</td>
                            <td class="small text-muted">
                                {{ $session->session_date?->format('d/m/Y') }}<br>
                                <span class="text-muted">
                                    {{ $session->start_time?->format('H:i') }}
                                    @if ($session->end_time)
                                        – {{ $session->end_time->format('H:i') }}
                                    @endif
                                </span>
                            </td>
                            <td>
                                @foreach ($session->allowed_methods as $method)
                                    <span class="badge text-bg-light border me-1">{{ $method }}</span>
                                @endforeach
                            </td>
                            <td>
                                @php
                                    $tone = match ($session->status) {
                                        'open' => 'text-bg-success',
                                        'scheduled' => 'text-bg-info',
                                        'closed' => 'text-bg-secondary',
                                        default => 'text-bg-danger',
                                    };
                                @endphp
                                <span class="badge {{ $tone }}">
                                    {{ \App\Services\Attendance\AttendanceSessionService::statusLabel($session->status) }}
                                </span>
                            </td>
                            <td class="text-end">
                                <x-action-menu id="session-{{ $session->id }}">
                                    <a class="dropdown-item"
                                       href="{{ route('organization.attendance.sessions.show', $session) }}">
                                        <i class="bi bi-eye me-2"></i>Chi tiết
                                    </a>

                                    @if ($session->status === 'open')
                                        <a class="dropdown-item"
                                           href="{{ route('organization.attendance.live.index', $session) }}">
                                            <i class="bi bi-qr-code me-2"></i>Màn hình QR động
                                        </a>
                                    @endif

                                    @can('attendance.sessions.update')
                                        {{-- Sửa: mở POPUP (modal) — không rời trang danh sách. --}}
                                        <button class="dropdown-item" type="button"
                                                data-session-edit
                                                data-session="{{ json_encode([
                                                    'id' => $session->id,
                                                    'title' => $session->title,
                                                    'class_id' => $session->class_id,
                                                    'session_date' => $session->session_date?->format('Y-m-d'),
                                                    'start_time' => $session->start_time?->format('Y-m-d\TH:i'),
                                                    'end_time' => $session->end_time?->format('Y-m-d\TH:i'),
                                                    'late_after_minutes' => $session->late_after_minutes,
                                                    'qr_ttl_seconds' => $session->qr_ttl_seconds,
                                                    'allowed_methods' => $session->allowed_methods ?? [],
                                                    'gps_radius_m' => $session->gps_radius_m,
                                                    'gps_latitude' => $session->gps_latitude,
                                                    'gps_longitude' => $session->gps_longitude,
                                                ], JSON_HEX_APOS | JSON_HEX_QUOT) }}">
                                            <i class="bi bi-pencil me-2"></i>Sửa
                                        </button>
                                    @endcan
                                </x-action-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">Chưa có phiên điểm danh nào.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($sessions->hasPages())
            <div class="sap-card-body border-top">
                {{ $sessions->links() }}
            </div>
        @endif
    </div>

    @can('attendance.sessions.create')
        {{-- ============ MODAL: TẠO / SỬA PHIÊN ĐIỂM DANH (POPUP) ============ --}}
        @include('organization.attendance.sessions.partials.form-modal')
    @endcan
@endsection

@push('scripts')
    @include('organization.attendance.sessions.partials.form-script')

    <script type="module">
        // ---------------------------------------------------------------
        // MODAL TẠO / SỬA PHIÊN ĐIỂM DANH (POPUP)
        // ---------------------------------------------------------------
        const sessionModal = document.getElementById('sap-session-modal');
        const sessionForm = document.getElementById('sap-session-form');
        const sessionTitle = document.getElementById('sap-session-modal-label');
        const sessionSubmit = document.getElementById('sap-session-submit');
        const sessionMethodEl = document.getElementById('sap-session-method');

        const sessionTitleInput = document.getElementById('title');
        const sessionClassEl = document.getElementById('class_id');
        const sessionDateEl = document.getElementById('session_date');
        const sessionStartEl = document.getElementById('start_time');
        const sessionEndEl = document.getElementById('end_time');
        const sessionLateEl = document.getElementById('late_after_minutes');
        const sessionQrTtlEl = document.getElementById('qr_ttl_seconds');
        const sessionLatEl = document.getElementById('gps_latitude');
        const sessionLonEl = document.getElementById('gps_longitude');
        const sessionRadiusInput = document.getElementById('gps_radius_m');
        const sessionRadiusSlider = document.getElementById('sap-session-radius-slider');
        const sessionRadiusValue = document.getElementById('sap-session-radius-value');
        const sessionMapEl = document.getElementById('sap-session-map');

        const sessionDefaultRadius = @json((int) config('attendance.geofence.default_radius_m'));
        const sessionDefaultLate = @json((int) config('attendance.session.default_late_after_minutes'));
        const sessionDefaultQrTtl = @json((int) config('attendance.qr.ttl_seconds'));

        const resetSessionForm = () => {
            if (sessionForm) {
                // KHÔNG dùng `form.reset()`: sau khi gán `_method = PUT`, thuộc tính
                // `value` của input ẩn cũng bị đổi → `reset()` sẽ khôi phục "PUT".
                sessionForm.action = sessionModal?.dataset.storeUrl || '';
            }

            if (sessionMethodEl) sessionMethodEl.value = '';
            if (sessionTitleInput) sessionTitleInput.value = '';
            if (sessionClassEl) sessionClassEl.value = '';
            if (sessionDateEl) sessionDateEl.value = new Date().toISOString().slice(0, 10);
            if (sessionStartEl) sessionStartEl.value = '';
            if (sessionEndEl) sessionEndEl.value = '';
            if (sessionLateEl) sessionLateEl.value = sessionDefaultLate;
            if (sessionQrTtlEl) sessionQrTtlEl.value = sessionDefaultQrTtl;
            if (sessionLatEl) sessionLatEl.value = '';
            if (sessionLonEl) sessionLonEl.value = '';
            if (sessionRadiusInput) sessionRadiusInput.value = sessionDefaultRadius;
            if (sessionRadiusSlider) sessionRadiusSlider.value = sessionDefaultRadius;
            if (sessionRadiusValue) sessionRadiusValue.textContent = sessionDefaultRadius + ' m';

            // Bỏ tick các phương thức điểm danh.
            document.querySelectorAll('#sap-session-form input[name="allowed_methods[]"]').forEach((checkbox) => {
                checkbox.checked = false;
            });

            const startNowEl = document.getElementById('start_now');

            if (startNowEl) startNowEl.checked = false;

            if (sessionTitle) sessionTitle.textContent = 'Tạo phiên điểm danh';
            if (sessionSubmit) sessionSubmit.innerHTML = '<i class="bi bi-check-lg me-1"></i>Tạo phiên';
        };

        // Nút "Sửa" trong menu → mở modal (popup) thay vì rời trang.
        document.querySelectorAll('[data-session-edit]').forEach((button) => {
            button.addEventListener('click', () => {
                if (! sessionModal) {
                    return;
                }

                const instance = window.bootstrap?.Modal?.getOrCreateInstance(sessionModal);

                instance?.show(button);
            });
        });

        sessionModal?.addEventListener('show.bs.modal', (event) => {
            const trigger = event.relatedTarget;

            resetSessionForm();

            if (! trigger?.dataset.session) {
                return;
            }

            let data;

            try {
                data = JSON.parse(trigger.dataset.session);
            } catch (error) {
                return;
            }

            const template = sessionModal.dataset.updateUrlTemplate || '';

            if (sessionForm) {
                sessionForm.action = template.replace('__SESSION_ID__', data.id);
            }

            if (sessionMethodEl) sessionMethodEl.value = 'PUT';
            if (sessionTitleInput) sessionTitleInput.value = data.title ?? '';
            if (sessionClassEl) sessionClassEl.value = data.class_id ?? '';
            if (sessionDateEl) sessionDateEl.value = data.session_date ?? '';
            if (sessionStartEl) sessionStartEl.value = data.start_time ?? '';
            if (sessionEndEl) sessionEndEl.value = data.end_time ?? '';
            if (sessionLateEl) sessionLateEl.value = data.late_after_minutes ?? sessionDefaultLate;
            if (sessionQrTtlEl) sessionQrTtlEl.value = data.qr_ttl_seconds ?? sessionDefaultQrTtl;
            if (sessionLatEl) sessionLatEl.value = data.gps_latitude ?? '';
            if (sessionLonEl) sessionLonEl.value = data.gps_longitude ?? '';

            const radius = data.gps_radius_m ?? sessionDefaultRadius;

            if (sessionRadiusInput) sessionRadiusInput.value = radius;
            if (sessionRadiusSlider) sessionRadiusSlider.value = radius;
            if (sessionRadiusValue) sessionRadiusValue.textContent = Number(radius).toLocaleString('vi-VN') + ' m';

            // Tick lại các phương thức điểm danh.
            const methods = data.allowed_methods ?? [];

            document.querySelectorAll('#sap-session-form input[name="allowed_methods[]"]').forEach((checkbox) => {
                checkbox.checked = methods.includes(checkbox.value);
            });

            if (sessionTitle) sessionTitle.textContent = 'Sửa phiên — ' + (data.title ?? '');
            if (sessionSubmit) sessionSubmit.innerHTML = '<i class="bi bi-check-lg me-1"></i>Lưu thay đổi';
        });

        // Bản đồ trong modal cần tính lại kích thước sau khi hiển thị.
        sessionModal?.addEventListener('shown.bs.modal', () => {
            const map = sessionMapEl;

            if (! map) {
                return;
            }

            if (map._map) {
                map._map.invalidateSize();
            } else {
                map.setPicker?.(
                    parseFloat(sessionLatEl?.value) || 0,
                    parseFloat(sessionLonEl?.value) || 0,
                    Number(sessionRadiusInput?.value) || 0,
                );
            }
        });
    </script>
@endpush
