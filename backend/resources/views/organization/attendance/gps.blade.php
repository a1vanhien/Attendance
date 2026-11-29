@extends('layouts.app')

@section('title', 'Điểm danh bằng GPS')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Điểm danh bằng vị trí GPS</h1>
            <p class="text-muted small mb-0">
                Bản đồ cho bạn biết chính xác vị trí hiện tại so với vùng điểm danh được phép.
            </p>
        </div>

        <span class="badge text-bg-light border" id="sap-gps-status">Chưa lấy vị trí</span>
    </div>

    @if ($fences->isEmpty())
        <div class="alert alert-warning d-flex gap-3 align-items-start">
            <i class="bi bi-exclamation-triangle-fill fs-4"></i>
            <div>
                <strong>Tổ chức chưa cấu hình vị trí điểm danh.</strong>
                Vui lòng liên hệ quản trị viên để thêm địa điểm (geo fence) trước khi điểm danh.
            </div>
        </div>
    @endif

    <div class="row g-3">
        {{-- ---------------- Bản đồ ---------------- --}}
        <div class="col-12 col-xl-7">
            <div class="sap-card h-100">
                <div class="sap-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h2 class="sap-card-title mb-0">
                        <i class="bi bi-map me-1"></i>Bản đồ vị trí
                    </h2>

                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn btn-sm btn-outline-primary" type="button" id="sap-gps-locate">
                            <i class="bi bi-crosshair me-1"></i>Lấy vị trí của tôi
                        </button>
                        <button class="btn btn-sm btn-outline-secondary" type="button" id="sap-gps-focus" disabled>
                            <i class="bi bi-zoom-in me-1"></i>Phóng to vị trí tôi
                        </button>
                    </div>
                </div>

                <div class="sap-card-body">
                    <geo-map id="sap-gps-map"
                             height="440px"
                             center-lat="{{ $fences->first()?->latitude ?? 10.8231 }}"
                             center-lon="{{ $fences->first()?->longitude ?? 106.6297 }}"
                             fences="{{ json_encode($fences->map(fn ($f) => [
                                 'name' => $f->name,
                                 'latitude' => (float) $f->latitude,
                                 'longitude' => (float) $f->longitude,
                                 'radius_m' => (int) $f->radius_m,
                                 'is_default' => (bool) $f->is_default,
                             ])->values()) }}"></geo-map>

                    <div class="d-flex flex-wrap gap-3 mt-3 small text-muted">
                        <span><i class="bi bi-circle-fill me-1" style="color:#2563eb"></i>Vùng điểm danh (mặc định)</span>
                        <span><i class="bi bi-circle-fill me-1" style="color:#38bdf8"></i>Vùng điểm danh (khác)</span>
                        <span><i class="bi bi-record-circle-fill me-1" style="color:#f59e0b"></i>Sai số GPS</span>
                        <span><i class="bi bi-geo-alt-fill me-1" style="color:#2563eb"></i>Vị trí của bạn</span>
                    </div>

                    <div class="alert alert-info d-none mt-3 mb-0 small" id="sap-gps-hint">
                        <i class="bi bi-info-circle me-1"></i>
                        <span id="sap-gps-hint-text"></span>
                    </div>
                </div>
            </div>
        </div>

        {{-- ---------------- Thông tin & hành động ---------------- --}}
        <div class="col-12 col-xl-5">
            <div class="sap-card mb-3">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Kết quả kiểm tra</h2>
                </div>

                <div class="sap-card-body">
                    <div class="sap-gps-readout">
                        <div class="sap-gps-metric">
                            <span class="sap-gps-label">Khoảng cách</span>
                            <strong class="sap-gps-value" id="sap-gps-distance">—</strong>
                        </div>
                        <div class="sap-gps-metric">
                            <span class="sap-gps-label">Độ chính xác</span>
                            <strong class="sap-gps-value" id="sap-gps-accuracy">—</strong>
                        </div>
                        <div class="sap-gps-metric">
                            <span class="sap-gps-label">Vị trí</span>
                            <strong class="sap-gps-value small" id="sap-gps-coords">—</strong>
                        </div>
                    </div>

                    <div class="alert d-none mt-3 mb-0 small" id="sap-gps-result"></div>

                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <button class="btn btn-primary btn-sm" type="button" id="sap-gps-locate-2">
                            <i class="bi bi-geo-alt me-1"></i>Lấy vị trí
                        </button>
                        <button class="btn btn-success btn-sm" type="button" id="sap-gps-submit" disabled>
                            <i class="bi bi-check2-circle me-1"></i>Điểm danh
                        </button>
                    </div>

                    <p class="small text-muted mt-3 mb-0">
                        @if ($fences->isNotEmpty())
                            Yêu cầu độ chính xác tối đa
                            <strong>{{ max((int) config('attendance.geofence.max_accuracy_m', 50), (int) $fences->max('max_accuracy_m')) }}m</strong>
                            (theo vùng điểm danh).
                        @else
                            Yêu cầu độ chính xác tối đa {{ $maxAccuracy }}m.
                        @endif
                        Vị trí giả lập (mock location / emulator) sẽ bị từ chối.
                    </p>
                </div>
            </div>

            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Phiên đang mở</h2>
                </div>

                <div class="sap-card-body">
                    <label class="form-label small fw-medium" for="sap-gps-session">Chọn phiên điểm danh</label>
                    <select class="form-select form-select-sm" id="sap-gps-session">
                        <option value="">— Chọn phiên —</option>
                        @foreach ($openSessions as $session)
                            <option value="{{ $session->id }}"
                                    data-latitude="{{ $session->gps_latitude }}"
                                    data-longitude="{{ $session->gps_longitude }}"
                                    data-radius="{{ (int) $session->gps_radius_m }}"
                                    data-title="{{ $session->title }}">
                                {{ $session->title }} ({{ $session->session_code }})
                            </option>
                        @endforeach
                    </select>

                    @forelse ($openSessions as $session)
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <div>
                                <span class="fw-medium">{{ $session->title }}</span><br>
                                <small class="text-muted">
                                    Mã {{ $session->session_code }}
                                    · {{ $session->session_date?->format('d/m/Y') }}
                                    · {{ $session->start_time?->format('H:i') }}
                                    @if (in_array('gps', $session->allowed_methods, true))
                                        <span class="badge text-bg-info ms-1">Cho phép GPS</span>
                                    @else
                                        <span class="badge text-bg-secondary ms-1">Không cho phép GPS</span>
                                    @endif
                                    @if ($session->gps_latitude !== null)
                                        <span class="badge text-bg-primary ms-1">
                                            <i class="bi bi-geo-alt-fill me-1"></i>Vị trí riêng ({{ (int) $session->gps_radius_m }}m)
                                        </span>
                                    @endif
                                </small>
                            </div>
                            <span class="badge text-bg-success">Đang mở</span>
                        </div>
                    @empty
                        <p class="text-muted small mb-0">Hiện chưa có phiên điểm danh nào đang mở.</p>
                    @endforelse

                    <hr>

                    <h3 class="h6 fw-semibold">Thông tin của bạn</h3>
                    <ul class="list-unstyled small text-muted mb-0">
                        <li>Mã thành viên: <strong>{{ $member->member_code }}</strong></li>
                        <li>Họ tên: <strong>{{ $member->full_name }}</strong></li>
                        <li>Vai trò: <strong>{{ $member->role?->name ?? '—' }}</strong></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    @php
        $gpsFencesJson = json_encode(
            $fences->map(fn ($f): array => [
                'name' => $f->name,
                'latitude' => (float) $f->latitude,
                'longitude' => (float) $f->longitude,
                'radius_m' => (int) $f->radius_m,
                'is_default' => (bool) $f->is_default,
            ])->values(),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    @endphp
    <script type="module">
        const orgFences = {!! $gpsFencesJson !!};
        const locateEndpoint = @json(route('organization.attendance.member.gps.verify'));
        const checkInEndpoint = @json(route('organization.attendance.member.gps.checkin'));
        const maxAccuracy = {{ (int) max((int) config('attendance.geofence.max_accuracy_m', 50), (int) ($fences->max('max_accuracy_m') ?? 0)) }};

        const statusEl = document.getElementById('sap-gps-status');
        const distanceEl = document.getElementById('sap-gps-distance');
        const accuracyEl = document.getElementById('sap-gps-accuracy');
        const coordsEl = document.getElementById('sap-gps-coords');
        const resultEl = document.getElementById('sap-gps-result');
        const hintEl = document.getElementById('sap-gps-hint');
        const hintTextEl = document.getElementById('sap-gps-hint-text');
        const locateBtn = document.getElementById('sap-gps-locate');
        const locateBtn2 = document.getElementById('sap-gps-locate-2');
        const focusBtn = document.getElementById('sap-gps-focus');
        const submitBtn = document.getElementById('sap-gps-submit');
        const sessionEl = document.getElementById('sap-gps-session');
        const mapEl = document.getElementById('sap-gps-map');

        let currentPosition = null;

        // Vùng điểm danh riêng của phiên đang chọn (nếu có).
        let sessionTarget = null;

        function setStatus(message, tone = 'text-bg-light') {
            statusEl.className = 'badge ' + tone;
            statusEl.textContent = message;
        }

        function setHint(message) {
            if (! message) {
                hintEl.classList.add('d-none');

                return;
            }

            hintTextEl.textContent = message;
            hintEl.classList.remove('d-none');
        }

        function setResult(message, tone = 'info') {
            if (! message) {
                resultEl.classList.add('d-none');

                return;
            }

            resultEl.className = 'alert alert-' + tone + ' mt-3 mb-0 small';
            resultEl.innerHTML = '<i class="bi bi-info-circle me-1"></i>' + message;
        }

        function setReadout(position, data) {
            distanceEl.textContent = window.sapGeolocation.formatDistance(data?.distance_m);
            accuracyEl.textContent = data?.accuracy_m !== null && data?.accuracy_m !== undefined
                ? Math.round(data.accuracy_m) + ' m'
                : '—';
            coordsEl.textContent = position.latitude.toFixed(6) + ', ' + position.longitude.toFixed(6);
        }

        /**
         * Vẽ vị trí người dùng + đường nối tới vùng điểm danh gần nhất.
         */
        function renderMap(position, data) {
            if (! mapEl?.setUser) {
                return;
            }

            mapEl.setUser({
                latitude: position.latitude,
                longitude: position.longitude,
                accuracy: position.accuracy,
                label: 'Vị trí của bạn (±' + Math.round(position.accuracy) + 'm)',
            });

            // Ưu tiên vùng riêng của phiên nếu đang chọn phiên đó.
            if (sessionTarget) {
                mapEl.setRoute(
                    { latitude: sessionTarget.latitude, longitude: sessionTarget.longitude },
                    data?.distance_m ?? 0,
                );

                return;
            }

            // Đường nối tới vùng điểm danh mà server đã xác định.
            const hasFence = data?.fence_latitude !== null && data?.fence_latitude !== undefined;

            if (hasFence) {
                mapEl.setRoute(
                    { latitude: Number(data.fence_latitude), longitude: Number(data.fence_longitude) },
                    data?.distance_m ?? 0,
                );
            }
        }

        async function locate() {
            locateBtn.disabled = true;
            locateBtn2.disabled = true;
            submitBtn.disabled = true;
            focusBtn.disabled = true;
            setStatus('Đang lấy vị trí...', 'text-bg-info');
            setResult(null);
            setHint('Đang xác định vị trí của bạn qua GPS…');

            try {
                const position = await window.sapGeolocation.getCurrentPosition();

                currentPosition = position;

                const inspection = window.sapGeolocation.inspectPosition(position);

                if (inspection.isMocked) {
                    setStatus('Vị trí giả lập', 'text-bg-danger');
                    setResult(inspection.reason, 'danger');
                    setHint('Bạn đang dùng vị trí giả lập nên không thể điểm danh. Hãy tắt chế độ mô phỏng vị trí của trình duyệt rồi thử lại.');
                    distanceEl.textContent = '—';
                    accuracyEl.textContent = '—';

                    return;
                }

                const response = await window.axios.post(locateEndpoint, {
                    session_id: sessionEl?.value ? Number(sessionEl.value) : null,
                    latitude: position.latitude,
                    longitude: position.longitude,
                    accuracy: position.accuracy,
                    timestamp: position.timestamp,
                    is_mocked: position.is_mocked,
                    is_emulator: position.is_emulator,
                });

                const data = response.data.data;

                setReadout(position, data);
                renderMap(position, data);
                focusBtn.disabled = false;

                if (response.data.success) {
                    setStatus('Vị trí hợp lệ', 'text-bg-success');
                    setResult(response.data.message, 'success');
                    setHint(
                        sessionTarget
                            ? 'Bạn đang ở trong vùng điểm danh riêng của phiên "' + sessionTarget.title + '". Bạn có thể điểm danh ngay.'
                            : 'Bạn đang ở trong vùng điểm danh "' + (data.fence_name ?? '') + '". Bạn có thể điểm danh ngay.'
                    );
                    submitBtn.disabled = false;
                } else {
                    setStatus('Ngoài vùng điểm danh', 'text-bg-warning');
                    setResult(response.data.message, 'warning');
                    setHint('Hãy di chuyển gần vùng điểm danh hơn rồi bấm "Lấy vị trí" lại. Vòng tròn màu xanh trên bản đồ là vùng được phép điểm danh.');
                    submitBtn.disabled = true;
                }
            } catch (error) {
                const message = error?.response?.data?.message
                    ?? error?.message
                    ?? 'Không lấy được vị trí.';

                setStatus('Lỗi vị trí', 'text-bg-danger');
                setResult(message, 'danger');
                setHint('Hãy kiểm tra: (1) trình duyệt có được cấp quyền vị trí không, (2) GPS của thiết bị đã bật chưa, (3) bạn có đang ở nơi kín gió không.');
                window.sapToast?.(message, 'error');
            } finally {
                locateBtn.disabled = false;
                locateBtn2.disabled = false;
            }
        }

        async function checkIn() {
            if (! currentPosition) {
                window.sapToast?.('Vui lòng lấy vị trí trước khi điểm danh.', 'warning');

                return;
            }

            const sessionId = sessionEl?.value;

            if (! sessionId) {
                window.sapToast?.('Vui lòng chọn phiên điểm danh.', 'warning');

                return;
            }

            submitBtn.disabled = true;
            setStatus('Đang điểm danh...', 'text-bg-info');

            try {
                const response = await window.axios.post(checkInEndpoint, {
                    session_id: Number(sessionId),
                    latitude: currentPosition.latitude,
                    longitude: currentPosition.longitude,
                    accuracy: currentPosition.accuracy,
                    timestamp: currentPosition.timestamp,
                    is_mocked: currentPosition.is_mocked,
                    is_emulator: currentPosition.is_emulator,
                });

                setStatus('Thành công', 'text-bg-success');
                setResult(response.data.message, 'success');
                window.sapToast?.(response.data.message, 'success');
            } catch (error) {
                const message = error?.response?.data?.message ?? 'Điểm danh không thành công.';

                setStatus('Thất bại', 'text-bg-danger');
                setResult(message, 'danger');
                window.sapToast?.(message, 'error');
                submitBtn.disabled = false;
            }
        }

        locateBtn?.addEventListener('click', locate);
        locateBtn2?.addEventListener('click', locate);
        focusBtn?.addEventListener('click', () => mapEl?.focusUser());
        submitBtn?.addEventListener('click', checkIn);

        // Đổi phiên -> cập nhật vùng điểm danh hiển thị trên bản đồ.
        sessionEl?.addEventListener('change', () => {
            const option = sessionEl.selectedOptions?.[0];
            const lat = parseFloat(option?.dataset?.latitude);
            const lon = parseFloat(option?.dataset?.longitude);
            const radius = Number(option?.dataset?.radius) || 0;

            if (Number.isFinite(lat) && Number.isFinite(lon) && radius > 0) {
                sessionTarget = {
                    latitude: lat,
                    longitude: lon,
                    radius_m: radius,
                    title: option.dataset.title ?? '',
                };

                // Vẽ vùng riêng của phiên (đè lên các vùng của tổ chức).
                mapEl?.setFences?.([{
                    name: sessionTarget.title || 'Vị trí của phiên',
                    latitude: lat,
                    longitude: lon,
                    radius_m: radius,
                    is_default: true,
                }]);

                setHint('Phiên "' + sessionTarget.title + '" có vị trí điểm danh riêng (' + radius + 'm). Bấm "Lấy vị trí" để kiểm tra.');

                return;
            }

            sessionTarget = null;

            // Quay lại các vùng điểm danh của tổ chức.
            mapEl?.setFences?.(orgFences);

            setHint('Phiên này dùng vùng điểm danh đã cấu hình của tổ chức.');
        });

        // Tự lấy vị trí khi vào trang (nếu trình duyệt cho phép).
        window.setTimeout(() => {
            if (navigator.permissions?.query) {
                navigator.permissions.query({ name: 'geolocation' }).then((permission) => {
                    if (permission.state === 'granted') {
                        locate();
                    } else {
                        setHint('Bấm "Lấy vị trí của tôi" để hệ thống xác định vị trí của bạn trên bản đồ.');
                    }
                }).catch(() => {});
            }
        }, 600);
    </script>
@endpush
