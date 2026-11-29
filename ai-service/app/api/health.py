"""Healthcheck của AI service."""

from __future__ import annotations

import time

from fastapi import APIRouter
from fastapi.responses import JSONResponse

from app.config import settings

router = APIRouter(tags=["health"])

_STARTED_AT = time.time()


@router.get("/health")
async def health() -> JSONResponse:
    """Trạng thái dịch vụ và model đang nạp."""
    from app.recognition.detector import detector

    return JSONResponse(
        content={
            "status": "ok" if detector.is_loaded else "degraded",
            "model": {
                "name": settings.model_name,
                "version": detector.model_version,
                "loaded": detector.is_loaded,
            },
            "device": settings.device,
            "uptime_seconds": round(time.time() - _STARTED_AT, 2),
            "latency_ms": 0,
        }
    )
