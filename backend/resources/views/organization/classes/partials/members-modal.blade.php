{{--
    Modal "Thành viên lớp" — mở từ danh sách lớp (tab "Lớp").

    Dữ liệu được nạp bằng JSON từ `organization.classes.members.data` nên
    không phải rời trang danh sách.

    CÓ 2 MODAL:
      1. `#sap-class-members-modal`      — danh sách thành viên (rộng, `modal-xl`).
      2. `#sap-class-add-student-modal`  — form "Thêm sinh viên" (popup con).

    FORM THÊM SINH VIÊN dùng lại đúng form của trang "Tài khoản"
    (`organization.members.partials.form-fields`) → không viết trùng logic,
    và hỗ trợ đầy đủ: mã, họ tên, email, ngày sinh, giới tính, khoa…
--}}
<div class="modal fade" id="sap-class-members-modal" tabindex="-1" aria-hidden="true"
     aria-labelledby="sap-class-members-modal-label"
     data-url-template="{{ route('organization.classes.members.data', ['classroom' => '__CLASS_ID__']) }}"
     data-add-student-url-template="{{ route('organization.classes.students.add', ['classroom' => '__CLASS_ID__']) }}"
     data-assign-teacher-url-template="{{ route('organization.classes.teachers.assign', ['classroom' => '__CLASS_ID__']) }}"
     data-remove-url-template="{{ route('organization.classes.members.remove', ['classroom' => '__CLASS_ID__', 'member' => '__MEMBER_ID__']) }}"
    data-graduate-url-template="{{ route('organization.classes.members.graduate', ['classroom' => '__CLASS_ID__', 'member' => '__MEMBER_ID__']) }}"
    data-ungraduate-url-template="{{ route('organization.classes.members.ungraduate', ['classroom' => '__CLASS_ID__', 'member' => '__MEMBER_ID__']) }}">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="sap-class-members-modal-label">
                    <i class="bi bi-people me-1"></i>Thành viên lớp
                    <span class="text-muted small fw-normal" id="sap-class-members-title"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>

            <div class="modal-body">
                <div class="text-center py-4" id="sap-class-members-loading">
                    <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                    <span class="text-muted small ms-2">Đang tải thành viên…</span>
                </div>

                <div id="sap-class-members-content" class="d-none">
                    {{-- Giáo viên đồng chủ nhiệm --}}
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                        <h6 class="small fw-semibold mb-0">
                            <i class="bi bi-person-badge me-1"></i><span id="sap-class-members-teacher-label">{{ $vertical->teacherLabel ?? 'Giáo viên' }}</span> đồng chủ nhiệm
                        </h6>

                        {{-- Nút thêm giảng viên đồng chủ nhiệm (ẩn khi lớp đã đủ). --}}
                        <button type="button" class="btn btn-outline-primary btn-sm"
                                id="sap-class-add-teacher-open">
                            <i class="bi bi-person-plus me-1"></i>Thêm {{ strtolower($vertical->teacherLabel ?? 'giảng viên') }}
                        </button>
                    </div>

                    <div id="sap-class-members-teachers" class="mb-3"></div>

                    {{-- Thành viên trong lớp --}}
                    <h6 class="small fw-semibold mb-2">
                        <i class="bi bi-person-lines-fill me-1"></i>{{ $vertical->studentLabel ?? 'Sinh viên' }} trong lớp
                        <span class="badge text-bg-light border" id="sap-class-members-count">0</span>
                    </h6>

                    <div class="table-responsive mb-3">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Mã</th>
                                    <th>Họ tên</th>
                                    <th>Đơn vị</th>
                                    <th>Vai trò</th>
                                    <th class="text-end">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody id="sap-class-members-rows"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                {{-- Nút DUY NHẤT để thêm sinh viên → mở popup con. --}}
                <button type="button" class="btn btn-primary btn-sm" id="sap-class-add-student-open">
                    <i class="bi bi-person-plus me-1"></i>Thêm {{ strtolower($vertical->studentLabel ?? 'sinh viên') }}
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

