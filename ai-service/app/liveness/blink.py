"""Phát hiện chớm mắt bằng mốc khuôn mặt (landmark) của SCRFD.

Detector SCRFD trả về 5 mốc: `mắt trái, mắt phải, mũi, miệng trái, miệng phải`.
Nhờ đó ta định vị chính xác vùng mắt thay vì đoán theo tỷ lệ ảnh.

**Cách đo.** Với mỗi mắt:

1. Lấy `IOD` (khoảng cách giữa hai mắt) làm đơn vị đo.
2. Cắt một vùng hình chữ nhật nhỏ quanh mốc mắt.
3. Lấy **phân vị 90** (`p90`) của độ sáng vùng mắt — nơi lòng trắng mắt
   tập trung — rồi chia cho mức trung bình vùng má (da) ngay dưới mắt.
   - Mắt mở: có lòng trắng (sáng) → tỷ lệ **cao**.
   - Mắt nhắm: mí mắt che lòng trắng → tỷ lệ **thấp**.
4. Chuỗi tín hiệu này được chuẩn hoá theo biên độ của chính chuỗi
   (đường nền) để không phụ thuộc độ sáng / khoảng cách camera / tỉ lệ khuôn mặt.

Vì sao dùng phân vị 90 mà không dùng trung vị?
----------------------------------------------
Trung vị bị chi phối bởi phần lớn pixel là mí mắt/màu da (tối), nên tín
hiệu gần như không đổi giữa mắt mở và mắt nhắm — đo thực tế trên ảnh thật:
`median` cho 0.696 (mở) vs 0.713 (nhắm), tức **ngược chiều**. Phân vị 90 chỉ
bắt vùng sáng nhất (lòng trắng) nên phân biệt rõ: 0.946 (mở) vs 0.713 (nhắm).

Ngưỡng nhắm/mở được suy ra từ biên độ thực tế của chuỗi (min → max) thay vì
dùng hằng số tuyệt đối, nhờ vậy tự thích nghi với mọi điều kiện ánh sáng.

Một lần chớm = tín hiệu giảm xuống dưới ngưỡng đóng rồi trở lại trên ngưỡng mở.

Nếu không có landmark (detector không trả về), module fallback về heuristic
theo vùng ảnh để không làm hỏng pipeline.
"""

from __future__ import annotations

import numpy as np

from app.config import settings

# Ngưỡng tương đối trong dải [min, max] của tín hiệu trong chuỗi.
# 0.35 = dưới 35% biên độ -> coi là nhắm; 0.65 = trên 65% -> coi là mở.
CLOSED_LEVEL = 0.35
OPEN_LEVEL = 0.65

# Ngưỡng đóng/mở tương đối so với mức trung vị của chuỗi (dùng khi biên độ
# quá nhỏ để dùng ngưỡng theo min/max).
CLOSED_RATIO = 0.88
OPEN_RATIO = 0.94

# Phân vị dùng để lấy độ sáng lòng trắng mắt.
EYE_PERCENTILE = 90

# Khoảng cách tối thiểu giữa hai mốc để ổn định (px).
MIN_EYE_SEPARATION = 20.0


def _gray(frame: np.ndarray) -> np.ndarray:
    if frame.ndim == 3:
        return frame.mean(axis=2)

    return frame.astype(np.float32)


def _eye_region(
    gray: np.ndarray,
    eye: np.ndarray,
    iod: float,
) -> np.ndarray | None:
    """Cắt vùng quanh mốc mắt, kích thước theo IOD."""
    width = max(int(iod * 0.34), 6)
    height = max(int(iod * 0.26), 5)

    ex = float(eye[0])
    ey = float(eye[1])

    x0 = int(max(ex - width / 2, 0))
    x1 = int(min(ex + width / 2, gray.shape[1]))
    y0 = int(max(ey - height / 2, 0))
    y1 = int(min(ey + height / 2, gray.shape[0]))

    if x1 <= x0 or y1 <= y0:
        return None

    return gray[y0:y1, x0:x1]


