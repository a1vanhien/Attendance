{{--
    Bảng tài khoản QUẢN TRỊ VIÊN của tổ chức.

    Chỉ gồm tài khoản mang vai trò `org-admin` — những tài khoản do CHỦ TỔ CHỨC
    cấp. Chủ tổ chức có thể thêm / sửa / xoá; Quản trị viên thì không.

    Gồm 2 modal cho mỗi tài khoản: gửi link đặt lại mật khẩu & đặt lại mật khẩu trực tiếp.
--}}
<div class="sap-card">
    <div class="sap-card-header">
        <h2 class="sap-card-title mb-0">Tài khoản Quản trị viên</h2>
        <span class="badge text-bg-light border">{{ $adminAccounts->count() }} tài khoản</span>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Họ tên</th>
                    <th>Email</th>
                    <th>Vai trò</th>
                    <th>Trạng thái</th>
                    <th>2 yếu tố</th>
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($adminAccounts as $account)
                    <tr>
                        <td class="fw-medium">{{ $account->name }}</td>
                        <td class="small text-muted">{{ $account->email }}</td>
                        <td>
                            @forelse ($account->roles as $role)
                                <span class="badge text-bg-light border me-1">{{ $role->name }}</span>
                            @empty
                                <span class="text-muted small">—</span>
                            @endforelse
                        </td>
                        <td>
                            @if ($account->must_change_password)
                                <span class="badge text-bg-warning">Cần đổi mật khẩu</span>
                            @else
                                <span class="badge text-bg-success">Bình thường</span>
                            @endif
                        </td>
                        <td>
                            @if ($account->mfa_enabled_at)
                                <span class="badge text-bg-success" title="Đã bật xác thực 2 yếu tố">
                                    <i class="bi bi-shield-check me-1"></i>Đã bật
                                </span>
                            @elseif ($account->mfa_reset_at)
                                <span class="badge text-bg-warning" title="Quản trị đã reset — tài khoản phải thiết lập lại">
                                    <i class="bi bi-shield-exclamation me-1"></i>Cần thiết lập lại
                                </span>
                            @else
                                <span class="badge text-bg-light border">Chưa bật</span>
                            @endif
                        </td>
                        <td class="text-end">
                            {{-- Menu thao tác 3 chấm — portal ra `body` để không bị khung bảng cắt. --}}
                            <div class="dropdown">
                                <button class="btn btn-sm btn-outline-secondary"
                                        type="button"
                                        data-sap-menu-toggle="account-{{ $account->id }}"
                                        aria-expanded="false" title="Thao tác">
                                    <i class="bi bi-three-dots-vertical"></i>
                                </button>

                                <div class="dropdown-menu dropdown-menu-end"
                                     data-sap-menu data-sap-menu-for="account-{{ $account->id }}">
                                    @if ($canManageAccounts)
                                        <button class="dropdown-item" type="button" data-bs-toggle="modal"
                                                data-bs-target="#account-edit-{{ $account->id }}">
                                            <i class="bi bi-pencil me-2"></i>
                                            Sửa tài khoản
                                        </button>
                                    @endif

                                    @if ($canResetAccountPassword)
                                        <button class="dropdown-item" type="button" data-bs-toggle="modal"
                                                data-bs-target="#reset-link-{{ $account->id }}">
                                            <i class="bi bi-envelope-arrow-up me-2"></i>
                                            Gửi link đặt lại mật khẩu
                                        </button>

                                        <button class="dropdown-item" type="button" data-bs-toggle="modal"
                                                data-bs-target="#reset-pass-{{ $account->id }}">
                                            <i class="bi bi-key me-2"></i>
                                            Đặt lại mật khẩu
                                        </button>
                                    @endif

                                    @if ($canResetMfa && $account->mfa_enabled_at)
                                        <form method="POST"
                                              action="{{ route('mfa.reset', $account) }}"
                                              onsubmit="return confirm('Reset xác thực 2 yếu tố cho \'{{ $account->name }}\'?\n\nTài khoản sẽ phải thiết lập lại ứng dụng xác thực ở lần đăng nhập kế tiếp.');">
                                            @csrf
                                            <button class="dropdown-item" type="submit">
                                                <i class="bi bi-shield-exclamation me-2"></i>
                                                Reset xác thực 2 yếu tố
                                            </button>
                                        </form>
                                    @endif

                                    @if ($canManageAccounts)
                                        <hr class="dropdown-divider">

                                        <form method="POST"
                                              action="{{ route('organization.members.accounts.destroy', $account) }}"
                                              onsubmit="return confirm('Xoá tài khoản \'{{ $account->name }}\'? Tài khoản sẽ không thể đăng nhập nữa.');">
                                            @csrf
                                            @method('DELETE')
                                            <button class="dropdown-item text-danger" type="submit">
                                                <i class="bi bi-trash me-2"></i>
                                                Xoá tài khoản
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </td>
                    </tr>

                    {{-- Sửa tài khoản Quản trị viên (chỉ chủ tổ chức) --}}
                    @if ($canManageAccounts)
                        <div class="modal fade" id="account-edit-{{ $account->id }}" tabindex="-1" aria-hidden="true"
                             aria-labelledby="account-edit-{{ $account->id }}-label">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <form method="POST" action="{{ route('organization.members.accounts.update', $account) }}">
                                        @csrf
                                        @method('PUT')

                                        <div class="modal-header">
                                            <h5 class="modal-title" id="account-edit-{{ $account->id }}-label">
                                                Sửa tài khoản — {{ $account->name }}
                                            </h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"
                                                    aria-label="Đóng"></button>
                                        </div>

                                        <div class="modal-body">
                                            <div class="mb-3">
                                                <label for="ae-name-{{ $account->id }}" class="form-label small fw-medium">
                                                    Họ và tên <span class="text-danger">*</span>
                                                </label>
                                                <input type="text" name="name" id="ae-name-{{ $account->id }}"
                                                       value="{{ old('name', $account->name) }}"
                                                       class="form-control form-control-sm @error('name') is-invalid @enderror" required>
                                                @error('name')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>

                                            <div class="mb-3">
                                                <label for="ae-email-{{ $account->id }}" class="form-label small fw-medium">
                                                    Email <span class="text-danger">*</span>
                                                </label>
                                                <input type="email" name="email" id="ae-email-{{ $account->id }}"
                                                       value="{{ old('email', $account->email) }}"
                                                       class="form-control form-control-sm @error('email') is-invalid @enderror" required>
                                                @error('email')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                                <small class="text-muted">Dùng làm tài khoản đăng nhập — phải là duy nhất trên toàn hệ thống.</small>
                                            </div>

                                            <div class="mb-0">
                                                <label for="ae-password-{{ $account->id }}" class="form-label small fw-medium">
                                                    Mật khẩu mới
                                                </label>
                                                <input type="password" name="password" id="ae-password-{{ $account->id }}"
                                                       class="form-control form-control-sm @error('password') is-invalid @enderror"
                                                       autocomplete="new-password">
                                                @error('password')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                                <small class="text-muted">
                                                    Bỏ trống nếu không muốn đổi mật khẩu. Nếu đổi, người dùng sẽ phải đặt mật khẩu mới
                                                    khi đăng nhập lần tới.
                                                </small>
                                            </div>
                                        </div>

                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Huỷ</button>
                                            <button type="submit" class="btn btn-primary">
                                                <i class="bi bi-check-lg me-1"></i>Lưu thay đổi
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endif

                    {{-- Gửi link đặt lại mật khẩu --}}
                    <div class="modal fade" id="reset-link-{{ $account->id }}" tabindex="-1" aria-hidden="true"
                         aria-labelledby="reset-link-{{ $account->id }}-label">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <form method="POST" action="{{ route('organization.members.reset-link', $account) }}">
                                    @csrf

                                    <div class="modal-header">
                                        <h5 class="modal-title" id="reset-link-{{ $account->id }}-label">
                                            Gửi link đặt lại mật khẩu
                                        </h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"
                                                aria-label="Đóng"></button>
                                    </div>

                                    <div class="modal-body">
                                        <p class="small mb-2">
                                            Gửi link đặt lại mật khẩu tới <strong>{{ $account->email }}</strong>.
                                            Người dùng tự đặt mật khẩu mới qua link này.
                                        </p>
                                        <p class="small text-muted mb-0">
                                            Link có hiệu lực
                                            {{ config('auth.passwords.users.expire', 60) }} phút và chỉ dùng được một lần.
                                        </p>
                                    </div>

                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Huỷ</button>
                                        <button type="submit" class="btn btn-primary">
                                            <i class="bi bi-send me-1"></i>Gửi link
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    {{-- Đặt lại mật khẩu trực tiếp --}}
                    <div class="modal fade" id="reset-pass-{{ $account->id }}" tabindex="-1" aria-hidden="true"
                         aria-labelledby="reset-pass-{{ $account->id }}-label">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <form method="POST" action="{{ route('organization.members.reset-password-direct', $account) }}">
                                    @csrf

                                    <div class="modal-header">
                                        <h5 class="modal-title" id="reset-pass-{{ $account->id }}-label">
                                            Đặt lại mật khẩu cho {{ $account->name }}
                                        </h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"
                                                aria-label="Đóng"></button>
                                    </div>

                                    <div class="modal-body">
                                        <div class="mb-3">
                                            <label for="rp-pass-{{ $account->id }}" class="form-label small fw-medium">Mật khẩu mới</label>
                                            <input type="password" name="password" id="rp-pass-{{ $account->id }}" required minlength="8"
                                                   class="form-control @error('password') is-invalid @enderror"
                                                   autocomplete="new-password">
                                            @error('password')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="mb-0">
                                            <label for="rp-pass-confirm-{{ $account->id }}" class="form-label small fw-medium">Xác nhận mật khẩu</label>
                                            <input type="password" name="password_confirmation" id="rp-pass-confirm-{{ $account->id }}" required minlength="8"
                                                   class="form-control" autocomplete="new-password">
                                        </div>

                                        <p class="small text-muted mt-3 mb-0">
                                            Người dùng sẽ bị yêu cầu đổi mật khẩu khi đăng nhập lần tới.
                                        </p>
                                    </div>

                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Huỷ</button>
                                        <button type="submit" class="btn btn-warning">
                                            <i class="bi bi-key me-1"></i>Đặt lại mật khẩu
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                @empty
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">
                            Tổ chức chưa có tài khoản Quản trị viên nào.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
