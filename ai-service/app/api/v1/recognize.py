"""API nhận diện — so khớp ảnh với danh sách embedding."""

from __future__ import annotations

import logging
import time

import numpy as np
from fastapi import APIRouter
from fastapi.responses import JSONResponse

from app.common.schemas import RecognizeRequest
from app.config import settings
from app.liveness.frames import detect_landmarks, valid_face_indices
from app.liveness.pipeline import check_liveness
from app.recognition.detector import detector
from app.recognition.matcher import match_candidates
from app.recognition.quality import (
    ImageDecodeError,
    assess_quality,
    decode_base64_image,
    resize_long_edge,
)

logger = logging.getLogger(__name__)

router = APIRouter(tags=["recognition"])


@router.post("/recognize")
async def recognize(payload: RecognizeRequest) -> JSONResponse:
    """Nhận diện khuôn mặt trong ảnh và so khớp với các template được gửi lên."""
    started = time.perf_counter()

    if not detector.is_loaded:
        return JSONResponse(
            status_code=503,
            content={
                "success": False,
                "message": "Model chưa sẵn sàng.",
                "code": "MODEL_NOT_READY",
            },
        )

    threshold = payload.threshold or settings.default_threshold
    threshold = min(threshold, settings.max_threshold)

    try:
        image = decode_base64_image(payload.image)
    except ImageDecodeError as exc:
        return JSONResponse(
            status_code=422,
            content={"success": False, "message": str(exc), "code": "INVALID_IMAGE"},
        )

    image = resize_long_edge(image)
    quality = assess_quality(image)

    if not quality["ok"]:
        return JSONResponse(
            status_code=422,
            content={
                "success": False,
                "message": f"Ảnh không đạt chất lượng: {quality['reason']}",
                "code": "LOW_QUALITY",
                "data": {"quality_score": quality["score"]},
            },
        )

    array = np.asarray(image)

    try:
        faces = await detector.detect_async(array)
    except Exception:  # noqa: BLE001
        logger.exception("Lỗi khi phát hiện khuôn mặt.")
        return JSONResponse(
            status_code=500,
            content={
                "success": False,
                "message": "Lỗi nhận diện nội bộ.",
                "code": "INTERNAL_ERROR",
            },
        )

    if not faces:
        return JSONResponse(
            status_code=422,
            content={
                "success": False,
                "message": "Không phát hiện được khuôn mặt.",
                "code": "NO_FACE_DETECTED",
                "data": {"matched": False, "reason": "NO_FACE_DETECTED"},
            },
        )

    if len(faces) > settings.max_faces:
        return JSONResponse(
            status_code=422,
            content={
                "success": False,
                "message": "Ảnh chứa nhiều khuôn mặt.",
                "code": "TOO_MANY_FACES",
                "data": {"matched": False, "reason": "TOO_MANY_FACES"},
            },
        )

    face = faces[0]

    # Khoá cache replay theo tổ chức + thành viên + phạm vi — tách biệt với
    # phiên đăng ký để cùng một người vừa đăng ký vừa điểm danh không bị
    # coi là phát lại video.
    cache_key = f"org{payload.organization_id}:checkin:member{payload.member_id or 0}"

    # Liveness
    liveness_passed = False
    liveness_detail: dict = {"passed": False, "reason": "NO_FRAMES"}

    if payload.require_liveness:
        if not payload.liveness_frames:
            return JSONResponse(
                status_code=422,
                content={
                    "success": False,
                    "message": "Thiếu dữ liệu liveness.",
                    "code": "LIVENESS_FAILED",
                    "data": {"matched": False, "reason": "LIVENESS_FAILED"},
                },
            )

        frames = []

        for encoded in payload.liveness_frames:
            try:
                frames.append(np.asarray(resize_long_edge(decode_base64_image(encoded))))
            except ImageDecodeError:
                continue

        # PHẢI detect từng frame để lấy bbox + mốc mắt KHỚP CHÍNH frame đó.
        #
        # Lỗi cũ: truyền `check_liveness(frames, [face["bbox"]])` — chỉ MỘT
        # bbox cho 20 frame. `blink.py` đọc `face_boxes[index]` nên mọi frame
        # đều đo vùng mắt theo bbox của ảnh đầu → tín hiệu sai → chớm mắt
        # không phát hiện được (false reject) hoặc phát hiện nhầm.
        boxes, landmarks = await detect_landmarks(frames)

        valid = valid_face_indices(landmarks)

        if valid:
            liveness_detail = check_liveness(
                [frames[i] for i in valid],
                face_boxes=[boxes[i] for i in valid] or None,
                landmarks=[landmarks[i] for i in valid],
                cache_key=cache_key,
            )
        else:
            liveness_detail = check_liveness(frames, cache_key=cache_key)

            if liveness_detail["passed"]:
                liveness_detail["passed"] = False
                liveness_detail["reason"] = "NO_FACE_DETECTED"

        liveness_passed = bool(liveness_detail["passed"])

        if not liveness_passed:
            latency_ms = (time.perf_counter() - started) * 1000

            return JSONResponse(
                content={
                    "success": True,
                    "data": {
                        "matched": False,
                        "member_id": None,
                        "similarity": 0.0,
                        "threshold": threshold,
                        "liveness_passed": False,
                        "quality_score": quality["score"],
                        "reason": liveness_detail["reason"],
                        "model": settings.model_name,
                        "latency_ms": round(latency_ms, 2),
                    },
                }
            )

    # So khớp
    match = match_candidates(face["embedding"], payload.candidates, threshold)

    latency_ms = (time.perf_counter() - started) * 1000

    reason = "OK" if match["matched"] else "BELOW_THRESHOLD"

    return JSONResponse(
        content={
            "success": True,
            "data": {
                **match,
                "liveness_passed": liveness_passed,
                "liveness": liveness_detail,
                "quality_score": quality["score"],
                "reason": reason,
                "model": settings.model_name,
                "latency_ms": round(latency_ms, 2),
            },
        }
    )
