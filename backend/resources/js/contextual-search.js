/**
 * TÌM KIẾM NHANH — thanh nổi ở trên, chính giữa, theo ngữ cảnh trang hiện tại.
 *
 * Vấn đề: mỗi trang danh sách có sẵn một thanh tìm kiếm + bộ lọc riêng
 * (tìm tên/mã, lọc đơn vị, lọc vai trò, lọc trạng thái...). Thanh đó chiếm
 * nhiều chỗ và lặp lại ở mọi trang.
 *
 * Giải pháp:
 *   - Xóa thanh tìm kiếm/lọc cũ khỏi các trang danh sách.
 *   - Hợp nhất vào thanh nổi ở GIỮA trên: ô tìm kiếm + BỘ LỌC của chính
 *     trang đó (mỗi bộ lọc là 1 nút icon, ấn vào mới hiện danh sách).
 *   - Gõ là TÌM NGAY (realtime): dùng `fetch` lấy HTML trang hiện tại kèm
 *     tham số tìm kiếm/lọc, rồi thay thế bảng + phân trang — KHÔNG reload
 *     toàn trang.
 *
 * Cách lấy bộ lọc: đọc `<form method="GET">` đang có trên trang (do server
 * render sẵn) → lấy toàn bộ select/input của form đó. Nhờ vậy mọi trang
 * danh sách đều dùng chung được mà không phải viết riêng từng tab.
 */

/** Overlay tìm kiếm. */
function searchOverlay() {
    return document.getElementById('sap-dock-search');
}

/** Ô nhập từ khoá. */
function searchInput() {
    return document.getElementById('sap-dock-search-input');
}

/**
 * Tìm form lọc của trang hiện tại.
 *
 * Ưu tiên form được đánh dấu bằng `data-list-filter`; nếu không có thì tìm
 * form GET đầu tiên có ô tìm kiếm (`input[name="search"]`).
 *
 * @returns {HTMLFormElement|null}
 */
function findFilterForm() {
    const marked = document.querySelector('form[data-list-filter]');

    if (marked) {
        return marked;
    }

    return document.querySelector('form[method="GET"] input[name="search"]')?.closest('form') ?? null;
}

/**
 * Nhãn tiếng Việt cho các bộ lọc không có `<label>` sẵn.
 *
 * Form lọc cũ chỉ có `placeholder` / tên field — không có label → dùng bảng
 * tra cứu để hiển thị đúng tên tiếng Việt.
 */
const FILTER_LABELS = {
    department_id: 'Đơn vị',
    role_id: 'Vai trò',
    status: 'Trạng thái',
    course_id: 'Khóa học',
    class_id: 'Lớp học',
    session_id: 'Phiên điểm danh',
    method_id: 'Phương thức',
    group: 'Nhóm',
    kind: 'Loại',
    view: 'Hiển thị',
    period: 'Khoảng thời gian',
    date: 'Ngày',
    month: 'Tháng',
    year: 'Năm',
    plan: 'Gói dịch vụ',
    level: 'Cấp bậc',
    type: 'Loại',
    state: 'Trạng thái',
};

/**
 * Chuẩn hoá tên field thành nhãn tiếng Việt.
 *
 * @param {string} name
 * @returns {string}
 */
function humanizeFilter(name) {
    if (FILTER_LABELS[name]) {
        return FILTER_LABELS[name];
    }

    // `course_id` → `Course` → `Course` (viết hoa chữ đầu).
    const cleaned = name.replace(/_id$/, '').replace(/_/g, ' ');

    if (cleaned === '') {
        return name;
    }

    return cleaned.charAt(0).toUpperCase() + cleaned.slice(1);
}

/**
 * Gom các control lọc (select / input) của form.
 *
 * @param {HTMLFormElement|null} form
 * @returns {Array<{name: string, type: string, label: string, value: string, options: Array}>}
 */
function collectFilters(form) {
    const filters = [];

    if (!form) {
        return filters;
    }

    form.querySelectorAll('select, input[type="search"], input[type="text"]').forEach((control) => {
        if (!control.name || control.name === 'search') {
            return;
        }

        // Bỏ qua control đang ẩn (điều kiện hiển thị theo trạng thái).
        if (control.closest('[hidden]')) {
            return;
        }

        // Ưu tiên label thật → sau đó tới placeholder → cuối cùng là tên field.
        const label = control.closest('.col-md-1, .col-md-2, .col-md-3, .col-md-4, .col-md-5, .col-md-6, .col-12')
            ?.querySelector('label')
            ?.textContent?.trim()
            || control.getAttribute('placeholder')?.trim()
            || humanizeFilter(control.name);

        if (control.tagName === 'SELECT') {
            filters.push({
                name: control.name,
                type: 'select',
                label: label || humanizeFilter(control.name),
                value: control.value,
                icon: filterIcon(control.name),
                options: [...control.options].map((option) => ({
                    value: option.value,
                    label: option.textContent.trim(),
                })),
            });

            return;
        }

        filters.push({
            name: control.name,
            type: 'text',
            label: label || humanizeFilter(control.name),
            value: control.value,
            icon: filterIcon(control.name),
            options: [],
        });
    });

    return filters;
}

