import jsQR from 'jsqr';

/**
 * Web Component `<qr-scanner>` — quét mã QR bằng camera.
 *
 * Ưu tiên `BarcodeDetector` (native, nhanh) nếu trình duyệt hỗ trợ,
 * nếu không sẽ dùng jsQR đọc từ canvas.
 *
 * Sự kiện:
 *  - `sap:scan`  — chi tiết { detail: { value } } khi đọc được mã.
 *  - `sap:error` — chi tiết { detail: { message } } khi lỗi camera.
 *
 * Thuộc tính:
 *  - `facing-mode`  : 'environment' | 'user' (mặc định environment).
 *  - `auto-start`    : 'true' để tự bật camera khi được gắn vào DOM.
 */
export class QrScanner extends HTMLElement {
    constructor() {
        super();

        this.attachShadow({ mode: 'open' });

        this.shadowRoot.innerHTML = `
            <style>
                :host { display: block; }
                .wrap {
                    position: relative;
                    width: 100%;
                    aspect-ratio: 1;
                    background: #0f172a;
                    border-radius: 1rem;
                    overflow: hidden;
                }
                video {
                    width: 100%;
                    height: 100%;
                    object-fit: cover;
                    display: block;
                }
                canvas { display: none; }
                .overlay {
                    position: absolute;
                    inset: 12%;
                    border: 3px solid rgba(37, 99, 235, .9);
                    border-radius: .75rem;
                    box-shadow: 0 0 0 2000px rgba(15, 23, 42, .45);
                    pointer-events: none;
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
                }
            </style>
            <div class="wrap">
                <video playsinline muted></video>
                <canvas></canvas>
                <div class="overlay"></div>
                <div class="message" part="message">Đang khởi động camera...</div>
            </div>
        `;

        this.video = this.shadowRoot.querySelector('video');
        this.canvas = this.shadowRoot.querySelector('canvas');
        this.context = this.canvas.getContext('2d', { willReadFrequently: true });
        this.message = this.shadowRoot.querySelector('.message');

        this.stream = null;
        this.running = false;
        this.frameHandle = null;
        this.detector = null;
        this.lastValue = null;
        this.lastDetectedAt = 0;
        this.facingMode = 'environment';
        this.duplicateWindowMs = 2500;
    }

    static get observedAttributes() {
        return ['facing-mode', 'auto-start'];
    }

    connectedCallback() {
        if (this.getAttribute('auto-start') !== 'false') {
            this.start();
        }
    }

    disconnectedCallback() {
        this.stop();
    }

    attributeChangedCallback(name, oldValue, newValue) {
        if (name === 'facing-mode' && oldValue !== newValue && newValue) {
            this.facingMode = newValue;
        }
    }

    /**
     * Bật camera & vòng lặp quét.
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
                video: { facingMode: this.facingMode, width: { ideal: 1280 }, height: { ideal: 720 } },
                audio: false,
            });

            this.video.srcObject = this.stream;
            await this.video.play();

            this.running = true;
            this.setMessage('Đưa mã QR vào khung hình.');

            this.detector = 'BarcodeDetector' in window ? new window.BarcodeDetector({ formats: ['qr_code'] }) : null;

            this.loop();
        } catch (error) {
            this.setMessage('Không mở được camera. Hãy cấp quyền truy cập camera.');
            this.dispatch('sap:error', { message: error?.message ?? 'Không mở được camera.' });
        }
    }

    /**
     * Dừng camera.
     */
    stop() {
        this.running = false;

        if (this.frameHandle) {
            cancelAnimationFrame(this.frameHandle);
            this.frameHandle = null;
        }

        this.stream?.getTracks().forEach((track) => track.stop());
        this.stream = null;
        this.video.srcObject = null;
        this.setMessage('Đã dừng camera.');
    }

    loop() {
        if (! this.running) {
            return;
        }

        this.frameHandle = requestAnimationFrame(() => this.loop());

        if (this.video.readyState !== this.video.HAVE_ENOUGH_DATA) {
            return;
        }

        this.detect();
    }

    async detect() {
        const width = this.video.videoWidth;
        const height = this.video.videoHeight;

        if (! width || ! height) {
            return;
        }

        if (this.detector) {
            try {
                const codes = await this.detector.detect(this.video);

                if (codes.length > 0) {
                    this.emit(codes[0].rawValue);

                    return;
                }
            } catch (error) {
                // Một số trình duyệt trả về lỗi ngẫu nhiên -> bỏ qua.
            }
        }

        // Fallback: jsQR đọc từ canvas.
        this.canvas.width = width;
        this.canvas.height = height;

        this.context.drawImage(this.video, 0, 0, width, height);

        const imageData = this.context.getImageData(0, 0, width, height);
        const code = jsQR(imageData.data, width, height, { inversionAttempts: 'dontInvert' });

        if (code?.data) {
            this.emit(code.data);
        }
    }

    /**
     * Phát sự kiện khi đọc được mã (có chống trùng trong khoảng ngắn).
     */
    emit(value) {
        const now = Date.now();

        if (this.lastValue === value && now - this.lastDetectedAt < this.duplicateWindowMs) {
            return;
        }

        this.lastValue = value;
        this.lastDetectedAt = now;

        this.dispatch('sap:scan', { value });
    }

    setMessage(text) {
        this.message.textContent = text;
        this.message.style.display = text === '' ? 'none' : 'flex';
    }

    dispatch(type, detail) {
        this.dispatchEvent(new CustomEvent(type, { detail, bubbles: true, composed: true }));
    }
}

if (! customElements.get('qr-scanner')) {
    customElements.define('qr-scanner', QrScanner);
}

export default QrScanner;
