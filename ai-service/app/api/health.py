"""Healthcheck của AI service.

Ngoài trạng thái "sống / chết", endpoint này còn báo **suy giảm hiệu năng**.

VÌ SAO CẦN
-----------
ONNX Runtime giữ trạng thái (arena bộ nhớ, cache của session) trong bộ nhớ
tiến trình suốt vòng đời. Sau thời gian chạy dài, hiệu năng suy giảm mạnh
mà không có lỗi nào được ghi nhận.

Đo thực tế trên máy này (model ``buffalo_l``, CPU 12 luồng):

| Thời điểm                        | 20 frame liveness |
|----------------------------------|-------------------|
| Mới khởi động                    | 411 ms            |
| Sau 1.5 giờ chạy liên tục        | 1.881 ms (**4.5× chậm hơn**) |

Ba instance cùng chạy đúng lệnh `uvicorn --workers 1` cho kết quả **giống
hệt nhau** khi đều mới khởi động → đây là thuộc tính của tiến trình, không
phải của code hay của máy.

LƯU Ý: nguyên nhân gốc **chưa xác định chính xác**. Đã loại bỏ giả thuyết
"arena bộ nhớ ONNX phình theo kích thước ảnh" (thử 72 request với 40 kích
thước ảnh khác nhau — latency không suy giảm) và giả thuyết "tích luỹ Session
của ``SCRFD._ResolutionSessionPool``" (số Session ổn định ở mức 2). Xem
``docs/performance-optimization.md`` mục 7.

Vì vậy cơ chế dưới đây đo **hiệu năng thực tế** thay vì đoán nguyên nhân —
nó vẫn là biện pháp bảo vệ cần thiết.

Cơ chế phát hiện
----------------
``Detector`` giữ trung vị độ trễ detect của các request gần đây. Khi trung
vị này vượt ngưỡng (baseline × hệ số, hoặc baseline + ngưỡng tuyệt đối),
``/health`` trả ``status="degraded"``. Lớp vận hành (script vận hành hoặc
supervisor) đọc trạng thái này để khởi động lại tiến trình.

Lưu ý: ``/health`` không tự động đo (sẽ tốn thời gian mỗi lần gọi) — nó
chỉ đọc số đo đã gom trong lúc phục vụ request thật.
"""

from __future__ import annotations

import time

from fastapi import APIRouter
from fastapi.responses import JSONResponse

from app.config import settings

router = APIRouter(tags=["health"])

_STARTED_AT = time.time()


@router.get("/health")
async def health() -> JSONResponse:
    """Trạng thái dịch vụ, model đang nạp và mức độ suy giảm hiệu năng."""
    from app.recognition.detector import detector

    loaded = detector.is_loaded
    degraded = detector.is_degraded

    if not loaded:
        status = "degraded"
    elif degraded:
        status = "degraded"
    else:
        status = "ok"

    baseline = detector.baseline_detect_ms
    current = detector.current_detect_ms

    # Hệ số chậm so với lúc khởi động — 1.0 là bình thường.
    slowdown = None

    if baseline and current:
        slowdown = round(current / baseline, 2)

    return JSONResponse(
        content={
            "status": status,
            "model": {
                "name": settings.model_name,
                "version": detector.model_version,
                "loaded": loaded,
            },
            "device": settings.device,
            "uptime_seconds": round(time.time() - _STARTED_AT, 2),
            # Độ trễ detect gần đây (ms) — để lớp vận hành theo dõi.
            "latency_ms": current,
            "performance": {
                "degraded": degraded,
                "baseline_detect_ms": baseline,
                "current_detect_ms": current,
                "slowdown_factor": slowdown,
                # Số kích thước ảnh mà ONNX Runtime đang giữ Session.
                # Với cấu hình hiện tại chỉ có 2 (ảnh chính + frame liveness).
                "ort_session_sizes": [list(size) for size in detector.resolution_session_sizes],
            },
        }
    )
