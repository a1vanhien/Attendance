"""Giải mã chuỗi frame liveness — hỗ trợ cả format cũ (str) lẫn mới (dict).

Format mới: ``{"image": "<base64>", "t": 1733000000123}``.
Format cũ: ``"<base64>"`` — vẫn chấp nhận để tương thích ngược, nhưng khi
đó KHÔNG có timestamp → lớp kiểm tra nhịp frame sẽ báo thiếu.

Ngoài ra còn hỗ trợ trường ``direction`` (``up``/``down``/``left``/``right``)
cho lớp thử thách QUAY HƯỚNG — mỗi ảnh chụp riêng cho một hướng.
"""

from __future__ import annotations

import numpy as np

from app.common.schemas import GestureFrame, LivenessFrame
from app.recognition.quality import ImageDecodeError, decode_base64_image, resize_long_edge


def _extract_direction(raw) -> str | None:
    """Lấy nhãn hướng quay từ phần tử thô (nếu có)."""
    if isinstance(raw, (GestureFrame, LivenessFrame)):
        return raw.direction

    if isinstance(raw, dict):
        value = raw.get("direction")

        return str(value) if value else None

    return None


def normalize_frames(raw_frames: list) -> tuple[list[str], list[int], list[str | None]]:
    """Tách chuỗi frame thành (base64, timestamp, hướng).

    Args:
        raw_frames: Danh sách phần tử thô từ request — mỗi phần tử là
            ``str`` (format cũ) hoặc ``LivenessFrame`` / ``GestureFrame`` /
            ``dict`` (format mới).

    Returns:
        ``(images, timestamps, directions)`` — ``timestamps[i]`` là ``None``
        nếu frame ``i`` không kèm timestamp; ``directions[i]`` là ``None``
        nếu frame không kèm nhãn hướng (lớp thử thách quay hướng).
    """
    images: list[str] = []
    timestamps: list[int | None] = []
    directions: list[str | None] = []

    for raw in raw_frames:
        if isinstance(raw, (GestureFrame, LivenessFrame)):
            images.append(raw.image)
            timestamps.append(raw.t)
            directions.append(raw.direction)

            continue

        if isinstance(raw, dict):
            images.append(str(raw.get("image", "")))
            timestamps.append(raw.get("t"))
            directions.append(_extract_direction(raw))

            continue

        images.append(str(raw))
        timestamps.append(None)
        directions.append(None)

    return images, timestamps, directions


def decode_frames(
    raw_frames: list,
    max_frames: int | None = None,
) -> tuple[list[np.ndarray], list[int | None], list[str | None]]:
    """Giải mã chuỗi frame thành mảng numpy + timestamp + hướng tương ứng.

    Frame không giải mã được bị bỏ qua (đồng thời bỏ luôn timestamp và hướng
    của nó).
    """
    images, timestamps, directions = normalize_frames(raw_frames)

    frames: list[np.ndarray] = []
    stamps: list[int | None] = []
    labels: list[str | None] = []

    for image, stamp, direction in zip(images, timestamps, directions):
        try:
            frames.append(np.asarray(resize_long_edge(decode_base64_image(image))))
            stamps.append(stamp)
            labels.append(direction)
        except ImageDecodeError:
            continue

        if max_frames is not None and len(frames) >= max_frames:
            break

    return frames, stamps, labels
