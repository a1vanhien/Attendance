"""Điều phối kiểm tra liveness: chớm mắt + chuyển động + chống replay."""

from __future__ import annotations

import logging

import numpy as np

from app.config import settings
from app.liveness.blink import count_blinks
from app.liveness.motion import track_motion
from app.liveness.replay import replay_cache

logger = logging.getLogger(__name__)


def check_liveness(
    frames: list[np.ndarray],
    face_boxes: list[list[int]] | None = None,
    mode: str = "strict",
    landmarks: list[np.ndarray | None] | None = None,
    cache_key: str = "default",
) -> dict:
    """Chạy toàn bộ pipeline liveness.

    Trả về dict: passed, reason, scores {blink, motion, replay}.
    """
    if not frames:
        return {
            "passed": False,
            "reason": "NO_FRAMES",
            "scores": {"blink": 0, "motion": 0.0, "replay": False},
        }

    if len(frames) > settings.liveness_max_frames:
        frames = frames[: settings.liveness_max_frames]

        if landmarks is not None:
            landmarks = landmarks[: settings.liveness_max_frames]

        if face_boxes is not None:
            face_boxes = face_boxes[: settings.liveness_max_frames]

    # 1) Chống replay / ảnh in.
    #
    # `check_sequence` băm CẢ CHUỖI frame, nên các frame giống nhau (chụp
    # liên tiếp từ camera thật) không bị coi là replay. Ngược lại, một chuỗi
    # mà mọi frame giống hệt nhau (ảnh in / video tĩnh) bị đánh dấu `static`.
    replay = replay_cache.check_sequence(frames, cache_key)

    if replay["replay_detected"]:
        return {
            "passed": False,
            "reason": "REPLAY_DETECTED",
            "scores": {
                "blink": 0,
                "motion": 0.0,
                "replay": True,
                "duplicated_frames": replay["duplicated_frames"],
            },
        }

    if replay.get("static"):
        return {
            "passed": False,
            "reason": "STATIC_IMAGE",
            "scores": {
                "blink": 0,
                "motion": 0.0,
                "replay": False,
                "distinct_frames": replay.get("distinct_frames", 0),
            },
        }

    # 2) Chớm mắt — dùng mốc khuôn mặt nếu có.
    blink = count_blinks(frames, face_boxes, landmarks)

    # 3) Chuyển động đầu
    motion = track_motion(frames)

    # Ở chế độ relaxed chỉ yêu cầu chớm mắt; chế độ strict yêu cầu cả hai.
    if mode == "relaxed":
        passed = blink["passed"]
    else:
        passed = blink["passed"] and motion["passed"]

    if passed:
        reason = "OK"
    elif not blink["passed"]:
        reason = "BLINK_NOT_DETECTED"
    else:
        reason = "MOTION_NOT_DETECTED"

    return {
        "passed": passed,
        "reason": reason,
        "mode": mode,
        "scores": {
            "blink": blink["blinks"],
            "motion": motion["motion"],
            "replay": False,
            "direction_changed": motion["direction_changed"],
            "method": blink.get("method"),
        },
    }
