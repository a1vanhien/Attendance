@extends('layouts.app')

@section('title', 'Khóa học của tôi')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Khóa học của tôi</h1>
            <p class="text-muted small mb-0">
                Mỗi khóa học gom sinh viên từ nhiều lớp học khác nhau — phiên điểm danh được mở ngay từ khóa học.
            </p>
        </div>

        <button type="button" class="btn btn-primary btn-sm"
                data-bs-toggle="modal"
                data-bs-target="#sap-teaching-course-modal">
            <i class="bi bi-plus-lg me-1"></i>Tạo khóa học
        </button>
    </div>

    <div class="sap-card">
        <div class="sap-card-header">
            <form method="GET" class="row g-2 flex-grow-1" style="max-width: 720px;">
                <div class="col-md-7">
                    <input type="search" name="search" value="{{ request('search') }}"
                           class="form-control form-control-sm" placeholder="Tìm theo tên hoặc mã khóa học...">
                </div>
                <div class="col-md-3">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Tất cả trạng thái</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>
                                {{ \App\Models\TeachingCourse::statusLabel($status) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <button class="btn btn-sm btn-primary w-100" type="submit">
                        <i class="bi bi-funnel me-1"></i>Lọc
                    </button>
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Mã</th>
                        <th>Tên khóa học</th>
                        <th>Học kỳ</th>
                        <th>Năm học</th>
                        <th>Giảng viên</th>
                        <th>Số sinh viên</th>
                        <th>Phiên điểm danh</th>
                        <th>Trạng thái</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($courses as $course)
                        <tr>
                            <td><code class="small">{{ $course->code }}</code></td>
                            <td>
                                <a href="{{ route('organization.teaching-courses.show', $course) }}"
                                   class="fw-medium text-decoration-none">{{ $course->name }}</a>
                            </td>
                            <td class="small text-muted">{{ $course->term ?? '—' }}</td>
                            <td class="small text-muted">{{ $course->academic_year ?? '—' }}</td>
                            <td class="small text-muted">{{ $course->teacher?->full_name ?? '—' }}</td>
                            <td>
                                <span class="badge text-bg-light border">{{ $course->members()->count() }}</span>
                            </td>
                            <td>
                                <span class="badge text-bg-light border">{{ $course->sessions()->count() }}</span>
                            </td>
                            <td>
                                @php
                                    $tone = match ($course->status) {
                                        'active' => 'text-bg-success',
                                        'planning' => 'text-bg-info',
                                        'finished' => 'text-bg-primary',
                                        'archived' => 'text-bg-secondary',
                                        default => 'text-bg-secondary',
                                    };
                                @endphp
                                <span class="badge {{ $tone }}">{{ \App\Models\TeachingCourse::statusLabel($course->status) }}</span>
                            </td>
                            <td class="text-end">
                                <x-action-menu id="teaching-course-{{ $course->id }}">
                                    <a class="dropdown-item"
                                       href="{{ route('organization.teaching-courses.show', $course) }}">
                                        <i class="bi bi-eye me-2"></i>Chi tiết
                                    </a>

                                    {{-- Sửa: mở POPUP (modal) — không rời trang danh sách. --}}
                                    <button class="dropdown-item" type="button"
                                            data-teaching-course-edit
                                            data-course="{{ json_encode([
                                                'id' => $course->id,
                                                'code' => $course->code,
                                                'name' => $course->name,
                                                'term' => $course->term,
                                                'academic_year' => $course->academic_year,
                                                'status' => $course->status,
                                            ], JSON_HEX_APOS | JSON_HEX_QUOT) }}">
                                        <i class="bi bi-pencil me-2"></i>Sửa
                                    </button>
                                </x-action-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">
                                Chưa có khóa học nào. Bấm <strong>Tạo khóa học</strong> để bắt đầu.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($courses->hasPages())
            <div class="sap-card-body border-top">
                {{ $courses->links() }}
            </div>
        @endif
    </div>

    {{-- ============ MODAL: TẠO / SỬA KHÓA HỌC (POPUP) ============ --}}
    @include('organization.teaching-courses.partials.form-modal')
@endsection

@push('scripts')
    <script type="module">
        // ---------------------------------------------------------------
        // MODAL TẠO / SỬA KHÓA HỌC GIẢNG DẠY (POPUP)
        // ---------------------------------------------------------------
        const tcModal = document.getElementById('sap-teaching-course-modal');
        const tcForm = document.getElementById('sap-teaching-course-form');
        const tcTitle = document.getElementById('sap-teaching-course-modal-label');
        const tcSubmit = document.getElementById('sap-teaching-course-submit');
        const tcMethodEl = document.getElementById('sap-teaching-course-method');

        const tcCodeEl = document.getElementById('mf_tc_code');
        const tcNameEl = document.getElementById('mf_tc_name');
        const tcTermEl = document.getElementById('mf_tc_term');
        const tcYearEl = document.getElementById('mf_tc_year');
        const tcStatusEl = document.getElementById('mf_tc_status');
        const tcClassesEl = document.getElementById('mf_tc_classes');

        const resetTcForm = () => {
            if (tcForm) {
                // KHÔNG dùng `form.reset()`: sau khi gán `_method = PUT`, thuộc tính
                // `value` của input ẩn cũng bị đổi → `reset()` sẽ khôi phục "PUT".
                tcForm.action = tcModal?.dataset.storeUrl || '';
            }

            if (tcMethodEl) tcMethodEl.value = '';
            if (tcCodeEl) tcCodeEl.value = '';
            if (tcNameEl) tcNameEl.value = '';
            if (tcTermEl) tcTermEl.value = '';
            if (tcYearEl) tcYearEl.value = '';
            if (tcStatusEl) tcStatusEl.value = 'active';
            if (tcClassesEl) {
                Array.from(tcClassesEl.options).forEach((option) => { option.selected = false; });
            }

            if (tcTitle) tcTitle.textContent = 'Tạo khóa học';
            if (tcSubmit) tcSubmit.innerHTML = '<i class="bi bi-check-lg me-1"></i>Tạo khóa học';
        };

        // Nút "Sửa" trong menu → mở modal (popup) thay vì rời trang.
        document.querySelectorAll('[data-teaching-course-edit]').forEach((button) => {
            button.addEventListener('click', () => {
                if (! tcModal) {
                    return;
                }

                const instance = window.bootstrap?.Modal?.getOrCreateInstance(tcModal);

                instance?.show(button);
            });
        });

        tcModal?.addEventListener('show.bs.modal', (event) => {
            const trigger = event.relatedTarget;

            resetTcForm();

            if (! trigger?.dataset.course) {
                return;
            }

            let data;

            try {
                data = JSON.parse(trigger.dataset.course);
            } catch (error) {
                return;
            }

            const template = tcModal.dataset.updateUrlTemplate || '';

            if (tcForm) {
                tcForm.action = template.replace('__COURSE_ID__', data.id);
            }

            if (tcMethodEl) tcMethodEl.value = 'PUT';
            if (tcCodeEl) tcCodeEl.value = data.code ?? '';
            if (tcNameEl) tcNameEl.value = data.name ?? '';
            if (tcTermEl) tcTermEl.value = data.term ?? '';
            if (tcYearEl) tcYearEl.value = data.academic_year ?? '';
            if (tcStatusEl) tcStatusEl.value = data.status ?? 'active';

            if (tcTitle) tcTitle.textContent = 'Sửa khóa học — ' + (data.name ?? '');
            if (tcSubmit) tcSubmit.innerHTML = '<i class="bi bi-check-lg me-1"></i>Lưu thay đổi';
        });
    </script>
@endpush
