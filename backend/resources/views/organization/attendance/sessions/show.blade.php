@extends('layouts.app')

@section('title', 'Chi tiết phiên điểm danh')

@php
    // Ánh xạ member_id -> yêu cầu xác nhận đang chờ (để đánh dấu ô lưới
    // nhấp nháy cho giảng viên nhận biết thành viên nào cần xác nhận).
    //
    // Chỉ giữ yêu cầu ĐẦU TIÊN của mỗi thành viên (một thành viên có thể
    // gửi cả yêu cầu GPS lẫn khuôn mặt).
    $reviewsByMember = $pendingReviews
        ->groupBy('member_id')
        ->map(fn ($group) => $group->first());
@endphp

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">
                {{ $session->title }}
                <span class="badge text-bg-light border ms-1">{{ $session->session_code }}</span>
            </h1>
            <p class="text-muted small mb-0">
                <a href="{{ route('organization.attendance.sessions.index') }}" class="text-decoration-none">
                    <i class="bi bi-arrow-left me-1"></i>Quay lại danh sách
                </a>
                · {{ $session->session_date?->format('d/m/Y') }}
                @if ($session->teachingCourse)
                    · {{ $session->teachingCourse->name }}
                @endif
            </p>
        </div>

        <div class="btn-group btn-group-sm">
            @can('attendance.sessions.update')
                @if ($session->status === 'scheduled')
                    <form method="POST" action="{{ route('organization.attendance.sessions.open', $session) }}">
                        @csrf
                        <button class="btn btn-success" type="submit">
                            <i class="bi bi-play-circle me-1"></i>Mở phiên
                        </button>
                    </form>
                @endif
            @endcan

            @can('attendance.sessions.close')
                @if ($session->status === 'open')
                    <form method="POST" action="{{ route('organization.attendance.sessions.close', $session) }}"
                          onsubmit="return confirm('Đóng phiên sẽ đánh dấu vắng mặt các thành viên chưa điểm danh. Tiếp tục?');">
                        @csrf
                        <button class="btn btn-warning" type="submit"
                                @if ($pendingReviews->isNotEmpty()) disabled @endif
                                title="{{ $pendingReviews->isNotEmpty() ? 'Còn yêu cầu xác nhận chưa xử lý — phải xử lý hết trước khi đóng phiên.' : 'Đóng phiên điểm danh' }}">
                            <i class="bi bi-lock me-1"></i>Đóng phiên
                            @if ($pendingReviews->isNotEmpty())
                                <span class="badge text-bg-danger ms-1">{{ $pendingReviews->count() }}</span>
                            @endif
                        </button>
                    </form>
                @endif
            @endcan

            @can('attendance.sessions.cancel')
                @if (in_array($session->status, ['scheduled', 'open'], true))
                    <form method="POST" action="{{ route('organization.attendance.sessions.cancel', $session) }}"
                          onsubmit="return confirm('Huỷ phiên điểm danh này?');">
                        @csrf
                        <button class="btn btn-outline-danger" type="submit">
                            <i class="bi bi-x-circle me-1"></i>Huỷ
                        </button>
                    </form>
                @endif
            @endcan

            {{-- Màn hình mã QR động (chiếu cho thành viên quét) --}}
            @can('attendance.sessions.view')
                {{-- Mở thẳng màn hình QR ở chế độ TOÀN MÀN HÌNH. --}}
                <a href="{{ route('organization.attendance.live.show', $session) }}?fullscreen=1"
                   class="btn btn-outline-primary">
                    <i class="bi bi-qr-code me-1"></i>Màn hình QR
                </a>
            @endcan
        </div>
    </div>

    {{-- ============ LƯỚI KẾT QUẢ (ưu tiên hiển thị danh sách) ============ --}}
    {{--
        Lưới điểm danh dùng bộ lọc CLIENT-SIDE (`sapGridFilter`) để lọc tức thì
        không tải lại trang → GIỮ thanh tìm kiếm riêng ở đây, không gộp vào
        overlay "Tìm kiếm nhanh".
    --}}
    <div class="sap-card mb-3">
        <div class="sap-card-header">
            <form method="GET" class="row g-2 align-items-center flex-grow-1"
                  id="sap-grid-filter-form"
                  action="{{ route('organization.attendance.sessions.show', $session) }}">
                <div class="col-12 col-md">
                    <h2 class="sap-card-title mb-0">
                        <i class="bi bi-grid-3x3-gap me-1"></i>Kết quả điểm danh
                        <span class="badge text-bg-light border ms-1" id="sap-grid-count">{{ $recordsTotal }}</span>
                    </h2>
                </div>

                {{-- Tìm theo tên / mã sinh viên --}}
                <div class="col-12 col-md-3">
                    <input type="search" name="search" value="{{ $gridSearch }}"
                           id="sap-grid-search"
                           class="form-control form-control-sm"
                           placeholder="Tìm tên hoặc mã sinh viên...">
                </div>

                {{-- Lọc theo trạng thái --}}
                <div class="col-6 col-md-2">
                    <select name="status" id="sap-grid-status" class="form-select form-select-sm">
                        <option value="">Tất cả trạng thái</option>
                        @foreach ([
                            'present' => 'Đúng giờ',
                            'late' => 'Đi muộn',
                            'absent' => 'Vắng không phép',
                            'excused' => 'Vắng có phép',
                            'pending' => 'Chưa điểm danh',
                        ] as $value => $label)
                            <option value="{{ $value }}" @selected($gridStatus === $value)>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Cách hiển thị ô: chi tiết (tên + ảnh) hoặc chỉ ảnh --}}
                <div class="col-6 col-md-2">
                    <select name="view" id="sap-grid-view" class="form-select form-select-sm">
                        <option value="detail" @selected($gridViewMode === 'detail')>
                            <i class="bi bi-card-text"></i>Chi tiết
                        </option>
                        <option value="avatar" @selected($gridViewMode === 'avatar')>
                            <i class="bi bi-grid-3x3-gap"></i>Chỉ ảnh
                        </option>
                    </select>
                </div>

                <div class="col-12 col-md-auto d-flex gap-2">
                    <button class="btn btn-sm btn-primary" type="submit">
                        <i class="bi bi-funnel me-1"></i>Lọc
                    </button>

                    <a href="{{ route('organization.attendance.sessions.show', $session) }}"
                       id="sap-grid-filter-reset"
                       class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-x-circle me-1"></i>Xoá lọc
                    </a>
                </div>
            </form>
        </div>

        <div class="sap-card-body">
            <p class="text-muted text-center py-4 mb-0 d-none" id="sap-grid-empty">
                <i class="bi bi-inbox me-1"></i>
                Không có sinh viên nào khớp bộ lọc.
            </p>

            @if ($records->isEmpty())
                <p class="text-muted text-center py-4 mb-0" id="sap-grid-empty-server">
                    <i class="bi bi-inbox me-1"></i>
                    Không có sinh viên nào khớp bộ lọc.
                </p>
            @else
                <div class="sap-grid {{ $gridViewMode === 'avatar' ? 'sap-grid--avatar' : '' }}"
                     id="sap-session-grid"
                     data-sap-session-id="{{ (int) $session->id }}"
                     data-sap-avatar-only="{{ $gridViewMode === 'avatar' ? '1' : '0' }}">
                    @foreach ($records as $record)
                        @include('organization.attendance.sessions.partials.grid-cell', [
                            'record' => $record,
                            'session' => $session,
                            'canMark' => auth()->user()?->can('attendance.manual.mark') ?? false,
                            'viewMode' => $gridViewMode,
                            'reviewByMember' => $reviewsByMember,
                        ])
                    @endforeach
                </div>
            @endif
        </div>

        @if ($recordsHasPages)
            <div class="sap-card-body border-top">
                {{ $records->links() }}
            </div>
        @endif
    </div>

    {{-- ============ THỐNG KÊ + VỊ TRÍ (gọn, đặt dưới danh sách) ============ --}}
    @php
        // Danh sách vị trí điểm danh hiển thị trên bản đồ:
        //  - phiên có toạ độ riêng → dùng toạ độ đó;
        //  - không có → không có vùng nào để hiển thị.
        $showMapFences = $session->gps_latitude !== null
            ? [[
                'name' => $session->title,
                'latitude' => (float) $session->gps_latitude,
                'longitude' => (float) $session->gps_longitude,
                'radius_m' => (int) $session->gps_radius_m,
                'is_default' => true,
            ]]
            : [];
    @endphp

    <div class="row g-3 mb-3">
        {{-- Bản đồ vị trí điểm danh (gọn, bên trái) — chỉ hiện khi có vị trí --}}
        @if (count($showMapFences) > 0)
            <div class="col-12 col-lg-5">
                <div class="sap-card h-100">
                    <div class="sap-card-header py-2">
                        <h2 class="sap-card-title fs-6 mb-0">
                            <i class="bi bi-map me-1"></i>Vị trí điểm danh
                        </h2>
                    </div>

                    <div class="sap-card-body py-2">
                        <geo-map id="sap-session-show-map"
                                 height="150px"
                                 center-lat="{{ $showMapFences[0]['latitude'] }}"
                                 center-lon="{{ $showMapFences[0]['longitude'] }}"
                                 fences="{{ json_encode($showMapFences) }}"></geo-map>

                        <p class="small text-muted mt-2 mb-0">
                            <i class="bi bi-geo-alt-fill me-1"></i>
                            Toạ độ: {{ number_format((float) $session->gps_latitude, 6) }},
                            {{ number_format((float) $session->gps_longitude, 6) }}
                            · Bán kính: {{ (int) $session->gps_radius_m }} m
                        </p>
                    </div>
                </div>
            </div>
        @endif

        {{-- Biểu đồ tròn + thống kê (gọn, bên phải) --}}
        <div class="{{ count($showMapFences) > 0 ? 'col-12 col-lg-7' : 'col-12' }}">
            <div class="sap-card h-100">
                <div class="sap-card-header py-2">
                    <h2 class="sap-card-title fs-6 mb-0">
                        <i class="bi bi-pie-chart me-1"></i>Thống kê điểm danh
                    </h2>
                </div>

                <div class="sap-card-body py-2">
                    <div class="row g-2 align-items-center">
                        <div class="col-auto">
                            <div class="sap-donut-wrap" style="width: 132px; height: 132px;">
                                <canvas id="sap-session-donut" height="132"></canvas>

                                <div class="sap-donut-center">
                                    <span class="sap-donut-value">{{ number_format((int) $statistics['total']) }}</span>
                                    <span class="sap-donut-label">Tổng</span>
                                </div>
                            </div>
                        </div>

                        <div class="col">
                            <ul class="sap-legend list-unstyled mb-0">
                                @foreach ([
                                    ['present', 'Đúng giờ', $statistics['present'], 'is-present'],
                                    ['late', 'Đi muộn', $statistics['late'], 'is-late'],
                                    ['absent', 'Vắng không phép', $statistics['absent'], 'is-absent'],
                                    ['excused', 'Vắng có phép', $statistics['excused'], 'is-excused'],
                                    ['pending', 'Chưa điểm danh', $statistics['pending'], 'is-pending'],
                                ] as [$key, $label, $value, $tone])
                                    <li>
                                        <span class="sap-legend-dot {{ $tone }}"></span>
                                        <span class="sap-legend-label">{{ $label }}</span>
                                        <strong class="sap-legend-value" id="sap-stat-{{ $key }}">
                                            {{ number_format((int) $value) }}
                                        </strong>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>

                    {{-- Phương thức điểm danh đã bật (khuôn mặt / GPS) --}}
                    @if (count($methodStatistics) > 0)
                        <div class="sap-method-chips mt-2 pt-2 border-top">
                            @foreach ($methodStatistics as $method)
                                <span class="sap-method-chip {{ $method['enabled'] ? 'is-enabled' : 'is-muted' }}"
                                      title="{{ $method['label'] }} — {{ $method['count'] }} lượt điểm danh">
                                    <i class="bi {{ $method['icon'] }}"></i>
                                    <span class="sap-method-chip-label">{{ $method['label'] }}</span>
                                    <span class="sap-method-chip-count">{{ $method['count'] }}</span>
                                </span>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- ============ YÊU CẦU XÁC NHẬN THỦ CÔNG (ĐANG CHỜ) ============ --}}
    {{-- Thành viên gửi yêu cầu khi điểm danh tự động không đạt:
         - Vị trí GPS không chính xác / ngoài vùng điểm danh.
         - Khuôn mặt không khớp quá N lần.
         Giảng viên xem ảnh mặt + 2 điểm vị trí rồi Duyệt / Từ chối. --}}
    @if ($pendingReviews->isNotEmpty())
        <div class="sap-card mb-3 sap-review-alert">
            <div class="sap-card-header py-2">
                <h2 class="sap-card-title fs-6 mb-0">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>
                    Yêu cầu xác nhận thủ công
                    <span class="badge text-bg-danger ms-1">{{ $pendingReviews->count() }}</span>
                </h2>
            </div>

            <div class="sap-card-body py-2">
                @foreach ($pendingReviews as $review)
                    @php
                        $tone = $review->reason_type === \App\Models\CheckInReview::REASON_FACE
                            ? 'is-face'
                            : 'is-gps';
                    @endphp
                    <div class="sap-review-item {{ $tone }}" data-sap-review-id="{{ $review->getKey() }}">
                        <div class="sap-review-item-info">
                            <span class="sap-review-item-name">{{ $review->member?->full_name ?? '—' }}</span>
                            <span class="sap-review-item-reason">
                                {{ \App\Models\CheckInReview::reasonLabel($review->reason_type) }}
                                @if ($review->distance_m !== null)
                                    · cách {{ $review->distance_m }}m
                                @endif
                                @if ($review->accuracy_m !== null)
                                    · sai số {{ $review->accuracy_m }}m
                                @endif
                            </span>
                        </div>

                        <button type="button" class="btn btn-sm btn-primary"
                                data-sap-review-open
                                data-review-id="{{ $review->getKey() }}"
                                data-member-name="{{ $review->member?->full_name ?? '' }}"
                                data-reason-type="{{ $review->reason_type }}"
                                data-reason-label="{{ \App\Models\CheckInReview::reasonLabel($review->reason_type) }}"
                                data-latitude="{{ $review->latitude }}"
                                data-longitude="{{ $review->longitude }}"
                                data-accuracy="{{ $review->accuracy_m }}"
                                data-distance="{{ $review->distance_m }}"
                                data-similarity="{{ $review->face_similarity }}"
                                data-attempts="{{ $review->face_attempts }}"
                                data-face-url="{{ $review->hasFaceImage() ? route('organization.attendance.review.face-image', $review) : '' }}"
                                data-note="{{ $review->note }}">
                            <i class="bi bi-eye me-1"></i>Xem &amp; xác nhận
                        </button>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- ============ MODAL: XÁC NHẬN YÊU CẦU THỦ CÔNG ============ --}}
    <div class="modal fade" id="sap-review-modal" tabindex="-1"
         aria-labelledby="sap-review-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="sap-review-modal-title">
                        <i class="bi bi-person-check me-1"></i>
                        Xác nhận điểm danh cho <span id="sap-review-member"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>

                <div class="modal-body">
                    <p class="small text-muted mb-3" id="sap-review-reason"></p>

                    <div class="row g-3">
                        {{-- Ảnh khuôn mặt --}}
                        <div class="col-12 col-md-5">
                            <div class="sap-review-block">
                                <h3 class="sap-review-block-title">
                                    <i class="bi bi-person-bounding-box me-1"></i>Ảnh điểm danh
                                </h3>
                                <div id="sap-review-face-box">
                                    <img id="sap-review-face-image" alt="Ảnh điểm danh" class="d-none img-fluid rounded">
                                    <p class="text-muted small mb-0 d-none" id="sap-review-face-empty">
                                        Yêu cầu này không có ảnh khuôn mặt.
                                    </p>
                                </div>
                                <p class="small text-muted mt-2 mb-0 d-none" id="sap-review-face-meta"></p>
                            </div>
                        </div>

                        {{-- 2 điểm vị trí --}}
                        <div class="col-12 col-md-7">
                            <div class="sap-review-block h-100">
                                <h3 class="sap-review-block-title">
                                    <i class="bi bi-geo-alt-fill me-1"></i>Vị trí
                                </h3>

                                <geo-map id="sap-review-map"
                                         height="220px"
                                         center-lat="{{ $session->gps_latitude }}"
                                         center-lon="{{ $session->gps_longitude }}"
                                         fences="{{ json_encode($showMapFences) }}"></geo-map>

                                <div class="sap-review-legend">
                                    <span class="sap-review-legend-item">
                                        <span class="sap-review-dot is-user"></span>
                                        Vị trí thành viên
                                    </span>
                                    <span class="sap-review-legend-item">
                                        <span class="sap-review-dot is-target"></span>
                                        Tâm vùng điểm danh
                                    </span>
                                </div>

                                <p class="small text-muted mt-2 mb-0" id="sap-review-gps-meta"></p>
                            </div>
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label small fw-medium" for="sap-review-note">
                            Ghi chú (tuỳ chọn)
                        </label>
                        <textarea name="note" id="sap-review-note" rows="2" class="form-control"
                                  maxlength="500"
                                  placeholder="Ghi chú cho sinh viên (nếu có)..."></textarea>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-danger" id="sap-review-reject">
                        <i class="bi bi-x-lg me-1"></i>Từ chối
                    </button>
                    <button type="button" class="btn btn-primary" id="sap-review-approve">
                        <i class="bi bi-check-lg me-1"></i>Duyệt điểm danh
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- ============ MODAL: ĐỔI TRẠNG THÁI ĐIỂM DANH (bấm vào ô lưới) ============ --}}
    @can('attendance.manual.mark')
        <div class="modal fade" id="sap-grid-mark-modal" tabindex="-1"
             aria-labelledby="sap-grid-mark-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content" method="POST" id="sap-grid-mark-form">
                    @csrf

                    <div class="modal-header">
                        <h5 class="modal-title" id="sap-grid-mark-title">
                            <i class="bi bi-person-check me-1"></i>Điểm danh
                            <span id="sap-grid-mark-name"></span>
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body">
                        <input type="hidden" name="member_id" id="sap-grid-mark-member">

                        {{-- Chọn trạng thái: chỉ 2 lựa chọn --}}
                        <div class="mb-3">
                            <label class="form-label small fw-medium d-block">Trạng thái <span class="text-danger">*</span></label>

                            <div class="d-flex flex-column gap-2">
                                <div class="form-check border rounded p-2 ps-5 mb-0">
                                    <input class="form-check-input" type="radio" name="status" value="present"
                                           id="sap-grid-mark-present" checked>
                                    <label class="form-check-label" for="sap-grid-mark-present">
                                        <span class="d-inline-flex align-items-center gap-1">
                                            <i class="bi bi-check-circle-fill text-success"></i>
                                            <strong>Điểm danh</strong>
                                        </span>
                                    </label>
                                </div>

                                <div class="form-check border rounded p-2 ps-5 mb-0">
                                    <input class="form-check-input" type="radio" name="status" value="excused"
                                           id="sap-grid-mark-excused">
                                    <label class="form-check-label" for="sap-grid-mark-excused">
                                        <span class="d-inline-flex align-items-center gap-1">
                                            <i class="bi bi-heart-fill" style="color:#ec4899"></i>
                                            <strong>Vắng có phép</strong>
                                        </span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="mb-1">
                            <label class="form-label small fw-medium" for="sap-grid-mark-reason">
                                Nội dung / Lý do <span class="text-danger">*</span>
                            </label>
                            <textarea name="reason" id="sap-grid-mark-reason" class="form-control" rows="3" required
                                      maxlength="{{ config('attendance.manual.max_reason_length', 500) }}"
                                      placeholder="Nêu rõ lý do cho phép vắng..."></textarea>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Huỷ</button>
                        <button type="submit" class="btn btn-primary" id="sap-grid-mark-submit">
                            <i class="bi bi-check-lg me-1"></i>Lưu
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endcan
@endsection

