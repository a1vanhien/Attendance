@extends('layouts.app')

@section('title', 'Điểm danh — '.$session->title)

@section('content')
    @php
        $needsGps = in_array('gps', $methods, true);
        $needsFace = in_array('face', $methods, true);
        $needsManual = ! $needsGps && ! $needsFace;
    @endphp

    @if ($alreadyCheckedIn)
        {{-- ============ ĐÃ ĐIỂM DANH — không mở camera, không điểm danh lại ============ --}}
        <div class="sap-checkin-done">
            <div class="sap-checkin-done-card">
                <div class="sap-checkin-done-icon">
                    <i class="bi bi-check-lg"></i>
                </div>

                <h1 class="sap-checkin-done-title">Đã điểm danh thành công</h1>

                <p class="sap-checkin-done-session">{{ $session->title }}</p>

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
                                  detect-endpoint="{{ route('organization.biometric.face.detect') }}"
                                  auto-start="true"></face-capture>
                </div>

                @if ($pendingFaceTemplate)
                    <div class="sap-stage-notice" id="sap-stage-notice">
                        <i class="bi bi-hourglass-split"></i>
                        <span>
                            Khuôn mặt của bạn đang chờ giảng viên xác minh —
                            <a href="{{ route('organization.biometric.face.index') }}">xem trạng thái</a>
                        </span>
                    </div>
                @elseif (! $hasFaceTemplate)
                    <div class="sap-stage-notice" id="sap-stage-notice">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <span>
                            Bạn chưa đăng ký khuôn mặt —
                            <a href="{{ route('organization.biometric.face.index') }}">đăng ký ngay</a>
                        </span>
                    </div>
                @endif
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

    {{-- ================= MODAL: HỎI XÁC NHẬN KHI ĐIỀU KIỆN KHÔNG ĐẠT ================= --}}
    {{--  - Vị trí GPS không chính xác / ngoài vùng điểm danh.
         - Khuôn mặt không khớp quá N lần.
         Thành viên đồng ý -> gửi yêu cầu cho giảng viên xác nhận thủ công. --}}
    <div class="modal fade" id="sap-review-modal" tabindex="-1"
         aria-labelledby="sap-review-title" aria-hidden="true"
         data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="sap-review-title">
                        <i class="bi bi-question-circle me-1"></i>
                        <span id="sap-review-title-text">Bạn có muốn điểm danh không?</span>
                    </h5>
                </div>

                <div class="modal-body">
                    <p class="mb-0" id="sap-review-message"></p>

                    {{-- Trạng thái nhận diện khuôn mặt — hiển thị rõ mặt đã
                         khớp hay chưa, để thành viên biết chính xác tình hình. --}}
                    <div class="alert small mt-3 mb-0 d-none" id="sap-review-face-status">
                        <i class="bi bi-person-check me-1"></i>
                        <span id="sap-review-face-status-text"></span>
                    </div>

                    <div class="alert alert-warning small mt-3 mb-0 d-none" id="sap-review-fail-note">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        <span id="sap-review-fail-note-text"></span>
                    </div>
                </div>

                <div class="modal-footer">
                    {{-- Cho phép lấy vị trí mới, điền vào hồ sơ rồi gửi luôn. --}}
                    <button type="button" class="btn btn-outline-primary d-none" id="sap-review-retry-gps">
                        <i class="bi bi-arrow-clockwise me-1"></i>Xác minh lại vị trí
                    </button>
                    <button type="button" class="btn btn-outline-secondary" id="sap-review-cancel">
                        <i class="bi bi-x-lg me-1"></i>Không
                    </button>
                    <button type="button" class="btn btn-primary" id="sap-review-confirm">
                        <i class="bi bi-send me-1"></i><span id="sap-review-confirm-text">Gửi yêu cầu</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif
@endsection

