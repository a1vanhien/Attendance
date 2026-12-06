{{--
    Các trường form khóa học giảng dạy — dùng chung cho:
      - Trang form riêng (`organization.teaching-courses.form`)
--}}
<div class="row g-3">
    <div class="col-12 col-md-4">
        <label for="mf_tc_code" class="form-label small fw-medium">Mã khóa học</label>
        <input type="text" name="code" id="mf_tc_code" value="{{ old('code', $course?->code) }}"
               class="form-control form-control-sm @error('code') is-invalid @enderror">
        @error('code')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
        <small class="text-muted">Bỏ trống để hệ thống tự sinh mã.</small>
    </div>

    <div class="col-12 col-md-8">
        <label for="mf_tc_name" class="form-label small fw-medium">
            Tên khóa học <span class="text-danger">*</span>
        </label>
        <input type="text" name="name" id="mf_tc_name" value="{{ old('name', $course?->name) }}"
               class="form-control form-control-sm @error('name') is-invalid @enderror" required>
        @error('name')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    {{-- Khoảng ngày: thay cho "Học kỳ" + "Năm học" (chuỗi tự do, không lọc được). --}}
    <div class="col-12 col-md-4">
        <label for="mf_tc_start_date" class="form-label small fw-medium">Ngày bắt đầu</label>
        <input type="date" name="start_date" id="mf_tc_start_date"
               value="{{ old('start_date', $course?->start_date?->format('Y-m-d')) }}"
               class="form-control form-control-sm @error('start_date') is-invalid @enderror">
        @error('start_date')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
        <small class="text-muted">Ngày bắt đầu khóa học.</small>
    </div>

    <div class="col-12 col-md-4">
        <label for="mf_tc_end_date" class="form-label small fw-medium">Ngày kết thúc</label>
        <input type="date" name="end_date" id="mf_tc_end_date"
               value="{{ old('end_date', $course?->end_date?->format('Y-m-d')) }}"
               class="form-control form-control-sm @error('end_date') is-invalid @enderror">
        @error('end_date')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
        <small class="text-muted">Bỏ trống nếu chưa xác định.</small>
    </div>

    <div class="col-12 col-md-4">
        <label for="mf_tc_status" class="form-label small fw-medium">Trạng thái</label>
        <select name="status" id="mf_tc_status" class="form-select form-select-sm @error('status') is-invalid @enderror">
            @foreach ($statuses as $status)
                <option value="{{ $status }}" @selected(old('status', $course?->status ?? 'active') === $status)>
                    {{ \App\Models\TeachingCourse::statusLabel($status) }}
                </option>
            @endforeach
        </select>
        @error('status')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
</div>
