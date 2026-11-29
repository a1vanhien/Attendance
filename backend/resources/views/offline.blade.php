@extends('layouts.app')

@section('title', 'Mất kết nối')

@section('content')
    <div class="sap-card">
        <div class="sap-card-body text-center py-5">
            <i class="bi bi-wifi-off display-4 text-muted"></i>
            <h2 class="h5 mt-3 fw-semibold">Không có kết nối mạng</h2>
            <p class="text-muted small">
                Ứng dụng đang hoạt động ngoại tuyến. Các thao tác điểm danh vẫn cần kết nối mạng.
            </p>
            <button type="button" class="btn btn-primary btn-sm" onclick="window.location.reload()">
                <i class="bi bi-arrow-clockwise me-1"></i>Thử lại
            </button>
        </div>
    </div>
@endsection
