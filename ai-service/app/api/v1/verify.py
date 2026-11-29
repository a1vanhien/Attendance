"""API xác minh 1-1 — so khớp ảnh với một embedding cụ thể."""

from __future__ import annotations

import time

import numpy as np
from fastapi import APIRouter
from fastapi.responses import JSONResponse

from app.common.schemas import VerifyRequest
from app.config import settings
from app.recognition.detector import detector
from app.recognition.matcher import cosine_similarity
from app.recognition.quality import (
    ImageDecodeError,
    assess_quality,
    decode_base64_image,
    resize_long_edge,
)

router = APIRouter(tags=["recognition"])


@router.post("/verify")
async def verify(payload: VerifyRequest) -> JSONResponse:
    """Xác minh ảnh có thuộc về member cụ thể hay không."""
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

    threshold = min(payload.threshold or settings.default_threshold, settings.max_threshold)

    try:
        image = decode_base64_image(payload.image)
    except ImageDecodeError as exc:
        return JSONResponse(
            status_code=422,
            content={"success": False, "message": str(exc), "code": "INVALID_IMAGE"},
        )

    image = resize_long_edge(image)

    try:
        faces = await detector.detect_async(np.asarray(image))
    except Exception:  # noqa: BLE001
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
                "data": {"verified": False},
            },
        )

    face = max(faces, key=lambda item: item["det_score"])

    quality = assess_quality(image, bbox=face["bbox"], roll=face.get("roll"))

    if not quality["ok"]:
        return JSONResponse(
            status_code=422,
            content={
                "success": False,
                "message": f"Ảnh không đạt chất lượng: {quality['reason']}",
                "code": "LOW_QUALITY",
                "data": {"verified": False, "quality_score": quality["score"], "quality": quality},
            },
        )

    similarity = cosine_similarity(
        face["embedding"], np.asarray(payload.embedding, dtype=np.float32)
    )

    verified = similarity >= threshold
    latency_ms = (time.perf_counter() - started) * 1000

    return JSONResponse(
        content={
            "success": True,
            "data": {
                "verified": verified,
                "member_id": payload.member_id,
                "similarity": round(similarity, 6),
                "threshold": threshold,
                "quality_score": quality["score"],
                "quality": quality,
                "model": settings.model_name,
                "model_version": detector.model_version,
                "latency_ms": round(latency_ms, 2),
            },
        }
    )
