import * as bootstrap from 'bootstrap';
import axios from 'axios';
import * as charts from './charts.js';
import { initRealtime, bindRealtimeTable } from './realtime.js';
import { bindRealtimeGrid } from './realtime-grid.js';
import { initGridFilter } from './grid-filter.js';
import * as geolocation from './geolocation.js';
import { bindInstallPrompt, registerServiceWorker } from './pwa.js';
import { initNotificationBadge } from './notification-badge.js';
import { cropImageToSquare, initAvatarCrop } from './avatar-crop.js';
import './face-capture.js';
import './geo-map.js';
import { initActionMenus } from './action-menu.js';
import { initMemberForm } from './member-form.js';
import { initConfirmModals } from './confirm-modal.js';
import { initTheme, themeIcon, themeLabel, getPreference } from './theme.js';
import { initUtilityDock } from './utility-dock.js';
import { initGlassNav } from './glass-nav.js';
import { initDataTables } from './data-table.js';
import { initContextualSearch } from './contextual-search.js';
import { initPageTransition } from './page-transition.js';
import { bindCheckInReview } from './checkin-review.js';
import { attachDeviceFingerprint } from './device-fingerprint.js';
import { initHomeSlider } from './home-slider.js';
import { initQrLive, initQrScanner } from './qr-live.js';
import { initModalPortal } from './modal-portal.js';

window.bootstrap = bootstrap;
window.axios = axios;
window.sapCharts = charts;
window.sapRealtime = initRealtime;
window.sapRealtimeTable = bindRealtimeTable;
window.sapRealtimeGrid = bindRealtimeGrid;
window.sapQrLive = initQrLive;
window.sapQrScanner = initQrScanner;
window.sapGridFilter = initGridFilter;
window.sapGeolocation = geolocation;
window.sapAvatarCrop = { cropImageToSquare };
window.sapTheme = { initTheme, themeIcon, themeLabel, getPreference };
window.sapCheckInReview = bindCheckInReview;
window.sapDeviceFingerprint = { attachDeviceFingerprint };

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

const token = document.head.querySelector('meta[name="csrf-token"]');
if (token) {
    window.axios.defaults.headers.common['X-CSRF-TOKEN'] = token.content;
}

/**
 * Toast thông báo gọn (success / error / warning).
 */
window.sapToast = function (message, type = 'info', timeout = 4000) {
    const stack = document.getElementById('sap-toast-stack');
    if (!stack) {
        return;
    }

    const el = document.createElement('div');
    el.className = `sap-toast is-${type}`;
    el.textContent = message;
    stack.appendChild(el);

    window.setTimeout(() => {
        el.style.opacity = '0';
        el.style.transition = 'opacity .25s ease';
        window.setTimeout(() => el.remove(), 250);
    }, timeout);
};

/**
 * Bật các thông báo flash (session) dưới dạng TOAST.
 *
 * Blade render flash vào node ẩn `[data-sap-flash]`; JS đọc nội dung,
 * gọi `sapToast()` rồi xoá node để không hiện 2 lần.
 */
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-sap-flash]').forEach((node) => {
        const message = (node.textContent ?? '').trim();

        node.remove();

        if (! message) {
            return;
        }

        const type = node.dataset.sapFlash === 'error' ? 'error' : 'success';

        window.sapToast?.(message, type);
    });

    // PWA: nút cài đặt ứng dụng (GĐ6 — 6.7)
    bindInstallPrompt();

    // Badge & danh sách nhanh thông báo (GĐ9 — bổ sung)
    initNotificationBadge();

    // Dock tiện ích nổi ở góc trên bên phải (thay thế header cũ).
    initUtilityDock();

    // Tìm kiếm nhanh theo ngữ cảnh — overlay giữa trên, kèm bộ lọc của tab.
    initContextualSearch();

    // Hiệu ứng chuyển trang (mờ dần + trượt nhẹ) khi bấm link nội bộ.
    initPageTransition();

    // Thanh menu nổi NGANG ở đáy — cuộn ngang + tự đưa mục active vào tầm nhìn.
    initGlassNav();

    // Bảng danh sách gọn — tự co vừa 1 màn hình (tiêu đề cột dính).
    initDataTables();

    // Cắt ảnh đại diện ở client (server không có GD/Imagick)
    initAvatarCrop();

    // Menu thao tác 3 chấm — portal ra `body` để không bị khung bảng cắt.
    initActionMenus();

    // Modal → chuyển ra thẳng <body> để không bị backdrop phủ đen.
    initModalPortal();

    // Form thành viên: mask ngày dd/mm/yyyy + bộ chọn lớp.
    initMemberForm();

    // Hộp xác nhận xoá / gỡ (popup thay cho `confirm()` của trình duyệt).
    initConfirmModals();

    // Slide banner ảnh ở trang chủ công khai (trang có banner).
    initHomeSlider();

    // ---------------------------------------------------------------
    // GIAO DIỆN SÁNG / TỐI / THEO HỆ ĐIỀU HÀNH
    // ---------------------------------------------------------------
    //
    // Script chống nháy trong <head> đã gán `data-theme` sớm; ở đây chỉ
    // khởi tạo lựa chọn, nút chuyển chế độ & đồng bộ icon.
    initTheme();

    const syncThemeButton = () => {
        const pref = getPreference();
        const icon = themeIcon(pref);
        const label = themeLabel(pref);

        document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
            button.setAttribute('title', label);
            button.setAttribute('aria-label', label);

            const slot = button.querySelector('[data-theme-icon]');

            if (slot) {
                slot.className = 'bi ' + icon;
            }
        });
    };

    syncThemeButton();

    document.addEventListener('sap:theme-change', syncThemeButton);
});

registerServiceWorker();
