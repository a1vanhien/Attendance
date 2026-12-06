"""Shim tuong thich NumPy 2 cho insightface 0.7.3.

NumPy 2.0 xoa cac alias ``np.int``, ``np.float``, ``np.bool``, ``np.object``,
``np.str``. insightface 0.7.3 van dung ``np.int`` trong
``face_analysis.draw_on()`` va trong khoi demo ``__main__`` cua ``scrfd.py``
— hai vi tri **khong** nam tren duong chay that cua he thong (chung ta chi
goi ``FaceAnalysis.get()`` va ``det_model.detect()``).

Ta van cai NumPy 2 vi ``onnx`` -> ``ml_dtypes`` **bat buoc** NumPy 2 C-API
(``ml_dtypes`` duoc build voi NumPy 2, nap tren NumPy 1 se nem
``SystemError: module was compiled against NumPy C-API version 0x12``).

Module nay phai duoc import **truoc** khi ``insightface`` duoc nap, nen no
duoc goi tu ``app/__init__.py``.

Xem: https://numpy.org/doc/stable/numpy_2_0_migration_guide.html
"""

from __future__ import annotations

import numpy as np

#: Cac alias da bi NumPy 2 xoa, kem gia tri tuong duong tuong thich.
_REMOVED_ALIASES = {
    "int": int,
    "float": float,
    "bool": bool,
    "object": object,
    "str": str,
    "complex": complex,
}


def apply_numpy2_compat() -> list[str]:
    """Khoi phuc cac alias bi NumPy 2 xoa. Tra ve danh sach alias da va.

    An toan khi chay lai nhieu lan: chi gan khi chua ton tai.
    """
    patched: list[str] = []

    for name, value in _REMOVED_ALIASES.items():
        if not hasattr(np, name):
            setattr(np, name, value)
            patched.append(name)

    return patched
