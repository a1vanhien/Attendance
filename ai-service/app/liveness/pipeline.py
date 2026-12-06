"""Điều phối kiểm tra liveness: chớm mắt + hình học + chống replay.

Các lớp kiểm tra (theo thứ tự rẻ → đắt, chặn sớm càng tốt):

1. **Replay / ảnh tĩnh** — chuỗi frame trùng hoặc mọi frame giống nhau.
2. **Chớm mắt** — hai tín hiệu độc lập (độ sáng lòng trắng mắt + hình học
   mốc mắt–mũi), kèm sàn tuyệt đối.
3. **Hình học khuôn mặt** — phát hiện mặt phẳng (ảnh in / video phát lại)
   qua biến động tỷ lệ giữa các mốc.

Lớp 3 là lớp CHỐNG ẢNH IN mạnh nhất: một tấm ảnh in là một mặt phẳng,
nên mọi biến động của nó đều là biến đổi affine đồng nhất → tỷ lệ giữa
các mốc không bao giờ đổi. Mặt người thật có độ sâu nên tỷ lệ đổi rõ rệt
khi nghiêng đầu hoặc đưa gần/xa.
"""

from __future__ import annotations

import logging

import numpy as np

from app.config import settings
from app.liveness.blink import count_blinks
from app.liveness.geometry import analyze_face_geometry
from app.liveness.motion import track_motion
from app.liveness.replay import replay_cache

logger = logging.getLogger(__name__)


def check_liveness(
    frames: list[np.ndarray],
    face_boxes: list[list[int]] | None = None,
    mode: str = "strict",
    landmarks: list[np.ndarray | None] | None = None,
    cache_key: str = "default",
    min_blinks: int | None = None,
    frame_timestamps: list[int] | None = None,
    timing_ok: bool = True,
) -> dict:
    """Chạy toàn bộ pipeline liveness.

    Args:
        frames: Chuỗi frame (đã decode). Phải là frame CÓ MẶT nếu muốn đo
            chớm mắt — thường thì caller đã lọc sẵn.
        face_boxes: Bbox mặt tương ứng TỪNG frame (tuỳ chọn).
        mode: ``strict`` (cần chớm mắt + hình học) | ``relaxed`` (chỉ
            cần chớm mắt).
        landmarks: Mốc 5 điểm tương ứng TỪNG frame (tuỳ chọn).
        cache_key: Khoá cache chống replay.
        min_blinks: Số lần chớm mắt tối thiểu (ghi đè mặc định settings).
        frame_timestamps: Timestamp (ms) của từng frame do client gửi kèm.
        timing_ok: Kết quả kiểm tra nhịp frame (do lớp ngoài truyền vào).

    Trả về dict: passed, reason, scores {blink, motion, replay, geometry}.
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

        if frame_timestamps is not None:
            frame_timestamps = frame_timestamps[: settings.liveness_max_frames]

    # ------------------------------------------------------------------
    # LỚP 0 — NHỊP FRAME (chặn bơm frame từ đĩa)
    # ------------------------------------------------------------------
    #
    # Nếu không kiểm tra được nhịp frame thì không phân biệt được "20 frame
    # chụp liên tục 5 giây từ camera thật" với "20 file ảnh bơm vào".
    if not timing_ok:
        return {
            "passed": False,
            "reason": "INVALID_FRAME_TIMING",
            "scores": {
                "blink": 0,
                "motion": 0.0,
                "replay": False,
                "geometry": None,
            },
        }

    # Không đủ frame có mặt → tín hiệu chớm mắt không đáng tin cậy.
    if len(frames) < settings.liveness_min_frames_with_face:
        return {
            "passed": False,
            "reason": "NO_FACE_DETECTED",
            "scores": {
                "blink": 0,
                "motion": 0.0,
                "replay": False,
                "frames_with_face": len(frames),
            },
        }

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
                "geometry": None,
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
                "geometry": None,
            },
        }

    # 2) Chớm mắt — dùng mốc khuôn mặt nếu có.
    blink = count_blinks(frames, face_boxes, landmarks, min_blinks=min_blinks)

    # 3) Chuyển động đầu (đo pixel toàn khung — bổ sung, không bắt buộc).
    motion = track_motion(frames)

    # 4) HÌNH HỌC KHUÔN MẶT — lớp chống ảnh in.
    geometry = analyze_face_geometry(
        landmarks if landmarks is not None else [],
        boxes=face_boxes,
    )

    # Ở chế độ relaxed chỉ yêu cầu chớm mắt; chế độ strict yêu cầu cả
    # chớm mắt lẫn hình học.
    if mode == "relaxed":
        passed = bool(blink["passed"])
    else:
        geometry_ok = True

        if settings.liveness_require_geometry:
            geometry_ok = bool(geometry.get("passed"))

        passed = bool(blink["passed"]) and geometry_ok

    if passed:
        reason = "OK"
    elif not blink["passed"]:
        reason = "BLINK_NOT_DETECTED"
    elif not geometry.get("passed"):
        reason = "GEOMETRY_NOT_DETECTED"
    else:
        reason = "MOTION_NOT_DETECTED"

    return {
        "passed": passed,
        "reason": reason,
        "mode": mode,
        "scores": {
            "blink": blink["blinks"],
            "blink_geometry": blink.get("geo_blinks", 0),
            "blink_effective": blink.get("effective_blinks", blink["blinks"]),
            "min_blinks": blink.get("min_blinks"),
            "motion": motion["motion"],
            "replay": False,
            "direction_changed": motion["direction_changed"],
            "method": blink.get("method"),
            "frames_analyzed": len(frames),
            "geometry": geometry,
            # ---- Chi tiết đo (để hiệu chỉnh ngưỡng theo điều kiện thật) ----
            "scores": blink.get("scores", []),
            "geo_scores": blink.get("geo_scores", []),
            "baseline": blink.get("baseline"),
            "spread": blink.get("spread"),
            "geo_baseline": blink.get("geo_baseline"),
            "geo_spread": blink.get("geo_spread"),
            "closed_threshold": blink.get("closed_threshold"),
            "open_threshold": blink.get("open_threshold"),
            "absolute_closed_threshold": blink.get("absolute_closed_threshold"),
            "absolute_drop": blink.get("absolute_drop"),
            "min_relative_drop": blink.get("min_relative_drop"),
            "max_spread": blink.get("max_spread"),
            "spread_ok": blink.get("spread_ok"),
            "geo_closed_threshold": blink.get("geo_closed_threshold"),
            "geo_open_threshold": blink.get("geo_open_threshold"),
        },
    }
