{{--
    EMPTY STATE — ô trống dùng chung cho mọi bảng / danh sách.

    Mục đích: chuẩn hóa thông điệp "chưa có dữ liệu" trên toàn website —
    ngắn gọn, có icon, và (nếu có) gợi ý hành động tiếp theo.

    Props:
        - `message`  : thông điệp chính (bắt buộc).
        - `icon`     : icon Bootstrap Icons (mặc định `bi-inbox`).
        - `action`   : HTML nút/link hành động (tùy chọn) — thường là
                      nút "Tạo ..." đặt cạnh tiêu đề bảng.
        - `colspan`  : số cột cần span (mặc định 1).
--}}
@props([
    'message',
    'icon' => 'bi-inbox',
    'action' => null,
    'colspan' => 1,
])

<div class="sap-empty-state text-center text-muted py-4" colspan="{{ $colspan }}">
    <i class="bi {{ $icon }} sap-empty-state-icon" aria-hidden="true"></i>
    <p class="mb-0">{{ $message }}</p>

    @if ($action)
        <div class="mt-2">{{ $action }}</div>
    @endif
</div>
