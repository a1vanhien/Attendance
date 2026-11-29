{{--
    Partial: form thương hiệu (màu sắc & mẫu thông báo).

    Dùng chung cho:
      - Trang đầy đủ: /organization/branding
      - Hub cài đặt:      /organization/settings?tab=branding
--}}

<form method="POST" action="{{ route('organization.branding.update') }}">
    @csrf
    @method('PUT')
    @include('organization.settings.partials.return-to')

    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6">
            <label for="primary_color" class="form-label small fw-medium">Màu chủ đạo</label>
            <input type="color" name="primary_color" id="primary_color"
                   value="{{ old('primary_color', $profile->primary_color ?? '#1e3a8a') }}"
                   class="form-control form-control-color">
            @error('primary_color')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12 col-md-6">
            <label for="secondary_color" class="form-label small fw-medium">Màu phụ</label>
            <input type="color" name="secondary_color" id="secondary_color"
                   value="{{ old('secondary_color', $profile->secondary_color ?? '#2563eb') }}"
                   class="form-control form-control-color">
            @error('secondary_color')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </div>

    <div class="mb-3">
        <label for="notification_prefix" class="form-label small fw-medium">Tiền tố thông báo</label>
        <input type="text" name="notification_prefix" id="notification_prefix"
               value="{{ old('notification_prefix', $profile->settings_json['notification_prefix'] ?? '') }}"
               class="form-control @error('notification_prefix') is-invalid @enderror"
               placeholder="VD: [Trường ĐH Alpha]">
        <div class="form-text">Được thêm vào đầu mọi thông báo gửi tới thành viên.</div>
    </div>

    <div class="mb-3">
        <label for="notification_suffix" class="form-label small fw-medium">Hậu tố thông báo</label>
        <input type="text" name="notification_suffix" id="notification_suffix"
               value="{{ old('notification_suffix', $profile->settings_json['notification_suffix'] ?? '') }}"
               class="form-control @error('notification_suffix') is-invalid @enderror"
               placeholder="VD: Vui lòng liên hệ phòng quản lý.">
    </div>

    <button type="submit" class="btn btn-primary">
        <i class="bi bi-check-lg me-1"></i>Lưu thương hiệu
    </button>
</form>
