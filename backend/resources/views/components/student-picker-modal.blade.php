{{--
    MODULE DÙNG CHUNG: Chọn sinh viên (popup).

    Dùng cho:
      - "Thêm sinh viên vào khóa học" (tab Khóa học của tôi).
      - "Danh sách tham gia" của phiên điểm danh.

    - Danh sách sinh viên lấy từ API (JSON) theo lớp mà người dùng được phép
      gom. Có tìm kiếm (họ tên / mã), lọc theo lớp và lọc theo khoa / đơn vị.
    - Sinh viên đã có sẵn sẽ bị disable (không thêm trùng).

    Tham số (component):
      - id           : tiền tố id cho các phần tử (mặc định 'sap-enroll').
      - title        : tiêu đề modal.
      - inputName    : tên field ẩn gửi đi (mặc định 'member_ids[]').
      - storeUrl     : URL submit (rỗng → lấy từ trigger).
      - availableUrl : URL API danh sách sinh viên (rỗng → lấy từ trigger).
      - submitLabel  : nhãn nút submit.
      - disabledLabel: nhãn hiển thị cho sinh viên đã có sẵn.
      - departments  : danh sách khoa / đơn vị cho dropdown lọc.
--}}
@props([
    'id' => 'sap-enroll',
    'title' => 'Thêm sinh viên vào khóa học',
    'titlePrefix' => 'Thêm sinh viên vào khóa học — ',
    'inputName' => 'member_ids[]',
    'storeUrl' => '',
    'availableUrl' => '',
    'submitLabel' => 'Thêm vào khóa học',
    'disabledLabel' => 'Đã có trong khóa',
    'departments' => [],
])

