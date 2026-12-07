<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- Cấu hình realtime (Laravel Reverb) — dùng cho Echo/WebSocket --}}
    <meta name="reverb-key" content="{{ config('broadcasting.connections.reverb.key') }}">
    <meta name="reverb-host" content="{{ config('broadcasting.connections.reverb.options.host') }}">
    <meta name="reverb-port" content="{{ config('broadcasting.connections.reverb.options.port') }}">
    <meta name="reverb-scheme" content="{{ config('broadcasting.connections.reverb.options.scheme') }}">

    <title>@yield('title', 'Dashboard') — {{ config('app.name') }}</title>

    {{-- Thương hiệu tổ chức (GĐ8 — hạng mục 8.6) --}}
    @if (! empty($brandingCss))
        <style>
            :root {
                @foreach ($brandingCss as $variable => $value)
                    {{ $variable }}: {{ $value }};
                @endforeach
            }
        </style>
    @endif

    {{-- PWA (GĐ6 — hạng mục 6.7) --}}
    <link rel="manifest" href="{{ route('pwa.manifest') }}">
    <meta name="theme-color" content="#1D906F">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">
    <meta name="mobile-web-app-capable" content="yes">

    {{-- Favicon: logo ứng dụng xanh ngọc (SVG cho trình duyệt hiện đại,
         PNG/ICO dự phòng cho trình duyệt cũ / bookmark). --}}
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('pwa/icon-192.png') }}">
    <link rel="icon" type="image/png" sizes="512x512" href="{{ asset('pwa/icon-512.png') }}">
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

         Nếu không có bước này, trang sẽ nháy sáng 1–2 frame trước khi
         chuyển sang chế độ tối.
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

                var meta = document.querySelector('meta[name="theme-color"]');
                if (meta) {
                    meta.setAttribute('content', theme === 'dark' ? '#101827' : '#f5f7fb');
                }
            } catch (e) {
                document.documentElement.setAttribute('data-theme', 'light');
            }
        })();
    </script>

    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
    @stack('head')
</head>
{{-- Thanh điều hướng nổi kiểu iOS ở đáy — dùng cho MỌI vai trò.
     Menu xếp NGANG trong 1 thanh pill nổi ở đáy màn hình.
     Menu DỌC cũ (sidebar) đã bị gỡ hoàn toàn. --}}
@php
    $glassNavUser = auth()->user();
    $hasGlassNav = $glassNavUser !== null;
@endphp

@if ($hasGlassNav)
    {{-- Chừa chỗ ở đáy để thanh nổi không che nội dung. --}}
    <body class="sap-body has-glass-nav">
@else
    <body class="sap-body">
@endif
<div class="sap-layout">

    <div class="sap-main">
        {{-- Dock tiện ích nổi ở góc trên bên phải (thay thế header cũ). --}}
        @include('layouts.partials.utility-dock')

        {{-- Thanh tìm kiếm + bộ lọc: NỔI CỐ ĐỊNH ở trên, chính giữa màn hình.
                 Luôn thấy khi cuộn — giống kiểu dãy icon ở dock. --}}
        @include('layouts.partials.search-bar')

        <main class="sap-content">
            {{-- Thông báo flash (session) hiển thị dạng TOAST góc dưới bên phải.
                 Giữ dạng ẩn trong DOM, JS đọc nội dung rồi bật toast và xoá node. --}}
            @if (session('status'))
                <div class="sap-flash" data-sap-flash="success" hidden>{{ session('status') }}</div>
            @endif

            @if (session('error'))
                <div class="sap-flash" data-sap-flash="error" hidden>{{ session('error') }}</div>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>

        <footer class="sap-footer">
            <span>&copy; {{ date('Y') }} {{ config('app.name') }}</span>
            <span class="sap-footer-sep">·</span>
            <span>Phiên bản {{ config('app.version', '1.0.0') }}</span>
        </footer>
    </div>
</div>

{{-- Toast thông báo --}}
<div class="sap-toast-stack" id="sap-toast-stack"></div>

@if ($hasGlassNav)
    {{-- Thanh menu nổi NGANG ở đáy màn hình (kiểu iOS). --}}
    @include('layouts.partials.glass-nav')
@endif

@stack('scripts')
</body>
</html>
