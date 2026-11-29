@extends('layouts.app')

@section('title', 'Link điểm danh không hợp lệ')

@section('content')
    <div class="row justify-content-center">
        <div class="col-12 col-md-8 col-lg-6">
            <div class="sap-card">
                <div class="sap-card-body text-center py-5">
                    <i class="bi bi-shield-exclamation text-danger" style="font-size: 3rem;"></i>

                    <h1 class="h5 fw-semibold mt-3 mb-2">Link điểm danh không hợp lệ</h1>

                    <p class="text-muted small mb-4">
                        Link bạn mở đã hết hạn hoặc không còn đúng với phiên
                        <strong>{{ $session->title }}</strong>.
                        Vui lòng quét lại mã QR trên màn hình giảng viên.
                    </p>

                    <div class="d-flex flex-wrap gap-2 justify-content-center">
                        <a href="{{ route('member.portal.index') }}" class="btn btn-primary">
                            <i class="bi bi-house-door me-1"></i>Về cổng thành viên
                        </a>
                        <button class="btn btn-outline-secondary" type="button" onclick="window.location.reload()">
                            <i class="bi bi-arrow-clockwise me-1"></i>Tải lại
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
