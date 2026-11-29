"""Chấm chất lượng ảnh khuôn mặt.

Kiểm tra gồm **hard gate** (chặn tuyệt đối) và **trục có trọng số** (cộng
điểm, so với `min_quality_score`).

**Hard gate** — lỗi khiến ảnh không thể dùng để trích xuất đặc trưng:

| Điều kiện                          | Ngưỡng      | Lý do                                    |
|------------------------------------|-------------|------------------------------------------|
| Phương sai Laplacian (độ nét)      | >= 5.0      | Ảnh mờ -> đặc trưng không đáng tin       |
| Cạnh nhỏ nhất của bbox mặt (px)     | >= 80       | Mặt quá nhỏ -> embedding không ổn định   |
| Tỷ lệ diện tích bbox/ảnh           | <= 0.90     | Mặt chiếm gần hết khung -> camera quá sát|
| Góc nghiêng đầu (độ)                | <= 30       | Nghiêng nhiều -> căn mặt sai lệch        |

**Trục có trọng số**:

| Trục                    | Cách đo                    | Trọng số |
|-------------------------|----------------------------|----------|
| Ánh sáng                | Trung bình pixel (grayscale)| 0.30     |
| Độ tương phản           | Độ lệch chuẩn pixel       | 0.20     |
| Kích thước ảnh          | Cạnh dài >= 200 px        | 0.20     |
| Kích thước mặt          | Cạnh nhỏ bbox >= 80 px     | 0.15     |
| Che khuất                | bbox/ảnh <= 0.90          | 0.15     |
| Góc nghiêng đầu         | <= 30 độ                   | 0.10     |

Ngưỡng `blur_threshold` được hiệu chỉnh theo ảnh đã resize về 640px: ảnh
chụp mặt rõ nét đo được 7–20, ảnh nhoè (GaussianBlur(2)) rơi về ~3.
"""

from __future__ import annotations

import base64
import binascii
import io

import numpy as np
from PIL import Image, ImageOps

from app.config import settings


class ImageDecodeError(ValueError):
    """Ảnh không giải mã được."""


class ImageQualityError(ValueError):
    """Ảnh không đạt chất lượng tối thiểu."""

    def __init__(self, message: str, score: float = 0.0, reason: str = "LOW_QUALITY"):
        super().__init__(message)
        self.score = score
        self.reason = reason


def decode_base64_image(payload: str) -> Image.Image:
    """Giải mã chuỗi base64 thành ảnh RGB."""
    if not payload:
        raise ImageDecodeError("Ảnh rỗng.")

    # Bỏ tiền tố data URI nếu có.
    if payload.startswith("data:"):
        _, _, payload = payload.partition(",")
        payload = payload.strip()

    try:
        raw = base64.b64decode(payload, validate=False)
    except (binascii.Error, ValueError) as exc:
        raise ImageDecodeError("Ảnh base64 không hợp lệ.") from exc

    if not raw:
        raise ImageDecodeError("Ảnh rỗng sau khi giải mã.")

    if len(raw) > settings.max_upload_bytes:
        raise ImageDecodeError("Kích thước ảnh vượt quá giới hạn cho phép.")

    try:
        image = Image.open(io.BytesIO(raw))
        image.load()
    except Exception as exc:  # noqa: BLE001
        raise ImageDecodeError("Không thể đọc nội dung ảnh.") from exc

    return ImageOps.exif_transpose(image).convert("RGB")


def resize_long_edge(image: Image.Image, size: int = settings.resize_long_edge) -> Image.Image:
    """Thu nhỏ ảnh theo cạnh dài, giữ nguyên tỷ lệ."""
    width, height = image.size
    longest = max(width, height)

    if longest <= size:
        return image

    ratio = size / longest

    return image.resize((int(width * ratio), int(height * ratio)), Image.LANCZOS)


