@extends('layouts.app')

@section('title', 'Đăng ký khuôn mặt')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Đăng ký khuôn mặt</h1>
            <p class="text-muted small mb-0">
                Biometric dùng để điểm danh nhanh. Đặc trưng khuôn mặt được mã hoá
                AES-256-GCM và tách khỏi ảnh đại diện.
            </p>
        </div>

        @if ($template)
            <span class="badge text-bg-success">
                <i class="bi bi-patch-check me-1"></i>Đã đăng ký {{ $member->face_enrolled_at?->format('d/m/Y H:i') }}
            </span>
        @else
            <span class="badge text-bg-secondary"><i class="bi bi-patch-question me-1"></i>Chưa đăng ký</span>
        @endif
    </div>

    @if ($template)
        <div class="sap-card">
            <div class="sap-card-header">
                <h2 class="sap-card-title">Khuôn mặt đã đăng ký</h2>
            </div>
            <div class="sap-card-body">
                <dl class="row mb-3 small">
                    <dt class="col-sm-3">Mô hình</dt>
                    <dd class="col-sm-9">{{ $template->model_name }}</dd>

                    <dt class="col-sm-3">Số chiều đặc trưng</dt>
                    <dd class="col-sm-9">{{ $template->embedding_size }}</dd>

                    <dt class="col-sm-3">Điểm chất lượng</dt>
                    <dd class="col-sm-9">{{ number_format((float) $template->quality_score, 2) }}</dd>

                    <dt class="col-sm-3">Ngưỡng khớp</dt>
                    <dd class="col-sm-9">{{ number_format($threshold * 100, 0) }}%</dd>
                </dl>

                <div class="d-flex gap-2">
                    <button class="btn btn-outline-danger btn-sm" type="button" id="sap-face-revoke">
                        <i class="bi bi-trash me-1"></i>Xoá dữ liệu khuôn mặt
                    </button>
                    <button class="btn btn-outline-primary btn-sm" type="button" id="sap-face-restart">
                        <i class="bi bi-arrow-repeat me-1"></i>Đăng ký lại
                    </button>
                </div>
            </div>
        </div>
    @else
        <div class="row g-3">
            <div class="col-12 col-lg-6">
                <div class="sap-card">
                    <div class="sap-card-header">
                        <h2 class="sap-card-title">Camera</h2>
                        <span class="badge text-bg-light border" id="sap-face-status">Đang khởi động...</span>
                    </div>

                    <div class="sap-card-body">
                        <div class="sap-scan-frame">
                            <face-capture id="sap-face-capture"
                                          total-samples="{{ $minSamples }}"
                                          liveness-frames="20"
                                          auto-start="true"
                                          auto-capture="true"></face-capture>
                        </div>

                        <div class="mt-3 d-flex flex-wrap gap-2">
                            <button class="btn btn-outline-primary btn-sm" type="button" id="sap-face-start">
                                <i class="bi bi-camera me-1"></i>Bật lại camera
                            </button>
                            <button class="btn btn-outline-secondary btn-sm" type="button" id="sap-face-stop">
                                <i class="bi bi-stop-circle me-1"></i>Dừng
                            </button>
                        </div>

                        <div class="mt-3 small text-muted" id="sap-face-metrics">
                            Độ nét: <strong id="sap-face-sharpness">—</strong> ·
                            Ánh sáng: <strong id="sap-face-brightness">—</strong> ·
                            Tương phản: <strong id="sap-face-contrast">—</strong>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-6">
                <div class="sap-card">
                    <div class="sap-card-header">
                        <h2 class="sap-card-title">Hướng dẫn đăng ký</h2>
                    </div>

                    <div class="sap-card-body">
                        {{-- Hướng dẫn dạng video/animation từng bước --}}
                        <div class="alert alert-primary d-flex gap-3 align-items-start mb-4" role="alert">
                            <i class="bi bi-info-circle-fill fs-4"></i>
                            <div>
                                <strong class="d-block mb-1">Cách đăng ký khuôn mặt</strong>
                                <ol class="mb-0 ps-3 small">
                                    <li class="mb-1">
                                        <strong>Bật camera</strong> và cho phép trình duyệt truy cập
                                        (nếu chưa, bấm nút <i class="bi bi-camera"></i> trên thanh địa chỉ).
                                    </li>
                                    <li class="mb-1">
                                        <strong>Đưa khuôn mặt vào khung hình</strong>, nhìn thẳng, ánh sáng đều,
                                        không đeo kính râm/khẩu trang. Hệ thống <strong>tự động chụp {{ $minSamples }} ảnh</strong>
                                        khi chất lượng khung hình đạt yêu cầu — bạn không cần bấm nút.
                                    </li>
                                    <li class="mb-1">
                                        <strong>Chớm mắt 2 lần</strong> và <strong>nghiêng đầu</strong> sang trái/phải
                                        khi hệ thống yêu cầu kiểm tra sống (liveness).
                                    </li>
                                    <li>
                                        <strong>Chờ thông báo "Đăng ký thành công"</strong> — hệ thống tự trích xuất
                                        đặc trưng, mã hoá và lưu trữ.
                                    </li>
                                </ol>
                            </div>
                        </div>

                        {{-- Thanh tiến trình các bước --}}
                        <ol class="list-group list-group-numbered mb-3" id="sap-face-steps">
                            <li class="list-group-item" data-step="1">
                                <div class="fw-semibold">
                                    Chụp {{ $minSamples }} ảnh khuôn mặt
                                    <span class="badge text-bg-light border ms-1" data-counter="samples">0 / {{ $minSamples }}</span>
                                </div>
                                <div class="small text-muted">
                                    Tự động — hệ thống chỉ chụp khi ảnh đủ nét và đủ sáng.
                                </div>
                                <div class="progress mt-2" style="height: 4px;">
                                    <div class="progress-bar" data-progress="samples" style="width: 0%"></div>
                                </div>
                            </li>

                            <li class="list-group-item" data-step="2">
                                <div class="fw-semibold">
                                    Kiểm tra sống (liveness)
                                    <span class="badge text-bg-light border ms-1" data-counter="frames">0 / 20</span>
                                </div>
                                <div class="small text-muted">
                                    Chớm mắt 2 lần và nghiêng đầu nhẹ. Video được phân tích để chống ảnh in / video phát lại.
                                </div>
                                <div class="progress mt-2" style="height: 4px;">
                                    <div class="progress-bar" data-progress="frames" style="width: 0%"></div>
                                </div>
                            </li>

                            <li class="list-group-item" data-step="3">
                                <div class="fw-semibold">Hoàn tất đăng ký</div>
                                <div class="small text-muted">
                                    Hệ thống trích xuất đặc trưng khuôn mặt, mã hoá và lưu trữ.
                                </div>
                                <div class="mt-2">
                                    <span class="badge text-bg-secondary" id="sap-face-submit-state">
                                        <i class="bi bi-hourglass-split me-1"></i>Đang chờ đủ dữ liệu...
                                    </span>
                                </div>
                            </li>
                        </ol>

                        <div class="alert alert-light border small mb-3">
                            <i class="bi bi-info-circle me-1"></i>
                            Ngưỡng khớp mặt hiện tại: <strong>{{ number_format($threshold * 100, 0) }}%</strong>.
                            Hệ thống sẽ từ chối nếu khuôn mặt không đạt ngưỡng này.
                        </div>

                        @if ($avatarAutoFromFace)
                            <div class="alert alert-info small mb-0">
                                <i class="bi bi-image me-1"></i>
                                Ảnh chụp cũng được dùng làm <strong>ảnh đại diện</strong> của bạn
                                (lưu ở kho riêng tư, tách khỏi dữ liệu khuôn mặt đã mã hoá).
                                Bạn có thể thay bằng ảnh khác hoặc xoá ở
                                <a href="{{ route('account.settings') }}">Hồ sơ của tôi</a>.
                            </div>
                        @else
                            <div class="alert alert-light border small mb-0">
                                <i class="bi bi-shield-lock me-1"></i>
                                Tổ chức đang tắt tính năng dùng ảnh chụp làm ảnh đại diện —
                                ảnh chỉ dùng tạm để trích xuất đặc trưng rồi bị loại bỏ.
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    <script type="module">
        const enrollEndpoint = @json(route('organization.biometric.face.enroll'));
        const revokeEndpoint = @json(route('organization.biometric.face.destroy'));
        const capture = document.getElementById('sap-face-capture');
        const statusEl = document.getElementById('sap-face-status');
        const submitState = document.getElementById('sap-face-submit-state');
        const sharpnessEl = document.getElementById('sap-face-sharpness');
        const brightnessEl = document.getElementById('sap-face-brightness');
        const contrastEl = document.getElementById('sap-face-contrast');

        let samples = [];
        let frames = [];
        const requiredSamples = {{ $minSamples }};
        const requiredFrames = 20;

        // Chống gửi trùng khi auto-submit.
        let submitting = false;
        let submitted = false;

        function setStatus(message, tone = 'text-bg-light') {
            if (! statusEl) return;
            statusEl.className = 'badge ' + tone;
            statusEl.textContent = message;
        }

        function setCounter(name, value) {
            const el = document.querySelector(`[data-counter="${name}"]`);
            if (el) el.textContent = value;
        }

        function setProgress(name, current, total) {
            const bar = document.querySelector(`[data-progress="${name}"]`);
            if (bar) bar.style.width = `${Math.min(100, Math.round((current / total) * 100))}%`;
        }

        function markStep(step, done) {
            const item = document.querySelector(`[data-step="${step}"]`);
            if (! item) return;
            item.classList.toggle('border-success', done);
            item.classList.toggle('bg-light', done);
        }

        function setSubmitState(text, tone = 'text-bg-secondary', icon = 'bi-hourglass-split') {
            if (! submitState) return;
            submitState.className = 'badge ' + tone;
            submitState.innerHTML = `<i class="bi ${icon} me-1"></i>${text}`;
        }

        if (capture) {
            capture.addEventListener('sap:quality', (event) => {
                const q = event.detail ?? {};

                if (sharpnessEl) sharpnessEl.textContent = q.sharpness ?? '—';
                if (brightnessEl) brightnessEl.textContent = q.brightness ?? '—';
                if (contrastEl) contrastEl.textContent = q.contrast ?? '—';

                if (q.ok) {
                    setStatus('Chất lượng tốt — đang tự động chụp', 'text-bg-success');
                } else if (q.reason && q.reason !== 'NO_SIGNAL') {
                    setStatus('Cần điều chỉnh: ' + (q.guide ?? q.reason), 'text-bg-warning');
                }
            });

            capture.addEventListener('sap:sample', (event) => {
                samples.push(event.detail.image);
                setCounter('samples', `${samples.length} / ${requiredSamples}`);
                setProgress('samples', samples.length, requiredSamples);
                setStatus(`Đã chụp ${samples.length}/${requiredSamples}`, 'text-bg-info');

                if (samples.length >= requiredSamples) {
                    markStep(1, true);
                    setStatus('Đã đủ ảnh — đang kiểm tra sống (chớm mắt, nghiêng đầu)', 'text-bg-success');
                    setSubmitState('Đang kiểm tra sống...', 'text-bg-info', 'bi-eye');
                }
            });

            capture.addEventListener('sap:frames', (event) => {
                frames = event.detail.frames;
                setCounter('frames', `${frames.length} / ${requiredFrames}`);
                setProgress('frames', frames.length, requiredFrames);
                markStep(2, true);
                setStatus('Đã thu thập chuỗi liveness — đang xử lý', 'text-bg-success');
                setSubmitState('Đang xử lý...', 'text-bg-info', 'bi-arrow-repeat');
                submitEnrollment();
            });

            capture.addEventListener('sap:error', (event) => {
                setStatus(event.detail?.message ?? 'Lỗi camera', 'text-bg-danger');
                setSubmitState('Lỗi camera — vui lòng thử lại', 'text-bg-danger', 'bi-exclamation-triangle');
            });
        }

        document.getElementById('sap-face-start')?.addEventListener('click', () => {
            capture?.reset();
            samples = [];
            frames = [];
            submitted = false;
            submitting = false;
            setCounter('samples', `0 / ${requiredSamples}`);
            setProgress('samples', 0, requiredSamples);
            setProgress('frames', 0, requiredFrames);
            setSubmitState('Đang chờ đủ dữ liệu...', 'text-bg-secondary', 'bi-hourglass-split');
            capture?.start();
        });

        document.getElementById('sap-face-stop')?.addEventListener('click', () => capture?.stop());

        async function submitEnrollment() {
            if (submitting || submitted) return;

            if (samples.length < requiredSamples) {
                window.sapToast?.('Vui lòng chờ hệ thống chụp đủ ảnh mẫu.', 'warning');
                return;
            }

            submitting = true;
            setSubmitState('Đang đăng ký...', 'text-bg-info', 'bi-arrow-repeat');

            try {
                const response = await window.axios.post(enrollEndpoint, {
                    samples,
                    liveness_frames: frames,
                });

                submitted = true;
                markStep(3, true);
                setStatus('Thành công', 'text-bg-success');
                setSubmitState('Đăng ký thành công', 'text-bg-success', 'bi-check2-circle');
                window.sapToast?.(response.data.message, 'success');
                window.setTimeout(() => window.location.reload(), 1500);
            } catch (error) {
                const message = error?.response?.data?.message ?? 'Đăng ký khuôn mặt không thành công.';

                setStatus('Thất bại', 'text-bg-danger');
                setSubmitState('Thất bại — vui lòng thử lại', 'text-bg-danger', 'bi-exclamation-triangle');
                window.sapToast?.(message, 'error');
                submitting = false;

                // Cho phép thử lại: xoá dữ liệu đã chụp và bắt đầu lại.
                window.setTimeout(() => {
                    capture?.reset();
                    samples = [];
                    frames = [];
                    setCounter('samples', `0 / ${requiredSamples}`);
                    setProgress('samples', 0, requiredSamples);
                    setProgress('frames', 0, requiredFrames);
                    setSubmitState('Đang chờ đủ dữ liệu...', 'text-bg-secondary', 'bi-hourglass-split');
                    capture?.start();
                }, 1500);
            }
        }

        document.getElementById('sap-face-revoke')?.addEventListener('click', async () => {
            if (! window.confirm('Xoá dữ liệu khuôn mặt? Bạn sẽ phải đăng ký lại.')) {
                return;
            }

            try {
                const response = await window.axios.delete(revokeEndpoint);
                window.sapToast?.(response.data.message, 'success');
                window.setTimeout(() => window.location.reload(), 800);
            } catch (error) {
                window.sapToast?.(error?.response?.data?.message ?? 'Không xoá được.', 'error');
            }
        });

        document.getElementById('sap-face-restart')?.addEventListener('click', () => {
            window.location.reload();
        });
    </script>
@endpush
