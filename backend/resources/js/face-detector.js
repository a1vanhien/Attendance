/**
 * Bộ nhận diện khuôn mặt chạy TRÊN TRÌNH DUYỆT (client-side).
 *
 * Mục tiêu: trước khi chụp ảnh, biết chính xác khuôn mặt đang ở đâu, có
 * đủ lớn không, có nằm đúng trong khung hướng dẫn không, và có bị che
 * (tay / vật cản) không — để ảnh chụp được sắc nét, đúng khung, không bị che.
 *
 * Có hai tầng:
 *
 *   1. `FaceDetector` native (Chrome/Edge/Android) — cho bounding box thật,
 *      chính xác. Được ưu tiên khi trình duyệt hỗ trợ.
 *
 *   2. Bộ dò DA (skin-tone) + hình học — dự phòng cho trình duyệt không
 *      hỗ trợ `FaceDetector` (Firefox, Safari cũ...). Ước lượng vùng da theo
 *      quy tắc YCbCr, gom thành cụm, rồi suy ra hộp bao của khuôn mặt.
 *
 * Tầng 2 không chính xác bằng detector thật nhưng đủ để:
 *   - chặn ảnh có tay che mặt (vùng da bị chia nhỏ / nhiều mảnh rời),
 *   - chặn ảnh mặt quá nhỏ hoặc quá lệch,
 *   - cắt ảnh sát vùng mặt.
 */

const SKIN_Y_MIN = 40;
const SKIN_Y_MAX = 240;
const SKIN_CB_MIN = 70;
const SKIN_CB_MAX = 135;
const SKIN_CR_MIN = 125;
const SKIN_CR_MAX = 180;

/**
 * Bộ dò da + hình học — dự phòng khi không có `FaceDetector` native.
 */
export class SkinFaceDetector {
    constructor() {
        this.width = 96;
        this.height = 128;

        this.canvas = document.createElement('canvas');
        this.canvas.width = this.width;
        this.canvas.height = this.height;

        this.context = this.canvas.getContext('2d', { willReadFrequently: true });
    }

    /**
     * Phát hiện khuôn mặt trong khung hình.
     *
     * @param {HTMLVideoElement} video
     * @returns {{x: number, y: number, width: number, height: number, confidence: number, fragmented: boolean}|null}
     *          Toạ độ theo pixel gốc của video.
     */
    detect(video) {
        if (! video || ! video.videoWidth || ! video.videoHeight) {
            return null;
        }

        this.context.drawImage(video, 0, 0, this.width, this.height);

        const data = this.context.getImageData(0, 0, this.width, this.height).data;

        // Nhãn từng pixel: 1 = da, 0 = không phải.
        const skin = new Uint8Array(this.width * this.height);

        for (let i = 0, p = 0; i < data.length; i += 4, p++) {
            const r = data[i];
            const g = data[i + 1];
            const b = data[i + 2];

            const y = 0.299 * r + 0.587 * g + 0.114 * b;
            const cb = 128 - 0.168736 * r - 0.331264 * g + 0.5 * b;
            const cr = 128 + 0.5 * r - 0.418688 * g - 0.081312 * b;

            if (
                y >= SKIN_Y_MIN && y <= SKIN_Y_MAX &&
                cb >= SKIN_CB_MIN && cb <= SKIN_CB_MAX &&
                cr >= SKIN_CR_MIN && cr <= SKIN_CR_MAX
            ) {
                skin[p] = 1;
            }
        }

        // Bỏ vùng rìa (viền khung hình thường có màu da tay, nền tường...).
        const marginX = Math.floor(this.width * 0.08);
        const marginY = Math.floor(this.height * 0.06);

        let skinCount = 0;
        let total = 0;

        for (let y = marginY; y < this.height - marginY; y++) {
            for (let x = marginX; x < this.width - marginX; x++) {
                total++;

                if (skin[y * this.width + x]) {
                    skinCount++;
                }
            }
        }

        if (total === 0 || skinCount / total < 0.035) {
            return null;
        }

        const components = this.components(skin);

        if (components.length === 0) {
            return null;        }

        // Chọn cụm da lớn nhất — thường là khuôn mặt.
        components.sort((a, b) => b.size - a.size);

        const largest = components[0];

        if (largest.size < 24) {
            return null;
        }

        // Cụm lớn thứ hai: nếu gần bằng cụm lớn nhất → có thể tay che mặt
        // (hai vùng da cùng lớn) hoặc nền da. Đánh dấu confidence thấp.
        let second = 0;

        if (components.length > 1) {
            second = components[1].size;
        }

        const fragmented = second > largest.size * 0.55;

        // Suy ra hộp bao khuôn mặt từ vùng da.
        //
        // Vùng da thường dính liền cổ & vai → hộp bao của CẢ CỤM rộng hơn
        // nhiều so với khuôn mặt. Nếu dùng luôn → ảnh cắt ra toàn khung hình,
        // không giải quyết được vấn đề "ảnh bị che".
        //
        // Cách suy ra đúng:
        //   - Mặt là phần RỘNG NHẤT của cụm da nằm ở nửa TRÊN.
        //   - Cổ thì hẹp và nằm dưới mặt; vai thì rộng nhưng nằm sát đáy.
        //   → Dò hàng nào trong 2/3 trên cụm có bề rộng lớn nhất → đó là mặt.
        const face = this.estimateFaceBox(largest, skin);

        if (face === null) {
            return null;
        }

        // KIỂM TRA MẮT THẬT: bên trong hộp bao khuôn mặt phải có vùng TỐI
        // (mắt, lông mày).
        //
        // Lý do: bức tường / nền màu da cũng tạo ra vùng "da" lớn. Nếu không
        // có kiểm tra này, hệ thống sẽ cắt ảnh vào tường và gửi ảnh vô
        // nghĩa. Mặt thật LUÔN có mắt tối bên trong vùng da.
        if (! this.hasDarkFeatures(face, data)) {
            return null;
        }

        const scaleX = video.videoWidth / this.width;
        const scaleY = video.videoHeight / this.height;

        return {
            x: face.x * scaleX,
            y: face.y * scaleY,
            width: face.width * scaleX,
            height: face.height * scaleY,
            confidence: fragmented ? 0.35 : 0.6,
            fragmented,
        };
    }

