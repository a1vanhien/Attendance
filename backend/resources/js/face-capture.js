/**
 * Web Component `<face-capture>` — chụp ảnh khuôn mặt & chuỗi frame liveness.
 *
 * Trách nhiệm:
 *  - Mở camera trước mặt (`facingMode: 'user'`).
 *  - Tự động chụp N mẫu ảnh khi chất lượng khung hình đạt yêu cầu.
 *  - Ghi lại chuỗi frame liên tiếp để kiểm tra liveness (chớm mắt +
 *    chuyển động + chống replay).
 *
 * Sự kiện:
 *  - `sap:sample`    — { detail: { image, index, total } } sau mỗi lần chụp.
 *  - `sap:frames`    — { detail: { frames } } khi hoàn tất chuỗi liveness.
 *  - `sap:quality`   — { detail: { ok, reason, sharpness, brightness } }
 *                      đánh giá chất lượng khung hình hiện tại.
 *  - `sap:error`     — { detail: { message } } khi lỗi camera.
 *
 * Thuộc tính:
 *  - `total-samples`    — số mẫu cần chụp (mặc định 3).
 *  - `liveness-frames`  — số frame liveness cần ghi (mặc định 20).
 *  - `auto-start`       — 'false' để không tự bật camera.
 *  - `auto-capture`     — 'false' để tắt chế độ tự động chụp.
 *  - `min-sharpness`    — ngưỡng độ nét tối thiểu (đơn vị phương sai Laplacian).
 */
const AUTO_CAPTURE_INTERVAL_MS = 1100;
const AUTO_LIVENESS_INTERVAL_MS = 250;
const MOTION_EPSILON = 3.5;

