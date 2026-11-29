@extends('layouts.auth')

@section('title', 'Quên mật khẩu')

@section('content')
    <h2 class="h5 fw-semibold mb-1">Quên mật khẩu</h2>
    <p class="text-muted small mb-4">
        Nhập email đã đăng ký, chúng tôi sẽ gửi liên kết đặt lại mật khẩu.
    </p>

    @if (session('status'))
        <div class="alert alert-success py-2 small" role="alert">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('password.email') }}" novalidate>
        @csrf

        <div class="mb-4">
            <label for="email" class="form-label small fw-medium">Email</label>
            <input type="email" name="email" id="email" value="{{ old('email') }}"
                   class="form-control @error('email') is-invalid @enderror"
                   required autofocus autocomplete="email">
            @error('email')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">
            <i class="bi bi-envelope me-1"></i>Gửi liên kết đặt lại
        </button>
    </form>

    <p class="text-center small text-muted mt-4 mb-0">
        <a href="{{ route('login') }}" class="fw-medium text-decoration-none">← Quay lại đăng nhập</a>
    </p>
@endsection
