@extends('layouts.auth')

@section('title', 'Đăng nhập')

@section('content')
    {{-- MỘT form đăng nhập duy nhất cho MỌI vai trò:
         nhân viên / quản trị viên / giảng viên / sinh viên / học viên.
         Sau khi đăng nhập, hệ thống tự định tuyến theo vai trò
         (xem `PostLoginRedirect`). --}}
    <form method="POST" action="{{ route('login') }}" novalidate>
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

        <div class="d-flex align-items-center justify-content-between mb-3">
            <div class="form-check">
                <input type="checkbox" name="remember" id="remember" class="form-check-input"
                       {{ old('remember') ? 'checked' : '' }}>
                <label class="form-check-label small" for="remember">Ghi nhớ đăng nhập</label>
            </div>

            <a href="{{ route('password.request') }}" class="small text-decoration-none">Quên mật khẩu?</a>
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">
            <i class="bi bi-box-arrow-in-right me-1"></i>Đăng nhập
        </button>
    </form>

    <div class="sap-auth-alt-links">
        <p class="small text-muted mb-0">
            <i class="bi bi-info-circle me-1"></i>
            Tài khoản cá nhân (học sinh, sinh viên, nhân viên) do quản trị viên của
            tổ chức cấp — sau khi đăng nhập, hệ thống tự mở đúng khu vực làm việc
            tương ứng với vai trò của bạn.
        </p>
    </div>

    <p class="text-center small text-muted mt-4 mb-0">
        Chưa có tài khoản?
        <a href="{{ route('register') }}" class="fw-medium text-decoration-none">Đăng ký tổ chức</a>
    </p>

    <p class="text-center small mt-3 mb-0">
        <a href="{{ route('home') }}" class="text-decoration-none">
            <i class="bi bi-arrow-left me-1"></i>Về trang chủ
        </a>
    </p>
@endsection