{{--
    POPUP CON — form "Thêm sinh viên" vào lớp.

    LỖI CŨ: popup con dùng `bootstrap.Modal` LỒNG nhau với modal cha. Khi
    đóng popup con, Bootstrap gỡ `body.modal-open` và gọi `scrollbar.reset()`,
    trong khi modal cha vẫn đang mở → trang bị khoá cuộn, còn sót backdrop
    đen phủ lên toàn màn hình và không bấm được gì. Ngoài ra Bootstrap tự
    cuộn container `.modal` khi focus → popup bị "lệch" lên trên.

    Sửa: popup con KHÔNG dùng Bootstrap Modal nữa mà là overlay tự quản lý
    (div thường + CSS). Nhờ vậy:
      - không tranh chấp `body.modal-open` / scrollbar với modal cha;
      - không sinh backdrop riêng, không cần kéo z-index;
      - luôn canh giữa theo viewport → không bị "lệch".

    Xem `openAddStudentModal()` / `closeAddStudentModal()` trong
    `resources/views/organization/classes/index.blade.php`.
--}}
<div class="sap-nested-overlay" id="sap-class-add-student-modal"
     data-add-student-url-template="{{ route('organization.classes.students.add', ['classroom' => '__CLASS_ID__']) }}">
    <div class="sap-nested-overlay__backdrop" data-add-student-close></div>

    <div class="sap-nested-overlay__panel" role="dialog" aria-modal="true"
         aria-labelledby="sap-class-add-student-modal-label">
        <div class="modal-content">
            <form method="POST" id="sap-class-add-student-form"
                  action="{{ route('organization.classes.students.add', ['classroom' => '__CLASS_ID__']) }}">
                @csrf

                {{-- Vai trò CỐ ĐỊNH = sinh viên; nhóm tab = "students" để
                     server quyết định vai trò (không tin input tùy tiện).
                     `role` đã có trong `form-fields`. --}}
                <input type="hidden" name="group" value="students">

                <div class="modal-header">
                    <h5 class="modal-title" id="sap-class-add-student-modal-label">
                        <i class="bi bi-person-plus me-1"></i>Thêm {{ strtolower($vertical->studentLabel ?? 'sinh viên') }} vào lớp
                    </h5>
                    <button type="button" class="btn-close" data-add-student-close aria-label="Đóng"></button>
                </div>

                <div class="modal-body">
                    @include('organization.members.partials.form-fields', [
                        'member' => null,
                        'fixedRoleSlug' => 'student',
                        'currentKind' => 'student',
                        'entityLabel' => $vertical->studentLabel ?? 'Sinh viên',
                        'teacherLabel' => $vertical->teacherLabel ?? 'Giảng viên',
                        'studentLabel' => $vertical->studentLabel ?? 'Sinh viên',
                        'departments' => $memberDepartments ?? $departments,
                        // KHÔNG cho chọn khoa — khoa tự động theo khoa của lớp
                        // (server gán khi tạo sinh viên).
                        'departmentField' => false,
                        'classes' => collect(),
                        'maxClassesPerTeacher' => 1,
                        // Lớp CỐ ĐỊNH — sinh viên sẽ được ghi danh vào đúng
                        // lớp đang mở (mỗi sinh viên chỉ thuộc 1 lớp).
                        'classMode' => 'fixed',
                        'fixedClasses' => [],
                    ])
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-add-student-close>Huỷ</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="sap-class-add-student-submit">
                        <i class="bi bi-check-lg me-1"></i>Thêm {{ strtolower($vertical->studentLabel ?? 'sinh viên') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{--
    POPUP CON — phân công GIÁNG VIÊN PHỤ TRÁCH cho lớp.

    Dùng overlay tự quản lý (`.sap-nested-overlay`) giống popup "Thêm sinh viên"
    để không đụng `body.modal-open` / backdrop của modal cha.

    Danh sách ứng viên được nạp từ JSON `teacher_candidates` (đã lọc theo khoa
    của lớp và giới hạn số lớp phụ trách).
--}}
<div class="sap-nested-overlay" id="sap-class-add-teacher-modal"
     data-assign-teacher-url-template="{{ route('organization.classes.teachers.assign', ['classroom' => '__CLASS_ID__']) }}">
    <div class="sap-nested-overlay__backdrop" data-add-teacher-close></div>

    <div class="sap-nested-overlay__panel" role="dialog" aria-modal="true"
         aria-labelledby="sap-class-add-teacher-modal-label">
        <div class="modal-content">
            <form method="POST" id="sap-class-add-teacher-form">
                @csrf

                <div class="modal-header">
                    <h5 class="modal-title" id="sap-class-add-teacher-modal-label">
                        <i class="bi bi-person-badge me-1"></i>Thêm {{ strtolower($vertical->teacherLabel ?? 'giảng viên') }} đồng chủ nhiệm
                    </h5>
                    <button type="button" class="btn-close" data-add-teacher-close aria-label="Đóng"></button>
                </div>

                <div class="modal-body">
                    <p class="small text-muted">
                        Chọn {{ strtolower($vertical->teacherLabel ?? 'giảng viên') }} đồng chủ nhiệm cho lớp
                        <strong id="sap-class-add-teacher-class-name">—</strong>.
                        Chỉ {{ strtolower($vertical->teacherLabel ?? 'giảng viên') }} thuộc khoa của lớp mới được chọn.
                    </p>

                    <div class="mb-3">
                        <label for="sap-class-add-teacher-select" class="form-label small fw-medium">
                            {{ $vertical->teacherLabel ?? 'Giáo viên' }} <span class="text-danger">*</span>
                        </label>
                        <select name="member_id" id="sap-class-add-teacher-select"
                                class="form-select form-select-sm" required>
                            <option value="">— Chọn {{ strtolower($vertical->teacherLabel ?? 'giảng viên') }} —</option>
                        </select>
                        <div class="form-text" id="sap-class-add-teacher-hint"></div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-add-teacher-close>Huỷ</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="sap-class-add-teacher-submit">
                        <i class="bi bi-check-lg me-1"></i>Thêm
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

