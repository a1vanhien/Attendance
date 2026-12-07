/**
 * THANH ĐIỀU HƯỚNG NỔI — hỗ trợ cuộn ngang.
 *
 * Thanh nổi ở đáy hiển thị HẾT các mục của vai trò. Khi số mục vượt quá
 * chiều rộng màn hình (vai trò quản trị ~10 mục), thanh cho phép cuộn ngang.
 *
 * Việc hỗ trợ:
 *   1. Tự cuộn mục đang ACTIVE vào tầm nhìn khi trang vừa tải.
 *   2. Cuộn mượt khi người dùng kéo chuột / vuốt.
 *   3. Giữ mục active luôn nổi bật sau khi điều hướng (SPA không có, nhưng
 *      vẫn hữu ích khi bấm lại cùng trang).
 */

function initGlassNav() {
    const nav = document.querySelector('.sap-glass-nav');
    const inner = document.querySelector('.sap-glass-nav-inner');

    if (!nav || !inner) {
        return;
    }

    /**
     * Cuộn một mục vào giữa tầm nhìn của thanh.
     */
    const scrollIntoView = (element) => {
        if (!element) {
            return;
        }

        const target = element.offsetLeft - (inner.clientWidth / 2) + (element.offsetWidth / 2);

        inner.scrollTo({
            left: Math.max(0, target),
            behavior: 'smooth',
        });
    };

    // Mục đang active → cuộn vào tầm nhìn.
    const active = inner.querySelector('.sap-glass-nav-item.is-active');

    if (active) {
        // Chờ 1 nhịp để thanh có kích thước đúng rồi mới tính vị trí.
        window.setTimeout(() => scrollIntoView(active), 120);
    }

    // Bấm vào mục nào → cuộn mục đó vào giữa (mượt, không giật).
    inner.querySelectorAll('.sap-glass-nav-item').forEach((item) => {
        item.addEventListener('click', () => {
            window.setTimeout(() => scrollIntoView(item), 60);
        });
    });
}

export { initGlassNav };
