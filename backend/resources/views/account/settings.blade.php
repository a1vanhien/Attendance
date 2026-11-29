@extends('layouts.app')

@section('title', 'Hồ sơ của tôi')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Hồ sơ của tôi</h1>
            <p class="text-muted small mb-0">
                Quản lý ảnh đại diện, thông tin cá nhân và bảo mật tài khoản của bạn.
            </p>
        </div>
    </div>

    <div class="row g-3">
        {{-- ============ ẢNH ĐẠI DIỆN ============ --}}
        <div class="col-12 col-lg-4">
            <div class="sap-card" data-avatar-crop>
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Ảnh đại diện</h2>
                </div>

                <div class="sap-card-body text-center">
                    <div class="d-flex justify-content-center mb-3">
                        <span class="sap-avatar is-image" style="width:96px;height:96px;font-size:2rem;"
                              data-avatar-preview-wrapper>
                            @if ($member?->avatar_path || $user->avatar_path)
                                <img src="{{ route('account.avatar') }}" alt="{{ $user->name }}">
                            @else
                                <span data-avatar-initials>{{ strtoupper(mb_substr($user->name ?? 'U', 0, 1)) }}</span>
                            @endif
                        </span>
                    </div>

                    <img src="" alt="" hidden data-avatar-preview class="d-none">

                    <input type="file" accept="image/jpeg,image/png,image/webp"
                           class="d-none" data-avatar-input>

                    <div class="d-flex flex-wrap gap-2 justify-content-center">
                        <button type="button" class="btn btn-outline-primary btn-sm" data-avatar-pick>
                            <i class="bi bi-image me-1"></i>Chọn ảnh
                        </button>

                        @if ($member?->avatar_path || $user->avatar_path)
                            <button type="button" class="btn btn-outline-danger btn-sm" data-avatar-remove>
                                <i class="bi bi-trash me-1"></i>Xoá ảnh đại diện
                            </button>
                        @endif
                    </div>

                    <p class="form-text mt-2 mb-0" data-avatar-status role="status"></p>

                    @if ($hasFaceTemplate)
                        <div class="alert alert-info mt-3 mb-0 py-2 px-3 small text-start">
                            <i class="bi bi-person-bounding-box me-1"></i>
                            Bạn đã đăng ký khuôn mặt. Ảnh chụp khi đăng ký
                            <strong>được dùng làm ảnh đại diện</strong> nếu quản trị viên cho phép.
                            Bạn có thể thay bằng ảnh khác hoặc xoá bất cứ lúc nào.
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- ============ THÔNG TIN + BẢO MẬT ============ --}}
        <div class="col-12 col-lg-8">
            {{-- Thông tin cá nhân --}}
            <div class="sap-card" id="profile">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Thông tin cá nhân</h2>
                </div>

                <div class="sap-card-body">
                    <form method="POST" action="{{ route('account.settings.profile') }}">
                        @csrf
                        @method('PUT')

                        <div class="row g-3">
                            <div class="col-12 col-md-6">
                                <label for="name" class="form-label small fw-medium">Họ và tên</label>
                                <input type="text" name="name" id="name"
                                       value="{{ old('name', $user->name) }}"
                                       class="form-control @error('name') is-invalid @enderror" required>
                                @error('name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-md-6">
                                <label for="email" class="form-label small fw-medium">Email</label>
                                <input type="email" id="email" value="{{ $user->email }}" class="form-control" disabled>
                                <div class="form-text">Email không thể thay đổi tại đây.</div>
                            </div>

                            <div class="col-12 col-md-6">
                                <label for="phone" class="form-label small fw-medium">Số điện thoại</label>
                                <input type="tel" name="phone" id="phone"
                                       value="{{ old('phone', $user->phone) }}"
                                       class="form-control @error('phone') is-invalid @enderror">
                                @error('phone')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label small fw-medium">Vai trò</label>
                                <input type="text" value="{{ $user->roleLabel() }}" class="form-control" disabled>
                            </div>
                        </div>

                        <div class="d-flex gap-2 mt-4">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-lg me-1"></i>Lưu thông tin
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Bảo mật --}}
            <div class="sap-card mt-3" id="security">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Bảo mật</h2>
                </div>

                <div class="sap-card-body">
                    <div class="row g-4">
                        {{-- Đổi mật khẩu --}}
                        <div class="col-12 col-lg-7">
                            <h3 class="h6 fw-semibold mb-3">
                                <i class="bi bi-key me-1"></i>Đổi mật khẩu
                            </h3>

                            <form method="POST" action="{{ route('account.password.update') }}">
                                @csrf

                                <div class="mb-3">
                                    <label for="current_password" class="form-label small fw-medium">Mật khẩu hiện tại</label>
                                    <input type="password" name="current_password" id="current_password"
                                           autocomplete="current-password"
                                           class="form-control @error('current_password') is-invalid @enderror" required>
                                    @error('current_password')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="mb-3">
                                    <label for="new_password" class="form-label small fw-medium">Mật khẩu mới</label>
                                    <input type="password" name="password" id="new_password"
                                           autocomplete="new-password" minlength="8"
                                           class="form-control @error('password') is-invalid @enderror" required>
                                    <div class="form-text">Tối thiểu 8 ký tự.</div>
                                    @error('password')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="mb-3">
                                    <label for="password_confirmation" class="form-label small fw-medium">Xác nhận mật khẩu mới</label>
                                    <input type="password" name="password_confirmation" id="password_confirmation"
                                           autocomplete="new-password" minlength="8" class="form-control" required>
                                </div>

                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-shield-lock me-1"></i>Đổi mật khẩu
                                </button>
                            </form>
                        </div>

                        {{-- 2FA --}}
                        <div class="col-12 col-lg-5">
                            <h3 class="h6 fw-semibold mb-3">
                                <i class="bi bi-shield-check me-1"></i>Xác thực 2 yếu tố
                            </h3>

                            @if ($user->mfa_enabled_at)
                                <p class="small text-muted">
                                    <i class="bi bi-shield-check text-success"></i>
                                    2FA đang bật (từ {{ $user->mfa_enabled_at->format('d/m/Y') }}).
                                </p>

                                <form method="POST" action="{{ route('mfa.disable') }}">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-danger btn-sm">
                                        <i class="bi bi-shield-slash me-1"></i>Tắt 2FA
                                    </button>
                                </form>
                            @else
                                <p class="small text-muted mb-2">
                                    Tài khoản của bạn chưa bật xác thực 2 yếu tố.
                                </p>

                                <a href="{{ route('mfa.setup') }}" class="btn btn-outline-primary btn-sm">
                                    <i class="bi bi-shield-plus me-1"></i>Thiết lập 2FA
                                </a>
                            @endif

                            <hr class="my-3">

                            <h3 class="h6 fw-semibold mb-2">
                                <i class="bi bi-clock-history me-1"></i>Thông tin đăng nhập
                            </h3>

                            <dl class="row small mb-0">
                                <dt class="col-6 text-muted fw-normal">Đổi mật khẩu lần cuối</dt>
                                <dd class="col-6 text-end">
                                    {{ $user->password_changed_at?->format('d/m/Y H:i') ?? '—' }}
                                </dd>

                                <dt class="col-6 text-muted fw-normal">Đăng nhập gần nhất</dt>
                                <dd class="col-6 text-end">{{ $user->last_login_at?->format('d/m/Y H:i') ?? '—' }}</dd>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const block = document.querySelector('[data-avatar-crop]');

            if (! block) {
                return;
            }

            const input = block.querySelector('[data-avatar-input]');
            const pick = block.querySelector('[data-avatar-pick]');
            const remove = block.querySelector('[data-avatar-remove]');
            const previewImg = block.querySelector('[data-avatar-preview]');
            const wrapper = block.querySelector('[data-avatar-preview-wrapper]');
            const initials = block.querySelector('[data-avatar-initials]');
            const status = block.querySelector('[data-avatar-status]');

            pick?.addEventListener('click', () => input?.click());

            const setStatus = (text, tone = 'info') => {
                if (! status) {
                    return;
                }

                status.textContent = text;
                status.className = 'form-text mt-2 mb-0 text-' + (tone === 'danger' ? 'danger' : (tone === 'success' ? 'success' : 'muted'));
            };

            /**
             * Gửi ảnh đã cắt (base64) lên server.
             */
            const upload = async (base64) => {
                const body = new FormData();
                body.append('image_base64', base64);

                setStatus('Đang tải ảnh lên…', 'info');

                try {
                    const response = await window.axios.post('{{ route('account.avatar.store') }}', body, {
                        headers: { 'Content-Type': 'multipart/form-data' },
                    });

                    setStatus(response.data.message ?? 'Đã cập nhật ảnh đại diện.', 'success');

                    // Nạp lại trang để header + danh sách cập nhật avatar.
                    window.setTimeout(() => window.location.reload(), 600);
                } catch (error) {
                    const message = error?.response?.data?.message ?? 'Không tải được ảnh lên.';
                    setStatus(message, 'danger');
                }
            };

            /**
             * Xoá ảnh đại diện.
             */
            const destroy = async () => {
                setStatus('Đang xoá ảnh…', 'info');

                try {
                    const response = await window.axios.delete('{{ route('account.avatar.destroy') }}');
                    setStatus(response.data.message ?? 'Đã xoá ảnh đại diện.', 'success');

                    window.setTimeout(() => window.location.reload(), 600);
                } catch (error) {
                    const message = error?.response?.data?.message ?? 'Không xoá được ảnh.';
                    setStatus(message, 'danger');
                }
            };

            input?.addEventListener('change', async () => {
                const file = input.files?.[0];

                if (! file) {
                    return;
                }

                if (! file.type.startsWith('image/')) {
                    setStatus('Vui lòng chọn một tệp ảnh.', 'danger');

                    return;
                }

                if (file.size > 2 * 1024 * 1024) {
                    setStatus('Ảnh vượt quá 2 MB.', 'danger');

                    return;
                }

                setStatus('Đang cắt ảnh…', 'info');

                try {
                    const cropped = await window.sapAvatarCrop.cropImageToSquare(file);

                    if (wrapper) {
                        const existing = wrapper.querySelector('img');

                        if (existing) {
                            existing.src = cropped.dataUrl;
                        } else {
                            const img = document.createElement('img');
                            img.src = cropped.dataUrl;
                            img.alt = 'Ảnh đại diện';
                            wrapper.appendChild(img);
                        }

                        initials?.remove();
                    }

                    await upload(cropped.base64);
                } catch (error) {
                    setStatus(error?.message ?? 'Không xử lý được ảnh.', 'danger');
                }
            });

            remove?.addEventListener('click', destroy);
        });
    </script>
@endpush
