"""Ứng dụng FastAPI cho dịch vụ nhận diện khuôn mặt.

Dịch vụ này KHÔNG truy cập cơ sở dữ liệu. Laravel gửi ảnh/embedding qua
REST nội bộ kèm header ``X-Service-Token``; FastAPI trả kết quả kèm
``model_name`` và ``latency_ms``.

Mọi quyết định nghiệp vụ (có được điểm danh hay không) thuộc về Laravel.
"""

from __future__ import annotations

import logging
import time
from contextlib import asynccontextmanager

from fastapi import FastAPI
from fastapi.middleware.cors import CORSMiddleware

from app.api.deps import ServiceTokenMiddleware
from app.common.logging import configure_logging
from app.config import settings

configure_logging()

logger = logging.getLogger(__name__)


@asynccontextmanager
async def lifespan(app: FastAPI):
    """Nạp model một lần khi khởi động, giải phóng khi tắt."""
    from app.recognition.detector import detector

    # CANH BAO SAI: container duoc tao khi `docker/.env` chua co token →
    # `SERVICE_TOKEN` rong → moi request bi 401 INVALID_TOKEN → nguoi dung
    # khong the dang ky khuon mat. Log ngay luc khoi dong de "thay vi sua".
    if settings.service_token_required and not settings.service_token:
        logger.error(
            "SERVICE_TOKEN RONG — service se tra 401 INVALID_TOKEN cho moi "
            "request (tru /health). Hay kiem tra AI_SERVICE_TOKEN trong "
            "docker/.env va tao lai container."
        )
    else:
        logger.info("Service token da duoc cau hinh (an hinh %d ky tu).", len(settings.service_token))

    try:
        await detector.load()
        logger.info("AI service sẵn sàng. model=%s device=%s", settings.model_name, settings.device)
    except Exception:  # pragma: no cover - phu thuoc moi truong trien khai
        logger.exception("Không thể nạp model. Dịch vụ sẽ trả lỗi MODEL_NOT_READY.")

    yield

    await detector.unload()


app = FastAPI(
    title="Smart Attendance AI Service",
    description=(
        "Dịch vụ nhận diện khuôn mặt và kiểm tra liveness cho nền tảng "
        "Smart Attendance Platform."
    ),
    version="1.0.0",
    lifespan=lifespan,
    docs_url="/docs",
    openapi_url="/openapi.json",
)

# CORS chỉ cho phép origin nội bộ (hoặc tắt hoàn toàn trong production).
if settings.cors_origins:
    app.add_middleware(
        CORSMiddleware,
        allow_origins=settings.cors_origins,
        allow_credentials=False,
        allow_methods=["GET", "POST"],
        allow_headers=["Content-Type", "X-Service-Token"],
    )

app.add_middleware(ServiceTokenMiddleware)

from app.api.v1 import authenticate, detect, enroll, enroll_gesture, liveness, recognize, verify  # noqa: E402
from app.api import health  # noqa: E402

app.include_router(health.router)
app.include_router(enroll.router, prefix="/api/v1")
app.include_router(enroll_gesture.router, prefix="/api/v1")
app.include_router(recognize.router, prefix="/api/v1")
app.include_router(verify.router, prefix="/api/v1")
app.include_router(liveness.router, prefix="/api/v1")
app.include_router(authenticate.router, prefix="/api/v1")
app.include_router(detect.router, prefix="/api/v1")


@app.middleware("http")
async def add_timing_header(request, call_next):
    """Thêm header thời gian xử lý cho mọi response."""
    started = time.perf_counter()
    response = await call_next(request)
    elapsed_ms = (time.perf_counter() - started) * 1000
    response.headers["X-Process-Time-Ms"] = f"{elapsed_ms:.2f}"
    return response
