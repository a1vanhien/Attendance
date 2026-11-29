{{--
    Partial: form hồ sơ tổ chức.

    Dùng chung cho:
      - Trang đầy đủ: /organization/profile
      - Hub cài đặt:      /organization/settings?tab=profile

    Form gửi POST tới route `organization.profile.update` (giữ nguyên như cũ).
--}}

<form method="POST" action="{{ route('organization.profile.update') }}">
    @csrf
    @method('PUT')
    @include('organization.settings.partials.return-to')

    <div class="row g-3">
        <div class="col-12">
            <label for="description" class="form-label small fw-medium">Mô tả</label>
            <textarea name="description" id="description" rows="3"
                      class="form-control @error('description') is-invalid @enderror"
                      placeholder="Giới thiệu ngắn về tổ chức">{{ old('description', $profile->description) }}</textarea>
            @error('description')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12 col-md-6">
            <label for="support_email" class="form-label small fw-medium">Email hỗ trợ</label>
            <input type="email" name="support_email" id="support_email"
                   value="{{ old('support_email', $profile->support_email) }}"
                   class="form-control @error('support_email') is-invalid @enderror">
            @error('support_email')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12 col-md-6">
            <label for="support_phone" class="form-label small fw-medium">Điện thoại hỗ trợ</label>
            <input type="tel" name="support_phone" id="support_phone"
                   value="{{ old('support_phone', $profile->support_phone) }}"
                   class="form-control @error('support_phone') is-invalid @enderror">
            @error('support_phone')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12 col-md-6">
            <label for="website" class="form-label small fw-medium">Website</label>
            <input type="url" name="website" id="website"
                   value="{{ old('website', $profile->website) }}"
                   class="form-control @error('website') is-invalid @enderror"
                   placeholder="https://">
            @error('website')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12 col-md-3">
            <label for="primary_color" class="form-label small fw-medium">Màu chính</label>
            <input type="color" name="primary_color" id="primary_color"
                   value="{{ old('primary_color', $profile->primary_color ?? '#1e3a8a') }}"
                   class="form-control form-control-color @error('primary_color') is-invalid @enderror">
            @error('primary_color')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12 col-md-3">
            <label for="secondary_color" class="form-label small fw-medium">Màu phụ</label>
            <input type="color" name="secondary_color" id="secondary_color"
                   value="{{ old('secondary_color', $profile->secondary_color ?? '#2563eb') }}"
                   class="form-control form-control-color @error('secondary_color') is-invalid @enderror">
            @error('secondary_color')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12">
            <label for="attendance_notice" class="form-label small fw-medium">Thông báo điểm danh</label>
            <textarea name="attendance_notice" id="attendance_notice" rows="2"
                      class="form-control @error('attendance_notice') is-invalid @enderror"
                      placeholder="Hiển thị trên màn hình điểm danh">{{ old('attendance_notice', $profile->attendance_notice) }}</textarea>
            @error('attendance_notice')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </div>

    <div class="d-flex gap-2 mt-4">
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check-lg me-1"></i>Lưu hồ sơ
        </button>
    </div>
</form>
