@extends('layouts.app')

@section('title', $classroom ? 'Sửa lớp học' : 'Thêm lớp học')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">{{ $classroom ? 'Cập nhật lớp học' : 'Thêm lớp học' }}</h1>
            <p class="text-muted small mb-0">
                <a href="{{ route('organization.classes.index') }}" class="text-decoration-none">
                    <i class="bi bi-arrow-left me-1"></i>Quay lại danh sách
                </a>
            </p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Thông tin lớp</h2>
                </div>

                <div class="sap-card-body">
                    <form method="POST"
                          action="{{ $classroom ? route('organization.classes.update', $classroom) : route('organization.classes.store') }}">
                        @csrf
                        @if ($classroom)
                            @method('PUT')
                        @endif

                        <div class="row g-3">
                            @include('organization.classes.partials.form-fields', [
                                'classroom' => $classroom,
                                'vertical' => $vertical,
                                'departments' => $departments,
                                'teachers' => $teachers,
                                'statuses' => $statuses,
                            ])
                        </div>

                        <div class="d-flex gap-2 mt-4">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-lg me-1"></i>{{ $classroom ? 'Lưu thay đổi' : 'Thêm lớp' }}
                            </button>
                            <a href="{{ route('organization.classes.index') }}" class="btn btn-outline-secondary">Huỷ</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
