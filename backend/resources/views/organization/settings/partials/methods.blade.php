{{--
    Partial: form cấu hình phương thức điểm danh.

    Dùng chung cho:
      - Trang đầy đủ: /organization/attendance-methods
      - Hub cài đặt:      /organization/settings?tab=methods
--}}

<form method="POST" action="{{ route('organization.methods.update') }}">
    @csrf
    @method('PUT')
    @include('organization.settings.partials.return-to')

    @foreach ($methods as $method)
        <div class="d-flex justify-content-between align-items-start gap-3 py-3 border-bottom">
            <div class="form-check">
                <input class="form-check-input" type="checkbox"
                       name="enabled[]" value="{{ $method['method'] }}"
                       id="enabled_{{ $method['method'] }}"
                       @checked(in_array($method['method'], old('enabled', collect($methods)->where('is_enabled', true)->pluck('method')->all()), true))>
                <label class="form-check-label" for="enabled_{{ $method['method'] }}">
                    <span class="fw-medium">{{ $method['label'] }}</span>
                    <small class="text-muted d-block">{{ $method['description'] }}</small>
                </label>
            </div>

            <div class="form-check form-check-inline mt-1">
                <input class="form-check-input" type="radio" name="default"
                       id="default_{{ $method['method'] }}" value="{{ $method['method'] }}"
                       @checked(old('default', collect($methods)->firstWhere('is_default', true)['method'] ?? null) === $method['method'])>
                <label class="form-check-label small text-muted" for="default_{{ $method['method'] }}">
                    Mặc định
                </label>
            </div>
        </div>
    @endforeach

    {{-- ================= Cấu hình nhận diện lại khuôn mặt ================= --}}
    <div class="py-3 border-bottom">
        <label class="form-label fw-medium mb-1" for="face_max_retries">
            Số lần tự động nhận diện lại khuôn mặt
        </label>
        <input class="form-control form-control-sm" style="max-width: 160px"
               type="number" name="face_max_retries" id="face_max_retries"
               min="0" max="{{ $faceMaxRetriesLimit }}"
               value="{{ old('face_max_retries', $faceMaxRetries) }}">
        <small class="text-muted d-block mt-1">
            Khi nhận diện khuôn mặt thất bại (không khớp hoặc liveness không đạt),
            hệ thống tự chụp lại và nhận diện lại tối đa số lần này — người dùng
            không cần bấm nút. Đặt <strong>0</strong> để tắt tự động thử lại.
        </small>
    </div>

    {{-- ================= Ngưỡng gửi yêu cầu xác nhận thủ công ================= --}}
    <div class="py-3 border-bottom">
        <label class="form-label fw-medium mb-1" for="face_review_threshold">
            Số lần khuôn mặt không khớp trước khi hỏi gửi yêu cầu
        </label>
        <input class="form-control form-control-sm" style="max-width: 160px"
               type="number" name="face_review_threshold" id="face_review_threshold"
               min="0" max="{{ $faceReviewThresholdLimit }}"
               value="{{ old('face_review_threshold', $faceReviewThreshold) }}">
        <small class="text-muted d-block mt-1">
            Khi khuôn mặt không khớp đủ số lần này, hệ thống sẽ hỏi thành viên
            có muốn gửi ảnh cho giảng viên xác nhận thủ công không. Giảng viên
            sẽ thấy yêu cầu này nhấp nháy trên trang phiên điểm danh và
            <strong>phải xử lý hết</strong> trước khi đóng được phiên.
            Đặt <strong>0</strong> để tắt (không bao giờ hỏi).
        </small>
    </div>

    <div class="d-flex gap-2 mt-4">
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check-lg me-1"></i>Lưu cấu hình
        </button>
    </div>
</form>
