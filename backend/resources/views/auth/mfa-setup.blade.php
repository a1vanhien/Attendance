@extends('layouts.auth')

@section('title', 'Thiết lập xác thực 2 yếu tố')

@section('content')
    <p class="small text-muted mb-4">
        Tổ chức của bạn yêu cầu xác thực 2 yếu tố (2FA). Hãy quét mã QR bằng ứng dụng
        xác thực (Google Authenticator, Microsoft Authenticator, Authy…) rồi nhập mã 6 chữ số
        để xác nhận.
    </p>

    <form method="POST" action="{{ route('mfa.confirm') }}" novalidate>
        @csrf

        <div class="mb-3 text-center">
            <div class="d-inline-block p-3 bg-white rounded border">
                <img src="https://api.qrserver.com/v1/create-qr-code/?size=180x180&margin=8&data={{ urlencode($uri) }}"
                     alt="Mã QR đăng ký xác thực 2 yếu tố" class="rounded" width="180" height="180">
            </div>
        </div>

        <details class="mb-3">
            <summary class="small text-muted" style="cursor: pointer;">Không quét được? Nhập khoá thủ công</summary>
            <div class="mt-2">
                <label for="secret" class="form-label small fw-medium">Khoá bí mật</label>
                <input type="text" id="secret" value="{{ $secret }}" readonly
                       class="form-control form-control-sm font-monospace" onclick="this.select()">
            </div>
        </details>

        <div class="mb-3">
            <label for="code" class="form-label small fw-medium">Mã xác thực (6 chữ số)</label>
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
            <i class="bi bi-shield-check me-1"></i>Xác nhận &amp; bật 2FA
        </button>
    </form>
@endsection
