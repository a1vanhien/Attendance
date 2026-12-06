import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

/**
 * Realtime cập nhật kết quả điểm danh (GĐ5 — hạng mục 5.6 & 5.7).
 *
 * Kiến trúc:
 *  - Kênh **private** `attendance.session.{id}` và `organization.{id}`.
 *  - WebSocket qua Laravel Reverb (Pusher protocol).
 *  - Khi WebSocket lỗi / mất kết nối -> tự động chuyển sang **polling**
 *    endpoint JSON để dữ liệu vẫn cập nhật (fallback 5.7).
 *
 * Sự kiện phát ra ra ngoài (CustomEvent trên `window`):
 *  - `sap:realtime` — detail: payload bản ghi điểm danh mới.
 *  - `sap:realtime-status` — detail: { status: 'connected'|'polling'|'error', message }
 */

/**
 * Khởi tạo kết nối realtime.
 *
 * @param {object} options
 * @param {string} options.sessionId      Phiên điểm danh cần theo dõi.
 * @param {number} options.organizationId Tổ chức (kênh tổ chức).
 * @param {string} options.pollUrl        Endpoint fallback polling.
 * @param {string} [options.key]          Reverb app key (mặc định lấy từ meta).
 * @param {number} [options.pollInterval] Chu kỳ polling (ms) khi fallback.
 */
export function initRealtime(options) {
    const {
        sessionId,
        organizationId,
        pollUrl,
        key = readMeta('reverb-key'),
        wsHost = readMeta('reverb-host'),
        wsPort = readMeta('reverb-port'),
        wsScheme = readMeta('reverb-scheme') || 'http',
        pollInterval = 5000,
    } = options;

    let echo = null;
    let pollTimer = null;
    let mode = 'idle';
    let lastSeenAt = null;

    const emitStatus = (status, message = '') => {
        window.dispatchEvent(
            new CustomEvent('sap:realtime-status', { detail: { status, message } })
        );
    };

    const emitRecord = (payload) => {
        window.dispatchEvent(new CustomEvent('sap:realtime', { detail: payload }));
    };

    /* ---------------------------------------------------------------
     | Chế độ 1: WebSocket (Reverb)
     * -------------------------------------------------------------*/
    function connectWebSocket() {
        if (! key) {
            // Không có cấu hình Reverb -> chuyển thẳng sang polling.
            startPolling('Chưa cấu hình WebSocket, dùng chế độ polling.');

            return;
        }

        try {
            window.Pusher = Pusher;

            echo = new Echo({
                broadcaster: 'reverb',
                key,
                wsHost: wsHost || window.location.hostname,
                wsPort: wsPort || 80,
                wssPort: wsPort || 443,
                forceTLS: wsScheme === 'https',
                enabledTransports: ['ws', 'wss'],
                disableStats: true,
                authEndpoint: '/broadcasting/auth',
            });

            const channels = [];

            if (sessionId) {
                channels.push(echo.private(`attendance.session.${sessionId}`));
            }

            if (organizationId) {
                channels.push(echo.private(`organization.${organizationId}`));
            }

            channels.forEach((channel) => {
                channel.listen('.record.checked-in', (payload) => {
                    lastSeenAt = Date.now();
                    emitRecord(normalize(payload));
                });
            });

            const connection = echo.connector?.pusher?.connection;

            if (connection) {
                connection.bind('connected', () => {
                    mode = 'websocket';
                    stopPolling();
                    emitStatus('connected', 'Đã kết nối realtime.');
                });

                connection.bind('disconnected', () => {
                    // Mất kết nối -> bật polling để không mất dữ liệu.
                    startPolling('Mất kết nối realtime, chuyển sang polling.');
                });

                connection.bind('error', () => {
                    startPolling('Lỗi WebSocket, chuyển sang polling.');
                });
            }

            emitStatus('connecting', 'Đang kết nối realtime...');
        } catch (error) {
            startPolling('Không khởi tạo được WebSocket, dùng chế độ polling.');
        }
    }

    /* ---------------------------------------------------------------
     | Chế độ 2: Polling fallback
     * -------------------------------------------------------------*/
    function startPolling(message = '') {
        if (pollTimer) {
            return;
        }

        mode = 'polling';
        emitStatus('polling', message);

        const poll = async () => {
            if (! pollUrl) {
                return;
            }

            try {
                const response = await window.axios.get(pollUrl, {
                    params: { since: lastSeenAt },
                });

                const rows = response.data?.data ?? [];

                rows.forEach((row) => emitRecord(normalize(row)));

                if (rows.length > 0) {
                    lastSeenAt = Date.now();
                }
            } catch (error) {
                // Giữ nguyên chế độ polling; lần sau sẽ thử lại.
            }
        };

        poll();
        pollTimer = window.setInterval(poll, pollInterval);
    }

    function stopPolling() {
        if (pollTimer) {
            window.clearInterval(pollTimer);
            pollTimer = null;
        }
    }

    function normalize(payload) {
        // Reverb/Pusher bọc payload trong `data` cho event tên đầy đủ.
        return payload?.data ?? payload ?? {};
    }

    function readMeta(name) {
        const el = document.querySelector(`meta[name="${name}"]`);

        return el ? el.getAttribute('content') : null;
    }

    connectWebSocket();

    return {
        get mode() {
            return mode;
        },
        stop() {
            stopPolling();
            echo?.disconnect();
            echo = null;
        },
    };
}