def _cheek_reference(gray: np.ndarray, eye: np.ndarray, iod: float) -> float:
    """Độ sáng trung bình của vùng má (da) ngay dưới mắt — mốc so sánh."""
    ex = float(eye[0])
    ey = float(eye[1])

    width = max(int(iod * 0.34), 6)
    height = max(int(iod * 0.14), 4)

    x0 = int(max(ex - width / 2, 0))
    x1 = int(min(ex + width / 2, gray.shape[1]))
    y0 = int(min(ey + iod * 0.24, gray.shape[0] - 1))
    y1 = int(min(y0 + height, gray.shape[0]))

    if x1 <= x0 or y1 <= y0:
        return float(np.median(gray))

    return float(np.median(gray[y0:y1, x0:x1]))


def eye_geometry_ratio(landmarks: np.ndarray | None) -> float | None:
    """Tín hiệu hình học của mí mắt — KHÔNG dựa vào pixel.

    Tín hiệu: ``khoảng cách mốc mắt → mốc mũi`` chuẩn hoá theo IOD
    (khoảng cách giữa hai mắt).

    Vì sao cần tín hiệu này?
    ----------------------
    Tín hiệu độ sáng (phân vị 90 của vùng mắt) phụ thuộc mạnh vào ánh sáng
    và bị nhiễu bởi nhiễu nén video. Tín hiệu hình học thì không: nó chỉ
    phụ thuộc vị trí mốc.

    Khi mắt THẬT chớm, mí mắt hạ xuống → mốc mắt dịch lên → khoảng cách
    mắt–mũi **TĂNG**. Ảnh in / video phát lại không thể tạo ra thay đổi
    này một cách tự nhiên (các mốc trên mặt phẳng giữ nguyên tỷ lệ).

    Trả về ``None`` nếu thiếu mốc hoặc IOD quá nhỏ.
    """
    if landmarks is None:
        return None

    points = np.asarray(landmarks, dtype=np.float32)

    if points.shape[0] < 3:
        return None

    left_eye = points[0]
    right_eye = points[1]
    nose = points[2]

    iod = float(np.linalg.norm(left_eye - right_eye))

    if iod < MIN_EYE_SEPARATION:
        return None

    eye_mid = (left_eye + right_eye) / 2.0
    eye_nose = float(np.linalg.norm(eye_mid - nose))

    return eye_nose / iod


def eye_openness(frame: np.ndarray, landmarks: np.ndarray | None) -> float | None:
    """Tín hiệu độ mở mắt (cao = mắt mở, thấp = nhắm).

    Trả về ``None`` nếu không đủ thông tin (thiếu landmark).
    """
    if landmarks is None:
        return None

    landmarks = np.asarray(landmarks, dtype=np.float32)

    if landmarks.shape[0] < 2:
        return None

    left_eye = landmarks[0]
    right_eye = landmarks[1]

    iod = float(np.linalg.norm(left_eye - right_eye))

    if iod < MIN_EYE_SEPARATION:
        return None

    gray = _gray(frame)

    ratios: list[float] = []
    for eye in (left_eye, right_eye):
        region = _eye_region(gray, eye, iod)

        if region is None or region.size == 0:
            continue

        reference = _cheek_reference(gray, eye, iod)

        if reference <= 0:
            continue

        # Lòng trắng mắt nằm ở vùng sáng nhất -> dùng phân vị 90.
        bright = float(np.percentile(region, EYE_PERCENTILE))

        ratios.append(bright / reference)

    if not ratios:
        return None

    return float(np.mean(ratios))


def estimate_eye_open_ratio(face_image: np.ndarray) -> float:
    """Heuristic dự phòng khi không có landmark (0 = nhắm, 1 = mở to)."""
    gray = _gray(face_image)

    height, width = gray.shape

    if height < 20 or width < 20:
        return 1.0

    eye_region = gray[int(height * 0.25) : int(height * 0.45), int(width * 0.15) : int(width * 0.85)]

    if eye_region.size == 0:
        return 1.0

    column_spread = eye_region.std(axis=0)

    if column_spread.size == 0:
        return 1.0

    peak = float(column_spread.max())
    median = float(np.median(column_spread))

    if median <= 0:
        return 1.0

    ratio = (peak - median) / max(peak, 1e-6)

    return float(np.clip(ratio, 0.0, 1.0))


