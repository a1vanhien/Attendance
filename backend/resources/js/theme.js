/**
 * THEME MANAGER — Light / Dark / System
 *
 * Cơ chế:
 *   1. Script chạy SỚM trong `<head>` (inline) để gán `data-theme` TRƯỚC khi
 *      trình duyệt vẽ → KHÔNG bị nháy sáng trước khi chuyển sang tối.
 *   2. File này (module) lo phần còn lại: nút chuyển chế độ, lưu lựa chọn
 *      vào localStorage, theo dõi thay đổi của hệ điều hành.
 *
 * Ba chế độ:
 *   - `light`  : luôn sáng.
 *   - `dark`   : luôn tối.
 *   - `system` : theo `prefers-color-scheme` của hệ điều hành.
 *
 * Lựa chọn được lưu ở `localStorage['sap.theme']` → giữ nguyên sau khi tải lại.
 */

const STORAGE_KEY = 'sap.theme';
export const THEMES = ['light', 'dark', 'system'];

/** Chế độ đang lưu (có thể là 'system'). */
let preference = 'system';

/** Chế độ đang áp dụng thực tế ('light' | 'dark'). */
let resolved = 'light';

const media = window.matchMedia('(prefers-color-scheme: dark)');

/**
 * Đọc lựa chọn đã lưu (mặc định 'system').
 */
export function getPreference() {
    return preference;
}

/**
 * Chế độ thực tế sau khi đã phân giải 'system'.
 */
export function getResolvedTheme() {
    return resolved;
}

/**
 * Gán `data-theme` lên thẻ `<html>`.
 */
function applyTheme(theme) {
    const root = document.documentElement;

    root.setAttribute('data-theme', theme);
    root.setAttribute('data-theme-preference', preference);

    // Đồng bộ màu thanh trình duyệt trên mobile.
    const meta = document.querySelector('meta[name="theme-color"]');

    if (meta) {
        meta.setAttribute('content', theme === 'dark' ? '#101827' : '#f5f7fb');
    }
}

/**
 * Phân giải 'system' → 'light' | 'dark' theo hệ điều hành.
 */
function resolve(pref) {
    if (pref === 'light' || pref === 'dark') {
        return pref;
    }

    return media.matches ? 'dark' : 'light';
}

/**
 * Áp dụng một chế độ mới và lưu lại.
 */
export function setTheme(pref) {
    if (!THEMES.includes(pref)) {
        return;
    }

    preference = pref;
    resolved = resolve(pref);

    try {
        window.localStorage.setItem(STORAGE_KEY, pref);
    } catch (error) {
        // localStorage bị chặn (private mode) — bỏ qua, không chặn UX.
    }

    applyTheme(resolved);

    document.dispatchEvent(new CustomEvent('sap:theme-change', {
        detail: { preference: pref, resolved: resolved },
    }));
}

/**
 * Vòng lặp light → dark → system → light.
 */
export function cycleTheme() {
    const index = THEMES.indexOf(preference);
    const next = THEMES[(index + 1) % THEMES.length];

    setTheme(next);

    return next;
}

/**
 * Nhãn tiếng Việt của chế độ hiện tại (dùng cho tooltip / aria-label).
 */
export function themeLabel(pref = preference) {
    switch (pref) {
        case 'light':
            return 'Giao diện sáng';
        case 'dark':
            return 'Giao diện tối';
        default:
            return 'Theo hệ điều hành';
    }
}

/**
 * Icon Bootstrap Icons tương ứng.
 *   - Đang ở Dark Mode → hiện mặt trời (bấm để chuyển sang sáng).
 *   - Đang ở Light Mode → hiện mặt trăng (bấm để chuyển sang tối).
 */
export function themeIcon(pref = preference) {
    if (pref === 'system') {
        return 'bi-circle-half';
    }

    return pref === 'dark' ? 'bi-sun' : 'bi-moon-stars';
}

/**
 * Khởi tạo theme manager + gắn sự kiện cho các nút chuyển chế độ.
 *
 * Nút có thể khai báo bằng:
 *   - `data-theme-toggle`      → nút bấm xoay vòng light → dark → system.
 *   - `data-theme-set="dark"`  → nút bấm đặt thẳng một chế độ.
 */
export function initTheme() {
    // Đọc lựa chọn đã lưu.
    try {
        const stored = window.localStorage.getItem(STORAGE_KEY);

        if (stored && THEMES.includes(stored)) {
            preference = stored;
        }
    } catch (error) {
        preference = 'system';
    }

    resolved = resolve(preference);
    applyTheme(resolved);

    // Khi hệ điều hành đổi giao diện và người dùng đang chọn 'system' →
    // cập nhật ngay (không cần tải lại trang).
    const onSystemChange = () => {
        if (preference !== 'system') {
            return;
        }

        resolved = resolve('system');
        applyTheme(resolved);

        document.dispatchEvent(new CustomEvent('sap:theme-change', {
            detail: { preference, resolved },
        }));
    };

    if (typeof media.addEventListener === 'function') {
        media.addEventListener('change', onSystemChange);
    } else if (typeof media.addListener === 'function') {
        // Safari cũ.
        media.addListener(onSystemChange);
    }

    // Nút xoay vòng chế độ.
    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const next = cycleTheme();

            button.setAttribute('title', themeLabel(next));
            button.setAttribute('aria-label', themeLabel(next));
        });
    });

    // Nút đặt thẳng một chế độ.
    document.querySelectorAll('[data-theme-set]').forEach((button) => {
        button.addEventListener('click', () => {
            const target = button.getAttribute('data-theme-set');

            setTheme(target);

            button.setAttribute('title', themeLabel(target));
            button.setAttribute('aria-label', themeLabel(target));
        });
    });

    document.dispatchEvent(new CustomEvent('sap:theme-change', {
        detail: { preference, resolved },
    }));
}
