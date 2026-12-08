@extends('layouts.app')

@section('title', 'Mã QR điểm danh')

@section('content')
    {{-- ============================================================
         MÀN HÌNH MÃ QR ĐIỂM DANH
         ------------------------------------------------------------
         Trang này CHỈ có một việc: chiếu mã QR cho thành viên quét.

         Bỏ toàn bộ điểm danh thủ công + thống kê tức thì — chúng
         đã có chỗ riêng (trang kết quả / trang phiên). Màn hình này
         được chiếu lên máy chiếu nên càng gọn càng tốt.
         --}}

    <div class="sap-qr-live" id="sap-qr-live">

        {{-- ===== Thanh trên: thông tin phiên + hành động ===== --}}
        <div class="sap-qr-live-bar">
            <div class="sap-qr-live-bar-left">
                <a href="{{ route('organization.attendance.sessions.show', $session) }}"
                   class="sap-qr-live-back"
                   title="Quay lại phiên">
                    <i class="bi bi-arrow-left"></i>
                </a>

                <div class="sap-qr-live-meta">
                    <span class="sap-qr-live-title">{{ $session->title }}</span>
                    <span class="sap-qr-live-sub">
                        <span class="badge text-bg-light border">{{ $session->session_code }}</span>
                        @if ($session->teachingCourse)
                            <span class="ms-1">{{ $session->teachingCourse->name }}</span>
                        @endif
                    </span>
                </div>
            </div>

            <div class="sap-qr-live-bar-right">
                @if ($session->status !== 'open')
                    <span class="badge text-bg-warning">Phiên đang đóng</span>
                @endif

                @can('attendance.sessions.close')
                    @if ($session->status === 'open')
                        <form method="POST" action="{{ route('organization.attendance.sessions.close', $session) }}"
                              onsubmit="return confirm('Đóng phiên sẽ đánh dấu vắng mặt các thành viên chưa điểm danh. Tiếp tục?');">
                            @csrf
                            <button class="btn btn-sm btn-outline-warning" type="submit">
                                <i class="bi bi-lock me-1"></i>Đóng phiên
                            </button>
                        </form>
                    @endif
                @endcan

                <a href="{{ route('organization.attendance.records.index', $session) }}"
                   class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-table me-1"></i>Kết quả
                </a>

                <button type="button" class="btn btn-sm btn-outline-primary" id="sap-qr-fullscreen"
                        title="Toàn màn hình (F)">
                    <i class="bi bi-arrows-fullscreen me-1"></i>Toàn màn hình
                </button>
            </div>
        </div>

        {{-- ===== Khu trung tâm: MÃ QR + đồng hồ đếm ngược ===== --}}
        <div class="sap-qr-live-stage">
            <div class="sap-qr-live-frame" id="sap-qr-frame">
                <canvas id="sap-qr-canvas" class="sap-qr-live-canvas" width="360" height="360"></canvas>

                {{-- Vòng tròn đếm ngược bao quanh mã QR --}}
                <div class="sap-qr-live-ring" id="sap-qr-ring" aria-hidden="true">
                    <svg viewBox="0 0 120 120">
                        <circle class="sap-qr-ring-track" cx="60" cy="60" r="54"></circle>
                        <circle class="sap-qr-ring-bar" id="sap-qr-ring-bar" cx="60" cy="60" r="54"></circle>
                    </svg>
                    <span class="sap-qr-live-countdown" id="sap-qr-countdown">--</span>
                </div>
            </div>

            <p class="sap-qr-live-status" id="sap-qr-status">Đang tải mã QR...</p>

            <input type="hidden" id="sap-qr-token" value="">
        </div>

        {{-- ===== Chân trang: hướng dẫn + thanh trượt TTL ===== --}}
        <div class="sap-qr-live-foot">
            <div class="sap-qr-live-hint">
                <i class="bi bi-camera me-1"></i>
                Thành viên quét bằng <strong>camera điện thoại</strong> để vào trang điểm danh.
                Trang đó yêu cầu <strong>đăng nhập</strong> và tự chạy đúng các bước
                theo yêu cầu của phiên
                @if (in_array('gps', $session->allowed_methods, true))
                    (kiểm tra vị trí)
                @endif
                @if (in_array('face', $session->allowed_methods, true))
                    (xác minh khuôn mặt)
                @endif
                — không cần chọn phương thức.
            </div>

            {{-- Tuỳ chỉnh chu kỳ xoay mã --}}
            <div class="sap-qr-live-ttl">
                <label class="sap-qr-live-ttl-label" for="sap-live-ttl-slider">
                    <i class="bi bi-clock-history me-1"></i>
                    Thời gian hiệu lực của mã QR
                    <strong id="sap-live-ttl-value">{{ (int) $session->qr_ttl_seconds }}s</strong>
                </label>

                <input type="range" class="form-range" id="sap-live-ttl-slider"
                       min="{{ config('attendance.qr.min_ttl_seconds', 5) }}"
                       max="{{ config('attendance.qr.max_ttl_seconds', 300) }}"
                       step="5"
                       value="{{ (int) $session->qr_ttl_seconds }}">

                <div class="sap-qr-live-ttl-scale">
                    <span>{{ config('attendance.qr.min_ttl_seconds', 5) }}s</span>
                    <span>{{ config('attendance.qr.max_ttl_seconds', 300) }}s</span>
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
            minTtl: {{ (int) config('attendance.qr.min_ttl_seconds', 5) }},
            autoFullscreen: @json((bool) ($autoFullscreen ?? false)),
        });
    </script>
@endpush
