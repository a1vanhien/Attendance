"""Cấp và kiểm tra nonce cho phiên liveness + kiểm tra nhịp frame.

VÌ SAO CẦN NONCE
----------------
Nếu không có nonce, kẻ tấn công có thể ghi lại một chuỗi frame hợp lệ rồi
gửi lại đi ghi lại. Cache chống replay chỉ nhớ trong bộ nhớ (và bị xoá khi
service restart) nên không đủ.

Nonce là một mã ngẫu nhiên do server cấp TRƯỚC khi bắt đầu quay. Mỗi phiên
liveness đều phải có nonce hợp lệ, chưa dùng, còn trong thời gian sống.
Khi nonce đã dùng một lần thì bị tiêu thụ — không dùng lại được.

VÌ SAO CẦN NHỊP FRAME
---------------------
Client phải gửi kèm timestamp của từng frame. Nhờ vậy server biết được:

- Các frame đến từ một phiên quay LIÊN TỤC (khoảng cách 80-800ms).
- Chuỗi không phải do bơm nhanh từ đĩa (tất cả frame cùng timestamp).
- Chuỗi không quá dài (tránh gửi 30 frame trong 1 giây).

Timestamp chỉ là thông tin phía CLIENT nên có thể bị giả mạo — nhưng kẻ
tấn công cần phải viết được client hoặc có script tự do. Với client web,
đây vẫn là một rào chắn có giá trị (chống replay thuần bằng HTTP).
"""

from __future__ import annotations

import json
import os
import secrets
import threading
import time
from collections import OrderedDict
from pathlib import Path

from app.config import settings


def _nonce_path() -> Path | None:
    """Đường dẫn file lưu nonce (None nếu không bật)."""
    raw = getattr(settings, "liveness_nonce_path", "") or ""

    if not raw:
        return None

    path = Path(raw)

    try:
        path.parent.mkdir(parents=True, exist_ok=True)
    except OSError:
        return None

    return path


class NonceStore:
    """Lưu nonce đã cấp, đánh dấu đã dùng, tự dọn theo TTL.

    Nonce được ghi xuống đĩa (JSONL append-only) để KHÔNG mất khi AI service
    restart. Nếu không, mỗi lần restart là mất hết nonce đã cấp → mọi phiên
    liveness đang dở của người dùng đều bị từ chối với
    ``INVALID_LIVENESS_SESSION``.
    """

    def __init__(self, ttl_seconds: int = 600, max_size: int = 4096) -> None:
        # nonce -> (timestamp, used)
        self._entries: OrderedDict[str, tuple[float, bool]] = OrderedDict()
        self._ttl = ttl_seconds
        self._max_size = max_size
        self._lock = threading.Lock()
        self._path = _nonce_path()
        self._loaded = False

    # ------------------------------------------------------------------
    # Lưu trữ bền vững
    # ------------------------------------------------------------------

    def _load_from_disk(self) -> None:
        """Nạp nonce từ đĩa (bỏ qua lỗi — best-effort)."""
        if self._loaded:
            return

        self._loaded = True

        if not self._path or not self._path.exists():
            return

        now = time.time()
        loaded: list[tuple[str, tuple[float, bool]]] = []

        try:
            with self._path.open("r", encoding="utf-8") as handle:
                for line in handle:
                    line = line.strip()

                    if not line:
                        continue

                    try:
                        record = json.loads(line)
                        nonce = str(record["n"])
                        ts = float(record["ts"])
                        used = bool(record.get("u", False))
                    except (KeyError, TypeError, ValueError):
                        continue

                    if now - ts > self._ttl:
                        continue

                    loaded.append((nonce, (ts, used)))
        except OSError:
            return

        for nonce, entry in loaded[-self._max_size :]:
            self._entries[nonce] = entry

    def _flush_to_disk(self) -> None:
        """Ghi lại toàn bộ nonce xuống đĩa (ghi đè, nguyên tử)."""
        if not self._path:
            return

        tmp = self._path.with_suffix(self._path.suffix + ".tmp")

        try:
            with tmp.open("w", encoding="utf-8") as handle:
                for nonce, (ts, used) in self._entries.items():
                    handle.write(
                        json.dumps(
                            {"n": nonce, "ts": ts, "u": used},
                            separators=(",", ":"),
                        )
                        + "\n"
                    )

            os.replace(tmp, self._path)
        except OSError:
            try:
                tmp.unlink(missing_ok=True)
            except OSError:
                pass

    def issue(self) -> str:
        """Cấp một nonce mới."""
        nonce = secrets.token_urlsafe(24)

        with self._lock:
            self._load_from_disk()
            self._prune()
            self._entries[nonce] = (time.time(), False)
            self._flush_to_disk()

        return nonce

    def consume(self, nonce: str | None) -> bool:
        """Kiểm tra & đánh dấu nonce đã dùng. Trả về True nếu hợp lệ."""
        if not nonce:
            return False

        with self._lock:
            self._load_from_disk()
            self._prune()

            entry = self._entries.get(nonce)

            if entry is None:
                return False

            issued_at, used = entry

            if used:
                return False

            if time.time() - issued_at > self._ttl:
                self._entries.pop(nonce, None)
                self._flush_to_disk()

                return False

            self._entries[nonce] = (issued_at, True)
            self._entries.move_to_end(nonce)
            self._flush_to_disk()

            return True

    def _prune(self) -> None:
        now = time.time()

        expired = [key for key, (ts, _) in self._entries.items() if now - ts > self._ttl]

        for key in expired:
            self._entries.pop(key, None)

        while len(self._entries) > self._max_size:
            self._entries.popitem(last=False)


