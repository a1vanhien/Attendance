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
) -> dict:
    """Đếm số lần chớm mắt trong chuỗi frame.

    Args:
        frames: Chuỗi frame (đã decode).
        face_boxes: Danh sách bbox mặt tương ứng từng frame (tuỳ chọn).
        landmarks: Danh sách mốc 5 điểm tương ứng từng frame (tuỳ chọn).
    """
    if not frames:
        return {"blinks": 0, "passed": False, "scores": [], "baseline": 0.0, "method": "none"}

    scores: list[float] = []
    used_landmarks = False

    for index, frame in enumerate(frames):
        lms = landmarks[index] if landmarks and index < len(landmarks) else None

        value = eye_openness(frame, lms)

        if value is not None:
            used_landmarks = True
            scores.append(value)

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
            "scores": [round(s, 4) for s in scores],
            "baseline": round(float(np.median(scores)), 4) if scores else 0.0,
            "method": "landmark" if used_landmarks else "heuristic",
        }

    baseline = float(np.median(scores))
    spread = float(np.max(scores) - np.min(scores))

    # Chuỗi không có biến động -> không thể có chớm mắt.
    if spread < 0.015:
        return {
            "blinks": 0,
            "passed": False,
            "scores": [round(s, 4) for s in scores],
            "baseline": round(baseline, 4),
            "spread": round(spread, 4),
            "method": "landmark" if used_landmarks else "heuristic",
        }

    # Ngưỡng theo biên độ thực tế của chuỗi: tự thích nghi mọi điều kiện
    # ánh sáng, khoảng cách camera và tỉ lệ khuôn mặt.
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

    if open_threshold <= closed_threshold:
        open_threshold = closed_threshold + 0.005

    blinks = 0
    is_closed = False

    for score in scores:
        if score <= closed_threshold and not is_closed:
            is_closed = True
        elif score >= open_threshold and is_closed:
            is_closed = False
            blinks += 1

    return {
        "blinks": blinks,
        "passed": blinks >= settings.liveness_min_blinks,
        "scores": [round(s, 4) for s in scores],
        "baseline": round(baseline, 4),
        "closed_threshold": round(closed_threshold, 4),
        "open_threshold": round(open_threshold, 4),
        "spread": round(spread, 4),
        "method": "landmark" if used_landmarks else "heuristic",
    }
