@extends('layouts.app')

@section('title', 'Thêm thành viên')

@section('content')
    {{--
        Trang dự phòng — form thêm / sửa thành viên nay chạy dạng popup modal
        ngay trên trang "Tài khoản" (/organization/members).

        Route cũ (/organization/members/create, /organization/members/{id}/edit)
        chuyển hướng về đây qua controller.
    --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Thêm thành viên</h1>
            <p class="text-muted small mb-0">
                <a href="{{ route('organization.members.index') }}" class="text-decoration-none">
                    <i class="bi bi-arrow-left me-1"></i>Quay lại danh sách
                </a>
            </p>
        </div>
    </div>

    <div class="sap-card">
        <div class="sap-card-body text-center py-5">
            <i class="bi bi-window-stack fs-1 text-muted d-block mb-3"></i>
            <p class="mb-3">Form thêm {{ $vertical->teacherLabel ?? 'thành viên' }} nay nằm trong popup trên trang danh sách.</p>
            <a href="{{ route('organization.members.index', ['group' => 'teachers', 'modal' => 'create']) }}"
               class="btn btn-primary">
                <i class="bi bi-person-plus me-1"></i>Mở form thêm {{ $vertical->teacherLabel ?? 'giảng viên' }}
            </a>
        </div>
    </div>
@endsection
