/**
 * Menu thao tác (3 chấm) cho các bảng nằm trong khung cuộn.
 *
 * VÌ SAO CẦN RIÊNG?
 * Bootstrap dropdown gắn menu ngay dưới nút, nằm trong `.table-responsive`
 * (`overflow-x: auto`). Theo đặc tả CSS, khi một trục không phải `visible`
 * thì trục còn lại cũng bị ép thành `auto` → khung bảng CẮT menu theo cả hai
 * chiều, menu bị "che mất".
 *
 * GIẢI PHÁP:
 * Khi mở, menu được CHUYỂN RA `document.body` (portal) và định vị bằng
 * `position: fixed` → không còn bị khung bảng cắt. Khi đóng, menu được
 * trả về đúng chỗ cũ.
 *
 * Cú pháp:
 *   <button data-sap-menu-toggle>…</button>
 *   <div data-sap-menu class="dropdown-menu dropdown-menu-end">…</div>
 */

const PORTAL_ID = 'sap-menu-portal';

let openMenu = null;
let outsideHandler = null;

function portal() {
    let el = document.getElementById(PORTAL_ID);

    if (!el) {
        el = document.createElement('div');
        el.id = PORTAL_ID;
        document.body.appendChild(el);
    }

    return el;
}

function closeMenu() {
    if (!openMenu) {
        return;
    }

    const { menu, parent, next } = openMenu;

    menu.classList.remove('show');
    menu.style.position = '';
    menu.style.top = '';
    menu.style.left = '';
    menu.style.right = '';
    menu.style.bottom = '';
    menu.style.zIndex = '';
    menu.style.display = '';
    menu.style.visibility = '';
    menu.style.maxHeight = '';
    menu.style.overflowY = '';

    // Trả menu về đúng vị trí ban đầu trong DOM.
    if (next && next.parentNode === parent) {
        parent.insertBefore(menu, next);
    } else {
        parent.appendChild(menu);
    }

    const toggle = openMenu.toggle;

    if (toggle) {
        toggle.setAttribute('aria-expanded', 'false');
        toggle.classList.remove('show');
    }

    openMenu = null;

    if (outsideHandler) {
        document.removeEventListener('click', outsideHandler, true);
        document.removeEventListener('keydown', outsideHandler, true);
        outsideHandler = null;
    }
}

function positionMenu(menu, toggle) {
    const rect = toggle.getBoundingClientRect();
    const margin = 6;

    // Hiện trước để đo kích thước thật.
    menu.style.display = 'block';
    menu.style.position = 'fixed';
    menu.style.visibility = 'hidden';

    const width = menu.offsetWidth;
    const height = menu.offsetHeight;

    const fitsBelow = rect.bottom + margin + height <= window.innerHeight - margin;
    const fitsAbove = rect.top - margin - height >= margin;

    let top;

    if (fitsBelow) {
        // Đủ chỗ bên dưới → mở xuống.
        top = rect.bottom + margin;
    } else if (fitsAbove) {
        // Không đủ bên dưới nhưng đủ bên trên → mở lên trên.
        top = rect.top - height - margin;
    } else {
        // Không đủ chỗ cả hai phía → bám sát mép trên & cho phép cuộn bên trong.
        top = margin;
        menu.style.maxHeight = `${Math.max(120, window.innerHeight - margin * 2)}px`;
        menu.style.overflowY = 'auto';
    }

    // Bám mép phải nếu tràn ra ngoài.
    let left = rect.right - width;

    if (left + width > window.innerWidth - margin) {
        left = window.innerWidth - width - margin;
    }

    if (left < margin) {
        left = margin;
    }

    menu.style.top = `${Math.round(top)}px`;
    menu.style.left = `${Math.round(left)}px`;
    menu.style.right = 'auto';
    menu.style.bottom = 'auto';
    menu.style.zIndex = '1080';
    menu.style.visibility = '';
}

function repositionOpenMenu() {
    if (!openMenu) {
        return;
    }

    // Nút đã bị cuộn ra khỏi màn hình → đóng menu.
    const rect = openMenu.toggle.getBoundingClientRect();

    if (rect.bottom < 0 || rect.top > window.innerHeight) {
        closeMenu();

        return;
    }

    positionMenu(openMenu.menu, openMenu.toggle);
}

function openMenuFor(toggle) {
    const menu = document.querySelector(
        `[data-sap-menu][data-sap-menu-for="${CSS.escape(toggle.dataset.sapMenuToggle)}"]`,
    ) || toggle.parentElement.querySelector('[data-sap-menu]');

    if (!menu) {
        return;
    }

    closeMenu();

    const parent = menu.parentElement;
    const next = menu.nextSibling;

    portal().appendChild(menu);

    menu.classList.add('show');
    positionMenu(menu, toggle);

    toggle.setAttribute('aria-expanded', 'true');
    toggle.classList.add('show');

    openMenu = { menu, toggle, parent, next };

    outsideHandler = (event) => {
        if (event.type === 'keydown' && event.key !== 'Escape') {
            return;
        }

        if (event.type === 'click') {
            if (menu.contains(event.target) || toggle.contains(event.target)) {
                // Bấm một mục trong menu → đóng menu TRƯỚC, để modal không bị
                // kẹt dưới menu (menu có z-index cao hơn modal).
                // Bootstrap vẫn xử lý được vì listener của nó dùng `event.target`
                // (không phụ thuộc vị trí phần tử trong DOM).
                if (event.target.closest('.dropdown-item')) {
                    closeMenu();
                }

                return;
            }

            closeMenu();
        }

        closeMenu();
    };

    document.addEventListener('click', outsideHandler, true);
    document.addEventListener('keydown', outsideHandler, true);
}

export function initActionMenus(root = document) {
    root.querySelectorAll('[data-sap-menu-toggle]').forEach((toggle) => {
        if (toggle.dataset.sapMenuBound === '1') {
            return;
        }

        toggle.dataset.sapMenuBound = '1';

        toggle.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();

            if (openMenu && openMenu.toggle === toggle) {
                closeMenu();

                return;
            }

            openMenuFor(toggle);
        });
    });

    // Khi cuộn / đổi kích thước → menu "bám" lại nút thay vì đóng.
    // (Menu là `position: fixed` nên không tự di chuyển theo nút.)
    window.addEventListener('scroll', () => repositionOpenMenu(), true);
    window.addEventListener('resize', () => repositionOpenMenu());

    // Menu luôn ẩn cho tới khi mở (Bootstrap không quản lý menu này nữa).
    root.querySelectorAll('[data-sap-menu]').forEach((menu) => {
        menu.style.display = 'none';
    });
}

export function closeActionMenus() {
    closeMenu();
}

document.addEventListener('DOMContentLoaded', () => {
    initActionMenus();
});
