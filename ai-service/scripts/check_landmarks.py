import asyncio
import os
import sys

import numpy as np

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, ROOT)

from app.recognition.detector import detector
from app.recognition.quality import decode_base64_image, resize_long_edge

FIX = os.path.join(ROOT, "storage", "fixtures")

with open(os.path.join(FIX, "face_p1_s1.jpg.b64")) as fh:
    payload = fh.read().strip()

img = np.asarray(resize_long_edge(decode_base64_image(payload)))


def eye_patch(gray, ex, ey, iod, fx=0.30, fy=0.22):
    w = max(int(iod * fx), 6)
    h = max(int(iod * fy), 5)
    x0 = int(max(ex - w / 2, 0)); x1 = int(min(ex + w / 2, gray.shape[1]))
    y0 = int(max(ey - h / 2, 0)); y1 = int(min(ey + h / 2, gray.shape[0]))
    return gray[y0:y1, x0:x1]


def simulate_blink(arr, ex, ey, iod):
    """Mô phỏng mí mắt khép: vùng mắt tối đi + nằm ngang."""
    out = arr.copy().astype(np.float32)
    w = int(iod * 0.30); h = int(iod * 0.10)
    x0 = int(ex - w / 2); x1 = int(ex + w / 2)
    y0 = int(ey - h / 2); y1 = int(ey + h / 2)
    patch = out[y0:y1, x0:x1]
    # Nhân tối vùng mí mắt (mí mắt che mắt -> tối hơn).
    out[y0:y1, x0:x1] = patch * 0.55
    return out.astype(arr.dtype)


async def main():
    await detector.load()
    raw = detector._app.get(img)[0]
    kps = raw.kps
    le, re = kps[0], kps[1]
    iod = float(np.linalg.norm(le - re))

    gray = img.mean(axis=2)

    def eye_darkness(g, ex, ey):
        patch = eye_patch(g, ex, ey, iod)
        if patch.size == 0:
            return 0.0
        # So sánh với median toàn ảnh (da) -> mắt mở có sclera sáng hơn.
        return float(np.median(patch)) / max(float(np.median(g)), 1.0)

    for name, (ex, ey) in [("left", le), ("right", re)]:
        eo = eye_darkness(gray, float(ex), float(ey))
        blink_img = simulate_blink(img, float(ex), float(ey), iod)
        ec = eye_darkness(blink_img.mean(axis=2), float(ex), float(ey))
        print(f"{name}: ratio open={eo:.4f} blink={ec:.4f}")


asyncio.run(main())
