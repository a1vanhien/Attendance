/**
 * Badge & danh sách nhanh thông báo trên thanh đầu (GĐ9 — bổ sung).
 *
 * - Badge đếm thông báo chưa đọc, cập nhật định kỳ mỗi 60 giây.
 * - Danh sách 10 thông báo gần nhất tải khi mở dropdown.
 */
const UNREAD_ENDPOINT = '/notifications/unread-count';
const RECENT_ENDPOINT = '/notifications/recent';
const POLL_INTERVAL = 60000;

let pollTimer = null;

function unreadCountUrl() {
    return `${window.APP?.baseUrl ?? ''}${UNREAD_ENDPOINT}`;
}

function recentUrl() {
    return `${window.APP?.baseUrl ?? ''}${RECENT_ENDPOINT}`;
}

function severityIcon(severity) {
    switch (severity) {
        case 'warning':
            return 'bi-exclamation-triangle text-bg-warning';
        case 'critical':
            return 'bi-exclamation-octagon text-bg-danger';
        default:
            return 'bi-info-circle text-bg-info';
    }
}

async function refreshUnreadBadge() {
    const dot = document.getElementById('sap-notification-dot');

    if (!dot) {
        return;
    }

    try {
        const response = await window.axios.get(unreadCountUrl());
        const count = response.data?.data?.unread_count ?? 0;

        dot.hidden = count < 1;
        dot.textContent = count > 99 ? '99+' : String(count);
        dot.classList.toggle('is-count', count > 0);

        // Badge trong menu tài khoản (Hộp thư).
        const inbox = document.getElementById('sap-inbox-count');

        if (inbox) {
            inbox.textContent = count > 99 ? '99+' : String(count);
            inbox.classList.toggle('d-none', count < 1);
        }
    } catch (error) {
        // Im lặng: badge thông báo không nên làm gián đoạn trải nghiệm.
    }
}

async function loadRecentNotifications() {
    const list = document.getElementById('sap-notification-list');

    if (!list) {
        return;
    }

    try {
        const response = await window.axios.get(recentUrl());
        const items = response.data?.data ?? [];

        if (!Array.isArray(items) || items.length === 0) {
            list.innerHTML = '<div class="text-center text-muted small py-4">Chưa có thông báo nào.</div>';
            return;
        }

        list.innerHTML = items.map((item) => {
            const unread = !item.read_at;
            const url = item.action_url ? ` href="${item.action_url}"` : '';
            const tag = item.action_url ? 'a' : 'div';

            return `<${tag}${url} class="sap-notification-item${unread ? ' is-unread' : ''}">
                <span class="badge ${severityIcon(item.severity)}"><i class="bi ${severityIcon(item.severity).split(' ')[0]}"></i></span>
                <span class="sap-notification-body">
                    <strong>${item.title ?? ''}</strong>
                    <small>${item.body ?? ''}</small>
                </span>
            </${tag}>`;
        }).join('');
    } catch (error) {
        list.innerHTML = '<div class="text-center text-muted small py-4">Không tải được thông báo.</div>';
    }
}

export function initNotificationBadge() {
    const button = document.getElementById('sap-notification-btn');

    if (!button) {
        return;
    }

    refreshUnreadBadge();

    if (pollTimer) {
        window.clearInterval(pollTimer);
    }

    pollTimer = window.setInterval(refreshUnreadBadge, POLL_INTERVAL);

    // Nạp danh sách thông báo khi mở popover (dock) hoặc dropdown (header cũ).
    button.addEventListener('click', () => {
        window.setTimeout(loadRecentNotifications, 120);
    });

    // Dock nổi: sự kiện mở popover thông báo.
    window.addEventListener('sap:dock-open-notifications', () => {
        window.setTimeout(loadRecentNotifications, 120);
    });
}
