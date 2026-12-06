{{--
    Form thêm / sửa thành viên — PHẦN TRƯỜNG DỮ LIỆU (dùng chung).

    Được include từ:
      - `organization.members.partials.form-modal` (trang "Tài khoản")
      - `organization.classes.partials.members-modal`   (popup "Thành viên lớp")

    DỰ TRUYỀN VÀO (kèm giá trị mặc định):
      - `$member`            : hồ sơ đang sửa (null = tạo mới)
      - `$fixedRoleSlug`     : slug vai trò cố định ('student' / 'instructor')
      - `$entityLabel`       : nhãn hiển thị ('Sinh viên', 'Giảng viên')
      - `$departments`       : danh sách khoa
      - `$classes`           : danh sách lớp (dùng cho bộ chọn lớp)
      - `$maxClassesPerTeacher` : giới hạn lớp phụ trách của 1 giảng viên
      - `$classMode`         : 'picker' (chọn lớp) | 'fixed' (cố định lớp)
      - `$fixedClasses`      : các lớp cố định (dùng khi `$classMode = 'fixed'`)
--}}

@php
    $member = $member ?? null;
    $fixedRoleSlug = $fixedRoleSlug ?? 'student';
    $entityLabel = $entityLabel ?? 'Sinh viên';
    $currentKind = $currentKind ?? ($fixedRoleSlug === 'student' ? 'student' : 'teacher');
    $teacherLabel = $teacherLabel ?? 'Giảng viên';
    $studentLabel = $studentLabel ?? 'Sinh viên';
    $classes = $classes ?? collect();
    $departments = $departments ?? collect();
    $maxClassesPerTeacher = $maxClassesPerTeacher ?? 1;
    $classMode = $classMode ?? 'picker';
    $fixedClasses = $fixedClasses ?? [];

    // Có hiển thị ô chọn Khoa không? (tab "Tài khoản" = có; popup "Thêm sinh viên
    // vào lớp" = không — khoa được tự động gán theo khoa của lớp.)
    $departmentField = $departmentField ?? true;

    // Nhãn + placeholder cho trường mã.
    $codeLabel = $fixedRoleSlug === 'instructor'
        ? 'Mã '.$teacherLabel
        : ($fixedRoleSlug === 'student' ? 'Mã '.$studentLabel : 'Mã thành viên');

    // Lớp đang được phân công phụ trách (giáo viên).
    $assignedClassIds = collect($member?->teachingAssignments ?? [])
        ->pluck('class_id')
        ->map(fn ($id): int => (int) $id)
        ->all();

    // Lớp đang học (sinh viên) — nguồn: bảng `class_members`.
    $enrolledClassIds = collect($member?->classes ?? [])
        ->pluck('id')
        ->map(fn ($id): int => (int) $id)
        ->all();

    // Lớp đã chọn (khi validate lỗi → giữ lại lựa chọn của người dùng).
    $oldClasses = (array) old('classes', []);

    // Nhãn nhóm phụ trách theo vai trò.
    $assignLabel = $currentKind === 'student'
        ? $vertical->classLabel.' đang học'
        : $vertical->classLabel.' phụ trách';

    // Lớp cố định (dùng khi thêm sinh viên vào một lớp cụ thể).
    $fixedClassList = collect($fixedClasses);
@endphp

