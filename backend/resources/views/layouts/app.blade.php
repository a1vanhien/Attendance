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
    <meta name="theme-color" content="#0f172a">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">
    <meta name="mobile-web-app-capable" content="yes">
    <link rel="apple-touch-icon" href="{{ asset('pwa/icon-192.svg') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('pwa/icon-192.svg') }}">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">

    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="sap-body">
<div class="sap-layout">

    {{-- Sidebar --}}
    @include('layouts.partials.sidebar')

    <div class="sap-main">
        {{-- Header --}}
        @include('layouts.partials.header')

        <main class="sap-content">
            @if (session('status'))
                <div class="alert alert-success" role="alert">{{ session('status') }}</div>
            @endif

            @if (session('error'))
                <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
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

@stack('scripts')
</body>
</html>