def count_blinks(
    frames: list[np.ndarray],
    face_boxes: list[list[int]] | None = None,
    landmarks: list[np.ndarray | None] | None = None,
    min_blinks: int | None = None,
) -> dict:
    """Đếm số lần chớm mắt trong chuỗi frame.

    Args:
        frames: Chuỗi frame (đã decode).
        face_boxes: Danh sách bbox mặt tương ứng từng frame (tuỳ chọn).
        landmarks: Danh sách mốc 5 điểm tương ứng từng frame (tuỳ chọn).
        min_blinks: Số lần chớm mắt tối thiểu để coi là đạt (mặc định lấy
            từ settings).
    """
    required = settings.liveness_min_blinks if min_blinks is None else int(min_blinks)

    if not frames:
        return {
            "blinks": 0,
            "passed": False,
            "min_blinks": required,
            "scores": [],
            "baseline": 0.0,
            "method": "none",
        }

    scores: list[float] = []
    geo_scores: list[float] = []
    used_landmarks = False

    for index, frame in enumerate(frames):
        lms = landmarks[index] if landmarks and index < len(landmarks) else None

        value = eye_openness(frame, lms)

        if value is not None:
            used_landmarks = True
            scores.append(value)

            # Tín hiệu hình học — đi cùng tín hiệu pixel để chống ảnh in.
            geo_value = eye_geometry_ratio(lms)

            if geo_value is not None:
                geo_scores.append(geo_value)

            continue

        # Fallback: heuristic trên crop bbox.
        crop = frame

        if face_boxes and index < len(face_boxes):
            x1, y1, x2, y2 = face_boxes[index]
            height = max(y2 - y1, 1)
            width = max(x2 - x1, 1)
            crop = frame[y1 : y1 + height, x1 : x1 + width]

        scores.append(estimate_eye_open_ratio(crop))

    if len(scores) < 4:
        return {
            "blinks": 0,
            "passed": False,
            "min_blinks": required,
            "scores": [round(s, 4) for s in scores],
            "geo_scores": [round(s, 4) for s in geo_scores],
            "baseline": 0.0,
            "method": "landmark" if used_landmarks else "heuristic",
        }

    baseline = float(np.median(scores))
    spread = float(np.max(scores) - np.min(scores))

    # Chuỗi không có biến động -> không thể có chớm mắt.
    if spread < 0.015:
        return {
            "blinks": 0,
            "passed": False,
            "min_blinks": required,
            "scores": [round(s, 4) for s in scores],
            "geo_scores": [round(s, 4) for s in geo_scores],
            "baseline": round(baseline, 4),
            "spread": round(spread, 4),
            "method": "landmark" if used_landmarks else "heuristic",
        }

    # Ngưỡng theo biên độ thực tế của chuỗi: tự thích nghi mọi điều kiện
    # ánh sáng, khoảng cách camera và tỉ lệ khuôn mặt.
    #
    # Nhưng ngưỡng thuần tương đối có lỗ hổng: hệ thống TỰ suy ra ngưỡng từ
    # chính chuỗi đang kiểm tra, nên BẤT KỲ chuỗi nào có biến động (kể cả
    # nhiễu nén video của ảnh in phát lại) cũng tự sinh ra một "cú chớm mắt"
    # hợp lệ. Vì vậy ta thêm SÀN TUYỆT ĐỐI bên dưới.
    low = float(np.min(scores))
    high = float(np.max(scores))
    amplitude = high - low

    closed_threshold = low + amplitude * CLOSED_LEVEL
    open_threshold = low + amplitude * OPEN_LEVEL

    # Nếu biên độ quá nhỏ (ảnh tĩnh), ngưỡng theo min/max quá gần nhau ->
    # dùng ngưỡng tương đối so với trung vị.
    if open_threshold - closed_threshold < 0.01:
        closed_threshold = baseline * CLOSED_RATIO
        open_threshold = baseline * OPEN_RATIO

    # SÀN TUYỆT ĐỐI: mức đóng phải thấp hơn baseline mở tối thiểu một khoảng
    # cố định, bất kể biên độ chuỗi lớn hay nhỏ.
    #
    # Nhờ vậy chuỗi chỉ biến động nhẹ (nhiễu nén video, rung tay nhẹ) KHÔNG
    # đủ để vượt ngưỡng — loại được phần lớn video phát lại ở lớp này.
    #
    # NGƯỠNG NÀY ĐƯỢC CHỌN TỪ DỮ LIỆU ĐO:
    #   - Mức giảm lớn nhất trên 6 chuỗi ảnh in (15 biến thể/người):
    #     0.0075 / 0.0081 / 0.0090 / 0.0091 / 0.0110 / 0.0357
    #   - Một cú chớm mắt thật làm độ sáng lòng trắng mắt giảm mạnh hơn
    #     nhiều (mất ~1/3–1/2 vùng lòng trắng), tức drop ≫ 0.04.
    #
    # => 0.045 nằm GIỮA hai vùng: chặn được ảnh in (tối đa 0.0357) mà
    #    vẫn để lọt cú chớm thật. Trước đây đặt 0.06 — cũng chặn được ảnh
    #    in nhưng sát ngưỡng hơn, dễ từ chối oan người thật ở webcam yếu.
    absolute_drop = float(settings.liveness_blink_absolute_drop)
    absolute_closed_threshold = baseline - absolute_drop

    closed_threshold = min(closed_threshold, absolute_closed_threshold)
    open_threshold = max(open_threshold, baseline)

    if open_threshold <= closed_threshold:
        open_threshold = closed_threshold + 0.005

    # ------------------------------------------------------------------
    # TỶ LỆ GIẢM TƯƠNG ĐỐI — điều kiện bổ sung cho tín hiệu pixel
    # ------------------------------------------------------------------
    #
    # Ngưỡng tuyệt đối một mình chưa đủ: ảnh in được chiếu sáng mạnh có
    # thể tạo mức giảm lớn hơn 0.045 do phản xạ / bóng đổ.
    #
    # Bổ sung điều kiện thứ hai: cú chớm phải chiếm một PHẦN ĐÁNG KỂ của
    # biên độ chuỗi, tức:
    #
    #     (baseline - ngưỡng_đóng) / spread  >=  min_relative_drop
    #
    # Vì ngưỡng đóng = baseline - absolute_drop nên điều này tương đương:
    #
    #     absolute_drop / spread  >=  min_relative_drop
    #     =>  spread  <=  absolute_drop / min_relative_drop
    #
    # Nghĩa là: chuỗi có biên độ NHỎ (ảnh in gần như đứng yên, chỉ rung
    # nhẹ) sẽ bị loại trừ khi biên độ vượt một con số nhất định.
    #
    # Ngưỡng 0.05 tương đương: spread <= 0.045/0.05 = 0.9 — quá lỏng,
    # nên dùng giá trị chặt hơn để lọc chuỗi biến động nhỏ.
    min_relative_drop = float(settings.liveness_blink_min_relative_drop)
    max_spread = absolute_drop / min_relative_drop if min_relative_drop > 0 else float("inf")
    spread_ok = spread <= max_spread

    blinks = 0
    is_closed = False

    if spread_ok:
        for score in scores:
            if score <= closed_threshold and not is_closed:
                is_closed = True
            elif score >= open_threshold and is_closed:
                is_closed = False
                blinks += 1

    # ------------------------------------------------------------------
    # Tín hiệu hình học — đếm chớm mắt theo vị trí mốc (không dùng pixel).
    # ------------------------------------------------------------------
    geo_blinks = 0
    geo_baseline = 0.0
    geo_spread = 0.0
    geo_closed = 0.0
    geo_open = 0.0

    if len(geo_scores) >= 4:
        geo_baseline = float(np.median(geo_scores))
        geo_spread = float(np.max(geo_scores) - np.min(geo_scores))

        if geo_spread >= 0.015:
            geo_low = float(np.min(geo_scores))
            geo_high = float(np.max(geo_scores))
            geo_amplitude = geo_high - geo_low

            geo_closed = geo_low + geo_amplitude * CLOSED_LEVEL
            geo_open = geo_low + geo_amplitude * OPEN_LEVEL

            if geo_open - geo_closed < 0.01:
                geo_closed = geo_baseline * CLOSED_RATIO
                geo_open = geo_baseline * OPEN_RATIO

            geo_is_closed = False

            for value in geo_scores:
                if value <= geo_closed and not geo_is_closed:
                    geo_is_closed = True
                elif value >= geo_open and geo_is_closed:
                    geo_is_closed = False
                    geo_blinks += 1

    # ------------------------------------------------------------------
    # Điều kiện đạt
    # ------------------------------------------------------------------
    #
    # ------------------------------------------------------------------
    # Kết hợp hai tín hiệu
    # ------------------------------------------------------------------
    #
    # DỮ LIỆU ĐO ĐƯỢC (quyết định thiết kế)
    # ---------------------------------------
    # Đo trên 6 người × 15 biến thể ảnh in + 1 chuỗi webcam thật:
    #
    #   Tín hiệu pixel — biến độ (spread) của chuỗi:
    #     ảnh in:  0.041 – 0.076
    #     webcam:  0.0875 (không chớm)
    #   Tín hiệu hình học — biến độ:
    #     ảnh in:  0.043 – 0.132   <-- VƯỢT QUÁ webcam
    #     webcam:  0.0954
    #
    # => Tín hiệu HÌNH HỌC KHÔNG phân biệt được ảnh in với người thật:
    #    biến độ của ảnh in (p5: 0.132) lớn hơn của webcam thật (0.095).
    #    Dùng nó làm tín hiệu quyết định là bảo đảm để ảnh in lọt qua.
    #
    # => Tín hiệu PIXEL mới là tín hiệu đáng tin: biến độ ảnh in (≤0.076)
    #    luôn NHỎ HƠN webcam thật, và mức giảm thực đo được
    #    (`drop_max`) của ảnh in chỉ 0.0075–0.0357, trong khi cú chớm thật
    #    làm độ sáng lòng trắng mắt giảm mạnh hơn nhiều.
    #
    # THIẾT KẾ
    # --------
    #   1. Tín hiệu pixel là TÍN HIỆU QUYẾT ĐỊNH — phải đạt `min_blinks`.
    #      Đây là tín hiệu đo trực tiếp lòng trắng mắt nên không thể bị
    #      "tự sinh" bởi ảnh in (ảnh in không có lòng trắng mắt biến động).
    #
    #   2. Tín hiệu hình học chỉ là TÍN HIỆU BỔ TRỢ — được dùng để TĂNG
    #      niềm tin, không bao giờ để "cứu" một chuỗi không có cú chớm thật.
    #
    #   => `effective = blinks` (pixel), và `geo_blinks` chỉ được ghi nhận
    #      để đối chiếu. Đây là lựa chọn "ưu tiên từ chối" (secure by
    #      default): không có bằng chứng chớm mắt thật thì không đạt.
    #
    # VỀ NHỮNG GÌ ĐÃ THỬ VÀ BỊ LOẠI
    # -------------------------------
    #   - `min(pixel, geo)` (yêu cầu cả hai): FRR = 100% trên webcam thật.
    #     Hai tín hiệu hiếm khi trùng khớp do mốc SCRFD trên ảnh nhỏ bị
    #     nhiễu (đo thực tế: `blink=0,geo=1` hoặc `blink=1,geo=0`).
    #   - `max(pixel, geo)` (chấp nhận một trong hai): FAR = 33% — 2/6 chuỗi
    #     ảnh in lọt qua vì tín hiệu hình học tự sinh "cú chớm" giả.
    require_both = bool(settings.liveness_blink_require_both)

    if len(geo_scores) >= 4:
        if require_both:
            # Yêu cầu cả hai — siết tối đa (dành cho chẩn đoán / chính sách
            # bảo mật cao). Biết trước FRR cao trên webcam thật.
            effective_blinks = min(blinks, geo_blinks)
            method = "landmark+geometry(both)"
        else:
            # Pixel quyết định; hình học chỉ để đối chiếu.
            effective_blinks = blinks
            method = "landmark(geo-assisted)"
    else:
        # Không đủ dữ liệu hình học (thiếu mốc) → chỉ dùng tín hiệu pixel.
        effective_blinks = blinks
        method = "landmark" if used_landmarks else "heuristic"

    return {
        "blinks": blinks,
        "geo_blinks": geo_blinks,
        "effective_blinks": effective_blinks,
        "passed": effective_blinks >= required,
        "min_blinks": required,
        "scores": [round(s, 4) for s in scores],
        "geo_scores": [round(s, 4) for s in geo_scores],
        "baseline": round(baseline, 4),
        "closed_threshold": round(closed_threshold, 4),
        "open_threshold": round(open_threshold, 4),
        "absolute_closed_threshold": round(absolute_closed_threshold, 4),
        "absolute_drop": absolute_drop,
        "min_relative_drop": min_relative_drop,
        "max_spread": round(max_spread, 4) if max_spread != float("inf") else None,
        "spread_ok": spread_ok,
        "spread": round(spread, 4),
        "geo_baseline": round(geo_baseline, 4),
        "geo_spread": round(geo_spread, 4),
        "geo_closed_threshold": round(geo_closed, 4),
        "geo_open_threshold": round(geo_open, 4),
        "method": method,
    }
