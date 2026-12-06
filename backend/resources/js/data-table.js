/**
 * BẢNG DANH SÁCH GỌN — tự co giãn vùng cuộn để vừa 1 màn hình.
 *
 * Vấn đề: bảng dài làm trang bị kéo dài, người dùng phải cuộn xuống để xem
 * hết danh sách.
 *
 * Giải pháp: vùng bảng cuộn BÊN TRONG khối thẻ, chiều cao được tính động
 * theo phần không gian còn trống của viewport → danh sách luôn nằm gọn trong
 * 1 khung hình, tiêu đề cột dính ở đỉnh.
 *
 * Cơ chế:
 *   - `ResizeObserver` theo dõi kích thước thẻ chứa bảng.
 *   - `window.resize` + `scroll` (ẩn thanh nổi) để cập nhật lại.
 *   - Bảng ngắn hơn vùng cuộn → không cuộn được (max-height tự co lại).
 */

/**
 * Tính chiều cao tối đa cho vùng cuộn của bảng.
 *
 * @param {HTMLElement} scrollEl  Vùng cuộn (`.sap-table-scroll`).
 * @returns {number} Chiều cao tối đa (px).
 */
function computeMaxHeight(scrollEl) {
    // Khoảng cách an toàn giữa bảng và mép dưới viewport.
    const SAFE_BOTTOM = 24;

    // Vị trí bảng so với đỉnh viewport.
    const top = scrollEl.getBoundingClientRect().top + window.scrollY;

    // Chiều cao khả dụng = viewport - vị trí bảng - khoảng đệm dưới.
    const available = window.innerHeight - top - SAFE_BOTTOM;

    // Không cho vùng cuộn nhỏ hơn mức tối thiểu (tránh lỗi bố cục).
    return Math.max(240, Math.round(available));
}

/**
 * Gán chiều cao cho vùng cuộn của bảng.
 *
 * @param {HTMLElement} scrollEl
 */
function applyHeight(scrollEl) {
    const max = computeMaxHeight(scrollEl);

    // Nếu bảng ngắn hơn vùng cuộn → bỏ giới hạn (không tạo thanh cuộn thừa).
    const contentHeight = scrollEl.scrollHeight;

    if (contentHeight <= max) {
        scrollEl.style.maxHeight = '';
        scrollEl.dataset.tableFit = 'full';

        return;
    }

    scrollEl.style.maxHeight = `${max}px`;
    scrollEl.dataset.tableFit = 'scroll';
}

/**
 * Khởi tạo toàn bộ bảng gọn trên trang.
 */
function initDataTables() {
    // Áp dụng cho mọi bảng trong `.table-responsive` (class Bootstrap dùng
    // khắp hệ thống) → không cần sửa từng file view.
    const tables = document.querySelectorAll('.table-responsive');

    if (tables.length === 0) {
        return;
    }

    const update = () => {
        tables.forEach(applyHeight);
    };

    // Áp dụng ngay khi DOM sẵn sàng.
    update();

    // Theo dõi thay đổi kích thước (sidebar thu gọn, thanh nổi đổi, v.v.).
    if ('ResizeObserver' in window) {
        const observer = new ResizeObserver(update);

        tables.forEach((table) => observer.observe(table.parentElement ?? table));
    }

    // Đóng góp: thanh nổi ở đáy che mất chỗ → cần chừa thêm.
    window.addEventListener('resize', update, { passive: true });

    // Khi cuộn trang, vị trí bảng đổi theo → tính lại (rẻ hơn so với
    // ResizeObserver liên tục bắt layout).
    let ticking = false;

    window.addEventListener('scroll', () => {
        if (ticking) {
            return;
        }

        ticking = true;

        window.requestAnimationFrame(() => {
            update();
            ticking = false;
        });
    }, { passive: true });

    // Nội dung bảng có thể đổi sau khi tải (load thêm, filter) → tính lại.
    if ('MutationObserver' in window) {
        const observer = new MutationObserver(() => update());

        tables.forEach((table) => observer.observe(table, { childList: true, subtree: true }));
    }
}

export { initDataTables };
