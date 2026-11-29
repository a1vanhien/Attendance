import QRCode from 'qrcode';

/**
 * Màn hình QR động cho giảng viên (Giai đoạn 3 — hạng mục 3.5).
 *
 * - Tự lấy token QR mới mỗi 30 giây (endpoint trả token còn hạn).
 * - Vẽ mã QR bằng thư viện `qrcode` vào canvas.
 * - Hiển thị đồng hồ đếm ngược thời gian hạn của mã.
 */
export function initQrLive(options) {
    const {
        endpoint,
        ttlSeconds = 30,
        rotateSeconds = 60,
        canvasId = 'sap-qr-canvas',
        tokenId = 'sap-qr-token',
        countdownId = 'sap-qr-countdown',
        statusId = 'sap-qr-status',
    } = options;

    const canvas = document.getElementById(canvasId);
    const tokenEl = document.getElementById(tokenId);
    const countdownEl = document.getElementById(countdownId);
    const statusEl = document.getElementById(statusId);

    if (! canvas || ! tokenEl) {
        return null;
    }

    let expiresAt = 0;
    let timer = null;
    let countdownTimer = null;
    let rotateTimer = null;
    let stopped = false;
    let refreshing = false;

    async function drawQr(value) {
        await QRCode.toCanvas(canvas, value, {
            width: 340,
            margin: 2,
            errorCorrectionLevel: 'M',
            color: { dark: '#0f172a', light: '#ffffff' },
        });
    }

    async function refresh() {
        if (stopped || refreshing) {
            return;
        }

        refreshing = true;

        try {
            const response = await window.axios.get(endpoint);

            if (! response.data?.success) {
                setStatus(response.data?.message ?? 'Không lấy được mã QR.', 'danger');

                return;
            }

            const { token, qr_content, check_in_url, ttl, expires_at } = response.data.data;

            // Nội dung mã QR: ưu tiên đường dẫn điểm danh của phiên (luồng
            // hợp nhất), fallback về token kiểu cũ.
            const content = qr_content || check_in_url || token;

            setText(tokenEl, content);
            expiresAt = Date.now() + (ttl ?? ttlSeconds) * 1000;

            await drawQr(content);

            const expiryText = expires_at
                ? new Date(expires_at).toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
                : null;

            setStatus(
                expiryText
                    ? `Mã QR đang hoạt động — hết hạn lúc ${expiryText}.`
                    : `Mã QR đang hoạt động — làm mới sau ${ttl ?? ttlSeconds} giây.`,
                'success'
            );
        } catch (error) {
            setStatus(
                error?.response?.data?.message ?? 'Không kết nối được máy chủ để làm mới mã QR.',
                'danger'
            );
        } finally {
            refreshing = false;
        }
    }

    function setStatus(message, tone = 'info') {
        if (! statusEl) {
            return;
        }

        statusEl.textContent = message;
        statusEl.className = 'small text-' + tone;
    }

    /**
     * Ghi nội dung vào phần tử (hỗ trợ cả <input> và <code>).
     */
    function setText(element, value) {
        if (! element) {
            return;
        }

        if ('value' in element) {
            element.value = value;
        } else {
            element.textContent = value;
        }
    }

    function tick() {
        if (! countdownEl) {
            return;
        }

        const remaining = Math.max(0, Math.ceil((expiresAt - Date.now()) / 1000));

        countdownEl.textContent = remaining + 's';
        countdownEl.classList.toggle('is-warning', remaining > 0 && remaining <= 10);
        countdownEl.classList.toggle('is-danger', remaining === 0);

        if (remaining === 0 && !refreshing) {
            setStatus('Mã QR đã hết hạn, đang làm mới...', 'warning');
        }
    }

    refresh();
    tick();

    countdownTimer = window.setInterval(tick, 1000);

    timer = window.setInterval(() => {
        if (expiresAt - Date.now() <= 2000 && !refreshing) {
            refresh();
        }
    }, 1000);

    // Xoay link định kỳ (mặc định 60s) để mã trên màn hình luôn là link
    // mới nhất — link cũ vẫn chạy tới khi hết hạn nhưng sẽ sớm bị thay thế.
    rotateTimer = window.setInterval(() => {
        if (!refreshing) {
            refresh();
        }
    }, Math.max(15, rotateSeconds) * 1000);

    window.addEventListener('beforeunload', () => {
        stopped = true;
        window.clearInterval(timer);
        window.clearInterval(countdownTimer);
        window.clearInterval(rotateTimer);
    });

    return {
        refresh,
        stop() {
            stopped = true;
            window.clearInterval(timer);
            window.clearInterval(countdownTimer);
            window.clearInterval(rotateTimer);
        },
    };
}

/**
 * Trình quét mã QR dùng chung cho màn hình điểm danh trực tiếp.
 *
 * Gắn vào element `<qr-scanner>` và lắng nghe sự kiện `sap:scan`.
 */
export function initQrScanner(element, { onScan }) {
    if (! element) {
        return null;
    }

    element.addEventListener('sap:scan', (event) => {
        onScan?.(event.detail?.value);
    });

    return element;
}
