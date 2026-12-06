"""API đăng ký khuôn mặt — trích xuất embedding cho Laravel lưu trữ."""

from __future__ import annotations

import logging
import time

import numpy as np
from fastapi import APIRouter, Request
from fastapi.responses import JSONResponse

from app.common.schemas import EnrollRequest
from app.config import settings
from app.liveness.decode import decode_frames
from app.liveness.frames import check_frame_timing, detect_landmarks, valid_face_indices
from app.liveness.pipeline import check_liveness
from app.liveness.session import nonce_store
from app.recognition.crop import crop_face, encode_jpeg
from app.recognition.detector import detector
from app.recognition.quality import (
    ImageDecodeError,
    assess_quality,
    decode_base64_image,
    resize_long_edge,
)

logger = logging.getLogger(__name__)

router = APIRouter(tags=["recognition"])


@router.post("/enroll")
async def enroll(payload: EnrollRequest, request: Request) -> JSONResponse:
    """Nhận ảnh khuôn mặt, trả về embedding để Laravel mã hóa & lưu trữ."""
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

    try:
        image = decode_base64_image(payload.image)
    except ImageDecodeError as exc:
        return JSONResponse(
            status_code=422,
            content={"success": False, "message": str(exc), "code": "INVALID_IMAGE"},
        )

    image = resize_long_edge(image)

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
                "message": "Không phát hiện được khuôn mặt trong ảnh.",
                "code": "NO_FACE_DETECTED",
            },
        )

    if len(faces) > settings.max_faces:
        return JSONResponse(
            status_code=422,
            content={
                "success": False,
                "message": "Ảnh chứa nhiều khuôn mặt, vui lòng chụp riêng.",
                "code": "TOO_MANY_FACES",
            },
        )

    face = faces[0]

    # Chấm chất lượng SAU khi có bbox — cần kích thước mặt & góc nghiêng.
    quality = assess_quality(image, bbox=face["bbox"], roll=face.get("roll"))

    if not quality["ok"]:
        return JSONResponse(
            status_code=422,
            content={
                "success": False,
                "message": f"Ảnh không đạt chất lượng: {quality['reason']}",
                "code": "LOW_QUALITY",
                "data": {"quality_score": quality["score"], "quality": quality},
            },
        )

    # Liveness nếu client gửi kèm chuỗi frame.
    liveness_passed = False
    liveness_detail: dict = {"passed": False, "reason": "NO_FRAMES"}

    # Khoá cache replay riêng cho lúc đăng ký, tách khỏi lúc điểm danh.
    cache_key = f"org{payload.organization_id}:enroll{payload.member_id}"

    if payload.liveness_frames:
        # Nonce: bắt buộc nếu bật.
        if settings.liveness_require_nonce and not nonce_store.consume(payload.liveness_nonce):
            liveness_detail = {
                "passed": False,
                "reason": "INVALID_LIVENESS_SESSION",
                "scores": {},
            }
        else:
            frames, timestamps, _colors = decode_frames(
                payload.liveness_frames,
                max_frames=settings.liveness_max_frames,
            )

            if frames:
                # Phát hiện mặt trên từng frame liveness để lấy mốc mắt — cần cho
                # phát hiện chớm mắt chính xác.
                #
                # PHẢI detect TỪNG frame: bbox + mốc của frame i phải khớp với
                # frame i. Dùng chung helper với `/liveness` & `/authenticate` để
                # ba nơi không lệch nhau.
                boxes, landmarks = await detect_landmarks(frames)

                valid = valid_face_indices(landmarks)

                timing_ok, timing_reason = check_frame_timing(timestamps)

                if valid:
                    liveness_detail = check_liveness(
                        [frames[i] for i in valid],
                        face_boxes=[boxes[i] for i in valid] or None,
                        landmarks=[landmarks[i] for i in valid],
                        cache_key=cache_key,
                        frame_timestamps=[timestamps[i] for i in valid] if timestamps else None,
                        timing_ok=timing_ok,
                    )
                else:
                    liveness_detail = check_liveness(
                        frames,
                        cache_key=cache_key,
                        frame_timestamps=timestamps,
                        timing_ok=timing_ok,
                    )

                liveness_detail["timing_ok"] = timing_ok
                liveness_detail["timing_reason"] = timing_reason

            liveness_passed = bool(liveness_detail["passed"])

    latency_ms = (time.perf_counter() - started) * 1000

    # Cắt ảnh chuẩn ArcFace để Laravel lưu lại cho giảng viên xác minh.
    #
    # Ảnh chụp thô từ camera là toàn khung hình (mặt nhỏ, nền, tay che...).
    # Giảng viên cần nhìn thấy ĐÚNG khuôn mặt mà hệ thống đã sinh embedding
    # từ đó — nên ta cắt bằng chính 5 mốc mà detector vừa trả về.
    cropped_b64 = ""
    crop_error = ""

    try:
        cropped = crop_face(image, bbox=face["bbox"], landmarks=face.get("landmarks"))

        if cropped is not None:
            cropped_b64 = encode_jpeg(cropped)
        else:
            crop_error = "Không tìm được khuôn mặt để cắt ảnh."
    except Exception as exc:  # noqa: BLE001
        crop_error = str(exc)
        logger.warning("Lỗi khi cắt ảnh khuôn mặt.", exc_info=True)

    return JSONResponse(
        content={
            "success": True,
            "data": {
                "embedding": [float(v) for v in face["embedding"]],
                "embedding_size": int(face["embedding"].shape[0]),
                "detected": True,
                "quality_score": quality["score"],
                "quality": quality,
                "liveness_passed": liveness_passed,
                "liveness": liveness_detail,
                "bbox": face["bbox"],
                # Ảnh khuôn mặt đã cắt chuẩn (base64 JPEG, không có data URI).
                "cropped_image": cropped_b64,
                "crop_error": crop_error,
                "model": settings.model_name,
                "model_version": detector.model_version,
                "latency_ms": round(latency_ms, 2),
                "detect_ms": face.get("detect_ms"),
            },
        }
    )
