{{--
    Thẻ trạng thái điểm danh (dùng trong LƯỚI danh sách tham gia của phiên).

    Màu:
      - XAN (present)  : đã điểm danh đúng thời gian
      - VÀNG (late)    : điểm danh muộn
      - ĐỎ (absent)   : vắng mặt (chỉ hiện khi phiên ĐÃ KẾT THÚC)
      - TRẮNG (pending): chưa điểm danh
      - HỒNG (excused) : vắng có phép (đã có lý do)
      - XÁM            : được phép (ghi đè trạng thái / chưa hợp lệ)

    Props:
      $record   — AttendanceRecord
      $session  — AttendanceSession (để biết phiên đã kết thúc chưa)
      $canMark  — có quyền đổi trạng thái không
      $viewMode — 'detail' (tên + ảnh) | 'avatar' (chỉ ảnh)
--}}
@props([
    'record' => null,
    'session' => null,
    'canMark' => false,
    'viewMode' => 'detail',
    'reviewByMember' => null,
])

@php
    $status = $record?->status ?? 'pending';

    // Phiên đã kết thúc chưa (đóng / huỷ) → mới coi "chưa điểm danh" là vắng mặt.
    $sessionEnded = in_array($session?->status, ['closed', 'cancelled'], true);

    // Trạng thái hiển thị:
    //  - pending + phiên đã kết thúc  → 'absent' (đỏ)
    //  - pending + phiên đang mở      → 'pending' (trắng)
    $displayStatus = match (true) {
        $status === 'pending' && $sessionEnded => 'absent',
        default => $status,
    };

    // "Vắng có phép" (excused) → HỒNG.
    // "Vắng mặt có lý do / được phép" (absent nhưng có ghi chú) → XÁM.
    $isExcusedByReason = $status === 'absent' && $record?->note;

    $tone = match (true) {
        $displayStatus === 'present' => 'is-present',
        $displayStatus === 'late' => 'is-late',
        $displayStatus === 'excused' => 'is-excused',
        $isExcusedByReason => 'is-allowed',
        $displayStatus === 'absent' => 'is-absent',
        default => 'is-pending',
    };

    $label = match (true) {
        $displayStatus === 'present' => 'Đúng giờ',
        $displayStatus === 'late' => 'Đi muộn',
        $displayStatus === 'excused' => 'Vắng có phép',
        $isExcusedByReason => 'Có phép',
        $displayStatus === 'absent' => 'Vắng không phép',
        default => 'Chưa điểm danh',
    };

    // Chỉ cho bấm đổi trạng thái khi SV CHƯA điểm danh (pending).
    $clickable = $canMark && $status === 'pending';

    // Chế độ hiển thị: chỉ ảnh → gọn, không hiện tên / giờ / ghi chú.
    $avatarOnly = $viewMode === 'avatar';

    // Mô tả trạng thái dùng cho tooltip + aria-label (vì không in nhãn vào ô).
    $tooltip = $record?->member?->full_name
        ? $record->member->full_name.' — '.$label
        : $label;

    // Yêu cầu xác nhận thủ công đang chờ của thành viên này (nếu có).
    //
    // Ô lưới sẽ NHẤP NHÁY xanh/đỏ để giảng viên nhận biết ngay ai đang
    // chờ xác nhận — trước khi đóng phiên phải xử lý hết các yêu cầu này.
    //
    // `$reviewByMember` là map member_id => CheckInReview (yêu cầu đầu tiên).
    $review = $reviewByMember instanceof \Illuminate\Support\Collection
        ? $reviewByMember->get((int) ($record?->member_id))
        : null;

    $hasReview = $review instanceof \App\Models\CheckInReview;

    $reviewReason = $hasReview ? \App\Models\CheckInReview::reasonLabel($review->reason_type) : null;
    $reviewTone = $hasReview && $review->reason_type === 'gps' ? 'is-review-gps' : 'is-review-face';

    if ($hasReview) {
        $tooltip = ($record?->member?->full_name ?? '')
            .' — '.$reviewReason.' (chờ giảng viên xác nhận)';
    }
@endphp

<div class="sap-grid-cell sap-grid-cell--{{ $displayStatus }} {{ $tone }} {{ $clickable ? 'is-clickable' : '' }} {{ $avatarOnly ? 'is-compact' : '' }} {{ $hasReview ? $reviewTone : '' }}"
     data-sap-record-id="{{ $record?->getKey() }}"
     data-sap-member-id="{{ $record?->member_id }}"
     @if ($clickable)
         role="button"
         tabindex="0"
         data-sap-mark-url="{{ route('organization.attendance.records.manual', $session) }}"
         data-sap-mark-member="{{ $record?->member_id }}"
         data-sap-mark-name="{{ $record?->member?->full_name ?? '' }}"
         data-sap-mark-record="{{ $record?->getKey() }}"
         title="Bấm để điểm danh hoặc đánh dấu vắng có phép"
     @else
         title="{{ $tooltip }}"
     @endif
     aria-label="{{ $tooltip }}">

    <div class="sap-grid-cell-avatar">
        <x-avatar :member="$record?->member" :name="$record?->member?->full_name" :size="36" />

        {{-- Huy hiệu nhấp nháy: thành viên đang chờ giảng viên xác nhận. --}}
        @if ($hasReview)
            <span class="sap-grid-cell-review-badge" title="{{ $reviewReason }} — chờ giảng viên xác nhận">
                <i class="bi bi-exclamation-triangle-fill"></i>
            </span>
        @endif
    </div>

    {{-- Tên / giờ / ghi chú luôn được render.
         Chế độ "chỉ ảnh" chỉ ẩn chúng bằng class `is-compact` (CSS),
         nhờ vậy người dùng đổi qua lại không phải tải lại trang. --}}
    <div class="sap-grid-cell-name">
        {{ $record?->member?->full_name ?? '—' }}
    </div>

    <div class="sap-grid-cell-meta">
        @if ($record?->checked_in_at)
            <small class="text-muted">
                <i class="bi bi-clock me-1"></i>{{ $record->checked_in_at->format('H:i') }}
            </small>
        @endif

        @if (in_array($displayStatus, ['excused', 'absent'], true) && $record?->note)
            <small class="sap-grid-cell-note" title="{{ $record->note }}">
                {{ $record->note }}
            </small>
        @endif
    </div>
</div>
