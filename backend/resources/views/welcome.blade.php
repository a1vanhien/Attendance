<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }} — Nền tảng quản lý điểm danh thông minh đa tổ chức</title>
    <meta name="description" content="Nền tảng quản lý điểm danh thông minh cho đại học, trường học, trung tâm đào tạo và doanh nghiệp — nhận diện khuôn mặt, GPS và báo cáo thời gian thực.">

        <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
    </head>
<body class="sap-landing">

<header class="sap-landing-nav">
    <div class="container d-flex align-items-center justify-content-between gap-3">
        <a href="{{ route('home') }}" class="sap-landing-brand">
            <span class="sap-brand-mark">SA</span>
            <span>
                <strong>{{ config('app.name') }}</strong>
                <small>Điểm danh thông minh đa tổ chức</small>
            </span>
        </a>

        <nav class="sap-landing-nav-links">
            <a href="#tinh-nang">Tính năng</a>
            <a href="#doi-tuong">Đối tượng</a>
            <a href="#quy-trinh">Quy trình</a>
        </nav>

        <div class="d-flex gap-2">
            <a href="{{ route('login.member') }}" class="btn btn-sm btn-outline-light">
                <i class="bi bi-mortarboard me-1"></i>Cổng thành viên
            </a>
            <a href="{{ route('login') }}" class="btn btn-sm btn-light">
                <i class="bi bi-box-arrow-in-right me-1"></i>Đăng nhập
            </a>
        </div>
    </div>
</header>

