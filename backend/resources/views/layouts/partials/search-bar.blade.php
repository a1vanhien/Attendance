{{--
    THANH TÌM KIẾM + BỘ LỌC — NỔI Ở TRÊN, CHÍNH GIỮA.

    KHÔNG có nền/viền (nền trong suốt) → chỉ còn ô nhập + các nút icon.
      1. Ô nhập từ khoá  → gõ là tìm ngay (không cần bấm nút).
      2. Mỗi BỘ LỌC    → 1 nút icon riêng, ấn vào mới hiện danh sách lựa chọn
                          (dropdown) — dropdown đó mới là popup.

    Trên MÀN HÌNH NHỎ (điện thoại): thanh tự thu ngắn lại thành 1 nút icon;
    ấn vào → mở rộng ra đủ ô nhập + các nút lọc (xem `contextual-search.js`).

    Danh sách bộ lọc được đọc từ form lọc do server render sẵn trên trang
    (`data-list-filter`) → mỗi tab có bộ lọc riêng, không cần viết lại.
--}}
<div class="sap-search-bar" id="sap-dock-search"
     data-search-placeholder="Nhập từ khoá để tìm..."
     data-search-collapsed="true">
    {{-- Nút thu gọn / mở rộng (chỉ hiện trên màn hình nhỏ) --}}
    <button type="button" class="sap-search-bar-toggle" id="sap-search-toggle"
            aria-label="Mở tìm kiếm" aria-expanded="false">
        <i class="bi bi-search"></i>
    </button>

    {{-- Ô nhập từ khoá — gõ là tìm ngay --}}
    <div class="sap-search-bar-field">
        <i class="bi bi-search"></i>
        <input type="search" id="sap-dock-search-input"
               placeholder="Nhập từ khoá để tìm..." autocomplete="off" aria-label="Tìm kiếm">
    </div>

    {{-- Các nút icon bộ lọc — mỗi bộ lọc 1 nút, ấn vào mới hiện danh sách --}}
    <div id="sap-dock-search-filters" class="sap-search-bar-filters" hidden></div>
</div>