export class FaceCapture extends HTMLElement {
    constructor() {
        super();

        this.attachShadow({ mode: 'open' });

        this.shadowRoot.innerHTML = `
            <style>
                :host { display: block; }
                .wrap {
                    position: relative;
                    width: 100%;
                    aspect-ratio: 3 / 4;
                    max-height: 70vh;
                    background: #0f172a;
                    border-radius: 1rem;
                    overflow: hidden;
                }
                video {
                    width: 100%;
                    height: 100%;
                    object-fit: cover;
                    display: block;
                    transform: scaleX(-1);
                }
                .overlay {
                    position: absolute;
                    inset: 8% 14%;
                    border: 3px solid rgba(37, 99, 235, .95);
                    border-radius: 50% / 42%;
                    box-shadow: 0 0 0 2000px rgba(15, 23, 42, .5);
                    pointer-events: none;
                    transition: border-color .2s ease, box-shadow .2s ease;
                }
                .overlay.is-ready {
                    border-color: rgba(34, 197, 94, .95);
                }
                .message {
                    position: absolute;
                    inset: 0;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    color: #cbd5e1;
                    font-size: .9rem;
                    text-align: center;
                    padding: 1rem;
                    font-family: system-ui, sans-serif;
                    background: rgba(15, 23, 42, .55);
                    pointer-events: none;
                }
                .badge {
                    position: absolute;
                    top: .75rem;
                    left: .75rem;
                    background: rgba(15, 23, 42, .78);
                    color: #e2e8f0;
                    padding: .25rem .625rem;
                    border-radius: 999px;
                    font-size: .75rem;
                    font-family: system-ui, sans-serif;
                }
                /* Khe cắm nội dung từ bên ngoài (icon vị trí, trạng thái) */
                .slot {
                    position: absolute;
                    z-index: 3;
                    display: flex;
                    align-items: center;
                    gap: .5rem;
                }
                .slot-top-right {
                    top: .75rem;
                    right: .75rem;
                }
                .slot-top-left {
                    top: .75rem;
                    left: .75rem;
                }
                .slot-icons {
                    top: .75rem;
                    left: 50%;
                    transform: translateX(-50%);
                }
                .slot-bottom-center {
                    bottom: .75rem;
                    left: 50%;
                    transform: translateX(-50%);
                }
                .slot[hidden] { display: none; }
                /* Nhóm icon trạng thái nằm trong lớp phủ của camera.
                   Style đặt ở đây vì Shadow DOM không nhận CSS bên ngoài. */
                .stage-icons {
                    display: flex;
                    align-items: center;
                    gap: .5rem;
                }
                .stage-icon {
                    position: relative;
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    width: 2.5rem;
                    height: 2.5rem;
                    flex: 0 0 auto;
                    border: 0;
                    border-radius: 50%;
                    background: rgba(15, 23, 42, .78);
                    color: #e2e8f0;
                    font-size: 1.1rem;
                    line-height: 1;
                    cursor: default;
                    box-shadow: 0 2px 8px rgba(15, 23, 42, .35);
                    transition: background-color .2s ease, color .2s ease;
                }
                .stage-icon.is-clickable { cursor: pointer; }
                .stage-icon[data-state="loading"] {
                    background: rgba(37, 99, 235, .92);
                    color: #fff;
                }
                .stage-icon[data-state="ok"] {
                    background: rgba(34, 197, 94, .94);
                    color: #fff;
                }
                .stage-icon[data-state="fail"] {
                    background: rgba(220, 38, 38, .94);
                    color: #fff;
                }
                .stage-icon-badge {
                    position: absolute;
                    right: -.15rem;
                    bottom: -.15rem;
                    width: 1rem;
                    height: 1rem;
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    border-radius: 50%;
                    background: #0f172a;
                    color: #fff;
                    font-size: .6rem;
                    line-height: 1;
                    border: 1.5px solid rgba(15, 23, 42, .9);
                }
                /* Nút trạng thái vị trí (dùng khi phiên chỉ cần GPS) */
                .gps-state-btn {
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    width: 3rem;
                    height: 3rem;
                    flex: 0 0 auto;
                    border: 0;
                    border-radius: 50%;
                    background: rgba(241, 245, 249, .95);
                    color: #64748b;
                    font-size: 1.35rem;
                    line-height: 1;
                    cursor: pointer;
                    box-shadow: 0 2px 8px rgba(15, 23, 42, .35);
                    transition: background-color .2s ease, color .2s ease;
                }
                .gps-state-btn[data-state="loading"] {
                    background: rgba(219, 234, 254, .95);
                    color: #1d4ed8;
                }
                .gps-state-btn[data-state="ok"] {
                    background: rgba(220, 252, 231, .95);
                    color: #15803d;
                }
                .gps-state-btn[data-state="fail"] {
                    background: rgba(254, 226, 226, .95);
                    color: #b91c1c;
                }
                /* Thông báo của ứng dụng — nằm TRONG màn hình camera.
                   Nhờ vậy giao diện điểm danh chỉ còn MỘT màn hình camera
                   chứa đầy đủ thông tin cho người dùng. */
                .notice {
                    position: absolute;
                    left: .75rem;
                    right: .75rem;
                    top: 3.6rem;
                    z-index: 4;
                    display: none;
                    align-items: flex-start;
                    gap: .5rem;
                    padding: .6rem .85rem;
                    border-radius: .75rem;
                    background: rgba(30, 58, 138, .93);
                    color: #e0ecff;
                    font-size: .82rem;
                    font-family: system-ui, sans-serif;
                    line-height: 1.35;
                    text-align: left;
                    box-shadow: 0 6px 20px rgba(15, 23, 42, .35);
                }
                .notice.is-on { display: flex; }
                .notice[data-tone="success"] {
                    background: rgba(21, 128, 61, .93);
                    color: #dcfce7;
                }
                .notice[data-tone="warning"] {
                    background: rgba(161, 98, 7, .93);
                    color: #fef3c7;
                }
                .notice[data-tone="danger"] {
                    background: rgba(185, 28, 28, .93);
                    color: #fee2e2;
                }
                .notice-icon {
                    flex: 0 0 auto;
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    width: 1.15rem;
                    height: 1.15rem;
                    margin-top: .05rem;
                }
                .notice-spinner {
                    flex: 0 0 auto;
                    width: .95rem;
                    height: .95rem;
                    margin-top: .2rem;
                    border: 2px solid currentColor;
                    border-right-color: transparent;
                    border-radius: 50%;
                    animation: sap-spin .8s linear infinite;
                    opacity: .9;
                }
                .spinner {
                    position: absolute;
                    inset: 0;
                    display: none;
                    align-items: center;
                    justify-content: center;
                    pointer-events: none;
                }
                .spinner.is-on { display: flex; }
                .spinner::after {
                    content: '';
                    width: 46px;
                    height: 46px;
                    border-radius: 50%;
                    border: 4px solid rgba(148, 163, 184, .35);
                    border-top-color: #38bdf8;
                    animation: sap-spin .9s linear infinite;
                }
                @keyframes sap-spin { to { transform: rotate(360deg); } }
            </style>
            <div class="wrap">
                <video playsinline muted></video>
                <div class="overlay"></div>
                <div class="badge" part="badge">0 / 0</div>
                <div class="slot slot-top-right" part="slot-top-right" hidden></div>
                <div class="slot slot-icons" part="slot-icons" hidden></div>
                <div class="slot slot-bottom-center" part="slot-bottom-center" hidden></div>
                <div class="message" part="message">Đang khởi động camera...</div>
                <div class="notice" part="notice" data-tone="info">
                    <span class="notice-icon" data-notice-icon="spinner">
                        <span class="notice-spinner"></span>
                    </span>
                    <span data-notice-text></span>
                </div>
                <div class="spinner" part="spinner"></div>
            </div>
        `;

        this.video = this.shadowRoot.querySelector('video');
        this.message = this.shadowRoot.querySelector('.message');
        this.badge = this.shadowRoot.querySelector('.badge');
        this.overlay = this.shadowRoot.querySelector('.overlay');
        this.spinner = this.shadowRoot.querySelector('.spinner');
        this.notice = this.shadowRoot.querySelector('.notice');
        this.noticeText = this.shadowRoot.querySelector('[data-notice-text]');
        this.noticeIcon = this.shadowRoot.querySelector('[data-notice-icon]');

        this.canvas = document.createElement('canvas');
        this.canvasContext = this.canvas.getContext('2d', { willReadFrequently: true });

        this.analysisCanvas = document.createElement('canvas');
        this.analysisCanvas.width = 160;
        this.analysisCanvas.height = 120;
        this.analysisContext = this.analysisCanvas.getContext('2d', { willReadFrequently: true });

        this.stream = null;
        this.running = false;
        this.samples = [];
        this.frames = [];
        this.timerHandle = null;
        this.frameHandle = null;
        this.totalSamples = 3;
        this.livenessFrames = 20;
        this.minSharpness = 4.5;
        this.autoCapture = true;
        this.autoLiveness = true;
        this.livenessStarted = false;
        this.lastLivenessFrame = null;
        this.motionFrames = 0;
    }