<main>
    {{-- Hero --}}
    <section class="sap-landing-hero">
        <div class="container">
            <div class="row align-items-center g-5">
                <div class="col-lg-7">
                    <span class="sap-landing-badge">
                        <i class="bi bi-stars me-1"></i>Nhận diện khuôn mặt · GPS · Realtime
                    </span>

                    <h1 class="sap-landing-title">
                        Điểm danh thông minh cho<br>
                        <span class="sap-landing-title-accent">mọi tổ chức</span>
                    </h1>

                    <p class="sap-landing-lead">
                        Nền tảng quản lý điểm danh đa tổ chức dành cho đại học, cao đẳng,
                        trường phổ thông, trung tâm đào tạo và doanh nghiệp. Một hệ thống
                        duy nhất cho toàn bộ đơn vị — từ cấu trúc tổ chức, phân quyền, điểm danh
                        đến báo cáo và thuê bao.
                    </p>

                    <div class="d-flex flex-wrap gap-2 mb-4">
                        <a href="{{ route('register') }}" class="btn btn-primary btn-lg px-4">
                            <i class="bi bi-building-add me-2"></i>Đăng ký tổ chức
                        </a>
                        <a href="{{ route('login') }}" class="btn btn-outline-light btn-lg px-4">
                            <i class="bi bi-box-arrow-in-right me-2"></i>Đăng nhập
                        </a>
                    </div>

                    <div class="sap-landing-hero-stats">
                        <div>
                            <strong>{{ number_format($stats['organizations']) }}+</strong>
                            <span>Tổ chức đang hoạt động</span>
                        </div>
                        <div>
                            <strong>4</strong>
                            <span>Phương thức điểm danh</span>
                        </div>
                        <div>
                            <strong>2 tầng</strong>
                            <span>Phân quyền RBAC</span>
                        </div>
                        <div>
                            <strong>Realtime</strong>
                            <span>Cập nhật tức thì</span>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="sap-landing-hero-card">
                        <div class="sap-landing-hero-card-head">
                            <span class="sap-landing-live"><span class="sap-landing-live-dot"></span>Đang hoạt động</span>
                            <span class="small text-muted">Buổi học buổi sáng — Lớp KH01</span>
                        </div>

                        <ul class="sap-landing-methods">
                            <li><i class="bi bi-person-bounding-box"></i><span>Khuôn mặt</span><small>Liveness</small></li>
                            <li><i class="bi bi-geo-alt-fill"></i><span>GPS</span><small>Geofence</small></li>
                            <li><i class="bi bi-pencil-square"></i><span>Thủ công</span><small>Có lý do</small></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Tính năng --}}
    <section id="tinh-nang" class="sap-landing-section">
        <div class="container">
            <div class="text-center mb-5">
                <span class="sap-landing-eyebrow">Tính năng</span>
                <h2 class="sap-landing-section-title">Một nền tảng, đầy đủ nghiệp vụ điểm danh</h2>
                <p class="sap-landing-section-lead mx-auto">
                    Từ cấu trúc tổ chức &amp; phân quyền, đến điểm danh đa phương thức và báo cáo
                    thời gian thực — không cần lắp ghép nhiều công cụ rời rạc.
                </p>
            </div>

            <div class="row g-4">
                @php
                    $features = [
                        ['bi-diagram-3', 'Cơ cấu tổ chức dạng cây', 'Khoa / phòng ban / bộ môn lồng nhau, phân quyền phạm vi dữ liệu theo từng đơn vị.'],
                        ['bi-shield-lock', 'Phân quyền nhiều tầng', 'Quản trị nền tảng và tổ chức độc lập, nhiều vai trò chuẩn cùng vai trò tùy chỉnh.'],
                        ['bi-person-bounding-box', 'Nhận diện khuôn mặt', 'Chống giả mạo bằng thử thách quay đầu, dữ liệu khuôn mặt được mã hóa.'],
                        ['bi-geo-alt', 'Điểm danh GPS', 'Giới hạn theo bán kính, phát hiện vị trí giả lập, kiểm tra phía máy chủ.'],
                        ['bi-broadcast', 'Cập nhật tức thì', 'Kết quả điểm danh hiển thị ngay trên màn hình giảng viên.'],
                        ['bi-bar-chart-line', 'Báo cáo & xuất Excel', 'Tổng hợp theo đơn vị/lớp/khóa học, xuất Excel và so sánh 2 kỳ.'],
                        ['bi-cash-stack', 'Gói dịch vụ & hạn mức', 'Theo dõi hạn dùng, cảnh báo trước khi hết hạn, tự khoá khi quá hạn.'],
                        ['bi-shield-check', 'Bảo mật & tuân thủ', 'Xác thực 2 bước, giới hạn IP, mã hóa dữ liệu nhạy cảm, nhật ký kiểm toán.'],
                    ];
                @endphp

                @foreach ($features as [$icon, $title, $description])
                    <div class="col-12 col-md-6 col-lg-4">
                        <div class="sap-landing-feature h-100">
                            <span class="sap-landing-feature-icon"><i class="bi {{ $icon }}"></i></span>
                            <h3>{{ $title }}</h3>
                            <p>{{ $description }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Đối tượng --}}
    <section id="doi-tuong" class="sap-landing-section sap-landing-section-alt">
        <div class="container">
            <div class="text-center mb-5">
                <span class="sap-landing-eyebrow">Đối tượng sử dụng</span>
                <h2 class="sap-landing-section-title">Phù hợp với nhiều loại tổ chức</h2>
            </div>

            <div class="row g-4">
                @php
                    $audiences = [
                        ['bi-mortarboard', 'Trường Đại học / Cao đẳng', 'Theo dõi điểm danh đúng giờ theo lớp, khoa và học kỳ; đối soát kết quả điểm danh khi học kỳ kết thúc.'],
                        ['bi-backpack', 'Trường Phổ thông', 'Điểm danh theo tiết học, kết hợp điểm danh gương mặt cho học sinh nhỏ tuổi.'],
                        ['bi-mortarboard-fill', 'Trung tâm đào tạo', 'Quản lý học viên theo khóa học, thu thập ý kiến và chứng nhận hoàn thành.'],
                        ['bi-building', 'Doanh nghiệp', 'Chấm công theo ca / khu vực làm việc, tích hợp GPS và điểm danh khuôn mặt.'],
                    ];
                @endphp

                @foreach ($audiences as [$icon, $title, $description])
                    <div class="col-12 col-md-6 col-xl-3">
                        <div class="sap-landing-audience h-100">
                            <span class="sap-landing-audience-icon"><i class="bi {{ $icon }}"></i></span>
                            <h3>{{ $title }}</h3>
                            <p>{{ $description }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Quy trình --}}
    <section id="quy-trinh" class="sap-landing-section">
        <div class="container">
            <div class="text-center mb-5">
                <span class="sap-landing-eyebrow">Quy trình</span>
                <h2 class="sap-landing-section-title">Bắt đầu trong 3 bước</h2>
            </div>

            <div class="row g-4">
                @php
                    $steps = [
                        ['1', 'Đăng ký tổ chức', 'Gửi hồ sơ tổ chức kèm thông tin liên hệ. Super Admin duyệt và kích hoạt.', 'bi-building-add'],
                        ['2', 'Thiết lập cơ cấu & thành viên', 'Tạo khoa/phòng ban, lớp, khóa học; nhập thành viên bằng CSV hoặc mã mời.', 'bi-diagram-3'],
                        ['3', 'Bắt đầu điểm danh', 'Mở phiên điểm danh, bật nhận diện khuôn mặt / GPS cho lớp.', 'bi-person-bounding-box'],
                    ];
                @endphp

                @foreach ($steps as [$number, $title, $description, $icon])
                    <div class="col-12 col-md-4">
                        <div class="sap-landing-step h-100">
                            <span class="sap-landing-step-number">{{ $number }}</span>
                            <span class="sap-landing-step-icon"><i class="bi {{ $icon }}"></i></span>
                            <h3>{{ $title }}</h3>
                            <p>{{ $description }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- CTA --}}
    <section class="sap-landing-cta">
        <div class="container text-center">
            <h2>Sẵn sàng bắt đầu điểm danh thông minh?</h2>
            <p>Đăng ký tổ chức của bạn — hoặc đăng nhập nếu bạn đã có tài khoản.</p>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <a href="{{ route('register') }}" class="btn btn-light btn-lg px-4">
                    <i class="bi bi-building-add me-2"></i>Đăng ký tổ chức miễn phí
                </a>
                <a href="{{ route('login.member') }}" class="btn btn-outline-light btn-lg px-4">
                    <i class="bi bi-mortarboard me-2"></i>Cổng thành viên
                </a>
            </div>
        </div>
    </section>
</main>

<footer class="sap-landing-footer">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-3">
        <span>&copy; {{ date('Y') }} {{ config('app.name') }}</span>
        <nav class="sap-landing-footer-links">
            <a href="{{ route('login') }}">Đăng nhập</a>
            <a href="{{ route('login.member') }}">Cổng thành viên</a>
            <a href="{{ route('register') }}">Đăng ký tổ chức</a>
            <a href="{{ route('password.request') }}">Quên mật khẩu</a>
        </nav>
    </div>
</footer>

    </body>
</html>