/**
 * Cập nhật bảng kết quả điểm danh khi có bản ghi mới (không tải lại trang).
 *
 * @param {object} options
 * @param {string} options.tableId     Id của tbody.
 * @param {string} options.emptyRowId  Id của hàng "chưa có dữ liệu".
 * @param {number} options.totalId     Id hiển thị tổng số.
 */
export function bindRealtimeTable(options) {
    const { tableId, emptyRowId, totalId, sessionId } = options;

    const table = document.getElementById(tableId);
    const emptyRow = document.getElementById(emptyRowId);
    const totalEl = document.getElementById(totalId);

    if (! table) {
        return;
    }

    const seen = new Set();

    // Nạp sẵn các bản ghi đã có để tránh hiển thị trùng.
    table.querySelectorAll('tr[data-record-id]').forEach((row) => {
        seen.add(row.dataset.recordId);
    });

    const listener = (event) => {
        const payload = event.detail ?? {};

        if (sessionId && payload.session_id && Number(payload.session_id) !== Number(sessionId)) {
            return;
        }

        const key = String(payload.record_id ?? '');

        if (! key || seen.has(key)) {
            return;
        }

        seen.add(key);

        emptyRow?.classList.add('d-none');

        const row = buildRow(payload);

        if (row) {
            table.prepend(row);
        }

        if (totalEl) {
            totalEl.textContent = String(Number(totalEl.textContent || 0) + 1);
        }

        flashRow(payload);
    };

    window.addEventListener('sap:realtime', listener);

    return () => window.removeEventListener('sap:realtime', listener);
}

/**
 * Tạo hàng bảng cho một bản ghi điểm danh mới.
 */
function buildRow(payload) {
    const tbody = document.querySelector('table tbody');

    if (! tbody) {
        return null;
    }

    const row = document.createElement('tr');
    row.dataset.recordId = String(payload.record_id ?? '');
    row.className = 'table-row-new';

    const statusLabel = {
        present: 'Đúng giờ',
        late: 'Đi muộn',
        absent: 'Vắng không phép',
        excused: 'Vắng có phép',
        pending: 'Chưa điểm danh',
    }[payload.status] ?? payload.status ?? '—';

    const methodLabel = {
        qr: 'QR',
        face: 'Khuôn mặt',
        gps: 'GPS',
        manual: 'Thủ công',
    }[payload.method] ?? payload.method ?? '—';

    const sourceLabel = {
        self: 'Tự điểm danh',
        instructor: 'Giảng viên',
        auto: 'Tự động',
        adjustment: 'Điều chỉnh',
    }[payload.source] ?? payload.source ?? '—';

    const checkedIn = payload.checked_in_at
        ? new Date(payload.checked_in_at).toLocaleTimeString('vi-VN')
        : '—';

    row.innerHTML = `
        <td><code class="small">${escapeHtml(payload.member_code ?? '')}</code></td>
        <td class="fw-medium">${escapeHtml(payload.member_name ?? '')}</td>
        <td><span class="badge bg-success">${escapeHtml(statusLabel)}</span></td>
        <td class="small text-muted">${escapeHtml(methodLabel)}</td>
        <td class="small text-muted">${escapeHtml(sourceLabel)}</td>
        <td class="small text-muted">${escapeHtml(checkedIn)}</td>
        <td class="small text-muted">—</td>
    `;

    return row;
}

/**
 * Làm nổi bật hàng mới trong 3 giây.
 */
function flashRow(payload) {
    const row = document.querySelector(`tr[data-record-id="${CSS.escape(String(payload.record_id))}"]`);

    if (! row) {
        return;
    }

    row.classList.add('table-row-flash');

    window.setTimeout(() => row.classList.remove('table-row-flash'), 3000);
}

function escapeHtml(value) {
    const div = document.createElement('div');
    div.textContent = value ?? '';

    return div.innerHTML;
}

export default { initRealtime, bindRealtimeTable };
