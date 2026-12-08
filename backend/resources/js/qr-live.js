import QRCode from 'qrcode';

/**
 * Màn hình QR ĐỘNG cho giảng viên.
 *
 * ## Cơ chế
 *
 * - Mỗi chu kỳ `ttlSeconds` (mặc định 30s) server phát hành MỘT mã mới.
 * - Mã mới phát hành → các mã cũ của phiên bị thu hồi (hết hạn ngay) →
 *   ảnh chụp mã cũ cũng không dùng được nữa.
 * - Trong lúc còn hạn, AI cũng quét được mã đó (không giới hạn số người).
 * - Nội dung mã là URL đầy đủ chứa token QR → quét mở thẳng trang điểm danh
 *   (trang này yêu cầu đăng nhập).
 *
 * ## Tuỳ chỉnh chu kỳ
 *
 * Thanh trượt TTL cho phép giảng viên đổi nhịp xoay mã ngay trên màn hình.
 * Mỗi lần kéo → gửi lên server (`ttlEndpoint`) để lưu theo phiên.
 */
export function initQrLive(options) {
    const {
        endpoint,
        ttlEndpoint = null,
        ttlSeconds = 30,
        canvasId = 'sap-qr-canvas',
        tokenId = 'sap-qr-token',
        countdownId = 'sap-qr-countdown',
        statusId = 'sap-qr-status',
        ttlSliderId = 'sap-live-ttl-slider',
        ttlValueId = 'sap-live-ttl-value',
    } = options;

    const canvas = document.getElementById(canvasId);
    const tokenEl = document.getElementById(tokenId);
    const countdownEl = document.getElementById(countdownId);
    const statusEl = document.getElementById(statusId);
    const ttlSlider = document.getElementById(ttlSliderId);
    const ttlValueEl = document.getElementById(ttlValueId);

    if (! canvas || ! tokenEl) {
        return null;
    }

    let expiresAt = 0;
    let countdownTimer = null;
    let stopped = false;
    let refreshing = false;

    // TTL hiện tại (giây) — nguồn sự thật là thanh trượt.
    let currentTtl = Number(ttlSeconds) || 30;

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

            // Nội dung mã QR: ưu tiên URL điểm danh có token (luồng hợp nhất).
            const content = qr_content || check_in_url || token;

            setText(tokenEl, content);

            // TTL do server quyết định (đã áp dụng giới hạn min/max).
            currentTtl = Number(ttl) || currentTtl;
            expiresAt = Date.now() + currentTtl * 1000;

            await drawQr(content);

            const expiryText = expires_at
                ? new Date(expires_at).toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
                : null;

            setStatus(
                expiryText
                    ? `Mã QR đang hoạt động — hết hạn lúc ${expiryText}.`
                    : `Mã QR đang hoạt động — làm mới sau ${currentTtl} giây.`,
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

        if (remaining === 0 && ! refreshing) {
            setStatus('Mã QR đã hết hạn, đang làm mới...', 'warning');
        }
    }

    // ------------------------------------------------------------------
    // Tuỳ chỉnh chu kỳ xoay mã (thanh trượt)
    // ------------------------------------------------------------------
    function applyTtl(seconds, { persist = true } = {}) {
        currentTtl = Math.max(10, Number(seconds) || 30);

        if (ttlValueEl) {
            ttlValueEl.textContent = currentTtl + 's';
        }

        if (persist && ttlEndpoint) {
            window.axios
                .post(ttlEndpoint, { qr_ttl_seconds: currentTtl })
                .then(() => {
                    setStatus(`Đã đặt chu kỳ đổi mã: ${currentTtl}s.`, 'success');
                })
                .catch(() => {
                    setStatus('Không lưu được chu kỳ đổi mã.', 'warning');
                });
        }

        // Đồng hồ đếm ngược phải khớp với TTL mới ngay lập tức.
        expiresAt = Date.now() + currentTtl * 1000;
    }

    ttlSlider?.addEventListener('change', () => {
        applyTtl(ttlSlider.value);
    });

    // ------------------------------------------------------------------
    // Vòng lặp
    // ------------------------------------------------------------------
    refresh();
    tick();

    countdownTimer = window.setInterval(tick, 1000);

    // Xoay mã: mỗi lần hết hạn → lấy mã mới. Mã cũ bị server thu hồi.
    window.setInterval(() => {
        if (! stopped && ! refreshing && expiresAt - Date.now() <= 2000) {
            refresh();
        }
    }, 1000);

    window.addEventListener('beforeunload', () => {
        stopped = true;
        window.clearInterval(countdownTimer);
    });

    return {
        refresh,
        stop() {
            stopped = true;
            window.clearInterval(countdownTimer);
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
