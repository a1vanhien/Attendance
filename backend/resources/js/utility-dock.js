/**
 * FLOATING UTILITY DOCK — góc trên bên phải.
 *
 * Gộp toàn bộ chức năng của header cũ vào một "viên thuốc" nổi:
 *   - Thông tin đơn vị → popover.
 *   - Cài đặt PWA      → chỉ hiện khi trình duyệt cho phép.
 *   - Thông báo        → popover (danh sách + số chưa đọc).
 *   - Avatar           → menu tài khoản.
 *   - Giao diện        → do `theme.js` xử lý (data-theme-toggle).
 *
 * Ô TÌM KIẾM không nằm ở đây — nó là khối nổi riêng ở giữa trên
 * (xem `contextual-search.js` + `layouts/partials/search-bar.blade.php`).
 *
 * Không đụng tới API / routing / authentication — chỉ điều phối UI.
 */

const OPEN_CLASS = 'is-active';
const POPOVER_BY_ACTION = {
    tenant: 'sap-dock-tenant',
    notifications: 'sap-dock-notifications',
    account: 'sap-dock-account',
};

/** Popover đang mở (id của phần tử). */
let openPopover = null;

function dockElement() {
    return document.getElementById('sap-dock');
}

function popoverElement(id) {
    return document.getElementById(id);
}

/**
 * Đóng mọi popover (trừ `exceptId` nếu có).
 */
function closePopovers(exceptId = null) {
    Object.values(POPOVER_BY_ACTION).forEach((id) => {
        if (id === exceptId) {
            return;
        }

        const element = popoverElement(id);

        if (element) {
            element.hidden = true;
        }
    });

    document.querySelectorAll('[data-dock-action]').forEach((button) => {
        button.classList.remove(OPEN_CLASS);
        button.setAttribute('aria-expanded', 'false');
    });

    if (openPopover === exceptId) {
        openPopover = null;
    }
}

/**
 * Mở / đóng popover tương ứng với nút được bấm.
 */
function togglePopover(action, button) {
    const id = POPOVER_BY_ACTION[action];

    if (!id) {
        return;
    }

    const element = popoverElement(id);

    if (!element) {
        return;
    }

    const willOpen = element.hidden;

    closePopovers();

    if (willOpen) {
        element.hidden = false;
        button.classList.add(OPEN_CLASS);
        button.setAttribute('aria-expanded', 'true');
        openPopover = id;

        // Thông báo: nạp danh sách khi mở (giống header cũ).
        if (action === 'notifications') {
            window.dispatchEvent(new CustomEvent('sap:dock-open-notifications'));
        }
    }
}


/**
 * Khởi tạo dock.
 */
export function initUtilityDock() {
    const dock = dockElement();

    if (!dock) {
        return;
    }

    // Bấm nút trong dock → mở/đóng popover tương ứng.
    dock.querySelectorAll('[data-dock-action]').forEach((button) => {
        button.addEventListener('click', (event) => {
            const action = button.getAttribute('data-dock-action');

            togglePopover(action, button);
        });
    });

    // Bấm ra ngoài → đóng popover (nhưng không đóng khi bấm trong dock).
    document.addEventListener('click', (event) => {
        if (openPopover && !dock.contains(event.target)) {
            closePopovers();
        }
    });

    // Phím Esc → đóng popover.
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }

        if (openPopover) {
            closePopovers();
        }
    });
}
