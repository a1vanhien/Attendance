{{--
    Partial: tab "Cấu trúc" — quản lý cây đơn vị (khoa / phòng ban / bộ môn)
    + cấu hình giới hạn lớp phụ trách cho mỗi giảng viên.

    Dùng chung cho:
      - Trang đầy đủ: /organization/departments
      - Hub cài đặt:      /organization/settings?tab=structure
--}}

{{-- ================= Giới hạn lớp phụ trách cho giảng viên ================= --}}
@can('organization.settings.manage')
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
@endcan

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <p class="text-muted small mb-0">
        Cơ cấu đơn vị của tổ chức — dùng để gán thành viên & lớp vào khoa/phòng ban.
    </p>

    @can('organization.departments.manage')
        <button type="button" class="btn btn-primary btn-sm" data-department-new
                data-department-url="{{ route('organization.departments.store') }}">
            <i class="bi bi-plus-lg me-1"></i>Thêm đơn vị
        </button>
    @endcan
</div>

{{-- Form thêm / sửa đơn vị (dùng chung, hiển thị bằng modal) --}}
@can('organization.departments.manage')
    <div class="modal fade" id="sap-department-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" data-department-form>
                    @csrf
                    @include('organization.settings.partials.return-to')

                    <div class="modal-header">
                        <h5 class="modal-title" data-department-title>Thêm đơn vị mới</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-12 col-md-4">
                                <label for="department_code" class="form-label small fw-medium">
                                    Mã đơn vị <span class="text-danger">*</span>
                                </label>
                                <input type="text" name="code" id="department_code"
                                       class="form-control form-control-sm @error('code') is-invalid @enderror"
                                       required placeholder="VD: KHCN" data-department-code>
                                @error('code')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-md-8">
                                <label for="department_name" class="form-label small fw-medium">
                                    Tên đơn vị <span class="text-danger">*</span>
                                </label>
                                <input type="text" name="name" id="department_name"
                                       class="form-control form-control-sm @error('name') is-invalid @enderror"
                                       required placeholder="VD: Khoa Công nghệ thông tin" data-department-name>
                                @error('name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-md-6">
                                <label for="department_type" class="form-label small fw-medium">
                                    Loại đơn vị <span class="text-danger">*</span>
                                </label>
                                <select name="type" id="department_type"
                                        class="form-select form-select-sm @error('type') is-invalid @enderror" required
                                        data-department-type>
                                    <option value="">-- Chọn loại --</option>
                                    @foreach ($types as $type)
                                        <option value="{{ $type }}">{{ \App\Models\Department::typeLabel($type, $vertical ?? null) }}</option>
                                    @endforeach
                                </select>
                                @error('type')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-md-6">
                                <label for="department_parent" class="form-label small fw-medium">Đơn vị cha</label>
                                <select name="parent_id" id="department_parent"
                                        class="form-select form-select-sm @error('parent_id') is-invalid @enderror"
                                        data-department-parent>
                                    <option value="">— Không có (đơn vị cấp cao nhất) —</option>
                                    @foreach ($parentOptions as $option)
                                        <option value="{{ $option['id'] }}">{{ $option['name'] }} ({{ $option['code'] }})</option>
                                    @endforeach
                                </select>
                                @error('parent_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-md-4">
                                <label for="department_sort" class="form-label small fw-medium">Thứ tự hiển thị</label>
                                <input type="number" name="sort_order" id="department_sort" min="0" max="9999"
                                       class="form-control form-control-sm" value="0" data-department-sort>
                            </div>
                        </div>

                        <p class="form-text mt-3 mb-0">
                            <i class="bi bi-info-circle me-1"></i>
                            Mã đơn vị là duy nhị trong phạm vi tổ chức. Đơn vị cha không thể là
                            chính nó hoặc hậu duệ của nó.
                        </p>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Huỷ</button>
                        <button type="submit" class="btn btn-primary btn-sm" data-department-submit>
                            <i class="bi bi-check-lg me-1"></i>Lưu
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endcan

{{-- ================= Danh sách cây đơn vị ================= --}}
<div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
            <tr>
                <th style="width: 45%;">Đơn vị</th>
                <th>Mã</th>
                <th>Loại</th>
                <th class="text-center">Thành viên</th>
                <th class="text-center">Thứ tự</th>
                <th class="text-end">Thao tác</th>
            </tr>
        </thead>
        <tbody>
            @php
                $renderNodes = function ($nodes) use (&$renderNodes, $memberCounts, $types, $vertical) {
                    foreach ($nodes as $node) {
                        $department = $node['model'];
                        $depth = $node['depth'];
                        $count = $memberCounts[$department->getKey()] ?? 0;
                        yield [$department, $depth, $count];

                        if ($node['children']->isNotEmpty()) {
                            yield from $renderNodes($node['children']);
                        }
                    }
                };
            @endphp

            @forelse ($renderNodes($tree) as [$department, $depth, $count])
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2" style="padding-left: {{ $depth * 22 }}px;">
                            @if ($depth > 0)
                                <i class="bi bi-arrow-return-right text-muted small"></i>
                            @else
                                <i class="bi bi-diagram-2 text-primary"></i>
                            @endif
                            <span class="fw-medium">{{ $department->name }}</span>
                        </div>
                    </td>
                    <td><code class="small">{{ $department->code }}</code></td>
                    <td class="small text-muted">{{ \App\Models\Department::typeLabel($department->type, $vertical ?? null) }}</td>
                    <td class="text-center">
                        <span class="badge text-bg-light border">{{ $count }}</span>
                    </td>
                    <td class="text-center small text-muted">{{ $department->sort_order }}</td>
                    <td class="text-end">
                        @can('organization.departments.manage')
                            <x-action-menu id="department-{{ $department->id }}">
                                <button type="button" class="dropdown-item"
                                        data-department-edit
                                        data-id="{{ $department->getKey() }}"
                                        data-code="{{ $department->code }}"
                                        data-name="{{ $department->name }}"
                                        data-type="{{ $department->type }}"
                                        data-parent="{{ $department->parent_id ?? '' }}"
                                        data-sort="{{ $department->sort_order }}">
                                    <i class="bi bi-pencil me-2"></i>Sửa
                                </button>

                                <hr class="dropdown-divider">

                                <form method="POST"
                                      action="{{ route('organization.departments.destroy', $department) }}"
                                      onsubmit="return confirm('Xoá đơn vị \'{{ $department->name }}\'?');">
                                    @csrf
                                    @method('DELETE')
                                    <button class="dropdown-item text-danger" type="submit">
                                        <i class="bi bi-trash me-2"></i>Xoá đơn vị
                                    </button>
                                </form>
                            </x-action-menu>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center text-muted py-4">
                        Chưa có đơn vị nào.
                        @can('organization.departments.manage')
                            <span class="d-block small mt-1">
                                Bấm <strong>Thêm đơn vị</strong> để tạo khoa / phòng ban đầu tiên.
                            </span>
                        @endcan
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const modalEl = document.getElementById('sap-department-modal');

            if (! modalEl) {
                return;
            }

            const modal = window.bootstrap?.Modal?.getOrCreateInstance(modalEl);
            const form = modalEl.querySelector('[data-department-form]');
            const titleEl = modalEl.querySelector('[data-department-title]');
            const submitEl = modalEl.querySelector('[data-department-submit]');
            const codeEl = modalEl.querySelector('[data-department-code]');
            const nameEl = modalEl.querySelector('[data-department-name]');
            const typeEl = modalEl.querySelector('[data-department-type]');
            const parentEl = modalEl.querySelector('[data-department-parent]');
            const sortEl = modalEl.querySelector('[data-department-sort]');

            const storeUrl = @json(route('organization.departments.store'));
            const updateUrlTemplate = @json(route('organization.departments.update', ['department' => 0]));

            const resetForm = () => {
                form.reset();
                form.querySelectorAll('[name="_method"]').forEach((el) => el.remove());
                codeEl.value = '';
                nameEl.value = '';
                typeEl.value = '';
                parentEl.value = '';
                sortEl.value = '0';
                titleEl.textContent = 'Thêm đơn vị mới';
                submitEl.innerHTML = '<i class="bi bi-check-lg me-1"></i>Lưu';
            };

            const openModal = (data) => {
                resetForm();

                if (data) {
                    titleEl.textContent = 'Cập nhật đơn vị';
                    submitEl.innerHTML = '<i class="bi bi-check-lg me-1"></i>Lưu thay đổi';

                    form.action = updateUrlTemplate.replace(/0(\?|#|$)/, data.id + '$1');
                    form.insertAdjacentHTML(
                        'afterbegin',
                        '<input type="hidden" name="_method" value="PUT">'
                    );

                    codeEl.value = data.code ?? '';
                    nameEl.value = data.name ?? '';
                    typeEl.value = data.type ?? '';
                    parentEl.value = data.parent ?? '';
                    sortEl.value = data.sort ?? 0;
                } else {
                    form.action = storeUrl;
                }

                modal?.show();
            };

            document.querySelector('[data-department-new]')?.addEventListener('click', () => openModal(null));

            document.querySelectorAll('[data-department-edit]').forEach((button) => {
                button.addEventListener('click', () => openModal({
                    id: button.dataset.id,
                    code: button.dataset.code,
                    name: button.dataset.name,
                    type: button.dataset.type,
                    parent: button.dataset.parent,
                    sort: button.dataset.sort,
                }));
            });
        });
    </script>
@endpush
