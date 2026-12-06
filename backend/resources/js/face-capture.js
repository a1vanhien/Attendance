/**
 * Web Component `<face-capture>` — thử thách quay hướng (gesture challenge).
 *
 * Trách nhiệm:
 *  - Mở camera trước mặt (`facingMode: 'user'`).
 *  - Hướng dẫn người dùng quay đầu theo từng hướng server cấp (ngẩng lên /
 *    cúi xuống / quay trái / quay phải), chụp ảnh RIÊNG cho mỗi hướng.
 *  - Client chỉ làm phần NHẸ: hiện lớp phủ hướng dẫn + chụp ảnh. Mọi kiểm
 *    tra bảo mật (góc quay, chất lượng, tính nhất quán) do server lo — server
 *    tự đo từ mốc SCRFD, KHÔNG tin client báo cáo.
 *
 * Sự kiện:
 *  - `sap:gesture`    — { detail: { frames: [{direction, image, t}], directions } }
 *                      khi xong chuỗi quay hướng.
 *  - `sap:ready`     — { detail: { face } } khi khung hình đạt chất lượng.
 *  - `sap:quality`   — { detail: { ok, reason, sharpness, brightness } }
 *                      đánh giá chất lượng khung hình hiện tại.
 *  - `sap:error`     — { detail: { message } } khi lỗi camera.
 *
 * Thuộc tính:
 *  - `auto-start`        — 'false' để không tự bật camera.
 *  - `detect-endpoint`   — URL định vị khuôn mặt phía server (Laravel proxy).
 *
 * Thử thách quay hướng KHÔNG dùng thuộc tính HTML — tham số được truyền
 * qua method `startGestureChallenge(directions, durationMs)` vì chuỗi hướng
 * phải được server cấp RỘNG LÚC CHẠY (nonce dùng 1 lần), không thể ghi
 * sẵn vào HTML.
 *
 * NGƯỠNG CHẤT LƯỢNG: xem `CROPPED_MIN_SHARPNESS` /
 * `CROPPED_MIN_CONTRAST` bên dưới — giá trị đo được từ
 * `measureFace()` và hiển thị trực tiếp trên màn hình camera
 * kèm ngưỡng cần đạt.
 *
 * ┌───────────────────────────────────────────────────────────────┐
 * │ VÌ SAO CẦN NHẬN DIỆN KHUÔN MẶT Ở FRONTEND?                    │
 * └───────────────────────────────────────────────────────────────┘
 * Trước đây component chỉ đo độ nét / ánh sáng / tương phản trong vùng
 * cố định rồi chụp TOÀN BỘ khung hình. Hậu quả:
 *   - Ảnh gửi lên là cả khung camera → khuôn mặt chỉ chiếm một phần nhỏ,
 *     nền / tay / vật cản chiếm phần lớn → ảnh lưu lại trông "bị che".
 *   - Vùng đo chất lượng cố định có thể trùng vùng nền → tay che mặt vẫn
 *     cho điểm nét cao → chụp ảnh mờ, mặt bị che.
 *
 * Nay component đã có NHẬN DIỆN KHUÔN MẶT thật:
 *   1. `FaceDetector` native của trình duyệt (Chrome/Edge) nếu có.
 *   2. Nếu không → bộ dò da + hình học vùng oval để ước lượng vị trí mặt.
 *   3. Chỉ chụp khi mặt nằm ĐÚNG trong khung oval, đủ lớn, không bị che.
 *   4. Ảnh chụp được CẮT SÁT vùng mặt trước khi gửi đi.
 */
/**
 * Chu kỳ chụp ảnh trong lúc thực hiện một hướng (ms).
 *
 * Mỗi hướng kéo dài `durationMs` → thu được nhiều mẫu ảnh cho cùng một
 * hướng. Server chọn mẫu tốt nhất / tính trung vị theo hướng.
 */
const GESTURE_CAPTURE_INTERVAL_MS = 70;

/**
 * Số frame TỐI ĐA giữ lại cho MỘT hướng.
 *
 * Server (AI service) chỉ giải mã tối đa 24 frame cho cả bài thử thách
 * (`decode_frames(max_frames=24)`), còn Laravel validate
 * `direction_frames` tối đa 24 phần tử. Nếu client gửi vượt quá → 422.
 *
 * Vì vậy ta:
 *   - chụp liên tục trong suốt `durationMs` (để có nhiều lựa chọn),
 *   - nhưng chỉ GIỮ lại `GESTURE_MAX_FRAMES_PER_DIRECTION` frame đều đặn
 *     tính từ đầu hướng, để tổng luôn ≤ 24.
 */
const GESTURE_MAX_FRAMES_PER_DIRECTION = 8;

/**
 * Tổng số frame tối đa gửi đi (khớp giới hạn phía server).
 */
const GESTURE_MAX_FRAMES_TOTAL = 24;

/**
 * Khoảng nghỉ giữa hai hướng (ms) — để người dùng đưa đầu về vị trí
 * trung tính trước khi quay hướng tiếp theo.
 */
const GESTURE_STEP_GAP_MS = 220;

/**
 * Nhịp chờ đầu tiên cho mỗi hướng (ms) — người dùng cần thời gian để
 * đọc hướng dẫn và bắt đầu quay đầu.
 *
 * Giá trị nhỏ → phản hồi nhanh. Overlay hiện NGAY khi bước bắt đầu, nên
 * nhịp này chỉ còn là khoảng chờ tối thiểu cho người dùng kịp đọc mũi tên.
 */
const GESTURE_LEAD_IN_MS = 120;

/**
 * Thời lượng hiển thị trạng thái "Đã chụp xong" (đã kêu píp) trước khi
 * chuyển sang hướng tiếp theo (ms).
 */
const GESTURE_DONE_FEEDBACK_MS = 420;

/**
 * Tần số âm báo "píp" khi chụp xong một hướng (Hz).
 */
const GESTURE_BEEP_FREQUENCY = 880;

/**
 * Thời lượng tiếng píp (ms).
 */
const GESTURE_BEEP_DURATION_MS = 140;

/**
 * Bảng hướng dẫn hiển thị cho người dùng.
 *
 * `arrow` là ký hiệu mũi tên (dùng font hệ thống, không cần icon SVG).
 * `label` là câu lệnh tiếng Việt.
 */
const GESTURE_DIRECTIONS = {
    up: {
        arrow: '\u2B06',
        label: 'Hãy ngẩng lên',
        hint: 'Nghiêng cằm lên trên',
    },
    down: {
        arrow: '\u2B07',
        label: 'Hãy cúi xuống',
        hint: 'Nghiêng cằm xuống dưới',
    },
    left: {
        arrow: '\u2B05',
        label: 'Hãy quay sang trái',
        hint: 'Quay đầu sang bên trái',
    },
    right: {
        arrow: '\u27A1',
        label: 'Hãy quay sang phải',
        hint: 'Quay đầu sang bên phải',
    },
    /**
     * Hướng "giữa" — nhìn THẲNG vào camera (không quay, không cúi).
     *
     * Dùng cho ảnh CHÍNH DIỆN: đây là ảnh đối xứng, đủ 2 mắt, mũi chính
     * giữa → làm ảnh đại diện tự nhiên, và làm mẫu chuẩn để so khớp khi
     * người dùng không nhìn thẳng camera.
     *
     * Chỉ có trong luồng ĐĂNG KÝ — điểm danh chỉ cần 3 hướng quay cho nhanh.
     */
    center: {
        arrow: '\u25CF',
        label: 'Hãy nhìn thẳng vào camera',
        hint: 'Giữ mặt thẳng, không nghiêng',
    },
};

/**
 * Ngưỡng chất lượng ảnh (đơn vị: 0..1) — dùng để đánh giá ảnh ĐÃ CẮT.
 *
 * Ảnh sau khi cắt sát mặt luôn sắc nét hơn ảnh toàn khung hình, nên có
 * thể đặt ngưỡng khắt khe hơn mà vẫn chấp nhận được người dùng thật.
 *
 * ĐO THỰC TẾ (mô phỏng `measureFace()` trên ảnh camera 720p, 30 ảnh fixture):
 *
 * | biến thể  | min     | mean    | max     |
 * |-----------|---------|---------|---------|
 * | rõ       | 0.0098  | 0.0170  | 0.0541  |
 * | mờ       | 0.0217  | 0.0279  | 0.0356  |
 * | nhiễu    | 0.0224  | 0.0284  | 0.0361  |
 * | tối      | 0.0098  | 0.0123  | 0.0156  |
 *
 * Ngưỡng cũ là 0.055 — **cao hơn giá trị lớn nhất của cả ảnh rõ** → không
 * ảnh nào vượt qua được, kể cả ảnh rõ nét. Người dùng thấy mặt rõ ràng
 * nhưng hệ thống báo "chưa đủ nét".
 *
 * Ngưỡng mới 0.012: thấp hơn giá trị của ảnh rõ tối nhất (0.0098 -> cho
 * thêm chút dự phòng) nhưng vẫn chặn được ảnh quá nhẹm. Lưu ý metric này
 * đo trên ảnh đã thu nhỏ nên **độ nhạy với blur thấp** — đây chỉ là bộ lọc
 * phía client để tránh chụp ảnh rõ ràng, còn chất lượng thật do AI service
 * chấm (`blur_threshold` = 5.0 trên ảnh 640px, đơn vị khác).
 */
const CROPPED_MIN_SHARPNESS = 0.012;
const CROPPED_MIN_CONTRAST = 0.020;

/**
 * Hệ số nới ngưỡng chất lượng khi mặt NHỎ (người dùng ngồi xa camera).
 *
 * - `CROPPED_MIN_SHARPNESS_FAR_SCALE`: nhân ngưỡng độ nét khi mặt nhỏ.
 *   0.55 → cho phép mặt xa với độ nét bằng ~55% ngưỡng chuẩn.
 * - `CROPPED_MIN_CONTRAST_FAR_SCALE`: nhân ngưỡng tương phản tương tự.
 */
const CROPPED_MIN_SHARPNESS_FAR_SCALE = 0.55;
const CROPPED_MIN_CONTRAST_FAR_SCALE = 0.7;

/**
 * Ngưỡng hiển thị trên lớp phủ thông số — giúp người dùng thấy rõ mức cần
 * đạt thay vì chỉ thấy một con số trần.
 *
 * (`brightness` là khoảng hợp lệ, không có ngưỡng dưới → không hiển thị.)
 */
const METRIC_THRESHOLDS = {
    sharpness: CROPPED_MIN_SHARPNESS,
    contrast: CROPPED_MIN_CONTRAST,
};

/**
 * Tỉ lệ diện tích mặt so với khung hình.
 *
 * - `minFaceRatio`: mặt quá nhỏ → ảnh cắt ra sẽ nhòe, không đủ thông tin.
 * - `maxFaceRatio`: mặt quá sát camera → chỉ thấy một phần, không cảnh giác.
 *
 * Ngưỡng dưới đã nới (0.10 → 0.045) để người dùng NGỒI XA camera vẫn
 * nhận diện được — đây là kịch bản phổ biến (điểm danh từ bàn học, laptop
 * đặt xa màn hình). Ảnh vẫn được cắt sát mặt và resize về 320px nên ArcFace
 * vẫn đủ thông tin.
 */
