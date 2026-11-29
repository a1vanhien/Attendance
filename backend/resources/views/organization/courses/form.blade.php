@extends('layouts.app')

@section('title', $course ? 'Sửa khóa học' : 'Thêm khóa học')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">{{ $course ? 'Cập nhật khóa học' : 'Thêm khóa học' }}</h1>
            <p class="text-muted small mb-0">
                <a href="{{ route('organization.courses.index') }}" class="text-decoration-none">
                    <i class="bi bi-arrow-left me-1"></i>Quay lại danh sách
                </a>
            </p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Thông tin khóa học</h2>
                </div>

                <div class="sap-card-body">
                    <form method="POST"
                          action="{{ $course ? route('organization.courses.update', $course) : route('organization.courses.store') }}">
                        @csrf
                        @if ($course)
                            @method('PUT')
                        @endif

                        <div class="row g-3">
                            @include('organization.courses.partials.form-fields', [
                                'course' => $course,
                                'vertical' => $vertical,
                                'departments' => $departments,
                                'types' => $types,
                            ])
                        </div>

                        <div class="d-flex gap-2 mt-4">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-lg me-1"></i>{{ $course ? 'Lưu thay đổi' : 'Thêm khóa học' }}
                            </button>
                            <a href="{{ route('organization.courses.index') }}" class="btn btn-outline-secondary">Huỷ</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
