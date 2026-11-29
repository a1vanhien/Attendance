{{--
    Modal thêm tài khoản QUẢN TRỊ VIÊN (tab "Tài khoản quản trị").

    Tạo User-only — không tạo hồ sơ thành viên (không cần mã / ngày sinh).

    Vai trò CỐ ĐỊNH là "Quản trị viên" (`org-admin`) — CHỦ TỔ CHỨC là người
    duy nhất được cấp tài khoản này.
--}}

<div class="modal fade" id="account-form-modal" tabindex="-1" aria-hidden="true"
     aria-labelledby="account-form-modal-label">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('organization.members.accounts.store') }}">
                @csrf

                <div class="modal-header">
                    <h5 class="modal-title" id="account-form-modal-label">Thêm tài khoản Quản trị viên</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="af_name" class="form-label small fw-medium">
                                Họ và tên <span class="text-danger">*</span>
                            </label>
                            <input type="text" name="name" id="af_name" value="{{ old('name') }}"
                                   class="form-control form-control-sm @error('name') is-invalid @enderror" required>
                            @error('name')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-12">
                            <label for="af_email" class="form-label small fw-medium">
                                Email <span class="text-danger">*</span>
                            </label>
                            <input type="email" name="email" id="af_email" value="{{ old('email') }}"
                                   class="form-control form-control-sm @error('email') is-invalid @enderror" required>
                            @error('email')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <small class="text-muted">Dùng làm tài khoản đăng nhập — phải là duy nhất trên toàn hệ thống.</small>
                        </div>

                        <div class="col-12">
                            <label for="af_role" class="form-label small fw-medium">Vai trò</label>
                            <input type="text" id="af_role" value="Quản trị viên" readonly disabled
                                   class="form-control form-control-sm bg-body-secondary">
                            {{-- Vai trò CỐ ĐỊNH — server không tin giá trị gửi lên từ client. --}}
                            <input type="hidden" name="role" value="org-admin">
                            <small class="text-muted">
                                Quản trị viên quản lý toàn trường (giảng viên, sinh viên, các khoa)
                                nhưng không quản lý được tài khoản quản trị.
                            </small>
                        </div>

                        <div class="col-12">
                            <label for="af_password" class="form-label small fw-medium">Mật khẩu</label>
                            <input type="password" name="password" id="af_password"
                                   class="form-control form-control-sm @error('password') is-invalid @enderror"
                                   autocomplete="new-password">
                            @error('password')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <small class="text-muted">
                                Bỏ trống để hệ thống tự sinh mật khẩu (hiển thị 1 lần sau khi tạo).
                                Người dùng sẽ được yêu cầu đổi mật khẩu khi đăng nhập lần đầu.
                            </small>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Huỷ</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i>Tạo tài khoản
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
