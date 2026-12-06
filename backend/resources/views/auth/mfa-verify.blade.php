@extends('layouts.auth')

@section('title', 'Xác thực 2 yếu tố')

@section('content')
    <p class="small text-muted mb-4">
        Nhập mã 6 chữ số từ ứng dụng xác thực để tiếp tục.
    </p>

    <form method="POST" action="{{ route('mfa.verify.submit') }}" novalidate>
        @csrf

        <div class="mb-3">
            <label for="code" class="form-label small fw-medium">Mã xác thực</label>
            <input type="text"
                   name="code"
                   id="code"
                   inputmode="numeric"
                   pattern="[0-9]{6}"
                   maxlength="6"
                   autocomplete="one-time-code"
                   class="form-control text-center fs-5 @error('code') is-invalid @enderror"
                   required
                   autofocus>
            @error('code')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">
            <i class="bi bi-unlock me-1"></i>Xác thực
        </button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="text-center mt-3">
        @csrf
        <button type="submit" class="btn btn-link btn-sm text-decoration-none">Đăng xuất</button>
    </form>
@endsection
