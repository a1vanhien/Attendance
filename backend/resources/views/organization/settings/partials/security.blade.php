{{--
    Partial: form bảo mật tổ chức.

    Dùng chung cho:
      - Trang đầy đủ: /organization/security
      - Hub cài đặt:      /organization/settings?tab=security
--}}

<form method="POST" action="{{ route('organization.security.update') }}">
    @csrf
    @method('PUT')
    @include('organization.settings.partials.return-to')

    {{--
        KHÔNG có tuỳ chọn "bắt buộc 2FA" cho tổ chức.

        Mỗi thành viên TỰ QUYẾT ĐỊNH bật ứng dụng xác thực 2 yếu tố trong
        trang cá nhân. Khi đã bật, mỗi lần đăng nhập đều phải nhập mã OTP —
        đây là hành vi đúng của 2FA. Tổ chức KHÔNG ép buộc (vì khi đó thành viên
        không đăng nhập được sẽ bị chặn khỏi hệ thống).
    --}}

    {{-- ============ CHỐNG GIAN LẬN — giới hạn thiết bị đăng nhập ============ --}}
    <div class="sap-card mb-4">
        <div class="sap-card-header">
            <h2 class="sap-card-title">
                <i class="bi bi-shield-exclamation me-1"></i>Chống gian lận — thiết bị đăng nhập
            </h2>
        </div>
        <div class="sap-card-body">
            <form method="POST" action="{{ route('organization.settings.anti-fraud-policy') }}">
                @csrf
                @method('PUT')
                @include('organization.settings.partials.return-to')

                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch"
                           id="single_device_login" name="single_device_login" value="1"
                           @checked(old('single_device_login', $singleDeviceLogin ?? false))>
                    <label class="form-check-label" for="single_device_login">
                        <span class="d-block fw-medium">Chỉ cho đăng nhập trên một thiết bị</span>
                        <span class="d-block small text-muted">
                            Khi bật, tài khoản đăng nhập ở thiết bị thứ hai sẽ bị từ chối và
                            phiên ở thiết bị cũ bị kết thúc. Áp dụng cho <strong>tất cả tài khoản</strong>
                            của tổ chức — bao gồm giảng viên và quản trị viên — nhằm tránh
                            việc đưa điện thoại cho người khác chấm điểm danh hộ.
                        </span>
                    </label>
                </div>

                <div class="mb-3" style="max-width: 280px;">
                    <label for="max_login_devices" class="form-label small fw-medium">
                        Số thiết bị đăng nhập đồng thời
                    </label>
                    <input type="number" name="max_login_devices" id="max_login_devices"
                           min="0" max="20"
                           value="{{ old('max_login_devices', $maxLoginDevices ?? 0) }}"
                           class="form-control form-control-sm @error('max_login_devices') is-invalid @enderror">
                    <div class="form-text">
                        1 = chỉ một thiết bị · 0 = không giới hạn. Chỉ áp dụng khi bật
                        chính sách ở trên.
                    </div>
                    @error('max_login_devices')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <button type="submit" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-check-lg me-1"></i>Lưu chính sách chống gian lận
                </button>
            </form>

            {{-- Danh sách thiết bị đang hoạt động của tài khoản quản trị --}}
            @if (! empty($activeDevices) && $activeDevices->isNotEmpty())
                <hr class="my-3">

                <h3 class="small fw-semibold mb-2">Thiết bị của bạn đang đăng nhập</h3>

                <ul class="list-group list-group-flush small">
                    @foreach ($activeDevices as $device)
                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center gap-2">
                            <span>
                                <i class="bi bi-phone me-1"></i>{{ $device->device_name ?? 'Thiết bị' }}
                                <span class="text-muted">· {{ $device->platform ?? '—' }}</span>
                                @if ($device->ip_address)
                                    <span class="text-muted">· {{ $device->ip_address }}</span>
                                @endif
                            </span>
                            <span class="text-muted text-nowrap">
                                {{ $device->last_used_at?->diffForHumans() ?? '—' }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-md-4">
            <label for="max_login_sessions" class="form-label small fw-medium">Số phiên đồng thời</label>
            <input type="number" name="max_login_sessions" id="max_login_sessions" min="0" max="100"
                   value="{{ old('max_login_sessions', $organization->max_login_sessions) }}"
                   class="form-control form-control-sm @error('max_login_sessions') is-invalid @enderror">
            <div class="form-text">0 = không giới hạn.</div>
            @error('max_login_sessions')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12 col-md-4">
            <label for="max_failed_logins" class="form-label small fw-medium">Số lần sai tối đa</label>
            <input type="number" name="max_failed_logins" id="max_failed_logins" min="0" max="20"
                   value="{{ old('max_failed_logins', $organization->max_failed_logins) }}"
                   class="form-control form-control-sm @error('max_failed_logins') is-invalid @enderror">
            <div class="form-text">0 = không khoá tài khoản.</div>
            @error('max_failed_logins')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12 col-md-4">
            <label for="lockout_minutes" class="form-label small fw-medium">Thời gian khoá (phút)</label>
            <input type="number" name="lockout_minutes" id="lockout_minutes" min="1" max="1440"
                   value="{{ old('lockout_minutes', $organization->lockout_minutes) }}"
                   class="form-control form-control-sm @error('lockout_minutes') is-invalid @enderror">
            <div class="form-text">Tối đa 1440 phút (1 ngày).</div>
            @error('lockout_minutes')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </div>

    <div class="d-flex gap-2 mt-4">
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check-lg me-1"></i>Lưu cấu hình
        </button>
    </div>
</form>