/**
 * Chọn icon Bootstrap Icons phù hợp cho bộ lọc, dựa theo tên field.
 *
 * @param {string} name  Tên field.
 * @returns {string}  Class của icon (vd: `bi-building`).
 */
function filterIcon(name) {
    const key = String(name || '').toLowerCase();

    if (key.includes('status') || key.includes('state')) {
        return 'bi-toggle-on';
    }

    if (key.includes('role')) {
        return 'bi-person-badge';
    }

    if (key.includes('organization') || key.includes('org') || key.includes('department')
        || key.includes('unit') || key.includes('class') || key.includes('khoa')) {
        return 'bi-building';
    }

    if (key.includes('course') || key.includes('subject') || key.includes('mon')) {
        return 'bi-journal-bookmark';
    }

    if (key.includes('date') || key.includes('from') || key.includes('to') || key.includes('period')) {
        return 'bi-calendar-range';
    }

    if (key.includes('type') || key.includes('kind')) {
        return 'bi-tags';
    }

    if (key.includes('teacher') || key.includes('instructor') || key.includes('gv')) {
        return 'bi-person-video3';
    }

    if (key.includes('group') || key.includes('level') || key.includes('grade')) {
        return 'bi-collection';
    }

    return 'bi-filter';
}

/**
 * Vẽ các bộ lọc thành NÚT ICON riêng biệt — mỗi bộ lọc 1 icon, ấn vào
 * icon đó mới hiện danh sách lựa chọn (dropdown).
 *
 * @param {HTMLFormElement|null} form
 */