def laplacian_variance(gray: np.ndarray) -> float:
    """Đo độ mờ bằng phương sai Laplacian."""
    height, width = gray.shape

    if height < 3 or width < 3:
        return 0.0

    # Tích phân rời rạch (tương đương cv2.Laplacian) không cần OpenCV.
    padded = gray.astype(np.float32)

    laplacian = (
        padded[:-2, 1:-1]
        + padded[2:, 1:-1]
        + padded[1:-1, :-2]
        + padded[1:-1, 2:]
        - 4 * padded[1:-1, 1:-1]
    )

    return float(laplacian.var())


def assess_quality(
    image: Image.Image,
    bbox: list[int] | None = None,
    roll: float | None = None,
) -> dict[str, float | bool | str]:
    """Chấm chất lượng ảnh trước khi nhận diện.

    Args:
        image: Ảnh đã resize.
        bbox: Bounding box khuôn mặt ``[x1, y1, x2, y2]`` (tuỳ chọn).
        roll: Góc nghiêng đầu (độ) nếu có (tuỳ chọn).

    Returns:
        Dict gồm: score, blur, brightness, contrast, face_size, ok, reason.
    """
    gray = np.asarray(image.convert("L"), dtype=np.float32)

    blur = laplacian_variance(gray)
    brightness = float(gray.mean())
    contrast = float(gray.std())

    face_size = 0.0
    area_ratio = 0.0

    if bbox is not None and len(bbox) == 4:
        width = float(bbox[2] - bbox[0])
        height = float(bbox[3] - bbox[1])
        face_size = min(width, height)

        # Che khuất mặt: bbox chiếm gần hết ảnh -> camera quá sát.
        area_ratio = (width * height) / max(image.size[0] * image.size[1], 1)

    base: dict[str, float | bool | str] = {
        "blur": round(blur, 2),
        "brightness": round(brightness, 2),
        "contrast": round(contrast, 2),
        "face_size": round(face_size, 2),
        "area_ratio": round(area_ratio, 2),
    }

    # --- Hard gate ---
    if blur < settings.blur_threshold:
        return {**base, "score": 0.0, "ok": False, "reason": "Ảnh bị mờ"}

    if face_size and face_size < settings.min_face_size_px:
        return {
            **base,
            "score": 0.0,
            "ok": False,
            "reason": "Khuôn mặt quá nhỏ — hãy đứng gần hơn",
        }

    if area_ratio > 0.9:
        return {
            **base,
            "score": 0.0,
            "ok": False,
            "reason": "Khuôn mặt chiếm gần hết khung hình — hãy lùi ra xa",
        }

    if roll is not None and abs(float(roll)) > 30.0:
        return {
            **base,
            "score": 0.0,
            "ok": False,
            "reason": "Đầu nghiêng quá nhiều — hãy nhìn thẳng",
        }

    # --- Trục có trọng số ---
    checks: list[tuple[bool, float, str]] = [
        (40 <= brightness <= 220, 0.30, "Ánh sáng không phù hợp"),
        (contrast >= 18, 0.20, "Độ tương phản thấp"),
        (max(image.size) >= 200, 0.20, "Kích thước ảnh quá nhỏ"),
    ]

    if bbox is not None and len(bbox) == 4:
        checks.append((face_size >= settings.min_face_size_px, 0.15, "Khuôn mặt quá nhỏ"))
        checks.append((area_ratio <= 0.9, 0.15, "Khuôn mặt che khuất"))

    if roll is not None:
        checks.append((abs(float(roll)) <= 30.0, 0.10, "Đầu nghiêng quá nhiều"))

    score = 0.0
    reasons: list[str] = []

    for passed, weight, reason in checks:
        if passed:
            score += weight
        else:
            reasons.append(reason)

    ok = score >= settings.min_quality_score

    return {
        **base,
        "score": round(score, 4),
        "ok": ok,
        "reason": "" if ok else "; ".join(reasons),
    }
