{{--
    Partial: form logo tổ chức (upload / xoá).

    Dùng chung cho:
      - Trang đầy đủ: /organization/branding
      - Hub cài đặt:      /organization/settings?tab=branding
--}}

@if ($profile->logo_path)
    <div class="text-center mb-3">
        <img src="{{ route('organization.branding.logo') }}" alt="Logo tổ chức"
             class="img-fluid rounded border" style="max-height: 140px;">
    </div>

    <form method="POST" action="{{ route('organization.branding.logo.destroy') }}"
          onsubmit="return confirm('Xoá logo của tổ chức?');">
        @csrf
        @method('DELETE')
        @include('organization.settings.partials.return-to')
        <button type="submit" class="btn btn-outline-danger btn-sm w-100">
            <i class="bi bi-trash me-1"></i>Xoá logo
        </button>
    </form>
@else
    <p class="small text-muted">Chưa có logo. Ảnh được lưu trên disk riêng tư của hệ thống.</p>
@endif

<hr>

<form method="POST" action="{{ route('organization.branding.logo.store') }}"
      enctype="multipart/form-data">
    @csrf
    @include('organization.settings.partials.return-to')
    <div class="mb-2">
        <label for="logo" class="form-label small fw-medium">Tải logo mới</label>
        <input type="file" name="logo" id="logo" accept="image/*"
               class="form-control form-control-sm @error('logo') is-invalid @enderror" required>
        @error('logo')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
        <div class="form-text">JPG / PNG / SVG / WebP, tối đa 2 MB.</div>
    </div>

    <button type="submit" class="btn btn-outline-primary btn-sm w-100">
        <i class="bi bi-upload me-1"></i>Tải lên
    </button>
</form>