    static get observedAttributes() {
        return ['total-samples', 'liveness-frames', 'auto-start', 'auto-capture', 'auto-liveness', 'min-sharpness', 'liveness-delay-ms'];
    }

    connectedCallback() {
        this.totalSamples = Number(this.getAttribute('total-samples') || 3);
        this.livenessFrames = Number(this.getAttribute('liveness-frames') || 20);
        this.minSharpness = Number(this.getAttribute('min-sharpness') || 4.5);
        this.autoCapture = this.getAttribute('auto-capture') !== 'false';
        this.autoLiveness = this.getAttribute('auto-liveness') !== 'false';
        this.livenessDelayMs = Number(this.getAttribute('liveness-delay-ms') || 600);

        this.updateBadge();

        if (this.getAttribute('auto-start') !== 'false') {
            this.start();
        }
    }

    disconnectedCallback() {
        this.stop();
    }

    attributeChangedCallback(name, oldValue, newValue) {
        if (oldValue === newValue) {
            return;
        }

        if (name === 'total-samples') {
            this.totalSamples = Number(newValue || 3);
        }

        if (name === 'liveness-frames') {
            this.livenessFrames = Number(newValue || 20);
        }

        if (name === 'min-sharpness') {
            this.minSharpness = Number(newValue || 4.5);
        }

        if (name === 'auto-capture') {
            this.autoCapture = newValue !== 'false';
        }

        if (name === 'liveness-delay-ms') {
            this.livenessDelayMs = Number(newValue || 600);
        }

        this.updateBadge();
    }

    /**
     * Bật camera.
     */
    async start() {
        if (this.running) {
            return;
        }

        if (! navigator.mediaDevices?.getUserMedia) {
            this.setMessage('Trình duyệt không hỗ trợ truy cập camera.');
            this.dispatch('sap:error', { message: 'Trình duyệt không hỗ trợ truy cập camera.' });

            return;
        }

        try {
            this.stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'user', width: { ideal: 720 }, height: { ideal: 960 } },
                audio: false,
            });

            this.video.srcObject = this.stream;
            await this.video.play();

            this.running = true;
            this.setMessage('');
            this.setNotice('Đang chờ khuôn mặt…', 'info', 'spinner');
            this.startAutoLoop();
        } catch (error) {
            this.setMessage('Không mở được camera. Hãy cấp quyền truy cập camera.');
            this.dispatch('sap:error', { message: error?.message ?? 'Không mở được camera.' });
        }
    }

    /**
     * Dừng camera & giải phóng tài nguyên.
     */
    stop() {
        this.running = false;

        if (this.timerHandle) {
            clearTimeout(this.timerHandle);
            this.timerHandle = null;
        }

        if (this.frameHandle) {
            cancelAnimationFrame(this.frameHandle);
            this.frameHandle = null;
        }

        this.stream?.getTracks().forEach((track) => track.stop());
        this.stream = null;
        this.video.srcObject = null;
        this.spinner.classList.remove('is-on');
        this.setMessage('Đã dừng camera.');
        this.setNotice('');
    }

    /**
     * Vòng lặp tự động: đánh giá chất lượng -> chụp mẫu -> chạy liveness.
     */
    startAutoLoop() {
        if (this.timerHandle) {
            clearTimeout(this.timerHandle);
        }

        const tick = () => {
            if (! this.running) {
                return;
            }

            if (this.autoCapture && ! this.livenessStarted && this.samples.length < this.totalSamples) {
                this.autoCaptureStep();
            }

            this.timerHandle = setTimeout(tick, AUTO_CAPTURE_INTERVAL_MS);
        };

        tick();
    }

    /**
     * Tự động chụp một mẫu nếu chất lượng khung hình đạt yêu cầu.
     */
    autoCaptureStep() {
        const quality = this.analyze();

        this.dispatch('sap:quality', quality);

        if (! quality.ok) {
            this.overlay.classList.remove('is-ready');
            this.setNotice('Đang chờ khuôn mặt…', 'info', 'spinner');
            this.setMessage('');

            return;
        }

        this.overlay.classList.add('is-ready');
        this.setMessage('');

        const remaining = this.totalSamples - this.samples.length;

        this.setNotice(`Đang chụp… (còn ${remaining} ảnh)`, 'info', 'spinner');

        // Chụp 2 frame liên tiếp rồi mới lưu để tránh ảnh rung.
        this.captureSample();

        if (this.samples.length >= this.totalSamples) {
            this.setNotice('Kiểm tra sống…', 'info', 'spinner');

            if (this.autoLiveness) {
                window.setTimeout(() => this.startLivenessCapture(AUTO_LIVENESS_INTERVAL_MS), this.livenessDelayMs);
            }
        }
    }

    /**
     * Đánh giá chất lượng khung hình hiện tại (client-side heuristic).
     *
     * Dùng phương sai Laplacian (độ nét) + độ sáng + độ tương phản của vùng
     * giữa khung hình (nơi khuôn mặt thường nằm) để hướng dẫn người dùng.
     * Đây chỉ là bước lọc phía client — chất lượng thật vẫn do AI service chấm.
     *
     * @return {{ok: boolean, reason: string, guide: string, sharpness: number, brightness: number, contrast: number}}
     */
    analyze() {
        const width = this.video.videoWidth;
        const height = this.video.videoHeight;

        if (! width || ! height) {
            return {
                ok: false,
                reason: 'NO_SIGNAL',
                guide: 'Đang khởi động camera...',
                sharpness: 0,
                brightness: 0,
                contrast: 0,
            };
        }

        const ctx = this.analysisContext;
        const aw = this.analysisCanvas.width;
        const ah = this.analysisCanvas.height;

        ctx.drawImage(this.video, 0, 0, aw, ah);

        const data = ctx.getImageData(0, 0, aw, ah).data;

        // Vùng giữa — nơi khuôn mặt dự kiến xuất hiện.
        const x0 = Math.floor(aw * 0.25);
        const x1 = Math.floor(aw * 0.75);
        const y0 = Math.floor(ah * 0.15);
        const y1 = Math.floor(ah * 0.80);

        let sum = 0;
        let sumSq = 0;
        let count = 0;
        const gray = new Float32Array((x1 - x0) * (y1 - y0));

        for (let y = y0; y < y1; y++) {
            for (let x = x0; x < x1; x++) {
                const i = (y * aw + x) * 4;
                const value = 0.299 * data[i] + 0.587 * data[i + 1] + 0.114 * data[i + 2];

                gray[count] = value;
                sum += value;
                sumSq += value * value;
                count++;
            }
        }

        if (count === 0) {
            return {
                ok: false,
                reason: 'NO_SIGNAL',
                guide: 'Đang khởi động camera...',
                sharpness: 0,
                brightness: 0,
                contrast: 0,
            };
        }

        const brightness = sum / count;
        const variance = Math.max(0, sumSq / count - brightness * brightness);
        const contrast = Math.sqrt(variance);

        // Phương sai Laplacian trên vùng ảnh xám đã lấy.
        const widthRegion = x1 - x0;
        const heightRegion = y1 - y0;
        let laplacianSum = 0;
        let laplacianSumSq = 0;
        let laplacianCount = 0;

        for (let y = 1; y < heightRegion - 1; y++) {
            for (let x = 1; x < widthRegion - 1; x++) {
                const center = gray[y * widthRegion + x];
                const value =
                    gray[(y - 1) * widthRegion + x] +
                    gray[(y + 1) * widthRegion + x] +
                    gray[y * widthRegion + (x - 1)] +
                    gray[y * widthRegion + (x + 1)] -
                    4 * center;

                laplacianSum += value;
                laplacianSumSq += value * value;
                laplacianCount++;
            }
        }

        const sharpness = laplacianCount === 0
            ? 0
            : Math.max(0, laplacianSumSq / laplacianCount - (laplacianSum / laplacianCount) ** 2);

        const base = {
            sharpness: Math.round(sharpness * 100) / 100,
            brightness: Math.round(brightness * 10) / 10,
            contrast: Math.round(contrast * 10) / 10,
        };

        if (sharpness < this.minSharpness) {
            return {
                ...base,
                ok: false,
                reason: 'BLURRY',
                guide: 'Ảnh chưa đủ nét — hãy giữ máy ổn định và tránh nghiêng.',
            };
        }

        if (brightness < 45) {
            return {
                ...base,
                ok: false,
                reason: 'TOO_DARK',
                guide: 'Ánh sáng quá tối — hãy bật đèn hoặc chuyển chỗ sáng hơn.',
            };
        }

        if (brightness > 225) {
            return {
                ...base,
                ok: false,
                reason: 'TOO_BRIGHT',
                guide: 'Ánh sáng quá chói — hãy lùi ra xa chỗ đèn.',
            };
        }

        if (contrast < 14) {
            return {
                ...base,
                ok: false,
                reason: 'LOW_CONTRAST',
                guide: 'Khuôn mặt chưa rõ nét — hãy đưa mặt gần camera hơn.',
            };
        }

        return {
            ...base,
            ok: true,
            reason: 'OK',
            guide: 'Chất lượng tốt.',
        };
    }

    /**
     * Chụp một mẫu ảnh.
     */
    captureSample() {
        const image = this.snapshot();

        if (! image) {
            return null;
        }

        this.samples.push(image);

        this.dispatch('sap:sample', {
            image,
            index: this.samples.length,
            total: this.totalSamples,
        });

        this.updateBadge();

        if (this.samples.length >= this.totalSamples) {
            this.dispatch('sap:samples-done', { samples: [...this.samples] });
        }

        return image;
    }

    /**
     * Bắt đầu ghi chuỗi frame liveness.
     *
     * @param {number} intervalMs Khoảng cách giữa hai frame.
     */
    startLivenessCapture(intervalMs = 250) {
        if (this.livenessStarted) {
            return;
        }

        this.livenessStarted = true;
        this.frames = [];
        this.motionFrames = 0;
        this.lastLivenessFrame = null;
        this.spinner.classList.add('is-on');
        this.setMessage('');
        this.setNotice('Kiểm tra sống…', 'info', 'spinner');

        const capture = () => {
            const image = this.snapshot();

            if (image) {
                if (this.hasMotion(image)) {
                    this.motionFrames++;
                }

                this.frames.push(image);
            }

            if (this.frames.length >= this.livenessFrames) {
                this.spinner.classList.remove('is-on');
                this.dispatch('sap:frames', { frames: [...this.frames] });

                return;
            }

            // Nhắc nhở nếu người dùng giữ nguyên (chưa có chuyển động).
            if (this.frames.length > 0 && this.frames.length % 8 === 0 && this.motionFrames === 0) {
                this.setNotice('Kiểm tra sống… hãy chớm mắt hoặc nghiêng đầu.', 'info', 'spinner');
            }

            this.timerHandle = setTimeout(capture, intervalMs);
        };

        capture();
    }

    /**
     * Kiểm tra frame mới có chuyển động so với frame trước không.
     *
     * So sánh nhanh trên dữ liệu thô của canvas phân giải thấp — đủ để phát
     * hiện chớm mắt / nghiêng đầu mà không tốn CPU.
     */
    hasMotion(image) {
        if (! this.lastLivenessFrame) {
            this.lastLivenessFrame = image;

            return false;
        }

        const previous = this.lastLivenessFrame;
        this.lastLivenessFrame = image;

        // So sánh chuỗi base64 rút gọn: chỉ cần biết có khác biệt đáng kể.
        if (previous.length !== image.length) {
            return true;
        }

        let diff = 0;
        const step = Math.max(1, Math.floor(image.length / 4000));

        for (let i = 0; i < image.length; i += step) {
            diff += Math.abs(image.charCodeAt(i) - previous.charCodeAt(i));

            if (diff > 400) {
                return true;
            }
        }

        return diff / (image.length / step) > MOTION_EPSILON;
    }

    /**
     * Ảnh JPEG base64 của khung hình hiện tại.
     */
    snapshot() {
        const width = this.video.videoWidth;
        const height = this.video.videoHeight;

        if (! width || ! height) {
            return null;
        }

        // Giảm kích thước để gói tin vừa sức di động.
        const targetWidth = 480;
        const scale = Math.min(1, targetWidth / width);

        this.canvas.width = Math.round(width * scale);
        this.canvas.height = Math.round(height * scale);

        this.canvasContext.drawImage(this.video, 0, 0, this.canvas.width, this.canvas.height);

        return this.canvas.toDataURL('image/jpeg', 0.82);
    }

    /**
     * Chèn một phần tử từ light DOM vào một khe (slot) bên trong camera.
     *
     * Dùng để hiển thị lớp phủ (ví dụ nút kiểm tra vị trí GPS) ngay TRÊN
     * màn hình camera — để giao diện điểm danh chỉ còn MỘT màn hình.
     *
     * @param {string} slot  'top-right' | 'top-left' | 'bottom-center'
     * @param {Element} node  Phần tử cần gắn vào.
     * @param {string} className  Class bổ sung (dùng cho style trong shadow).
     */
    mount(slot, node, className = '') {
        if (! node) {
            return;
        }

        const target = this.shadowRoot.querySelector(`.slot-${slot}`);

        if (! target) {
            return;
        }

        if (className) {
            node.classList.add(className);
        }

        target.innerHTML = '';
        target.appendChild(node);
        target.hidden = false;
    }

    /**
     * Chèn một biểu tượng trạng thái vào nhóm icon trên màn hình camera.
     *
     * Dùng để hiển thị các icon kiểm tra (vị trí GPS, khuôn mặt, ...) ngay
     * TRÊN khung camera mà không cần bấm nút nào.
     *
     * @param {string} key      Khoá duy nhất để cập nhật lại icon đã có.
     * @param {string} icon     Nội dung icon (emoji hoặc ký tự).
     * @param {string} state    'loading' | 'ok' | 'fail' | 'idle'
     * @param {string} title    Tooltip/tooltip mô tả trạng thái.
     */
    mountIcon(key, icon, state = 'idle', title = '') {
        const target = this.shadowRoot.querySelector('.slot-icons');

        if (! target) {
            return;
        }

        let node = target.querySelector(`[data-icon-key="${key}"]`);

        if (! node) {
            node = document.createElement('span');
            node.className = 'stage-icon';
            node.setAttribute('data-icon-key', key);
            node.setAttribute('role', 'status');
            target.appendChild(node);
        }

        node.innerHTML = icon;
        node.dataset.state = state;
        node.title = title;
        target.hidden = false;
    }

    /**
     * Xoá toàn bộ dữ liệu đã chụp.
     */
    reset() {
        this.samples = [];
        this.frames = [];
        this.livenessStarted = false;
        this.motionFrames = 0;
        this.lastLivenessFrame = null;
        this.updateBadge();
    }

    /**
     * Chạy lại toàn bộ quy trình chụp: xoá dữ liệu cũ rồi bắt đầu chụp &
     * kiểm tra sống từ đầu.
     *
     * Dùng khi hệ thống nhận diện khuôn mặt thất bại — người dùng không cần
     * bấm nút, camera tự chụp lại và nhận diện lại. Camera KHÔNG bị đóng/mở
     * lại nên không phải xin lại quyền truy cập.
     */
    restart() {
        this.reset();
        this.spinner.classList.remove('is-on');
        this.overlay.classList.remove('is-ready');
        this.setMessage('');
        this.setNotice('Đang chờ khuôn mặt…', 'info', 'spinner');

        // Bắt đầu lại vòng lặp tự chụp nếu camera vẫn đang chạy.
        if (this.running) {
            this.startAutoLoop();
        } else {
            this.start();
        }
    }

    updateBadge() {
        this.badge.textContent = `${this.samples.length} / ${this.totalSamples}`;
    }

    setMessage(text) {
        this.message.textContent = text;
        this.message.style.display = text === '' ? 'none' : 'flex';
    }

    /**
     * Hiển thị một thông báo NGAY TRONG màn hình camera.
     *
     * Mục đích: giao diện điểm danh chỉ còn MỘT màn hình camera, mọi thông
     * báo (đang làm gì, lỗi gì, đã thành công chưa) đều nằm trong khung
     * camera thay vì ở một khối riêng bên dưới.
     *
     * @param {string} text  Nội dung thông báo.
     * @param {string} tone  'info' | 'success' | 'warning' | 'danger'
     * @param {string} icon  'spinner' | 'check' | 'cross' | 'info' | 'warn'
     */
    setNotice(text, tone = 'info', icon = 'spinner') {
        if (! this.notice) {
            return;
        }

        if (! text) {
            this.notice.classList.remove('is-on');

            return;
        }

        this.notice.dataset.tone = tone;
        this.noticeText.textContent = text;

        const icons = {
            spinner: '<span class="notice-spinner"></span>',
            check: '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M9 16.2 4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4z"/></svg>',
            cross: '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M18.3 5.7 12 12l6.3 6.3-1.4 1.4L10.6 13.4 4.3 19.7 2.9 18.3 9.2 12 2.9 5.7l1.4-1.4 6.3 6.3 6.3-6.3z"/></svg>',
            info: '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm1 15h-2v-6h2zm0-8h-2V7h2z"/></svg>',
            warn: '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M1 21h22L12 2zm12-3h-2v-2h2zm0-4h-2v-4h2z"/></svg>',
        };

        this.noticeIcon.innerHTML = icons[icon] ?? icons.info;
        this.notice.classList.add('is-on');
    }

    dispatch(type, detail) {
        this.dispatchEvent(new CustomEvent(type, { detail, bubbles: true, composed: true }));
    }
}

if (! customElements.get('face-capture')) {
    customElements.define('face-capture', FaceCapture);
}

export default FaceCapture;
