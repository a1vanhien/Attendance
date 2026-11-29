"""Cấu hình logging dạng JSON. KHÔNG bao giờ ghi ảnh gốc vào log."""

from __future__ import annotations

import json
import logging
import sys
from datetime import datetime, timezone
from typing import Any


class JsonFormatter(logging.Formatter):
    """Định dạng log dạng JSON để thu thập tập trung."""

    def format(self, record: logging.LogRecord) -> str:
        payload: dict[str, Any] = {
            "ts": datetime.now(timezone.utc).isoformat(),
            "level": record.levelname,
            "logger": record.name,
            "message": record.getMessage(),
        }

        if record.exc_info:
            payload["exception"] = self.formatException(record.exc_info)

        # Gộp các trường bổ sung do caller truyền qua `extra=`.
        for key, value in record.__dict__.items():
            if key not in logging.LogRecord("", 0, "", 0, "", (), None).__dict__:
                if key.startswith("_"):
                    continue
                payload[key] = value

        return json.dumps(payload, ensure_ascii=False, default=str)


def configure_logging(level: str = "INFO") -> None:
    """Thiết lập root logger dùng JSON formatter."""
    handler = logging.StreamHandler(sys.stdout)
    handler.setFormatter(JsonFormatter())

    root = logging.getLogger()
    root.handlers.clear()
    root.addHandler(handler)
    root.setLevel(level.upper())

    # Giảm log ồn từ thư viện ngoài.
    for noisy in ("uvicorn.access", "uvicorn.error", "multipart", "PIL"):
        logging.getLogger(noisy).setLevel(logging.WARNING)
