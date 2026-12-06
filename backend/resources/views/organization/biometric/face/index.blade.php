@extends('layouts.app')

@section('title', 'Đăng ký khuôn mặt')

@section('content')
    {{-- ================= MÀN HÌNH CAMERA DUY NHẤT =================
         Mọi thông tin (chất lượng, tiến trình, trạng thái duyệt, nút điều khiển)
         đều nằm NGAY TRÊN MÀN HÌNH CAMERA. Không còn khối nào bên ngoài. --}}
    <div class="row justify-content-center">
        <div class="col-12 col-sm-10 col-md-8 col-lg-6 col-xl-5">

            @if ($template && ! $renew)
                {{-- ============ ĐÃ ĐĂNG KÝ & ĐÃ DUYỆT ============ --}}
                <div class="sap-card">
                    <div class="sap-card-header py-2">
                        <h2 class="sap-card-title small mb-0">
                            <i class="bi bi-patch-check-fill me-1 text-success"></i>Khuôn mặt đã đăng ký
                        </h2>
                        <span class="badge {{ \App\Models\FaceTemplate::approvalTone($template->approval_status) }}">
                            {{ \App\Models\FaceTemplate::approvalLabel($template->approval_status) }}
                        </span>
                    </div>
                    <div class="sap-card-body py-3">
                        <div class="row g-2 small mb-3">
                            <div class="col-4">
                                <div class="text-muted" style="font-size:.68rem;">Mô hình</div>
                                <div class="fw-semibold">{{ $template->model_name }}</div>
                            </div>
                            <div class="col-4">
                                <div class="text-muted" style="font-size:.68rem;">Chiều đặc trưng</div>
                                <div class="fw-semibold">{{ $template->embedding_size }}</div>
                            </div>
                            <div class="col-4">
                                <div class="text-muted" style="font-size:.68rem;">Chất lượng</div>
                                <div class="fw-semibold">{{ number_format((float) $template->quality_score, 2) }}</div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <a class="btn btn-outline-primary btn-sm"
                               href="{{ route('organization.biometric.face.index', ['renew' => 1]) }}">
                                <i class="bi bi-arrow-repeat me-1"></i>Đăng ký lại
                            </a>

                            @if ($canSelfRevoke)
                                <button class="btn btn-outline-danger btn-sm" type="button" id="sap-face-revoke">
                                    <i class="bi bi-trash me-1"></i>Xoá khuôn mặt
                                </button>
                            @endif
                        </div>

                        @unless ($canSelfRevoke)
                            <p class="text-muted mb-0 mt-2" style="font-size:.72rem;">
                                <i class="bi bi-lock me-1"></i>
                                Khuôn mặt đã đăng ký không thể tự xoá — quản trị tổ chức hoặc
                                giảng viên phụ trách sẽ xoá giúp bạn nếu cần đăng ký lại.
                            </p>
                        @endunless
                    </div>
                </div>
            @elseif ($pendingTemplate && ! $renew)
                {{-- ============ ĐÃ ĐĂNG KÝ — ĐANG CHỜ GIẢNG VIÊN XÁC MINH ============
                     KHÔNG hiện camera — thành viên không được đăng ký lại khi đang
                     chờ duyệt (nếu không sẽ tạo nhiều template pending trùng lặp). --}}
                <div class="sap-card">
                    <div class="sap-card-header py-2">
                        <h2 class="sap-card-title small mb-0">
                            <i class="bi bi-hourglass-split me-1 text-warning"></i>
                            Đã đăng ký — đang chờ xác minh
                        </h2>
                        <span class="badge {{ \App\Models\FaceTemplate::approvalTone($pendingTemplate->approval_status) }}">
                            {{ \App\Models\FaceTemplate::approvalLabel($pendingTemplate->approval_status) }}
                        </span>
                    </div>
                    <div class="sap-card-body py-3">
                        <div class="alert alert-info d-flex gap-3 align-items-start mb-3 py-2 px-3 small">
                            <i class="bi bi-info-circle-fill fs-5"></i>
                            <div>
                                <strong class="d-block mb-1">Khuôn mặt của bạn đã được gửi đăng ký thành công</strong>
                                <p class="mb-1">
                                    Hệ thống đã tự động kiểm tra chất lượng ảnh và kiểm tra sống.
                                    Bạn không cần làm gì thêm — chỉ cần chờ giảng viên phụ trách
                                    xác minh khuôn mặt.
                                </p>
                                <p class="mb-0 text-muted">
                                    Bạn sẽ nhận được thông báo ngay khi có kết quả xác minh.
                                    Trong lúc chờ, bạn chưa thể điểm danh bằng khuôn mặt.
                                </p>
                            </div>
                        </div>

                        <div class="row g-2 small mb-3">
                            <div class="col-6">
                                <div class="text-muted" style="font-size:.68rem;">Thời điểm đăng ký</div>
                                <div class="fw-semibold">
                                    {{ optional($pendingTemplate->created_at)->format('d/m/Y H:i') ?? '—' }}
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="text-muted" style="font-size:.68rem;">Chất lượng ảnh</div>
                                <div class="fw-semibold">{{ number_format((float) $pendingTemplate->quality_score, 2) }}</div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <a class="btn btn-outline-secondary btn-sm" href="{{ route('member.portal.index') }}">
                                <i class="bi bi-house-door me-1"></i>Về cổng thành viên
                            </a>
                            <a class="btn btn-outline-primary btn-sm" href="{{ route('member.history.index') }}">
                                <i class="bi bi-clock-history me-1"></i>Lịch sử điểm danh
                            </a>
                        </div>
                    </div>
                </div>
            @else
                {{-- ============ MÀN HÌNH CAMERA ============ --}}

                @if ($renew)
                    <div class="alert alert-warning d-flex gap-3 align-items-start mb-3 py-2 px-3 small">
                        <i class="bi bi-arrow-repeat fs-5"></i>
                        <div>
                            <strong class="d-block mb-1">Bạn đang đăng ký lại khuôn mặt</strong>
                            <p class="mb-0">
                                Khuôn mặt hiện tại vẫn còn hiệu lực cho tới khi bạn đăng ký
                                mới thành công. Nếu đăng ký mới thất bại, khuôn mặt cũ vẫn
                                được dùng để điểm danh bình thường.
                            </p>
                        </div>
                    </div>
                @endif

                <div class="sap-scan-frame-full rounded-3 overflow-hidden">
                    {{-- Quy trình đăng ký CHỈ có MỘT bước: thử thách quay hướng.
                         Server cấp chuỗi hướng ngẫu nhiên (ngẩng lên / cúi xuống /
                         quay trái / quay phải), người dùng làm theo từng hướng,
                         camera chụp ảnh riêng cho mỗi hướng. Server tự đo góc
                         quay từ mốc SCRFD để kiểm chứng rồi gộp embedding đa
                         góc. --}}
                    <face-capture id="sap-face-capture"
                                  detect-endpoint="{{ route('organization.biometric.face.detect') }}"
                                  auto-start="true"></face-capture>
                </div>
            @endif
        </div>
    </div>
