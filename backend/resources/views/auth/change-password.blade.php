@extends('layouts.auth')

@section('title', 'Đổi mật khẩu')

@section('content')
    <h2 class="h5 fw-semibold mb-1">Đổi mật khẩu</h2>
    <p class="text-muted small mb-4">
        Tài khoản của bạn vừa được quản trị viên đặt lại mật khẩu.
        Vui lòng đặt mật khẩu mới trước khi tiếp tục sử dụng hệ thống.
    </p>

    @if (session('status'))
        <div class="alert alert-success py-2 small" role="alert">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('password.change.store') }}" novalidate>
        @csrf

        <div class="mb-3">
            <label for="current_password" class="form-label small fw-medium">Mật khẩu hiện tại</label>
            <input type="password" name="current_password" id="current_password"
                   class="form-control @error('current_password') is-invalid @enderror"
                   required autocomplete="current-password">
            @error('current_password')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="password" class="form-label small fw-medium">Mật khẩu mới</label>
            <input type="password" name="password" id="password"
                   class="form-control @error('password') is-invalid @enderror"
                   required minlength="8" autocomplete="new-password">
            @error('password')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
            <div class="form-text">Tối thiểu 8 ký tự.</div>
        </div>

        <div class="mb-4">
            <label for="password_confirmation" class="form-label small fw-medium">Xác nhận mật khẩu mới</label>
            <input type="password" name="password_confirmation" id="password_confirmation"
                   class="form-control" required minlength="8" autocomplete="new-password">
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">
            <i class="bi bi-shield-lock me-1"></i>Đổi mật khẩu
        </button>
    </form>
@endsection
