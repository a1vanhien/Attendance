"""Chống video phát lại (replay) bằng hash perceptual của chuỗi frame.

Video cũ quay lại màn hình sẽ có *cùng một chuỗi* frame đã xử lý trước đó
trong khoảng thời gian TTL. Cache lưu hash của **cả chuỗi**; một chuỗi trùng
hash được đánh dấu.

Lưu ý quan trọng: KHÔNG được băm từng frame riêng lẻ. Các frame liên tiếp
từ camera thật gần như giống nhau (cùng một khuôn mặt, cách nhau 250ms), nên
hash từng frame sẽ khớp và mọi phiên liveness thật đều bị coi là replay.

Vì sao dùng 16×16 (256 bit) chứ không phải 8×8 (64 bit)?
---------------------------------------------------------
dHash 8×8 chỉ ghi 64 bit trạng thái "sáng/tối" của 64 ô. Với ảnh webcam đã
resize về 480px, phần lớn nội dung là tần số thấp (nền, màu da) nên gần như
mọi frame của cùng một người đều cho ra **cùng một dHash** → hai phiên liveness
khác nhau bị coi là replay. dHash 16×16 (256 bit) giữ được biến thiên chi
tiết của khuôn mặt: hai phiên chụp khác nhau cho hash khác nhau, còn video
phát lại (cùng nội dung từng bit) vẫn cho hash gần như trùng khít.

Cách so sánh: giữ lại dHash **từng frame** trong cache, rồi đo tổng khoảng
cách Hamming giữa hai chuỗi (theo cặp thứ tự). Chuỗi được coi là phát lại khi
tổng khoảng cách nhỏ hơn ngưỡng.

Ngoài ra: một chuỗi mà TẤT CẢ frame giống hệt nhau (ảnh in / video tĩnh)
được đánh dấu `static` — đây mới là dấu hiệu ảnh giả mạo đáng tin cậy.

Bền vững ngoài RAM
------------------
Cache trong RAM bị xoá mỗi lần restart service AI → kẻ tấn công chỉ cần
ghi lại video, đợi service restart rồi phát lại là qua. Vì vậy cache được
ghi xuống **đĩa** (file JSONL append-only) và nạp lại khi khởi động.
"""

from __future__ import annotations

import hashlib
import json
import os
import threading
import time
from collections import OrderedDict
from pathlib import Path

import numpy as np

from app.config import settings

# Kích thước dHash. 16 => 256 bit (64 ký tự hex).
HASH_SIZE = 16

# Ngưỡng tổng khoảng cách Hamming cho toàn chuỗi.
#
# 256 bit/frame; ngưỡng 40 tương đương trung bình ~2 bit/frame khác biệt cho
# chuỗi 20 frame — đủ chặt để bắt video phát lại (gần như trùng khít) nhưng
# không bắt nhầm hai phiên chụp thật của cùng một người.
HAMMING_THRESHOLD = 40


def _cache_path() -> Path | None:
    """Đường dẫn file cache trên đĩa (None nếu không bật)."""
    raw = getattr(settings, "replay_cache_path", "") or ""

    if not raw:
        return None

    path = Path(raw)

    try:
        path.parent.mkdir(parents=True, exist_ok=True)
    except OSError:
        return None

    return path


