@extends('layouts.app')

@section('title', 'Khóa')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Khóa</h1>
            <p class="text-muted small mb-0">
                Khóa học (chương trình đào tạo) của <strong>{{ $organization->name }}</strong>.
            </p>
        </div>

        @can('organization.courses.manage')
            <button type="button" class="btn btn-primary btn-sm"
                    data-bs-toggle="modal"
                    data-bs-target="#sap-program-modal">
                <i class="bi bi-plus-lg me-1"></i>Thêm khóa
            </button>
        @endcan
    </div>

    <div class="sap-card">
        <div class="sap-card-header sap-list-filter">
            <form method="GET" class="row g-2 flex-grow-1" style="max-width: 560px;" data-list-filter>
                <div class="col-md-6">
                    <input type="search" name="search" value="{{ request('search') }}"
                           class="form-control form-control-sm" placeholder="Tìm tên khóa...">
                </div>
                <div class="col-md-4">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Tất cả</option>
                        <option value="active" @selected(request('status') === 'active')>Đang diễn ra</option>
                        <option value="ended" @selected(request('status') === 'ended')>Đã kết thúc</option>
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
                        <th>Tên khóa</th>
                        <th style="width: 160px;">Ngày bắt đầu</th>
                        <th style="width: 160px;">Ngày kết thúc</th>
                        <th class="text-center" style="width: 90px;">Lớp</th>
                        <th class="text-center" style="width: 120px;">Trạng thái</th>
                        <th class="text-end" style="width: 60px;">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($programs as $program)
                        @php
                            $ended = $program->end_date !== null && $program->end_date->isPast();
                        @endphp
                        <tr>
                            <td>
                                <span class="fw-medium">{{ $program->name }}</span>
                            </td>
                            <td class="small text-muted">
                                {{ $program->start_date?->format('d/m/Y') ?? '—' }}
                            </td>
                            <td class="small text-muted">
                                {{ $program->end_date?->format('d/m/Y') ?? '—' }}
                            </td>
                            <td class="text-center">
                                <span class="badge text-bg-light border">{{ $program->classes_count }}</span>
                            </td>
                            <td class="text-center">
                                @if ($ended)
                                    <span class="badge text-bg-success">Đã kết thúc</span>
                                @else
                                    <span class="badge text-bg-primary">Đang diễn ra</span>
                                @endif
                            </td>
                            <td class="text-end">
                                @can('organization.courses.manage')
                                    <x-action-menu id="program-{{ $program->id }}">
                                        <button type="button" class="dropdown-item"
                                                data-program-edit
                                                data-program="{{ json_encode([
                                                    'id' => $program->id,
                                                    'name' => $program->name,
                                                    'start_date' => $program->start_date?->format('Y-m-d'),
                                                    'end_date' => $program->end_date?->format('Y-m-d'),
                                                    'is_active' => $program->is_active,
                                                ], JSON_HEX_APOS | JSON_HEX_QUOT) }}">
                                            <i class="bi bi-pencil me-2"></i>Sửa
                                        </button>

                                        <hr class="dropdown-divider">

                                        <form method="POST" action="{{ route('organization.course-programs.destroy', $program) }}"
                                              data-sap-confirm="Xoá khóa '{{ $program->name }}'? Các lớp gắn theo khóa và sinh viên trong các lớp đó cũng sẽ bị xoá."
                                              data-sap-confirm-title="Xoá khóa"
                                              data-sap-confirm-ok="Xoá khóa"
                                              data-sap-confirm-variant="danger">
                                            @csrf
                                            @method('DELETE')
                                            <button class="dropdown-item text-danger" type="submit">
                                                <i class="bi bi-trash me-2"></i>Xoá khóa
                                            </button>
                                        </form>
                                    </x-action-menu>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-0 border-0">
                                <x-empty-state :message="'Chưa có khóa nào.'" icon="bi-mortarboard" :colspan="6" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($programs instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $programs->hasPages())
            <div class="sap-card-body border-top">
                {{ $programs->links() }}
            </div>
        @endif
    </div>

    @can('organization.courses.manage')
        {{-- ============ MODAL: THÊM / SỬA KHÓA (POPUP) ============ --}}
        @include('organization.course-programs.partials.form-modal')
    @endcan
