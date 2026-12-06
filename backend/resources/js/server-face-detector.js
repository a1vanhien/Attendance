/**
 * Bộ định vị khuôn mặt GỌI SERVER (qua Laravel proxy tới AI service).
 *
 * VÌ SAO CẦN LỚP NÀY?
 * ───────────────────
 * Bộ dò da (YCbCr) chạy hoàn toàn ở trình duyệt — nhanh và không cần mạng —
 * nhưng SAI LỆCH LỚN khi nền có tông màu da (tường ấm, gỗ, ánh sáng vàng).
 * Khi đó vùng "da" phủ gần hết khung hình, hộp bao ước lượng lệch hàng trăm
 * pixel và hệ thống báo nhầm "Hãy đưa khuôn mặt vào giữa khung hình" dù
 * người dùng đã đặt mặt đúng.
 *
 * AI service đã nạp sẵn detector SCRFD (buffalo_l) cho ra bbox chính xác.
 * Endpoint `/detect` chỉ chạy detector (bỏ qua trích xuất embedding) nên
 * rất nhanh. Lớp này gọi endpoint đó mỗi chu kỳ và trả về hộp bao đã
 * chuẩn hoá về toạ độ video gốc.
 *
 * Nếu server không trả lời (mất mạng, AI service chưa sẵn sàng) → trả về
 * `null` để component dùng bộ dò da dự phòng. Như vậy luồng chính vẫn hoạt
 * động, chỉ mất độ chính xác trong lúc server lỗi.
 */

/**
 * @typedef {object} DetectedFace
 * @property {number} x           Toạ độ X (pixel video gốc).
 * @property {number} y           Toạ độ Y (pixel video gốc).
 * @property {number} width       Bề rộng (pixel video gốc).
 * @property {number} height      Chiều cao (pixel video gốc).
 * @property {number} confidence  Độ tin cậy 0..1.
 * @property {boolean} fragmented Cụm da bị chia nhỏ (tay che mặt).
 * @property {string} source      Nguồn phát hiện.
 * @property {?{yaw_ratio: number, pitch_ratio: ?number, nose_offset_y: number}} pose
 *           Số đo góc quay đã chuẩn hoá (null nếu server không trả).
 */

export class ServerFaceDetector {
    /**
     * @param {string} endpoint  URL của Laravel proxy (`/attendance/face-detect`).
     */
    constructor(endpoint) {
        this.endpoint = endpoint;
        this.available = true;
        this.lastError = null;
        this.lastStatus = null;

        // Số lần lỗi liên tiếp — dùng để BACKOFF (không spam server khi
        // AI service đang nạp model, mất ~40 giây).
        this.failureCount = 0;

        // Mốc thời gian sớm nhất được thử lại (epoch ms). Khi AI service
        // trả 503 (chưa sẵn sàng) ta tạm ngưng gọi trong một khoảng.
        this.retryAfter = 0;
    }

    /**
     * Khoảng chờ trước khi thử lại (ms) — tăng dần theo số lần lỗi.
     *
     * 503 = AI service chưa nạp xong model → chờ lâu hơn.
     * Lỗi khác (500, mạng) → chờ ngắn hơn.
     */
    backoffDelay() {
        if (this.lastStatus === 503) {
            return Math.min(30_000, 3_000 * Math.min(this.failureCount, 10));
        }

        return Math.min(5_000, 1_000 * Math.min(this.failureCount, 5));
    }

    /**
     * Phát hiện khuôn mặt trong một frame.
     *
     * @param {HTMLVideoElement} video
     * @returns {Promise<DetectedFace|null>}
     */
    async detect(video) {
        if (! this.available || ! video || ! video.videoWidth || ! video.videoHeight) {
            return null;
        }

        // Đang trong thời gian chờ sau lỗi gần nhất → bỏ qua, dùng bộ dò da.
        if (Date.now() < this.retryAfter) {
            return null;
        }

        const image = this.grab(video);

        if (! image) {
            return null;
        }

        try {
            const response = await fetch(this.endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.head.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                credentials: 'same-origin',
                body: JSON.stringify({ image }),
            });

            if (! response.ok) {
                this.lastStatus = response.status;
                this.lastError = `HTTP ${response.status}`;
                this.failureCount++;
                this.retryAfter = Date.now() + this.backoffDelay();

                // 401/403 = sai phiên → không thử lại (sẽ spam request).
                // 419 = CSRF hết hạn → session có thể đã đổi → cũng tắt.
                // 5xx = lỗi server tạm thời → vẫn thử lại ở vòng sau (có backoff).
                if (response.status >= 400 && response.status < 500) {
                    this.available = false;
                }

                return null;
            }

            // Thành công → reset bộ đếm lỗi & backoff.
            this.failureCount = 0;
            this.lastStatus = 200;
            this.lastError = null;
            this.retryAfter = 0;

            const payload = await response.json();
            const data = payload?.data ?? {};

            if (! data.detected || ! Array.isArray(data.faces) || data.faces.length === 0) {
                return null;
            }

            const face = data.faces[0];
            const bbox = face?.bbox;

            if (! bbox) {
                return null;
            }

            // Ảnh gửi lên đã được resize về cạnh dài 640 (xem `resize_long_edge`
            // của AI service) → phải quy đổi toạ độ về khung video gốc.
            const sourceWidth = data.image_width || bbox.x + bbox.width;
            const sourceHeight = data.image_height || bbox.y + bbox.height;

            const scaleX = video.videoWidth / sourceWidth;
            const scaleY = video.videoHeight / sourceHeight;

            return {
                x: bbox.x * scaleX,
                y: bbox.y * scaleY,
                width: bbox.width * scaleX,
                height: bbox.height * scaleY,
                confidence: typeof face.score === 'number' ? face.score : 0.9,
                fragmented: false,
                source: 'server',
                // Số đo góc quay — dùng để biết người dùng đã quay đúng
                // hướng chưa (chụp ảnh ngay khi đạt, không chờ hết timer).
                pose: face.pose ?? null,
                landmarks: Array.isArray(face.landmarks) ? face.landmarks : null,
            };
        } catch (error) {
            this.lastError = error?.message ?? 'network';

            return null;
        }
    }

    /**
     * Chụp 1 frame từ video thành JPEG base64 (không data URI prefix).
     *
     * @param {HTMLVideoElement} video
     * @returns {string|null}
     */
    grab(video) {
        // Canvas nhỏ vừa đủ: detector chỉ cần ~640px cạnh dài, gửi ảnh lớn
        // chỉ làm chậm mạng mà không tăng độ chính xác.
        const maxEdge = 640;

        const scale = Math.min(1, maxEdge / Math.max(video.videoWidth, video.videoHeight));

        const width = Math.max(1, Math.round(video.videoWidth * scale));
        const height = Math.max(1, Math.round(video.videoHeight * scale));

        if (! this.canvas) {
            this.canvas = document.createElement('canvas');
            this.context = this.canvas.getContext('2d', { willReadFrequently: false });
        }

        this.canvas.width = width;
        this.canvas.height = height;

        try {
            this.context.drawImage(video, 0, 0, width, height);

            const dataUrl = this.canvas.toDataURL('image/jpeg', 0.8);

            return dataUrl.split(',')[1] ?? null;
        } catch (error) {
            this.lastError = error?.message ?? 'canvas';

            return null;
        }
    }
}

export default ServerFaceDetector;
