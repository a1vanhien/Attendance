"""Cắt (crop) ảnh khuôn mặt theo chuẩn ArcFace.

InsightFace đã có sẵn hai cách cắt:

* ``norm_crop(img, kps, image_size)`` — dùng 5 mốc (2 mắt, mũi, 2 khóe miệng)
  để **căn** khuôn mặt về đúng pose chuẩn mà model ``buffalo_l`` dùng khi
  trích xuất embedding. Đây là ảnh đúng thứ đã được dùng để sinh embedding,
  nên giảng viên nhìn ảnh này sẽ thấy đúng khuôn mặt mà hệ thống đã ghi nhận.

* ``square_crop(img, bbox, size)`` — chỉ cắt vuông theo bbox, không căn pose.

Ta dùng ``norm_crop`` làm chính (ảnh chuẩn 112x112, đủ cho mọi mô hình ArcFace),
và ``square_crop`` làm phương án dự phòng khi không có mốc (chỉ có bbox).

Vì sao cần crop?
---------------
Ảnh chụp thô từ camera là **toàn khung hình** — khuôn mặt chỉ chiếm một
phần nhỏ, còn xung quanh là nền, tay, vật cản. Nếu lưu ảnh đó cho giảng
viên xác minh, giảng viên khó nhìn ra khuôn mặt thật sự. Crop chuẩn giải
quyết đúng vấn đề này.
"""

from __future__ import annotations

import base64
import io
import logging

import numpy as np
from PIL import Image

logger = logging.getLogger(__name__)

#: Kích thước ảnh chuẩn ArcFace (buffalo_l dùng 112x112).
ARCFACE_SIZE = 112

#: Kích thước ảnh crop vuông dự phòng.
SQUARE_SIZE = 224


def crop_face(
    image: Image.Image,
    bbox: list[int] | None = None,
    landmarks: np.ndarray | None = None,
) -> Image.Image | None:
    """Cắt ảnh khuôn mặt, ưu tiên căn pose chuẩn ArcFace.

    Args:
        image: Ảnh gốc (RGB).
        bbox: Bounding box ``[x1, y1, x2, y2]`` của khuôn mặt.
        landmarks: 5 mốc ``(2 mắt, mũi, 2 khóe miệng)`` nếu có.

    Returns:
        Ảnh đã crop, hoặc ``None`` nếu không crop được.
    """
    array = np.asarray(image)

    # 1. Ưu tiên norm_crop — ảnh chuẩn mà model dùng để sinh embedding.
    if landmarks is not None and np.asarray(landmarks).shape == (5, 2):
        try:
            from insightface.utils import face_align

            cropped = face_align.norm_crop(array, np.asarray(landmarks, dtype=np.float32), ARCFACE_SIZE)

            return Image.fromarray(cropped)
        except Exception:  # noqa: BLE001
            logger.warning("Không crop được theo chuẩn ArcFace — dùng square_crop.", exc_info=True)

    # 2. Dự phòng: cắt vuông theo bbox.
    if bbox is not None and len(bbox) == 4:
        try:
            from insightface.utils import face_align

            cropped = face_align.square_crop(array, np.asarray(bbox, dtype=np.float32), SQUARE_SIZE)

            return Image.fromarray(cropped)
        except Exception:  # noqa: BLE001
            logger.warning("Không crop vuông được từ bbox.", exc_info=True)

    return None


def encode_jpeg(image: Image.Image, quality: int = 88) -> str:
    """Mã hoá ảnh thành base64 JPEG (bỏ tiền tố data URI)."""
    buffer = io.BytesIO()

    image.convert("RGB").save(buffer, format="JPEG", quality=quality)

    return base64.b64encode(buffer.getvalue()).decode("ascii")
