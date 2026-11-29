{{--
    Các trường form khóa học giảng dạy — dùng chung cho:
      - Trang form riêng (`organization.teaching-courses.form`)
      - Modal sửa/thêm trong danh sách (`organization.teaching-courses.partials.form-modal`)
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

    <div class="col-12 col-md-4">
        <label for="mf_tc_term" class="form-label small fw-medium">Học kỳ</label>
        <input type="text" name="term" id="mf_tc_term" value="{{ old('term', $course?->term) }}"
               class="form-control form-control-sm @error('term') is-invalid @enderror"
               placeholder="VD: Học kỳ 1">
        @error('term')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12 col-md-4">
        <label for="mf_tc_year" class="form-label small fw-medium">Năm học</label>
        <input type="text" name="academic_year" id="mf_tc_year"
               value="{{ old('academic_year', $course?->academic_year) }}"
               class="form-control form-control-sm @error('academic_year') is-invalid @enderror"
               placeholder="VD: 2026-2027">
        @error('academic_year')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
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

    @if ($classes->isNotEmpty())
        <div class="col-12">
            <label for="mf_tc_classes" class="form-label small fw-medium">
                Gom sinh viên từ lớp
            </label>
            <select name="classes[]" id="mf_tc_classes" multiple size="6"
                    class="form-select form-select-sm @error('classes') is-invalid @enderror">
                @foreach ($classes as $classroom)
                    <option value="{{ $classroom->code }}"
                            @selected(in_array($classroom->code, (array) old('classes', []), true))>
                        {{ $classroom->name }} ({{ $classroom->code }})
                    </option>
                @endforeach
            </select>
            @error('classes')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
            <small class="text-muted">
                Chọn nhiều lớp để gom sinh viên vào cùng khóa học. Giữ Ctrl (Windows) / Cmd (macOS) để chọn nhiều.
                Sinh viên trùng lớp sẽ được gộp một lần.
            </small>
        </div>
    @endif
</div>
