@extends('layouts.auth')

@section('title', 'Đăng ký tổ chức')

@section('content')
    <h2 class="h5 fw-semibold mb-1">Đăng ký tổ chức mới</h2>
    <p class="text-muted small mb-4">Hồ sơ sẽ được Super Admin duyệt trước khi kích hoạt.</p>

    <form method="POST" action="{{ route('register.store') }}" novalidate>
        @csrf

        <p class="text-uppercase small fw-semibold text-muted mb-2">Thông tin tổ chức</p>

        <div class="mb-3">
            <label for="organization_name" class="form-label small fw-medium">Tên tổ chức <span class="text-danger">*</span></label>
            <input type="text" name="organization_name" id="organization_name"
                   value="{{ old('organization_name') }}"
                   class="form-control @error('organization_name') is-invalid @enderror" required>
            @error('organization_name')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="organization_type" class="form-label small fw-medium">Loại tổ chức <span class="text-danger">*</span></label>
            <select name="organization_type" id="organization_type"
                    class="form-select @error('organization_type') is-invalid @enderror" required>
                <option value="">-- Chọn loại --</option>
                @foreach ($types as $type)
                    <option value="{{ $type }}" @selected(old('organization_type', $defaultType) === $type)
                            data-description="{{ $typeDescriptions[$type] ?? '' }}">
                        {{ \App\Models\Organization::typeLabel($type) }}
                    </option>
                @endforeach
            </select>
            @error('organization_type')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
            <small class="text-muted d-block mt-1" id="organization-type-hint">
                {{ $typeDescriptions[$defaultType] ?? '' }}
            </small>
        </div>

        <div class="mb-4">
            <label class="form-label small fw-medium">Gói dịch vụ mong muốn <span class="text-danger">*</span></label>
            <p class="text-muted small mb-2">
                Yêu cầu thuê bao sẽ được gửi tới Super Admin. Tổ chức chỉ được kích hoạt
                sau khi yêu cầu được duyệt.
            </p>
            <div class="d-flex flex-column gap-2">
                @forelse ($plans as $plan)
                    <div class="form-check border rounded p-2 px-3">
                        <input type="radio" name="plan_id" id="plan_{{ $plan->getKey() }}"
                               value="{{ $plan->getKey() }}"
                               class="form-check-input @error('plan_id') is-invalid @enderror"
                               @checked((int) old('plan_id', $loop->first ? $plan->getKey() : 0) === (int) $plan->getKey())
                               required>
                        <label class="form-check-label w-100" for="plan_{{ $plan->getKey() }}">
                            <span class="fw-medium">{{ $plan->name }}</span>
                            <span class="text-muted small">
                                — {{ $plan->duration_days }} ngày
                                @if ($plan->max_members !== null)
                                    · tối đa {{ $plan->max_members }} thành viên
                                @else
                                    · không giới hạn thành viên
                                @endif
                            </span>
                            <span class="d-block small text-muted">{{ $plan->description }}</span>
                        </label>
                    </div>
                @empty
                    <p class="small text-muted mb-0">
                        Hiện chưa có gói dịch vụ nào khả dụng. Vui lòng liên hệ Super Admin.
                    </p>
                @endforelse
            </div>
            @error('plan_id')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="contact_email" class="form-label small fw-medium">Email liên hệ <span class="text-danger">*</span></label>
            <input type="email" name="contact_email" id="contact_email"
                   value="{{ old('contact_email') }}"
                   class="form-control @error('contact_email') is-invalid @enderror" required>
            @error('contact_email')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="row g-3 mb-3">
            <div class="col-6">
                <label for="contact_name" class="form-label small fw-medium">Người liên hệ <span class="text-danger">*</span></label>
                <input type="text" name="contact_name" id="contact_name" value="{{ old('contact_name') }}"
                       class="form-control @error('contact_name') is-invalid @enderror" required>
                @error('contact_name')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
            <div class="col-6">
                <label for="contact_phone" class="form-label small fw-medium">Điện thoại</label>
                <input type="tel" name="contact_phone" id="contact_phone" value="{{ old('contact_phone') }}"
                       class="form-control">
            </div>
        </div>

        <div class="mb-3">
            <label for="tax_code" class="form-label small fw-medium">Mã số thuế</label>
            <input type="text" name="tax_code" id="tax_code" value="{{ old('tax_code') }}"
                   class="form-control">
        </div>

        <div class="mb-3">
            <label for="address" class="form-label small fw-medium">Địa chỉ</label>
            <input type="text" name="address" id="address" value="{{ old('address') }}"
                   class="form-control">
        </div>

        <hr class="my-4">

        <p class="text-uppercase small fw-semibold text-muted mb-2">Tài khoản quản trị</p>

        <div class="mb-3">
            <label for="admin_name" class="form-label small fw-medium">Họ tên <span class="text-danger">*</span></label>
            <input type="text" name="admin_name" id="admin_name" value="{{ old('admin_name') }}"
                   class="form-control @error('admin_name') is-invalid @enderror" required>
            @error('admin_name')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="admin_email" class="form-label small fw-medium">Email đăng nhập <span class="text-danger">*</span></label>
            <input type="email" name="admin_email" id="admin_email" value="{{ old('admin_email') }}"
                   class="form-control @error('admin_email') is-invalid @enderror" required>
            @error('admin_email')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="admin_phone" class="form-label small fw-medium">Điện thoại</label>
            <input type="tel" name="admin_phone" id="admin_phone" value="{{ old('admin_phone') }}"
                   class="form-control">
        </div>

        <div class="row g-3 mb-3">
            <div class="col-6">
                <label for="password" class="form-label small fw-medium">Mật khẩu <span class="text-danger">*</span></label>
                <input type="password" name="password" id="password"
                       class="form-control @error('password') is-invalid @enderror" required
                       autocomplete="new-password">
                @error('password')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
            <div class="col-6">
                <label for="password_confirmation" class="form-label small fw-medium">Xác nhận <span class="text-danger">*</span></label>
                <input type="password" name="password_confirmation" id="password_confirmation"
                       class="form-control" required autocomplete="new-password">
            </div>
        </div>

        <div class="form-check mb-4">
            <input type="checkbox" name="terms" value="1" id="terms"
                   class="form-check-input @error('terms') is-invalid @enderror"
                   {{ old('terms') ? 'checked' : '' }}>
            <label class="form-check-label small" for="terms">
                Tôi đồng ý với <a href="#" class="text-decoration-none">điều khoản sử dụng</a>
                và <a href="#" class="text-decoration-none">chính sách bảo mật</a>.
            </label>
            @error('terms')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">
            <i class="bi bi-building-add me-1"></i>Gửi hồ sơ đăng ký
        </button>
    </form>

    <p class="text-center small text-muted mt-4 mb-0">
        Đã có tài khoản?
        <a href="{{ route('login') }}" class="fw-medium text-decoration-none">Đăng nhập</a>
    </p>
@endsection

@push('scripts')
    <script>
        (function () {
            const select = document.getElementById('organization_type');
            const hint = document.getElementById('organization-type-hint');

            if (!select || !hint) {
                return;
            }

            const sync = function () {
                const option = select.options[select.selectedIndex];
                hint.textContent = option?.dataset.description || '';
            };

            select.addEventListener('change', sync);
            sync();
        })();
    </script>
@endpush