    /**
     * Ước lượng hộp bao KHUÔN MẶT từ cụm pixel da.
     *
     * @param  {object} blob  Cụm lớn nhất ({minX, maxX, minY, maxY}).
     * @param  {Uint8Array} skin  Mặt nạn pixel da.
     * @return {{x: number, y: number, width: number, height: number}|null}
     *         Toạ độ trong không gian ảnh phân tích (96×128).
     */
    estimateFaceBox(blob, skin) {
        // Chiều rộng từng hàng trong cụm.
        const rowWidth = new Int32Array(this.height);

        for (let y = blob.minY; y <= blob.maxY; y++) {
            let count = 0;

            for (let x = blob.minX; x <= blob.maxX; x++) {
                if (skin[y * this.width + x]) {
                    count++;
                }
            }

            rowWidth[y] = count;
        }

        // Chỉ xét 2/3 TRÊN cụm — vai nằm ở dưới cùng nên bị loại.
        const upperLimit = blob.minY + Math.floor((blob.maxY - blob.minY) * 0.68);

        let bestRow = -1;
        let bestWidth = 0;

        for (let y = blob.minY; y <= upperLimit; y++) {
            if (rowWidth[y] > bestWidth) {
                bestWidth = rowWidth[y];
                bestRow = y;
            }
        }

        if (bestRow < 0 || bestWidth < 12) {
            return null;
        }

        // Bề rộng lớn nhất = bề rộng khuôn mặt.
        const faceWidth = bestWidth;

        // Chiều cao khuôn mặt ≈ 1.3 × bề rộng (tỉ lệ khuôn mặt người).
        const faceHeight = faceWidth * 1.3;

        // Đỉnh đầu nằm TRÊN hàng rộng nhất một chút (vùng tóc không phải da).
        const top = Math.max(blob.minY, bestRow - faceHeight * 0.34);

        // Tâm ngang: dùng hàng rộng nhất để tính cân giữa chính xác hơn.
        let rowMinX = -1;
        let rowMaxX = -1;

        for (let x = blob.minX; x <= blob.maxX; x++) {
            if (skin[bestRow * this.width + x]) {
                if (rowMinX < 0) {
                    rowMinX = x;
                }

                rowMaxX = x;
            }
        }

        const centerX = rowMinX < 0 ? (blob.minX + blob.maxX) / 2 : (rowMinX + rowMaxX) / 2;

        return {
            x: centerX - faceWidth / 2,
            y: top,
            width: faceWidth,
            height: faceHeight,
        };
    }

