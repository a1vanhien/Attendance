@extends('layouts.app')

@section('title', $vertical->courseLabel ?? 'Khóa học / Môn học')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">{{ $vertical->courseLabel ?? 'Khóa học & Môn học' }}</h1>
            <p class="text-muted small mb-0">Danh mục {{ strtolower($vertical->courseLabel ?? 'khóa học') }} của {{ $organization->name }}.</p>
        </div>

        @can('organization.courses.manage')
            <button type="button" class="btn btn-primary btn-sm"
                    data-bs-toggle="modal"
                    data-bs-target="#sap-course-modal">
                <i class="bi bi-plus-lg me-1"></i>Thêm {{ strtolower($vertical->courseLabel ?? 'khóa học') }}
            </button>
        @endcan
    </div>

    <div class="sap-card">
        <div class="sap-card-header sap-list-filter">
            <form method="GET" class="row g-2 flex-grow-1" style="max-width: 720px;" data-list-filter>
                <div class="col-md-4">
                    <input type="search" name="search" value="{{ request('search') }}"
                           class="form-control form-control-sm" placeholder="Tìm tên hoặc mã...">
                </div>
                <div class="col-md-3">
                    <select name="type" class="form-select form-select-sm">
                        <option value="">Tất cả loại</option>
                        @foreach ($types as $type)
                            <option value="{{ $type }}" @selected(request('type') === $type)>
                                {{ \App\Models\Course::typeLabel($type, $vertical ?? null) }}
                            </option>
                        @endforeach
                    </select>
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
                    <button class="btn btn-sm btn-primary w-100" type="submit">
                        <i class="bi bi-funnel"></i> Lọc
                    </button>
                </div>
            </form>
        </div>

        <div class="table-responsive" data-live-search>
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Mã</th>
                        <th>Tên khóa học</th>
                        <th>Loại</th>
                        <th>Đơn vị</th>
                        <th class="text-center">Tín chỉ</th>
                        <th class="text-center">Trạng thái</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($courses as $course)
                        <tr>
                            <td><code class="small">{{ $course->code }}</code></td>
                            <td>
                                <span class="fw-medium">{{ $course->name }}</span>
                                @if ($course->description)
                                    <small class="text-muted d-block">{{ \Illuminate\Support\Str::limit($course->description, 70) }}</small>
                                @endif
                            </td>
                            <td class="small">{{ \App\Models\Course::typeLabel($course->type, $vertical ?? null) }}</td>
                            <td class="small text-muted">{{ $course->department?->name ?? '—' }}</td>
                            <td class="text-center small">{{ $course->credit_hours ?? '—' }}</td>
                            <td class="text-center">
                                <span class="badge {{ $course->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">
                                    {{ $course->is_active ? 'Hoạt động' : 'Tạm ẩn' }}
                                </span>
                            </td>
                            <td class="text-end">
                                <x-action-menu id="course-{{ $course->id }}">
                                    @can('organization.courses.manage')
                                        {{-- Sửa: mở POPUP (modal) — không rời trang danh sách. --}}
                                        <button class="dropdown-item" type="button"
                                                data-course-edit
                                                data-course="{{ json_encode([
                                                    'id' => $course->id,
                                                    'code' => $course->code,
                                                    'name' => $course->name,
                                                    'type' => $course->type,
                                                    'department_id' => $course->department_id,
                                                    'credit_hours' => $course->credit_hours,
                                                    'description' => $course->description,
                                                    'is_active' => $course->is_active,
                                                ], JSON_HEX_APOS | JSON_HEX_QUOT) }}">
                                            <i class="bi bi-pencil me-2"></i>Sửa
                                        </button>

                                        <hr class="dropdown-divider">

                                        <form method="POST" action="{{ route('organization.courses.destroy', $course) }}"
                                              data-sap-confirm="Xoá khóa học '{{ $course->name }}'?"
                                              data-sap-confirm-title="Xoá khóa học"
                                              data-sap-confirm-ok="Xoá khóa học"
                                              data-sap-confirm-variant="danger">
                                            @csrf
                                            @method('DELETE')
                                            <button class="dropdown-item text-danger" type="submit">
                                                <i class="bi bi-trash me-2"></i>Xoá khóa học
                                            </button>
                                        </form>
                                    @endcan
                                </x-action-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-0 border-0">
                                <x-empty-state :message="'Chưa có khóa học nào.'" icon="bi-journal-richtext" :colspan="7" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($courses instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $courses->hasPages())
            <div class="sap-card-body border-top">
                @if ($courses instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                    {{ $courses->links() }}
                @endif
            </div>
        @endif
    </div>

    @can('organization.courses.manage')
        {{-- ============ MODAL: THÊM / SỬA KHÓA HỌC (POPUP) ============ --}}
        @include('organization.courses.partials.form-modal')
    @endcan
@endsection

@push('scripts')
    <script type="module">
        // ---------------------------------------------------------------
        // MODAL THÊM / SỬA KHÓA HỌC (POPUP)
        // ---------------------------------------------------------------
        const courseModal = document.getElementById('sap-course-modal');
        const courseForm = document.getElementById('sap-course-form');
        const courseTitle = document.getElementById('sap-course-modal-label');
        const courseSubmit = document.getElementById('sap-course-submit');
        const courseMethodEl = document.getElementById('sap-course-method');

        const courseCodeEl = document.getElementById('mf_course_code');
        const courseNameEl = document.getElementById('mf_course_name');
        const courseTypeEl = document.getElementById('mf_course_type');
        const courseDeptEl = document.getElementById('mf_course_department');
        const courseCreditEl = document.getElementById('mf_course_credit');
        const courseDescEl = document.getElementById('mf_course_description');
        const courseActiveEl = document.getElementById('mf_course_is_active');

        const resetCourseForm = () => {
            if (courseForm) {
                // KHÔNG dùng `form.reset()`: sau khi gán `_method = PUT`, thuộc tính
                // `value` của input ẩn cũng bị đổi → `reset()` sẽ khôi phục "PUT".
                // Thay vào đó mình gán từng trường bên dưới.
                courseForm.action = courseModal?.dataset.storeUrl || '';
            }

            if (courseMethodEl) courseMethodEl.value = '';
            if (courseCodeEl) courseCodeEl.value = '';
            if (courseNameEl) courseNameEl.value = '';
            if (courseTypeEl) courseTypeEl.value = '';
            if (courseDeptEl) courseDeptEl.value = '';
            if (courseCreditEl) courseCreditEl.value = '';
            if (courseDescEl) courseDescEl.value = '';
            if (courseActiveEl) courseActiveEl.checked = true;

            if (courseTitle) courseTitle.textContent = 'Thêm khóa học';
            if (courseSubmit) courseSubmit.innerHTML = '<i class="bi bi-check-lg me-1"></i>Thêm khóa học';
        };

        // Nút "Sửa" trong menu → mở modal (popup) thay vì rời trang.
        document.querySelectorAll('[data-course-edit]').forEach((button) => {
            button.addEventListener('click', () => {
                if (! courseModal) {
                    return;
                }

                const instance = window.bootstrap?.Modal?.getOrCreateInstance(courseModal);

                instance?.show(button);
            });
        });

        courseModal?.addEventListener('show.bs.modal', (event) => {
            const trigger = event.relatedTarget;

            resetCourseForm();

            if (! trigger?.dataset.course) {
                return;
            }

            let data;

            try {
                data = JSON.parse(trigger.dataset.course);
            } catch (error) {
                return;
            }

            const template = courseModal.dataset.updateUrlTemplate || '';

            if (courseForm) {
                courseForm.action = template.replace('__COURSE_ID__', data.id);
            }

            if (courseMethodEl) courseMethodEl.value = 'PUT';
            if (courseCodeEl) courseCodeEl.value = data.code ?? '';
            if (courseNameEl) courseNameEl.value = data.name ?? '';
            if (courseTypeEl) courseTypeEl.value = data.type ?? '';
            if (courseDeptEl) courseDeptEl.value = data.department_id ?? '';
            if (courseCreditEl) courseCreditEl.value = data.credit_hours ?? '';
            if (courseDescEl) courseDescEl.value = data.description ?? '';
            if (courseActiveEl) courseActiveEl.checked = data.is_active ? true : false;

            if (courseTitle) courseTitle.textContent = 'Sửa khóa học — ' + (data.name ?? '');
            if (courseSubmit) courseSubmit.innerHTML = '<i class="bi bi-check-lg me-1"></i>Lưu thay đổi';
        });
    </script>
@endpush