@endsection

@push('scripts')
    <script type="module">
        const enrollEndpoint = @json(route('organization.biometric.face.enroll'));
        const revokeEndpoint = @json(route('organization.biometric.face.destroy'));
        const sessionEndpoint = @json(route('organization.biometric.face.session'));
        const capture = document.getElementById('sap-face-capture');

        // --- Thử thách quay hướng (gesture challenge) ---
        //
        // `directions` là chuỗi hướng do SERVER cấp (ngẫu nhiên, dùng 1 lần).
        // `directionFrames` là các frame chụp trong lúc quay, kèm nhãn hướng.
        //
        // Ý tưởng: ảnh in là MẶT PHẲNG — tỷ lệ giữa các mốc trên khuôn mặt
        // KHÔNG BAO GIỜ đổi. Nên ảnh in không thể tạo ra chuỗi hành động ngẫu
        // nhiên mà server yêu cầu. Video quay trước cũng không thể chứa được
        // chuỗi hướng mới sinh ra sau đó.
        let directions = [];
        let directionFrames = [];
        let gestureDurationMs = 4000;
        let livenessNonce = null;
        // Tư thế trung tính của người dùng (số đo khi nhìn thẳng) — mốc so
        // sánh góc quay, gửi kèm lên server.
        let neutralPose = null;

        // Chống gửi trùng khi auto-submit.
        let submitting = false;
        let submitted = false;

        // Đã bắt đầu một lượt thử thách quay hướng. Chặn `sap:ready` bắn
        // lại lần nữa trong cùng lượt (nếu không, camera có thể chạy trùng
        // chuỗi quay và gửi nhiều payload).
        let gestureStarted = false;

        // Số lần thử tự động liên tiếp. Trước đây mỗi lần lỗi sẽ tự reset
        // luồng → camera chạy lại → `sap:ready` lại bắn → vòng lặp vô tận.
        // Giờ chỉ cho thử lại tự động tối đa `MAX_AUTO_RETRIES` lần; sau đó
        // bắt người dùng bấm nút "Bật lại camera" để thử thủ công.
        const MAX_AUTO_RETRIES = 2;
        let autoRetryCount = 0;

        // Lỗi "hình thức" (payload không hợp lệ, 422) → KHÔNG tự thử lại,
        // vì thử lại cũng sẽ cho kết quả y hệt. Người dùng cần tải lại trang.
        const NON_RETRYABLE_STATUSES = [400, 401, 403, 405, 413, 415, 422];

        /**
         * Xin nonce + chuỗi hướng cho phiên kiểm tra sống từ server.
         *
         * Nonce dùng MỘT lần — mỗi lần bắt đầu quay lại đều phải xin nonce
         * mới. Nhờ vậy kẻ tấn công ghi lại được một chuỗi frame hợp lệ thì
         * cũng không phát lại được lần thứ hai.
         *
         * Server còn trả về `directions` — thứ tự hướng phải quay. Chuỗi này
         * gắn với nonce nên chỉ dùng được cho đúng phiên này; server cũng tự
         * kiểm tra chuỗi client gửi lên có khớp hay không.
        */
        async function requestLivenessSession() {
            try {
                // `scope=enroll` → server thêm hướng 'center' (nhìn thẳng)
                // vào chuỗi, để có ảnh chính diện làm ảnh đại diện + mẫu chuẩn
                // so khớp. Luồng điểm danh không gửi scope → chỉ 3 hướng quay.
                const response = await window.axios.post(sessionEndpoint, { scope: 'enroll' });
                const data = response.data?.data ?? {};

                livenessNonce = data.nonce ?? null;
                directions = Array.isArray(data.directions) ? data.directions : [];
                gestureDurationMs = data.gesture_duration_ms ?? 4000;
            } catch (error) {
                livenessNonce = null;
                directions = [];
            }
        }

        // Tiến trình giả lập trong lúc chờ server huấn luyện khuôn mặt.
        // Server chỉ trả kết quả khi xong nên ta mô phỏng bằng đường cong tiệm dần
        // để người dùng thấy vòng tròn đang chạy.
        let progressTimer = null;
        let progressValue = 0;

        /* ---------------------------------------------------------------
         * ĐƯA MỌI THÔNG TIN LÊN TRÊN MÀN HÌNH CAMERA
         * ------------------------------------------------------------- */

        // 1. Nút bật lại / dừng camera (góc dưới phải).
        const controls = document.createElement('div');
        controls.className = 'sap-face-stage-controls';
        controls.innerHTML = `
            <button type="button" class="sap-face-stage-btn" data-face-action="restart" title="Bật lại camera">
                <i class="bi bi-camera"></i>
            </button>
            <button type="button" class="sap-face-stage-btn" data-face-action="stop" title="Dừng camera">
                <i class="bi bi-stop-circle"></i>
            </button>
        `;
        capture?.mount('bottom-right', controls);

        controls.querySelector('[data-face-action="restart"]')?.addEventListener('click', () => {
            resetFlow();
        });

        controls.querySelector('[data-face-action="stop"]')?.addEventListener('click', () => {
            stopTrainingRing();
            capture?.hideRing();
            capture?.stop();
        });

        /**
         * Xoá toàn bộ trạng thái của luồng đăng ký và bắt đầu lại.
        */
        function resetFlow() {
            directionFrames = [];
            directions = [];
            livenessNonce = null;
            submitted = false;
            submitting = false;
            gestureStarted = false;
            autoRetryCount = 0;
            stopTrainingRing();
            capture?.hideRing();
            capture?.restart();
            capture?.start();
        }

        function startTrainingRing() {
            progressValue = 0;
            capture?.showRing(0, 'Đang huấn luyện khuôn mặt', 'Trích xuất đặc trưng & mã hoá...');

            if (progressTimer) {
                window.clearInterval(progressTimer);
            }

            progressTimer = window.setInterval(() => {
                // Tiến dần chậm dần về 90% — chờ server xử lý xong mới chạm 100%.
                const step = progressValue < 45 ? 4 : (progressValue < 80 ? 1.6 : 0.5);

                progressValue = Math.min(90, progressValue + step);
                capture?.setRingProgress(progressValue / 100);
            }, 220);
        }

        function stopTrainingRing() {
            if (progressTimer) {
                window.clearInterval(progressTimer);
                progressTimer = null;
            }
        }

        /* ---------------------------------------------------------------
         * LỚP CHỒNG KHI ĐĂNG KÝ THẤT BẠI
         * ------------------------------------------------------------- */
        //
        // Yêu cầu: sau khi đăng ký thất bại, người dùng phải có 2 lựa chọn
        // RÕ RÀNG — "Đăng ký lại" hoặc "Thoát" — thay vì chỉ nhận một
        // thông báo rồi bị bỏ mặc.
        //
        // Overlay che camera + 2 nút lớn, dễ bấm trên điện thoại.
        let failureOverlay = null;

        /**
         * Hiện lớp chồng "đăng ký thất bại" với 2 nút: Đăng ký lại / Thoát.
         *
         * @param {string} message Lý do thất bại (hiển thị cho người dùng).
         * @param {string} [exitUrl] URL thoát (mặc định: cổng thành viên).
        */
        function showFailureOverlay(message, exitUrl) {
            hideFailureOverlay();

            const target = exitUrl || @json(route('member.portal.index'));

            failureOverlay = document.createElement('div');
            failureOverlay.className = 'sap-face-failure-overlay';
            failureOverlay.setAttribute('role', 'dialog');
            failureOverlay.setAttribute('aria-modal', 'true');

            failureOverlay.innerHTML = `
                <div class="sap-face-failure-card">
                    <div class="sap-face-failure-icon">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                    </div>

                    <h2 class="sap-face-failure-title">Đăng ký chưa thành công</h2>

                    <p class="sap-face-failure-message">${message}</p>

                    <div class="sap-face-failure-actions">
                        <button type="button" class="btn btn-primary" data-face-action="retry">
                            <i class="bi bi-arrow-repeat me-1"></i>Đăng ký lại
                        </button>
                        <a class="btn btn-outline-secondary" href="${target}">
                            <i class="bi bi-box-arrow-left me-1"></i>Thoát
                        </a>
                    </div>

                    <p class="sap-face-failure-hint">
                        <i class="bi bi-info-circle me-1"></i>
                        Bạn có thể thử lại nhiều lần — khuôn mặt cũ (nếu có) vẫn
                        được dùng để điểm danh trong lúc chờ.
                    </p>
                </div>
            `;

            document.body.appendChild(failureOverlay);

            // Nút "Đăng ký lại" → xoá overlay + chạy lại toàn bộ luồng.
            failureOverlay
                .querySelector('[data-face-action="retry"]')
                ?.addEventListener('click', () => {
                    hideFailureOverlay();
                    resetFlow();
                });
        }

        function hideFailureOverlay() {
            failureOverlay?.remove();
            failureOverlay = null;
        }

        if (capture) {
            capture.addEventListener('sap:quality', (event) => {
                const q = event.detail ?? {};

                if (q.ok) {
                    capture.setNotice('Chất lượng tốt — sẵn sàng', 'success', 'check');
                } else if (q.reason && q.reason !== 'NO_SIGNAL') {
                    capture.setNotice(q.guide ?? 'Cần điều chỉnh khuôn mặt', 'warning', 'warn');
                }
            });

            // Khung hình đã đạt chất lượng → xin phiên & bắt đầu thử thách quay hướng.
            //
            // Đây là bước DUY NHẤT của quy trình đăng ký: không chụp ảnh
            // riêng, không đếm chớm mắt.
            capture.addEventListener('sap:ready', async () => {
                if (directionFrames.length || submitted || submitting || gestureStarted) {
                    return;
                }

                // Cần xin phiên (nonce + chuỗi hướng) TRƯỚC khi quay, vì chuỗi
                // hướng do server sinh và gắn với nonce đó.
                await requestLivenessSession();

                if (! directions.length) {
                    capture.setNotice('Không nhận được thử thách quay hướng — vui lòng tải lại trang.', 'danger', 'cross');

                    return;
                }

                // Đánh dấu đã bắt đầu thử thách → chặn `sap:ready` bắn lại
                // (tránh chạy trùng chuỗi quay).
                gestureStarted = true;

                capture.setNotice('Làm theo hướng dẫn trên màn hình', 'info', 'spinner');
                capture.startGestureChallenge(directions, gestureDurationMs);
            });

            capture.addEventListener('sap:gesture', (event) => {
                directionFrames = event.detail?.frames ?? [];
                neutralPose = event.detail?.neutralPose ?? null;

                capture.setNotice('Đang kiểm tra…', 'info', 'spinner');
                submitEnrollment();
            });

            capture.addEventListener('sap:error', (event) => {
                capture.setNotice(event.detail?.message ?? 'Lỗi camera', 'danger', 'cross');
            });
        }

        async function submitEnrollment() {
            if (submitting || submitted) return;

            if (! directionFrames.length) {
                capture?.setNotice('Chưa nhận được khung hình — vui lòng thử lại', 'warning', 'warn');
                return;
            }

            if (! livenessNonce) {
                capture?.setNotice('Phiên kiểm tra sống không hợp lệ — vui lòng thử lại', 'warning', 'warn');
                return;
            }

            submitting = true;
            startTrainingRing();

            try {
                // Gửi toàn bộ frame quay hướng (kèm nhãn hướng) + chuỗi hướng
                // server cấp + nonce. Server tự đo lại: góc quay từ mốc SCRFD,
                // chất lượng từng frame, tính nhất quán → trả về embedding đã gộp
                // đa góc.
                const payload = {
                    directions: directions,
                    direction_frames: directionFrames.map((frame) => ({
                        direction: frame.direction ?? null,
                        image: frame.image,
                        t: frame.t ?? null,
                    })),
                    liveness_nonce: livenessNonce,
                    // Tư thế trung tính — mốc so sánh góc quay (client & server
                    // dùng chung một mốc để ngưỡng có ý nghĩa nhất quán).
                    neutral_pose: neutralPose,
                };

                const response = await window.axios.post(enrollEndpoint, payload);

                // Nonce đã dùng → xoá để lần sau phải xin mới.
                livenessNonce = null;

                submitted = true;

                // Chạm 100% rồi đóng vòng tròn.
                capture?.setRingProgress(1);
                stopTrainingRing();

                const autoApproved = response.data?.data?.auto_approved;

                capture?.hideRing();
                capture?.setNotice(
                    autoApproved ? 'Đăng ký thành công — đã duyệt' : 'Đăng ký thành công — chờ giảng viên duyệt',
                    'success',
                    'check'
                );

                // Hiện thông báo cho người dùng TRƯỚC khi tải lại trang.
                window.sapToast?.(
                    autoApproved
                        ? 'Đăng ký khuôn mặt thành công — hệ thống đã duyệt, bạn có thể điểm danh ngay.'
                        : 'Đăng ký khuôn mặt thành công — đang chờ giảng viên xác minh. Bạn sẽ nhận được thông báo khi có kết quả.',
                    'success',
                    6000,
                );

                // Tải lại trang → server render sẽ hiện thẻ "đang chờ xác minh"
                // thay cho màn hình camera (không cho đăng ký lại khi còn pending).
                window.setTimeout(() => window.location.reload(), 1500);
            } catch (error) {
                const data = error?.response?.data;
                const message = data?.message
                    ?? (data?.errors ? Object.values(data.errors).flat().join(' ') : null)
                    ?? 'Đăng ký không thành công.';

                const status = error?.response?.status ?? 0;

                stopTrainingRing();
                capture?.hideRing();
                submitting = false;

                // Nonce đã được server tiêu thụ (hoặc không còn hợp lệ) →
                // phải xin lại ở lần thử sau.
                livenessNonce = null;
                directions = [];

                // ---- Quyết định có thử lại tự động hay không ----
                //
                // 1. Lỗi hình thức (422/400/...) → thử lại cũng y hệt → KHÔNG
                //    tự thử lại. Hiện lớp chồng "Đăng ký lại / Thoát".
                // 2. Lỗi tạm thời (mạng, 5xx) → thử lại được, nhưng CHỈ tối đa
                //    `MAX_AUTO_RETRIES` lần để không lặp vô tận.
                // 3. Đã hết lượt thử → dừng, hiện lớp chồng cho người dùng
                //    tự quyết định.
                if (NON_RETRYABLE_STATUSES.includes(status)) {
                    capture?.setNotice(message, 'danger', 'cross');
                    window.sapToast?.(message, 'error', 6000);

                    // Dừng hẳn luồng — không reset để tránh vòng lặp.
                    submitted = true;

                    showFailureOverlay(message);

                    return;
                }

                capture?.setNotice(message, 'danger', 'cross');

                if (autoRetryCount >= MAX_AUTO_RETRIES) {
                    window.sapToast?.(
                        'Không thể đăng ký sau nhiều lần thử. Bạn có thể đăng ký lại hoặc thoát.',
                        'error',
                        8000,
                    );

                    // Dừng hẳn luồng — người dùng chọn "Đăng ký lại" hoặc "Thoát".
                    submitted = true;

                    showFailureOverlay(
                        'Không thể đăng ký sau nhiều lần thử. Bạn có thể thử lại hoặc quay lại trang chủ.'
                    );

                    return;
                }

                autoRetryCount += 1;

                // Cho phép thử lại: xoá dữ liệu đã chụp và bắt đầu lại.
                window.setTimeout(resetFlow, 2500);
            }
        }

        document.getElementById('sap-face-revoke')?.addEventListener('click', async () => {
            if (! window.confirm('Xoá dữ liệu khuôn mặt? Bạn sẽ phải đăng ký lại.')) {
                return;
            }

            try {
                await window.axios.delete(revokeEndpoint);
                window.location.reload();
            } catch (error) {
                const message = error?.response?.data?.message ?? 'Không xoá được.';
                window.sapToast?.(message, 'error');
            }
        });
    </script>
@endpush
