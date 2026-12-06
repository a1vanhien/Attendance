@extends('layouts.app')

@section('title', $course ? 'Sửa khóa học' : 'Tạo khóa học')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">{{ $course ? 'Sửa khóa học' : 'Tạo khóa học' }}</h1>
            <p class="text-muted small mb-0">
                <a href="{{ route('organization.teaching-courses.index') }}" class="text-decoration-none">
                    <i class="bi bi-arrow-left me-1"></i>Quay lại danh sách khóa học
                </a>
            </p>
        </div>
    </div>

    <form method="POST"
          action="{{ $course ? route('organization.teaching-courses.update', $course) : route('organization.teaching-courses.store') }}">
        @csrf
        @if ($course)
            @method('PUT')
        @endif

        <div class="row g-3">
            <div class="col-12 col-lg-8">
                <div class="sap-card">
                    <div class="sap-card-header">
                        <h2 class="sap-card-title">Thông tin khóa học</h2>
                    </div>

                    <div class="sap-card-body">
                        <div class="row g-3">
                            @include('organization.teaching-courses.partials.form-fields', [
                                'course' => $course,
                                'statuses' => $statuses,
                            ])
                        </div>

                        <div class="d-flex gap-2 mt-4">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-lg me-1"></i>{{ $course ? 'Lưu thay đổi' : 'Tạo khóa học' }}
                            </button>
                            <a href="{{ route('organization.teaching-courses.index') }}" class="btn btn-outline-secondary">Huỷ</a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-4">
                <div class="sap-card">
                    <div class="sap-card-header">
                        <h2 class="sap-card-title">Hướng dẫn</h2>
                    </div>
                    <div class="sap-card-body">
                        <ul class="small text-muted ps-3 mb-0 d-flex flex-column gap-2">
                            <li><strong>Khóa học</strong> là lớp học do bạn (giảng viên) phụ trách — gom sinh viên từ nhiều lớp của tổ chức.</li>
                            <li>Khoảng thời gian dùng để lọc và báo cáo — đặt <strong>ngày bắt đầu / ngày kết thúc</strong> thay vì học kỳ, năm học.</li>
                            <li>Sau khi tạo, bấm <strong>Thêm sinh viên</strong> để chọn sinh viên trong danh sách (có tìm kiếm, lọc theo lớp và khoa).</li>
                            <li>Mỗi sinh viên chỉ xuất hiện một lần trong khóa học, dù thuộc nhiều lớp.</li>
                            <li>Từ trang chi tiết khóa học, bấm <strong>Mở phiên điểm danh</strong> để tạo phiên — danh sách tham gia lấy từ sinh viên của khóa học.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </form>
@endsection
