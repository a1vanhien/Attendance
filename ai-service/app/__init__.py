"""Gói ứng dụng AI service.

Import ``app.np_compat`` TRƯỚC mọi thứ khác để vá các alias NumPy 2 đã bị xoá
(``np.int``, ``np.float``, ...) — insightface 0.7.3 vẫn dùng ``np.int`` ở
``FaceAnalysis.draw_on()`` và khối demo ``__main__`` của ``scrfd.py``.

Bắt buộc NumPy 2 vì ``onnx`` -> ``ml_dtypes`` được build với NumPy 2 C-API.
Xem ``app/np_compat.py`` để biết chi tiết.
"""

from __future__ import annotations

# Import tuong doi: phai chay TRUOC khi `insightface` duoc nap.
# Dung `from app.np_compat import ...` de tranh vong lap import.
from app.np_compat import apply_numpy2_compat  # noqa: F401

#: Danh sách alias đã vá (có thể kiểm tra qua log khởi động).
NUMPY2_COMPAT_PATCHED: list[str] = apply_numpy2_compat()

__all__ = ["NUMPY2_COMPAT_PATCHED"]
