@extends('layouts.app')

@section('title', 'Điểm danh bằng khuôn mặt')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Điểm danh bằng khuôn mặt</h1>
            <p class="text-muted small mb-0">
                Hệ thống sẽ so khuôn mặt với hồ sơ đã đăng ký và kiểm tra liveness
                trước khi ghi điểm danh.
            </p>
        </div>

        <span class="badge text-bg-light border" id="sap-face-checkin-status">Đang sẵn sàng</span>
    </div>

    @if (! $hasFaceTemplate)
        <div class="alert alert-warning d-flex gap-3 align-items-start">
            <i class="bi bi-exclamation-triangle-fill fs-4"></i>
            <div>
                <strong class="d-block mb-1">Bạn chưa đăng ký khuôn mặt</strong>
                <p class="small mb-2">
                    Hãy đăng ký khuôn mặt trước khi dùng tính năng này. Quy trình đăng ký hoàn toàn tự động:
                    bật camera, đưa mặt vào khung hình, hệ thống sẽ tự chụp và tự kiểm tra sống.
                </p>
                <a class="btn btn-warning btn-sm" href="{{ route('organization.biometric.face.index') }}">
                    <i class="bi bi-person-bounding-box me-1"></i>Đăng ký khuôn mặt ngay
                </a>
            </div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-12 col-lg-6">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Camera</h2>
                </div>

                <div class="sap-card-body">
                    <div class="sap-scan-frame">
                        <face-capture id="sap-face-checkin-capture"
                                      total-samples="1"
                                      liveness-frames="20"
                                      auto-start="true"
                                      auto-capture="true"></face-capture>
                    </div>

                    <div class="mt-3 d-flex flex-wrap gap-2">
                        <button class="btn btn-outline-primary btn-sm" type="button" id="sap-fc-start">
                            <i class="bi bi-camera me-1"></i>Bật lại camera
                        </button>
                        <button class="btn btn-outline-secondary btn-sm" type="button" id="sap-fc-stop">
                            <i class="bi bi-stop-circle me-1"></i>Dừng
                        </button>
                    </div>

                    <div class="mt-3 small text-muted">
                        Độ nét: <strong id="sap-fc-sharpness">—</strong> ·
                        Ánh sáng: <strong id="sap-fc-brightness">—</strong> ·
                        Tương phản: <strong id="sap-fc-contrast">—</strong>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Phiên đang mở</h2>
                </div>

                <div class="sap-card-body">
                    @forelse ($openSessions as $session)
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <div>
                                <span class="fw-medium">{{ $session->title }}</span><br>
                                <small class="text-muted">
                                    Mã {{ $session->session_code }}
                                    · {{ $session->session_date?->format('d/m/Y') }}
                                    · {{ $session->start_time?->format('H:i') }}
                                    @if (in_array('face', $session->allowed_methods, true))
                                        <span class="badge text-bg-primary ms-1">Hỗ trợ mặt</span>
                                    @endif
                                </small>
                            </div>

                            @if (in_array('face', $session->allowed_methods, true))
                                <button class="btn btn-primary btn-sm"
                                        type="button"
                                        data-session-id="{{ $session->getKey() }}">
                                    Điểm danh
                                </button>
                            @else
                                <span class="badge text-bg-secondary">Không bật mặt</span>
                            @endif
                        </div>
                    @empty
                        <p class="text-muted small mb-0">Hiện chưa có phiên điểm danh nào đang mở.</p>
                    @endforelse

                    <hr>

                    <h3 class="h6 fw-semibold">Thông tin của bạn</h3>
                    <ul class="list-unstyled small text-muted mb-0">
                        <li>Mã thành viên: <strong>{{ $member->member_code }}</strong></li>
                        <li>Họ tên: <strong>{{ $member->full_name }}</strong></li>
                        <li>Ngưỡng khớp: <strong>{{ number_format($threshold * 100, 0) }}%</strong></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script type="module">
        const checkInEndpoint = @json(route('organization.biometric.face.checkin'));
        const capture = document.getElementById('sap-face-checkin-capture');
        const statusEl = document.getElementById('sap-face-checkin-status');
        const sharpnessEl = document.getElementById('sap-fc-sharpness');
        const brightnessEl = document.getElementById('sap-fc-brightness');
        const contrastEl = document.getElementById('sap-fc-contrast');

        let sessionId = null;
        let frames = [];
        let checking = false;

        function setStatus(message, tone = 'text-bg-light') {
            if (! statusEl) return;
            statusEl.className = 'badge ' + tone;
            statusEl.textContent = message;
        }

        capture?.addEventListener('sap:quality', (event) => {
            const q = event.detail ?? {};

            if (sharpnessEl) sharpnessEl.textContent = q.sharpness ?? '—';
            if (brightnessEl) brightnessEl.textContent = q.brightness ?? '—';
            if (contrastEl) contrastEl.textContent = q.contrast ?? '—';

            if (q.ok) {
                setStatus('Chất lượng tốt — sẵn sàng điểm danh', 'text-bg-success');
            } else if (q.reason && q.reason !== 'NO_SIGNAL') {
                setStatus(q.guide ?? 'Điều chỉnh ánh sáng / khoảng cách', 'text-bg-warning');
            }
        });

        capture?.addEventListener('sap:frames', (event) => {
            frames = event.detail.frames;
            setStatus('Đã thu thập liveness — có thể điểm danh', 'text-bg-success');
        });

        capture?.addEventListener('sap:error', (event) => {
            setStatus(event.detail?.message ?? 'Lỗi camera', 'text-bg-danger');
        });

        document.getElementById('sap-fc-start')?.addEventListener('click', () => capture?.start());
        document.getElementById('sap-fc-stop')?.addEventListener('click', () => capture?.stop());

        document.querySelectorAll('[data-session-id]').forEach((button) => {
            button.addEventListener('click', async () => {
                if (checking) return;

                // Chọn phiên ngay khi bấm "Điểm danh" (không cần bật camera trước).
                sessionId = Number(button.dataset.sessionId);

                const image = capture?.snapshot();

                if (! image) {
                    window.sapToast?.('Chưa lấy được ảnh từ camera. Hãy bật camera trước.', 'error');
                    setStatus('Chưa có hình ảnh từ camera', 'text-bg-danger');

                    return;
                }

                checking = true;
                button.disabled = true;
                setStatus('Đang xác minh...', 'text-bg-info');

                try {
                    const response = await window.axios.post(checkInEndpoint, {
                        session_id: sessionId,
                        image,
                        liveness_frames: frames,
                    });

                    setStatus('Thành công', 'text-bg-success');
                    window.sapToast?.(response.data.message, 'success');
                } catch (error) {
                    const message = error?.response?.data?.message ?? 'Điểm danh không thành công.';

                    setStatus('Thất bại', 'text-bg-danger');
                    window.sapToast?.(message, 'error');
                } finally {
                    checking = false;
                    button.disabled = false;
                }
            });
        });

        // Chọn sẵn phiên đầu tiên hỗ trợ mặt để người dùng chỉ cần bấm "Điểm danh".
        const firstSession = document.querySelector('[data-session-id]');

        if (firstSession) {
            sessionId = Number(firstSession.dataset.sessionId);
        }
    </script>
@endpush
