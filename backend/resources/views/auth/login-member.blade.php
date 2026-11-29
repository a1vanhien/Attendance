@extends('layouts.auth')

@section('title', 'Đăng nhập cổng thành viên')

@section('content')
    <div class="sap-auth-portal-head">
        <span class="sap-auth-portal-icon"><i class="bi bi-mortarboard"></i></span>
        <div>
            <h2 class="h6 fw-semibold mb-1">Cổng thành viên</h2>
            <p class="text-muted small mb-0">
                Dành cho sinh viên, học viên và nhân viên — điểm danh QR, khuôn mặt, GPS
                và xem lịch sử của bạn.
            </p>
        </div>
    </div>

    <form method="POST" action="{{ route('login.member.attempt') }}" novalidate>
        @csrf

        <div class="mb-3">
            <label for="email" class="form-label small fw-medium">Email</label>
            <input type="email"
                   name="email"
                   id="email"
                   value="{{ old('email') }}"
                   class="form-control @error('email') is-invalid @enderror"
                   required
                   autofocus
                   autocomplete="username"
                   placeholder="email@truong.edu.vn">
            @error('email')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="password" class="form-label small fw-medium">Mật khẩu</label>
            <input type="password"
                   name="password"
                   id="password"
                   class="form-control @error('password') is-invalid @enderror"
                   required
                   autocomplete="current-password">
            @error('password')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-check mb-3">
            <input type="checkbox" name="remember" id="remember" class="form-check-input"
                   {{ old('remember') ? 'checked' : '' }}>
            <label class="form-check-label small" for="remember">Ghi nhớ đăng nhập</label>
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">
            <i class="bi bi-box-arrow-in-right me-1"></i>Đăng nhập cổng thành viên
        </button>
    </form>

    <div class="sap-auth-alt-links">
        <p class="small text-muted mb-2">
            <a href="{{ route('login') }}" class="fw-medium text-decoration-none">
                Đăng nhập dành cho nhân viên / quản trị
            </a>
        </p>
        <p class="small text-muted mb-0">
            <a href="{{ route('password.request') }}" class="text-decoration-none">Quên mật khẩu?</a>
        </p>
    </div>

    <p class="text-center small text-muted mt-4 mb-0">
        Chưa có tài khoản?
        <a href="{{ route('register') }}" class="fw-medium text-decoration-none">Đăng ký tổ chức (trường học / doanh nghiệp)</a>
        <br>
        <span class="d-block mt-1">
            Tài khoản cá nhân (học sinh, sinh viên, nhân viên) do quản trị viên của
            tổ chức cấp tự động — không thể tự đăng ký.
        </span>
    </p>
@endsection
