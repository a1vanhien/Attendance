{{--
    Các trường form lớp học — dùng chung cho:
      - Trang form riêng (`organization.classes.form`)
      - Modal sửa/thêm trong danh sách (`organization.classes.partials.form-modal`)

    Giữ ID trường ổn định (không thêm hậu tố) vì chỉ có MỘT modal trên trang.
--}}
@php
    $selectedMajorId = (int) old('department_id', $classroom?->department_id);
    $selectedMajorRow = collect($majors ?? [])->firstWhere('id', $selectedMajorId);
    $selectedFacultyId = (int) old('faculty_id', $selectedMajorRow['faculty_id'] ?? 0);
@endphp

<div class="row g-3">
    {{-- Hàng 1: Mã + Tên lớp --}}
    <div class="col-12 col-md-3">
        <label for="mf_class_code" class="form-label small fw-medium">Mã lớp</label>
        <input type="text" name="code" id="mf_class_code" value="{{ old('code', $classroom?->code) }}"
               class="form-control form-control-sm @error('code') is-invalid @enderror"
               placeholder="Tự sinh">
        @error('code')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12 col-md-5">
        <label for="mf_class_name" class="form-label small fw-medium">
            Tên lớp <span class="text-danger">*</span>
        </label>
        <input type="text" name="name" id="mf_class_name" value="{{ old('name', $classroom?->name) }}"
               class="form-control form-control-sm @error('name') is-invalid @enderror" required
               placeholder="VD: Lớp 10A1">
        @error('name')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12 col-md-4">
        <label for="mf_class_program" class="form-label small fw-medium">
            Khóa <span class="text-danger">*</span>
        </label>
        <select name="course_program_id" id="mf_class_program" required
                class="form-select form-select-sm @error('course_program_id') is-invalid @enderror">
            <option value="">— Chọn khóa —</option>
            @foreach ($coursePrograms ?? [] as $program)
                <option value="{{ $program->getKey() }}"
                        @selected((int) old('course_program_id', $classroom?->course_program_id) === $program->getKey())>
                    {{ $program->name }}
                </option>
            @endforeach
        </select>
        @error('course_program_id')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    {{-- Hàng 2: Khoa → Ngành (lọc động) --}}
    <div class="col-12 col-md-4">
        <label for="mf_class_faculty" class="form-label small fw-medium">
            {{ $vertical->unitLabel ?? 'Khoa' }} <span class="text-danger">*</span>
        </label>
        <select name="faculty_id" id="mf_class_faculty" required
                class="form-select form-select-sm @error('faculty_id') is-invalid @enderror"
                data-class-faculty>
            <option value="">— Chọn {{ strtolower($vertical->unitLabel ?? 'khoa') }} —</option>
            @foreach ($faculties ?? [] as $faculty)
                <option value="{{ $faculty->getKey() }}" @selected($selectedFacultyId === $faculty->getKey())>
                    {{ $faculty->name }}
                </option>
            @endforeach
        </select>
        @error('faculty_id')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12 col-md-4">
        <label for="mf_class_department" class="form-label small fw-medium">
            Ngành <span class="text-danger">*</span>
        </label>
        <select name="department_id" id="mf_class_department" required
                class="form-select form-select-sm @error('department_id') is-invalid @enderror"
                data-class-major>
            <option value="">— Chọn ngành —</option>
            @foreach ($majors ?? [] as $major)
                <option value="{{ $major['id'] }}"
                        data-faculty-id="{{ $major['faculty_id'] ?? '' }}"
                        @selected($selectedMajorId === $major['id'])>
                    {{ $major['name'] }}
                </option>
            @endforeach
        </select>
        @error('department_id')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12 col-md-4">
        <label for="mf_class_teacher" class="form-label small fw-medium">
            {{ $vertical->teacherLabel ?? 'Giáo viên' }} chủ nhiệm
        </label>
        <select name="homeroom_teacher_id" id="mf_class_teacher"
                class="form-select form-select-sm @error('homeroom_teacher_id') is-invalid @enderror">
            <option value="">— Chưa chọn —</option>
            @foreach ($teachers as $teacher)
                <option value="{{ $teacher->getKey() }}"
                        @selected((int) old('homeroom_teacher_id', $classroom?->homeroom_teacher_id) === $teacher->getKey())>
                    {{ $teacher->full_name }} ({{ $teacher->member_code }})
                </option>
            @endforeach
        </select>
        @error('homeroom_teacher_id')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    {{-- Hàng 3: Trạng thái --}}
    <div class="col-12 col-md-3">
        <label for="mf_class_status" class="form-label small fw-medium">
            Trạng thái <span class="text-danger">*</span>
        </label>
        <select name="status" id="mf_class_status"
                class="form-select form-select-sm @error('status') is-invalid @enderror" required>
            @foreach ($statuses as $status)
                <option value="{{ $status }}" @selected(old('status', $classroom?->status ?? 'active') === $status)>
                    {{ \App\Models\ClassRoom::statusLabel($status) }}
                </option>
            @endforeach
        </select>
        @error('status')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
</div>
