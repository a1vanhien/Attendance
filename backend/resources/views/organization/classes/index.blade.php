@extends('layouts.app')

@section('title', $vertical->classLabel ?? 'Lớp học')

@php
    // Nhãn vai trò hiển thị trong bảng "Thành viên lớp" — theo loại tổ chức
    // (Sinh viên / Giảng viên / Học sinh / Giáo viên / Nhân viên…).
    $classRoleLabelsJson = json_encode([
        'student' => $vertical->studentLabel ?? 'Sinh viên',
        'lecturer' => $vertical->teacherLabel ?? 'Giảng viên',
        'assistant' => 'Trợ giảng',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
@endphp

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">{{ $vertical->classLabel ?? 'Lớp học' }}</h1>
            <p class="text-muted small mb-0">Danh sách các {{ strtolower($vertical->classLabel ?? 'lớp học') }} của tổ chức.</p>
        </div>

        @can('organization.classes.manage')
            <button type="button" class="btn btn-primary btn-sm"
                    data-bs-toggle="modal"
                    data-bs-target="#sap-class-modal"
                    data-class-new>
                <i class="bi bi-plus-lg me-1"></i>Thêm {{ strtolower($vertical->classLabel ?? 'lớp học') }}
            </button>
        @endcan
    </div>

    <div class="sap-card">
        <div class="sap-card-header sap-list-filter">
            <form method="GET" class="row g-2 flex-grow-1" style="max-width: 860px;" data-list-filter>
                <div class="col-md-3">
                    <input type="search" name="search" value="{{ request('search') }}"
                           class="form-control form-control-sm" placeholder="Tìm tên hoặc mã lớp...">
                </div>
                <div class="col-md-3">
                    <select name="department_id" class="form-select form-select-sm">
                        <option value="">Tất cả đơn vị</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->getKey() }}" @selected((int) request('department_id') === $department->getKey())>
                                {{ $department->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Tất cả trạng thái</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>
                                {{ \App\Models\ClassRoom::statusLabel($status) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-1">
                    <button class="btn btn-sm btn-primary w-100" type="submit" title="Lọc">
                        <i class="bi bi-funnel"></i>
                    </button>
                </div>
            </form>
        </div>

        <div class="table-responsive" data-live-search>
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Mã</th>
                        <th>Tên lớp</th>
                        <th>Khóa</th>
                        <th>{{ $vertical->unitLabel ?? 'Đơn vị' }}</th>
                        <th>{{ $vertical->teacherLabel ?? 'Giáo viên' }} chủ nhiệm</th>
                        <th class="text-center">Thành viên</th>
                        <th>Trạng thái</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($classes as $classroom)
                        <tr>
                            <td><code class="small">{{ $classroom->code }}</code></td>
                            <td>
                                <span class="fw-medium">{{ $classroom->name }}</span>
                            </td>
                            <td class="small text-muted">
                                @if ($classroom->courseProgram)
                                    {{ $classroom->courseProgram->name }}
                                @else
                                    —
                                @endif
                            </td>
                            <td class="small text-muted">{{ $classroom->department?->name ?? '—' }}</td>
                            <td class="small">
                                @php
                                    // Giáo viên đồng chủ nhiệm của lớp — hợp nhất
                                    // `classes.homeroom_teacher_id` + `teaching_assignments`.
                                    $classTeachers = collect();

                                    if ($classroom->homeroomTeacher) {
                                        $classTeachers->push([
                                            'id' => $classroom->homeroomTeacher->getKey(),
                                            'full_name' => $classroom->homeroomTeacher->full_name,
                                            'is_homeroom' => true,
                                        ]);
                                    }

                                    foreach ($classroom->teachingAssignments as $assignment) {
                                        $teacher = $assignment->member;

                                        if ($teacher === null) {
                                            continue;
                                        }

                                        if ($classTeachers->contains('id', $teacher->getKey())) {
                                            continue;
                                        }

                                        $classTeachers->push([
                                            'id' => $teacher->getKey(),
                                            'full_name' => $teacher->full_name,
                                            'is_homeroom' => false,
                                        ]);
                                    }
                                @endphp

                                @forelse ($classTeachers as $classTeacher)
                                    <div class="d-flex align-items-center gap-1 mb-1">
                                        <i class="bi bi-person-badge text-muted"></i>
                                        <span class="text-truncate" title="{{ $classTeacher['full_name'] }}">
                                            {{ $classTeacher['full_name'] }}
                                        </span>

                                        @if ($classTeacher['is_homeroom'])
                                            <span class="badge text-bg-primary">Chủ nhiệm</span>
                                        @endif

                                        {{-- Gỡ giảng viên đồng chủ nhiệm khỏi lớp. --}}
                                        @can('organization.classes.manage')
                                            <form method="POST" class="d-inline"
                                                  action="{{ route('organization.classes.members.remove', [$classroom, $classTeacher['id']]) }}"
                                                  data-sap-confirm="Gỡ {{ $vertical->teacherLabel ?? 'giáo viên' }} đồng chủ nhiệm '{{ $classTeacher['full_name'] }}' khỏi lớp '{{ $classroom->name }}'?"
                                                  data-sap-confirm-title="Gỡ giảng viên đồng chủ nhiệm"
                                                  data-sap-confirm-ok="Gỡ khỏi lớp"
                                                  data-sap-confirm-variant="danger">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-link text-danger p-0 lh-1"
                                                        title="Gỡ khỏi lớp">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        @endcan
                                    </div>
                                @empty
                                    <span class="text-muted">—</span>
                                @endforelse
                            </td>
                            <td class="text-center">
                                <span class="badge text-bg-light border">
                                    {{ $classroom->members_count }}
                                </span>
                            </td>
                            <td>
                                @php
                                    $tone = match ($classroom->status) {
                                        'active' => 'text-bg-success',
                                        'planning' => 'text-bg-info',
                                        'finished' => 'text-bg-secondary',
                                        default => 'text-bg-danger',
                                    };
                                @endphp
                                <span class="badge {{ $tone }}">{{ \App\Models\ClassRoom::statusLabel($classroom->status) }}</span>
                            </td>
                            <td class="text-end">
                                <x-action-menu id="class-{{ $classroom->id }}">
                                    @can('attendance.sessions.create')
                                        <button class="dropdown-item" type="button"
                                                data-bs-toggle="modal"
                                                data-bs-target="#sap-open-session-modal"
                                                data-class-id="{{ $classroom->getKey() }}"
                                                data-class-name="{{ $classroom->name }}">
                                            <i class="bi bi-broadcast me-2"></i>Mở phiên điểm danh
                                        </button>
                                    @endcan

                                    @can('organization.classes.manage')
                                        {{-- Thành viên lớp: mở POPUP (modal) — không rời trang danh sách. --}}
                                        <button class="dropdown-item" type="button"
                                                data-class-members
                                                data-class-id="{{ $classroom->getKey() }}"
                                                data-class-name="{{ $classroom->name }}">
                                            <i class="bi bi-people me-2"></i>Thành viên lớp
                                        </button>

                                        {{-- Sửa: mở POPUP (modal) — không rời trang danh sách. --}}
                                        <button class="dropdown-item" type="button"
                                                data-class-edit
                                                data-class="{{ json_encode([
                                                    'id' => $classroom->id,
                                                    'code' => $classroom->code,
                                                    'name' => $classroom->name,
                                                    'department_id' => $classroom->department_id,
                                                    'faculty_id' => $classroom->department?->parent_id,
                                                    'course_program_id' => $classroom->course_program_id,
                                                    'homeroom_teacher_id' => $classroom->homeroom_teacher_id,
                                                    'status' => $classroom->status,
                                                ], JSON_HEX_APOS | JSON_HEX_QUOT) }}">
                                            <i class="bi bi-pencil me-2"></i>Sửa
                                        </button>

                                        <hr class="dropdown-divider">

                                        <form method="POST" action="{{ route('organization.classes.destroy', $classroom) }}"
                                              data-sap-confirm="Xoá lớp '{{ $classroom->name }}'? Thành viên trong lớp cũng sẽ bị gỡ."
                                              data-sap-confirm-title="Xoá lớp"
                                              data-sap-confirm-ok="Xoá lớp"
                                              data-sap-confirm-variant="danger">
                                            @csrf
                                            @method('DELETE')
                                            <button class="dropdown-item text-danger" type="submit">
                                                <i class="bi bi-trash me-2"></i>Xoá lớp
                                            </button>
                                        </form>
                                    @endcan
                                </x-action-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-0 border-0">
                                <x-empty-state :message="'Chưa có lớp học nào.'" icon="bi-journal-bookmark" :colspan="8" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($classes instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $classes->hasPages())
            <div class="sap-card-body border-top">
                @if ($classes instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                    {{ $classes->links() }}
                @endif
            </div>
        @endif
    </div>

    @can('organization.classes.manage')
        {{-- ============ MODAL: THÊM / SỬA LỚP HỌC (POPUP) ============ --}}
        @include('organization.classes.partials.form-modal')

        {{-- ============ MODAL: THÀNH VIÊN LỚP (POPUP) ============ --}}
        @include('organization.classes.partials.members-modal')
    @endcan

    @can('attendance.sessions.create')
        {{-- ============ MODAL: MỞ PHIÊN ĐIỂM DANH TỪ TRANG LỚP HỌC ============ --}}
        <div class="modal fade" id="sap-open-session-modal" tabindex="-1"
             aria-labelledby="sap-open-session-label" aria-hidden="true"
             data-session-url-template="{{ route('organization.classes.attendance.open', ['classroom' => '__CLASS_ID__']) }}">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="POST" id="sap-open-session-form">
                        @csrf

                        <div class="modal-header">
                            <h5 class="modal-title" id="sap-open-session-label">
                                <i class="bi bi-broadcast me-1"></i>Mở phiên điểm danh
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"
                                    aria-label="Đóng"></button>
                        </div>

                        <div class="modal-body">
                            <div class="alert alert-success d-flex gap-2 align-items-start small py-2 px-3">
                                <i class="bi bi-info-circle"></i>
                                <div>
                                    Lớp: <strong id="sap-session-class-name">—</strong><br>
                                    Phiên sẽ được <strong>tạo &amp; mở ngay</strong>, sau đó bạn
                                    được chuyển tới trang chi tiết phiên để theo dõi kết quả
                                    điểm danh.
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-medium" for="sap-session-title">
                                    Tiêu đề phiên
                                </label>
                                <input type="text" class="form-control form-control-sm"
                                       id="sap-session-title" name="title"
                                       maxlength="190" required>
                            </div>

                            <div class="row g-2">
                                <div class="col-4">
                                    <label class="form-label small fw-medium" for="sap-session-date">
                                        Ngày
                                    </label>
                                    <input type="date" class="form-control form-control-sm"
                                           id="sap-session-date" name="session_date" required>
                                </div>
                                <div class="col-4">
                                    <label class="form-label small fw-medium" for="sap-session-start">
                                        Bắt đầu
                                    </label>
                                    <input type="time" class="form-control form-control-sm"
                                           id="sap-session-start" name="start_time" required>
                                </div>
                                <div class="col-4">
                                    <label class="form-label small fw-medium" for="sap-session-end">
                                        Kết thúc
                                    </label>
                                    <input type="time" class="form-control form-control-sm"
                                           id="sap-session-end" name="end_time">
                                </div>
                            </div>

                            <div class="mt-3 mb-2">
                                <label class="form-label small fw-medium d-block">
                                    Phương thức điểm danh
                                </label>

                                @php
                                    $selectedDefaults = $defaultMethods;
                                @endphp

                                <div class="d-flex flex-wrap gap-3">
                                    @foreach ($methodOptions as $method)
                                        @php
                                            $label = match ($method) {
                                                'face' => 'Khuôn mặt',
                                                'gps' => 'GPS',
                                                'manual' => 'Thủ công',
                                                default => strtoupper($method),
                                            };
                                        @endphp
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox"
                                                   name="allowed_methods[]"
                                                   value="{{ $method }}"
                                                   id="sap-method-{{ $method }}"
                                                   @checked(in_array($method, $selectedDefaults, true))>
                                            <label class="form-check-label small" for="sap-method-{{ $method }}">
                                                {{ $label }}
                                            </label>
                                        </div>
                                    @endforeach
                                </div>

                                <div class="form-text">
                                    Mặc định lấy theo cấu hình của tổ chức
                                    ({{ implode(', ', $selectedDefaults) }}).
                                </div>
                            </div>

                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label small fw-medium" for="sap-session-late">
                                        Sau bao nhiêu phút thì tính muộn
                                    </label>
                                    <input type="number" class="form-control form-control-sm"
                                           id="sap-session-late" name="late_after_minutes"
                                           min="0" max="240" value="{{ $defaultLateAfter }}">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-medium" for="sap-session-radius">
                                        Bán kính GPS (m)
                                    </label>
                                    <input type="number" class="form-control form-control-sm"
                                           id="sap-session-radius" name="gps_radius_m"
                                           min="10" max="5000" value="{{ $defaultRadius }}">
                                </div>
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary btn-sm"
                                    data-bs-dismiss="modal">Huỷ</button>
                            <button type="submit" class="btn btn-success btn-sm" id="sap-open-session-submit">
                                <i class="bi bi-broadcast me-1"></i>Mở phiên ngay
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endcan
@endsection

@push('scripts')
    <script type="module">
        // ---------------------------------------------------------------
        // MODAL MỞ PHIÊN ĐIỂM DANH — pre-fill theo lớp được chọn
        // ---------------------------------------------------------------
        const openSessionModal = document.getElementById('sap-open-session-modal');
        const openSessionForm = document.getElementById('sap-open-session-form');
        const classNameEl = document.getElementById('sap-session-class-name');
        const titleInput = document.getElementById('sap-session-title');
        const dateInput = document.getElementById('sap-session-date');
        const startInput = document.getElementById('sap-session-start');
        const endInput = document.getElementById('sap-session-end');
        const submitBtn = document.getElementById('sap-open-session-submit');

        const pad = (value) => String(value).padStart(2, '0');

        openSessionModal?.addEventListener('show.bs.modal', (event) => {
            const trigger = event.relatedTarget;

            if (! trigger) return;

            const classId = trigger.dataset.classId;
            const className = trigger.dataset.className || '';

            if (classNameEl) classNameEl.textContent = className;

            // Đặt lại action của form theo lớp được chọn.
            if (openSessionForm && classId) {
                const template = openSessionModal.dataset.sessionUrlTemplate || '';

                openSessionForm.action = template.replace('__CLASS_ID__', classId);
            }

            const now = new Date();

            if (dateInput) dateInput.value = now.toISOString().slice(0, 10);
            if (startInput) startInput.value = pad(now.getHours()) + ':' + pad(now.getMinutes());

            if (endInput) {
                const end = new Date(now.getTime() + 45 * 60 * 1000);

                endInput.value = pad(end.getHours()) + ':' + pad(end.getMinutes());
            }

            if (titleInput) titleInput.value = 'Buổi học ' + className + ' — ' + now.toLocaleDateString('vi-VN');
        });

        openSessionForm?.addEventListener('submit', () => {
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Đang mở...';
            }
        });

        // ---------------------------------------------------------------
        // MODAL THÊM / SỬA LỚP HỌC (POPUP) — điền dữ liệu theo lớp được chọn
        // ---------------------------------------------------------------
        const classModal = document.getElementById('sap-class-modal');
        const classForm = document.getElementById('sap-class-form');
        const classTitle = document.getElementById('sap-class-modal-label');
        const classSubmit = document.getElementById('sap-class-submit');
        const classMethodEl = document.getElementById('sap-class-method');

        const classCodeEl = document.getElementById('mf_class_code');
        const classNameInput = document.getElementById('mf_class_name');
        const classDeptEl = document.getElementById('mf_class_department');
        const classFacultyEl = document.getElementById('mf_class_faculty');
        const classProgramEl = document.getElementById('mf_class_program');
        const classTeacherEl = document.getElementById('mf_class_teacher');
        const classStatusEl = document.getElementById('mf_class_status');

        // ---------------------------------------------------------------
        // LỌC NGÀNH THEO KHOA — chọn khoa trước, danh sách ngành chỉ còn
        // những ngành thuộc khoa đó.
        // ---------------------------------------------------------------
        const classMajorHintEl = document.querySelector('[data-class-major-hint]');

        const filterMajorsByFaculty = (keepValue) => {
            if (! classFacultyEl || ! classDeptEl) {
                return;
            }

            const facultyId = classFacultyEl.value;
            const allOptions = Array.from(classDeptEl.options).filter((option) => option.dataset.facultyId !== undefined);

            // Ẩn / hiện tuỳ theo khoa đã chọn.
            allOptions.forEach((option) => {
                const belongs = facultyId !== '' && option.dataset.facultyId === facultyId;
                option.hidden = ! belongs;
                option.disabled = ! belongs;
            });

            // Nếu ngành đang chọn không thuộc khoa -> bỏ chọn.
            if (classDeptEl.selectedOptions[0]?.disabled) {
                classDeptEl.value = '';
            }

            if (keepValue) {
                const stillValid = allOptions.some(
                    (option) => option.value === String(keepValue) && ! option.disabled
                );

                if (stillValid) {
                    classDeptEl.value = keepValue;
                }
            }

            if (classMajorHintEl) {
                classMajorHintEl.textContent = facultyId === ''
                    ? 'Chọn khoa trước để lọc danh sách ngành.'
                    : 'Danh sách ngành đã được lọc theo khoa đã chọn.';
            }
        };

        classFacultyEl?.addEventListener('change', () => filterMajorsByFaculty(null));

        const resetClassForm = () => {
            if (classForm) {
                // KHÔNG dùng `form.reset()`: sau khi gán `_method = PUT`, thuộc tính
                // `value` của input ẩn cũng bị đổi → `reset()` sẽ khôi phục "PUT".
                // Thay vào đó mình gán từng trường bên dưới.
                classForm.action = classModal?.dataset.storeUrl || '';
            }

            if (classMethodEl) classMethodEl.value = '';
            if (classCodeEl) classCodeEl.value = '';
            if (classNameInput) classNameInput.value = '';
            if (classFacultyEl) classFacultyEl.value = '';
            if (classDeptEl) classDeptEl.value = '';
            if (classProgramEl) classProgramEl.value = '';
            if (classTeacherEl) classTeacherEl.value = '';
            if (classStatusEl) classStatusEl.value = 'active';

            filterMajorsByFaculty(null);

            if (classTitle) classTitle.textContent = 'Thêm lớp học';
            if (classSubmit) classSubmit.innerHTML = '<i class="bi bi-check-lg me-1"></i>Thêm lớp';
        };

        // Nút "Sửa" trong menu → mở modal (popup) thay vì rời trang.
        document.querySelectorAll('[data-class-edit]').forEach((button) => {
            button.addEventListener('click', () => {
                if (! classModal) {
                    return;
                }

                const instance = window.bootstrap?.Modal?.getOrCreateInstance(classModal);

                instance?.show(button);
            });
        });

        classModal?.addEventListener('show.bs.modal', (event) => {
            const trigger = event.relatedTarget;

            resetClassForm();

            if (! trigger?.dataset.class) {
                return;
            }

            let data;

            try {
                data = JSON.parse(trigger.dataset.class);
            } catch (error) {
                return;
            }

            const template = classModal.dataset.updateUrlTemplate || '';

            if (classForm) {
                classForm.action = template.replace('__CLASS_ID__', data.id);
            }

            const classMethodEl = document.getElementById('sap-class-method');

            if (classMethodEl) classMethodEl.value = 'PUT';

            if (classCodeEl) classCodeEl.value = data.code ?? '';
            if (classNameInput) classNameInput.value = data.name ?? '';
            if (classFacultyEl) classFacultyEl.value = data.faculty_id ?? '';
            if (classDeptEl) classDeptEl.value = data.department_id ?? '';
            if (classProgramEl) classProgramEl.value = data.course_program_id ?? '';
            if (classTeacherEl) classTeacherEl.value = data.homeroom_teacher_id ?? '';
            if (classStatusEl) classStatusEl.value = data.status ?? 'active';

            // Lọc lại danh sách ngành theo khoa vừa gán.
            filterMajorsByFaculty(data.department_id ?? null);

            if (classTitle) classTitle.textContent = 'Sửa lớp — ' + (data.name ?? '');
            if (classSubmit) classSubmit.innerHTML = '<i class="bi bi-check-lg me-1"></i>Lưu thay đổi';
        });

        // ---------------------------------------------------------------
        // MODAL THÀNH VIÊN LỚP (POPUP) — nạp dữ liệu qua JSON
        // ---------------------------------------------------------------
        const membersModal = document.getElementById('sap-class-members-modal');
        const membersLoading = document.getElementById('sap-class-members-loading');
        const membersContent = document.getElementById('sap-class-members-content');
        const membersRows = document.getElementById('sap-class-members-rows');
        const membersTeachers = document.getElementById('sap-class-members-teachers');
        const membersCount = document.getElementById('sap-class-members-count');
        const membersTitle = document.getElementById('sap-class-members-title');
        const membersAddTeacherBtn = document.getElementById('sap-class-add-teacher-open');

        // Popup con — form "Thêm sinh viên" (dùng lại form của trang Tài khoản).
        const addStudentModal = document.getElementById('sap-class-add-student-modal');
        const addStudentOpenBtn = document.getElementById('sap-class-add-student-open');
        const addStudentClassCode = document.getElementById('sap-class-add-student-class-code');
        const addStudentClassNameInput = document.getElementById('sap-class-add-student-class-name');
        const addStudentForm = document.getElementById('sap-class-add-student-form');
        const addStudentSubmit = document.getElementById('sap-class-add-student-submit');

        // Popup con — thêm giảng viên đồng chủ nhiệm lớp.
        const addTeacherModal = document.getElementById('sap-class-add-teacher-modal');
        const addTeacherOpenBtn = document.getElementById('sap-class-add-teacher-open');
        const addTeacherSelect = document.getElementById('sap-class-add-teacher-select');
        const addTeacherClassName = document.getElementById('sap-class-add-teacher-class-name');
        const addTeacherHint = document.getElementById('sap-class-add-teacher-hint');
        const addTeacherForm = document.getElementById('sap-class-add-teacher-form');
        const addTeacherSubmit = document.getElementById('sap-class-add-teacher-submit');

        let membersClassId = null;
        let membersClassName = '';
        let membersClassCode = '';
        let teacherCandidates = [];
        let maxClassesPerTeacher = 1;
        let maxTeachersPerClass = 1;

        const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (ch) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;',
        }[ch]));

        // Nhãn vai trò trong lớp — lấy từ server (theo loại tổ chức:
        // Sinh viên / Giảng viên / Học sinh / Giáo viên / Nhân viên…).
        const roleLabels = {!! $classRoleLabelsJson !!};

        const loadClassMembers = async (classId) => {
            if (! classId) {
                return;
            }

            membersClassId = classId;

            if (membersLoading) membersLoading.classList.remove('d-none');
            if (membersContent) membersContent.classList.add('d-none');

            const template = membersModal?.dataset.urlTemplate || '';
            const url = template.replace('__CLASS_ID__', classId);

            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                });

                if (! response.ok) {
                    throw new Error('Không tải được danh sách thành viên.');
                }

                const data = await response.json();

                renderClassMembers(data);
            } catch (error) {
                window.sapToast?.(error.message ?? 'Không tải được danh sách thành viên.', 'error');
            } finally {
                if (membersLoading) membersLoading.classList.add('d-none');
                if (membersContent) membersContent.classList.remove('d-none');
            }
        };

        const renderClassMembers = (data) => {
            membersClassName = data.classroom?.name ?? '';
            membersClassCode = data.classroom?.code ?? '';

            if (membersTitle) {
                membersTitle.textContent = membersClassName
                    ? '— ' + membersClassName + (data.classroom?.code ? ' (' + data.classroom.code + ')' : '')
                    : '';
            }

            if (addStudentClassNameInput) {
                addStudentClassNameInput.value = membersClassName || '—';
            }

            if (addStudentClassCode) {
                addStudentClassCode.value = membersClassCode;
            }

            // Giáo viên đồng chủ nhiệm — đã hợp nhất chủ nhiệm + phân công.
            teacherCandidates = data.teacher_candidates ?? [];
            maxClassesPerTeacher = data.max_classes_per_teacher ?? 1;
            maxTeachersPerClass = data.max_teachers_per_class ?? 1;

            const teachers = data.teachers ?? [];

            if (membersTeachers) {
                membersTeachers.innerHTML = teachers.length
                    ? teachers.map((t) => (
                        '<div class="d-flex align-items-center gap-2 mb-1 small">' +
                        '<span class="fw-medium">' + escapeHtml(t.full_name) + '</span>' +
                        '<span class="text-muted">' + escapeHtml(t.member_code) + '</span>' +
                        (t.is_homeroom
                            ? '<span class="badge text-bg-primary">Chủ nhiệm</span>'
                            : (t.starts_on
                                ? '<span class="badge text-bg-light border">Từ ' + escapeHtml(t.starts_on) + '</span>'
                                : '')) +
                        '<button type="button" class="btn btn-sm btn-link text-danger p-0 lh-1 ms-auto" ' +
                        'title="Gỡ khỏi lớp" ' +
                        'data-sap-confirm="Gỡ \'' + escapeHtml(t.full_name).replace(/'/g, '&#39;') + '\' khỏi lớp?" ' +
                        'data-sap-confirm-title="Gỡ giảng viên đồng chủ nhiệm" ' +
                        'data-sap-confirm-ok="Gỡ khỏi lớp" ' +
                        'data-sap-confirm-variant="danger" ' +
                        'data-sap-confirm-action="' + (membersModal?.dataset.removeUrlTemplate || '')
                            .replace('__CLASS_ID__', data.classroom.id)
                            .replace('__MEMBER_ID__', t.id) + '" ' +
                        'data-sap-confirm-method="DELETE">' +
                        '<i class="bi bi-trash"></i></button>' +
                        '</div>'
                    )).join('')
                    : '<p class="text-muted small mb-0">Chưa có giáo viên đồng chủ nhiệm.</p>';
            }

            // Nút "Thêm giảng viên" — ẨN khi lớp đã đủ số giảng viên chủ nhiệm
            // tối đa theo cấu hình tổ chức.
            if (membersAddTeacherBtn) {
                membersAddTeacherBtn.classList.toggle('d-none', teachers.length >= maxTeachersPerClass);
            }

            // Danh sách thành viên.
            const members = data.members ?? [];

            if (membersCount) membersCount.textContent = members.length;

            if (membersRows) {
                membersRows.innerHTML = members.length
                    ? members.map((m) => (
                        '<tr' + (m.is_graduated ? ' class="table-light"' : '') + '>' +
                        '<td><code class="small">' + escapeHtml(m.member_code) + '</code></td>' +
                        '<td class="fw-medium">' + escapeHtml(m.full_name) +
                        (m.is_homeroom
                            ? ' <span class="badge text-bg-primary">Chủ nhiệm</span>'
                            : '') +
                        // Badge tốt nghiệp — sinh viên đã tốt nghiệp vẫn ở lại lớp
                        // (không tự động gỡ) nhưng được đánh dấu rõ ràng.
                        (m.is_graduated
                            ? ' <span class="badge text-bg-success" title="Đã tốt nghiệp' +
                              (m.graduated_at ? ' ngày ' + escapeHtml(m.graduated_at) : '') + '">' +
                              '<i class="bi bi-mortarboard-fill me-1"></i>Đã tốt nghiệp</span>'
                            : '') +
                        '</td>' +
                        '<td class="small text-muted">' + escapeHtml(m.department ?? '—') + '</td>' +
                        '<td><span class="badge text-bg-light border">' +
                        escapeHtml(roleLabels[m.role] ?? m.role) + '</span></td>' +
                        '<td class="text-end">' +
                        // Nút đánh dấu / gỡ tốt nghiệp (chỉ sinh viên).
                        (m.is_graduated
                            ? '<button type="button" class="btn btn-sm btn-outline-secondary me-1" ' +
                              'title="Gỡ trạng thái tốt nghiệp" ' +
                              'data-sap-confirm="Gỡ trạng thái tốt nghiệp của \'' + escapeHtml(m.full_name).replace(/'/g, '&#39;') + '\'?" ' +
                              'data-sap-confirm-title="Gỡ tốt nghiệp" ' +
                              'data-sap-confirm-ok="Gỡ tốt nghiệp" ' +
                              'data-sap-confirm-variant="warning" ' +
                              'data-sap-confirm-action="' + (membersModal?.dataset.ungraduateUrlTemplate || '')
                                .replace('__CLASS_ID__', data.classroom.id)
                                .replace('__MEMBER_ID__', m.id) + '" ' +
                              'data-sap-confirm-method="POST">' +
                              '<i class="bi bi-arrow-counterclockwise"></i></button>'
                            : '<button type="button" class="btn btn-sm btn-outline-success me-1" ' +
                              'title="Đánh dấu đã tốt nghiệp" ' +
                              'data-sap-confirm="Đánh dấu \'' + escapeHtml(m.full_name).replace(/'/g, '&#39;') + '\' đã tốt nghiệp?" ' +
                              'data-sap-confirm-title="Đánh dấu tốt nghiệp" ' +
                              'data-sap-confirm-ok="Đánh dấu tốt nghiệp" ' +
                              'data-sap-confirm-variant="success" ' +
                              'data-sap-confirm-action="' + (membersModal?.dataset.graduateUrlTemplate || '')
                                .replace('__CLASS_ID__', data.classroom.id)
                                .replace('__MEMBER_ID__', m.id) + '" ' +
                              'data-sap-confirm-method="POST">' +
                              '<i class="bi bi-mortarboard"></i></button>') +
                        '<button type="button" class="btn btn-sm btn-outline-danger" ' +
                        'title="Gỡ khỏi lớp" ' +
                        'data-sap-confirm="Gỡ \'' + escapeHtml(m.full_name).replace(/'/g, '&#39;') + '\' khỏi lớp?" ' +
                        'data-sap-confirm-title="Gỡ thành viên" ' +
                        'data-sap-confirm-ok="Gỡ khỏi lớp" ' +
                        'data-sap-confirm-variant="danger" ' +
                        'data-sap-confirm-action="' + (membersModal?.dataset.removeUrlTemplate || '')
                            .replace('__CLASS_ID__', data.classroom.id)
                            .replace('__MEMBER_ID__', m.id) + '" ' +
                        'data-sap-confirm-method="DELETE">' +
                        '<i class="bi bi-trash"></i></button>' +
                        '</td>' +
                        '</tr>'
                    )).join('')
                    : '<tr><td colspan="5" class="text-center text-muted py-3">Lớp chưa có thành viên.</td></tr>';
            }
        };

        // Nút "Thành viên lớp" trong menu → mở modal (popup).
        document.querySelectorAll('[data-class-members]').forEach((button) => {
            button.addEventListener('click', () => {
                if (! membersModal) {
                    return;
                }

                const instance = window.bootstrap?.Modal?.getOrCreateInstance(membersModal);

                instance?.show(button);
            });
        });

        membersModal?.addEventListener('show.bs.modal', (event) => {
            const trigger = event.relatedTarget;

            if (! trigger?.dataset.classId) {
                return;
            }

            loadClassMembers(trigger.dataset.classId);
        });

        // ---------------------------------------------------------------
        // POPUP CON: THÊM SINH VIÊN
        //
        // KHÔNG dùng Bootstrap Modal cho popup con: modal lồng nhau khiến
        // Bootstrap gỡ `body.modal-open` + `scrollbar.reset()` khi đóng con
        // (trong khi modal cha còn mở) → trang bị khoá cuộn, còn backdrop đen
        // phủ lên màn hình và không bấm được gì.
        //
        // Thay vào đó popup con là overlay TỰ QUẢN LÝ (`.sap-nested-overlay`):
        // không đụng `body`, không sinh backdrop Bootstrap, luôn canh giữa.
        //
        // Modal cha được ẨN khi mở popup con (và mở lại khi đóng popup con) →
        // không còn 2 lớp backdrop chồng lên nhau, giao diện sạch.
        // ---------------------------------------------------------------

        // Đang mở popup con hay không — dùng để biết có cần mở lại modal cha.
        let addStudentOpen = false;
        let addTeacherOpen = false;

        const openAddStudentModal = () => {
            if (! addStudentModal || ! membersClassId) {
                return;
            }

            // Reset form mỗi lần mở (không giữ dữ liệu cũ).
            addStudentForm?.reset();

            // Điền lớp cố định — sinh viên sẽ ghi danh vào đúng lớp này.
            if (addStudentClassCode) addStudentClassCode.value = membersClassCode;
            if (addStudentClassNameInput) addStudentClassNameInput.value = membersClassName || '—';

            addStudentOpen = true;

            // ẨN modal cha trước → chỉ còn MỘT lớp backdrop (của overlay con),
            // không bị 2 modal chồng lên nhau.
            const parentInstance = window.bootstrap?.Modal?.getOrCreateInstance(membersModal);

            if (membersModal?.classList.contains('show')) {
                parentInstance?.hide();
            } else {
                showAddStudentOverlay();
            }
        };

        const showAddStudentOverlay = () => {
            addStudentModal?.classList.add('is-open');

            // Đưa con trỏ vào ô nhập đầu tiên cho thuận tiện.
            window.setTimeout(() => {
                addStudentForm?.querySelector('input:not([type=hidden])')?.focus();
            }, 50);
        };

        const closeAddStudentModal = () => {
            if (! addStudentModal?.classList.contains('is-open')) {
                return;
            }

            addStudentModal.classList.remove('is-open');
            addStudentOpen = false;

            // Mở lại modal cha (nếu trước đó nó đang mở).
            window.setTimeout(() => {
                const parentInstance = window.bootstrap?.Modal?.getOrCreateInstance(membersModal);

                parentInstance?.show();
            }, 120);
        };

        // ---------------------------------------------------------------
        // POPUP CON: PHÂN CÔNG GIẢNG VIÊN PHỤ TRÁCH
        // ---------------------------------------------------------------
        const openAddTeacherModal = () => {
            if (! addTeacherModal || ! membersClassId) {
                return;
            }

            addTeacherForm?.reset();

            if (addTeacherClassName) {
                addTeacherClassName.textContent = membersClassName || '—';
            }

            // Nạp danh sách ứng viên (đã lọc theo khoa của lớp + đã đủ lớp).
            if (addTeacherSelect) {
                addTeacherSelect.innerHTML = teacherCandidates.length
                    ? '<option value="">— Chọn giảng viên —</option>' + teacherCandidates.map((t) => (
                        '<option value="' + escapeHtml(t.id) + '">' +
                        escapeHtml(t.full_name) + ' (' + escapeHtml(t.member_code) + ') — ' +
                        escapeHtml(t.assigned_classes_count ?? 0) + '/' +
                        escapeHtml(t.max_classes_per_teacher ?? maxClassesPerTeacher) +
                        '</option>'
                    )).join('')
                    : '<option value="">— Không còn giảng viên khả dụng —</option>';

                addTeacherSelect.disabled = teacherCandidates.length === 0;
            }

            if (addTeacherHint) {
                addTeacherHint.textContent = teacherCandidates.length
                    ? 'Tối đa ' + maxClassesPerTeacher + ' lớp chủ nhiệm cho mỗi giảng viên, và tối đa '
                        + maxTeachersPerClass + ' giảng viên đồng chủ nhiệm cho mỗi lớp (cấu hình trong Cài đặt tổ chức). '
                        + 'Giảng viên đã đủ số lớp được loại khỏi danh sách.'
                    : 'Không còn giảng viên nào thuộc khoa của lớp và còn dưới giới hạn lớp chủ nhiệm để phân công.';
            }

            addTeacherOpen = true;

            const parentInstance = window.bootstrap?.Modal?.getOrCreateInstance(membersModal);

            if (membersModal?.classList.contains('show')) {
                parentInstance?.hide();
            } else {
                showAddTeacherOverlay();
            }
        };

        const showAddTeacherOverlay = () => {
            addTeacherModal?.classList.add('is-open');

            window.setTimeout(() => {
                addTeacherSelect?.focus();
            }, 50);
        };

        const closeAddTeacherModal = () => {
            if (! addTeacherModal?.classList.contains('is-open')) {
                return;
            }

            addTeacherModal.classList.remove('is-open');
            addTeacherOpen = false;

            window.setTimeout(() => {
                const parentInstance = window.bootstrap?.Modal?.getOrCreateInstance(membersModal);

                parentInstance?.show();
            }, 120);
        };

        // Modal cha đã ẩn xong → mới bật overlay con (tránh 2 lớp backdrop
        // cùng tồn tại trong lúc chuyển tiếp).
        membersModal?.addEventListener('hidden.bs.modal', () => {
            if (addStudentOpen) {
                showAddStudentOverlay();
            }

            if (addTeacherOpen) {
                showAddTeacherOverlay();
            }
        });

        addStudentOpenBtn?.addEventListener('click', openAddStudentModal);
        addTeacherOpenBtn?.addEventListener('click', openAddTeacherModal);

        // Bấm ra ngoài / nút đóng / phím Esc → đóng popup con.
        addStudentModal?.querySelectorAll('[data-add-student-close]').forEach((el) => {
            el.addEventListener('click', closeAddStudentModal);
        });

        addTeacherModal?.querySelectorAll('[data-add-teacher-close]').forEach((el) => {
            el.addEventListener('click', closeAddTeacherModal);
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && addStudentModal?.classList.contains('is-open')) {
                closeAddStudentModal();
            }

            if (event.key === 'Escape' && addTeacherModal?.classList.contains('is-open')) {
                closeAddTeacherModal();
            }
        });

        // ---------------------------------------------------------------
        // Xoá / đánh dấu tốt nghiệp: sau khi xác nhận thành công → làm mới
        // danh sách (KHÔNG reload trang, modal "Thành viên lớp" vẫn mở).
        // ---------------------------------------------------------------
        document.addEventListener('sap:confirmed', (event) => {
            const detail = event.detail ?? {};

            if (! detail.ok || ! membersClassId) {
                return;
            }

            // Chỉ xử lý các thao tác thuộc modal này: gỡ thành viên,
            // đánh dấu tốt nghiệp, gỡ tốt nghiệp.
            const handledTemplates = [
                membersModal?.dataset.removeUrlTemplate,
                membersModal?.dataset.graduateUrlTemplate,
                membersModal?.dataset.ungraduateUrlTemplate,
            ].filter(Boolean);

            const isHandled = handledTemplates.some((template) => {
                const base = template.split('__CLASS_ID__')[0];

                return detail.url && detail.url.includes(base);
            });

            if (! isHandled) {
                return;
            }

            loadClassMembers(membersClassId);
        });

        // Thêm SINH VIÊN vào lớp (không rời trang) — dùng lại form của
        // trang "Tài khoản" nên có đủ: mã, họ tên, email, ngày sinh, khoa…
        addStudentForm?.addEventListener('submit', async (event) => {
            event.preventDefault();

            if (! membersClassId) {
                return;
            }

            const form = event.currentTarget;
            const payload = Object.fromEntries(new FormData(form).entries());

            // Bỏ trống → không gửi (server coi như null).
            Object.keys(payload).forEach((key) => {
                if (payload[key] === '') {
                    delete payload[key];
                }
            });

            const url = (addStudentModal?.dataset.addStudentUrlTemplate
                || membersModal?.dataset.addStudentUrlTemplate || '')
                .replace('__CLASS_ID__', membersClassId);

            if (addStudentSubmit) {
                addStudentSubmit.disabled = true;
                addStudentSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Đang thêm...';
            }

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.head.querySelector('meta[name="csrf-token"]')?.content ?? '',
                    },
                    body: JSON.stringify(payload),
                });

                const result = await response.json().catch(() => ({}));

                if (! response.ok) {
                    throw new Error(result.message ?? 'Không thêm được sinh viên.');
                }

                window.sapToast?.(result.message ?? 'Đã thêm sinh viên vào lớp.', 'success');

                // Hiện mật khẩu đăng nhập ban đầu (được sinh từ ngày sinh).
                if (result.temporary_password) {
                    const info = result.temporary_password;

                    window.sapToast?.(
                        'Tài khoản "' + info.name + '": ' + info.email + ' / mật khẩu ' + info.password,
                        'info',
                        12000
                    );
                }

                await loadClassMembers(membersClassId);

                closeAddStudentModal();
            } catch (error) {
                window.sapToast?.(error.message ?? 'Không thêm được {{ strtolower($vertical->studentLabel ?? 'sinh viên') }}.', 'error');

                if (addStudentSubmit) {
                    addStudentSubmit.disabled = false;
                    addStudentSubmit.innerHTML = '<i class="bi bi-check-lg me-1"></i>Thêm {{ strtolower($vertical->studentLabel ?? 'sinh viên') }}';
                }
            }
        });

        // ---------------------------------------------------------------
        // Phân công GIẢNG VIÊN PHỤ TRÁCH cho lớp (không rời trang).
        // ---------------------------------------------------------------
        addTeacherForm?.addEventListener('submit', async (event) => {
            event.preventDefault();

            if (! membersClassId) {
                return;
            }

            const payload = Object.fromEntries(new FormData(event.currentTarget).entries());

            if (! payload.member_id) {
                window.sapToast?.('Vui lòng chọn giảng viên đồng chủ nhiệm.', 'warning');

                return;
            }

            const url = (addTeacherModal?.dataset.assignTeacherUrlTemplate
                || membersModal?.dataset.assignTeacherUrlTemplate || '')
                .replace('__CLASS_ID__', membersClassId);

            if (addTeacherSubmit) {
                addTeacherSubmit.disabled = true;
                addTeacherSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Đang phân công...';
            }

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.head.querySelector('meta[name="csrf-token"]')?.content ?? '',
                    },
                    body: JSON.stringify(payload),
                });

                const result = await response.json().catch(() => ({}));

                if (! response.ok) {
                    throw new Error(result.message ?? 'Không thêm được giảng viên đồng chủ nhiệm.');
                }

                window.sapToast?.(result.message ?? 'Đã thêm giảng viên đồng chủ nhiệm cho lớp.', 'success');

                await loadClassMembers(membersClassId);

                closeAddTeacherModal();
            } catch (error) {
                window.sapToast?.(error.message ?? 'Không thêm được giảng viên đồng chủ nhiệm.', 'error');

                if (addTeacherSubmit) {
                    addTeacherSubmit.disabled = false;
                    addTeacherSubmit.innerHTML = '<i class="bi bi-check-lg me-1"></i>Thêm';
                }
            }
        });
    </script>
@endpush