@push('scripts')
    @unless ($alreadyCheckedIn)
    <script type="module">
        const checkInEndpoint = @json(route('organization.attendance.member.checkin.session.store', $session));
        const verifyEndpoint = @json(route('organization.attendance.member.checkin.session.verify', $session));
        const reviewEndpoint = @json(route('organization.attendance.member.checkin.session.request-review', $session));
        const faceSessionEndpoint = @json(route('organization.biometric.face.session'));
        const needsGps = @json($needsGps);
        const needsFace = @json($needsFace);
        const redirectUrl = @json($redirectUrl);
        // Token QR đã quét — server yêu cầu kèm khi ghi điểm danh.
        const qrToken = @json($qrToken ?? '');
        const faceReviewThreshold = @json($faceReviewThreshold);

        const submitBtn = document.getElementById('sap-checkin-submit');
        const resultEl = document.getElementById('sap-checkin-result');
        const autoStatus = document.getElementById('sap-auto-status');
        const autoStatusText = document.getElementById('sap-auto-status-text');
        const capture = document.getElementById('sap-checkin-capture');

        // Số lần tự động nhận diện lại khuôn mặt (cấu hình của tổ chức).
        const faceMaxRetries = @json((int) $faceMaxRetries);
        const faceRetryDelay = @json((int) config('attendance.face.retry_delay_ms', 1200));

        let currentPosition = null;
        let faceNonce = null;
        let faceSample = null;
        // Ảnh chụp ở LẦN THỬ CUỐI — giữ lại để gửi cho giảng viên khi
        // hệ thống hỏi "có muốn gửi yêu cầu điểm danh không?".
        // (retryFace() xoá faceSample/faceDirectionFrames mỗi lần thử lại).
        let lastFaceSample = null;
        let submitting = false;
        let autoSubmitted = false;

        // Thử thách quay hướng (gesture challenge) là nguồn kiểm tra sống DUY
        // NHẤT — thay cho chuỗi frame đếm chớm mắt. `faceReady` = đã nhận
        // được chuỗi frame quay hướng hợp lệ.
        let faceReady = false;

        // --- Thử thách quay hướng (gesture challenge) ---
        //
        // Ảnh in là MẶT PHẲNG — tỷ lệ giữa các mốc trên khuôn mặt KHÔNG
        // BAO GIỜ đổi. Nên ảnh in không thể tạo ra chuỗi hành động ngẫu nhiên
        // mà server yêu cầu. Video quay trước cũng không thể chứa được chuỗi
        // hướng mới sinh ra sau đó.
        let faceDirections = [];
        let faceDirectionFrames = [];
        let faceGestureDurationMs = 4000;
        // Tư thế trung tính của người dùng — mốc so sánh góc quay.
        let faceNeutralPose = null;

        /**
         * Có nên chạy thử thách quay hướng hay không?
         *
         * Chạy trên MỌI thiết bị (điện thoại, tablet, PC/laptop, webcam) —
         * khác với nháy màu, thử thách quay hướng KHÔNG phụ thuộc vị trí
         * camera so với màn hình.
         *
         * Nếu người dùng không làm đúng hướng, server trả `inconclusive` và
         * KHÔNG chặn — nên vẫn an toàn cho người thật, trong khi ảnh in /
         * video phát lại vẫn bị chặn.
         *
         * Điều kiện duy nhất: server phải cấp được chuỗi hướng.
        */
        const faceGestureSupported = () => {
            return Array.isArray(faceDirections) && faceDirections.length > 0;
        };

        /**
         * Xin nonce + chuỗi hướng cho phiên kiểm tra sống từ server.
         *
         * Nonce dùng MỘT lần — mỗi lần bắt đầu quay lại đều phải xin nonce
         * mới. Nhờ vậy kẻ tấn công ghi lại được một chuỗi frame hợp lệ thì
         * cũng không phát lại được lần thứ hai.
         *
         * Server còn trả về `directions` — thứ tự hướng phải quay.
        */
        async function requestFaceSession() {
            try {
                const response = await window.axios.post(faceSessionEndpoint);
                const data = response.data?.data ?? {};

                faceNonce = data.nonce ?? null;
                faceDirections = Array.isArray(data.directions) ? data.directions : [];
                faceGestureDurationMs = data.gesture_duration_ms ?? 4000;
            } catch (error) {
                faceNonce = null;
                faceDirections = [];
            }
        }

        // Đếm số lần nhận diện lại khuôn mặt đã dùng.
        let faceRetryCount = 0;

        // ---------------------------------------------------------------
        // Icon SVG hiển thị TRÊN màn hình camera
        // ---------------------------------------------------------------
        const ICON_PIN = '<svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7zm0 9.5A2.5 2.5 0 0 1 9.5 9 2.5 2.5 0 0 1 12 6.5a2.5 2.5 0 0 1 0 5z"/></svg>';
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
        // HỎI XÁC NHẬN KHI ĐIỀU KIỆN TỰ ĐỘNG KHÔNG ĐẠT
        // ---------------------------------------------------------------
        //  - GPS không chính xác / ngoài vùng điểm danh.
        //  - Khuôn mặt không khớp quá `faceReviewThreshold` lần.
        //
        // Thành viên đồng ý -> gửi yêu cầu cho giảng viên xác nhận thủ công.
        const reviewModalEl = document.getElementById('sap-review-modal');
        const reviewTitleText = document.getElementById('sap-review-title-text');
        const reviewMessage = document.getElementById('sap-review-message');
        const reviewConfirmText = document.getElementById('sap-review-confirm-text');
        const reviewFailNote = document.getElementById('sap-review-fail-note');
        const reviewFailNoteText = document.getElementById('sap-review-fail-note-text');
        const reviewConfirm = document.getElementById('sap-review-confirm');
        const reviewCancel = document.getElementById('sap-review-cancel');
        const reviewRetryGps = document.getElementById('sap-review-retry-gps');
        const reviewFaceStatus = document.getElementById('sap-review-face-status');
        const reviewFaceStatusText = document.getElementById('sap-review-face-status-text');

        let reviewModal = null;
        let pendingReviewPayload = null;

        // Thông báo / đường dẫn quay về sau khi gửi yêu cầu thành công.
        let reviewSuccessMessage = 'Đã gửi yêu cầu — giảng viên sẽ kiểm tra giúp bạn.';
        let reviewRedirectUrl = null;

        /**
         * Gửi yêu cầu xác nhận lên server.
         *
         * @param {Object} payload
         * @return {Promise<Object>}
        */
        async function sendReviewRequest(payload) {
            const response = await window.axios.post(reviewEndpoint, payload);

            reviewSuccessMessage = response.data?.message ?? 'Đã gửi yêu cầu.';
            reviewRedirectUrl = response.data?.data?.redirect_url ?? null;

            return response;
        }

        /**
         * Gửi yêu cầu xác nhận vì VỊ TRÍ (dùng sau khi thành viên bấm
         * "Xác minh lại vị trí" -> vị trí mới đã được điền vào hồ sơ).
        */
        async function submitGpsReview() {
            if (! pendingGpsIssue) return;

            const issue = pendingGpsIssue;

            const payload = {
                reason_type: 'gps',
                latitude: issue.position?.latitude ?? null,
                longitude: issue.position?.longitude ?? null,
                accuracy: issue.position?.accuracy ?? null,
                distance_m: issue.distanceM ?? null,
                gps_code: issue.code ?? null,
                similarity: issue.similarity ?? null,
            };

            setNotice('Đang gửi yêu cầu xác nhận cho giảng viên…', 'info', 'spinner');

            try {
                await sendReviewRequest(payload);

                pendingGpsIssue = null;

                window.sapToast?.(reviewSuccessMessage, 'success');
                setNotice(reviewSuccessMessage, 'success', 'check');
                setAutoStatus('ok', 'Đã gửi yêu cầu xác nhận.');

                window.setTimeout(() => {
                    window.location.href = reviewRedirectUrl || redirectUrl;
                }, 1800);
            } catch (error) {
                const message = error?.response?.data?.message ?? 'Không gửi được yêu cầu.';

                window.sapToast?.(message, 'danger');
                setNotice(message, 'danger', 'cross');
            }
        }

        // Thông tin lỗi GPS đang chờ — CHƯA hỏi thành viên ngay.
        //
        // Quy trình: kiểm tra vị trí -> nếu không đạt thì ghi nhớ lại, tiếp tục
        // nhận diện khuôn mặt -> sau khi nhận diện xong mới hỏi thành viên
        // "vị trí chưa đạt, bạn vẫn muốn điểm danh không?".
        let pendingGpsIssue = null;

        if (reviewModalEl && window.bootstrap) {
            reviewModal = new window.bootstrap.Modal(reviewModalEl, {
                backdrop: 'static',
                keyboard: false,
            });
        }

        /**
         * Mở popup hỏi thành viên.
         *
         * @param {Object} options
        */
        function askReview(options) {
            if (! reviewModal) return;

            pendingReviewPayload = options.payload ?? null;

            if (reviewTitleText) {
                reviewTitleText.textContent = options.title ?? 'Bạn có muốn điểm danh không?';
            }

            if (reviewMessage) {
                reviewMessage.textContent = options.message ?? '';
            }

            if (reviewConfirmText) {
                reviewConfirmText.textContent = options.confirmText ?? 'Gửi yêu cầu';
            }

            if (reviewFailNote && reviewFailNoteText) {
                if (options.failNote) {
                    reviewFailNoteText.textContent = options.failNote;
                    reviewFailNote.classList.remove('d-none');
                } else {
                    reviewFailNote.classList.add('d-none');
                }
            }

            // Nút "Kiểm tra lại vị trí" — chỉ hiện khi lỗi do vị trí.
            if (reviewRetryGps) {
                reviewRetryGps.classList.toggle('d-none', ! options.retryGps);
            }

            // Trạng thái nhận diện khuôn mặt — cho thành viên biết mặt đã
            // khớp hay chưa trước khi quyết định.
            if (reviewFaceStatus && reviewFaceStatusText) {
                if (options.faceStatus) {
                    reviewFaceStatusText.textContent = options.faceStatus;
                    reviewFaceStatus.classList.remove('d-none');
                    reviewFaceStatus.classList.remove('alert-success', 'alert-danger', 'alert-warning');
                    reviewFaceStatus.classList.add('alert-' + (options.faceStatusTone ?? 'info'));
                } else {
                    reviewFaceStatus.classList.add('d-none');
                }
            }

            reviewModal.show();
        }

        // Nút "Xác minh lại vị trí" trong popup.
        //
        // Đóng popup -> lấy vị trí MỚI -> điền vào hồ sơ yêu cầu -> GỬI LUÔN
        // cho giảng viên (không hỏi lại lần nữa).
        //
        // Mục đích: thành viên ở ngoài vùng nhưng GPS lúc nãy bị lệch (độ
        // chính xác kém) -> lấy lại thường sẽ cho tọa độ tốt hơn, và nếu vẫn
        // lệch thì hồ sơ yêu cầu mang toạ độ mới nhất cho giảng viên xem.
        reviewRetryGps?.addEventListener('click', async () => {
            reviewModal?.hide();

            const issue = pendingGpsIssue;

            pendingReviewPayload = null;

            reviewRetryGps.disabled = true;
            setNotice('Đang lấy lại vị trí của bạn…', 'info', 'spinner');

            try {
                // Lấy vị trí mới (bỏ qua kiểm tra tức thời để không mở popup lần nữa).
                const position = await window.sapGeolocation.getCurrentPosition();

                currentPosition = position;

                // Điền vị trí MỚI vào hồ sơ yêu cầu.
                issue.position = {
                    latitude: position.latitude,
                    longitude: position.longitude,
                    accuracy: position.accuracy,
                };

                // Kiểm tra lại vị trí mới có đạt không (để cập nhật thông báo).
                const response = await window.axios.post(verifyEndpoint, {
                    latitude: position.latitude,
                    longitude: position.longitude,
                    accuracy: position.accuracy,
                    timestamp: position.timestamp,
                    is_mocked: position.is_mocked,
                    is_emulator: position.is_emulator,
                });

                const data = response.data?.data ?? {};

                issue.code = response.data?.code ?? issue.code;
                issue.message = response.data?.message ?? issue.message;
                issue.distanceM = data?.distance_m ?? null;

                if (response.data?.success) {
                    setGpsState('ok', 'Đúng vị trí · cách ' + window.sapGeolocation.formatDistance(data?.distance_m));
                } else {
                    setGpsState(
                        'fail',
                        issue.code === 'ACCURACY_TOO_LOW'
                            ? 'Độ chính xác GPS chưa tốt'
                            : 'Ngoài vùng điểm danh'
                    );
                }
            } catch (error) {
                const message = error?.response?.data?.message ?? error?.message ?? 'Không lấy được vị trí.';

                issue.message = message;
                issue.code = error?.response?.data?.code ?? issue.code;

                setGpsState('fail', 'Không lấy được vị trí');
                setNotice(message, 'danger', 'cross');

                reviewRetryGps.disabled = false;

                return;
            } finally {
                reviewRetryGps.disabled = false;
            }

            // Gửi luôn yêu cầu với vị trí vừa xác minh.
            submitGpsReview();
        });

        reviewCancel?.addEventListener('click', () => {
            pendingReviewPayload = null;
            reviewModal?.hide();

            // Thành viên không muốn điểm danh với vị trí chưa đạt -> huỷ
            // luôn thông tin đang chờ để không hỏi lại.
            pendingGpsIssue = null;

            setNotice('Đã huỷ yêu cầu điểm danh. Bạn có thể thử lại.', 'info', 'info');
            setAutoStatus('error', 'Đã huỷ yêu cầu điểm danh.');
        });

        reviewConfirm?.addEventListener('click', async () => {
            if (! pendingReviewPayload) return;

            reviewConfirm.disabled = true;

            const original = reviewConfirm.innerHTML;
            reviewConfirm.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Đang gửi...';

            try {
                await sendReviewRequest(pendingReviewPayload);

                pendingReviewPayload = null;
                reviewModal?.hide();

                window.sapToast?.(reviewSuccessMessage, 'success');
                setNotice(reviewSuccessMessage, 'success', 'check');
                setAutoStatus('ok', 'Đã gửi yêu cầu xác nhận.');

                // Quay về cổng thành viên.
                window.setTimeout(() => {
                    window.location.href = reviewRedirectUrl || redirectUrl;
                }, 1800);
            } catch (error) {
                const message = error?.response?.data?.message ?? 'Không gửi được yêu cầu.';
                window.sapToast?.(message, 'danger');
            } finally {
                reviewConfirm.disabled = false;
                reviewConfirm.innerHTML = original;
            }
        });

        // ---------------------------------------------------------------
        // Trạng thái vị trí — hiển thị BOTH trong camera và trong panel
        // ---------------------------------------------------------------
        /**
         * Hỏi thành viên: vị trí không đạt, có muốn điểm danh không?
         *
         * Icon vị trí giữ nguyên màu lỗi (đỏ) -> giảng viên nhìn thấy ngay
         * trên phiên điểm danh là có thành viên cần xác nhận.
         *
         * CHỈ gọi hàm này SAU khi nhận diện khuôn mặt đã xong.
        */
        function askGpsReview() {
            if (! pendingGpsIssue) {
                return;
            }

            const issue = pendingGpsIssue;

            askReview({
                title: 'Vị trí chưa đạt yêu cầu',
                message: issue.message
                    + ' Bạn vẫn muốn điểm danh phiên này không? Yêu cầu sẽ được gửi cho giảng viên xác nhận.',
                failNote: 'Giảng viên sẽ xem vị trí của bạn và xác nhận thủ công.',
                confirmText: 'Vẫn điểm danh',
                // Cho thành viên thử lại GPS ngay tại đây.
                retryGps: true,
                // Trạng thái nhận diện khuôn mặt — đã khớp hay chưa.
                faceStatus: needsFace
                    ? (issue.faceMatched
                        ? 'Khuôn mặt đã được nhận diện và khớp với hồ sơ của bạn.'
                        : 'Khuôn mặt chưa được nhận diện thành công.')
                    : null,
                faceStatusTone: needsFace ? (issue.faceMatched ? 'success' : 'warning') : null,
                payload: {
                    reason_type: 'gps',
                    latitude: issue.position?.latitude ?? null,
                    longitude: issue.position?.longitude ?? null,
                    accuracy: issue.position?.accuracy ?? null,
                    distance_m: issue.distanceM ?? null,
                    gps_code: issue.code ?? null,
                    similarity: issue.similarity ?? null,
                },
            });
        }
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

        // Trạng thái khuôn mặt — KHÔNG hiện icon trên camera (chỉ hiện thông báo).
        //
        // Icon khuôn mặt đã bị bỏ: khuôn mặt luôn ở giữa khung camera nên icon
        // trạng thái chỉ che mất khuôn mặt, không mang thêm thông tin.
        function setFaceState(state, title) {
            // KHÔNG hiện icon trạng thái khuôn mặt trên camera — khuôn mặt
            // luôn ở giữa khung nên icon chỉ che mất, không mang thêm thông tin.
            // Trạng thái vẫn được thông báo qua `setNotice()`.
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

                    // Vị trí không đạt -> GHI NHẠN lại, chưa hỏi ngay.
                    // Popup hỏi sẽ hiện SAU khi server đã nhận diện khuôn mặt
                    // (để người dùng biết mặt đã khớp rồi mới quyết định).
                    pendingGpsIssue = {
                        position,
                        code: response.data.code,
                        message: response.data.message,
                        distanceM: data?.distance_m ?? null,
                        // Chưa xác minh mặt ở bước này.
                        faceMatched: false,
                        similarity: null,
                    };

                    // Phiên KHÔNG dùng khuôn mặt -> không có bước nhận diện để
                    // chờ, hỏi luôn sau khi kiểm tra vị trí.
                    if (! needsFace) {
                        askGpsReview();

                        return;
                    }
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

                    // Vị trí không đạt -> GHI NHẠN lại, chưa hỏi ngay.
                    // Popup hỏi sẽ hiện sau khi server đã nhận diện khuôn mặt.
                    pendingGpsIssue = {
                        position,
                        code,
                        message,
                        distanceM: null,
                        faceMatched: false,
                        similarity: null,
                    };

                    // Phiên KHÔNG dùng khuôn mặt -> không có bước nhận diện để
                    // chờ, hỏi luôn sau khi kiểm tra vị trí.
                    if (! needsFace) {
                        askGpsReview();

                        return;
                    }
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

        // Khung hình đã đạt chất lượng → bắt đầu thử thách quay hướng.
        //
        // Thử thách quay hướng là nguồn kiểm tra sống DUY NHẤT (thay cho chuỗi
        // frame đếm chớm mắt) — và là nơi lấy ảnh để nhận diện.
        capture?.addEventListener('sap:ready', async () => {
            if (faceDirectionFrames.length || faceReady) return;

            setFaceState('loading', 'Đang kiểm tra sống');
            setNotice('Làm theo hướng dẫn trên màn hình', 'info', 'spinner');

            await requestFaceSession();

            if (! faceDirections.length) {
                setFaceState('fail', 'Không nhận được thử thách quay hướng');
                setNotice('Không nhận được thử thách quay hướng — vui lòng tải lại trang.', 'danger', 'cross');

                return;
            }

            await capture.startGestureChallenge(faceDirections, faceGestureDurationMs);
        });

        capture?.addEventListener('sap:gesture', (event) => {
            faceDirectionFrames = event.detail?.frames ?? [];
            faceNeutralPose = event.detail?.neutralPose ?? null;
            faceSample = faceDirectionFrames[0]?.image ?? null;
            lastFaceSample = faceSample;
            faceReady = true;

            setFaceState('ok', 'Khuôn mặt đã sẵn sàng');

            if (! needsGps || gpsStatus === 'ok') {
                setNotice('Đã xác minh khuôn mặt. Đang ghi điểm danh…', 'success', 'check');
            } else {
                // Vị trí chưa đạt -> vẫn gửi lên server để nhận diện khuôn mặt
                // (server chạy MẶT TRƯỚC rồi mới tới vị trí). Kết quả trả về
                // sẽ cho biết mặt đã khớp hay chưa -> mới mở popup hỏi.
                setNotice('Đã chụp xong. Đang xác minh khuôn mặt…', 'info', 'spinner');
            }

            // Gửi lên server -> server chạy nhận diện khuôn mặt TRƯỚC, rồi mới
            // tới vị trí. Nếu vị trí không đạt, server báo lại kèm cờ
            // `face_matched` để mở popup hỏi (lúc đó đã biết mặt khớp hay chưa).
            doSubmit();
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
            const faceIsReady = ! needsFace || faceReady;

            if (! gpsReady || ! faceIsReady) {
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

                // Đã thử quá số lần cho phép -> hỏi thành viên có muốn gửi
                // yêu cầu cho giảng viên xác nhận (kèm ảnh chụp) không.
                maybeAskFaceReview(message);

                return;
            }

            // Giữ lại ảnh lần thử gần nhất — dùng để gửi giảng viên nếu sau
            // này hệ thống hỏi "có muốn gửi yêu cầu điểm danh không?".
            lastFaceSample = faceSample ?? faceDirectionFrames[0]?.image ?? lastFaceSample;

            faceRetryCount++;
            faceSample = null;
            faceReady = false;
            faceNonce = null;
            faceDirections = [];
            faceDirectionFrames = [];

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

        /**
         * Hỏi thành viên có muốn gửi yêu cầu điểm danh cho giảng viên không.
         *
         * Chỉ hỏi khi số lần thất bại đã đạt ngưỡng của tổ chức
         * (`faceReviewThreshold`). Ảnh chụp được gửi kèm để giảng viên xem.
        */
        function maybeAskFaceReview(message) {
            if (! needsFace || faceReviewThreshold <= 0) {
                return;
            }

            if (faceRetryCount + 1 < faceReviewThreshold) {
                return;
            }

            // Đã hiện popup rồi -> không hiện lại.
            if (pendingReviewPayload) {
                return;
            }

            const image = lastFaceSample
                ?? faceSample
                ?? faceDirectionFrames[0]?.image
                ?? capture?.snapshot();

            askReview({
                title: 'Khuôn mặt chưa khớp',
                message: message
                    + ' Bạn đã thử '
                    + (faceRetryCount + 1)
                    + ' lần mà hệ thống vẫn chưa nhận dạng được. Bạn có muốn gửi ảnh cho giảng viên xác nhận giúp không?',
                failNote: 'Giảng viên sẽ xem ảnh chụp của bạn để xác nhận thủ công.',
                confirmText: 'Gửi yêu cầu',
                // Trạng thái nhận diện khuôn mặt — chưa khớp sau N lần thử.
                faceStatus: 'Khuôn mặt chưa khớp với hồ sơ của bạn (đã thử '
                    + (faceRetryCount + 1)
                    + ' lần).',
                faceStatusTone: 'danger',
                payload: {
                    reason_type: 'face',
                    image: image ?? null,
                    attempts: faceRetryCount + 1,
                },
            });
        }

        async function doSubmit() {
            if (submitting || autoSubmitted) return;

            submitting = true;
            autoSubmitted = true;
            if (submitBtn) submitBtn.disabled = true;
            setResult(null);
            setNotice('Đang ghi điểm danh…', 'info', 'spinner');

            const payload = {
                // Token QR đã quét — server xác thực lại trước khi ghi.
                qr_token: qrToken,
            };

            if (needsGps && currentPosition) {
                payload.latitude = currentPosition.latitude;
                payload.longitude = currentPosition.longitude;
                payload.accuracy = currentPosition.accuracy;
                payload.timestamp = currentPosition.timestamp;
                payload.is_mocked = currentPosition.is_mocked;
                payload.is_emulator = currentPosition.is_emulator;
            }

            if (needsFace) {
                // Ảnh & bằng chứng sống đều đến từ thử thách quay hướng (đã
                // chạy xong ở listener `sap:gesture`).
                const image = faceSample ?? faceDirectionFrames[0]?.image ?? capture?.snapshot();

                if (! image) {
                    submitting = false;
                    autoSubmitted = false;
                    setNotice('Chưa lấy được ảnh từ camera. Hãy bật camera rồi thử lại.', 'danger', 'cross');

                    return;
                }

                if (! faceDirectionFrames.length || ! faceNonce) {
                    submitting = false;
                    autoSubmitted = false;
                    setNotice('Chưa hoàn tất kiểm tra sống — vui lòng thử lại.', 'warning', 'warn');

                    return;
                }

                payload.image = image;
                payload.liveness_nonce = faceNonce;
                payload.directions = faceDirections;
                payload.direction_frames = faceDirectionFrames.map((frame) => ({
                    direction: frame.direction ?? null,
                    image: frame.image,
                    t: frame.t ?? null,
                }));
                payload.neutral_pose = faceNeutralPose;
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
                    setGpsState(
                        'fail',
                        code === 'ACCURACY_TOO_LOW'
                            ? 'Độ chính xác GPS chưa tốt'
                            : 'Ngoài vùng điểm danh'
                    );
                    setNotice(message, 'danger', 'cross');

                    // Server đã chạy nhận diện khuôn mặt TRƯỚC rồi mới tới vị
                    // trí -> lúc này đã biết mặt khớp hay chưa. Ghi nhớ lại để
                    // mở popup hỏi (kèm nút kiểm tra lại vị trí + trạng thái mặt).
                    const errorData = error?.response?.data?.data ?? {};

                    pendingGpsIssue = {
                        position: {
                            latitude: payload.latitude ?? null,
                            longitude: payload.longitude ?? null,
                            accuracy: payload.accuracy ?? null,
                        },
                        code,
                        message,
                        distanceM: errorData.distance_m ?? null,
                        // Khuôn mặt đã được server xác minh thành công hay chưa.
                        faceMatched: errorData.face_matched === true,
                        similarity: errorData.similarity ?? null,
                    };

                    askGpsReview();

                    return;
                } else if (code === 'FACE_NOT_MATCHED' || code === 'LIVENESS_FAILED') {
                    // Nhận diện khuôn mặt thất bại -> TỰ ĐỘNG thử lại.
                    setFaceState('fail', 'Khuôn mặt không khớp');
                    retryFace(message);
                } else if (code === 'FACE_NOT_ENROLLED') {
                    setFaceState('fail', 'Chưa đăng ký khuôn mặt');
                    setNotice(message, 'danger', 'cross');
                    window.sapToast?.(message, 'error');
                } else if (code === 'QR_INVALID' || code === 'QR_MISSING') {
                    // Mã QR đã hết hạn (xoay sang mã mới) -> thành viên phải
                    // quét lại mã mới trên màn hình giảng viên.
                    setResult(message, 'warning');
                    setNotice(message, 'warning', 'warn');
                    setAutoStatus('error', message);
                    window.sapToast?.(message, 'warning');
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
        if (! needsGps && ! needsFace) {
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
                faceReady = false;
                faceNonce = null;
                faceDirections = [];
                faceDirectionFrames = [];
                await capture?.restart();
                tryAutoSubmit();

                return;
            }

            doSubmit();
        });
    </script>
    @endunless
@endpush
