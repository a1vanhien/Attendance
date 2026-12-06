/**
 * Lọc lưới điểm danh tức thì (client-side, không tải lại trang).
 *
 * Bộ lọc áp dụng cho các ô đang có trong DOM:
 *   - Tìm kiếm: theo tên / mã sinh viên.
 *   - Trạng thái: present | late | absent | excused | pending.
 *
 * Ô bị ẩn khỏi DOM (`hidden`) thay vì xoá khỏi markup, để khi bỏ lọc
 * thì ô hiện lại đúng chỗ (không phải render lại từ đầu).
 *
 * Sự kiện phát ra ra ngoài:
 *  - `sap:grid-filter` — detail: { search, status, visible, total }
 */

const STATUS_ALIASES = {
    present: ['present'],
    late: ['late'],
    absent: ['absent'],
    excused: ['excused'],
    pending: ['pending'],
};

/**
 * Bắt đầu bộ lọc tức thì cho lưới.
 *
 * @param {object} options
 * @param {string} options.gridId       Id của container `.sap-grid`.
 * @param {string} options.searchInput  Selector của ô tìm kiếm.
 * @param {string} options.statusSelect Selector của select trạng thái.
 * @param {string} options.viewSelect   Selector của select cách hiển thị.
 * @param {string} options.emptyEl      Selector của thông báo "không có kết quả".
 * @param {string} [options.countEl]    Selector của badge tổng số.
 */
export function initGridFilter(options) {
    const {
        gridId = 'sap-session-grid',
        searchInput = '#sap-grid-search',
        statusSelect = '#sap-grid-status',
        viewSelect = '#sap-grid-view',
        emptyEl = '#sap-grid-empty',
        countEl = '#sap-grid-count',
    } = options;

    const grid = document.getElementById(gridId);

    if (! grid) {
        return null;
    }

    const searchBox = document.querySelector(searchInput);
    const statusBox = document.querySelector(statusSelect);
    const viewBox = document.querySelector(viewSelect);
    const emptyBox = document.querySelector(emptyEl);
    const countBox = document.querySelector(countEl);

    /**
     * Trạng thái hiển thị của một ô.
     *
     * Ô "chưa điểm danh" khi phiên đã kết thúc sẽ hiển thị như VẮNG MẶT —
     * nên cần đọc class `sap-grid-cell--*` đã render sẵn thay vì suy từ data.
     */
    const readStatus = (cell) => {
        const classes = cell.classList;
        const mapping = [
            ['sap-grid-cell--present', 'present'],
            ['sap-grid-cell--late', 'late'],
            ['sap-grid-cell--excused', 'excused'],
            ['sap-grid-cell--absent', 'absent'],
            ['sap-grid-cell--pending', 'pending'],
        ];

        for (const [cls, status] of mapping) {
            if (classes.contains(cls)) {
                return status;
            }
        }

        return 'pending';
    };

    const readSearchText = (cell) => {
        const name = cell.querySelector('.sap-grid-cell-name')?.textContent ?? '';
        const aria = cell.getAttribute('aria-label') ?? '';
        const title = cell.getAttribute('title') ?? '';

        return `${name} ${aria} ${title}`.toLowerCase();
    };

    function apply() {
        const term = (searchBox?.value ?? '').trim().toLowerCase();
        const status = statusBox?.value ?? '';
        const view = viewBox?.value ?? 'detail';

        const cells = Array.from(grid.querySelectorAll('[data-sap-record-id]'));

        let visible = 0;

        cells.forEach((cell) => {
            const matchStatus = ! status || (STATUS_ALIASES[status] ?? [status]).includes(readStatus(cell));
            const matchTerm = ! term || readSearchText(cell).includes(term);

            const show = matchStatus && matchTerm;

            cell.hidden = ! show;

            if (show) {
                visible += 1;
            }
        });

        // Chế độ hiển thị: "chi tiết" (tên + ảnh) hoặc "chỉ ảnh".
        applyViewMode(view);

        // Thông báo khi không còn ô nào khớp.
        if (emptyBox) {
            emptyBox.classList.toggle('d-none', visible > 0);
        }

        // Cập nhật badge tổng số.
        if (countBox) {
            const total = cells.length;
            countBox.textContent = term || status ? String(visible) : String(total);
        }

        // Đồng bộ URL (để F5 / chia sẻ link giữ nguyên bộ lọc).
        syncUrl(term, status, view);

        window.dispatchEvent(
            new CustomEvent('sap:grid-filter', {
                detail: { search: term, status, visible, total: cells.length },
            })
        );
    }

    /**
     * Áp dụng chế độ hiển thị của lưới (chi tiết / chỉ ảnh).
     *
     * - 'detail' → ô hiện tên + ảnh + giờ/ghi chú.
     * - 'avatar' → ô gọn, chỉ hiện ảnh đại diện.
     *
     * Hàm này được gọi cả khi vừa tải trang (URL có ?view=avatar),
     * nên trạng thái ban đầu luôn khớp với lựa chọn trong dropdown.
     */
    function applyViewMode(view) {
        const avatarOnly = view === 'avatar';

        grid.classList.toggle('sap-grid--avatar', avatarOnly);

        grid.querySelectorAll('[data-sap-record-id]').forEach((cell) => {
            cell.classList.toggle('is-compact', avatarOnly);
        });
    }

    function syncUrl(term, status, view) {
        const params = new URLSearchParams(window.location.search);

        if (term) {
            params.set('search', term);
        } else {
            params.delete('search');
        }

        if (status) {
            params.set('status', status);
        } else {
            params.delete('status');
        }

        if (view && view !== 'detail') {
            params.set('view', view);
        } else {
            params.delete('view');
        }

        // Đổi bộ lọc → quay về trang 1 (kết quả đã lọc có thể chỉ còn 1 trang).
        params.delete('page');

        const query = params.toString();
        const url = `${window.location.pathname}${query ? `?${query}` : ''}`;

        window.history.replaceState({}, '', url);
    }

    // Tìm kiếm: gõ là lọc ngay (không cần bấm nút).
    searchBox?.addEventListener('input', debounce(apply, 180));

    // Lọc trạng thái / cách hiển thị: đổi là áp dụng ngay.
    statusBox?.addEventListener('change', apply);
    viewBox?.addEventListener('change', apply);

    // Bấm nút "Lọc" → không tải lại trang, chỉ lọc tại chỗ.
    document.getElementById('sap-grid-filter-form')?.addEventListener('submit', (event) => {
        event.preventDefault();
        apply();
    });

    // Nút "Xoá lọc" → reset tại chỗ.
    document.getElementById('sap-grid-filter-reset')?.addEventListener('click', (event) => {
        event.preventDefault();

        if (searchBox) {
            searchBox.value = '';
        }

        if (statusBox) {
            statusBox.value = '';
        }

        apply();
    });

    // Chế độ "chỉ ảnh" chỉ là hiển thị → không cần tải lại trang.
    // `apply()` đã gọi `applyViewMode()` nên không cần listener riêng.
    apply();

    return { apply };
}

/**
 * Trì hoãn gọi hàm (debounce).
 */
function debounce(fn, wait) {
    let timer = null;

    return (...args) => {
        window.clearTimeout(timer);
        timer = window.setTimeout(() => fn(...args), wait);
    };
}

export default { initGridFilter };
