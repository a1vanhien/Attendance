<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }} — Nền tảng quản lý điểm danh thông minh đa tổ chức</title>
    <meta name="description" content="Nền tảng quản lý điểm danh thông minh cho đại học, trường học, trung tâm đào tạo và doanh nghiệp — nhận diện khuôn mặt, GPS và báo cáo thời gian thực.">
    <meta name="theme-color" content="#1D906F">

    {{-- Favicon: logo ứng dụng xanh ngọc --}}
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('pwa/icon-192.png') }}">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">

    {{-- ============================================================
         CHỐNG NHÁY GIAO DIỆN (FOUC) — Theme bootstrap
         ------------------------------------------------------------
         Script inline này chạy TRƯỚC khi trình duyệt vẽ bất kỳ nội
         dung nào: đọc lựa chọn theme trong localStorage và gán
         `data-theme` lên <html> ngay lập tức.
         ============================================================ --}}
    <script>
        (function () {
            try {
                var stored = window.localStorage.getItem('sap.theme');
                var pref = (stored === 'light' || stored === 'dark' || stored === 'system') ? stored : 'system';
                var theme = pref === 'system'
                    ? (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
                    : pref;

                document.documentElement.setAttribute('data-theme', theme);
                document.documentElement.setAttribute('data-theme-preference', pref);
            } catch (e) {
                document.documentElement.setAttribute('data-theme', 'light');
            }
        })();
    </script>

    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
</head>
<body class="sap-landing">

@php
    // Biến dùng chung cho header + các CTA trong trang.
    // - `authUser`      : người dùng hiện tại (null nếu khách).
    // - `workspaceRoute`: route mở giao diện tài khoản, đúng theo vai trò.
    $authUser = auth()->user();
    $workspaceRoute = \App\Support\PostLoginRedirect::routeFor($authUser);
@endphp

<header class="sap-landing-nav">
    <div class="container d-flex align-items-center justify-content-between gap-3">
        <a href="{{ route('home') }}" class="sap-landing-brand">
            <img src="{{ asset('images/app-logo-128.png') }}" alt="{{ config('app.name') }}"
                 class="sap-landing-brand-logo" width="40" height="40">
            <span>
                <strong>{{ config('app.name') }}</strong>
                <small>Điểm danh thông minh đa tổ chức</small>
            </span>
        </a>

        {{-- ĐÃ BỎ thanh tab trong header (Bài viết / Tính năng / Đối tượng /
             Quy trình). Bấm vào logo ở góc trên bên trái → về trang chủ. --}}

        <div class="d-flex align-items-center gap-2">
            {{-- Chuyển giao diện sáng / tối / theo hệ điều hành — đồng bộ
                 với nút trong utility-dock của giao diện dashboard. --}}
            <button class="sap-landing-theme-btn" type="button"
                    data-theme-toggle data-dock-tip="Giao diện"
                    aria-label="Giao diện" aria-live="polite">
                <i class="bi bi-moon-stars" data-theme-icon></i>
            </button>

            {{-- ============================================================
                 ĐÃ ĐĂNG NHẬP: header đồng bộ với giao diện tài khoản —
                 avatar + menu tài khoản + Trang chủ + Dashboard.
                 ============================================================ --}}
            @if ($authUser)
                <a href="{{ route('home') }}" class="sap-landing-nav-user-link"
                   data-dock-tip="Trang chủ" aria-label="Về trang chủ">
                    <i class="bi bi-house-door"></i>
                    <span>Trang chủ</span>
                </a>

                <a href="{{ route($workspaceRoute) }}" class="btn btn-sm btn-light">
                    <i class="bi bi-grid me-1"></i>Dashboard
                </a>

                <div class="sap-landing-user">
                    <button class="sap-landing-user-btn" type="button"
                            data-bs-toggle="dropdown" aria-expanded="false"
                            aria-label="Tài khoản người dùng">
                        <x-avatar :user="$authUser" :size="34" />
                        <span class="sap-landing-user-meta">
                            <strong>{{ $authUser->name }}</strong>
                            <small>{{ $authUser->roleLabel() }}</small>
                        </span>
                        <i class="bi bi-chevron-down"></i>
                    </button>

                    <div class="dropdown-menu dropdown-menu-end sap-landing-user-menu">
                        <a class="dropdown-item" href="{{ route('home') }}">
                            <i class="bi bi-house-door me-2"></i>Trang chủ
                        </a>
                        <a class="dropdown-item" href="{{ route($workspaceRoute) }}">
                            <i class="bi bi-grid me-2"></i>Dashboard
                        </a>
                        <a class="dropdown-item" href="{{ route('account.settings') }}">
                            <i class="bi bi-person me-2"></i>Hồ sơ của tôi
                        </a>
                        <a class="dropdown-item" href="{{ route('notifications.index') }}">
                            <i class="bi bi-envelope me-2"></i>Hộp thư
                        </a>
                        <div class="dropdown-divider"></div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="dropdown-item text-danger">
                                <i class="bi bi-box-arrow-right me-2"></i>Đăng xuất
                            </button>
                        </form>
                    </div>
                </div>
            @else
                {{-- ============================================================
                     KHÁCH: chỉ 1 cổng đăng nhập + 1 nút đăng ký.
                     ============================================================ --}}
                <a href="{{ route('login') }}" class="btn btn-sm btn-outline-light">
                    <i class="bi bi-box-arrow-in-right me-1"></i>Đăng nhập
                </a>
                <a href="{{ route('register') }}" class="btn btn-sm btn-light">
                    <i class="bi bi-building-add me-1"></i>Đăng ký
                </a>
            @endif
        </div>
    </div>
</header>

<main>
    {{-- ============ BANNER (chỉ ảnh) ============ --}}
    @if ($banners->isNotEmpty())
        <section class="sap-home-slider" id="sap-home-slider" aria-label="Banner giới thiệu">
            <div class="sap-home-slider-track" id="sap-home-track">
                @foreach ($banners as $banner)
                    @php $href = $banner->link(); @endphp
                    {{-- Banner: anh tinh / anh dong (GIF, WEBP dong) / video (MP4).
                         Khong co lop phu, khong crop — anh luon hien thi tron ven. --}}
                    <div class="sap-home-slide">
                        @if ($banner->isVideo())
                            @if ($href)
                                <a href="{{ $href }}" class="sap-home-slide-link"
                                   aria-label="{{ $banner->title ?? 'Banner' }}">
                                    <video autoplay muted loop playsinline preload="metadata"
                                           aria-label="{{ $banner->title ?? 'Banner' }}">
                                        <source src="{{ $banner->imageUrl() }}" type="video/mp4">
                                    </video>
                                </a>
                            @else
                                <video autoplay muted loop playsinline preload="metadata"
                                       aria-label="{{ $banner->title ?? 'Banner' }}">
                                    <source src="{{ $banner->imageUrl() }}" type="video/mp4">
                                </video>
                            @endif
                        @else
                            @if ($href)
                                <a href="{{ $href }}" class="sap-home-slide-link"
                                   aria-label="{{ $banner->title ?? 'Banner' }}">
                                    <img src="{{ $banner->imageUrl() }}"
                                         alt="{{ $banner->title ?? 'Banner' }}"
                                         loading="{{ $loop->first ? 'eager' : 'lazy' }}">
                                </a>
                            @else
                                <img src="{{ $banner->imageUrl() }}"
                                     alt="{{ $banner->title ?? 'Banner' }}"
                                     loading="{{ $loop->first ? 'eager' : 'lazy' }}">
                            @endif
                        @endif
                    </div>
                @endforeach
            </div>

            @if ($banners->count() > 1)
                <button type="button" class="sap-home-slider-arrow is-prev"
                        data-slider-prev aria-label="Ảnh trước">
                    <i class="bi bi-chevron-left"></i>
                </button>
                <button type="button" class="sap-home-slider-arrow is-next"
                        data-slider-next aria-label="Ảnh sau">
                    <i class="bi bi-chevron-right"></i>
                </button>

                <div class="sap-home-slider-dots">
                    @foreach ($banners as $banner)
                        <button type="button"
                                class="sap-home-slider-dot {{ $loop->first ? 'is-active' : '' }}"
                                data-slider-dot="{{ $loop->index }}"
                                aria-label="Ảnh {{ $loop->iteration }}"></button>
                    @endforeach
                </div>
            @endif
        </section>
    @else
        {{-- Chưa có banner: hiện hero dự phòng để trang không bị trống --}}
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
    @endif

    {{-- ============ BÀI VIẾT ============ --}}
    <section id="bai-viet" class="sap-home-posts">
        <div class="container">
            <div class="sap-home-section-head">
                <span class="sap-home-eyebrow">Tin tức &amp; Hướng dẫn</span>
                <h2 class="sap-home-section-title">Bài viết mới nhất</h2>
                <p class="sap-home-section-lead mb-0">
                    Cập nhật tính năng, hướng dẫn sử dụng và giải pháp cho đơn vị đang vận hành
                    hệ thống điểm danh.
                </p>
            </div>

            @forelse ($posts as $post)
                @if ($loop->first)
                    {{-- Bài đầu: hiện dạng đầy đủ --}}
                    <div class="row g-4 mb-4">
                        <div class="col-12">
                            <div class="sap-home-post-card">
                                <div class="row g-0">
                                    <div class="col-12 col-md-6">
                                        <a href="{{ route('landing.post.show', $post->slug) }}"
                                           class="sap-home-post-cover">
                                            @if ($post->coverUrl())
                                                <img src="{{ $post->coverUrl() }}" alt="{{ $post->title }}">
                                            @else
                                                <span class="sap-home-post-cover-empty">
                                                    <i class="bi bi-image"></i>
                                                </span>
                                            @endif
                                        </a>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <div class="sap-home-post-body">
                                            <span class="sap-home-post-cat">
                                                {{ \App\Models\LandingPost::categoryLabel($post->category) }}
                                            </span>
                                            <h3 class="sap-home-post-title">
                                                <a href="{{ route('landing.post.show', $post->slug) }}"
                                                   class="text-decoration-none text-reset">
                                                    {{ $post->title }}
                                                </a>
                                            </h3>
                                            <p class="sap-home-post-excerpt">
                                                {{ $post->excerpt ?: \Illuminate\Support\Str::limit(strip_tags((string) $post->body), 160) }}
                                            </p>
                                            <div class="sap-home-post-meta">
                                                @if ($post->published_at)
                                                    <span>
                                                        <i class="bi bi-calendar3 me-1"></i>
                                                        {{ $post->published_at->format('d/m/Y') }}
                                                    </span>
                                                @endif
                                                <span>
                                                    <i class="bi bi-eye me-1"></i>
                                                    {{ number_format($post->views) }}
                                                </span>
                                                <a href="{{ route('landing.post.show', $post->slug) }}">
                                                    Đọc tiếp <i class="bi bi-arrow-right"></i>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @else
                    <div class="row g-4 mb-4">
                        <div class="col-12 col-md-6 col-lg-4">
                            <div class="sap-home-post-card">
                                <a href="{{ route('landing.post.show', $post->slug) }}"
                                   class="sap-home-post-cover">
                                    @if ($post->coverUrl())
                                        <img src="{{ $post->coverUrl() }}" alt="{{ $post->title }}">
                                    @else
                                        <span class="sap-home-post-cover-empty">
                                            <i class="bi bi-image"></i>
                                        </span>
                                    @endif
                                </a>
                                <div class="sap-home-post-body">
                                    <span class="sap-home-post-cat">
                                        {{ \App\Models\LandingPost::categoryLabel($post->category) }}
                                    </span>
                                    <h3 class="sap-home-post-title">
                                        <a href="{{ route('landing.post.show', $post->slug) }}"
                                           class="text-decoration-none text-reset">
                                            {{ $post->title }}
                                        </a>
                                    </h3>
                                    <p class="sap-home-post-excerpt">
                                        {{ $post->excerpt ?: \Illuminate\Support\Str::limit(strip_tags((string) $post->body), 120) }}
                                    </p>
                                    <div class="sap-home-post-meta">
                                        @if ($post->published_at)
                                            <span>
                                                <i class="bi bi-calendar3 me-1"></i>
                                                {{ $post->published_at->format('d/m/Y') }}
                                            </span>
                                        @endif
                                        <a href="{{ route('landing.post.show', $post->slug) }}">
                                            Đọc tiếp <i class="bi bi-arrow-right"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
            @empty
                <div class="text-center py-5">
                    <i class="bi bi-journal-text d-block fs-1 text-muted mb-3"></i>
                    <p class="text-muted mb-0">Chưa có bài viết nào được đăng.</p>
                </div>
            @endforelse
        </div>
    </section>

    {{-- ============ Tính năng ============ --}}
    <section id="tinh-nang" class="sap-landing-section sap-landing-section-alt">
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

    {{-- ============ Đối tượng ============ --}}
    <section id="doi-tuong" class="sap-landing-section">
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

    {{-- ============ Quy trình ============ --}}
    <section id="quy-trinh" class="sap-landing-section sap-landing-section-alt">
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

    {{-- ============ CTA ============ --}}
    <section class="sap-landing-cta">
        <div class="container text-center">
            <h2>Sẵn sàng bắt đầu điểm danh thông minh?</h2>
            <p>Đăng ký tổ chức của bạn — hoặc đăng nhập nếu bạn đã có tài khoản.</p>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <a href="{{ route('register') }}" class="btn btn-light btn-lg px-4">
                    <i class="bi bi-building-add me-2"></i>Đăng ký tổ chức miễn phí
                </a>
                <a href="{{ route('login') }}" class="btn btn-outline-light btn-lg px-4">
                    <i class="bi bi-box-arrow-in-right me-2"></i>Đăng nhập
                </a>
                @if ($authUser)
                    <a href="{{ route($workspaceRoute) }}" class="btn btn-outline-light btn-lg px-4">
                        <i class="bi bi-grid me-2"></i>Vào giao diện tài khoản
                    </a>
                @endif
            </div>
        </div>
    </section>
</main>

<footer class="sap-landing-footer">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-3">
        <span>&copy; {{ date('Y') }} {{ config('app.name') }}</span>
        <nav class="sap-landing-footer-links">
            <a href="{{ route('login') }}">Đăng nhập</a>
            <a href="{{ route('register') }}">Đăng ký tổ chức</a>
            <a href="{{ route('password.request') }}">Quên mật khẩu</a>
        </nav>
    </div>
</footer>

</body>
</html>
