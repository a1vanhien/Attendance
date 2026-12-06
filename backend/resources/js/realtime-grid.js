/**
 * Realtime cho LƯỚI kết quả điểm danh (trang chi tiết phiên).
 *
 * Lắng nghe sự kiện `sap:realtime` (phát ra từ `realtime.js`) và:
 *  - Cập nhật trạng thái của ô sinh viên đã có trong lưới (đổi màu/giờ/lý do).
 *  - Thêm ô mới cho sinh viên vừa điểm danh (nếu chưa có trong lưới).
 *  - Cập nhật số liệu thống kê (biểu đồ tròn + chú giải).
 *
 * Sự kiện phát ra ra ngoài:
 *  - `sap:realtime-grid` — detail: { recordId, memberId, status, action }
 */

const STATUS_META = {
    present: { tone: 'is-present', display: 'present', label: 'Đúng giờ' },
    late: { tone: 'is-late', display: 'late', label: 'Đi muộn' },
    absent: { tone: 'is-absent', display: 'absent', label: 'Vắng không phép' },
    excused: { tone: 'is-excused', display: 'excused', label: 'Vắng có phép' },
    pending: { tone: 'is-pending', display: 'pending', label: 'Chưa điểm danh' },
};

/**
 * Khởi tạo realtime cho lưới điểm danh.
 *
 * @param {object} options
 * @param {string} options.gridId         Id của container `.sap-grid`.
 * @param {number} options.sessionId      Id phiên điểm danh.
 * @param {string} [options.statsSelector] Selector chứa các phần tử thống kê.
 * @param {boolean} [options.avatarOnly]   Chế độ chỉ hiện ảnh.
 */