    /**
     * Kiểm tra hộp bao có chứa ĐẶC ĐIỂM TỐI (mắt / lông mày) không.
     *
     * Mặt người luôn có mắt & lông mày (pixel rất tối) nằm trong vùng da.
     * Nền màu da (tường, gỗ) thì không có → dùng để loại bỏ false positive.
     *
     * @param  {object} face  Hộp bao (toạ độ ảnh phân tích 96×128).
     * @param  {Uint8ClampedArray} data  Dữ liệu pixel ảnh phân tích.
     * @return {boolean}
     */
    hasDarkFeatures(face, data) {
        // Vùng giữa khuôn mặt — nơi mắt nằm.
        const x0 = Math.max(0, Math.floor(face.x + face.width * 0.15));
        const x1 = Math.min(this.width - 1, Math.ceil(face.x + face.width * 0.85));
        const y0 = Math.max(0, Math.floor(face.y + face.height * 0.25));
        const y1 = Math.min(this.height - 1, Math.ceil(face.y + face.height * 0.60));

        if (x1 <= x0 || y1 <= y0) {
            return false;
        }

        let dark = 0;
        let count = 0;

        for (let y = y0; y <= y1; y++) {
            for (let x = x0; x <= x1; x++) {
                const i = (y * this.width + x) * 4;

                const r = data[i];
                const g = data[i + 1];
                const b = data[i + 2];

                const luma = 0.299 * r + 0.587 * g + 0.114 * b;

                count++;

                // Pixel TỐI — mắt, lông mày, mi, đồng tử.
                if (luma < 70) {
                    dark++;
                }
            }
        }

        if (count === 0) {
            return false;
        }

        // Cần một lượng nhỏ pixel tối → đủ để là mắt/lông mày.
        // Nếu không có gì tối → nhiều khả năng là nền, không phải mặt.
        return dark / count >= 0.035;
    }

    /**
     * Tìm các cụm pixel da liền kề (4 hướng).
     *
     * @returns {Array<{size: number, minX: number, maxX: number, minY: number, maxY: number}>}
     */
    components(skin) {
        const visited = new Uint8Array(this.width * this.height);
        const found = [];

        const stack = [];

        for (let start = 0; start < skin.length; start++) {
            if (! skin[start] || visited[start]) {
                continue;
            }

            visited[start] = 1;
            stack.length = 0;
            stack.push(start);

            let size = 0;
            let minX = this.width;
            let maxX = -1;
            let minY = this.height;
            let maxY = -1;

            while (stack.length > 0) {
                const p = stack.pop();

                const px = p % this.width;
                const py = Math.floor(p / this.width);

                size++;
                minX = Math.min(minX, px);
                maxX = Math.max(maxX, px);
                minY = Math.min(minY, py);
                maxY = Math.max(maxY, py);

                const neighbours = [
                    px > 0 ? p - 1 : -1,
                    px < this.width - 1 ? p + 1 : -1,
                    py > 0 ? p - this.width : -1,
                    py < this.height - 1 ? p + this.width : -1,
                ];

                for (const n of neighbours) {
                    if (n >= 0 && skin[n] && ! visited[n]) {
                        visited[n] = 1;
                        stack.push(n);
                    }
                }
            }

            found.push({ size, minX, maxX, minY, maxY });
        }

        return found;
    }
}

/**
 * Bộ dò khuôn mặt ưu tiên `FaceDetector` native, tự động chuyển sang bộ dò
 * da khi trình duyệt không hỗ trợ.
 */
export class FaceLocator {
    constructor() {
        this.native = null;
        this.nativeChecked = false;
        this.fallback = new SkinFaceDetector();
    }

    /**
     * Có hỗ trợ `FaceDetector` native không?
     *
     * @returns {Promise<boolean>}
     */
    async supportsNative() {
        if (this.nativeChecked) {
            return this.native !== null;
        }

        this.nativeChecked = true;

        if (typeof window === 'undefined' || ! ('FaceDetector' in window)) {
            return false;
        }

        try {
            this.native = new window.FaceDetector({
                fastMode: true,
                maxDetectedFaces: 1,
            });

            return true;
        } catch (error) {
            this.native = null;

            return false;
        }
    }

    /**
     * Phát hiện khuôn mặt trong khung hình video.
     *
     * @param {HTMLVideoElement} video
     * @returns {Promise<{x: number, y: number, width: number, height: number, confidence: number, source: string}|null>}
     */
    async detect(video) {
        if (! video || ! video.videoWidth || ! video.videoHeight) {
            return null;
        }

        if (await this.supportsNative()) {
            try {
                const faces = await this.native.detect(video);

                if (faces && faces.length > 0) {
                    const box = faces[0].boundingBox;

                    return {
                        x: box.x,
                        y: box.y,
                        width: box.width,
                        height: box.height,
                        confidence: 0.95,
                        source: 'native',
                    };
                }
            } catch (error) {
                // Lỗi native → chuyển sang bộ dò da vĩnh viễn.
                this.native = null;
            }
        }

        const result = this.fallback.detect(video);

        return result ? { ...result, source: 'skin' } : null;
    }
}

export default FaceLocator;
