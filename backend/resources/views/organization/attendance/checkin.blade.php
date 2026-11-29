@extends('layouts.app')

@section('title', 'Điểm danh')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Điểm danh</h1>
            <p class="text-muted small mb-0">
                Chọn phiên cần điểm danh, hoặc quét mã QR trên màn hình giảng viên
                bằng camera điện thoại để được dẫn thẳng tới đúng phiên.
            </p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-5">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Cách điểm danh</h2>
                </div>

                <div class="sap-card-body">
                    <div class="d-flex gap-3 mb-3">
                        <span class="sap-step-badge">1</span>
                        <div>
                            <strong class="d-block small">Mở camera điện thoại</strong>
                            <span class="small text-muted">
                                Dùng ứng dụng Camera mặc định của điện thoại — không cần
                                mở ứng dụng này.
                            </span>
                        </div>
                    </div>

                    <div class="d-flex gap-3 mb-3">
                        <span class="sap-step-badge">2</span>
                        <div>
                            <strong class="d-block small">Quét mã QR trên màn hình giảng viên</strong>
                            <span class="small text-muted">
                                Mã QR chứa đường dẫn tới đúng phiên điểm danh và
                                <strong>có thời gian hiệu lực</strong> — hết hạn thì quét lại.
                            </span>
                        </div>
                    </div>

                    <div class="d-flex gap-3">
                        <span class="sap-step-badge">3</span>
                        <div>
                            <strong class="d-block small">Trình duyệt mở trang điểm danh của phiên</strong>
                            <span class="small text-muted">
                                Hệ thống tự chạy đúng các bước mà phiên yêu cầu
                                (kiểm tra vị trí, xác minh khuôn mặt) — chỉ cần bấm
                                một nút <strong>Điểm danh</strong>.
                            </span>
                        </div>
                    </div>

                    <div class="alert alert-info small mt-3 mb-0">
                        <i class="bi bi-info-circle me-1"></i>
                        Ứng dụng này <strong>không cần ô quét QR</strong> — bạn đã quét bằng
                        camera điện thoại trước khi vào đây.
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-7">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Phiên đang mở</h2>
                    <span class="badge text-bg-light border">{{ $openSessions->count() }} phiên</span>
                </div>

                <div class="sap-card-body">
                    @forelse ($openSessions as $session)
                        @php
                            $methods = $session->allowed_methods;
                            $hasQr = in_array('qr', $methods, true);
                            $hasGps = in_array('gps', $methods, true);
                            $hasFace = in_array('face', $methods, true);
                            $hasManual = in_array('manual', $methods, true);

                            $badges = [];
                            if ($hasQr) $badges[] = ['QR (cổng vào)', 'text-bg-primary'];
                            if ($hasGps) $badges[] = ['GPS', 'text-bg-info'];
                            if ($hasFace) $badges[] = ['Khuôn mặt', 'text-bg-warning'];
                            if ($hasManual) $badges[] = ['Thủ công', 'text-bg-secondary'];
                        @endphp

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 border-bottom">
                            <div>
                                <span class="fw-medium">{{ $session->title }}</span><br>
                                <small class="text-muted">
                                    Mã {{ $session->session_code }}
                                    · {{ $session->session_date?->format('d/m/Y') }}
                                    · {{ $session->start_time?->format('H:i') }}
                                </small>
                                <div class="mt-1">
                                    @foreach ($badges as [$label, $tone])
                                        <span class="badge {{ $tone }} me-1">{{ $label }}</span>
                                    @endforeach
                                </div>
                            </div>

                            @if ($hasQr || $hasGps || $hasFace)
                                <a href="{{ route('organization.attendance.member.checkin.session', $session) }}"
                                   class="btn btn-sm btn-primary">
                                    <i class="bi bi-check2-circle me-1"></i>Điểm danh
                                </a>
                            @else
                                <span class="badge text-bg-secondary">Chỉ thủ công</span>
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
                        <li>Vai trò: <strong>{{ $member->role?->name ?? '—' }}</strong></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection
