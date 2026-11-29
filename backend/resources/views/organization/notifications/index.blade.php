@extends('layouts.app')

@section('title', 'Gửi thông báo')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Gửi thông báo</h1>
            <p class="text-muted small mb-0">
                Gửi thông báo tới nhóm thành viên trong {{ $organization->name }}.
                Thông báo xuất hiện trong hộp thư của từng người nhận.
            </p>
        </div>

        <a href="{{ route('notifications.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-bell me-1"></i>Hộp thư của tôi
        </a>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Nội dung thông báo</h2>
                </div>

                <div class="sap-card-body">
                    <form method="POST" action="{{ route('organization.notifications.store') }}">
                        @csrf

                        <div class="mb-3">
                            <label for="title" class="form-label small fw-medium">Tiêu đề</label>
                            <input type="text" name="title" id="title" maxlength="190" required
                                   class="form-control @error('title') is-invalid @enderror"
                                   value="{{ old('title') }}">
                            @error('title')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label for="body" class="form-label small fw-medium">Nội dung</label>
                            <textarea name="body" id="body" rows="5" required
                                      class="form-control @error('body') is-invalid @enderror">{{ old('body') }}</textarea>
                            @error('body')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label for="audience" class="form-label small fw-medium">Nhóm đối tượng</label>
                                <select name="audience" id="audience" required
                                        class="form-select @error('audience') is-invalid @enderror">
                                    @foreach ($groups as $key => $group)
                                        <option value="{{ $key }}" @selected(old('audience', 'all') === $key)>
                                            {{ $group['label'] }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('audience')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-6">
                                <label for="severity" class="form-label small fw-medium">Mức độ</label>
                                <select name="severity" id="severity" class="form-select">
                                    <option value="info" @selected(old('severity') === 'info')>Thông tin</option>
                                    <option value="warning" @selected(old('severity') === 'warning')>Cảnh báo</option>
                                    <option value="critical" @selected(old('severity') === 'critical')>Khẩn cấp</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="role_slugs" class="form-label small fw-medium">
                                Giới hạn theo vai trò <span class="text-muted">(không bắt buộc)</span>
                            </label>
                            <select name="role_slugs[]" id="role_slugs" multiple
                                    class="form-select @error('role_slugs') is-invalid @enderror"
                                    size="{{ min(6, max(2, $roles->count())) }}">
                                @foreach ($roles as $role)
                                    <option value="{{ $role->slug }}" @selected(in_array($role->slug, (array) old('role_slugs', []), true))>
                                        {{ $role->name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('role_slugs')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="form-text">Giữ Ctrl / Cmd để chọn nhiều vai trò.</div>
                        </div>

                        <div class="mb-4">
                            <label for="action_url" class="form-label small fw-medium">
                                Liên kết đến <span class="text-muted">(không bắt buộc)</span>
                            </label>
                            <input type="text" name="action_url" id="action_url" maxlength="255"
                                   class="form-control @error('action_url') is-invalid @enderror"
                                   value="{{ old('action_url') }}" placeholder="/organization/attendance/sessions">
                            @error('action_url')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-send me-1"></i>Gửi thông báo
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">Lưu ý</h2>
                </div>
                <div class="sap-card-body small text-muted">
                    <ul class="mb-0 ps-3">
                        <li class="mb-2">Thông báo được gửi vào hộp thư trong ứng dụng của từng người nhận.</li>
                        <li class="mb-2">Người nhận sẽ thấy badge đếm chưa đọc trên thanh đầu.</li>
                        <li class="mb-2">Chọn thêm vai trò để giới hạn thêm phạm vi nhận thông báo.</li>
                        <li>Thông báo không vượt ra ngoài tổ chức — không tổ chức nào khác nhận được.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection
