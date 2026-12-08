"""Dependency dùng chung cho API.

Xác thực bằng service token (đối xứng). Không có cơ chế đăng nhập người
dùng ở tầng AI service — Laravel là hệ thống duy nhất xác thực người dùng.
"""

from __future__ import annotations

import hmac
import logging

from fastapi import Request
from starlette.middleware.base import BaseHTTPMiddleware
from starlette.responses import JSONResponse

from app.config import settings

logger = logging.getLogger(__name__)


class ServiceTokenMiddleware(BaseHTTPMiddleware):
    """Chặn request không có ``X-Service-Token`` hợp lệ."""

    EXEMPT_PATHS = {"/health", "/docs", "/openapi.json", "/redoc"}

    async def dispatch(self, request: Request, call_next):
        if not settings.service_token_required:
            return await call_next(request)

        path = request.url.path
        if path in self.EXEMPT_PATHS or path.startswith("/docs"):
            return await call_next(request)

        # CANH BAO: container ai-service duoc tao TU TRUOC khi token duoc dat
        # trong docker/.env -> env trong container RONG -> moi request deu tra
        # 401 INVALID_TOKEN va nguoi dung khong the dang ky khuon mat.
        # Canh bao tai day giup "thay vi sua" nhanh hon la doc log.
        if not settings.service_token:
            logger.error(
                "SERVICE_TOKEN chua duoc dat (rong) — moi request se bi tu choi "
                "voi 401 INVALID_TOKEN. Hay kiem tra bien AI_SERVICE_TOKEN trong "
                "docker/.env va tao lai container: docker compose -f "
                "docker-compose.prod.yml up -d --force-recreate ai-service"
            )

        provided = request.headers.get("X-Service-Token", "")

        if not provided or not hmac.compare_digest(provided, settings.service_token):
            return JSONResponse(
                status_code=401,
                content={
                    "success": False,
                    "message": "Service token không hợp lệ.",
                    "code": "INVALID_TOKEN",
                },
            )

        return await call_next(request)


def request_metadata(request: Request) -> dict[str, str]:
    """Metadata an toàn để ghi log (không chứa dữ liệu nhạy cảm)."""
    return {
        "ip_address": request.client.host if request.client else "",
        "user_agent": request.headers.get("user-agent", "")[:255],
    }
