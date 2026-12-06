{{--
    Partial: tab "Cấu trúc" — cấu hình giới hạn lớp phụ trách cho mỗi giảng viên,
    số giảng viên đồng chủ nhiệm tối đa mỗi lớp & phạm vi gom sinh viên.

    Phần quản lý cây đơn vị (khoa / phòng ban) đã tách sang tab "Khoa"
    → @include('organization.settings.partials.departments')
--}}

@can('organization.settings.manage')
    {{-- ================= Giới hạn lớp phụ trách cho mỗi giảng viên ================= --}}
    <form method="POST" action="{{ route('organization.settings.class-limit') }}"
          class="mb-4 pb-4 border-bottom">
        @csrf
        @method('PUT')
        @include('organization.settings.partials.return-to')

        <div class="row align-items-end g-3">
            <div class="col-12 col-md-6">
                <label for="max_classes_per_teacher" class="form-label small fw-medium">
                    Số lớp được chủ nhiệm cho mỗi {{ strtolower($vertical->teacherLabel ?? 'giảng viên') }}
                </label>
                <input type="number" name="max_classes_per_teacher" id="max_classes_per_teacher"
                       min="1" max="{{ $maxClassesPerTeacherLimit }}"
                       value="{{ old('max_classes_per_teacher', $maxClassesPerTeacher) }}"
                       class="form-control form-control-sm" style="max-width: 140px;">
                <small class="text-muted d-block mt-1">
                    Mặc định là <strong>1</strong>. Mỗi {{ strtolower($vertical->teacherLabel ?? 'giảng viên') }}
                    chỉ được chủ nhiệm tối đa số lớp này.
                </small>
            </div>

            <div class="col-12 col-md-auto">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="bi bi-check-lg me-1"></i>Lưu cấu hình
                </button>
            </div>
        </div>
    </form>

    {{-- ================= Số giảng viên chủ nhiệm tối đa mỗi lớp ================= --}}
    <form method="POST" action="{{ route('organization.settings.teacher-limit') }}"
          class="mb-4 pb-4 border-bottom">
        @csrf
        @method('PUT')
        @include('organization.settings.partials.return-to')

        <div class="row align-items-end g-3">
            <div class="col-12 col-md-6">
                <label for="max_teachers_per_class" class="form-label small fw-medium">
                    Số {{ strtolower($vertical->teacherLabel ?? 'giảng viên') }} đồng chủ nhiệm cho mỗi lớp
                </label>
                <input type="number" name="max_teachers_per_class" id="max_teachers_per_class"
                       min="1" max="{{ $maxTeachersPerClassLimit }}"
                       value="{{ old('max_teachers_per_class', $maxTeachersPerClass ?? 1) }}"
                       class="form-control form-control-sm" style="max-width: 140px;">
                <small class="text-muted d-block mt-1">
                    Mặc định là <strong>1</strong>. Khi lớp đã đủ số {{ strtolower($vertical->teacherLabel ?? 'giảng viên') }}
                    này thì nút <strong>Thêm {{ strtolower($vertical->teacherLabel ?? 'giảng viên') }}</strong> sẽ được ẩn đi.
                </small>
            </div>

            <div class="col-12 col-md-auto">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="bi bi-check-lg me-1"></i>Lưu cấu hình
                </button>
            </div>
        </div>
    </form>

    {{-- ================= Phạm vi gom sinh viên vào khóa học ================= --}}
    <form method="POST" action="{{ route('organization.settings.enrollment-scope') }}">
        @csrf
        @method('PUT')
        @include('organization.settings.partials.return-to')

        <h3 class="h6 fw-semibold mb-1">Phạm vi gom sinh viên vào khóa học</h3>
        <p class="small text-muted mb-3">
            Quy định {{ strtolower($vertical->teacherLabel ?? 'giảng viên') }} được gom sinh viên vào khóa học
            từ những lớp nào. Áp dụng cho popup <strong>Thêm sinh viên</strong> ở tab "Khóa học của tôi".
        </p>

        @php
            // Trang /organization/departments include partial này nhưng KHÔNG truyền
            // các biến cấu hình → dùng giá trị mặc định để không lỗi.
            $enrollmentScope ??= \App\Services\Organization\TeachingCourseEnrollmentPolicy::DEFAULT_SCOPE;
            $enrollmentScopes ??= \App\Services\Organization\TeachingCourseEnrollmentPolicy::scopes();
            $enrollmentClasses ??= collect();
            $enrollmentClassIds ??= [];
        @endphp

        <div class="row g-3">
            <div class="col-12 col-md-6">
                <label for="teaching_course_enrollment_scope" class="form-label small fw-medium">Chế độ</label>
                <select name="teaching_course_enrollment_scope" id="teaching_course_enrollment_scope"
                        class="form-select form-select-sm">
                    @foreach ($enrollmentScopes as $scopeOption)
                        <option value="{{ $scopeOption }}"
                                @selected(old('teaching_course_enrollment_scope', $enrollmentScope) === $scopeOption)>
                            {{ \App\Services\Organization\TeachingCourseEnrollmentPolicy::scopeLabel($scopeOption) }}
                        </option>
                    @endforeach
                </select>
                <small class="text-muted d-block mt-1">
                    {{ \App\Services\Organization\TeachingCourseEnrollmentPolicy::scopeDescription($enrollmentScope) }}
                </small>
            </div>

            <div class="col-12 col-md-6">
                <label for="teaching_course_enrollment_class_ids" class="form-label small fw-medium">
                    Danh sách lớp (dùng khi chọn chế độ "Danh sách lớp do tổ chức chọn")
                </label>
                <select name="teaching_course_enrollment_class_ids[]" id="teaching_course_enrollment_class_ids"
                        multiple size="6" class="form-select form-select-sm">
                    @foreach ($enrollmentClasses as $classroom)
                        <option value="{{ $classroom->id }}"
                                @selected(in_array((int) $classroom->id, $enrollmentClassIds, true))>
                            {{ $classroom->name }} ({{ $classroom->code }})
                        </option>
                    @endforeach
                </select>
                <small class="text-muted d-block mt-1">
                    Giữ Ctrl (Windows) / Cmd (macOS) để chọn nhiều lớp.
                </small>
            </div>
        </div>

        <div class="mt-3">
            <button type="submit" class="btn btn-primary btn-sm">
                <i class="bi bi-check-lg me-1"></i>Lưu cấu hình
            </button>
        </div>
    </form>
@endcan