const MIN_FACE_RATIO = 0.045;
const MAX_FACE_RATIO = 0.62;

/**
 * Mức cho phép lệch so với tâm khung oval (0..1, 1 = lệch nửa chiều rộng).
 */
const MAX_CENTER_OFFSET = 0.22;

/**
 * ===== PHÁT HIỆN HƯỚNG NGAY TRÊN CLIENT =====
 *
 * Mục tiêu: chụp ảnh **ngay khi** người dùng đã quay đúng hướng, thay vì
 * chờ hết một khoảng thời gian cố định rồi chụp bừa.
 *
 * Server (`/detect`) trả về số đo đã chuẩn hoá từ 5 mốc SCRFD:
 *   - `yaw_ratio`   = d(mắt trái, mũi) / d(mắt phải, mũi)
 *                    > 1 → mũi dịch sang phải ảnh → người dùng quay TRÁI.
 *   - `pitch_ratio` = (d(nũi,miệng) − d(nũi,mắt)) / (d(nũi,miệng) + d(nũi,mắt))
 *                    > 0 → ngẩng lên, < 0 → cúi xuống.
 *
 * ==================== VÌ SAO PHẢI CÓ "TƯ THẾ TRUNG TÍNH" ====================
 *
 * Ngưỡng TUYỆT ĐỐI (so với 1.0 / 0.0) là cách sai, vì:
 *   - mỗi người có một tư thế "bình thường" khác nhau (một số hơi cúi,
 *     một số hơi ngẩng, một số hơi nghiêng trái),
 *   - khi đó mặt đang bình thường cũng vượt ngưỡng → hệ thống báo "đã quay
 *     đúng" TRƯỚC KHI người dùng kịp cử động (đúng triệu chứng bạn gặp).
 *
 * Giải pháp: đo tư thế TRUNG TÍNH của chính người dùng ngay trước mỗi
 * hướng, rồi so ĐỘ THAY ĐỔI so với tư thế đó. Như vậy ngưỡng luôn có
 * nghĩa "đã cử động đủ rõ so với tư thế thường của bạn", không phụ thuộc
 * từng người.
 *
 * Ngưỡng ở đây CỐ Ý LỎNG HƠN ngưỡng của server: client chỉ cần phát hiện
 * "đã cử động đủ rõ" để chụp kịp; server vẫn là bên quyết định đạt/không
 * đạt.
 */
const GESTURE_YAW_THRESHOLD = 0.055;
const GESTURE_PITCH_THRESHOLD = 0.035;

/**
 * Ngưỡng ĐỐI XỨNG cho hướng "center" (nhìn thẳng).
 *
 * Lỏng hơn ngưỡng quay hướng vì "center" không phải hành động khó — chỉ là
 * giữ nguyên tư thế. Nhưng vẫn đủ chặt để ảnh chính diện (dùng làm ảnh đại
 * diện) không bị méo.
 */
const GESTURE_CENTER_YAW_TOLERANCE = 0.15;
const GESTURE_CENTER_PITCH_TOLERANCE = 0.18;

/**
 * Số frame liên tiếp phải khớp hướng trước khi coi là "đã đạt" — chống
 * nhiễu 1 frame (lúc người dùng đang chuyển động qua mốc).
 */
const GESTURE_CONFIRM_FRAMES = 2;

/**
 * Nhịp gọi `/detect` để đo góc quay (ms).
 *
 * Vòng lặp đo hướng chạy SONG SONG với vòng lặp chụp ảnh, nên nhịp này
 * quyết định độ trễ phản hồi: mỗi lần gọi mất ~100ms (mạng + SCRFD), nên
 * 80ms là giá trị hợp lý (server chịu được ~12 req/s cho 1 client).
 */
const GESTURE_PROBE_INTERVAL_MS = 80;

/**
 * Khoảng thời gian TỐI ĐA chờ mỗi hướng (ms). Quá hạn thì chụp luôn frame
 * hiện tại để không treo vô tận (server sẽ đánh giá lại và cho phép thử lại).
 *
 * 6 giây là đủ dài để người dùng thực hiện, nhưng không quá lâu khiến họ
 * tưởng hệ thống bị treo.
 */
const GESTURE_MAX_WAIT_MS = 6000;

/**
 * Nhịp lấy mẫu tư thế trung tính (ms) — giữa các lần đo liên tiếp.
 */
const GESTURE_NEUTRAL_SAMPLE_MS = 90;

