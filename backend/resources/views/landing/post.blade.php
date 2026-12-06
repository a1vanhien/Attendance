<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $post->title }} — {{ config('app.name') }}</title>
    <meta name="description" content="{{ $post->excerpt ?: \Illuminate\Support\Str::limit(strip_tags((string) $post->body), 160) }}">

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
            <a href="{{ route('home') }}#bai-viet">Bài viết</a>
            <a href="{{ route('home') }}#tinh-nang">Tính năng</a>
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
            <a href="{{ route('login.member') }}">Cổng thành viên</a>
            <a href="{{ route('register') }}">Đăng ký tổ chức</a>
        </nav>
    </div>
</footer>

</body>
</html>