function renderFilters(form) {
    const container = document.getElementById('sap-dock-search-filters');

    if (!container) {
        return;
    }

    const filters = collectFilters(form);

    if (filters.length === 0) {
        container.innerHTML = '';
        container.hidden = true;

        return;
    }

    container.hidden = false;

    container.innerHTML = filters
        .map((filter) => {
            const id = `sap-search-filter-${filter.name}`;

            if (filter.type === 'select') {
                // Giá trị đang chọn.
                const current = filter.options.find((option) => option.value === filter.value);
                const currentLabel = current?.label ?? filter.label;
                const isActive = filter.value !== '';

                const options = filter.options
                    .map((option) => {
                        const selected = option.value === filter.value;

                        return `
                            <button type="button" class="sap-search-option${selected ? ' is-selected' : ''}"
                                    role="option" aria-selected="${selected ? 'true' : 'false'}"
                                    data-filter-value="${option.value}">
                                ${option.label}
                                ${selected ? '<i class="bi bi-check-lg"></i>' : ''}
                            </button>
                        `;
                    })
                    .join('');

                // Icon đại diện cho bộ lọc.
                const icon = filter.icon ?? 'bi-filter';

                return `
                    <div class="sap-search-filter${isActive ? ' is-active' : ''}" data-filter-chip="${filter.name}">
                        <button type="button" class="sap-search-filter-btn"
                                data-filter-toggle="${filter.name}"
                                data-filter-tip="${filter.label}${isActive ? ': ' + currentLabel : ''}"
                                aria-label="${filter.label}" aria-haspopup="listbox"
                                aria-expanded="false">
                            <i class="bi ${icon}"></i>
                            ${isActive ? '<span class="sap-search-filter-dot"></span>' : ''}
                        </button>

                        <div class="sap-search-filter-menu" id="${id}" role="listbox" hidden>
                            <div class="sap-search-filter-head">${filter.label}</div>
                            <input type="hidden" data-filter-name="${filter.name}" value="${filter.value}">
                            <div class="sap-search-options">${options}</div>
                        </div>
                    </div>
                `;
            }

            // Bộ lọc dạng chữ → icon mở ô nhập riêng.
            const icon = filter.icon ?? 'bi-input-cursor-text';

            return `
                <div class="sap-search-filter" data-filter-chip="${filter.name}">
                    <button type="button" class="sap-search-filter-btn"
                            data-filter-toggle="${filter.name}"
                            data-filter-tip="${filter.label}"
                            aria-label="${filter.label}" aria-haspopup="dialog"
                            aria-expanded="false">
                        <i class="bi ${icon}"></i>
                    </button>

                    <div class="sap-search-filter-menu" id="${id}" hidden>
                        <div class="sap-search-filter-head">${filter.label}</div>
                        <input id="${id}" type="text" class="sap-search-filter-input"
                               value="${filter.value}" data-filter-name="${filter.name}"
                               placeholder="${filter.label}">
                    </div>
                </div>
            `;
        })
        .join('');

    // Gắn sự kiện mở/đóng dropdown cho từng chip.
    container.querySelectorAll('[data-filter-toggle]').forEach((toggle) => {
        toggle.addEventListener('click', (event) => {
            event.stopPropagation();
            toggleFilterMenu(toggle);
        });
    });

    // Bộ lọc dạng CHỮ → gõ là lọc lại ngay (debounce 350ms).
    container.querySelectorAll('.sap-search-filter-input').forEach((field) => {
        let timer = null;

        field.addEventListener('input', () => {
            window.clearTimeout(timer);

            timer = window.setTimeout(() => {
                submitContextualSearch();
            }, 350);
        });

        field.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                window.clearTimeout(timer);
                submitContextualSearch();
            }
        });
    });

    // Chọn một giá trị trong menu → cập nhật nút icon + đóng menu.
    container.querySelectorAll('[data-filter-value]').forEach((option) => {
        option.addEventListener('click', (event) => {
            event.stopPropagation();

            const chip = option.closest('[data-filter-chip]');
            const hidden = chip?.querySelector('input[data-filter-name]');
            const label = chip?.querySelector('.sap-search-filter-head');
            const tip = chip?.querySelector('[data-filter-toggle]');

            if (hidden) {
                hidden.value = option.dataset.filterValue;
            }

            // Đánh dấu lựa chọn hiện tại.
            chip?.querySelectorAll('[data-filter-value]').forEach((other) => {
                const selected = other === option;

                other.classList.toggle('is-selected', selected);
                other.setAttribute('aria-selected', selected ? 'true' : 'false');

                const check = other.querySelector('i');

                if (check) {
                    check.remove();
                }

                if (selected) {
                    const icon = document.createElement('i');

                    icon.className = 'bi bi-check-lg';
                    other.appendChild(icon);
                }
            });

            // Cập nhật trạng thái nút icon (chấm nhỏ khi đang lọc).
            const isActive = hidden?.value !== '';

            chip?.classList.toggle('is-active', isActive);

            // Thêm / bỏ chấm nhỏ báo hiệu đang có lựa chọn.
            const dot = chip?.querySelector('.sap-search-filter-dot');

            if (isActive && !dot) {
                const mark = document.createElement('span');

                mark.className = 'sap-search-filter-dot';
                chip?.querySelector('.sap-search-filter-btn')?.appendChild(mark);
            } else if (!isActive && dot) {
                dot.remove();
            }

            if (tip) {
                tip.setAttribute(
                    'data-filter-tip',
                    `${label?.textContent?.trim() ?? ''}${isActive ? ': ' + option.textContent.trim() : ''}`
                );
                tip.setAttribute('aria-label', tip.dataset.filterTip);
            }

            // Đóng menu sau khi chọn.
            const menu = chip?.querySelector('.sap-search-filter-menu');

            if (menu) {
                menu.hidden = true;
            }

            chip?.querySelector('[data-filter-toggle]')?.setAttribute('aria-expanded', 'false');
            chip?.classList.remove('is-open');

            // Chọn bộ lọc → lọc lại ngay (realtime).
            submitContextualSearch();
        });
    });
}

/**
 * Mở / đóng dropdown của một nút icon bộ lọc.
 *
 * @param {HTMLElement} toggle  Nút icon.
 */
function toggleFilterMenu(toggle) {
    const chip = toggle.closest('[data-filter-chip]');
    const menu = chip?.querySelector('.sap-search-filter-menu');

    if (!menu) {
        return;
    }

    const willOpen = menu.hidden;

    // Đóng tất cả menu khác trước.
    document.querySelectorAll('.sap-search-filter-menu').forEach((other) => {
        other.hidden = true;
    });

    document.querySelectorAll('[data-filter-toggle]').forEach((other) => {
        other.setAttribute('aria-expanded', 'false');
        other.closest('[data-filter-chip]')?.classList.remove('is-open');
    });

    if (!willOpen) {
        return;
    }

    menu.hidden = false;
    toggle.setAttribute('aria-expanded', 'true');
    chip?.classList.add('is-open');

    // Tự đảo căn khi dropdown sắp tràn ra mép phải màn hình.
    alignFilterMenu(menu, chip);

    // Ô nhập dạng chữ → focus luôn.
    const textInput = menu.querySelector('input[type="text"]');

    if (textInput) {
        textInput.focus();
    }
}