import { FaceLocator } from './face-detector';
import { ServerFaceDetector } from './server-face-detector';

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
                /* Khung nhận diện khuôn mặt — vẽ đúng vị trí mặt thật. */
                .face-box {
                    position: absolute;
                    display: none;
                    border: 2px solid rgba(56, 189, 248, .95);
                    border-radius: 45% / 55%;
                    box-shadow: 0 0 0 1.5px rgba(15, 23, 42, .5);
                    pointer-events: none;
                    transition: all .12s linear;
                }
                .face-box.is-on { display: block; }
                .face-box.is-good { border-color: rgba(34, 197, 94, .95); }
                .face-box.is-warn { border-color: rgba(251, 191, 36, .95); }
                .face-box.is-bad  { border-color: rgba(248, 113, 113, .95); }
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
                /* Nhóm icon trạng thái nằm ở GÓC TRÊN PHẢI khung camera. */
                .slot-icons {
                    top: .5rem;
                    right: .5rem;
                    left: auto;
                    transform: none;
                }
                .slot-bottom-center {
                    bottom: .75rem;
                    left: 50%;
                    transform: translateX(-50%);
                }
                /* Khe cắm khu vực dưới cùng (nút điều khiển camera). */
                .slot-bottom-right {
                    bottom: .75rem;
                    right: .75rem;
                }
                /* Khe cắm thẻ trạng thái (duyệt / đã đăng ký). */
                .slot-bottom-left {
                    bottom: .75rem;
                    left: .75rem;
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
                    width: 1.75rem;
                    height: 1.75rem;
                    flex: 0 0 auto;
                    border: 0;
                    border-radius: 50%;
                    background: rgba(15, 23, 42, .78);
                    color: #e2e8f0;
                    font-size: .8rem;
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
                    width: .75rem;
                    height: .75rem;
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    border-radius: 50%;
                    background: #0f172a;
                    color: #fff;
                    font-size: .45rem;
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
                    left: 50%;
                    bottom: .75rem;
                    transform: translateX(-50%);
                    z-index: 4;
                    display: none;
                    align-items: center;
                    gap: .4rem;
                    max-width: calc(100% - 8rem);
                    padding: .32rem .7rem;
                    border-radius: 999px;
                    background: rgba(15, 23, 42, .84);
                    color: #e2e8f0;
                    font-size: .72rem;
                    font-family: system-ui, sans-serif;
                    line-height: 1.2;
                    text-align: center;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                    backdrop-filter: blur(6px);
                    box-shadow: 0 4px 14px rgba(15, 23, 42, .4);
                }                .notice.is-on { display: flex; }
                .notice[data-tone="success"] {
                    background: rgba(21, 128, 61, .9);
                    color: #dcfce7;
                }
                .notice[data-tone="warning"] {
                    background: rgba(161, 98, 7, .9);
                    color: #fef3c7;
                }
                .notice[data-tone="danger"] {
                    background: rgba(185, 28, 28, .9);
                    color: #fee2e2;
                }
                .notice-icon {
                    flex: 0 0 auto;
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    width: 1rem;
                    height: 1rem;
                }
                .notice-spinner {
                    flex: 0 0 auto;
                    width: .85rem;
                    height: .85rem;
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

                /* ================= LỚP PHỦ HƯỚNG QUAY =================
                   Hiển thị hướng người dùng cần quay đầu (mũi tên + lệnh
                   tiếng Việt + tiến độ bước). Overlay nằm TRONG shadow DOM
                   của camera, đè lên video nhưng KHÔNG chặn tương tác
                   (pointer-events: none).

                   THIẾT KẾ — "huy hiệu" bo tròn nổi bật ở đỉnh khung hình:
                     - KHÔNG phủ toàn màn (overlay cũ dùng inset:0 + nền tối
                       gradient → đè lên .telemetry và .face-box gây CHỒNG
                       CHÉO giữa các lớp),
                     - nền đục đặt trong một thẻ bo tròn → chữ dễ đọc,
                     - mũi tên to + nhãn đậm + tiến độ dạng pill.

                   Đây chỉ là LỚP HƯỚNG DẪN — mọi quyết định đạt/không đạt
                   do server tự đo từ mốc SCRFD. */
                .direction-overlay {
                    position: absolute;
                    left: 50%;
                    top: .6rem;
                    transform: translateX(-50%);
                    display: none;
                    align-items: center;
                    gap: .55rem;
                    max-width: calc(100% - 1.6rem);
                    padding: .4rem .75rem .4rem .55rem;
                    pointer-events: none;
                    z-index: 6;
                    border-radius: 999px;
                    background: rgba(15, 23, 42, .88);
                    border: 1px solid rgba(148, 163, 184, .35);
                    box-shadow: 0 8px 26px rgba(0, 0, 0, .45);
                    backdrop-filter: blur(6px);
                    -webkit-backdrop-filter: blur(6px);
                }
                .direction-overlay.is-on {
                    display: flex;
                    animation: sap-overlay-in .18s ease-out;
                }
                @keyframes sap-overlay-in {
                    from { opacity: 0; transform: translateX(-50%) translateY(-8px); }
                    to   { opacity: 1; transform: translateX(-50%) translateY(0); }
                }
                /* Khi đang quay hướng → ẩn dải thông số phía trên để hai lớp
                   KHÔNG chồng lên nhau. */
                .wrap.is-gesturing .telemetry { display: none; }
                .direction-overlay__arrow {
                    font-size: 1.85rem;
                    line-height: 1;
                    color: #f8fafc;
                    text-shadow: 0 3px 12px rgba(0, 0, 0, .7);
                    animation: sap-nudge .9s ease-in-out infinite;
                    flex: 0 0 auto;
                }
                .direction-overlay__text {
                    display: flex;
                    flex-direction: column;
                    gap: 0;
                    min-width: 0;
                }
                .direction-overlay__label {
                    font-size: 1rem;
                    font-weight: 800;
                    letter-spacing: .01em;
                    color: #f8fafc;
                    text-shadow: 0 2px 10px rgba(0, 0, 0, .7);
                    text-align: left;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                }
                .direction-overlay__hint {
                    font-size: .7rem;
                    color: rgba(203, 213, 225, .92);
                    text-shadow: 0 2px 8px rgba(0, 0, 0, .7);
                    text-align: left;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                }
                .direction-overlay__progress {
                    flex: 0 0 auto;
                    padding: .16rem .5rem;
                    border-radius: 999px;
                    background: rgba(56, 189, 248, .22);
                    border: 1px solid rgba(56, 189, 248, .45);
                    color: #bae6fd;
                    font-size: .7rem;
                    font-weight: 800;
                    letter-spacing: .03em;
                    white-space: nowrap;
                    font-variant-numeric: tabular-nums;
                }
                @keyframes sap-nudge {
                    0%, 100% { transform: translateY(0); }
                    50% { transform: translateY(-5px); }
                }

                /* Nháy xanh khi ĐÃ chụp xong một hướng */
                .direction-overlay.is-done {
                    background: rgba(20, 83, 45, .92);
                    border-color: rgba(74, 222, 128, .55);
                    box-shadow: 0 8px 26px rgba(0, 0, 0, .45), 0 0 0 3px rgba(34, 197, 94, .18);
                }
                .direction-overlay.is-done .direction-overlay__arrow {
                    animation: none;
                    color: #bbf7d0;
                    text-shadow: 0 3px 12px rgba(0, 0, 0, .6);
                }
                .direction-overlay.is-done .direction-overlay__progress {
                    background: rgba(74, 222, 128, .25);
                    border-color: rgba(74, 222, 128, .5);
                    color: #bbf7d0;
                }

                /* Thanh tiến độ đếm ngược — cho người dùng biết còn bao lâu
                   nữa thì hết thời gian chờ của hướng này. */
                .direction-overlay__bar {
                    position: absolute;
                    left: .75rem;
                    right: .75rem;
                    bottom: 3px;
                    height: 3px;
                    border-radius: 999px;
                    background: rgba(148, 163, 184, .28);
                    overflow: hidden;
                }
                .direction-overlay__bar-fill {
                    display: block;
                    height: 100%;
                    width: 100%;
                    border-radius: 999px;
                    background: linear-gradient(90deg, #38bdf8, #818cf8);
                    transform-origin: left center;
                }
                .direction-overlay.is-done .direction-overlay__bar-fill {
                    background: #4ade80;
                }
                /* Khi người dùng đã quay đúng hướng → viền sáng để báo hiệu
                   "đang chờ xác nhận". */
                .direction-overlay.is-matching {
                    border-color: rgba(56, 189, 248, .7);
                    box-shadow: 0 8px 26px rgba(0, 0, 0, .45), 0 0 0 3px rgba(56, 189, 248, .2);
                }
                .direction-overlay.is-matching .direction-overlay__arrow {
                    color: #7dd3fc;
                }

                /* ================= LỚP PHỦ THÔNG SỐ =================
                   Mọi thông số (độ nét, ánh sáng, tương phản, tiến trình,
                   trạng thái) nằm NGAY TRÊN màn hình camera để giao diện
                   gọn nhất — không cần khối thông tin riêng bên dưới. */
                .telemetry {
                    position: absolute;
                    left: .5rem;
                    right: .5rem;
                    top: .5rem;
                    z-index: 3;
                    display: flex;
                    flex-direction: column;
                    gap: .35rem;
                    pointer-events: none;
                    font-family: system-ui, sans-serif;
                }
                .telemetry-metrics {
                    display: flex;
                    flex-wrap: wrap;
                    gap: .3rem;
                    justify-content: center;
                }
                .metric {
                    display: inline-flex;
                    align-items: baseline;
                    gap: .25rem;
                    padding: .18rem .45rem;
                    border-radius: .45rem;
                    background: rgba(15, 23, 42, .74);
                    color: #cbd5e1;
                    font-size: .68rem;
                    line-height: 1.2;
                    backdrop-filter: blur(3px);
                }
                .metric b {
                    color: #f1f5f9;
                    font-weight: 600;
                    font-variant-numeric: tabular-nums;
                }
                .metric.is-good b { color: #4ade80; }
                .metric.is-warn b { color: #fbbf24; }
                .metric.is-bad  b { color: #f87171; }
                .metric-label {
                    opacity: .72;
                    text-transform: uppercase;
                    letter-spacing: .03em;
                    font-size: .6rem;
                }

                /* Thanh tiến trình dạng VÒNG TRÒN (SVG) */
                .ring {
                    position: absolute;
                    inset: 0;
                    display: none;
                    align-items: center;
                    justify-content: center;
                    pointer-events: none;
                    z-index: 5;
                    background: rgba(15, 23, 42, .55);
                    backdrop-filter: blur(2px);
                }
                .ring.is-on { display: flex; }
                .ring-box {
                    position: relative;
                    width: 132px;
                    height: 132px;
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                    justify-content: center;
                    gap: .15rem;
                    text-align: center;
                    color: #e2e8f0;
                }
                .ring-box svg {
                    position: absolute;
                    inset: 0;
                    width: 100%;
                    height: 100%;
                    transform: rotate(-90deg);
                }
                .ring-track {
                    fill: none;
                    stroke: rgba(148, 163, 184, .28);
                    stroke-width: 7;
                }
                .ring-bar {
                    fill: none;
                    stroke: #38bdf8;
                    stroke-width: 7;
                    stroke-linecap: round;
                    transition: stroke-dashoffset .45s ease;
                }
                .ring-label {
                    font-size: 1.35rem;
                    font-weight: 700;
                    font-variant-numeric: tabular-nums;
                    line-height: 1;
                }
                .ring-title {
                    font-size: .74rem;
                    opacity: .85;
                    line-height: 1.25;
                    padding: 0 .6rem;
                }
                .ring-hint {
                    font-size: .66rem;
                    opacity: .6;
                    line-height: 1.25;
                    padding: 0 .75rem;
                }
            </style>
            <div class="wrap">
                <video playsinline muted></video>
                <div class="overlay"></div>
                <div class="face-box" part="face-box"></div>
                <div class="slot slot-top-right" part="slot-top-right" hidden></div>
                <div class="slot slot-icons" part="slot-icons" hidden></div>
                <div class="slot slot-bottom-center" part="slot-bottom-center" hidden></div>
                <div class="slot slot-bottom-right" part="slot-bottom-right" hidden></div>
                <div class="slot slot-bottom-left" part="slot-bottom-left" hidden></div>
                <div class="message" part="message">Đang khởi động camera...</div>
                <div class="notice" part="notice" data-tone="info">
                    <span class="notice-icon" data-notice-icon="spinner">
                        <span class="notice-spinner"></span>
                    </span>
                    <span data-notice-text></span>
                </div>
                <div class="spinner" part="spinner"></div>

                {{-- Lớp phủ thông số: độ nét / ánh sáng / tiến trình --}}
                <div class="telemetry" part="telemetry">
                    <div class="telemetry-metrics">
                        <span class="metric" data-metric="sharpness">
                            <span class="metric-label">Nét</span><b data-value>—</b>
                        </span>
                        <span class="metric" data-metric="brightness">
                            <span class="metric-label">Sáng</span><b data-value>—</b>
                        </span>
                    </div>
                </div>

                {{-- Lớp phủ hướng dẫn quay đầu --}}
                <div class="direction-overlay" part="direction-overlay">
                    <span class="direction-overlay__arrow" data-direction-arrow>&#x2B06;</span>
                    <span class="direction-overlay__text">
                        <span class="direction-overlay__label" data-direction-label></span>
                        <span class="direction-overlay__hint" data-direction-hint></span>
                    </span>
                    <span class="direction-overlay__progress" data-direction-progress></span>
                    <span class="direction-overlay__bar" aria-hidden="true">
                        <span class="direction-overlay__bar-fill" data-direction-bar></span>
                    </span>
                </div>

                {{-- Vòng tròn loading khi chờ huấn luyện khuôn mặt --}}
                <div class="ring" part="ring">
                    <div class="ring-box">
                        <svg viewBox="0 0 132 132" aria-hidden="true">
                            <circle class="ring-track" cx="66" cy="66" r="58"></circle>
                            <circle class="ring-bar" data-ring-bar cx="66" cy="66" r="58"
                                    stroke-dasharray="364.4" stroke-dashoffset="364.4"></circle>
                        </svg>
                        <span class="ring-label" data-ring-label>0%</span>
                        <span class="ring-title" data-ring-title>Đang huấn luyện khuôn mặt</span>
                        <span class="ring-hint" data-ring-hint></span>
                    </div>
                </div>
            </div>
        `;

        this.video = this.shadowRoot.querySelector('video');
        this.wrap = this.shadowRoot.querySelector('.wrap');
        this.message = this.shadowRoot.querySelector('.message');
        this.overlay = this.shadowRoot.querySelector('.overlay');
        this.faceBox = this.shadowRoot.querySelector('.face-box');
        this.spinner = this.shadowRoot.querySelector('.spinner');
        this.notice = this.shadowRoot.querySelector('.notice');
        this.noticeText = this.shadowRoot.querySelector('[data-notice-text]');
        this.noticeIcon = this.shadowRoot.querySelector('[data-notice-icon]');
        this.telemetry = this.shadowRoot.querySelector('.telemetry');
        this.ring = this.shadowRoot.querySelector('.ring');
        this.ringBar = this.shadowRoot.querySelector('[data-ring-bar]');
        this.ringLabel = this.shadowRoot.querySelector('[data-ring-label]');
        this.ringTitle = this.shadowRoot.querySelector('[data-ring-title]');
        this.ringHint = this.shadowRoot.querySelector('[data-ring-hint]');
        this.directionOverlay = this.shadowRoot.querySelector('.direction-overlay');
        this.directionArrow = this.shadowRoot.querySelector('[data-direction-arrow]');
        this.directionLabel = this.shadowRoot.querySelector('[data-direction-label]');
        this.directionHint = this.shadowRoot.querySelector('[data-direction-hint]');
        this.directionProgress = this.shadowRoot.querySelector('[data-direction-progress]');
        this.directionBar = this.shadowRoot.querySelector('[data-direction-bar]');
        this.ringCircumference = 2 * Math.PI * 58;
        this.ringProgress = 0;

        this.canvas = document.createElement('canvas');
        this.canvasContext = this.canvas.getContext('2d', { willReadFrequently: true });

        this.analysisCanvas = document.createElement('canvas');

        // Canvas phân tích đo độ nét / ánh sáng / tương phản.
        //
        // Kích thước 320×240 (thay vì 160×120) vì khi người dùng NGỒI XA
        // camera, vùng mặt trong ảnh thu nhỏ chỉ còn vài chục pixel → đo
        // độ nét trên ảnh đó cho ra giá trị quá thấp, dễ bị nhầm là mờ.
        // Phân giải cao hơn giúp đo chính xác vùng mặt nhỏ.
        this.analysisCanvas.width = 320;
        this.analysisCanvas.height = 240;
        this.analysisContext = this.analysisCanvas.getContext('2d', { willReadFrequently: true });

        this.stream = null;
        this.running = false;
        /**
         * Chuỗi hướng do server cấp — thứ tự người dùng phải quay đầu.
         * Rỗng = bỏ qua bước này.
         */
        this.gestureDirections = [];
        this.gestureDurationMs = 4000;
        this.gestureRunning = false;
        this.gestureReady = false;
        this.gestureFrames = [];
        /**
         * Tư thế TRUNG TÍNH của người dùng (số đo khi nhìn thẳng) — mốc so
         * sánh cho ngưỡng góc quay. Gửi kèm lên server để hai bên cùng dùng
         * một mốc.
         */
        this.gestureNeutralPose = null;
        this.timerHandle = null;
        this.frameHandle = null;

        // Context âm thanh dùng để kêu "píp" khi chụp xong một hướng.
        this.audioContext = null;

        // Bộ nhận diện khuôn mặt phía trình duyệt — dùng để biết vị trí mặt
        // trước khi chụp, để ảnh không bị lệch / bị che / bị nhòe.
        this.locator = new FaceLocator();

        // Bộ nhận diện khuôn mặt phía SERVER (AI service, detector SCRFD) —
        // chính xác hơn nhiều so với bộ dò da khi nền có tông màu da.
        // Được bật qua thuộc tính `detect-endpoint`.
        this.serverLocator = null;
        this.lastFace = null;
        this.detecting = false;
    }

    static get observedAttributes() {
        return ['auto-start', 'detect-endpoint'];
    }

    connectedCallback() {
        // Endpoint định vị khuôn mặt phía server (Laravel proxy → AI service).
        const detectEndpoint = this.getAttribute('detect-endpoint');

        this.serverLocator = detectEndpoint ? new ServerFaceDetector(detectEndpoint) : null;

        if (this.getAttribute('auto-start') !== 'false') {
            this.start();
        }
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
     * Vòng lặp tự động: chỉ theo dõi CHẤT LƯỢNG & báo khi khung hình đạt.
     *
     * Không tự chụp ảnh — việc chụp xảy ra trong lúc thực hiện chuỗi quay
     * hướng (xem `runGestureSequence`). Ở đây chỉ cần biết khi nào mặt đã
     * rõ & đủ sáng để bắt đầu thử thách.
     */
    startAutoLoop() {
        if (this.timerHandle) {
            clearTimeout(this.timerHandle);
        }

        const tick = () => {
            if (! this.running) {
                return;
            }

            if (! this.gestureReady && ! this.gestureRunning) {
                this.checkReady();
            }

            this.timerHandle = setTimeout(tick, 400);
        };

        tick();
    }

    /**
     * Kiểm tra khung hình hiện tại đã đạt chất lượng chưa.
     *
     * Khi đạt → phát `sap:ready` để lớp Blade bắt đầu thử thách quay hướng.
     */
    async checkReady() {
        if (this.detecting) {
            return;
        }

        this.detecting = true;

        try {
            const quality = await this.analyze();

            this.dispatch('sap:quality', quality);

            this.setMetric('sharpness', quality.sharpness, this.toneFor('sharpness', quality));
            this.setMetric('brightness', quality.brightness, this.toneFor('brightness', quality));

            if (! quality.ok) {
                this.overlay.classList.remove('is-ready');
                this.updateFaceBox(quality.face, this.faceBoxTone(quality));
                this.setNotice(quality.guide || 'Đang chờ khuôn mặt…', 'warning', 'warn');

                return;
            }

            this.overlay.classList.add('is-ready');
            this.updateFaceBox(quality.face, 'good');

            if (! this.gestureReady) {
                this.gestureReady = true;
                this.setNotice('Sẵn sàng — giữ yên khuôn mặt', 'success', 'check');
                this.dispatch('sap:ready', { face: quality.face });
            }
        } finally {
            this.detecting = false;
        }
    }

    /**
     * Đánh giá chất lượng khung hình hiện tại (client-side heuristic).
     *
     * Quy trình:
     *   1. Dò khuôn mặt (native `FaceDetector` → dự phòng bộ dò da).
     *   2. Kiểm tra vị trí & kích thước mặt so với khung oval hướng dẫn:
     *      mặt phải nằm gọn trong khung, đủ lớn, không bị che.
     *   3. Đo độ nét / ánh sáng / tương phản **trên vùng mặt** (thay vì vùng
     *      cố định) — nếu đo vùng cố định thì tay che mặt vẫn cho điểm nét
     *      cao và hệ thống chụp ảnh mờ.
     *
     * Đây chỉ là bước lọc phía client — chất lượng thật vẫn do AI service chấm.
     *
     * @return {Promise<{ok: boolean, reason: string, guide: string, sharpness: number, brightness: number, contrast: number, face: object|null}>}
     */
    async analyze() {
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
                face: null,
            };
        }

        // ---- BƯỚC 1: dò khuôn mặt -------------------------------------
        //
        // Ưu tiên detector phía SERVER (SCRFD) vì chính xác hơn nhiều bộ dò da
        // khi nền có tông màu da. Nếu server không dùng được → dự phòng sang
        // `FaceLocator` (native `FaceDetector` của trình duyệt, sau đó bộ dò da).
        let face = null;

        if (this.serverLocator) {
            face = await this.serverLocator.detect(this.video);
        }

        if (face === null) {
            face = await this.locator.detect(this.video);
        }

        this.lastFace = face;

        if (face === null) {
            return {
                ok: false,
                reason: 'NO_FACE',
                guide: 'Chưa thấy khuôn mặt — hãy đưa mặt vào khung hình.',
                sharpness: 0,
                brightness: 0,
                contrast: 0,
                face: null,
            };
        }

        // ---- BƯỚC 2: mặt có bị che không --------------------------------
        if (face.fragmented) {
            return {
                ...this.measureFace(face),
                ok: false,
                reason: 'OCCLUDED',
                guide: 'Khuôn mặt đang bị che — hãy đưa tay/vật cản ra khỏi mặt.',
                face,
            };
        }

        // ---- BƯỚC 3: mặt có nằm đúng & đủ lớn không ----------------------
        const framing = this.checkFraming(face);

        if (! framing.ok) {
            return {
                ...this.measureFace(face),
                ok: false,
                reason: framing.reason,
                guide: framing.guide,
                face,
            };
        }

        // ---- BƯỚC 4: chất lượng ảnh VÙNG MẶT ----------------------------
        const metrics = this.measureFace(face);

        // Ngưỡng độ nét THÍCH ỨNG theo kích thước mặt.
        //
        // Khi mặt nhỏ (ngồi xa camera), vùng mặt chiếm ít pixel hơn → độ nét
        // đo được thấp hơn về mặt định lý, dù ảnh thực tế vẫn nét. Nếu giữ
        // một ngưỡng cứng, người dùng bị buộc phải dí mặt vào camera.
        // Vì vậy: mặt càng nhỏ → ngưỡng càng thấp (nhưng vẫn có sàn).
        const sharpnessThreshold = this.sharpnessThresholdFor(face);

        if (metrics.sharpness < sharpnessThreshold) {
            return {
                ...metrics,
                ok: false,
                reason: 'BLURRY',
                guide: 'Ảnh chưa đủ nét — hãy giữ máy ổn định và tránh nghiêng.',
                face,
            };
        }

        if (metrics.brightness < 0.16) {
            return {
                ...metrics,
                ok: false,
                reason: 'TOO_DARK',
                guide: 'Ánh sáng quá tối — hãy bật đèn hoặc chuyển chỗ sáng hơn.',
                face,
            };
        }

        if (metrics.brightness > 0.88) {
            return {
                ...metrics,
                ok: false,
                reason: 'TOO_BRIGHT',
                guide: 'Ánh sáng quá chói — hãy lùi ra xa chỗ đèn.',
                face,
            };
        }

        // Tương phản cũng nới theo kích thước mặt — mặt xa thì vùng đo
        // nhỏ hơn, biên độ tương phản bị trung bình bớt.
        const contrastThreshold = this.contrastThresholdFor(face);

        if (metrics.contrast < contrastThreshold) {
            return {
                ...metrics,
                ok: false,
                reason: 'LOW_CONTRAST',
                guide: 'Khuôn mặt chưa rõ nét — hãy đưa mặt gần camera hơn.',
                face,
            };
        }

        return {
            ...metrics,
            ok: true,
            reason: 'OK',
            guide: 'Chất lượng tốt.',
            face,
        };
    }

    /**
     * Ngưỡng độ nét tối thiểu, thích ứng theo kích thước khuôn mặt.
     *
     * - Mặt lớn (dí gần camera, ≥ 8% khung hình) → ngưỡng đầy đủ
     *   `CROPPED_MIN_SHARPNESS`.
     * - Mặt nhỏ (ngồi xa) → ngưỡng giảm dần xuống
     *   `CROPPED_MIN_SHARPNESS * CROPPED_MIN_SHARPNESS_FAR_SCALE`.
     *
     * @param {object} face  Hộp bao khuôn mặt (pixel video).
     * @return {number}
     */
    sharpnessThresholdFor(face) {
        const vw = this.video.videoWidth || 1;
        const vh = this.video.videoHeight || 1;

        if (! face || ! face.width || ! face.height) {
            return CROPPED_MIN_SHARPNESS;
        }

        const faceRatio = (face.width * face.height) / (vw * vh);

        // Mặt chiếm ≥ 8% khung hình → dùng ngưỡng đầy đủ.
        if (faceRatio >= 0.08) {
            return CROPPED_MIN_SHARPNESS;
        }

        // Dưới 8% → nội suy TUYẾN TÍNH từ ngưỡng đầy đủ (t=0) xuống ngưỡng
        // "xa" (t=1). `t` tăng khi mặt NHỎ hơn.
        const t = Math.max(
            0,
            Math.min(1, (0.08 - faceRatio) / (0.08 - MIN_FACE_RATIO)),
        );

        return CROPPED_MIN_SHARPNESS
            * (1 + (CROPPED_MIN_SHARPNESS_FAR_SCALE - 1) * t);
    }

    /**
     * Ngưỡng tương phản tối thiểu, thích ứng theo kích thước khuôn mặt.
     *
     * @param {object} face  Hộp bao khuôn mặt (pixel video).
     * @return {number}
     */
    contrastThresholdFor(face) {
        const vw = this.video.videoWidth || 1;
        const vh = this.video.videoHeight || 1;

        if (! face || ! face.width || ! face.height) {
            return CROPPED_MIN_CONTRAST;
        }

        const faceRatio = (face.width * face.height) / (vw * vh);

        if (faceRatio >= 0.08) {
            return CROPPED_MIN_CONTRAST;
        }

        const t = Math.max(
            0,
            Math.min(1, (0.08 - faceRatio) / (0.08 - MIN_FACE_RATIO)),
        );

        return CROPPED_MIN_CONTRAST
            * (1 + (CROPPED_MIN_CONTRAST_FAR_SCALE - 1) * t);
    }

    /**
     * Tính vùng hướng dẫn (khung oval) trong TOẠ ĐỘ GỐC CỦA VIDEO.
     *
     * VÌ SAO CẦN HÀM NÀY?
     * ─────────────────
     * Khung oval trên màn hình được vẽ bằng CSS `inset: 8% 14%` trên `.wrap`
     * (tỉ lệ 3:4), còn toạ độ khuôn mặt từ detector là pixel của khung hình
     * video gốc. Có HAI biến đổi giữa hai hệ toạ độ:
     *
     *  1. `object-fit: cover` → ảnh bị SCALE LỚN và CẮT ở hai cạnh để vừa
     *     khung 3:4. Phần bị cắt KHÔNG hiển thị → không thể so sánh trực tiếp.
     *  2. `transform: scaleX(-1)` → video được LẬT NGƯỢC để người dùng thấy
     *     mình như trong gương. Detector đọc pixel thô (KHÔNG lật) nên toạ độ
     *     trả về là của ảnh gốc, còn khung oval được vẽ trên ảnh ĐÃ LẬT.
     *     → toạ độ ngang phải đảo (x → 1 - x).
     *
     * Ví dụ camera vuông 720x720 trong khung 3:4 (357x476):
     *   - cover → scale = 476/720 = 0.661, video sau scale = 476x476
     *   - cắt mỗi bên (476 - 357)/2 = 59.5px
     *   - oval 14%..86% chiều ngang → native: (50.0-59.5)/476 ≈ -0.02 ..
     *     (307.2-59.5)/476 ≈ 0.52  (vùng bị cắt → co lại bên trái)
     *   - sau khi lật gương: native ≈ 0.48 .. 1.02 → tâm ≈ 0.75
     *
     * Nếu bỏ qua hai biến đổi này thì người dùng đặt mặt TRÚT TRONG khung
     * oval vẫn bị báo "Hãy đưa khuôn mặt vào giữa khung hình".
     *
     * @return {{left: number, right: number, top: number, bottom: number,
     *           width: number, height: number, centerX: number, centerY: number}}
     *         Vùng hướng dẫn chuẩn hoá 0..1 theo toạ độ gốc video.
     */
    guideRegion() {
        const vw = this.video.videoWidth || 1;
        const vh = this.video.videoHeight || 1;

        // Vùng oval theo CSS trên `.wrap` (display): inset 8% 14%.
        const cssLeft = 0.14;
        const cssRight = 0.86;
        const cssTop = 0.08;
        const cssBottom = 0.92;

        // Kích thước khung hiển thị (display) — dùng bounding client rect nếu có.
        const rect = this.wrap ? this.wrap.getBoundingClientRect() : null;
        const displayW = rect && rect.width ? rect.width : vw;
        const displayH = rect && rect.height ? rect.height : vh;

        // `object-fit: cover` → scale = max(displayW/vw, displayH/vh)
        const scale = Math.max(displayW / vw, displayH / vh);

        // Kích thước video sau khi scale (px trong không gian display).
        const scaledW = vw * scale;
        const scaledH = vh * scale;

        // Lề crop (px) do cover sinh ra trên mỗi cạnh.
        const cropX = (scaledW - displayW) / 2;
        const cropY = (scaledH - displayH) / 2;

        // Ánh xạ ngược display → native: native = (display - crop) / scale.
        let left = (cssLeft * displayW - cropX) / scaledW;
        let right = (cssRight * displayW - cropX) / scaledW;
        const top = (cssTop * displayH - cropY) / scaledH;
        const bottom = (cssBottom * displayH - cropY) / scaledH;

        // Video được lật gương (scaleX(-1)) → đảo toạ độ ngang để khớp với
        // toạ độ detector trả về (pixel thô, không lật).
        if (this.isMirrored()) {
            const mirroredLeft = 1 - right;
            const mirroredRight = 1 - left;

            left = mirroredLeft;
            right = mirroredRight;
        }

        return {
            left,
            right,
            top,
            bottom,
            width: right - left,
            height: bottom - top,
            centerX: (left + right) / 2,
            centerY: (top + bottom) / 2,
        };
    }

    /**
     * Video có đang được lật gương (`scaleX(-1)`) không?
     *
     * @return {boolean}
     */
    isMirrored() {
        if (! this.video) {
            return false;
        }

        const transform = getComputedStyle(this.video).transform;

        if (! transform || transform === 'none') {
            return false;
        }

        // scaleX(-1) → matrix(-1, 0, 0, 1, 0, 0)
        return transform.startsWith('matrix(') && transform.includes('-1');
    }

    /**
     * Kiểm tra vị trí & kích thước khuôn mặt so với khung oval hướng dẫn.
     *
     * So sánh được thực hiện trong KHÔNG GIAN HIỂN THỊ (display) — tức là đúng
     * nơi khung oval được vẽ — thay vì trong toạ độ gốc video.
     *
     * VÌ SAO?
     * ──────
     * Vùng hướng dẫn ánh xạ về toạ độ gốc video thườNG KHÔNG đối xứng: với
     * camera vuông 720x720 trong khung 3:4, `object-fit: cover` cắt mất ~12%
     * chiều ngang, nên vùng native là [0.48, 1.02] (vượt ra ngoài khung hình).
     * Nếu chuẩn hoá lệch theo "nửa bề rộng" thì lệch thật bị phóng to lên,
     * khiến người dùng đặt mặt đúng vẫn bị báo "hãy đưa mặt vào giữa khung".
     *
     * Cách đúng: ánh xạ tâm mặt (và 4 cạnh hộp bao) sang display, rồi so với
     * hình chữ nhật của khung oval (14%..86% ngang, 8%..92% dọc). Cách này
     * đúng với mọi tỉ lệ camera, mọi hướng lật gương, không cần suy ra hằng
     * số nào.
     *
     * @param {object} face  Hộp bao khuôn mặt (pixel video).
     * @return {{ok: boolean, reason: string, guide: string}}
     */
    checkFraming(face) {
        const vw = this.video.videoWidth;
        const vh = this.video.videoHeight;

        const rect = this.wrap ? this.wrap.getBoundingClientRect() : null;

        if (! vw || ! vh || ! rect || ! rect.width || ! rect.height) {
            return { ok: true, reason: 'OK', guide: '' };
        }

        // Chuyển toạ độ video gốc → toạ độ hiển thị trong `.wrap` (0..1).
        const toDisplay = (x, y) => {
            const scale = Math.max(rect.width / vw, rect.height / vh);

            const dispWidth = vw * scale;
            const dispHeight = vh * scale;

            const cropX = (dispWidth - rect.width) / 2;
            const cropY = (dispHeight - rect.height) / 2;

            let dx = (x * scale - cropX) / rect.width;
            const dy = (y * scale - cropY) / rect.height;

            // Video được lật gương (`scaleX(-1)`) → đảo toạ độ ngang.
            if (this.isMirrored()) {
                dx = 1 - dx;
            }

            return { x: dx, y: dy };
        };

        const faceLeft = toDisplay(face.x, face.y);
        const faceRight = toDisplay(face.x + face.width, face.y + face.height);

        const faceCenterX = (faceLeft.x + faceRight.x) / 2;
        const faceCenterY = (faceLeft.y + faceRight.y) / 2;

        // Khung oval trên màn hình: inset 8% 14% → ngang 14%..86%, dọc 8%..92%.
        const guideLeft = 0.14;
        const guideRight = 0.86;
        const guideTop = 0.08;
        const guideBottom = 0.92;

        // Lệch tâm chuẩn hoá theo nửa kích thước khung oval.
        const offsetX = Math.abs(faceCenterX - (guideLeft + guideRight) / 2) / ((guideRight - guideLeft) / 2);
        const offsetY = Math.abs(faceCenterY - (guideTop + guideBottom) / 2) / ((guideBottom - guideTop) / 2);

        // Dung sai: mặt chỉ cần nằm trong khung oval, không cần tuyệt đối
        // chính giữa — người dùng cần một chút lề để thở.
        const slackX = 0.22;
        const slackY = 0.16;

        if (offsetX > MAX_CENTER_OFFSET + slackX || offsetY > MAX_CENTER_OFFSET + slackY) {
            return {
                ok: false,
                reason: 'OFF_CENTER',
                guide: 'Hãy đưa khuôn mặt vào giữa khung hình.',
            };
        }

        // Diện tích mặt so với khung hình.
        const faceRatio = (face.width * face.height) / (vw * vh);

        if (faceRatio < MIN_FACE_RATIO) {
            return {
                ok: false,
                reason: 'TOO_FAR',
                guide: 'Khuôn mặt quá nhỏ — hãy đưa mặt gần camera hơn.',
            };
        }

        if (faceRatio > MAX_FACE_RATIO) {
            return {
                ok: false,
                reason: 'TOO_CLOSE',
                guide: 'Khuôn mặt quá sát camera — hãy lùi ra xa một chút.',
            };
        }

        // Mặt phải nằm trọn trong vùng hướng dẫn (không tràn ra ngoài).
        //
        // Dùng toạ độ DISPLAY đã tính ở trên: cùng hệ toạ độ với khung oval.
        const boxLeft = Math.min(faceLeft.x, faceRight.x);
        const boxRight = Math.max(faceLeft.x, faceRight.x);
        const boxTop = Math.min(faceLeft.y, faceRight.y);
        const boxBottom = Math.max(faceLeft.y, faceRight.y);

        // Cho phép tràn ra ngoài một chút — tránh báo lỗi khi mặt sát mép khung.
        const overflow = 0.04;

        if (boxLeft < guideLeft - overflow || boxRight > guideRight + overflow) {
            return {
                ok: false,
                reason: 'OFF_CENTER',
                guide: 'Hãy đưa khuôn mặt vào giữa khung hình.',
            };
        }

        if (boxTop < guideTop - overflow || boxBottom > guideBottom + overflow) {
            return {
                ok: false,
                reason: 'OFF_CENTER',
                guide: 'Hãy đưa khuôn mặt vào giữa khung hình.',
            };
        }

        return { ok: true, reason: 'OK', guide: '' };
    }

    /**
     * Đo độ nét / ánh sáng / tương phản TRÊN VÙNG KHUÔN MẶT.
     *
     * Giá trị trả về chuẩn hoá về 0..1 để dễ so ngưỡng:
     *   - `sharpness`: phương sai Laplacian chuẩn hoá theo 255².
     *   - `brightness`: trung bình pixel / 255.
     *   - `contrast`:  độ lệch chuẩn pixel / 255.
     *
     * @param {object} face  Hộp bao khuôn mặt (pixel video).
     */
    measureFace(face) {
        const ctx = this.analysisContext;
        const aw = this.analysisCanvas.width;
        const ah = this.analysisCanvas.height;

        ctx.drawImage(this.video, 0, 0, aw, ah);

        const data = ctx.getImageData(0, 0, aw, ah).data;

        // Chuyển hộp bao mặt sang toạ độ ảnh phân tích (đã thu nhỏ).
        const scaleX = aw / this.video.videoWidth;
        const scaleY = ah / this.video.videoHeight;

        // Nới vùng đo một chút cho vừa mặt, tránh sát mép quá sắc.
        const pad = 0.18;

        const x0 = Math.max(0, Math.floor((face.x - face.width * pad) * scaleX));
        const x1 = Math.min(aw, Math.ceil((face.x + face.width * (1 + pad)) * scaleX));
        const y0 = Math.max(0, Math.floor((face.y - face.height * pad) * scaleY));
        const y1 = Math.min(ah, Math.ceil((face.y + face.height * (1 + pad)) * scaleY));

        const regionWidth = x1 - x0;
        const regionHeight = y1 - y0;

        if (regionWidth < 4 || regionHeight < 4) {
            return { sharpness: 0, brightness: 0, contrast: 0 };
        }

        const gray = new Float32Array(regionWidth * regionHeight);

        let sum = 0;
        let sumSq = 0;
        let count = 0;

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
            return { sharpness: 0, brightness: 0, contrast: 0 };
        }

        const brightness = sum / count;
        const variance = Math.max(0, sumSq / count - brightness * brightness);
        const contrast = Math.sqrt(variance);

        // Phương sai Laplacian trên vùng ảnh xám đã lấy.
        let laplacianSum = 0;
        let laplacianSumSq = 0;
        let laplacianCount = 0;

        for (let y = 1; y < regionHeight - 1; y++) {
            for (let x = 1; x < regionWidth - 1; x++) {
                const center = gray[y * regionWidth + x];
                const value =
                    gray[(y - 1) * regionWidth + x] +
                    gray[(y + 1) * regionWidth + x] +
                    gray[y * regionWidth + (x - 1)] +
                    gray[y * regionWidth + (x + 1)] -
                    4 * center;

                laplacianSum += value;
                laplacianSumSq += value * value;
                laplacianCount++;
            }
        }

        const sharpness = laplacianCount === 0
            ? 0
            : Math.max(0, laplacianSumSq / laplacianCount - (laplacianSum / laplacianCount) ** 2);

        return {
            sharpness: Math.round((sharpness / (255 * 255)) * 1000) / 1000,
            brightness: Math.round((brightness / 255) * 1000) / 1000,
            contrast: Math.round((contrast / 255) * 1000) / 1000,
        };
    }

    /**
     * Vẽ khung nhận diện khuôn mặt lên màn hình camera.
     *
     * Giúp người dùng thấy ngay hệ thống đang "thấy" mặt ở đâu → họ biết
     * chỉnh vị trí nếu khung bị lệch. Khung đổi màu theo trạng thái:
     * xanh (đạt) / vàng (cảnh báo) / đỏ (lỗi).
     *
     * @param {object|null} face   Hộp bao khuôn mặt (pixel video).
     * @param {string} tone        'good' | 'warn' | 'bad' | ''.
     */
    updateFaceBox(face, tone = '') {
        if (! this.faceBox) {
            return;
        }

        if (! face) {
            this.faceBox.classList.remove('is-on');
            this.faceBox.classList.remove('is-good', 'is-warn', 'is-bad');

            return;
        }

        // Ánh xạ hộp bao (pixel video gốc) → toạ độ hiển thị trong `.wrap`.
        //
        // Phải khớp với đúng phép biến đổi mà CSS áp dụng lên video:
        //   1. `object-fit: cover` → scale = max(displayW/vw, displayH/vh) rồi
        //      CẮT đều hai bên (crop).
        //   2. `transform: scaleX(-1)` → lật gương toạ độ ngang.
        //
        // Trước đây hàm này dùng tỉ lệ "contain" và bỏ qua phép lật gương →
        // khung nhận diện vẽ LỆCH so với vị trí mặt thật, khiến người dùng
        // tưởng hệ thống nhận sai mặt.
        const vw = this.video.videoWidth;
        const vh = this.video.videoHeight;

        const wrapRect = this.wrap?.getBoundingClientRect();

        if (! vw || ! vh || ! wrapRect || ! wrapRect.width || ! wrapRect.height) {
            return;
        }

        const displayW = wrapRect.width;
        const displayH = wrapRect.height;

        // `object-fit: cover`
        const scale = Math.max(displayW / vw, displayH / vh);
        const dispWidth = vw * scale;
        const dispHeight = vh * scale;
        const cropX = (dispWidth - displayW) / 2;
        const cropY = (dispHeight - displayH) / 2;

        // Video được lật gương → toạ độ ngang trong ảnh gốc bị đảo.
        const mirrored = this.isMirrored();

        const left = mirrored
            ? displayW - (face.x + face.width) * scale - cropX
            : face.x * scale - cropX;

        const top = face.y * scale - cropY;

        this.faceBox.style.left = `${left}px`;
        this.faceBox.style.top = `${top}px`;
        this.faceBox.style.width = `${face.width * scale}px`;
        this.faceBox.style.height = `${face.height * scale}px`;

        this.faceBox.classList.add('is-on');
        this.faceBox.classList.remove('is-good', 'is-warn', 'is-bad');

        if (tone) {
            this.faceBox.classList.add(`is-${tone}`);
        }
    }

    /* ======================================================================
     * LỚP QUAY HƯỚNG (GESTURE CHALLENGE) — chống ảnh in / video phát lại.
     *
     * Cơ chế:
     *   1. Server cấp chuỗi hướng NGẪU NHIÊN (gắn với nonce, dùng 1 lần).
     *   2. Client hướng dẫn người dùng làm theo từng hướng, chụp ảnh riêng
     *      cho mỗi hướng.
     *   3. Server TỰ đo lại góc quay từ 5 mốc SCRFD — không tin client.
     *
     * Vì sao chống được ảnh in?
     *   Ảnh in là MẶT PHẲNG: tỷ lệ giữa các mốc KHÔNG BAO GIỜ đổi. Nên
     *   ảnh in không thể tạo ra chuỗi hành động ngẫu nhiên mà server yêu
     *   cầu — video quay trước cũng không thể chứa được chuỗi hướng mới sinh.
     *
     * Vì sao client vẫn cần "gợi ý" hướng?
     *   Client chỉ gợi ý bằng BỘ DÒ DA + hình học vùng oval (rẻ, chạy mỗi
     *   120ms). Nếu không có gợi ý, người dùng không biết khi nào nên quay →
     *   tỷ lệ thất bại rất cao. Mọi quyết định "đạt/không đạt" vẫn do
     *   server quyết định dựa trên mốc SCRFD thật.
     * ==================================================================== */

    /**
     * Bắt đầu thử thách quay hướng.
     *
     * @param {string[]} directions Chuỗi hướng server cấp.
     * @param {number}   durationMs Thời gian dành cho MỘT hướng.
     * @returns {Promise<void>} Resolve khi chuỗi hướng kết thúc.
     */
    async startGestureChallenge(directions, durationMs = 4000) {
        if (this.gestureRunning || ! this.stream) {
            return;
        }

        if (! Array.isArray(directions) || directions.length === 0) {
            return;
        }

        this.gestureRunning = true;
        this.gestureReady = false;
        this.gestureDirections = [...directions];
        this.gestureDurationMs = durationMs;
        this.gestureFrames = [];
        this.gestureNeutralPose = null;

        this.spinner.classList.add('is-on');
        this.setMessage('');
        this.hideDirectionOverlay();

        // Ẩn dải thông số trong lúc quay hướng → không chồng lên overlay.
        this.wrap.classList.add('is-gesturing');

        try {
            await this.runGestureSequence();
        } finally {
            this.hideDirectionOverlay();
            this.wrap.classList.remove('is-gesturing');
            this.spinner.classList.remove('is-on');
            this.gestureRunning = false;
            this.gestureReady = false;

            // Báo kết quả cho lớp Blade — kèm ảnh đã gắn nhãn hướng và tư thế
            // TRUNG TÍNH (mốc so sánh góc quay cho server).
            this.dispatch('sap:gesture', {
                frames: [...this.gestureFrames],
                directions: [...this.gestureDirections],
                neutralPose: this.gestureNeutralPose,
            });
        }
    }

    /**
     * Chạy vòng lặp qua từng hướng: hiển thị hướng dẫn → chờ người dùng
     * quay đúng → chụp ảnh NGAY khi phát hiện đạt.
     *
     * Mỗi hướng:
     *   - hiện overlay "Hãy quay sang trái" + mũi tên + tiến độ "1/3",
     *   - cho người dùng một nhịp ngắn để bắt đầu quay đầu,
     *   - LIÊN TỤC hỏi server (`/detect`) số đo góc quay hiện tại,
     *   - khi số đo khớp hướng đủ `GESTURE_CONFIRM_FRAMES` lần liên tiếp
     *     → chụp ảnh NGAY (không chờ hết timer),
     *   - KÊU PÍP + báo "Đã chụp xong" (overlay đổi sang xanh) rồi mới
     *     chuyển sang hướng tiếp theo,
     *   - ẩn overlay hoàn toàn trước khi bắt đầu hướng kế tiếp.
     *
     * Nếu hết `GESTURE_MAX_WAIT_MS` mà chưa khớp → vẫn chụp frame hiện tại
     * để không treo vô tận; server sẽ đánh giá và cho phép thử lại nếu
     * hướng đó không đạt.
     */
    async runGestureSequence() {
        const total = this.gestureDirections.length;

        // Chia đều ngân sách frame cho từng hướng, sao cho TỔNG không vượt
        // `GESTURE_MAX_FRAMES_TOTAL` (giới hạn phía server) — tránh 422.
        const perDirection = Math.max(
            1,
            Math.min(GESTURE_MAX_FRAMES_PER_DIRECTION, Math.floor(GESTURE_MAX_FRAMES_TOTAL / total)),
        );

        for (let index = 0; index < total; index += 1) {
            const direction = this.gestureDirections[index];

            this.showDirectionOverlay(direction, index + 1, total);

            // Cho người dùng một nhịp để bắt đầu quay đầu.
            await this.delay(GESTURE_LEAD_IN_MS);

            // Đo TƯ THẾ TRUNG TÍNH của người dùng trước khi bắt đầu hướng này.
            //
            // Nhờ vậy ngưỡng so sánh luôn mang nghĩa "đã cử động so với tư
            // thế thường của bạn" — không dùng ngưỡng tuyệt đối (1.0 / 0.0)
            // vốn gây báo đạt sớm khi mặt vốn đã hơi cúi / hơi nghiêng.
            const baseline = await this.detectNeutralPose();

            // Giữ lại tư thế trung tính đầu tiên để gửi kèm lên server.
            if (baseline && ! this.gestureNeutralPose) {
                this.gestureNeutralPose = baseline;
            }

            const deadline = Date.now() + GESTURE_MAX_WAIT_MS;

            // Ảnh đã chụp (ứng viên) cho hướng này.
            const candidates = [];

            // Số frame liên tiếp khớp hướng — chống nhiễu 1 frame.
            let confirmations = 0;

            // Trạng thái của vòng lặp "đo hướng" chạy SONG SONG.
            //
            // Việc gọi `/detect` tốn ~100ms (mạng + SCRFD). Nếu chạy tuần tự
            // trước mỗi lần chụp thì mỗi vòng mất >170ms → người dùng phải
            // chờ khá lâu mới thấy phản hồi. Vì vậy ta chạy một vòng lặp
            // RIÊNG chỉ để đo hướng, liên tục, và dùng kết quả mới nhất để
            // quyết định khi nào chụp.
            let probing = true;
            let matched = false;

            const prober = (async () => {
                while (probing) {
                    const detected = await this.detectPose();

                    if (detected) {
                        matched = this.matchesDirection(direction, detected.pose, baseline);
                    }

                    await this.delay(GESTURE_PROBE_INTERVAL_MS);
                }
            })();

            while (Date.now() < deadline) {
                const image = this.snapshot(this.lastFace);

                if (image) {
                    candidates.push({
                        direction,
                        image,
                        t: Date.now(),
                    });
                }

                // Đã khớp hướng → chờ thêm 1 lần xác nhận rồi dừng.
                if (matched) {
                    confirmations += 1;

                    if (confirmations >= GESTURE_CONFIRM_FRAMES) {
                        break;
                    }
                } else {
                    confirmations = 0;
                }

                // Cập nhật thanh tiến độ đếm ngược + báo hiệu đã khớp hướng.
                this.updateDirectionProgress(
                    1 - (Date.now() - deadline + GESTURE_MAX_WAIT_MS) / GESTURE_MAX_WAIT_MS,
                    matched,
                );

                await this.delay(GESTURE_CAPTURE_INTERVAL_MS);
            }

            // Dừng vòng lặp đo hướng.
            probing = false;

            await prober;

            // Chọn `perDirection` frame đều đặn trong số ứng viên.
            if (candidates.length > perDirection) {
                const step = candidates.length / perDirection;

                for (let i = 0; i < perDirection; i += 1) {
                    this.gestureFrames.push(candidates[Math.min(candidates.length - 1, Math.floor(i * step))]);
                }
            } else {
                this.gestureFrames.push(...candidates);
            }

            // ---- ĐÃ CHỤP XONG HƯỚNG NÀY ----
            // Kêu píp + đổi overlay sang trạng thái xanh "Đã chụp xong" để
            // người dùng biết chắc là đã lấy được ảnh cho hướng này.
            if (candidates.length > 0) {
                this.showDirectionDone();
                this.playBeep();
            }

            // Ẩn overlay hoàn toàn trước khi chuyển sang hướng tiếp theo.
            await this.delay(GESTURE_DONE_FEEDBACK_MS);
            this.hideDirectionOverlay();

            // Nghỉ ngắn giữa các hướng để người dùng đưa đầu về vị trí
            // trung tính trước khi quay hướng tiếp theo.
            await this.delay(GESTURE_STEP_GAP_MS);
        }
    }

    /**
     * Hỏi server số đo góc quay hiện tại của khuôn mặt.
     *
     * Dùng detector SCRFD phía server (`/detect`) — chính xác hơn nhiều bộ
     * dò da chạy trong trình duyệt, và cho đúng số đo mà server sẽ dùng
     * để đánh giá sau này.
     *
     * Nếu server không trả số đo (AI service lỗi, mất mạng, thiếu
     * `detect-endpoint`) → trả `null`; vòng lặp vẫn chạy theo thời gian
     * chờ tối đa như cũ.
     *
     * @returns {Promise<{box: object, pose: object}|null>}
     */
    async detectPose() {
        if (! this.serverLocator) {
            return null;
        }

        const face = await this.serverLocator.detect(this.video);

        if (! face) {
            return null;
        }

        this.lastFace = face;

        if (! face.pose) {
            return null;
        }

        return { box: face, pose: face.pose };
    }

    /**
     * Số đo góc quay hiện tại có khớp hướng yêu cầu không?
     *
     * So sánh **TƯƠNG ĐỐI** so với tư thế trung tính của chính người dùng
     * (`baseline`) — xem `detectNeutralPose()`. Nhờ vậy ngưỡng không phụ thuộc
     * vào việc người dùng có sẵn hơi cúi / hơi nghiêng hay không.
     *
     * Ngưỡng ở đây CỐ Ý LỎNG hơn ngưỡng của server — client chỉ cần biết
     * "người dùng đã cử động đủ rõ" để chụp kịp; server vẫn là bên quyết
     * định đạt/không đạt.
     *
     * @param {string} direction 'up' | 'down' | 'left' | 'right'
     * @param {object} pose      `{yaw_ratio, pitch_ratio, nose_offset_y}`
     * @param {object} baseline  Tư thế trung tính (null → dùng mốc 1.0 / 0.0).
     * @returns {boolean}
     */
    matchesDirection(direction, pose, baseline = null) {
        if (! pose) {
            return false;
        }

        const yaw = typeof pose.yaw_ratio === 'number' ? pose.yaw_ratio : null;
        const pitch = typeof pose.pitch_ratio === 'number' ? pose.pitch_ratio : null;

        // Tư thế trung tính tham chiếu (mặc định: nhìn thẳng).
        const baseYaw = baseline && typeof baseline.yaw_ratio === 'number'
            ? baseline.yaw_ratio
            : 1.0;

        const basePitch = baseline && typeof baseline.pitch_ratio === 'number'
            ? baseline.pitch_ratio
            : 0.0;

        if (direction === 'left') {
            // Quay trái → mũi dịch sang phải ảnh → yaw_ratio TĂNG so với nền.
            return yaw !== null && yaw - baseYaw >= GESTURE_YAW_THRESHOLD;
        }

        if (direction === 'right') {
            // Quay phải → mũi dịch sang trái ảnh → yaw_ratio GIẢM so với nền.
            return yaw !== null && baseYaw - yaw >= GESTURE_YAW_THRESHOLD;
        }

        if (direction === 'up') {
            // Ngẩng lên → pitch_ratio TĂNG so với nền.
            return pitch !== null && pitch - basePitch >= GESTURE_PITCH_THRESHOLD;
        }

        if (direction === 'down') {
            // Cúi xuống → pitch_ratio GIẢM so với nền.
            return pitch !== null && basePitch - pitch >= GESTURE_PITCH_THRESHOLD;
        }

        if (direction === 'center') {
            // Ảnh CHÍNH DIỆN — mặt phải ĐỐI XỨNG: không nghiêng quá, không
            // cúi quá so với tư thế trung tính.
            //
            // Ngưỡng ở đây LỎNG hơn ngưỡng quay hướng, vì "center" không phải
            // hành động khó — chỉ là giữ nguyên tư thế. Nhưng vẫn đủ chặt để
            // ảnh đại diện không bị méo.
            if (yaw === null || pitch === null) {
                return false;
            }

            return Math.abs(yaw - baseYaw) <= GESTURE_CENTER_YAW_TOLERANCE
                && Math.abs(pitch - basePitch) <= GESTURE_CENTER_PITCH_TOLERANCE;
        }

        return false;
    }

    /**
     * Đo TƯ THẾ TRUNG TÍNH của người dùng (đang nhìn thẳng).
     *
     * Lấy trung bình của vài lần đo liên tiếp để giảm nhiễu. Hàm này được
     * gọi NGAY TRƯỚC mỗi hướng — khi đó người dùng đã đưa đầu về tư thế
     * trung tính (giữa các hướng có `GESTURE_STEP_GAP_MS` để đưa đầu về).
     *
     * @param {number} samples Số lần đo lấy trung bình.
     * @returns {Promise<{yaw_ratio: number, pitch_ratio: ?number}|null>}
     */
    async detectNeutralPose(samples = 3) {
        if (! this.serverLocator) {
            return null;
        }

        const yaws = [];
        const pitches = [];

        for (let i = 0; i < samples; i += 1) {
            const detected = await this.detectPose();

            if (detected) {
                if (typeof detected.pose.yaw_ratio === 'number') {
                    yaws.push(detected.pose.yaw_ratio);
                }

                if (typeof detected.pose.pitch_ratio === 'number') {
                    pitches.push(detected.pose.pitch_ratio);
                }
            }

            if (i < samples - 1) {
                await this.delay(GESTURE_NEUTRAL_SAMPLE_MS);
            }
        }

        if (! yaws.length) {
            return null;
        }

        const average = (values) => values.reduce((sum, v) => sum + v, 0) / values.length;

        return {
            yaw_ratio: average(yaws),
            pitch_ratio: pitches.length ? average(pitches) : null,
        };
    }

    /**
     * Đổi overlay sang trạng thái "Đã chụp xong" (nền xanh, mũi tên ✓).
     */
    showDirectionDone() {
        if (! this.directionOverlay) {
            return;
        }

        if (this.directionArrow) {
            this.directionArrow.textContent = '\u2713';
        }

        if (this.directionLabel) {
            this.directionLabel.textContent = 'Đã chụp xong';
        }

        if (this.directionHint) {
            this.directionHint.textContent = 'Giữ nguyên tư thế';
        }

        this.directionOverlay.classList.add('is-done');
    }

    /**
     * Kêu "píp" báo hiệu đã chụp xong.
     *
     * Dùng Web Audio API (không cần file âm thanh). Nếu trình duyệt chặn
     * (chưa có tương tác người dùng) thì bỏ qua — không gây lỗi.
     */
    playBeep() {
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;

            if (! AudioCtx) {
                return;
            }

            this.audioContext = this.audioContext ?? new AudioCtx();

            const ctx = this.audioContext;

            // Trình duyệt có thể tạm khoá context khi tab mất focus → resume.
            if (ctx.state === 'suspended') {
                ctx.resume().catch(() => {});
            }

            const oscillator = ctx.createOscillator();
            const gain = ctx.createGain();

            oscillator.type = 'sine';
            oscillator.frequency.value = GESTURE_BEEP_FREQUENCY;

            const now = ctx.currentTime;
            const end = now + GESTURE_BEEP_DURATION_MS / 1000;

            // Fade out nhẹ để tiếng không chói tai.
            gain.gain.setValueAtTime(0.0001, now);
            gain.gain.exponentialRampToValueAtTime(0.25, now + 0.012);
            gain.gain.exponentialRampToValueAtTime(0.0001, end);

            oscillator.connect(gain);
            gain.connect(ctx.destination);

            oscillator.start(now);
            oscillator.stop(end + 0.02);
        } catch (error) {
            // Âm báo là tiện ích — không được làm hỏng luồng chính.
            this.lastError = error?.message ?? 'beep';
        }
    }

    /**
     * Hiển thị lớp phủ hướng dẫn cho MỘT hướng.
     *
     * @param {string} direction  'up' | 'down' | 'left' | 'right'
     * @param {number} step       Bước hiện tại (1-based).
     * @param {number} total      Tổng số bước.
     */
    showDirectionOverlay(direction, step = 1, total = 1) {
        if (! this.directionOverlay) {
            return;
        }

        const meta = GESTURE_DIRECTIONS[direction] ?? {
            label: 'Hãy làm theo hướng dẫn',
            arrow: '•',
            hint: '',
        };

        if (this.directionArrow) {
            this.directionArrow.textContent = meta.arrow;
        }

        if (this.directionLabel) {
            this.directionLabel.textContent = meta.label;
        }

        if (this.directionHint) {
            this.directionHint.textContent = meta.hint;
        }

        if (this.directionProgress) {
            this.directionProgress.textContent = `${step}/${total}`;
        }

        // Bỏ trạng thái "đã chụp xong" của bước trước.
        this.directionOverlay.classList.remove('is-done');
        this.directionOverlay.classList.remove('is-matching');
        this.directionOverlay.classList.add('is-on');

        // Thanh tiến độ bắt đầu lại từ 0.
        this.updateDirectionProgress(0, false);
    }

    /**
     * Cập nhật thanh tiến độ đếm ngược của overlay hướng dẫn.
     *
     * @param {number} ratio   Phần đã trôi qua (0..1).
     * @param {boolean} matching Người dùng đã quay khớp hướng chưa.
     */
    updateDirectionProgress(ratio, matching = false) {
        if (this.directionBar) {
            const clamped = Math.max(0, Math.min(1, ratio));

            this.directionBar.style.transform = `scaleX(${clamped})`;
        }

        if (this.directionOverlay) {
            this.directionOverlay.classList.toggle('is-matching', Boolean(matching));
        }
    }

    /**
     * Ẩn lớp phủ hướng dẫn.
     */
    hideDirectionOverlay() {
        if (this.directionOverlay) {
            this.directionOverlay.classList.remove('is-on');
            this.directionOverlay.classList.remove('is-done');
            this.directionOverlay.classList.remove('is-matching');
        }

        if (this.directionBar) {
            this.directionBar.style.transform = 'scaleX(0)';
        }
    }

    /**
     * Ngủ `ms` mili giây.
     */
    delay(ms) {
        return new Promise((resolve) => setTimeout(resolve, ms));
    }

    /**
     * Ảnh JPEG base64 của khung hình hiện tại.
     *
     * Nếu đã nhận diện được khuôn mặt → ảnh được CẮT SÁT vùng mặt (mở rộng
     * một chút cho tự nhiên, có khoảng trống quanh cằm). Nhờ vậy:
     *   - ảnh gửi lên nhỏ gọn, không kéo theo nền / tay;
     *   - AI service nhận đúng vùng mặt → nhận diện chính xác hơn;
     *   - ảnh lưu lại để giảng viên xem là ảnh CẶT SÁT MẶT, rõ nét.
     *
     * Nếu chưa nhận diện được (liveness hoặc chưa qua bước dò mặt) → chụp
     * toàn khung hình như trước, để không mất dữ liệu.
     *
     * @param {object|null} face  Hộp bao khuôn mặt (pixel video).
     */
    snapshot(face = null) {
        const width = this.video.videoWidth;
        const height = this.video.videoHeight;

        if (! width || ! height) {
            return null;
        }

        const box = face ?? this.lastFace;

        if (box) {
            const cropped = this.snapshotCropped(box);

            if (cropped) {
                return cropped;
            }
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
     * Chụp ảnh đã cắt sát vùng khuôn mặt.
     *
     * - Cắt theo hộp bao mặt, nới rộng `pad` để có không gian quanh mặt.
     * - Vuông hoá (padding bằng cạnh) để không méo.
     * - Kích thước đầu ra cố định đủ lớn để AI service xử lý.
     *
     * XỬ LÝ "NGỒI XA CAMERA": khi mặt nhỏ trong khung hình, vùng cắt gốc
     * cũng nhỏ → resize lên 320px sẽ upscale và làm nhòe. Vì vậy:
     *   - nới `pad` theo độ lớn của mặt để lấy nhiều pixel nền hơn,
     *   - giới hạn hệ số upscale ở mức hợp lý (không phóng quá 2.2×),
     *   - luôn đảm bảo đầu ra ≥ 160px để ArcFace vẫn đọc được.
     *
     * @param {{x: number, y: number, width: number, height: number}} face
     */
    snapshotCropped(face) {
        const videoWidth = this.video.videoWidth;
        const videoHeight = this.video.videoHeight;

        // Mặt càng nhỏ (xa camera) → nới rộng vùng cắt càng nhiều để có
        // đủ pixel thật, thay vì phóng to ảnh vốn đã nhỏ.
        const faceSize = Math.max(face.width, face.height);
        const faceRatio = (face.width * face.height) / (videoWidth * videoHeight);

        let pad = 0.32;

        if (faceRatio < 0.08) {
            // Rất xa → nới mạnh (tối đa 0.9) để vùng cắt đủ lớn.
            pad = 0.9;
        } else if (faceRatio < 0.14) {
            // Xa vừa → nới vừa.
            pad = 0.55;
        }

        let x = face.x - face.width * pad;
        let y = face.y - face.height * pad;
        let w = face.width * (1 + pad * 2);
        let h = face.height * (1 + pad * 2);

        // Vuông hoá: lấy cạnh lớn hơn làm cạnh chung, canh giữa.
        const size = Math.max(w, h);

        x = x + (w - size) / 2;
        y = y + (h - size) / 2;
        w = size;
        h = size;

        // Giới hạn trong khung hình.
        x = Math.max(0, Math.min(x, videoWidth - 1));
        y = Math.max(0, Math.min(y, videoHeight - 1));
        w = Math.min(w, videoWidth - x);
        h = Math.min(h, videoHeight - y);

        if (w < 16 || h < 16) {
            return null;
        }

        // Kích thước đầu ra: hướng tới 640px — KHỚP với chuẩn đo của AI
        // service (`resize_long_edge = 640`, ngưỡng blur 5.0 được hiệu chỉnh
        // cho ảnh 640px). Gửi ảnh 320px làm phương sai Laplacian nhỏ hơn →
        // server tưởng ảnh mờ → từ chối.
        //
        // Hệ số upscale vẫn bị giới hạn ở 2.2× để không phóng to quá mức
        // (phóng to quá mức chỉ tạo cảm giác nhoè, không thêm thông tin).
        const target = 640;
        const maxUpscale = 2.2;
        const rawScale = target / Math.max(w, h);
        const scale = Math.min(rawScale, maxUpscale);

        const outWidth = Math.max(1, Math.round(w * scale));
        const outHeight = Math.max(1, Math.round(h * scale));

        this.canvas.width = outWidth;
        this.canvas.height = outHeight;

        this.canvasContext.drawImage(
            this.video,
            x, y, w, h,
            0, 0, outWidth, outHeight,
        );

        return this.canvas.toDataURL('image/jpeg', 0.9);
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
        this.gestureFrames = [];
        this.gestureReady = false;
        this.gestureDirections = [];
        this.hideRing();
        this.hideDirectionOverlay();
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

    /**
     * Màu hiển thị của một thông số đo được.
     *
     * @param {string} key    'sharpness' | 'brightness' | 'contrast'
     * @param {object} quality  Kết quả `analyze()`.
     * @return {string} 'good' | 'warn' | 'bad' | ''
     */
    toneFor(key, quality) {
        if (! quality || quality.ok) {
            return quality && quality.ok ? 'good' : '';
        }

        // Chỉ tô màu đỏ cho đúng thông số đang làm hỏng khung hình.
        const reasons = {
            sharpness: 'BLURRY',
            brightness: 'TOO_DARK',
            contrast: 'LOW_CONTRAST',
        };

        if (key === 'brightness' && quality.reason === 'TOO_BRIGHT') {
            return 'bad';
        }

        return reasons[key] === quality.reason ? 'bad' : 'warn';
    }

    /**
     * Màu của khung nhận diện khuôn mặt theo lý do lỗi.
     *
     * @param {object} quality  Kết quả `analyze()`.
     * @return {string} 'good' | 'warn' | 'bad'
     */
    faceBoxTone(quality) {
        if (! quality || quality.ok) {
            return 'good';
        }

        // Lỗi nghiêm trọng → đỏ; còn lại → vàng (cần chỉnh nhẹ).
        const serious = ['NO_FACE', 'OCCLUDED', 'TOO_CLOSE', 'TOO_FAR'];

        return serious.includes(quality.reason) ? 'bad' : 'warn';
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

        // Giữ nguyên nội dung đầy đủ trong `title` — thông báo trên camera
        // bị giới hạn 1 dòng nên có thể bị cắt bởi ellipsis.
        this.notice.title = text;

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

    /* ======================================================================
     * LỚP PHỦ THÔNG SỐ — mọi thông số hiển thị NGAY TRÊN MÀN HÌNH CAMERA.
     * ==================================================================== */

    /**
     * Cập nhật một thông số đo được (độ nét / ánh sáng / tương phản).
     *
     * Hiển thị dạng `giá trị (ngưỡng)` để người dùng thấy rõ mức cần đạt —
     * trước đây chỉ hiện con số (0.044) khiến người dùng tưởng hệ thống
     * bắt lỗi vô lý.
     *
     * @param {string} key    'sharpness' | 'brightness' | 'contrast'
     * @param {number} value  Giá trị đo được.
     * @param {string} tone   'good' | 'warn' | 'bad' | '' (mặc định)
     */
    setMetric(key, value, tone = '') {
        const node = this.shadowRoot.querySelector(`[data-metric="${key}"]`);

        if (! node) {
            return;
        }

        const valueEl = node.querySelector('[data-value]');

        if (valueEl) {
            const threshold = METRIC_THRESHOLDS[key];

            valueEl.textContent = value === null || value === undefined
                ? '—'
                : threshold === undefined
                    ? String(value)
                    : `${value} (≥ ${threshold})`;
        }

        node.classList.remove('is-good', 'is-warn', 'is-bad');

        if (tone) {
            node.classList.add(`is-${tone}`);
        }
    }

    /**
     * Bật/tắt toàn bộ lớp phủ thông số.
     */
    setTelemetryVisible(visible) {
        if (! this.telemetry) {
            return;
        }

        this.telemetry.hidden = ! visible;

        // Ẩn/hiện badge đếm mẫu cũ để không trùng với ô "Ảnh" của telemetry.
        this.shadowRoot.querySelector('.wrap')?.classList.toggle('has-telemetry', visible);
    }

    /* ======================================================================
     * VÒNG TRÒN LOADING — hiển thị khi chờ huấn luyện khuôn mặt.
     * ==================================================================== */

    /**
     * Bật vòng tròn loading kèm tiến trình.
     *
     * @param {number} progress  0..1 (hoặc phần trăm nếu > 1).
     * @param {string} title     Tiêu đề (VD: "Đang huấn luyện khuôn mặt").
     * @param {string} hint      Gợi ý nhỏ dưới tiêu đề.
     */
    showRing(progress = 0, title = 'Đang huấn luyện khuôn mặt', hint = '') {
        if (! this.ring) {
            return;
        }

        this.ring.classList.add('is-on');

        if (this.ringTitle) {
            this.ringTitle.textContent = title;
        }

        if (this.ringHint) {
            this.ringHint.textContent = hint;
        }

        this.setRingProgress(progress);
    }

    /**
     * Cập nhật tiến trình của vòng tròn (0..1).
     *
     * @param {number} progress  0..1 hoặc phần trăm (nếu > 1).
     */
    setRingProgress(progress) {
        if (! this.ring || ! this.ringBar) {
            return;
        }

        const percent = progress > 1 ? progress : progress * 100;
        const clamped = Math.max(0, Math.min(100, percent));

        this.ringProgress = clamped;

        const offset = this.ringCircumference * (1 - clamped / 100);

        this.ringBar.setAttribute('stroke-dasharray', String(this.ringCircumference));
        this.ringBar.setAttribute('stroke-dashoffset', String(offset));

        if (this.ringLabel) {
            this.ringLabel.textContent = `${Math.round(clamped)}%`;
        }
    }

    /**
     * Ẩn vòng tròn loading.
     */
    hideRing() {
        if (! this.ring) {
            return;
        }

        this.ring.classList.remove('is-on');
        this.ringProgress = 0;
    }
}

if (! customElements.get('face-capture')) {
    customElements.define('face-capture', FaceCapture);
}

export default FaceCapture;
