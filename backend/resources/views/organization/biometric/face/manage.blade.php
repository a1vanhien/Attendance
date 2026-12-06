@extends('layouts.app')

@section('title', 'Quản lý duyệt khuôn mặt')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">
                <i class="bi bi-person-bounding-box me-1"></i>Quản lý duyệt khuôn mặt
            </h1>
            <p class="text-muted small mb-0">
                @if ($isUnrestricted)
                    Toàn bộ khuôn mặt của tổ chức — duyệt, từ chối hoặc thu hồi.
                @else
                    Khuôn mặt của sinh viên thuộc lớp bạn phụ trách — bước xác minh cuối cùng.
                @endif
            </p>
        </div>

        <div class="btn-group btn-group-sm">
            <a class="btn btn-outline-secondary"
               href="{{ route('organization.biometric.face.history') }}">
                <i class="bi bi-clock-history me-1"></i>Lịch sử duyệt
            </a>
            @can('biometric.face.manage')
                <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal"
                        data-bs-target="#sap-face-policy-modal">
                    <i class="bi bi-sliders me-1"></i>Chính sách duyệt
                </button>
            @endcan
        </div>
    </div>

    {{-- ============ CHÍNH SÁCH HIỆN TẠI ============ --}}
    <div class="sap-card mb-3">
        <div class="sap-card-body py-2">
            <div class="d-flex flex-wrap align-items-center gap-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-shield-check text-primary"></i>
                    <span class="small fw-medium">Chế độ duyệt:</span>
                    <span class="badge {{ $mode === 'auto' ? 'text-bg-success' : ($mode === 'manual' ? 'text-bg-secondary' : 'text-bg-info') }}">
                        {{ \App\Services\Biometric\FaceApprovalPolicy::modeLabel($mode) }}
                    </span>
                </div>

                <div class="small text-muted">
                    <i class="bi bi-info-circle me-1"></i>{{ \App\Services\Biometric\FaceApprovalPolicy::modeDescription($mode) }}
                </div>

                <div class="ms-auto d-flex flex-wrap gap-2 small">
                    <span class="badge text-bg-light border">
                        Chờ xác minh: <strong>{{ (int) ($counts[\App\Models\FaceTemplate::APPROVAL_PENDING] ?? 0) }}</strong>
                    </span>
                    <span class="badge text-bg-light border">
                        Đã xác minh: <strong>{{ (int) ($counts[\App\Models\FaceTemplate::APPROVAL_APPROVED] ?? 0) }}</strong>
                    </span>
                    <span class="badge text-bg-light border">
                        Tự động duyệt: <strong>{{ (int) ($counts[\App\Models\FaceTemplate::APPROVAL_AUTO] ?? 0) }}</strong>
                    </span>
                </div>
            </div>
        </div>
    </div>

    {{-- ============ BỘ LỌC ============ --}}
    <div class="sap-card mb-3">
        <div class="sap-card-header sap-list-filter">
            <form method="GET" class="row g-2 flex-grow-1" data-list-filter>
                <div class="col-md-5">
                    <input type="search" name="search" value="{{ $search }}"
                           class="form-control form-control-sm" placeholder="Tìm tên hoặc mã sinh viên...">
                </div>
                <div class="col-md-4">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Tất cả trạng thái</option>
                        @foreach ([
                            'pending' => 'Chờ giảng viên xác minh',
                            'approved' => 'Đã xác minh',
                            'auto' => 'Tự động duyệt',
                            'rejected' => 'Bị từ chối',
                            'none' => 'Chưa duyệt',
                        ] as $value => $label)
                            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <button class="btn btn-sm btn-primary w-100" type="submit">
                        <i class="bi bi-funnel me-1"></i>Lọc
                    </button>
                </div>
            </form>
        </div>

        <div class="table-responsive" data-live-search>
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 92px;">Ảnh</th>
                        <th>Thành viên</th>
                        <th>Lớp</th>
                        <th>Chất lượng</th>
                        <th>Liveness</th>
                        <th>Trạng thái</th>
                        <th>Ngày đăng ký</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($templates as $template)
                        @php
                            $member = $template->member;
                            $status = $template->approval_status;
                            // Ảnh xem trước = ảnh ĐÃ CẮT CHUẨN ArcFace.
                            // Nếu không có (đăng ký trước khi có tính năng crop)
                            // → dùng `image_ref` làm dự phòng.
                            $previewPath = $template->preview_path ?: $template->image_ref;
                        @endphp
                        <tr>
                            <td>
                                @if ($previewPath)
                                    <a href="{{ route('organization.biometric.face.preview', $template->getKey()) }}"
                                       target="_blank" rel="noopener"
                                       class="d-inline-block"
                                       title="Xem ảnh khuôn mặt đầy đủ">
                                        <img src="{{ route('organization.biometric.face.preview', $template->getKey()) }}"
                                             alt="Ảnh khuôn mặt {{ $member?->full_name }}"
                                             class="rounded border bg-light"
                                             style="width:56px;height:56px;object-fit:cover;">
                                    </a>
                                @else
                                    <span class="badge text-bg-light border">Chưa có</span>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    @if ($member?->avatar_path)
                                        <img src="{{ route('organization.members.avatar', $member) }}"
                                             alt="" class="rounded-circle" width="32" height="32"
                                             style="object-fit: cover;">
                                    @else
                                        <span class="rounded-circle bg-secondary-subtle text-secondary d-inline-flex align-items-center justify-content-center"
                                              style="width:32px;height:32px;font-size:.85rem;">
                                            {{ mb_strtoupper(mb_substr($member?->full_name ?? '?', 0, 1)) }}
                                        </span>
                                    @endif
                                    <div>
                                        <div class="fw-medium small">{{ $member?->full_name ?? '—' }}</div>
                                        <div class="text-muted" style="font-size:.75rem;">{{ $member?->member_code }}</div>
                                        @if ($member)
                                            <div class="text-muted" style="font-size:.72rem;">{{ $member->roleLabel() }}</div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="small text-muted">
                                {{ $member?->classes?->pluck('name')->join(', ') ?: '—' }}
                            </td>
                            <td class="small">
                                @if ($template->quality_score !== null)
                                    <strong>{{ number_format((float) $template->quality_score, 2) }}</strong>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="small">
                                @if ($template->liveness_passed)
                                    <span class="badge text-bg-success"><i class="bi bi-check-lg"></i></span>
                                @else
                                    <span class="badge text-bg-secondary"><i class="bi bi-dash"></i></span>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ \App\Models\FaceTemplate::approvalTone($status) }}">
                                    {{ \App\Models\FaceTemplate::approvalLabel($status) }}
                                </span>
                            </td>
                            <td class="small text-muted">
                                {{ $member?->face_enrolled_at?->format('d/m/Y H:i') ?? '—' }}
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    @if ($previewPath)
                                        <button type="button" class="btn btn-sm btn-outline-primary"
                                                data-bs-toggle="modal" data-bs-target="#sap-face-view-modal"
                                                data-template-id="{{ $template->getKey() }}"
                                                data-preview-src="{{ route('organization.biometric.face.preview', $template->getKey()) }}"
                                                data-member-name="{{ $member?->full_name }}"
                                                data-member-code="{{ $member?->member_code }}"
                                                data-quality="{{ $template->quality_score }}"
                                                data-liveness="{{ $template->liveness_passed ? '1' : '0' }}"
                                                data-status="{{ $status }}"
                                                title="Xem ảnh khuôn mặt đầy đủ">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    @endif

                                    @if ($status === 'pending')
                                        <form method="POST" action="{{ route('organization.biometric.face.approve', $template->getKey()) }}"
                                              class="d-inline">
                                            @csrf
                                            <button class="btn btn-sm btn-success" type="submit"
                                                    title="Xác minh khuôn mặt này">
                                                <i class="bi bi-check-lg"></i>
                                            </button>
                                        </form>

                                        <button type="button" class="btn btn-sm btn-outline-danger"
                                                data-bs-toggle="modal" data-bs-target="#sap-face-reject-modal"
                                                data-template-id="{{ $template->getKey() }}"
                                                data-member-name="{{ $member?->full_name }}"
                                                title="Từ chối">
                                            <i class="bi bi-x-lg"></i>
                                        </button>
                                    @endif

                                    <button type="button" class="btn btn-sm btn-outline-danger"
                                            data-bs-toggle="modal" data-bs-target="#sap-face-revoke-modal"
                                            data-template-id="{{ $template->getKey() }}"
                                            data-member-name="{{ $member?->full_name }}"
                                            title="Xoá dữ liệu &amp; bắt đăng ký lại">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">
                                <i class="bi bi-inbox me-1"></i>Không có khuôn mặt nào khớp bộ lọc.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($templates instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $templates->hasPages())
            <div class="sap-card-body border-top">
                @if ($templates instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                    {{ $templates->links() }}
                @endif
            </div>
        @endif
    </div>

    {{-- ============ MODAL: XEM ẢNH KHUÔN MẶT ĐẦY ĐỦ ============ --}}
    <div class="modal fade" id="sap-face-view-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-person-bounding-box me-1"></i>Xác minh khuôn mặt
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 align-items-start">
                        <div class="col-12 col-md-5">
                            {{-- Ảnh ĐÃ CẮT CHUẨN ArcFace — đúng ảnh dùng sinh embedding. --}}
                            <img data-face-view-image src="" alt="Ảnh khuôn mặt"
                                 class="img-fluid rounded border bg-light w-100"
                                 style="max-height:420px;object-fit:contain;">
                        </div>
                        <div class="col-12 col-md-7">
                            <dl class="row mb-0 small">
                                <dt class="col-5">Họ tên</dt>
                                <dd class="col-7" data-face-view-name>—</dd>

                                <dt class="col-5">Mã thành viên</dt>
                                <dd class="col-7" data-face-view-code>—</dd>

                                <dt class="col-5">Điểm chất lượng</dt>
                                <dd class="col-7" data-face-view-quality>—</dd>

                                <dt class="col-5">Kiểm tra sống</dt>
                                <dd class="col-7" data-face-view-liveness>—</dd>

                                <dt class="col-5">Trạng thái</dt>
                                <dd class="col-7" data-face-view-status>—</dd>
                            </dl>

                            <div class="alert alert-info small mt-3 mb-0">
                                <i class="bi bi-info-circle me-1"></i>
                                Ảnh trên là <strong>ảnh khuôn mặt đã cắt sát vùng mặt</strong> — đúng ảnh
                                dùng để sinh vector đặc trưng. Hãy đối chiếu với người đăng ký trước khi duyệt.
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Đóng</button>
                </div>
            </div>
        </div>
    </div>

    {{-- ============ MODAL: TỪ CHỐI ============ --}}
    <div class="modal fade" id="sap-face-reject-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" id="sap-face-reject-form">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Từ chối khuôn mặt</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small mb-2">
                            Từ chối khuôn mặt của <strong data-reject-name></strong>?
                            Sinh viên sẽ phải đăng ký lại.
                        </p>
                        <label class="form-label small fw-medium" for="sap-face-reject-reason">Lý do (tuỳ chọn)</label>
                        <textarea class="form-control form-control-sm" name="reason" id="sap-face-reject-reason"
                                  rows="2" placeholder="VD: Ảnh không rõ nét, vui lòng chụp lại..."></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Huỷ</button>
                        <button type="submit" class="btn btn-danger btn-sm">
                            <i class="bi bi-x-lg me-1"></i>Từ chối
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- ============ MODAL: THU HỒI ============ --}}
    <div class="modal fade" id="sap-face-revoke-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" id="sap-face-revoke-form">
                    @csrf
                    @method('DELETE')
                    <div class="modal-header">
                        <h5 class="modal-title">Xoá dữ liệu khuôn mặt</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small mb-2">
                            Xoá toàn bộ dữ liệu khuôn mặt của <strong data-revoke-name></strong>?
                        </p>
                        <div class="alert alert-warning small mb-2">
                            <i class="bi bi-exclamation-triangle me-1"></i>
                            Khuôn mặt sẽ <strong>không dùng được để điểm danh</strong> và sinh viên
                            <strong>phải đăng ký lại</strong> từ đầu.
                        </div>
                        <label class="form-label small fw-medium" for="sap-face-revoke-reason">Lý do (tuỳ chọn)</label>
                        <textarea class="form-control form-control-sm" name="reason" id="sap-face-revoke-reason"
                                  rows="2" placeholder="VD: Chụp ảnh không đúng chủ thể..."></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Huỷ</button>
                        <button type="submit" class="btn btn-danger btn-sm">
                            <i class="bi bi-trash me-1"></i>Xoá &amp; bắt đăng ký lại
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- ============ MODAL: CHÍNH SÁCH DUYỆT ============ --}}
    @can('biometric.face.manage')
        <div class="modal fade" id="sap-face-policy-modal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="POST" action="{{ route('organization.biometric.face.policy') }}">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <h5 class="modal-title">
                                <i class="bi bi-sliders me-1"></i>Chính sách duyệt khuôn mặt
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3">
                                <label class="form-label small fw-medium" for="face_approval_mode">
                                    Chế độ duyệt <span class="text-danger">*</span>
                                </label>
                                <select name="face_approval_mode" id="face_approval_mode"
                                        class="form-select form-select-sm" required>
                                    @foreach (\App\Services\Biometric\FaceApprovalPolicy::modes() as $option)
                                        <option value="{{ $option }}" @selected($mode === $option)>
                                            {{ \App\Services\Biometric\FaceApprovalPolicy::modeLabel($option) }}
                                        </option>
                                    @endforeach
                                </select>
                                <small class="text-muted d-block mt-1" id="sap-face-mode-desc">
                                    {{ \App\Services\Biometric\FaceApprovalPolicy::modeDescription($mode) }}
                                </small>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-medium" for="face_auto_quality_min">
                                    Ngưỡng chất lượng để tự động duyệt
                                </label>
                                <input type="number" name="face_auto_quality_min" id="face_auto_quality_min"
                                       step="0.01" min="0" max="1"
                                       value="{{ old('face_auto_quality_min', $policy->autoQualityMin($organization)) }}"
                                       class="form-control form-control-sm" style="max-width:140px;">
                                <small class="text-muted d-block mt-1">
                                    Điểm chất lượng từ 0 đến 1. Mặc định <strong>0.70</strong>.
                                </small>
                            </div>

                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="face_require_liveness" value="1"
                                       id="face_require_liveness"
                                       @checked(old('face_require_liveness', $policy->requireLiveness($organization)))>
                                <label class="form-check-label small" for="face_require_liveness">
                                    Bắt buộc kiểm tra sống (liveness) khi tự động duyệt
                                </label>
                            </div>

                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="face_allow_student_revoke" value="1"
                                       id="face_allow_student_revoke"
                                       @checked(old('face_allow_student_revoke', $policy->allowStudentRevoke($organization)))>
                                <label class="form-check-label small" for="face_allow_student_revoke">
                                    Cho phép sinh viên tự xoá khuôn mặt đã đăng ký
                                </label>
                            </div>
                            <small class="text-muted d-block mt-1">
                                Mặc định <strong>KHÔNG</strong> — khuôn mặt chỉ bị thu hồi bởi quản trị / giảng viên.
                            </small>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Huỷ</button>
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="bi bi-check-lg me-1"></i>Lưu chính sách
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
        const rejectModal = document.getElementById('sap-face-reject-modal');
        const revokeModal = document.getElementById('sap-face-revoke-modal');
        const viewModal = document.getElementById('sap-face-view-modal');
        const rejectForm = document.getElementById('sap-face-reject-form');
        const revokeForm = document.getElementById('sap-face-revoke-form');

        const rejectBase = @json(route('organization.biometric.face.reject', ['faceTemplate' => 0]));
        const revokeBase = @json(route('organization.biometric.face.revoke', ['faceTemplate' => 0]));

        const bind = (modal, form, base, nameKey) => {
            modal?.addEventListener('show.bs.modal', (event) => {
                const id = event.relatedTarget?.dataset?.templateId;
                const name = event.relatedTarget?.dataset?.memberName ?? '';

                if (id) {
                    form.action = base.replace(/0(\?|#|$)/, id + '$1');
                }

                const nameEl = modal.querySelector(`[data-${nameKey}-name]`);
                if (nameEl) nameEl.textContent = name;
            });
        };

        bind(rejectModal, rejectForm, rejectBase, 'reject');
        bind(revokeModal, revokeForm, revokeBase, 'revoke');

        // Xem ảnh khuôn mặt đầy đủ trước khi duyệt.
        const STATUS_LABELS = @json(\App\Models\FaceTemplate::approvalLabels());

        viewModal?.addEventListener('show.bs.modal', (event) => {
            const dataset = event.relatedTarget?.dataset ?? {};

            const image = viewModal.querySelector('[data-face-view-image]');
            if (image) {
                image.src = dataset.previewSrc ?? '';
                image.alt = `Ảnh khuôn mặt ${dataset.memberName ?? ''}`.trim();
            }

            const set = (selector, value) => {
                const el = viewModal.querySelector(selector);
                if (el) el.textContent = value;
            };

            set('[data-face-view-name]', dataset.memberName || '—');
            set('[data-face-view-code]', dataset.memberCode || '—');
            set('[data-face-view-quality]', dataset.quality ? Number(dataset.quality).toFixed(2) : '—');
            set('[data-face-view-liveness]', dataset.liveness === '1' ? 'Đạt' : 'Chưa đạt');
            set('[data-face-view-status]', STATUS_LABELS[dataset.status] ?? '—');
        });

        // Mô tả chế độ duyệt đổi theo lựa chọn.
        const modeSelect = document.getElementById('face_approval_mode');
        const modeDesc = document.getElementById('sap-face-mode-desc');

        const MODE_DESCRIPTIONS = @json(\App\Services\Biometric\FaceApprovalPolicy::modeDescriptions());

        modeSelect?.addEventListener('change', () => {
            if (modeDesc) {
                modeDesc.textContent = MODE_DESCRIPTIONS[modeSelect.value] ?? '';
            }
        });
    </script>
@endpush