/**
 * Căn dropdown bộ lọc vào trong màn hình.
 *
 * Mặc định dropdown canh giữa trên nút. Nếu nút nằm sát mép phải → tràn ra
 * ngoài → chuyển sang canh phải ( mép phải khớp mép phải nút).
 *
 * @param {HTMLElement} menu  Dropdown.
 * @param {HTMLElement} chip  Khối chứa nút.
 */
function alignFilterMenu(menu, chip) {
    menu.style.left = '';
    menu.style.right = '';
    menu.style.transform = '';

    const button = chip?.querySelector('.sap-search-filter-btn');
    const menuRect = menu.getBoundingClientRect();
    const buttonRect = button?.getBoundingClientRect();

    if (!buttonRect) {
        return;
    }

    const margin = 8;

    // Tràn mép phải → canh phải.
    if (menuRect.right > window.innerWidth - margin) {
        menu.style.left = 'auto';
        menu.style.right = '0';
        menu.style.transform = 'none';

        return;
    }

    // Tràn mép trái → canh trái.
    if (menuRect.left < margin) {
        menu.style.left = '0';
        menu.style.right = 'auto';
        menu.style.transform = 'none';
    }
}

/**
 * Tạo URL tìm kiếm từ ô nhập + các bộ lọc đang chọn.
 *
 * Giữ nguyên query string hiện tại (để giữ các tham số khác của trang như
 * `group`, `tab`), rồi ghi đè `search` và các bộ lọc.
 *
 * @returns {string}
 */
function buildSearchUrl() {
    const url = new URL(window.location.href);
    const input = searchInput();

    const term = input?.value.trim() ?? '';

    if (term !== '') {
        url.searchParams.set('search', term);
    } else {
        url.searchParams.delete('search');
    }

    document.querySelectorAll('#sap-dock-search-filters [data-filter-name]').forEach((control) => {
        const name = control.dataset.filterName;
        const value = control.value;

        if (value !== '') {
            url.searchParams.set(name, value);
        } else {
            url.searchParams.delete(name);
        }
    });
    // Luôn về trang đầu khi tìm kiếm lại.
    url.searchParams.delete('page');

    return url.toString();
}

/**
 * Tìm kiếm REALTIME — dùng `fetch` lấy HTML trang hiện tại kèm tham số,
 * rồi thay thế bảng + phân trang. KHÔNG reload toàn trang.
 *
 * Yêu cầu trang có `data-live-search` trên thẻ chứa bảng (để biết cần
 * thay thế khối nào). Nếu không có → fallback sang chuyển trang như cũ.
 */
async function liveSearch() {
    const url = buildSearchUrl();
    const container = document.querySelector('[data-live-search]');

    if (!container) {
        // Không hỗ trợ realtime → chuyển trang như cũ.
        window.location.href = url;

        return;
    }

    // Đánh dấu đang tải → chớp nhẹ để người dùng biết đang cập nhật.
    container.style.opacity = '.5';

    try {
        const response = await fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        const html = await response.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');

        // `container` CHÍNH LÀ thẻ `.table-responsive` (đánh dấu bằng
        // `data-live-search`) → thay thế trực tiếp nó bằng bản mới.
        const newTable = doc.querySelector('[data-live-search]');
        const oldTable = container;

        if (newTable && oldTable) {
            oldTable.replaceWith(newTable);
        }

        // Thay thế phân trang (nằm ngoài bảng).
        const newPager = doc.querySelector('.sap-pagination-compact');
        const oldPager = document.querySelector('.sap-pagination-compact');

        if (newPager && oldPager) {
            oldPager.replaceWith(newPager);
        } else if (!newPager && oldPager) {
            oldPager.remove();
        }

        // Cập nhật URL (để copy link / refresh vẫn giữ đúng bộ lọc) — dùng
        // `replaceState` để không đẩy thêm entry vào lịch sử trình duyệt.
        window.history.replaceState({}, '', url);
    } catch (error) {
        // Lỗi mạng → fallback chuyển trang (chắc chắn hoạt động).
        window.location.href = url;

        return;
    } finally {
        container.style.opacity = '';
    }
}

