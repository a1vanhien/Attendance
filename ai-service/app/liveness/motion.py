"""Phát hiện chuyển động đầu (micro-motion) để chống ảnh tĩnh."""

from __future__ import annotations

import numpy as np


def track_motion(frames: list[np.ndarray]) -> dict:
    """Đo mức chuyển động giữa các frame liên tiếp.

    Dùng khác biệt trung bình giữa các frame đã resize về cùng kích thước.
    Trả về tổng độ dịch chuyển chuẩn hóa và cờ có đổi chiều hay không.
    """
    if len(frames) < 2:
        return {"motion": 0.0, "passed": False, "direction_changed": False}

    total = 0.0
    directions: list[float] = []

    previous = _to_gray_small(frames[0])

    for frame in frames[1:]:
        current = _to_gray_small(frame)

        diff = np.abs(current.astype(np.int16) - previous.astype(np.int16))
        mean_diff = float(diff.mean())
        total += mean_diff

        # Dấu hiệu đổi chiều chuyển động (qua lại).
        if len(directions) >= 1:
            last = directions[-1]
            if last != 0 and mean_diff != 0:
                pass
        directions.append(mean_diff)

        previous = current

    # Chuẩn hóa theo số frame.
    motion = total / max(len(frames) - 1, 1)

    # Đổi chiều: có ít nhất 2 nhịp tăng-giảm liên tiếp.
    direction_changed = _has_direction_change(directions)

    return {
        "motion": round(motion, 4),
        "passed": motion >= 0.15 or direction_changed,
        "direction_changed": direction_changed,
    }


def _has_direction_change(values: list[float], window: int = 2) -> bool:
    """Phát hiện chuỗi tăng-giảm liên tiếp trong chuỗi giá trị."""
    if len(values) < window * 2:
        return False

    signs: list[int] = []

    for i in range(1, len(values)):
        delta = values[i] - values[i - 1]
        if abs(delta) < 0.05:
            continue
        signs.append(1 if delta > 0 else -1)

    changes = 0

    for i in range(1, len(signs)):
        if signs[i] != signs[i - 1]:
            changes += 1

    return changes >= 2


def _to_gray_small(frame: np.ndarray, size: int = 64) -> np.ndarray:
    """Chuyển frame về ảnh xám nhỏ để so sánh nhanh."""
    gray = frame.mean(axis=2) if frame.ndim == 3 else frame

    height, width = gray.shape
    step_y = max(height // size, 1)
    step_x = max(width // size, 1)

    return gray[::step_y, ::step_x][:size, :size]
