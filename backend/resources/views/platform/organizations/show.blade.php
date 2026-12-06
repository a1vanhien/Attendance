@extends('layouts.app')

@section('title', $organization->name)

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb small">
            <li class="breadcrumb-item"><a href="{{ route('platform.organizations.index') }}">Tổ chức</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $organization->name }}</li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div class="d-flex align-items-center gap-3">
            <span class="sap-avatar" style="width:52px;height:52px;font-size:1.25rem;">
                {{ strtoupper(mb_substr($organization->name, 0, 1)) }}
            </span>
            <div>
                <h1 class="h4 mb-1 fw-semibold">{{ $organization->name }}</h1>
                <p class="text-muted small mb-0">
                    {{ \App\Models\Organization::typeLabel($organization->type) }}
                    · <code>{{ $organization->slug }}</code>
                    · {{ $organization->contact_email }}
                </p>
            </div>
        </div>

        <div class="btn-group">
            @if ($organization->status === 'pending')
                <form method="POST" action="{{ route('platform.organizations.approve', $organization) }}">
                    @csrf
                    <button class="btn btn-sm btn-success" type="submit">
                        <i class="bi bi-check-lg"></i> Duyệt
                    </button>
                </form>
            @endif

            @if ($organization->status === 'active')
                <form method="POST" action="{{ route('platform.organizations.suspend', $organization) }}">
                    @csrf
                    <button class="btn btn-sm btn-outline-danger" type="submit">
                        <i class="bi bi-lock"></i> Tạm khóa
                    </button>
                </form>
            @else
                <form method="POST" action="{{ route('platform.organizations.reactivate', $organization) }}">
                    @csrf
                    <button class="btn btn-sm btn-outline-success" type="submit">
                        <i class="bi bi-unlock"></i> Kích hoạt lại
                    </button>
                </form>
            @endif
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Thông tin tổ chức</h2>
                </div>
                <div class="sap-card-body">
                    <dl class="row mb-0 small">
                        <dt class="col-5 text-muted fw-normal">Trạng thái</dt>
                        <dd class="col-7">
                            <span class="badge {{ $organization->status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">
                                {{ \App\Models\Organization::statusLabel($organization->status) }}
                            </span>
                        </dd>

                        <dt class="col-5 text-muted fw-normal">Múi giờ</dt>
                        <dd class="col-7">{{ $organization->timezone }}</dd>

                        <dt class="col-5 text-muted fw-normal">Ngôn ngữ</dt>
                        <dd class="col-7">{{ strtoupper($organization->locale ?? 'vi') }}</dd>

                        <dt class="col-5 text-muted fw-normal">Địa chỉ</dt>
                        <dd class="col-7">{{ $organization->address ?: '—' }}</dd>

                        <dt class="col-5 text-muted fw-normal">Mã số thuế</dt>
                        <dd class="col-7">{{ $organization->tax_code ?: '—' }}</dd>

                        <dt class="col-5 text-muted fw-normal">Ngày duyệt</dt>
                        <dd class="col-7">{{ $organization->approved_at?->format('d/m/Y H:i') ?: '—' }}</dd>

                        <dt class="col-5 text-muted fw-normal">Ngày tạo</dt>
                        <dd class="col-7">{{ $organization->created_at?->format('d/m/Y H:i') }}</dd>
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Thuê bao &amp; hạn mức</h2>
                </div>
                <div class="sap-card-body">
                    @php $subscription = $organization->activeSubscription(); @endphp

                    @if ($subscription)
                        <dl class="row mb-0 small">
                            <dt class="col-6 text-muted fw-normal">Gói</dt>
                            <dd class="col-6 fw-medium">{{ $subscription->plan?->name ?? '—' }}</dd>

                            <dt class="col-6 text-muted fw-normal">Bắt đầu</dt>
                            <dd class="col-6">{{ $subscription->starts_at?->format('d/m/Y') }}</dd>

                            <dt class="col-6 text-muted fw-normal">Kết thúc</dt>
                            <dd class="col-6">{{ $subscription->ends_at?->format('d/m/Y') }}</dd>

                            <dt class="col-6 text-muted fw-normal">Còn lại</dt>
                            <dd class="col-6">
                                @php
                                    $days = $subscription->ends_at
                                        ? (int) now()->startOfDay()->diffInDays($subscription->ends_at->startOfDay(), false)
                                        : null;
                                @endphp
                                @if ($days === null)
                                    —
                                @elseif ($days < 0)
                                    <span class="text-danger">Đã hết hạn {{ abs($days) }} ngày</span>
                                @else
                                    <span class="{{ $days <= 14 ? 'text-warning' : '' }}">{{ $days }} ngày</span>
                                @endif
                            </dd>

                            <dt class="col-6 text-muted fw-normal">Tối đa thành viên</dt>
                            <dd class="col-6">{{ $subscription->plan?->max_members ?? 'Không giới hạn' }}</dd>
                        </dl>
                    @else
                        <p class="text-muted small mb-0">Tổ chức chưa có thuê bao đang hoạt động.</p>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Tài khoản quản trị</h2>
                    <span class="badge text-bg-light border">{{ $accounts->count() }} tài khoản</span>
                </div>

                @if ($accounts->isEmpty())
                    <div class="sap-card-body text-muted small">
                        Tổ chức này chưa có tài khoản quản trị nào (chủ tổ chức, quản trị viên).
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Họ tên</th>
                                    <th>Email</th>
                                    <th>Vai trò</th>
                                    <th>Trạng thái</th>
                                    <th class="text-end">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($accounts as $account)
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
                                        <td class="text-end">
                                            <x-action-menu id="platform-account-{{ $account->id }}">
                                                <button class="dropdown-item" type="button" data-bs-toggle="modal"
                                                        data-bs-target="#platform-reset-link-{{ $account->id }}">
                                                    <i class="bi bi-envelope-arrow-up me-2"></i>Gửi link đặt lại mật khẩu
                                                </button>

                                                <button class="dropdown-item" type="button" data-bs-toggle="modal"
                                                        data-bs-target="#platform-reset-pass-{{ $account->id }}">
                                                    <i class="bi bi-key me-2"></i>Đặt lại mật khẩu
                                                </button>

                                                {{-- RESET 2FA — super admin có thể reset cho mọi tài khoản. --}}
                                                @if ($account->mfa_enabled_at)
                                                    <form method="POST"
                                                          action="{{ route('mfa.reset', $account) }}"
                                                          onsubmit="return confirm('Reset xác thực 2 yếu tố cho \'{{ $account->email }}\'?\n\nTài khoản sẽ phải thiết lập lại ứng dụng xác thực ở lần đăng nhập kế tiếp.');">
                                                        @csrf
                                                        <button class="dropdown-item" type="submit">
                                                            <i class="bi bi-shield-exclamation me-2"></i>Reset xác thực 2 yếu tố
                                                        </button>
                                                    </form>
                                                @endif
                                            </x-action-menu>
                                        </td>
                                    </tr>

                                    {{-- Gửi link đặt lại mật khẩu --}}
                                    <div class="modal fade" id="platform-reset-link-{{ $account->id }}" tabindex="-1"
                                         aria-hidden="true" aria-labelledby="platform-reset-link-{{ $account->id }}-label">
                                        <div class="modal-dialog">
                                            <div class="modal-content">
                                                <form method="POST" action="{{ route('platform.organizations.accounts.reset-link', [$organization, $account]) }}">
                                                    @csrf

                                                    <div class="modal-header">
                                                        <h5 class="modal-title" id="platform-reset-link-{{ $account->id }}-label">
                                                            Gửi link đặt lại mật khẩu
                                                        </h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"
                                                                aria-label="Đóng"></button>
                                                    </div>

                                                    <div class="modal-body">
                                                        <p class="small mb-2">
                                                            Gửi link đặt lại mật khẩu tới
                                                            <strong>{{ $account->email }}</strong> —
                                                            {{ $account->name }} ({{ $organization->name }}).
                                                        </p>
                                                        <p class="small text-muted mb-0">
                                                            Link có hiệu lực
                                                            {{ config('auth.passwords.users.expire', 60) }} phút,
                                                            chỉ dùng được một lần.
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
                                    <div class="modal fade" id="platform-reset-pass-{{ $account->id }}" tabindex="-1"
                                         aria-hidden="true" aria-labelledby="platform-reset-pass-{{ $account->id }}-label">
                                        <div class="modal-dialog">
                                            <div class="modal-content">
                                                <form method="POST" action="{{ route('platform.organizations.accounts.reset-password', [$organization, $account]) }}">
                                                    @csrf

                                                    <div class="modal-header">
                                                        <h5 class="modal-title" id="platform-reset-pass-{{ $account->id }}-label">
                                                            Đặt lại mật khẩu cho {{ $account->name }}
                                                        </h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"
                                                                aria-label="Đóng"></button>
                                                    </div>

                                                    <div class="modal-body">
                                                        <div class="mb-3">
                                                            <label class="form-label small fw-medium">Mật khẩu mới</label>
                                                            <input type="password" name="password" required minlength="8"
                                                                   class="form-control @error('password') is-invalid @enderror"
                                                                   autocomplete="new-password">
                                                            @error('password')
                                                                <div class="invalid-feedback">{{ $message }}</div>
                                                            @enderror
                                                        </div>

                                                        <div class="mb-0">
                                                            <label class="form-label small fw-medium">Xác nhận mật khẩu</label>
                                                            <input type="password" name="password_confirmation" required
                                                                   minlength="8" class="form-control" autocomplete="new-password">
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
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-12">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Thành viên</h2>
                    <span class="badge text-bg-light border">{{ $organization->members()->count() }} người</span>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Mã</th>
                                <th>Họ tên</th>
                                <th>Email</th>
                                <th>Loại</th>
                                <th>Trạng thái</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($organization->members()->with('user')->limit(25)->get() as $member)
                                <tr>
                                    <td class="fw-medium">{{ $member->member_code }}</td>
                                    <td>{{ $member->full_name }}</td>
                                    <td class="text-muted small">{{ $member->user?->email }}</td>
                                    <td class="small">{{ $member->role?->name ?? '—' }}</td>
                                    <td>
                                        <span class="badge {{ $member->status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">
                                            {{ ucfirst($member->status) }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">Chưa có thành viên.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
