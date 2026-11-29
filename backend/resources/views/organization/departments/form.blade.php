@extends('layouts.app')

@section('title', $department ? 'Sửa đơn vị' : 'Thêm đơn vị')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">
                {{ $department ? 'Cập nhật đơn vị' : 'Thêm đơn vị mới' }}
            </h1>
            <p class="text-muted small mb-0">
                <a href="{{ route('organization.departments.index') }}" class="text-decoration-none">
                    <i class="bi bi-arrow-left me-1"></i>Quay lại danh sách
                </a>
            </p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Thông tin đơn vị</h2>
                </div>

                <div class="sap-card-body">
                    <form method="POST"
                          action="{{ $department
                              ? route('organization.departments.update', $department)
                              : route('organization.departments.store') }}">
                        @csrf
                        @if ($department)
                            @method('PUT')
                        @endif

                        <div class="row g-3">
                            <div class="col-12 col-md-4">
                                <label for="code" class="form-label small fw-medium">
                                    Mã đơn vị <span class="text-danger">*</span>
                                </label>
                                <input type="text" name="code" id="code" value="{{ old('code', $department?->code) }}"
                                       class="form-control @error('code') is-invalid @enderror" required
                                       placeholder="VD: KHCN">
                                @error('code')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-md-8">
                                <label for="name" class="form-label small fw-medium">
                                    Tên đơn vị <span class="text-danger">*</span>
                                </label>
                                <input type="text" name="name" id="name" value="{{ old('name', $department?->name) }}"
                                       class="form-control @error('name') is-invalid @enderror" required
                                       placeholder="VD: Khoa Công nghệ thông tin">
                                @error('name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-md-6">
                                <label for="type" class="form-label small fw-medium">
                                    Loại đơn vị <span class="text-danger">*</span>
                                </label>
                                <select name="type" id="type"
                                        class="form-select @error('type') is-invalid @enderror" required>
                                    <option value="">-- Chọn loại --</option>
                                    @foreach ($types as $type)
                                        <option value="{{ $type }}" @selected(old('type', $department?->type) === $type)>
                                            {{ \App\Models\Department::typeLabel($type, $vertical ?? null) }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('type')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-md-6">
                                <label for="parent_id" class="form-label small fw-medium">Đơn vị cha</label>
                                <select name="parent_id" id="parent_id"
                                        class="form-select @error('parent_id') is-invalid @enderror">
                                    <option value="">— Không có (đơn vị cấp cao nhất) —</option>
                                    @foreach ($parentOptions as $option)
                                        <option value="{{ $option['id'] }}"
                                                @selected((int) old('parent_id', $department?->parent_id) === (int) $option['id'])>
                                            {{ $option['name'] }} ({{ $option['code'] }})
                                        </option>
                                    @endforeach
                                </select>
                                @error('parent_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <small class="text-muted">Để trống nếu đây là đơn vị cấp cao nhất.</small>
                            </div>

                            <div class="col-12 col-md-4">
                                <label for="sort_order" class="form-label small fw-medium">Thứ tự hiển thị</label>
                                <input type="number" name="sort_order" id="sort_order"
                                       value="{{ old('sort_order', $department?->sort_order ?? 0) }}"
                                       class="form-control @error('sort_order') is-invalid @enderror"
                                       min="0" max="9999">
                                @error('sort_order')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="d-flex gap-2 mt-4">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-lg me-1"></i>{{ $department ? 'Lưu thay đổi' : 'Thêm đơn vị' }}
                            </button>
                            <a href="{{ route('organization.departments.index') }}" class="btn btn-outline-secondary">
                                Huỷ
                            </a>
                        </div>
                    </form>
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
                        <li>Mã đơn vị là duy nhất trong phạm vi tổ chức.</li>
                        <li>Cơ cấu phân cấp không giới hạn cấp; đơn vị cha không thể là chính nó hoặc hậu duệ của nó.</li>
                        <li>Không thể xoá đơn vị còn đơn vị con hoặc còn thành viên.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection
