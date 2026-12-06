"""Cấu hình logging dạng JSON. KHÔNG bao giờ ghi ảnh gốc vào log."""

from __future__ import annotations

import json
import logging
import os
import sys
from datetime import datetime, timezone
from pathlib import Path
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
    handlers: list[logging.Handler] = [
        logging.StreamHandler(sys.stdout),
    ]

    # Ghi thêm ra file để chẩn đoán được khi chạy nền (cửa sổ minimized →
    # stdout không thấy được). Đường dẫn lấy từ `AI_LOG_FILE`; rỗng = tắt.
    log_file = os.environ.get("AI_LOG_FILE", "").strip()

    if log_file:
        try:
            Path(log_file).parent.mkdir(parents=True, exist_ok=True)

            file_handler = logging.FileHandler(log_file, encoding="utf-8")
            file_handler.setFormatter(JsonFormatter())
            handlers.append(file_handler)
        except OSError:
            pass

    root = logging.getLogger()
    root.handlers.clear()

    for handler in handlers:
        root.addHandler(handler)

    root.setLevel(level.upper())

    # Giảm log ồn từ thư viện ngoài.
    for noisy in ("uvicorn.access", "uvicorn.error", "multipart", "PIL"):
        logging.getLogger(noisy).setLevel(logging.WARNING)