<div class="row g-3">
    <div class="col-12 col-md-4">
        <label for="mf_member_code" class="form-label small fw-medium">{{ $codeLabel }}</label>
        <input type="text" name="member_code" id="mf_member_code"
               value="{{ old('member_code', $member?->member_code) }}"
               class="form-control form-control-sm @error('member_code') is-invalid @enderror"
               placeholder="Bỏ trống để tự sinh">
        @error('member_code')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12 col-md-8">
        <label for="mf_full_name" class="form-label small fw-medium">
            Họ và tên <span class="text-danger">*</span>
        </label>
        <input type="text" name="full_name" id="mf_full_name"
               value="{{ old('full_name', $member?->full_name) }}"
               class="form-control form-control-sm @error('full_name') is-invalid @enderror" required>
        @error('full_name')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12 col-md-6">
        <label for="mf_email" class="form-label small fw-medium">
            Email <span class="text-danger">*</span>
        </label>
        <input type="email" name="email" id="mf_email" value="{{ old('email', $member?->email) }}"
               class="form-control form-control-sm @error('email') is-invalid @enderror" required>
        @error('email')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12 col-md-6">
        <label for="mf_dob" class="form-label small fw-medium">
            Ngày sinh <span class="text-danger">*</span>
        </label>
        {{-- Định dạng hiển thị dd/mm/yyyy; giá trị gửi lên server
             cũng là dd/mm/yyyy (server chuẩn hoá về ISO). --}}
        <input type="text" name="dob" id="mf_dob"
               value="{{ old('dob', $member?->dob?->format('d/m/Y')) }}"
               placeholder="dd/mm/yyyy"
               inputmode="numeric" autocomplete="bday"
               data-sap-date="dob"
               class="form-control form-control-sm @error('dob') is-invalid @enderror" required>
        @error('dob')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12 col-md-6">
        <label for="mf_phone" class="form-label small fw-medium">Điện thoại</label>
        <input type="tel" name="phone" id="mf_phone" value="{{ old('phone', $member?->phone) }}"
               class="form-control form-control-sm @error('phone') is-invalid @enderror">
        @error('phone')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12 col-md-6">
        <label for="mf_gender" class="form-label small fw-medium">Giới tính</label>
        <select name="gender" id="mf_gender" class="form-select form-select-sm @error('gender') is-invalid @enderror">
            @foreach (['unknown' => 'Không xác định', 'male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác'] as $value => $label)
                <option value="{{ $value }}" @selected(old('gender', $member?->gender ?? 'unknown') === $value)>
                    {{ $label }}
                </option>
            @endforeach
        </select>
        @error('gender')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    {{-- Vai trò: CỐ ĐỊNH — server quyết định, không cho chọn. --}}
    <div class="col-12 col-md-6">
        <label for="mf_role_display" class="form-label small fw-medium">Vai trò</label>
        <input type="text" id="mf_role_display" readonly disabled
               value="{{ $entityLabel }}"
               class="form-control form-control-sm bg-body-secondary">
        <input type="hidden" name="role" value="{{ $fixedRoleSlug }}">
        @error('role')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    </div>

    {{-- Khoa: BẮT BUỘC cho mọi thành viên. Khi thêm sinh viên vào lớp thì
         không cho chọn (khoa = khoa của lớp, server tự gán). --}}
    @if ($departmentField)
        <div class="col-12 col-md-6">
            <label for="mf_department_id" class="form-label small fw-medium">
                Khoa <span class="text-danger">*</span>
            </label>
            <select name="department_id" id="mf_department_id" required
                    class="form-select form-select-sm @error('department_id') is-invalid @enderror"
                    data-sap-department-select>
                <option value="">— Chọn khoa —</option>
                @foreach ($departments as $department)
                    <option value="{{ $department->getKey() }}"
                            @selected((int) old('department_id', $member?->department_id) === $department->getKey())>
                        {{ $department->name }}
                    </option>
                @endforeach
            </select>
            @error('department_id')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        {{-- Ngành: BẮT BUỘC — ngành thuộc khoa đã chọn. Chỉ hiện các ngành
             thuộc khoa đang chọn (JS lọc theo khoa). --}}
        @if (($majors ?? collect())->isNotEmpty())
            <div class="col-12 col-md-6">
                <label for="mf_major_id" class="form-label small fw-medium">
                    Ngành <span class="text-danger">*</span>
                </label>
                <select name="major_id" id="mf_major_id" required
                        class="form-select form-select-sm @error('major_id') is-invalid @enderror"
                        data-sap-major-select>
                    <option value="">— Chọn khoa trước —</option>
                    @foreach ($majors as $major)
                        <option value="{{ $major->getKey() }}"
                                data-parent-id="{{ $major->parent_id ?? '' }}"
                                @selected((int) old('major_id', $member?->department_id) === $major->getKey())>
                            {{ $major->name }}
                        </option>
                    @endforeach
                </select>
                @error('major_id')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
        @endif
    @endif

    {{-- Trạng thái: luôn mặc định "Đang hoạt động" — không cho chọn.
         Muốn đổi trạng thái thì dùng thao tác "Đánh dấu rời tổ chức". --}}
    <input type="hidden" name="status" value="active">

    {{-- Ngày tham gia: hệ thống tự gán = hôm nay. --}}
    <div class="col-12 col-md-6">
        <label for="mf_joined_at" class="form-label small fw-medium">Ngày tham gia</label>
        <input type="text" id="mf_joined_at"
               value="{{ $member?->joined_at?->format('d/m/Y') ?? now()->format('d/m/Y') }}"
               class="form-control form-control-sm" readonly disabled>
    </div>

    @if ($classMode === 'fixed')
        {{-- LỚP CỐ ĐỊNH — thêm sinh viên vào đúng lớp đang mở.
             Không cho chọn lớp khác (sinh viên chỉ thuộc 1 lớp). --}}
        <div class="col-12">
            <label for="sap-class-add-student-class-name" class="form-label small fw-medium">
                {{ $assignLabel }} <span class="text-danger">*</span>
            </label>
            <input type="text" id="sap-class-add-student-class-name" readonly disabled
                   value="{{ $fixedClassList->pluck('name')->join(', ') ?: '—' }}"
                   class="form-control form-control-sm bg-body-secondary">
            @if ($fixedClassList->isNotEmpty())
                @foreach ($fixedClassList as $fixedClass)
                    <input type="hidden" name="classes[]" value="{{ $fixedClass->code }}">
                @endforeach
            @else
                {{-- Lớp được JS điền lúc mở popup (id của lớp hiện tại). --}}
                <input type="hidden" id="sap-class-add-student-class-code" name="classes[]" value="">
            @endif
            @error('classes')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>
    @elseif ($vertical->hasClasses ?? false)
        {{-- Chọn lớp: giáo viên (phụ trách) hoặc sinh viên (đang học).
             Dùng dropdown đơn giản, đồng bộ với ô chọn Khoa. --}}
        <div class="col-12" data-sap-role-block="classes">
            <label for="mf_classes_select" class="form-label small fw-medium"
                   data-sap-role-label="classes"
                   data-class-label="{{ $vertical->classLabel }}">
                {{ $assignLabel }}
                @if ($currentKind === 'student')
                    <span class="text-danger">*</span>
                @endif
            </label>

            <div class="dropdown w-100" data-sap-class-picker
                 data-sap-class-role="{{ $currentKind === 'student' ? 'student' : 'instructor' }}"
                 data-sap-class-max="{{ $maxClassesPerTeacher }}"
                 data-sap-class-filter-department="1">
                <button type="button"
                        class="btn btn-outline-secondary btn-sm w-100 d-flex align-items-center justify-content-between gap-2 @error('classes') is-invalid @enderror"
                        data-bs-toggle="dropdown"
                        data-bs-auto-close="outside"
                        aria-expanded="false"
                        id="mf_classes_select">
                    <span class="text-truncate" data-sap-class-picker-label
                          data-empty-label="— Chọn {{ $vertical->classLabel }} —">
                        @php
                            $selectedLabels = collect($classes)
                                ->filter(fn ($c): bool => in_array((int) $c->getKey(), $assignedClassIds, true)
                                        || in_array((int) $c->getKey(), $enrolledClassIds, true)
                                        || in_array($c->code, $oldClasses, true)
                                        || in_array((string) $c->getKey(), $oldClasses, true))
                                ->map(fn ($c): string => $c->name)
                                ->values();
                        @endphp
                        {{ $selectedLabels->isEmpty() ? '— Chọn '.$vertical->classLabel.' —' : $selectedLabels->join(', ') }}
                    </span>
                    <i class="bi bi-chevron-down small flex-shrink-0"></i>
                </button>

                <div class="dropdown-menu p-0 w-100" style="max-height: 260px; overflow-y: auto;">
                    @forelse ($classes as $classroom)
                        @php
                            $isChecked = in_array((int) $classroom->getKey(), $assignedClassIds, true)
                                || in_array((int) $classroom->getKey(), $enrolledClassIds, true)
                                || in_array($classroom->code, $oldClasses, true)
                                || in_array((string) $classroom->getKey(), $oldClasses, true);
                        @endphp
                        <label class="dropdown-item d-flex align-items-center gap-2 small"
                               data-sap-class-item
                               data-department-id="{{ $classroom->department_id ?? '' }}">
                            <input class="form-check-input mt-0 flex-shrink-0"
                                   type="checkbox"
                                   name="classes[]"
                                   value="{{ $classroom->code }}"
                                   data-sap-class-option
                                   data-label="{{ $classroom->name }}"
                                   @checked($isChecked)>
                            <span class="text-truncate">{{ $classroom->name }}</span>
                            <span class="text-muted ms-auto flex-shrink-0">{{ $classroom->code }}</span>
                        </label>
                    @empty
                        <span class="dropdown-item-text text-muted small px-3 py-2">
                            Chưa có {{ $vertical->classLabel }} nào trong tổ chức.
                        </span>
                    @endforelse
                </div>
            </div>

            @error('classes')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
            <small class="text-muted">
                @if ($currentKind === 'student')
                    {{ ucfirst($studentLabel) }} chỉ thuộc <strong>1 lớp</strong> — có thể học nhiều học phần.
                @else
                    Tối đa {{ $maxClassesPerTeacher }} lớp — cấu hình trong Cài đặt tổ chức.
                @endif
            </small>
        </div>
    @endif
</div>
