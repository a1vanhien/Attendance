import QRCode from 'qrcode';

/**
 * Màn hình MÃ QR ĐIỘNG cho giảng viên.
 *
 * ## Cơ chế
 *
 * - Mỗi chu kỳ `ttlSeconds` server phát hành MỘT mã mới.
 * - Mã mới phát hành → các mã cũ của phiên bị thu hồi (hết hạn ngay) →
 *   ảnh chụp mã cũ cũng không dùng được nữa.
 * - Trong lúc còn hạn, ai cũng quét được mã đó (không giới hạn số người).
 * - Nội dung mã là URL đầy đủ chứa token QR → quét mở thẳng trang điểm danh
 *   (trang này yêu cầu đăng nhập).
 *
 * ## Tuỳ chỉnh chu kỳ
 *
 * Thanh trượt TTL cho phép giảng viên đổi nhịp xoay mã ngay trên màn hình.
 * Mỗi lần kéo → gửi lên server (`ttlEndpoint`) để lưu theo phiên.
 *
 * ## Toàn màn hình
 *
 * Nút `sap-qr-fullscreen` (hoặc phím `F`) đưa màn hình QR vào chế độ toàn
 * màn hình — thuận tiện khi chiếu lên máy chiếu / TV lớp học.
 */
export function initQrLive(options) {
    const {
        endpoint,
        ttlEndpoint = null,
        ttlSeconds = 30,
        minTtl = 5,
        canvasId = 'sap-qr-canvas',
        tokenId = 'sap-qr-token',
        countdownId = 'sap-qr-countdown',
        statusId = 'sap-qr-status',
        ttlSliderId = 'sap-live-ttl-slider',
        ttlValueId = 'sap-live-ttl-value',
        ringBarId = 'sap-qr-ring-bar',
        fullscreenId = 'sap-qr-fullscreen',
        autoFullscreen = false,
    } = options;

    const canvas = document.getElementById(canvasId);
    const tokenEl = document.getElementById(tokenId);
    const countdownEl = document.getElementById(countdownId);
    const statusEl = document.getElementById(statusId);
    const ttlSlider = document.getElementById(ttlSliderId);
    const ttlValueEl = document.getElementById(ttlValueId);
    const ringBar = document.getElementById(ringBarId);
    const fullscreenBtn = document.getElementById(fullscreenId);

    if (! canvas || ! tokenEl) {
        return null;
    }

    let expiresAt = 0;
    let countdownTimer = null;
    let stopped = false;
    let refreshing = false;

    // TTL hiện tại (giây) — nguồn sự thật là thanh trượt.
    let currentTtl = Number(ttlSeconds) || 30;

    // Chu vi vòng tròn SVG (r = 54) → dùng cho hiệu ứng vòng tròn đếm ngược.
    const RING_CIRCUMFERENCE = 2 * Math.PI * 54;

    async function drawQr(value) {
        await QRCode.toCanvas(canvas, value, {
            width: 360,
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
        statusEl.dataset.tone = tone;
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
        countdownEl.dataset.tone = remaining > 0 && remaining <= 10 ? 'warning' : 'normal';

        // Vòng tròn đếm ngược bao quanh mã QR.
        if (ringBar) {
            const ratio = currentTtl > 0 ? Math.min(1, Math.max(0, remaining / currentTtl)) : 0;

            ringBar.style.strokeDasharray = String(RING_CIRCUMFERENCE);
            ringBar.style.strokeDashoffset = String(RING_CIRCUMFERENCE * (1 - ratio));
        }

        if (remaining === 0 && ! refreshing) {
            setStatus('Mã QR đã hết hạn, đang làm mới...', 'warning');
        }
    }

    // ------------------------------------------------------------------
    // Tuỳ chỉnh chu kỳ xoay mã (thanh trượt)
    // ------------------------------------------------------------------
    function applyTtl(seconds, { persist = true } = {}) {
        currentTtl = Math.max(minTtl, Number(seconds) || minTtl);

        if (ttlValueEl) {
            ttlValueEl.textContent = currentTtl + 's';
        }

        if (ttlSlider && Number(ttlSlider.value) !== currentTtl) {
            ttlSlider.value = String(currentTtl);
        }

        if (persist && ttlEndpoint) {
            // Route là `PUT` (`attendance.live.qr.ttl`) — phải khớp method.
            window.axios
                .put(ttlEndpoint, { qr_ttl_seconds: currentTtl })
                .then(() => {
                    setStatus(`Đã đặt chu kỳ đổi mã: ${currentTtl}s.`, 'success');
                })
                .catch((error) => {
                    setStatus(
                        error?.response?.data?.message ?? 'Không lưu được chu kỳ đổi mã.',
                        'warning'
                    );
                });
        }

        // Đồng hồ đếm ngược phải khớp với TTL mới ngay lập tức.
        expiresAt = Date.now() + currentTtl * 1000;
    }

    ttlSlider?.addEventListener('change', () => {
        applyTtl(ttlSlider.value);
    });

    // ------------------------------------------------------------------
    // Toàn màn hình
    // ------------------------------------------------------------------
    function isFullscreen() {
        return Boolean(document.fullscreenElement);
    }

    function enterFullscreen() {
        const root = document.getElementById('sap-qr-live');

        if (! root) {
            return;
        }

        root.requestFullscreen?.().catch(() => {
            setStatus('Trình duyệt không cho phép toàn màn hình.', 'warning');
        });
    }

    function exitFullscreen() {
        document.exitFullscreen?.();
    }

    function toggleFullscreen() {
        if (isFullscreen()) {
            exitFullscreen();

            return;
        }

        enterFullscreen();
    }

    fullscreenBtn?.addEventListener('click', toggleFullscreen);

    // Phím tắt: `F` bật/tắt toàn màn hình.
    document.addEventListener('keydown', (event) => {
        if (event.key?.toLowerCase() !== 'f') {
            return;
        }

        // Bỏ qua khi đang gõ vào ô nhập liệu.
        const tag = document.activeElement?.tagName;

        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') {
            return;
        }

        event.preventDefault();
        toggleFullscreen();
    });

    // Đồng bộ trạng thái nút theo trạng thái toàn màn hình thực tế.
    document.addEventListener('fullscreenchange', () => {
        if (! fullscreenBtn) {
            return;
        }

        const active = isFullscreen();

        fullscreenBtn.innerHTML = active
            ? '<i class="bi bi-arrows-angle-contract me-1"></i>Thoát toàn màn hình'
            : '<i class="bi bi-arrows-fullscreen me-1"></i>Toàn màn hình';
    });

    // Mở trang với `?fullscreen=1` → vào thẳng chế độ toàn màn hình.
    if (autoFullscreen) {
        // Trình duyệt chỉ cho gọi requestFullscreen từ hành động của người
        // dùng → thử gọi ngay, nếu bị chặn thì chờ tương tác đầu tiên.
        enterFullscreen();

        const unlock = () => {
            if (! isFullscreen()) {
                enterFullscreen();
            }

            document.removeEventListener('click', unlock);
            document.removeEventListener('keydown', unlock);
        };

        document.addEventListener('click', unlock);
        document.addEventListener('keydown', unlock);
    }

    // ------------------------------------------------------------------
    // Vòng lặp
    // ------------------------------------------------------------------
    refresh();
    tick();

    countdownTimer = window.setInterval(tick, 250);

    // Xoay mã: mỗi lần hết hạn → lấy mã mới. Mã cũ bị server thu hồi.
    window.setInterval(() => {
        if (! stopped && ! refreshing && expiresAt - Date.now() <= 1000) {
            refresh();
        }
    }, 500);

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
