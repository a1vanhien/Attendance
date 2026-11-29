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

    <div class="mb-4">
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch"
                   id="mfa_required" name="mfa_required" value="1"
                   @checked(old('mfa_required', $organization->mfa_required))>
            <label class="form-check-label" for="mfa_required">
                <span class="d-block fw-medium">Bắt buộc xác thực 2 yếu tố (MFA)</span>
                <span class="d-block small text-muted">
                    Mọi thành viên phải bật ứng dụng xác thực trước khi dùng hệ thống.
                </span>
            </label>
        </div>
    </div>

    <div class="mb-4">
        <label for="ip_whitelist" class="form-label small fw-medium">Whitelist IP</label>
        <textarea name="ip_whitelist" id="ip_whitelist" rows="4"
                  class="form-control font-monospace @error('ip_whitelist') is-invalid @enderror"
                  placeholder="203.0.113.10&#10;198.51.100.0/24">{{ old('ip_whitelist', is_array($organization->ip_whitelist) ? implode("\n", $organization->ip_whitelist) : '') }}</textarea>
        <div class="form-text">
            Mỗi dòng một địa chỉ IP hoặc dải CIDR. Để trống = cho phép mọi IP.
        </div>
        @error('ip_whitelist')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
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