@endsection

@push('scripts')
    <script type="module">
        // ---------------------------------------------------------------
        // MODAL THÊM / SỬA KHÓA (POPUP)
        // ---------------------------------------------------------------
        const programModal = document.getElementById('sap-program-modal');
        const programForm = document.getElementById('sap-program-form');
        const programTitle = document.getElementById('sap-program-modal-label');
        const programSubmit = document.getElementById('sap-program-submit');
        const programMethodEl = document.getElementById('sap-program-method');

        const programNameEl = document.getElementById('mf_program_name');
        const programStartEl = document.getElementById('mf_program_start_date');
        const programEndEl = document.getElementById('mf_program_end_date');
        const programActiveEl = document.getElementById('mf_program_is_active');

        const today = new Date();
        const isoDate = (date) => {
            const y = date.getFullYear();
            const m = String(date.getMonth() + 1).padStart(2, '0');
            const d = String(date.getDate()).padStart(2, '0');
            return `${y}-${m}-${d}`;
        };

        const defaultStart = new Date(today.getFullYear(), 8, 1);
        const defaultEnd = new Date(today.getFullYear() + 4, 5, 30);

        const resetProgramForm = () => {
            if (programForm) {
                // KHÔNG dùng `form.reset()`: sau khi gán `_method = PUT`, thuộc tính
                // `value` của input ẩn cũng bị đổi → `reset()` sẽ khôi phục "PUT".
                programForm.action = programModal?.dataset.storeUrl || '';
            }

            if (programMethodEl) programMethodEl.value = '';
            if (programNameEl) programNameEl.value = '';
            if (programStartEl) programStartEl.value = isoDate(defaultStart);
            if (programEndEl) programEndEl.value = isoDate(defaultEnd);
            if (programActiveEl) programActiveEl.checked = true;

            if (programTitle) programTitle.textContent = 'Thêm khóa';
            if (programSubmit) programSubmit.innerHTML = '<i class="bi bi-check-lg me-1"></i>Thêm khóa';
        };

        // Nút "Sửa" trong menu → mở modal (popup) thay vì rời trang.
        document.querySelectorAll('[data-program-edit]').forEach((button) => {
            button.addEventListener('click', () => {
                if (! programModal) {
                    return;
                }

                const instance = window.bootstrap?.Modal?.getOrCreateInstance(programModal);

                instance?.show(button);
            });
        });

        programModal?.addEventListener('show.bs.modal', (event) => {
            const trigger = event.relatedTarget;

            resetProgramForm();

            if (! trigger?.dataset.program) {
                return;
            }

            let data;

            try {
                data = JSON.parse(trigger.dataset.program);
            } catch (error) {
                return;
            }

            const template = programModal.dataset.updateUrlTemplate || '';

            if (programForm) {
                programForm.action = template.replace('__PROGRAM_ID__', data.id);
            }

            if (programMethodEl) programMethodEl.value = 'PUT';
            if (programNameEl) programNameEl.value = data.name ?? '';
            if (programStartEl) programStartEl.value = data.start_date ?? isoDate(defaultStart);
            if (programEndEl) programEndEl.value = data.end_date ?? isoDate(defaultEnd);
            if (programActiveEl) programActiveEl.checked = data.is_active ? true : false;

            if (programTitle) programTitle.textContent = 'Sửa khóa — ' + (data.name ?? '');
            if (programSubmit) programSubmit.innerHTML = '<i class="bi bi-check-lg me-1"></i>Lưu thay đổi';
        });
    </script>
@endpush
