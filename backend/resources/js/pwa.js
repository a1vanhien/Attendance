/**
 * PWA — đăng ký Service Worker & nút cài đặt (GĐ6 — hạng mục 6.7).
 *
 * - Đăng ký `/sw.js` khi trang được tải qua HTTPS hoặc localhost.
 * - Bắt sự kiện `beforeinstallprompt` để hiện nút "Cài đặt ứng dụng".
 * - Gửi thông báo cập nhật khi có service worker mới.
 */

let deferredInstallPrompt = null;

/**
 * Đăng ký service worker.
 */
export function registerServiceWorker() {
    if (!('serviceWorker' in navigator)) {
        return;
    }

    // Chỉ đăng ký trên HTTPS / localhost (yêu cầu của trình duyệt).
    if (window.location.protocol !== 'https:' && window.location.hostname !== 'localhost') {
        return;
    }

    window.addEventListener('load', async () => {
        try {
            const registration = await navigator.serviceWorker.register('/sw.js', { scope: '/' });

            registration.addEventListener('updatefound', () => {
                const worker = registration.installing;

                if (!worker) {
                    return;
                }

                worker.addEventListener('statechange', () => {
                    if (worker.state === 'installed' && navigator.serviceWorker.controller) {
                        window.sapToast?.(
                            'Đã có phiên bản mới. Tải lại trang để áp dụng.',
                            'info',
                            8000,
                        );
                    }
                });
            });
        } catch (error) {
            console.warn('[sap] Không đăng ký được service worker:', error);
        }
    });
}

/**
 * Gắn nút cài đặt ứng dụng vào phần tử được chỉ định.
 *
 * @param {string} selector
 */
export function bindInstallPrompt(selector = '[data-pwa-install]') {
    const buttons = document.querySelectorAll(selector);

    if (buttons.length === 0) {
        return;
    }

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();

        deferredInstallPrompt = event;

        buttons.forEach((button) => button.classList.remove('is-hidden'));
    });

    window.addEventListener('appinstalled', () => {
        deferredInstallPrompt = null;

        buttons.forEach((button) => button.classList.add('is-hidden'));

        window.sapToast?.('Đã cài đặt ứng dụng lên thiết bị.', 'success');
    });

    buttons.forEach((button) => {
        button.addEventListener('click', async () => {
            if (!deferredInstallPrompt) {
                return;
            }

            deferredInstallPrompt.prompt();

            const { outcome } = await deferredInstallPrompt.userChoice;

            deferredInstallPrompt = null;

            if (outcome === 'accepted') {
                button.classList.add('is-hidden');
            }
        });
    });
}

/**
 * Trạng thái cài đặt hiện tại: 'installed' | 'standalone' | 'browser'.
 */
export function installState() {
    if (window.matchMedia('(display-mode: standalone)').matches) {
        return 'installed';
    }

    if (window.navigator.standalone === true) {
        return 'standalone';
    }

    return 'browser';
}
