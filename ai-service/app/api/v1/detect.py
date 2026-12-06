"""API phát hiện khuôn mặt — chỉ trả về bbox, KHÔNG trích xuất embedding.

MỤC ĐÍCH
────────
Frontend cần biết chính xác vị trí khuôn mặt TRONG THỜI GIAN THỰC để
đưa ra hướng dẫn "hãy đưa mặt vào giữa khung hình" một cách chính xác.

Bộ dò da (YCbCr) chạy được hoàn toàn ở trình duyệt nhưng RẤT KHÔNG CHÍNH
XÁC khi nền có tông màu da (tường ấm, gỗ, ánh sáng vàng) — lúc đó vùng da
phủ gần hết khung hình và hộp bao ước lượng bị lệch hàng trăm pixel.

Detector SCRFD (buffalo_l) đã nạp sẵn trong AI service cho ra bbox chính
xác. Endpoint này chỉ chạy detector (bỏ qua bước trích xuất embedding) nên
rất nhanh (~15-40ms) — đủ để gọi liên tục mỗi 200-300ms từ trình duyệt.

BẢO MẬT
-------
Endpoint KHÔNG để lộ embedding hay thông tin sinh trắc học — chỉ trả về
hình chữ nhật bao quanh mặt, 5 mốc SCRFD và số đo góc quay. Việc so khớp
1-1 vẫn nằm trong ``/authenticate`` (có liveness + kiểm tra hạn mức ở tầng
Laravel).

Ngoài bbox, endpoint còn trả:
  - ``landmarks``: 5 mốc SCRFD (mắt trái, mắt phải, mũi, 2 khóe miệng),
  - ``pose``: ``yaw_ratio`` / ``pitch_ratio`` / ``nose_offset_y`` — các số đo
    góc quay đã chuẩn hoá theo khoảng cách mặt.

Nhờ ``pose``, frontend có thể biết người dùng ĐÃ QUAY ĐÚNG HƯỚNG chưa để
chụp ảnh ngay khi đạt — thay vì chờ hết bộ đếm thời gian.
"""

from __future__ import annotations

import logging
import time

import numpy as np
from fastapi import APIRouter
from fastapi.responses import JSONResponse

from app.common.schemas import DetectRequest
from app.config import settings
from app.liveness.gesture import measure_pose
from app.recognition.detector import detector
from app.recognition.quality import (
    ImageDecodeError,
    decode_base64_image,
    resize_long_edge,
)

logger = logging.getLogger(__name__)

router = APIRouter(tags=["recognition"])


@router.post("/detect")
async def detect(payload: DetectRequest) -> JSONResponse:
    """Trả về hộp bao khuôn mặt (bbox) trong ảnh, không trích xuất embedding."""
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
        # Chỉ chạy DETECTOR — không trích xuất embedding.
        #
        # Endpoint này được frontend gọi liên tục mỗi 200-300ms để định vị
        # khuôn mặt. Module ``recognition`` (ArcFace) tốn ~93 ms và hoàn toàn
        # không cần thiết ở đây → bỏ đi giúp mỗi lần gọi nhanh hơn ~5×.
        faces = await detector.detect_faces_only_async(array)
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

    latency_ms = (time.perf_counter() - started) * 1000

    height, width = array.shape[:2]

    if not faces:
        return JSONResponse(
            content={
                "success": True,
                "data": {
                    "detected": False,
                    "faces": [],
                    "image_width": width,
                    "image_height": height,
                    "latency_ms": round(latency_ms, 2),
                },
            }
        )

    results = []

    for face in faces:
        x1, y1, x2, y2 = face["bbox"]

        entry = {
            "bbox": {
                "x": int(x1),
                "y": int(y1),
                "width": int(x2 - x1),
                "height": int(y2 - y1),
            },
            "score": round(float(face.get("det_score") or 0.0), 4),
        }

        # --------------------------------------------------------------
        # Mốc 5 điểm + số đo góc quay
        # --------------------------------------------------------------
        #
        # Frontend cần biết người dùng ĐÃ QUAY ĐÚNG HƯỚNG chưa để chụp ảnh
        # ngay khi đạt — thay vì chờ hết bộ đếm thời gian. Vì vậy endpoint
        # này trả kèm 5 mốc SCRFD (2 mắt, mũi, 2 khóe miệng) và các số đo
        # hình học đã chuẩn hoá (`yaw_ratio`, `pitch_ratio`).
        #
        # KHÔNG trả embedding — endpoint này vẫn chỉ là "định vị + đo hướng".
        landmarks = face.get("landmarks")

        if landmarks is not None and len(landmarks) >= 5:
            entry["landmarks"] = [
                {"x": float(p[0]), "y": float(p[1])} for p in landmarks[:5]
            ]

            pose = measure_pose(landmarks)

            if pose is not None:
                entry["pose"] = {
                    "yaw_ratio": round(float(pose["yaw_ratio"]), 4),
                    "pitch_ratio": (
                        round(float(pose["pitch_ratio"]), 4)
                        if pose.get("pitch_ratio") is not None
                        else None
                    ),
                    "nose_offset_y": round(float(pose["nose_offset_y"]), 4),
                }

        results.append(entry)

    return JSONResponse(
        content={
            "success": True,
            "data": {
                "detected": True,
                "faces": results,
                "image_width": width,
                "image_height": height,
                "model": settings.model_name,
                "latency_ms": round(latency_ms, 2),
            },
        }
    )
