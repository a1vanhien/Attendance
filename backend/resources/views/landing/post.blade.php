<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $post->title }} — {{ config('app.name') }}</title>
    <meta name="description" content="{{ $post->excerpt ?: \Illuminate\Support\Str::limit(strip_tags((string) $post->body), 160) }}">
    <meta name="theme-color" content="#1D906F">

    {{-- Favicon: logo ứng dụng xanh ngọc --}}
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('pwa/icon-192.png') }}">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">

    {{-- Chống nháy giao diện: gán `data-theme` trước khi trình duyệt vẽ. --}}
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

        {{-- ĐÃ BỎ thanh tab trong header (Bài viết / Tính năng).
             Bấm vào logo ở góc trên bên trái → về trang chủ. --}}

        <div class="d-flex align-items-center gap-2">
            {{-- Chuyển giao diện sáng / tối / theo hệ điều hành. --}}
            <button class="sap-landing-theme-btn" type="button"
                    data-theme-toggle data-dock-tip="Giao diện"
                    aria-label="Giao diện" aria-live="polite">
                <i class="bi bi-moon-stars" data-theme-icon></i>
            </button>

            {{-- Đã đăng nhập: header đồng bộ với giao diện tài khoản. --}}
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
                {{-- Khách: 1 cổng đăng nhập + đăng ký. --}}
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

<main class="sap-post-detail">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-12 col-lg-9">

                <a href="{{ route('home') }}#bai-viet" class="btn btn-sm btn-light mb-4">
                    <i class="bi bi-arrow-left me-1"></i>Về trang chủ
                </a>

                <span class="sap-home-post-cat d-inline-block">
                    {{ \App\Models\LandingPost::categoryLabel($post->category) }}
                </span>

                <h1 class="sap-post-detail-title">{{ $post->title }}</h1>

                <div class="sap-post-detail-meta">
                    @if ($post->published_at)
                        <span>
                            <i class="bi bi-calendar3 me-1"></i>
                            {{ $post->published_at->format('d/m/Y') }}
                        </span>
                    @endif
                    <span>
                        <i class="bi bi-eye me-1"></i>
                        {{ number_format($post->views) }} lượt xem
                    </span>
                </div>

                @if ($post->coverUrl())
                    <div class="sap-post-detail-cover">
                        <img src="{{ $post->coverUrl() }}" alt="{{ $post->title }}">
                    </div>
                @endif

                <div class="sap-post-detail-body">
                    {{ $post->body ?: $post->excerpt }}
                </div>

                @if ($related->isNotEmpty())
                    <hr class="my-5">

                    <h2 class="h5 fw-semibold mb-3">Bài viết liên quan</h2>

                    <div class="row g-4">
                        @foreach ($related as $item)
                            <div class="col-12 col-md-4">
                                <div class="sap-home-post-card">
                                    <a href="{{ route('landing.post.show', $item->slug) }}"
                                       class="sap-home-post-cover">
                                        @if ($item->coverUrl())
                                            <img src="{{ $item->coverUrl() }}" alt="{{ $item->title }}">
                                        @else
                                            <span class="sap-home-post-cover-empty">
                                                <i class="bi bi-image"></i>
                                            </span>
                                        @endif
                                    </a>
                                    <div class="sap-home-post-body">
                                        <h3 class="sap-home-post-title">
                                            <a href="{{ route('landing.post.show', $item->slug) }}"
                                               class="text-decoration-none text-reset">
                                                {{ $item->title }}
                                            </a>
                                        </h3>
                                        <div class="sap-home-post-meta">
                                            <a href="{{ route('landing.post.show', $item->slug) }}">
                                                Đọc tiếp <i class="bi bi-arrow-right"></i>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

            </div>
        </div>
    </div>
</main>

<footer class="sap-landing-footer">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-3">
        <span>&copy; {{ date('Y') }} {{ config('app.name') }}</span>
        <nav class="sap-landing-footer-links">
            <a href="{{ route('home') }}">Trang chủ</a>
            <a href="{{ route('login') }}">Đăng nhập</a>
            <a href="{{ route('register') }}">Đăng ký tổ chức</a>
        </nav>
    </div>
</footer>

</body>
</html>
