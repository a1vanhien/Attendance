@extends('layouts.app')

@section('title', 'Điểm danh — '.$session->title)

@section('content')
    @php
        $needsGps = in_array('gps', $methods, true);
        $needsFace = in_array('face', $methods, true);
        $needsQr = in_array('qr', $methods, true);
        $needsManual = ! $needsGps && ! $needsFace && ! $needsQr;
    @endphp

    @if ($alreadyCheckedIn)
        {{-- ============ ĐÃ ĐIỂM DANH — không mở camera, không điểm danh lại ============ --}}
        <div class="sap-checkin-done">
            <div class="sap-checkin-done-card">
                <div class="sap-checkin-done-icon">
                    <i class="bi bi-check-lg"></i>
                </div>

                <h1 class="sap-checkin-done-title">Bạn đã điểm danh phiên này</h1>

                <p class="sap-checkin-done-session">{{ $session->title }}</p>

                <div class="sap-checkin-done-meta">
                    <span class="sap-checkin-done-chip
                        @if ($record?->status === 'late') is-late @endif">
                        @if ($record?->status === 'late')
                            <i class="bi bi-clock-history"></i> Đi muộn
                        @else
                            <i class="bi bi-person-check-fill"></i> Chuyên cần
                        @endif
                    </span>

                    <span class="sap-checkin-done-chip">
                        <i class="bi bi-calendar-event"></i>
                        {{ $checkedInAt?->format('d/m/Y H:i') ?? '—' }}
                    </span>

                    <span class="sap-checkin-done-chip">
                        <i class="bi bi-upc-scan"></i>
                        {{ $session->session_code }}
                    </span>
                </div>

                <p class="sap-checkin-done-note">
                    Mỗi phiên chỉ ghi nhận một lần điểm danh. Bạn không cần làm gì thêm.
                </p>

                <a class="btn btn-primary btn-lg w-100" href="{{ route('member.portal.index') }}">
                    <i class="bi bi-house-door me-1"></i>Về cổng thành viên
                </a>
            </div>
        </div>
    @else
    {{-- ============================================================
         GIAO DIỆN ĐIỂM DANH: CHỈ MỘT MÀN HÌNH CAMERA
         ------------------------------------------------------------
         Không có tiêu đề, không có checklist, không có bản đồ,
         không có khối thông tin riêng. Toàn bộ giao diện là MỘT
         màn hình camera; nút trạng thái vị trí nằm LỚP PHỦ bên
         trong camera nếu phiên yêu cầu GPS.
         ============================================================ --}}

    <div class="sap-stage" id="sap-stage">
        @if ($needsFace)
            {{-- ================= Màn hình camera ================= --}}
            <div class="sap-stage-media">
                <div class="sap-scan-frame">
                    <face-capture id="sap-checkin-capture"
                                  total-samples="1"
                                  liveness-frames="20"
                                  auto-start="true"
                                  auto-capture="true"></face-capture>
                </div>

                @unless ($hasFaceTemplate)
                    <div class="sap-stage-notice" id="sap-stage-notice">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <span>
                            Bạn chưa đăng ký khuôn mặt —
                            <a href="{{ route('organization.biometric.face.index') }}">đăng ký ngay</a>
                        </span>
                    </div>
                @endunless
            </div>

            {{-- Nút trạng thái vị trí chỉ giữ làm "trạng thái" logic;
                 phần hiển thị trên camera dùng icon trong shadow DOM. --}}
            @if ($needsGps)
                <span class="d-none" id="sap-gps-state" data-state="idle"></span>
            @endif
        @elseif ($needsGps)
            {{-- ================= Phiên chỉ cần GPS ================= --}}
            <div class="sap-stage-media">
                <div class="sap-scan-frame sap-scan-frame-plain">
                    <div class="sap-stage-panel">
                        <div class="sap-gps-check" id="sap-gps-state" data-state="idle">
                            <i class="bi bi-geo-alt" id="sap-gps-state-icon"></i>
                        </div>

                        <strong class="d-block mt-3" id="sap-gps-state-text">Chưa kiểm tra vị trí</strong>
                        <span class="small text-muted" id="sap-gps-state-hint">
                            @if ($target)
                                Vùng: {{ $target['name'] }} · bán kính {{ (int) $target['radius_m'] }}m
                            @else
                                Phiên này yêu cầu kiểm tra vị trí nhưng chưa cấu hình vùng điểm danh.
                            @endif
                        </span>

                        <div class="sap-gps-numbers d-none mt-3" id="sap-gps-numbers">
                            <span>Cách trung tâm <strong id="sap-checkin-distance">—</strong></span>
                            <span>Độ chính xác <strong id="sap-checkin-accuracy">—</strong></span>
                        </div>

                        <button class="btn btn-outline-primary btn-sm mt-3" type="button" id="sap-checkin-locate">
                            <i class="bi bi-crosshair me-1"></i>Lấy vị trí
                        </button>
                    </div>
                </div>
            </div>
        @else
            {{-- ================= Phiên điểm danh thủ công ================= --}}
            <div class="sap-stage-media">
                <div class="sap-scan-frame sap-scan-frame-plain">
                    <div class="sap-stage-panel">
                        <i class="bi bi-person-check fs-1 text-muted"></i>
                        <strong class="d-block mt-2">Điểm danh thủ công</strong>
                        <span class="small text-muted">Phiên này do giảng viên điểm danh.</span>
                    </div>
                </div>
            </div>
        @endif
    </div>

    {{-- ================= Thanh trạng thái dính đáy màn hình ================= --}}
    <div class="sap-checkin-actionbar">
        <div class="sap-checkin-actionbar-inner">
            {{-- Thông báo lỗi/kết quả — với phiên dùng camera, thông báo
                 được hiển thị NGAY TRONG khung camera (JS đẩy vào lớp phủ). --}}
            <div class="alert d-none mb-0 small py-2 px-3" id="sap-checkin-result"></div>

            @if ($needsQr && ! $fromQr)
                <div class="alert alert-info d-flex gap-2 align-items-start py-2 px-3 mb-2 small">
                    <i class="bi bi-qr-code"></i>
                    <div>
                        <strong class="d-block">Quét mã QR của giảng viên để vào phiên</strong>
                        Mã có thời gian hiệu lực — hết hạn thì quét lại.
                    </div>
                </div>
            @endif

            {{-- Trạng thái quy trình tự động — KHÔNG cần bấm nút.
                 Với phiên dùng camera, trạng thái này hiển thị trong camera. --}}
            <div class="sap-auto-status @if ($needsFace) d-none @endif"
                 id="sap-auto-status"
                 data-state="idle">
                <span class="sap-auto-status-spinner" aria-hidden="true"></span>
                <span id="sap-auto-status-text">Đang chuẩn bị điểm danh…</span>
            </div>

            {{-- Nút chỉ hiện khi có lỗi để người dùng thử lại --}}
            <button class="btn btn-primary btn-lg w-100 d-none" type="button" id="sap-checkin-submit">
                <i class="bi bi-arrow-clockwise me-1"></i>Thử lại
            </button>
        </div>
    </div>
    @endif