export function bindRealtimeGrid(options) {
    const {
        gridId = 'sap-session-grid',
        sessionId = null,
        stats = {},
        avatarOnly = false,
    } = options;

    const grid = document.getElementById(gridId);

    if (! grid) {
        return null;
    }

    const seen = new Set();

    // Nạp sẵn các bản ghi đã có trong lưới để tránh thêm trùng.
    grid.querySelectorAll('[data-sap-record-id]').forEach((cell) => {
        seen.add(String(cell.dataset.sapRecordId));
    });

    const listener = (event) => {
        const payload = event.detail ?? {};

        if (sessionId && payload.session_id && Number(payload.session_id) !== Number(sessionId)) {
            return;
        }

        const recordId = String(payload.record_id ?? '');

        if (! recordId) {
            return;
        }

        const existing = grid.querySelector(`[data-sap-record-id="${CSS.escape(recordId)}"]`);

        if (existing) {
            seen.delete(recordId);
            applyStatus(existing, payload);
            seen.add(recordId);

            flash(existing);

            updateStats(payload);

            window.dispatchEvent(
                new CustomEvent('sap:realtime-grid', {
                    detail: { recordId, memberId: payload.member_id, status: payload.status, action: 'updated' },
                })
            );

            return;
        }

        // Bản ghi mới — chỉ thêm nếu chưa từng thấy.
        if (seen.has(recordId)) {
            return;
        }

        seen.add(recordId);

        const cell = buildCell(payload, { avatarOnly, grid });

        if (cell) {
            grid.appendChild(cell);
            flash(cell);

            updateStats(payload);

            window.dispatchEvent(
                new CustomEvent('sap:realtime-grid', {
                    detail: { recordId, memberId: payload.member_id, status: payload.status, action: 'created' },
                })
            );
        }
    };

    window.addEventListener('sap:realtime', listener);

    /* ------------------------------------------------------------------
     * Áp dụng trạng thái mới cho một ô đã tồn tại.
     * ------------------------------------------------------------------*/
    function applyStatus(cell, payload) {
        const status = payload.status ?? 'pending';
        const meta = STATUS_META[status] ?? STATUS_META.pending;

        // Xoá các class trạng thái cũ.
        Object.values(STATUS_META).forEach((item) => {
            cell.classList.remove(item.tone);
        });

        cell.classList.remove(
            'sap-grid-cell--present',
            'sap-grid-cell--late',
            'sap-grid-cell--absent',
            'sap-grid-cell--excused',
            'sap-grid-cell--pending'
        );

        cell.classList.add(meta.tone);
        cell.classList.add(`sap-grid-cell--${meta.display}`);

        // Cập nhật tooltip + aria-label.
        const name = payload.member_name ?? '';
        const tooltip = name ? `${name} — ${meta.label}` : meta.label;

        cell.setAttribute('title', tooltip);
        cell.setAttribute('aria-label', tooltip);

        // Cập nhật giờ điểm danh.
        const metaBox = cell.querySelector('.sap-grid-cell-meta');

        if (metaBox) {
            const time = metaBox.querySelector('small.text-muted');

            if (payload.checked_in_at) {
                const label = new Date(payload.checked_in_at).toLocaleTimeString('vi-VN', {
                    hour: '2-digit',
                    minute: '2-digit',
                });

                if (time) {
                    time.innerHTML = `<i class="bi bi-clock me-1"></i>${label}`;
                } else {
                    const el = document.createElement('small');
                    el.className = 'text-muted';
                    el.innerHTML = `<i class="bi bi-clock me-1"></i>${label}`;
                    metaBox.prepend(el);
                }
            } else if (time) {
                time.remove();
            }

            // Cập nhật ghi chú (lý do) nếu có.
            const note = metaBox.querySelector('.sap-grid-cell-note');

            if (payload.note && ['excused', 'absent'].includes(status)) {
                if (note) {
                    note.textContent = payload.note;
                    note.setAttribute('title', payload.note);
                } else {
                    const el = document.createElement('small');
                    el.className = 'sap-grid-cell-note';
                    el.textContent = payload.note;
                    el.setAttribute('title', payload.note);
                    metaBox.appendChild(el);
                }
            } else if (note) {
                note.remove();
            }
        }

        // Ô đã điểm danh thì không bấm được nữa.
        const markable = cell.querySelector('[data-sap-mark-url]');

        if (markable && status !== 'pending') {
            markable.removeAttribute('data-sap-mark-url');
            markable.removeAttribute('role');
            markable.removeAttribute('tabindex');
            cell.classList.remove('is-clickable');
            cell.setAttribute('title', tooltip);
        }
    }

    /* ------------------------------------------------------------------
     * Tạo ô mới cho bản ghi vừa đến.
     * ------------------------------------------------------------------*/
    function buildCell(payload, { avatarOnly: compact, grid: container }) {
        const status = payload.status ?? 'pending';
        const meta = STATUS_META[status] ?? STATUS_META.pending;
        const name = payload.member_name ?? '—';
        const tooltip = payload.member_name ? `${payload.member_name} — ${meta.label}` : meta.label;

        const cell = document.createElement('div');

        cell.className = `sap-grid-cell sap-grid-cell--${meta.display} ${meta.tone}`
            + (compact ? ' is-compact' : '');
        cell.dataset.sapRecordId = String(payload.record_id ?? '');
        cell.dataset.sapMemberId = String(payload.member_id ?? '');
        cell.setAttribute('title', tooltip);
        cell.setAttribute('aria-label', tooltip);

        // Avatar: dùng chữ cái đầu (không có URL ảnh trong payload realtime).
        const initial = (name || '?').trim().charAt(0).toUpperCase();

        const avatar = document.createElement('div');
        avatar.className = 'sap-grid-cell-avatar';

        const avatarSpan = document.createElement('span');
        avatarSpan.className = 'sap-avatar';
        avatarSpan.style.width = '36px';
        avatarSpan.style.height = '36px';
        avatarSpan.style.fontSize = '.9rem';
        avatarSpan.textContent = initial;

        avatar.appendChild(avatarSpan);
        cell.appendChild(avatar);

        // Tên / giờ / ghi chú luôn được tạo.
        // Chế độ "chỉ ảnh" chỉ ẩn chúng bằng class `is-compact` (CSS),
        // nhờ vậy người dùng đổi qua lại không phải tải lại trang.
        const nameBox = document.createElement('div');
        nameBox.className = 'sap-grid-cell-name';
        nameBox.textContent = name;
        cell.appendChild(nameBox);

        const metaBox = document.createElement('div');
        metaBox.className = 'sap-grid-cell-meta';

        if (payload.checked_in_at) {
            const time = document.createElement('small');
            time.className = 'text-muted';

            const label = new Date(payload.checked_in_at).toLocaleTimeString('vi-VN', {
                hour: '2-digit',
                minute: '2-digit',
            });

            time.innerHTML = `<i class="bi bi-clock me-1"></i>${label}`;
            metaBox.appendChild(time);
        }

        if (payload.note && ['excused', 'absent'].includes(status)) {
            const note = document.createElement('small');
            note.className = 'sap-grid-cell-note';
            note.textContent = payload.note;
            note.setAttribute('title', payload.note);
            metaBox.appendChild(note);
        }

        cell.appendChild(metaBox);

        container.appendChild(cell);

        return cell;
    }

    /* ------------------------------------------------------------------
     * Cập nhật số liệu thống kê (nếu trang có render sẵn).
     * ------------------------------------------------------------------*/
    function updateStats(payload) {
        const status = payload.status;

        if (! status || ! stats[status]) {
            return;
        }

        const counter = document.getElementById(stats[status]);

        if (counter) {
            counter.textContent = String(Number(counter.textContent || 0) + 1);
        }
    }

    /* ------------------------------------------------------------------
     * Làm nổi bật ô vừa cập nhật.
     * ------------------------------------------------------------------*/
    function flash(cell) {
        cell.classList.add('is-realtime-flash');

        window.setTimeout(() => cell.classList.remove('is-realtime-flash'), 3000);
    }

    return () => window.removeEventListener('sap:realtime', listener);
}

export default { bindRealtimeGrid };
