@extends('layouts.app')

@section('title', $course->name)

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">{{ $course->name }}</h1>
            <p class="text-muted small mb-0">
                <a href="{{ route('organization.teaching-courses.index') }}" class="text-decoration-none">
                    <i class="bi bi-arrow-left me-1"></i>Quay lại danh sách khóa học
                </a>
                · <code>{{ $course->code }}</code>
                @if ($course->term)
                    · {{ $course->term }}
                @endif
                @if ($course->academic_year)
                    · {{ $course->academic_year }}
                @endif
            </p>
        </div>

        <div class="d-flex gap-2">
            {{-- Sửa: mở POPUP (modal) — không rời trang chi tiết. --}}
            <button type="button" class="btn btn-outline-secondary btn-sm"
                    data-bs-toggle="modal"
                    data-bs-target="#sap-teaching-course-modal"
                    data-teaching-course-edit
                    data-course="{{ json_encode([
                        'id' => $course->id,
                        'code' => $course->code,
                        'name' => $course->name,
                        'term' => $course->term,
                        'academic_year' => $course->academic_year,
                        'status' => $course->status,
                    ], JSON_HEX_APOS | JSON_HEX_QUOT) }}">
                <i class="bi bi-pencil me-1"></i>Sửa
            </button>
            <button class="btn btn-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#new-session">
                <i class="bi bi-calendar-plus me-1"></i>Mở phiên điểm danh
            </button>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <div class="sap-card">
                <div class="sap-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h2 class="sap-card-title mb-0">Sinh viên trong khóa học ({{ $members->count() }})</h2>

                    @if ($classes->isNotEmpty())
                        <button class="btn btn-sm btn-outline-primary" type="button"
                                data-bs-toggle="modal" data-bs-target="#enroll-modal">
                            <i class="bi bi-person-plus me-1"></i>Gán sinh viên từ lớp
                        </button>
                    @endif
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Mã</th>
                                <th>Họ tên</th>
                                <th>Đơn vị</th>
                                <th>Lớp gốc</th>
                                <th class="text-end">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($members as $member)
                                <tr>
                                    <td><code class="small">{{ $member->member_code }}</code></td>
                                    <td class="fw-medium">{{ $member->full_name }}</td>
                                    <td class="small text-muted">{{ $member->department?->name ?? '—' }}</td>
                                    <td class="small text-muted">
                                        @php
                                            $sourceClass = $course->memberLinks()
                                                ->where('member_id', $member->getKey())
                                                ->first()?->sourceClass;
                                        @endphp
                                        {{ $sourceClass?->name ?? '—' }}
                                    </td>
                                    <td class="text-end">
                                        <x-action-menu id="teaching-course-member-{{ $member->id }}">
                                            <form method="POST"
                                                  action="{{ route('organization.teaching-courses.members.destroy', [$course, $member]) }}"
                                                  onsubmit="return confirm('Gỡ \'{{ $member->full_name }}\' khỏi khóa học?');"
                                                @csrf
                                                @method('DELETE')
                                                <button class="dropdown-item text-danger" type="submit">
                                                    <i class="bi bi-x-lg me-2"></i>Gỡ khỏi khóa học
                                                </button>
                                            </form>
                                        </x-action-menu>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">
                                        Khóa học chưa có sinh viên. Bấm <strong>Gán sinh viên từ lớp</strong> để thêm.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="sap-card mb-3">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Thông tin</h2>
                </div>
                <div class="sap-card-body">
                    <dl class="row small mb-0">
                        <dt class="col-5 text-muted fw-normal">Mã khóa học</dt>
                        <dd class="col-7"><code>{{ $course->code }}</code></dd>

                        <dt class="col-5 text-muted fw-normal">Giảng viên</dt>
                        <dd class="col-7">{{ $course->teacher?->full_name ?? '—' }}</dd>

                        <dt class="col-5 text-muted fw-normal">Học kỳ</dt>
                        <dd class="col-7">{{ $course->term ?? '—' }}</dd>

                        <dt class="col-5 text-muted fw-normal">Năm học</dt>
                        <dd class="col-7">{{ $course->academic_year ?? '—' }}</dd>

                        <dt class="col-5 text-muted fw-normal">Trạng thái</dt>
                        <dd class="col-7 mb-0">{{ \App\Models\TeachingCourse::statusLabel($course->status) }}</dd>
                    </dl>
                </div>
            </div>

            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Phiên điểm danh ({{ $course->sessions->count() }})</h2>
                </div>

                <div class="list-group list-group-flush">
                    @forelse ($course->sessions->sortByDesc('session_date') as $session)
                        <a href="{{ route('organization.attendance.sessions.show', $session) }}"
                           class="list-group-item list-group-item-action">
                            <div class="d-flex justify-content-between align-items-center gap-2">
                                <span class="fw-medium small">{{ $session->title }}</span>
                                <span class="badge text-bg-{{ match ($session->status) {
                                    'open' => 'success',
                                    'closed' => 'secondary',
                                    'cancelled' => 'danger',
                                    default => 'info',
                                } }}">{{ \App\Services\Attendance\AttendanceSessionService::statusLabel($session->status) }}</span>
                            </div>
                            <small class="text-muted">
                                {{ $session->session_date?->format('d/m/Y') }} · Mã {{ $session->session_code }}
                            </small>
                        </a>
                    @empty
                        <div class="list-group-item text-muted small">
                            Chưa có phiên điểm danh nào cho khóa học này.
                        </div>
                    @endforelse
                </div>

                <div class="sap-card-body border-top">
                    <button class="btn btn-sm btn-primary w-100" type="button"
                            data-bs-toggle="modal" data-bs-target="#new-session">
                        <i class="bi bi-calendar-plus me-1"></i>Mở phiên điểm danh
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal: gán sinh viên từ lớp --}}
    <div class="modal fade" id="enroll-modal" tabindex="-1" aria-hidden="true" aria-labelledby="enroll-modal-label">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="{{ route('organization.teaching-courses.members.store', $course) }}">
                    @csrf

                    <div class="modal-header">
                        <h5 class="modal-title" id="enroll-modal-label">Gán sinh viên từ lớp</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body">
                        <p class="small text-muted">
                            Chọn một hoặc nhiều lớp — sinh viên của các lớp đã chọn sẽ được thêm vào khóa học
                            (sinh viên trùng lớp chỉ được thêm một lần).
                        </p>

                        @forelse ($classes as $classroom)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="classes[]"
                                       value="{{ $classroom->code }}"
                                       id="enroll-class-{{ $classroom->id }}">
                                <label class="form-check-label" for="enroll-class-{{ $classroom->id }}">
                                    {{ $classroom->name }}
                                    <span class="text-muted small">({{ $classroom->code }})</span>
                                </label>
                            </div>
                        @empty
                            <p class="text-muted small mb-0">
                                Bạn chưa được phân công lớp nào. Liên hệ quản trị tổ chức để được gán lớp phụ trách.
                            </p>
                        @endforelse
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Huỷ</button>
                        <button type="submit" class="btn btn-primary" @disabled($classes->isEmpty())>
                            <i class="bi bi-check-lg me-1"></i>Thêm vào khóa học
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Modal: mở phiên điểm danh --}}
    <div class="modal fade" id="new-session" tabindex="-1" aria-hidden="true" aria-labelledby="new-session-label">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST" action="{{ route('organization.teaching-courses.sessions.store', $course) }}">
                    @csrf

                    <div class="modal-header">
                        <h5 class="modal-title" id="new-session-label">
                            Mở phiên điểm danh — {{ $course->name }}
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-12 col-md-8">
                                <label for="session-title" class="form-label small fw-medium">
                                    Tên phiên <span class="text-danger">*</span>
                                </label>
                                <input type="text" name="title" id="session-title"
                                       value="{{ old('title', $course->name.' - '.now()->format('d/m/Y')) }}"
                                       class="form-control @error('title') is-invalid @enderror" required>
                                @error('title')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-md-4">
                                <label for="session-date" class="form-label small fw-medium">
                                    Ngày <span class="text-danger">*</span>
                                </label>
                                <input type="date" name="session_date" id="session-date"
                                       value="{{ old('session_date', now()->toDateString()) }}"
                                       class="form-control @error('session_date') is-invalid @enderror" required>
                                @error('session_date')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-md-6">
                                <label for="start-time" class="form-label small fw-medium">
                                    Bắt đầu <span class="text-danger">*</span>
                                </label>
                                <input type="datetime-local" name="start_time" id="start-time"
                                       value="{{ old('start_time', now()->format('Y-m-d\TH:i')) }}"
                                       class="form-control @error('start_time') is-invalid @enderror" required>
                                @error('start_time')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-md-6">
                                <label for="end-time" class="form-label small fw-medium">Kết thúc</label>
                                <input type="datetime-local" name="end_time" id="end-time"
                                       value="{{ old('end_time', now()->addHour()->format('Y-m-d\TH:i')) }}"
                                       class="form-control @error('end_time') is-invalid @enderror">
                                @error('end_time')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-md-6">
                                <label for="late-after" class="form-label small fw-medium">
                                    Sau phút này tính là muộn
                                </label>
                                <input type="number" name="late_after_minutes" id="late-after" min="0" max="240"
                                       value="{{ old('late_after_minutes', config('attendance.session.default_late_after_minutes')) }}"
                                       class="form-control">
                            </div>

                            <div class="col-12">
                                <label class="form-label small fw-medium">Phương thức điểm danh</label>
                                <div class="d-flex flex-wrap gap-3">
                                    @foreach ($methodOptions as $method)
                                        @continue(! $availableMethods->contains($method))
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="allowed_methods[]"
                                                   value="{{ $method }}" id="method-{{ $method }}"
                                                   @checked(in_array($method, ['qr', 'manual'], true))>
                                            <label class="form-check-label small" for="method-{{ $method }}">
                                                {{ \App\Models\AttendanceMethod::methodLabel($method) }}
                                            </label>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="start_now" value="1"
                                           id="start-now" @checked(old('start_now'))>
                                    <label class="form-check-label small" for="start-now">
                                        Mở phiên ngay (sinh viên có thể điểm danh ngay sau khi tạo)
                                    </label>
                                </div>
                            </div>
                        </div>

                        <p class="small text-muted mt-3 mb-0">
                            Danh sách tham gia phiên = <strong>{{ $members->count() }} sinh viên</strong> đang có trong khóa học.
                        </p>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Huỷ</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-calendar-plus me-1"></i>Tạo phiên
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- ============ MODAL: SỬA KHÓA HỌC (POPUP) ============ --}}
    @include('organization.teaching-courses.partials.form-modal')
@endsection

@push('scripts')
    <script type="module">
        // Nút "Sửa" → mở modal (popup) thay vì rời trang.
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
