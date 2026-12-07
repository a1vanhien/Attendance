<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hồ sơ đang chờ duyệt — {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
</head>
<body class="sap-auth-body">
<div class="sap-auth-wrapper">
    {{-- Logo ứng dụng — bấm vào → về trang chủ (đồng bộ mọi trang). --}}
    <a href="{{ route('home') }}" class="sap-auth-logo"
       title="Về trang chủ" aria-label="Về trang chủ">
        <img src="{{ asset('images/app-mark-white-128.png') }}" alt="{{ config('app.name') }}">
    </a>

    <div class="sap-auth-card text-center">
        <span class="sap-avatar mx-auto mb-3" style="width:56px;height:56px;font-size:1.5rem;">
            <i class="bi bi-hourglass-split"></i>
        </span>

        <h1 class="h5 fw-semibold mb-2">Hồ sơ đang chờ duyệt</h1>

        <p class="text-muted small mb-4">
            Hồ sơ tổ chức và yêu cầu thuê bao của bạn đã được gửi tới Super Admin.
            Chúng tôi sẽ thông báo qua email khi tổ chức được duyệt và kích hoạt.
        </p>

        @if (session('status'))
            <div class="alert alert-success py-2 small" role="alert">{{ session('status') }}</div>
        @endif

        <a href="{{ route('login') }}" class="btn btn-primary w-100 py-2 fw-medium">
            <i class="bi bi-box-arrow-in-right me-1"></i>Về trang đăng nhập
        </a>
    </div>
</div>
</body>
</html>