def validate_frame_timing(
    timestamps: list[int] | None,
    min_frames: int,
    max_gap_ms: int,
    min_gap_ms: int,
    tolerance_ms: int,
) -> tuple[bool, str]:
    """Kiểm tra nhịp của chuỗi frame.

    Args:
        timestamps: Timestamp (ms, epoch) của từng frame — theo thứ tự.
        min_frames: Số frame tối thiểu.
        max_gap_ms: Khoảng cách tối đa giữa 2 frame liên tiếp.
        min_gap_ms: Khoảng cách tối thiểu giữa 2 frame liên tiếp.
        tolerance_ms: Dung sai cho timestamp quá khứ / tương lai.

    Returns:
        ``(ok, reason)`` — ``reason`` là ``""`` khi hợp lệ.

    GHI CHÚ QUAN TRỌNG
    ------------------
    Có 2 loại kiểm tra độc lập:

    1. **Tương đối** (quan trọng cho an toàn): các frame phải đến đều đặn,
       không trùng nhau, không bơm quá nhanh, không đứt đoạn. Đây là phần
       thực sự chặn được việc bơm ảnh từ đĩa.

    2. **Tuyệt đối** (chỉ để chống timestamp bịa): timestamp phải nằm gần
       thời điểm hiện tại. PHẢI đủ lớn để chứa được cả chuỗi quay — vì
       frame đầu tiên luôn cũ hơn frame cuối cả thời gian quay.

       Với 20 frame × 250ms, frame đầu đã 5 giây tuổi khi request tới
       server; thêm độ trễ upload nữa thì 6-8 giây. Đặt dung sai 5 giây khiến
       **mọi phiên thật bị từ chối** với ``TIMESTAMP_OUT_OF_RANGE``.
    """
    if not timestamps:
        return False, "MISSING_TIMESTAMPS"

    if len(timestamps) < min_frames:
        return False, "NOT_ENOUGH_FRAMES"

    values = [int(t) for t in timestamps]

    # ------------------------------------------------------------------
    # (2) Kiểm tra tuyệt đối — timestamp phải gần hiện tại
    # ------------------------------------------------------------------
    #
    # Chỉ kiểm tra frame CUỐI CÙNG: đây là frame mới nhất, phải vừa được
    # chụp. Frame đầu có thể cũ hơn (xem ghi chú ở trên).
    now_ms = int(time.time() * 1000)
    latest = max(values)
    oldest = min(values)

    # Frame mới nhất không được quá xa hiện tại (quá khứ) hoặc quá xa tương lai.
    if now_ms - latest > tolerance_ms:
        return False, "TIMESTAMP_OUT_OF_RANGE"

    if latest - now_ms > tolerance_ms:
        return False, "TIMESTAMP_IN_FUTURE"

    # Chuỗi không được kéo dài quá bất thường (client gửi frame từ lâu).
    if latest - oldest > 120_000:
        return False, "SEQUENCE_TOO_LONG"

    # ------------------------------------------------------------------
    # (1) Kiểm tra tương đối — nhịp đều, không bơm, không trùng
    # ------------------------------------------------------------------
    #
    # Các frame phải đến theo thứ tự thời gian.
    for index in range(1, len(values)):
        gap = values[index] - values[index - 1]

        if gap < min_gap_ms:
            return False, "FRAMES_TOO_CLOSE"

        if gap > max_gap_ms:
            return False, "FRAMES_TOO_FAR_APART"

    # Không được trùng timestamp (bơm nhanh toàn bộ chuỗi).
    if len(set(values)) < max(2, len(values) // 2):
        return False, "DUPLICATE_TIMESTAMPS"

    return True, ""


#: Store nonce dùng chung toàn hệ thống.
nonce_store = NonceStore(
    ttl_seconds=settings.liveness_nonce_ttl_seconds,
    max_size=4096,
)
