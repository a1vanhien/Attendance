<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Đăng nhập') — {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
</head>
<body class="sap-auth-body">
<div class="sap-auth-wrapper">
    {{-- Nút quay lại trang chủ — hiện trên MỌI trang đăng nhập / đăng ký --}}
    <a href="{{ route('home') }}" class="sap-auth-back-home">
        <i class="bi bi-arrow-left me-1"></i>Về trang chủ
    </a>

    <div class="sap-auth-card">
        <div class="sap-auth-brand">
            <span class="sap-brand-mark">SA</span>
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