@endsection

@push('scripts')
    @unless ($alreadyCheckedIn)
    <script type="module">
        const checkInEndpoint = @json(route('organization.attendance.member.checkin.session.store', $session));
        const verifyEndpoint = @json(route('organization.attendance.member.checkin.session.verify', $session));
        const needsGps = @json($needsGps);
        const needsFace = @json($needsFace);
        const needsQr = @json($needsQr);
        const redirectUrl = @json($redirectUrl);

        const submitBtn = document.getElementById('sap-checkin-submit');
        const resultEl = document.getElementById('sap-checkin-result');
        const autoStatus = document.getElementById('sap-auto-status');
        const autoStatusText = document.getElementById('sap-auto-status-text');
        const capture = document.getElementById('sap-checkin-capture');

        // Số lần tự động nhận diện lại khuôn mặt (cấu hình của tổ chức).
        const faceMaxRetries = @json((int) $faceMaxRetries);
        const faceRetryDelay = @json((int) config('attendance.face.retry_delay_ms', 1200));

        // Chữ ký của link điểm danh — có sẵn khi thành viên quét QR bằng
        // camera điện thoại. Đây là CỔNG vào phiên, không phải một bước kiểm
        // tra nên không hiện trong giao diện.
        const qrSignature = new URLSearchParams(window.location.search).get('sig');

        let currentPosition = null;
        let faceFrames = [];
        let faceSample = null;
        let submitting = false;
        let autoSubmitted = false;

        // Đếm số lần nhận diện lại khuôn mặt đã dùng.
        let faceRetryCount = 0;

        // ---------------------------------------------------------------
        // Icon SVG hiển thị TRÊN màn hình camera
        // ---------------------------------------------------------------
        const ICON_PIN = '<svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7zm0 9.5A2.5 2.5 0 0 1 9.5 9 2.5 2.5 0 0 1 12 6.5a2.5 2.5 0 0 1 0 5z"/></svg>';
        const ICON_FACE = '<svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor" aria-hidden="true"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm0 2c-3.33 0-8 1.67-8 4v2h16v-2c0-2.33-4.67-4-8-4z"/></svg>';
        const BADGE_OK = '<span class="stage-icon-badge">&#10003;</span>';
        const BADGE_NO = '<span class="stage-icon-badge">&#10007;</span>';

        function setResult(message, tone = 'info') {
            if (! resultEl) return;

            if (! message) {
                resultEl.classList.add('d-none');

                return;
            }

            // Với phiên dùng camera, thông báo đã nằm TRONG khung camera
            // nên không hiển thị thêm ở dưới (tránh trùng lặp).
            if (capture) {
                resultEl.classList.add('d-none');

                return;
            }

            resultEl.className = 'alert alert-' + tone + ' mb-0 small py-2 px-3';
            resultEl.innerHTML = '<i class="bi bi-info-circle me-1"></i>' + message;
        }

        // Thanh trạng thái ở đáy màn hình — thay cho nút "Điểm danh".
        function setAutoStatus(state, text) {
            if (autoStatus) autoStatus.dataset.state = state;
            if (autoStatusText) autoStatusText.textContent = text;

            // Nút "Thử lại" chỉ xuất hiện khi quy trình gặp lỗi.
            if (submitBtn) {
                submitBtn.classList.toggle('d-none', state !== 'error');
            }
        }

        // ---------------------------------------------------------------
        // THÔNG BÁO — luôn nằm TRONG màn hình camera khi phiên dùng camera
        // ---------------------------------------------------------------
        function setNotice(text, tone = 'info', icon = 'spinner') {
            if (capture) {
                capture.setNotice(text, tone, icon);

                return;
            }

            // Phiên không dùng camera -> hiển thị ở thanh trạng thái dưới màn hình.
            if (text) {
                setAutoStatus(tone === 'success' ? 'ok' : (tone === 'danger' ? 'error' : 'loading'), text);
            }
        }

        // ---------------------------------------------------------------
        // Trạng thái vị trí — hiển thị BOTH trong camera và trong panel
        // ---------------------------------------------------------------
        const gpsState = document.getElementById('sap-gps-state');
        const gpsStateText = document.getElementById('sap-gps-state-text');
        const gpsStateHint = document.getElementById('sap-gps-state-hint');
        const gpsNumbers = document.getElementById('sap-gps-numbers');

        let gpsStatus = 'idle';
        let gpsStatusTitle = 'Chưa kiểm tra vị trí';

        function setGpsState(state, title, hint) {
            gpsStatus = state;
            gpsStatusTitle = title;

            if (gpsState) gpsState.dataset.state = state;
            if (gpsStateText) gpsStateText.textContent = title;
            if (hint !== undefined && gpsStateHint) gpsStateHint.textContent = hint;

            // Icon vị trí ngay TRÊN khung camera.
            if (capture && needsGps) {
                const icon = state === 'ok' ? ICON_PIN + BADGE_OK : (state === 'fail' ? ICON_PIN + BADGE_NO : ICON_PIN);
                capture.mountIcon('gps', icon, state, title);
            }
        }

        // Trạng thái khuôn mặt — icon ngay trên khung camera.
        function setFaceState(state, title) {
            if (capture && needsFace) {
                const icon = state === 'ok' ? ICON_FACE + BADGE_OK : (state === 'fail' ? ICON_FACE + BADGE_NO : ICON_FACE);
                capture.mountIcon('face', icon, state, title);
            }
        }

        async function locate() {
            const btn = document.getElementById('sap-checkin-locate');

            if (btn) btn.disabled = true;

            setGpsState('loading', 'Đang kiểm tra vị trí…');
            setNotice('Đang xác minh vị trí của bạn…', 'info', 'spinner');

            try {
                const position = await window.sapGeolocation.getCurrentPosition();

                currentPosition = position;

                const inspection = window.sapGeolocation.inspectPosition(position);

                if (inspection.isMocked) {
                    setGpsState('fail', 'Vị trí không hợp lệ');
                    setNotice(inspection.reason, 'danger', 'cross');
                    setResult(inspection.reason, 'danger');

                    return;
                }

                const response = await window.axios.post(verifyEndpoint, {
                    latitude: position.latitude,
                    longitude: position.longitude,
                    accuracy: position.accuracy,
                    timestamp: position.timestamp,
                    is_mocked: position.is_mocked,
                    is_emulator: position.is_emulator,
                });

                const data = response.data.data;

                const distanceEl = document.getElementById('sap-checkin-distance');
                const accuracyEl = document.getElementById('sap-checkin-accuracy');

                if (distanceEl) {
                    distanceEl.textContent = window.sapGeolocation.formatDistance(data?.distance_m);
                }

                if (accuracyEl) {
                    accuracyEl.textContent = data?.accuracy_m != null
                        ? Math.round(data.accuracy_m) + ' m'
                        : '—';
                }

                if (gpsNumbers) gpsNumbers.classList.remove('d-none');

                if (response.data.success) {
                    const distance = data?.distance_m != null
                        ? window.sapGeolocation.formatDistance(data.distance_m)
                        : '—';
                    const accuracy = data?.accuracy_m != null
                        ? Math.round(data.accuracy_m) + 'm'
                        : '—';

                    setGpsState('ok', 'Đúng vị trí · cách ' + distance, 'Độ chính xác GPS: ' + accuracy);
                    setNotice(
                        needsFace
                            ? 'Vị trí hợp lệ (' + distance + '). Đang chờ kiểm tra khuôn mặt…'
                            : 'Vị trí hợp lệ (' + distance + '). Đang ghi điểm danh…',
                        'success',
                        'check'
                    );
                    setResult(response.data.message, 'success');
                } else {
                    setGpsState(
                        'fail',
                        response.data.code === 'ACCURACY_TOO_LOW'
                            ? 'Độ chính xác GPS chưa tốt'
                            : 'Ngoài vùng điểm danh'
                    );
                    setNotice(response.data.message, 'warning', 'warn');
                    setResult(response.data.message, 'warning');
                }
            } catch (error) {
                const message = error?.response?.data?.message ?? error?.message ?? 'Không lấy được vị trí.';
                const code = error?.response?.data?.code;

                setResult(message, 'danger');
                setNotice(message, 'danger', 'cross');

                if (code === 'OUT_OF_RANGE' || code === 'ACCURACY_TOO_LOW') {
                    setGpsState(
                        'fail',
                        code === 'OUT_OF_RANGE' ? 'Ngoài vùng điểm danh' : 'Độ chính xác GPS chưa tốt'
                    );
                } else if (code === 'MOCK_LOCATION') {
                    setGpsState('fail', 'Vị trí không hợp lệ');
                } else {
                    setGpsState('fail', 'Không lấy được vị trí');
                }
            } finally {
                if (btn) btn.disabled = false;

                tryAutoSubmit();
            }
        }

        document.getElementById('sap-checkin-locate')?.addEventListener('click', locate);

        // ---------------------------------------------------------------
        // Khuôn mặt — camera tự chụp, người dùng không cần bấm gì
        // ---------------------------------------------------------------
        if (needsFace) {
            setFaceState('idle', 'Chưa chụp khuôn mặt');
            setNotice('Đang chuẩn bị camera…', 'info', 'spinner');
        }

        capture?.addEventListener('sap:quality', (event) => {
            const quality = event.detail;

            if (quality?.ok && faceSample === null) {
                setFaceState('loading', 'Đang chụp khuôn mặt…');
            }
        });

        capture?.addEventListener('sap:samples-done', (event) => {
            faceSample = event.detail?.samples?.[0] ?? null;

            setFaceState('loading', 'Đã chụp ảnh — đang kiểm tra sống');
            setNotice('Đã chụp ảnh. Hãy chớm mắt và nghiêng đầu nhẹ…', 'info', 'spinner');
        });

        capture?.addEventListener('sap:frames', (event) => {
            faceFrames = event.detail.frames;

            setFaceState('ok', 'Khuôn mặt đã sẵn sàng');

            if (! needsGps || gpsStatus === 'ok') {
                setNotice('Đã xác minh khuôn mặt. Đang ghi điểm danh…', 'success', 'check');
            }

            tryAutoSubmit();
        });

        // Tự lấy vị trí ngay khi mở trang (điện thoại đã hỏi quyền).
        if (needsGps && ! currentPosition) {
            window.setTimeout(locate, 350);
        }

        // ---------------------------------------------------------------
        // TỰ ĐỘNG ĐIỂM DANH — không cần bấm nút
        // ---------------------------------------------------------------
        function tryAutoSubmit() {
            if (autoSubmitted || submitting) return;

            const gpsReady = ! needsGps || gpsStatus === 'ok';
            const faceReady = ! needsFace || (faceSample !== null && faceFrames.length > 0);
            const qrReady = ! needsQr || !! qrSignature;

            if (! gpsReady || ! faceReady || ! qrReady) {
                if (! qrReady && needsQr) {
                    setNotice('Phiên này yêu cầu quét mã QR của giảng viên để vào.', 'warning', 'warn');
                }

                return;
            }

            doSubmit();
        }

        /**
         * Tự động nhận diện lại khuôn mặt khi lần trước thất bại.
         *
         * Camera được khởi động lại (xoá ảnh & frame cũ) rồi tự chụp & thử
         * lại — người dùng KHÔNG cần bấm nút.
         */
        function retryFace(message) {
            if (faceRetryCount >= faceMaxRetries) {
                setNotice(
                    message + ' (đã thử ' + (faceRetryCount + 1) + ' lần)',
                    'danger',
                    'cross'
                );
                setAutoStatus('error', message);

                return;
            }

            faceRetryCount++;
            faceSample = null;
            faceFrames = [];

            setFaceState('loading', 'Đang thử lại lần ' + faceRetryCount);
            setNotice(
                message + ' Đang thử lại lần ' + faceRetryCount + '/' + faceMaxRetries + '…',
                'warning',
                'warn'
            );

            window.setTimeout(() => {
                capture?.restart();
            }, faceRetryDelay);
        }

        async function doSubmit() {
            if (submitting || autoSubmitted) return;

            if (needsQr && ! qrSignature) {
                setNotice('Phiên này yêu cầu quét mã QR. Hãy quét mã trên màn hình giảng viên bằng camera điện thoại.', 'warning', 'warn');
                window.sapToast?.('Phiên này yêu cầu quét mã QR của giảng viên.', 'warning');

                return;
            }

            submitting = true;
            autoSubmitted = true;
            if (submitBtn) submitBtn.disabled = true;
            setResult(null);
            setNotice('Đang ghi điểm danh…', 'info', 'spinner');

            const payload = { qr_signature: qrSignature };

            if (needsGps && currentPosition) {
                payload.latitude = currentPosition.latitude;
                payload.longitude = currentPosition.longitude;
                payload.accuracy = currentPosition.accuracy;
                payload.timestamp = currentPosition.timestamp;
                payload.is_mocked = currentPosition.is_mocked;
                payload.is_emulator = currentPosition.is_emulator;
            }

            if (needsFace) {
                const image = faceSample ?? capture?.snapshot();

                if (! image) {
                    submitting = false;
                    autoSubmitted = false;
                    setNotice('Chưa lấy được ảnh từ camera. Hãy bật camera rồi thử lại.', 'danger', 'cross');

                    return;
                }

                payload.image = image;
                payload.liveness_frames = faceFrames;
            }

            try {
                const response = await window.axios.post(checkInEndpoint, payload);

                setResult(response.data.message, 'success');
                setNotice('✓ Điểm danh thành công — đang về cổng thành viên…', 'success', 'check');
                window.sapToast?.(response.data.message, 'success');

                // Chuyển về cổng thành viên (KHÔNG reload trang điểm danh —
                // reload sẽ mở lại camera và có thể kích hoạt điểm danh lần 2).
                window.setTimeout(() => {
                    window.location.href = response.data?.data?.redirect_url || redirectUrl;
                }, 1800);
            } catch (error) {
                const message = error?.response?.data?.message ?? 'Điểm danh không thành công.';
                const code = error?.response?.data?.code;

                autoSubmitted = false;
                setResult(message, 'danger');

                if (code === 'ALREADY_CHECKED_IN') {
                    // Đã điểm danh phiên này rồi -> dừng mọi bước, quay về
                    // cổng thành viên. Không mở lại camera để tránh lặp.
                    setFaceState('ok', 'Đã điểm danh');
                    setNotice('✓ Bạn đã điểm danh phiên này rồi.', 'success', 'check');
                    window.sapToast?.(message, 'warning');
                    window.setTimeout(() => {
                        window.location.href = error?.response?.data?.data?.redirect_url || redirectUrl;
                    }, 1800);

                    return;
                }

                if (code === 'OUT_OF_RANGE' || code === 'ACCURACY_TOO_LOW') {
                    setGpsState('fail', 'Ngoài vùng điểm danh');
                    setNotice(message, 'danger', 'cross');
                    window.sapToast?.(message, 'error');
                } else if (code === 'FACE_NOT_MATCHED' || code === 'LIVENESS_FAILED') {
                    // Nhận diện khuôn mặt thất bại -> TỰ ĐỘNG thử lại.
                    setFaceState('fail', 'Khuôn mặt không khớp');
                    retryFace(message);
                } else if (code === 'FACE_NOT_ENROLLED') {
                    setFaceState('fail', 'Chưa đăng ký khuôn mặt');
                    setNotice(message, 'danger', 'cross');
                    window.sapToast?.(message, 'error');
                } else {
                    setNotice(message, 'danger', 'cross');
                    window.sapToast?.(message, 'error');
                }

                // AI service không khả dụng -> nói rõ đây là sự cố hệ thống,
                // không phải lỗi của người dùng.
                if (code === 'AI_UNAVAILABLE') {
                    const systemMessage =
                        'Dịch vụ nhận diện khuôn mặt đang không khả dụng. '
                        + 'Đây là sự cố hệ thống, không phải do bạn — vui lòng thử lại sau ít phút.';

                    setResult(systemMessage, 'warning');
                    setNotice(systemMessage, 'warning', 'warn');
                    setAutoStatus('error', 'Dịch vụ nhận diện khuôn mặt đang không khả dụng.');
                }
            } finally {
                submitting = false;
                if (submitBtn) submitBtn.disabled = false;
            }
        }

        // Phiên điểm danh thủ công không có bước kiểm tra nào -> ghi ngay.
        if (! needsGps && ! needsFace && ! needsQr) {
            setNotice('Đang ghi điểm danh…', 'info', 'spinner');
            window.setTimeout(tryAutoSubmit, 400);
        }

        // Nút "Thử lại" (chỉ hiện khi có lỗi) — chạy lại toàn bộ quy trình.
        submitBtn?.addEventListener('click', async () => {
            if (submitting) return;

            if (needsGps && gpsStatus !== 'ok') {
                await locate();

                return;
            }

            if (needsFace) {
                faceRetryCount = 0;
                faceSample = null;
                faceFrames = [];
                await capture?.restart();
                tryAutoSubmit();

                return;
            }

            doSubmit();
        });
    </script>
    @endunless
@endpush
