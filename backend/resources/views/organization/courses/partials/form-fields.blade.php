{{--
    Các trường form khóa học — dùng chung cho:
      - Trang form riêng (`organization.courses.form`)
      - Modal sửa/thêm trong danh sách (`organization.courses.partials.form-modal`)
--}}
<div class="row g-3">
    <div class="col-12 col-md-4">
        <label for="mf_course_code" class="form-label small fw-medium">Mã khóa học <span class="text-danger">*</span></label>
        <input type="text" name="code" id="mf_course_code" value="{{ old('code', $course?->code) }}"
               class="form-control form-control-sm @error('code') is-invalid @enderror" required
               placeholder="VD: CS101">
        @error('code')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12 col-md-8">
        <label for="mf_course_name" class="form-label small fw-medium">Tên khóa học <span class="text-danger">*</span></label>
        <input type="text" name="name" id="mf_course_name" value="{{ old('name', $course?->name) }}"
               class="form-control form-control-sm @error('name') is-invalid @enderror" required
               placeholder="VD: Lập trình hướng đối tượng">
        @error('name')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12 col-md-4">
        <label for="mf_course_type" class="form-label small fw-medium">Loại <span class="text-danger">*</span></label>
        <select name="type" id="mf_course_type" class="form-select form-select-sm @error('type') is-invalid @enderror" required>
            <option value="">-- Chọn loại --</option>
            @foreach ($types as $type)
                <option value="{{ $type }}" @selected(old('type', $course?->type) === $type)>
                    {{ \App\Models\Course::typeLabel($type, $vertical ?? null) }}
                </option>
            @endforeach
        </select>
        @error('type')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12 col-md-4">
        <label for="mf_course_department" class="form-label small fw-medium">Đơn vị phụ trách</label>
        <select name="department_id" id="mf_course_department"
                class="form-select form-select-sm @error('department_id') is-invalid @enderror">
            <option value="">— Chưa phân đơn vị —</option>
            @foreach ($departments as $department)
                <option value="{{ $department->getKey() }}"
                        @selected((int) old('department_id', $course?->department_id) === $department->getKey())>
                    {{ $department->name }}
                </option>
            @endforeach
        </select>
        @error('department_id')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12 col-md-4">
        <label for="mf_course_credit" class="form-label small fw-medium">Số tín chỉ</label>
        <input type="number" name="credit_hours" id="mf_course_credit"
               value="{{ old('credit_hours', $course?->credit_hours) }}"
               class="form-control form-control-sm @error('credit_hours') is-invalid @enderror"
               min="0" max="100">
        @error('credit_hours')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12">
        <label for="mf_course_description" class="form-label small fw-medium">Mô tả</label>
        <textarea name="description" id="mf_course_description" rows="3"
                  class="form-control form-control-sm @error('description') is-invalid @enderror">{{ old('description', $course?->description) }}</textarea>
        @error('description')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12">
        <div class="form-check">
            <input class="form-check-input @error('is_active') is-invalid @enderror" type="checkbox"
                   name="is_active" value="1" id="mf_course_is_active"
                   @checked(old('is_active', $course?->is_active ?? true))>
            <label class="form-check-label small" for="mf_course_is_active">
                Khóa học đang hoạt động
            </label>
            @error('is_active')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>
    </div>
</div>
