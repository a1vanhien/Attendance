"""API kiểm tra liveness độc lập."""

from __future__ import annotations

import asyncio

import numpy as np
from fastapi import APIRouter
from fastapi.responses import JSONResponse

from app.common.schemas import LivenessRequest, LivenessResetRequest
from app.liveness.pipeline import check_liveness
from app.liveness.replay import replay_cache
from app.recognition.detector import detector
from app.recognition.quality import ImageDecodeError, decode_base64_image, resize_long_edge

router = APIRouter(tags=["recognition"])


async def _detect_landmarks(
    frames: list[np.ndarray],
) -> tuple[list[list[int]], list[np.ndarray | None]]:
    """Phát hiện mặt trên từng frame để lấy bbox + mốc mắt.

    Chạy song song nhiều request qua thread pool của detector nên không chặn
    event loop. Frame không có mặt thì trả về ``None`` cho landmark.
    """
    if not detector.is_loaded:
        return [], [None] * len(frames)

    async def detect_one(frame: np.ndarray):
        try:
            faces = await detector.detect_faces_only_async(frame)
        except Exception:  # noqa: BLE001
            return None

        return faces[0] if faces else None

    results = await asyncio.gather(*(detect_one(frame) for frame in frames))

    boxes: list[list[int]] = []
    landmarks: list[np.ndarray | None] = []

    for face in results:
        if face is None:
            boxes.append([])
            landmarks.append(None)

            continue

        boxes.append([int(v) for v in face["bbox"]])
        landmarks.append(face.get("landmarks"))

    return boxes, landmarks


@router.post("/liveness")
async def liveness(payload: LivenessRequest) -> JSONResponse:
    """Kiểm tra chớm mắt + chuyển động + replay trên chuỗi frame."""
    if not payload.frames:
        return JSONResponse(
            status_code=422,
            content={
                "success": False,
                "message": "Không có frame nào được gửi.",
                "code": "NO_FRAMES",
            },
        )

    frames = []

    for encoded in payload.frames:
        try:
            frames.append(np.asarray(resize_long_edge(decode_base64_image(encoded))))
        except ImageDecodeError:
            continue

    if not frames:
        return JSONResponse(
            status_code=422,
            content={
                "success": False,
                "message": "Không giải mã được frame nào.",
                "code": "INVALID_IMAGE",
            },
        )

    boxes, landmarks = await _detect_landmarks(frames)

    # Khoá cache replay theo tổ chức + thành viên + phạm vi: hai người khác
    # nhau không đụng hash của nhau, và phiên đăng ký không vô hiệu hoá
    # phiên điểm danh của cùng một người.
    cache_key = f"org{payload.organization_id}:{payload.scope}:member{payload.member_id or 0}"

    # Chỉ những frame có mặt mới dùng được cho phân tích mắt.
    valid = [index for index, lms in enumerate(landmarks) if lms is not None]

    if valid:
        result = check_liveness(
            [frames[i] for i in valid],
            face_boxes=[boxes[i] for i in valid] or None,
            landmarks=[landmarks[i] for i in valid],
            cache_key=cache_key,
        )
    else:
        # Không tìm thấy mặt nào -> vẫn chạy pipeline (motion/replay) nhưng
        # không thể đánh giá chớm mắt.
        result = check_liveness(frames, cache_key=cache_key)

        if result["passed"]:
            result["passed"] = False
            result["reason"] = "NO_FACE_DETECTED"

    return JSONResponse(
        content={
            "success": True,
            "data": {
                "liveness_passed": result["passed"],
                "reason": result["reason"],
                "scores": result["scores"],
                "frames_analyzed": len(valid) if valid else len(frames),
            },
        }
    )


@router.post("/liveness/reset")
async def liveness_reset(payload: LivenessResetRequest) -> JSONResponse:
    """Xoá cache chống replay của một tổ chức / thành viên.

    Được gọi khi người dùng chủ động bắt đầu lại (xoá template rồi đăng ký
    mới). Nếu không xoá, phiên mới sẽ bị coi là phát lại video phiên cũ.
    """
    removed = replay_cache.clear_prefix(
        organization_id=payload.organization_id,
        member_id=payload.member_id,
        scope=payload.scope,
    )

    return JSONResponse(
        content={
            "success": True,
            "data": {"removed": removed},
        }
    )