@push('scripts')
    <script type="module">
        // ------------------------------------------------------------------
        // Bấm vào ô trạng thái của sinh viên CHƯA điểm danh → mở popup
        // chọn "Điểm danh" hoặc "Vắng có phép" (kèm nội dung bắt buộc).
        // ------------------------------------------------------------------
        const markModalEl = document.getElementById('sap-grid-mark-modal');
        const markForm = document.getElementById('sap-grid-mark-form');
        const markName = document.getElementById('sap-grid-mark-name');
        const markMember = document.getElementById('sap-grid-mark-member');
        const markReason = document.getElementById('sap-grid-mark-reason');

        let markModal = null;

        if (markModalEl && window.bootstrap) {
            markModal = new window.bootstrap.Modal(markModalEl);
        }

        const PRESENT_REASON = 'Giảng viên điểm danh';

        // Ô đang được bấm (để cập nhật tại chỗ sau khi lưu bằng AJAX).
        let activeCell = null;

        // Khi chọn "Điểm danh" → nội dung cố định, không sửa được.
        // Khi chọn "Vắng có phép" → giảng viên phải nhập lý do.
        const syncReasonState = () => {
            const isPresent = document.getElementById('sap-grid-mark-present').checked;

            if (isPresent) {
                markReason.value = PRESENT_REASON;
                markReason.readOnly = true;
                markReason.classList.add('bg-body-tertiary');
            } else {
                markReason.value = '';
                markReason.readOnly = false;
                markReason.classList.remove('bg-body-tertiary');
                markReason.focus();
            }
        };

        document.getElementById('sap-grid-mark-present')
            ?.addEventListener('change', syncReasonState);

        document.getElementById('sap-grid-mark-excused')
            ?.addEventListener('change', syncReasonState);

        document.querySelectorAll('[data-sap-mark-url]').forEach((cell) => {
            const open = () => {
                if (! markModal || ! markForm) {
                    return;
                }

                markForm.action = cell.dataset.sapMarkUrl;
                markMember.value = cell.dataset.sapMarkMember ?? '';
                markName.textContent = cell.dataset.sapMarkName ?? '';
                activeCell = cell;

                // Mặc định chọn "Điểm danh" → nội dung cố định.
                document.getElementById('sap-grid-mark-present').checked = true;
                syncReasonState();

                markModal.show();
            };

            cell.addEventListener('click', open);
            cell.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    open();
                }
            });
        });

        // ------------------------------------------------------------------
        // Lưu điểm danh bằng AJAX — KHÔNG tải lại trang (giữ nguyên vị trí
        // đang xem và các bộ lọc đang áp dụng).
        // ------------------------------------------------------------------
        const markSubmit = document.getElementById('sap-grid-mark-submit');

        markForm?.addEventListener('submit', async (event) => {
            event.preventDefault();

            if (! window.axios) {
                return;
            }

            const status = markForm.querySelector('input[name="status"]:checked')?.value ?? 'present';
            const reason = markReason.value.trim();

            if (! reason) {
                markReason.focus();

                return;
            }

            markSubmit.disabled = true;
            markSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Đang lưu...';

            try {
                const response = await window.axios.post(markForm.action, {
                    member_id: markMember.value,
                    status,
                    reason,
                });

                // Đóng popup.
                markModal?.hide();

                // Cập nhật ngay ô vừa điểm danh (không cần reload).
                const payload = response.data?.data;

                if (payload && activeCell) {
                    applyMarkToCell(activeCell, payload);
                }

                window.sapToast?.(response.data?.message ?? 'Đã lưu điểm danh.', 'success');
            } catch (error) {
                const message = error.response?.data?.message
                    ?? error.response?.data?.errors?.reason?.[0]
                    ?? 'Không lưu được điểm danh. Vui lòng thử lại.';

                window.sapToast?.(message, 'danger');
            } finally {
                markSubmit.disabled = false;
                markSubmit.innerHTML = '<i class="bi bi-check-lg me-1"></i>Lưu';
            }
        });

        /**
         * Áp trạng thái mới cho ô lưới (dùng khi lưu bằng AJAX).
        */
        function applyMarkToCell(cell, payload) {
            const meta = {
                present: { tone: 'is-present', display: 'present', label: 'Đúng giờ' },
                late: { tone: 'is-late', display: 'late', label: 'Đi muộn' },
                absent: { tone: 'is-absent', display: 'absent', label: 'Vắng không phép' },
                excused: { tone: 'is-excused', display: 'excused', label: 'Vắng có phép' },
                pending: { tone: 'is-pending', display: 'pending', label: 'Chưa điểm danh' },
            }[payload.status] ?? { tone: 'is-pending', display: 'pending', label: 'Chưa điểm danh' };

            cell.classList.remove(
                'is-present', 'is-late', 'is-absent', 'is-excused', 'is-allowed', 'is-pending',
                'sap-grid-cell--present', 'sap-grid-cell--late', 'sap-grid-cell--absent',
                'sap-grid-cell--excused', 'sap-grid-cell--pending'
            );

            cell.classList.add(meta.tone);
            cell.classList.add(`sap-grid-cell--${meta.display}`);

            const tooltip = payload.member_name ? `${payload.member_name} — ${meta.label}` : meta.label;

            cell.setAttribute('title', tooltip);
            cell.setAttribute('aria-label', tooltip);

            // Ô đã điểm danh → không bấm được nữa.
            cell.removeAttribute('data-sap-mark-url');
            cell.removeAttribute('role');
            cell.removeAttribute('tabindex');
            cell.classList.remove('is-clickable');

            // Cập nhật giờ điểm danh.
            const metaBox = cell.querySelector('.sap-grid-cell-meta');

            if (metaBox) {
                let time = metaBox.querySelector('small.text-muted');

                if (payload.checked_in_at) {
                    const label = new Date(payload.checked_in_at).toLocaleTimeString('vi-VN', {
                        hour: '2-digit',
                        minute: '2-digit',
                    });

                    if (! time) {
                        time = document.createElement('small');
                        time.className = 'text-muted';
                        metaBox.prepend(time);
                    }

                    time.innerHTML = `<i class="bi bi-clock me-1"></i>${label}`;
                } else if (time) {
                    time.remove();
                }

                // Cập nhật ghi chú.
                let note = metaBox.querySelector('.sap-grid-cell-note');

                if (payload.note && ['excused', 'absent'].includes(payload.status)) {
                    if (! note) {
                        note = document.createElement('small');
                        note.className = 'sap-grid-cell-note';
                        metaBox.appendChild(note);
                    }

                    note.textContent = payload.note;
                    note.setAttribute('title', payload.note);
                } else if (note) {
                    note.remove();
                }
            }

            // Nháy sáng để giảng viên nhận biết ô vừa cập nhật.
            cell.classList.add('is-realtime-flash');
            window.setTimeout(() => cell.classList.remove('is-realtime-flash'), 3000);

            // Cập nhật số liệu thống kê.
            updateStatCounts(payload.status);
        }

        /**
         * Cập nhật số liệu thống kê sau khi điểm danh bằng AJAX.
        */
        function updateStatCounts(status) {
            // Trừ 1 ở trạng thái cũ (chưa điểm danh) và cộng 1 ở trạng thái mới.
            const pendingEl = document.getElementById('sap-stat-pending');
            const targetEl = document.getElementById(`sap-stat-${status}`);

            if (pendingEl && status !== 'pending') {
                const value = Math.max(0, Number(pendingEl.textContent || 0) - 1);
                pendingEl.textContent = String(value);
            }

            if (targetEl) {
                targetEl.textContent = String(Number(targetEl.textContent || 0) + 1);
            }

            // Cập nhật tổng trên biểu đồ.
            const totalEl = document.querySelector('.sap-donut-value');

            if (totalEl && status !== 'pending') {
                totalEl.textContent = String(Number(totalEl.textContent || 0) + 1);
            }
        }

        // ------------------------------------------------------------------
        // Biểu đồ tròn — thống kê duy nhất của phiên.
        // ------------------------------------------------------------------
        const donutCanvas = document.getElementById('sap-session-donut');

        if (donutCanvas && window.sapCharts) {
            window.sapCharts.initDoughnutChart(
                'sap-session-donut',
                {!! $donutLabelsJson !!},
                {!! $donutDataJson !!}
            );
        }

        // ------------------------------------------------------------------
        // Xác nhận yêu cầu điểm danh thủ công.
        // ------------------------------------------------------------------
        window.sapCheckInReview?.({
            reviewUrl: @json(route('organization.attendance.reviews.review')),
            onReviewed: () => {
                // Tải lại trang để cập nhật lưới trạng thái & danh sách yêu cầu.
                window.setTimeout(() => window.location.reload(), 600);
            },
        });

        // ------------------------------------------------------------------
        // Realtime: cập nhật lưới + thống kê khi có sinh viên điểm danh.
        // ------------------------------------------------------------------

        // Cập nhật lưới ô trạng thái.
        window.sapRealtimeGrid?.({
            gridId: 'sap-session-grid',
            sessionId: @json((int) $session->id),
            avatarOnly: @json($gridViewMode === 'avatar'),
            stats: {
                present: 'sap-stat-present',
                late: 'sap-stat-late',
                absent: 'sap-stat-absent',
                excused: 'sap-stat-excused',
                pending: 'sap-stat-pending',
            },
        });

        // Kết nối WebSocket (tự fallback sang polling nếu lỗi).
        window.sapRealtime?.({
            sessionId: @json((int) $session->id),
            organizationId: @json((int) $organization->id),
            pollUrl: @json(route('organization.attendance.records.recent', $session)),
        });

        // ------------------------------------------------------------------
        // Bộ lọc tức thì: gõ tìm kiếm / đổi trạng thái là lọc ngay trong lưới.
        // ------------------------------------------------------------------
        window.sapGridFilter?.({
            gridId: 'sap-session-grid',
            searchInput: '#sap-grid-search',
            statusSelect: '#sap-grid-status',
            viewSelect: '#sap-grid-view',
            emptyEl: '#sap-grid-empty',
            countEl: '#sap-grid-count',
        });
    </script>
@endpush
