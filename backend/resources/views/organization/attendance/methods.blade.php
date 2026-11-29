@extends('layouts.app')

@section('title', 'Cấu hình phương thức điểm danh')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Cấu hình phương thức điểm danh</h1>
            <p class="text-muted small mb-0">
                Chọn các phương thức được phép sử dụng trong tổ chức này.
            </p>
        </div>

        <a href="{{ route('organization.settings.index', ['tab' => 'methods']) }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-sliders me-1"></i>Mở trong Cài đặt tổ chức
        </a>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Phương thức được phép</h2>
                </div>

                <div class="sap-card-body">
                    @include('organization.settings.partials.methods')
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Lưu ý</h2>
                </div>
                <div class="sap-card-body">
                    <ul class="small text-muted ps-3 mb-0">
                        <li class="mb-2">
                            Phương thức mặc định được áp dụng khi tạo phiên mới nếu không chọn thủ công.
                        </li>
                        <li class="mb-2">
                            Tắt phương thức không ảnh hưởng các phiên đang mở — mỗi phiên có cấu hình riêng.
                        </li>
                        <li>
                            Khuôn mặt và GPS sẽ khả dụng ở Giai đoạn 4 và Giai đoạn 5.
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection
