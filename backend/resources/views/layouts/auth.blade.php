<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Đăng nhập') — {{ config('app.name') }}</title>
    <meta name="theme-color" content="#1D906F">

    {{-- Favicon: logo ứng dụng xanh ngọc --}}
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('pwa/icon-192.png') }}">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
</head>
<body class="sap-auth-body">
<div class="sap-auth-wrapper">
    {{-- Logo ứng dụng ở góc trên bên trái — bấm vào → về trang chủ.
         Thay cho nút "← Về trang chủ" (trùng lặp với logo ở mọi trang khác).
         Dùng bản `app-mark-white` (cắt sát nội dung) trên nền teal. --}}
    <a href="{{ route('home') }}" class="sap-auth-logo"
       title="Về trang chủ" aria-label="Về trang chủ">
        <img src="{{ asset('images/app-mark-white-128.png') }}" alt="{{ config('app.name') }}">
    </a>

    <div class="sap-auth-card">
        <div class="sap-auth-brand">
            <img src="{{ asset('images/app-mark-128.png') }}" alt="{{ config('app.name') }}"
                 class="sap-auth-brand-logo" width="44" height="44">
            <div>
                <h1>{{ config('app.name') }}</h1>
                <p>Nền tảng quản lý điểm danh thông minh đa tổ chức</p>
            </div>
        </div>

        @yield('content')
    </div>
</div>
@stack('scripts')
</body>
</html>
