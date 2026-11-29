import * as bootstrap from 'bootstrap';
import axios from 'axios';
import * as charts from './charts.js';
import { initQrLive, initQrScanner } from './qr-live.js';
import { initRealtime, bindRealtimeTable } from './realtime.js';
import * as geolocation from './geolocation.js';
import { bindInstallPrompt, registerServiceWorker } from './pwa.js';
import { initNotificationBadge } from './notification-badge.js';
import { cropImageToSquare, initAvatarCrop } from './avatar-crop.js';
import './qr-scanner.js';
import './face-capture.js';
import './geo-map.js';
import { initActionMenus } from './action-menu.js';
import { initMemberForm } from './member-form.js';
import { initConfirmModals } from './confirm-modal.js';

window.bootstrap = bootstrap;
window.axios = axios;
window.sapCharts = charts;
window.sapQrLive = initQrLive;
window.sapQrScanner = initQrScanner;
window.sapRealtime = initRealtime;
window.sapRealtimeTable = bindRealtimeTable;
window.sapGeolocation = geolocation;
window.sapAvatarCrop = { cropImageToSquare };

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
 * Mở/đóng sidebar trên mobile.
 */
document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.getElementById('sap-sidebar');
    const backdrop = document.querySelector('.sap-sidebar-backdrop');

    document.querySelectorAll('[data-sidebar-toggle]').forEach((toggle) => {
        toggle.addEventListener('click', () => {
            sidebar?.classList.toggle('is-open');
            backdrop?.classList.toggle('is-open');
        });
    });

    /**
     * Đóng sidebar trên mobile — CHỈ khi bấm vào liên kết điều hướng.
     *
     * LỖI CŨ: listener gắn cho mọi `.sap-nav-link` / `.sap-nav-sublink`, mà
     * nút mở nhóm (`sap-nav-link sap-nav-collapse-toggle`) cũng dùng chính
     * class đó → bấm "Tổ chức" là sidebar tự thu mất, người dùng mất vị trí
     * đang xem. Nay chỉ đóng khi bấm vào `<a>` có `href` thật.
     */
    sidebar?.querySelectorAll('a.sap-nav-link[href], a.sap-nav-sublink[href]').forEach((link) => {
        link.addEventListener('click', () => {
            if (window.innerWidth < 992) {
                sidebar.classList.remove('is-open');
                backdrop?.classList.remove('is-open');
            }
        });
    });

    /**
     * Giữ trạng thái nhóm đã mở giữa các lần tải trang + tự mở nhóm chứa
     * trang hiện tại.
     */
    const STORAGE_KEY = 'sap.sidebar.groups';

    const readGroups = () => {
        try {
            const raw = window.localStorage.getItem(STORAGE_KEY);
            const parsed = raw ? JSON.parse(raw) : null;

            return Array.isArray(parsed) ? parsed : [];
        } catch (error) {
            return [];
        }
    };

    const writeGroups = (groups) => {
        try {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(Array.from(groups)));
        } catch (error) {
            // localStorage bị chặn (private mode) — bỏ qua, không chặn UX.
        }
    };

    const stored = new Set(readGroups());

    sidebar?.querySelectorAll('.sap-nav-collapse').forEach((collapse) => {
        const toggle = collapse.querySelector('.sap-nav-collapse-toggle');
        const panel = collapse.querySelector('.collapse');

        if (!toggle || !panel) {
            return;
        }

        const id = panel.id;

        // Nhóm đã mở trước đó → mở lại.
        if (id && stored.has(id)) {
            panel.classList.add('show');
            toggle.setAttribute('aria-expanded', 'true');
        }

        // Nhóm chứa trang hiện tại → mở (server đã render `show` cho nhóm này).
        if (panel.classList.contains('show') && id) {
            stored.add(id);
        }

        toggle.addEventListener('click', () => {
            // Đợi Bootstrap toggle xong class `show` rồi mới lưu trạng thái.
            window.setTimeout(() => {
                if (panel.classList.contains('show')) {
                    stored.add(id);
                } else {
                    stored.delete(id);
                }

                writeGroups(stored);
            }, 0);
        });
    });

    writeGroups(stored);

    // PWA: nút cài đặt ứng dụng (GĐ6 — 6.7)
    bindInstallPrompt();

    // Badge & danh sách nhanh thông báo (GĐ9 — bổ sung)
    initNotificationBadge();

    // Cắt ảnh đại diện ở client (server không có GD/Imagick)
    initAvatarCrop();

    // Menu thao tác 3 chấm — portal ra `body` để không bị khung bảng cắt.
    initActionMenus();

    // Form thành viên: mask ngày dd/mm/yyyy + bộ chọn lớp.
    initMemberForm();

    // Hộp xác nhận xoá / gỡ (popup thay cho `confirm()` của trình duyệt).
    initConfirmModals();
});

registerServiceWorker();