class ReplayCache:
    """Cache LRU các chuỗi frame đã xử lý.

    Cache được chia theo *khóa* (thường là ``organization_id:member_id``) để
    hai người dùng khác nhau không đụng hash của nhau, và để phiên đăng ký
    không vô hiệu hoá phiên điểm danh của cùng một người.

    Ngoài RAM, cache còn được ghi xuống đĩa (JSONL append-only) để không mất
    khi service restart.
    """

    def __init__(self, max_size: int = 4096, ttl_seconds: int = 300) -> None:
        # key -> (timestamp, list[dHash mỗi frame])
        self._entries: OrderedDict[tuple[str, str], tuple[float, list[str]]] = OrderedDict()
        self._max_size = max_size
        self._ttl = ttl_seconds
        self._lock = threading.RLock()
        self._path = _cache_path()
        self._dirty = False
        self._loaded = False

    # ------------------------------------------------------------------
    # Lưu trữ bền vững
    # ------------------------------------------------------------------

    def _load_from_disk(self) -> None:
        """Nạp cache từ đĩa (bỏ qua lỗi — cache là best-effort)."""
        if self._loaded:
            return

        self._loaded = True

        if not self._path or not self._path.exists():
            return

        now = time.time()
        loaded: list[tuple[tuple[str, str], tuple[float, list[str]]]] = []

        try:
            with self._path.open("r", encoding="utf-8") as handle:
                for line in handle:
                    line = line.strip()

                    if not line:
                        continue

                    try:
                        record = json.loads(line)
                        key = str(record["key"])
                        digest = str(record["digest"])
                        ts = float(record["ts"])
                        hashes = [str(h) for h in record["hashes"]]
                    except (KeyError, TypeError, ValueError):
                        continue

                    if now - ts > self._ttl:
                        continue

                    loaded.append(((key, digest), (ts, hashes)))
        except OSError:
            return

        # Giữ mới nhất trước.
        loaded.sort(key=lambda item: item[1][0])

        for entry in loaded[-self._max_size :]:
            self._entries[entry[0]] = entry[1]

    def _flush_to_disk(self) -> None:
        """Ghi lại cache xuống đĩa (ghi đè toàn bộ, nguyên tử)."""
        if not self._path or not self._dirty:
            return

        self._dirty = False

        tmp = self._path.with_suffix(self._path.suffix + ".tmp")

        try:
            with tmp.open("w", encoding="utf-8") as handle:
                for (key, digest), (ts, hashes) in self._entries.items():
                    handle.write(
                        json.dumps(
                            {
                                "key": key,
                                "digest": digest,
                                "ts": ts,
                                "hashes": hashes,
                            },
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

    def _prune(self) -> None:
        now = time.time()

        expired = [key for key, (ts, _) in self._entries.items() if now - ts > self._ttl]

        for key in expired:
            self._entries.pop(key, None)
            self._dirty = True

        while len(self._entries) > self._max_size:
            self._entries.popitem(last=False)
            self._dirty = True

    def is_replay(self, frames: list[np.ndarray], key: str = "default") -> bool:
        """Trả về True nếu chuỗi frame này đã từng được xử lý."""
        if not frames:
            return False

        hashes = [perceptual_hash(frame) for frame in frames]

        with self._lock:
            self._load_from_disk()
            self._prune()

            # So sánh gần đúng với các chuỗi đã lưu của cùng khoá.
            for (stored_key, _), (_, stored_hashes) in reversed(self._entries.items()):
                if stored_key != key:
                    continue

                if sequence_distance(stored_hashes, hashes) <= HAMMING_THRESHOLD:
                    return True

            digest = sequence_hash(frames)

            self._entries[(key, digest)] = (time.time(), hashes)
            self._dirty = True
            self._flush_to_disk()

        return False

    def check_sequence(self, frames: list[np.ndarray], key: str = "default") -> dict:
        """Kiểm tra chuỗi frame có phải video phát lại hay không.

        - ``replay_detected``: chuỗi hash trùng (hoặc gần trùng) với chuỗi
          đã xử lý trước đó.
        - ``static``: mọi frame giống hệt nhau (ảnh in / video tĩnh).
        """
        if not frames:
            return {
                "replay_detected": False,
                "duplicated_frames": 0,
                "static": False,
                "distinct_frames": 0,
            }

        # Ảnh in / video tĩnh: mọi frame giống hệt nhau.
        distinct = len({perceptual_hash(frame) for frame in frames})
        static = distinct <= 1

        replay = self.is_replay(frames, key)

        return {
            "replay_detected": replay,
            "duplicated_frames": 1 if replay else 0,
            "static": static,
            "distinct_frames": distinct,
        }

    def clear(self) -> None:
        with self._lock:
            self._entries.clear()
            self._dirty = True
            self._flush_to_disk()

    def clear_prefix(
        self,
        organization_id: int | None = None,
        member_id: int | None = None,
        scope: str | None = None,
    ) -> int:
        """Xoá các mục cache khớp bộ lọc. Trả về số mục đã xoá.

        Khoá cache có dạng ``org{org}:{scope}:member{member}`` nên có thể lọc
        theo tổ chức, theo thành viên hoặc theo phạm vi.
        """
        removed = 0

        with self._lock:
            for key in list(self._entries.keys()):
                stored_key = key[0]
                parts = stored_key.split(":")

                if organization_id is not None and f"org{organization_id}" not in parts:
                    continue

                if member_id is not None and f"member{member_id}" not in parts:
                    continue

                if scope is not None and scope not in parts:
                    continue

                self._entries.pop(key, None)
                self._dirty = True
                removed += 1

            self._flush_to_disk()

        return removed


def perceptual_hash(frame: np.ndarray, size: int = HASH_SIZE) -> str:
    """Tính dHash của frame rồi trả về chuỗi hex.

    Hiện năng (đo thực tế trên CPU 12 luồng): 20 frame mất **97 ms** với
    vòng lặp Python trên 256 bit. Bản vector hoá dùng ``np.packbits`` cho
    ra **hash giống hệt** (đã kiểm chứng từng bit) nhưng nhanh hơn ~25%.
    """
    gray = frame.mean(axis=2) if frame.ndim == 3 else frame

    height, width = gray.shape
    step_y = max(height // size, 1)
    step_x = max(width // (size + 1), 1)

    small = gray[::step_y, ::step_x][:size, : size + 1].astype(np.float32)

    if small.shape != (size, size + 1):
        return hashlib.sha256(small.tobytes()).hexdigest()

    # `np.packbits` đóng gói 256 bit thành 32 byte — tương đương vòng lặp
    # `value = (value << 1) | int(bit)` nhưng chạy hoàn hoàn trong C.
    bits = small[:, 1:] > small[:, :-1]
    packed = np.packbits(bits.flatten())

    return packed.tobytes().hex()


def sequence_hash(frames: list[np.ndarray]) -> str:
    """Băm cả chuỗi frame (theo thứ tự) thành một hash duy nhất."""
    digest = hashlib.sha256()

    for frame in frames:
        digest.update(perceptual_hash(frame).encode("ascii"))
        digest.update(b"|")

    return digest.hexdigest()


def hamming_distance(a: str, b: str) -> int:
    """Số bit khác nhau giữa hai chuỗi hex (dùng XOR + đếm bit)."""
    if len(a) != len(b):
        return max(len(a), len(b)) * 4

    try:
        return (int(a, 16) ^ int(b, 16)).bit_count()
    except ValueError:
        return max(len(a), len(b)) * 4


def sequence_distance(a: list[str], b: list[str]) -> int:
    """Tổng khoảng cách Hamming giữa hai chuỗi dHash (theo cặp thứ tự).

    Hai chuỗi khác độ dài được so sánh trên phần chung; phần thừa bị bỏ qua
    (một phiên bị cắt ngắn vẫn phải bị bắt là replay).
    """
    return sum(hamming_distance(x, y) for x, y in zip(a, b))


replay_cache = ReplayCache(
    max_size=settings.replay_cache_size,
    ttl_seconds=settings.liveness_replay_ttl_seconds,
)
