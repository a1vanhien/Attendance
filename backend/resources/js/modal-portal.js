/**
 * MODAL PORTAL — chuyển mọi `.modal` ra thẳng thẻ <body>.
 *
 * VÌ SAO CẦN:
 *   Bootstrap gắn `.modal-backdrop` vào trực tiếp <body> với `z-index: 1050`,
 *   còn `.modal` dùng `z-index: 1055`. Nhưng nếu `.modal` nằm BÊN TRONG một
 *   phần tử tạo stacking context (ví dụ `.sap-card > * { position: relative;
 *   z-index: 1 }` hay `.sap-card { overflow: hidden }`), thì `z-index: 1055`
 *   của modal chỉ được so sánh TRONG stacking context đó → modal vẽ DƯỚI
 *   backdrop của chính nó → popup bị "màn đen" phủ, không bấm được.
 *
 *   Đây chính là lỗi ở ảnh người dùng gửi (popup "Thêm đơn vị mới" bị phủ
 *   đen, nút bấm không hoạt động).
 *
 * CÁCH SỬA:
 *   Dọn sạch mọi `.modal` (kể cả modal sinh động) → `document.body.appendChild()`.
 *   Sau đó modal nằm cùng cấp với backdrop → so sánh z-index toàn cục đúng
 *   (1055 > 1050) → modal luôn nằm TRÊN backdrop, bấm được.
 *
 *   Việc di chuyển KHÔNG làm hỏng gì:
 *     - Bootstrap giữ tham chiếu theo phần tử (`this._element`), không theo vị trí.
 *     - `data-bs-target="#id"` vẫn `querySelector` được sau khi chuyển.
 *     - Form bên trong modal vẫn submit bình thường (form nằm trong modal).
 *     - Bảo đảm modal không còn bị `overflow: hidden` của card cắt mất.
 */

/** Đánh dấu modal đã được chuyển → không chuyển lại nhiều lần. */
const PORTAL_ATTR = 'data-sap-modal-portal';

/**
 * Chuyển một modal ra <body> (idempotent).
 *
 * @param {HTMLElement} modal
 */
function moveToBody(modal) {
    if (!modal || modal.getAttribute(PORTAL_ATTR) === '1') {
        return;
    }

    // Đánh dấu TRƯỚC khi chuyển để tránh vòng lặp vô hạn với MutationObserver.
    modal.setAttribute(PORTAL_ATTR, '1');

    if (modal.parentElement === document.body) {
        return;
    }

    document.body.appendChild(modal);
}

/**
 * Quét toàn bộ tài liệu và chuyển mọi modal ra <body>.
 */
function portalAll() {
    document.querySelectorAll('.modal').forEach(moveToBody);
}

/**
 * Khởi tạo modal portal.
 */
export function initModalPortal() {
    portalAll();

    // Modal có thể được thêm LẠI sau khi load (partial render bằng AJAX,
    // Turbo/htmx, v.v.) → theo dõi thay đổi DOM để chuyển kịp thời.
    const observer = new MutationObserver((mutations) => {
        for (const mutation of mutations) {
            mutation.addedNodes.forEach((node) => {
                if (!(node instanceof HTMLElement)) {
                    return;
                }

                if (node.classList.contains('modal')) {
                    moveToBody(node);
                }

                node.querySelectorAll?.('.modal').forEach(moveToBody);
            });
        }
    });

    observer.observe(document.body, { childList: true, subtree: true });

    // Dọn observer khi rời trang (SPA-style navigation).
    window.addEventListener('pageshow', () => portalAll(), { once: true });
}

export default initModalPortal;