/**
 * Khởi tạo thanh tìm kiếm — luôn hiện, nạp bộ lọc của trang hiện tại.
 */
function openContextualSearch() {
    const overlay = searchOverlay();

    if (!overlay) {
        return;
    }

    const form = findFilterForm();

    renderFilters(form);

    // Nạp sẵn từ khoá đang dùng (nếu đang lọc từ trước).
    const input = searchInput();
    const current = new URL(window.location.href).searchParams.get('search');

    if (input) {
        input.value = current ?? '';
        input.placeholder = overlay.dataset.searchPlaceholder || 'Nhập từ khoá để tìm...';
    }

    // Đóng các menu bộ lọc đang mở (tránh trạng thái sót lại).
    document.querySelectorAll('.sap-search-filter-menu').forEach((menu) => {
        menu.hidden = true;
    });

    document.querySelectorAll('[data-filter-toggle]').forEach((toggle) => {
        toggle.setAttribute('aria-expanded', 'false');
        toggle.closest('[data-filter-chip]')?.classList.remove('is-open');
    });
}

/**
 * Nhãn phạm vi mặc định — lấy tiêu đề trang đang xem.
 *
 * @returns {string}
 */
function defaultScopeLabel() {
    const heading = document.querySelector('.sap-content h1, .sap-content h2, main h1, main h2');
    const title = heading?.textContent?.trim();

    if (title) {
        return `Tìm trong "${title}"`;
    }

    return 'Tìm trong danh sách đang xem';
}

/**
 * Đóng overlay tìm kiếm.
 */
function closeContextualSearch() {
    const overlay = searchOverlay();

    if (!overlay) {
        return;
    }

    overlay.hidden = true;
    overlay.classList.remove('is-open');
}

/**
 * Gửi tìm kiếm → realtime (không reload trang) nếu trang hỗ trợ.
 */
function submitContextualSearch() {
    liveSearch();
}

/**
 * Khởi tạo tìm kiếm theo ngữ cảnh.
 */
function initContextualSearch() {
    const bar = searchOverlay();

    if (!bar) {
        return;
    }

    // Thanh luôn hiện → nạp bộ lọc + từ khoá hiện tại ngay.
    openContextualSearch();

    // Nút thu gọn / mở rộng (chỉ dùng trên màn hình nhỏ).
    const toggle = document.getElementById('sap-search-toggle');

    if (toggle) {
        toggle.addEventListener('click', (event) => {
            event.preventDefault();

            const expanded = bar.classList.toggle('is-expanded');

            toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
            toggle.setAttribute('aria-label', expanded ? 'Thu gọn tìm kiếm' : 'Mở tìm kiếm');

            const input = searchInput();

            if (expanded && input) {
                input.focus();
            }
        });
    }

    // Nút "Tìm kiếm nhanh" (nếu còn) → đưa con trỏ vào ô tìm kiếm.
    document.querySelectorAll('[data-dock-action="search"]').forEach((button) => {
        button.addEventListener('click', (event) => {
            event.preventDefault();
            closePopovers();

            // Trên màn hình nhỏ → mở rộng thanh trước, rồi focus ô nhập.
            bar.classList.add('is-expanded');
            toggle?.setAttribute('aria-expanded', 'true');

            const input = searchInput();

            if (input) {
                input.focus();
                input.select();
            }
        });
    });

    // Gõ là TÌM NGAY (debounce 350ms) — không cần bấm nút.
    const input = searchInput();

    if (input) {
        let timer = null;

        input.addEventListener('input', () => {
            window.clearTimeout(timer);

            timer = window.setTimeout(() => {
                submitContextualSearch();
            }, 350);
        });

        // Enter → tìm ngay (không chờ debounce).
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                window.clearTimeout(timer);
                submitContextualSearch();
            }
        });
    }

    // Bấm ra ngoài → đóng menu bộ lọc đang mở.
    document.addEventListener('click', (event) => {
        if (bar.contains(event.target)) {
            return;
        }

        document.querySelectorAll('.sap-search-filter-menu').forEach((menu) => {
            menu.hidden = true;
        });

        document.querySelectorAll('[data-filter-toggle]').forEach((toggle) => {
            toggle.setAttribute('aria-expanded', 'false');
            toggle.closest('[data-filter-chip]')?.classList.remove('is-open');
        });
    });
}

export { initContextualSearch, openContextualSearch, closeContextualSearch };
