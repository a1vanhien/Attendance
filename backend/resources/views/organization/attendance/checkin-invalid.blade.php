@extends('layouts.app')

@section('title', 'Mã QR điểm danh không hợp lệ')

@section('content')
    <div class="row justify-content-center">
        <div class="col-12 col-md-8 col-lg-6">
            <div class="sap-card">
                <div class="sap-card-body text-center py-5">
                    <i class="bi bi-shield-exclamation text-danger" style="font-size: 3rem;"></i>

                    <h1 class="h5 fw-semibold mt-3 mb-2">Mã QR không còn hiệu lực</h1>

                    <p class="text-muted small mb-4">
                        {{ $reason ?? 'Mã QR bạn vừa quét đã hết hạn hoặc không còn đúng với phiên điểm danh hiện tại.' }}
                        @if (! empty($sessionCode))
                            <br>
                            Mã phiên: <code>{{ $sessionCode }}</code>.
                        @endif
                        <br>
                        Vui lòng quét lại mã QR mới trên màn hình giảng viên.
                    </p>

                    <div class="d-flex flex-wrap gap-2 justify-content-center">
                        <button class="btn btn-outline-secondary" type="button" onclick="window.location.reload()">
                            <i class="bi bi-arrow-clockwise me-1"></i>Quét lại
                        </button>
                        <a href="{{ route('member.portal.index') }}" class="btn btn-primary">
                            <i class="bi bi-house-door me-1"></i>Về cổng thành viên
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