<div class="modal fade" id="{{ $id }}-modal" tabindex="-1" aria-hidden="true"
     aria-labelledby="{{ $id }}-title"
     data-available-url="{{ $availableUrl }}"
     data-store-url="{{ $storeUrl }}">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form method="POST" id="{{ $id }}-form">
                @csrf
                <div id="{{ $id }}-inputs"></div>

                <div class="modal-header">
                    <h5 class="modal-title" id="{{ $id }}-title">{{ $title }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>

                <div class="modal-body">
                    {{-- Bộ lọc + tìm kiếm --}}
                    <div class="row g-2 mb-3">
                        <div class="col-md-5">
                            <label for="{{ $id }}-search" class="form-label small fw-medium">
                                <i class="bi bi-search me-1"></i>Tìm sinh viên
                            </label>
                            <input type="search" id="{{ $id }}-search"
                                   class="form-control form-control-sm"
                                   placeholder="Họ tên hoặc mã sinh viên...">
                        </div>

                        <div class="col-md-3">
                            <label for="{{ $id }}-class-filter" class="form-label small fw-medium">
                                <i class="bi bi-people me-1"></i>Lớp
                            </label>
                            <select id="{{ $id }}-class-filter" class="form-select form-select-sm">
                                <option value="">Tất cả lớp</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label for="{{ $id }}-department-filter" class="form-label small fw-medium">
                                <i class="bi bi-diagram-3 me-1"></i>Khoa / Đơn vị
                            </label>
                            <select id="{{ $id }}-department-filter" class="form-select form-select-sm">
                                <option value="">Tất cả khoa</option>
                                @foreach ($departments as $department)
                                    <option value="{{ $department->id }}">{{ $department->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    {{-- Thanh công cụ --}}
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <span class="badge text-bg-light border" id="{{ $id }}-count">Đã chọn: 0 sinh viên</span>

                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="{{ $id }}-select-all">
                                <i class="bi bi-check2-square me-1"></i>Chọn tất cả
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="{{ $id }}-clear">
                                <i class="bi bi-x-square me-1"></i>Bỏ chọn
                            </button>
                        </div>
                    </div>

                    {{-- Danh sách sinh viên --}}
                    <div class="border rounded p-3" style="max-height: 380px; overflow-y: auto;">
                        <div id="{{ $id }}-list" class="sap-student-picker"
                             data-picker-prefix="{{ $id }}"
                             data-picker-input="{{ $inputName }}"
                             data-picker-title-prefix="{{ $titlePrefix }}"
                             data-picker-submit-label="{{ $submitLabel }}"
                             data-picker-disabled-label="{{ $disabledLabel }}">
                            <p class="text-muted small mb-0">
                                <span class="spinner-border spinner-border-sm me-1"></span>Đang tải sinh viên...
                            </p>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Huỷ</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="{{ $id }}-submit" disabled>
                        <i class="bi bi-check-lg me-1"></i>{{ $submitLabel }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@once
    @push('scripts')
        <script type="module">
            // ---------------------------------------------------------------
            // MODULE DÙNG CHUNG: chọn sinh viên trong popup
            // ---------------------------------------------------------------
            // Được khởi tạo cho MỌI popup có phần tử `.sap-student-picker`.
            document.querySelectorAll('.sap-student-picker').forEach((root) => {
                const prefix = root.dataset.pickerPrefix;

                if (! prefix) {
                    return;
                }

                const modal = document.getElementById(prefix + '-modal');
                const form = document.getElementById(prefix + '-form');
                const titleEl = document.getElementById(prefix + '-title');
                const listEl = document.getElementById(prefix + '-list');
                const inputsEl = document.getElementById(prefix + '-inputs');
                const countEl = document.getElementById(prefix + '-count');
                const searchEl = document.getElementById(prefix + '-search');
                const classFilterEl = document.getElementById(prefix + '-class-filter');
                const deptFilterEl = document.getElementById(prefix + '-department-filter');
                const submitEl = document.getElementById(prefix + '-submit');
                const inputName = root.dataset.pickerInput || 'member_ids[]';

                // member id -> thông tin sinh viên đã chọn.
                const selected = new Map();

                // Dữ liệu sinh viên tải về (dùng để render lại khi lọc).
                let cache = [];

                function syncInputs() {
                    if (! inputsEl) return;

                    inputsEl.innerHTML = '';

                    for (const student of selected.values()) {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = inputName;
                        input.value = student.id;
                        inputsEl.appendChild(input);
                    }

                    if (countEl) countEl.textContent = 'Đã chọn: ' + selected.size + ' sinh viên';
                    if (submitEl) submitEl.disabled = selected.size === 0;
                }

                function bindCheckboxes() {
                    listEl?.querySelectorAll('input[type=checkbox]').forEach((checkbox) => {
                        checkbox.addEventListener('change', () => {
                            const id = Number(checkbox.value);

                            if (checkbox.checked) {
                                const student = cache.find((s) => s.id === id);
                                selected.set(id, student ?? { id });
                            } else {
                                selected.delete(id);
                            }

                            syncInputs();
                        });
                    });
                }

                function render() {
                    if (! listEl) return;

                    if (cache.length === 0) {
                        listEl.innerHTML = '<p class="text-muted small mb-0">Không có sinh viên phù hợp.</p>';
                        return;
                    }

                    const search = (searchEl?.value ?? '').trim().toLowerCase();
                    const classId = classFilterEl?.value ?? '';
                    const deptId = deptFilterEl?.value ?? '';

                    let html = '';
                    let visible = 0;

                    for (const student of cache) {
                        if (classId !== '' && String(student.class_id) !== String(classId)) {
                            continue;
                        }

                        if (deptId !== '' && String(student.department_id ?? '') !== String(deptId)) {
                            continue;
                        }

                        const haystack = (student.full_name + ' ' + (student.member_code ?? '')).toLowerCase();

                        if (search !== '' && ! haystack.includes(search)) {
                            continue;
                        }

                        visible++;

                        const checked = selected.has(student.id) ? ' checked' : '';
                        const disabled = student.in_scope ? ' disabled' : '';
                        const note = student.in_scope
                            ? ' <span class="badge text-bg-light border">' + (root.dataset.pickerDisabledLabel || 'Đã có') + '</span>'
                            : '';
                        html += '<div class="form-check">' +
                            '<input class="form-check-input" type="checkbox" value="' + student.id + '"' +
                            ' id="' + prefix + '-student-' + student.id + '"' + checked + disabled + '>' +
                            '<label class="form-check-label" for="' + prefix + '-student-' + student.id + '">' +
                            student.full_name +
                            (student.member_code ? ' <span class="text-muted">(' + student.member_code + ')</span>' : '') +
                            note +
                            '</label></div>';
                    }

                    if (visible === 0) {
                        listEl.innerHTML = '<p class="text-muted small mb-0">Không có sinh viên phù hợp với bộ lọc.</p>';
                        return;
                    }

                    listEl.innerHTML = html;
                    bindCheckboxes();
                }

                async function load() {
                    const base = modal?.dataset.availableUrl ?? '';
                    const url = new URL(base, window.location.origin);

                    const search = (searchEl?.value ?? '').trim();
                    const classId = classFilterEl?.value ?? '';
                    const deptId = deptFilterEl?.value ?? '';

                    if (search !== '') url.searchParams.set('search', search);
                    if (classId !== '') url.searchParams.set('class_id', classId);
                    if (deptId !== '') url.searchParams.set('department_id', deptId);

                    if (listEl) {
                        listEl.innerHTML = '<p class="text-muted small mb-0"><span class="spinner-border spinner-border-sm me-1"></span>Đang tải sinh viên...</p>';
                    }

                    try {
                        const response = await fetch(url, { headers: { Accept: 'application/json' } });

                        if (! response.ok) {
                            throw new Error('Không tải được danh sách sinh viên.');
                        }

                        const payload = await response.json();

                        cache = payload.students ?? [];

                        // Nạp danh sách lớp cho bộ lọc.
                        if (classFilterEl && classFilterEl.options.length <= 1) {
                            for (const classroom of payload.classes ?? []) {
                                const option = document.createElement('option');
                                option.value = classroom.id;
                                option.textContent = classroom.name;
                                classFilterEl.appendChild(option);
                            }
                        }

                        render();
                    } catch (error) {
                        if (listEl) {
                            listEl.innerHTML = '<p class="text-danger small mb-0">' +
                                (error?.message ?? 'Không tải được danh sách sinh viên.') + '</p>';
                        }
                    }
                }

                // Mở popup: nạp danh sách sinh viên.
                modal?.addEventListener('show.bs.modal', (event) => {
                    const trigger = event.relatedTarget;

                    selected.clear();
                    syncInputs();

                    if (! trigger?.dataset.enrollUrl) {
                        return;
                    }

                    modal.dataset.availableUrl = trigger.dataset.enrollUrl;
                    modal.dataset.storeUrl = trigger.dataset.enrollStoreUrl ?? '';

                    // Chế độ "pick": chỉ chọn, không submit — kết quả được
                    // phát qua event `sap:students-selected`.
                    const pickMode = trigger.dataset.pickerMode === 'pick';

                    if (form) {
                        form.action = pickMode ? '' : (trigger.dataset.enrollStoreUrl ?? '');
                    }

                    if (submitEl) {
                        submitEl.dataset.pickMode = pickMode ? '1' : '';
                        submitEl.innerHTML = pickMode
                            ? '<i class="bi bi-check-lg me-1"></i>Dùng danh sách này'
                            : '<i class="bi bi-check-lg me-1"></i>' + (root.dataset.pickerSubmitLabel || 'Thêm');
                    }

                    if (titleEl) {
                        titleEl.textContent = (root.dataset.pickerTitlePrefix || 'Chọn sinh viên — ')
                            + (trigger.dataset.enrollCourseName ?? '');
                    }

                    load();
                });

                // Lọc -> tải lại từ server (không tải cả danh sách lớn về client).
                classFilterEl?.addEventListener('change', load);
                deptFilterEl?.addEventListener('change', load);

                // Tìm kiếm -> lọc client-side trong danh sách đã tải.
                searchEl?.addEventListener('input', render);

                // Chọn tất cả những sinh viên đang hiển thị.
                document.getElementById(prefix + '-select-all')?.addEventListener('click', () => {
                    listEl?.querySelectorAll('input[type=checkbox]:not(:disabled)').forEach((checkbox) => {
                        if (checkbox.hidden) {
                            return;
                        }

                        if (! checkbox.checked) {
                            checkbox.checked = true;
                            checkbox.dispatchEvent(new Event('change'));
                        }
                    });
                });

                // Bỏ chọn tất cả.
                document.getElementById(prefix + '-clear')?.addEventListener('click', () => {
                    selected.clear();
                    syncInputs();

                    listEl?.querySelectorAll('input[type=checkbox]').forEach((checkbox) => {
                        checkbox.checked = false;
                    });
                });

                // Submit:
                //   - chế độ thường  -> POST form tới `storeUrl` (ghi thẳng).
                //   - chế độ "pick" -> phát event `sap:students-selected` để
                //     form cha nhận danh sách, KHÔNG gửi request.
                form?.addEventListener('submit', (event) => {
                    if (submitEl?.dataset.pickMode !== '1') {
                        return;
                    }

                    event.preventDefault();

                    const students = Array.from(selected.values());

                    window.dispatchEvent(new CustomEvent('sap:students-selected', {
                        detail: {
                            students,
                            source: prefix,
                        },
                    }));

                    window.bootstrap?.Modal?.getOrCreateInstance(modal)?.hide();
                });
            });
        </script>
    @endpush
@endonce
