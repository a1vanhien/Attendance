"""Kiểm chứng phát hiện chớm mắt bằng landmark (mô phỏng nhắm mắt)."""

import asyncio
import os
import sys

import numpy as np

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, ROOT)

from app.liveness.blink import count_blinks, eye_openness
from app.recognition.detector import detector
from app.recognition.quality import decode_base64_image, resize_long_edge

FIX = os.path.join(ROOT, "storage", "fixtures")

with open(os.path.join(FIX, "face_p1_s1.jpg.b64")) as fh:
    payload = fh.read().strip()

base = np.asarray(resize_long_edge(decode_base64_image(payload)))


def simulate_blink(arr, kps, iod, strength=0.55):
    """Mô phỏng mí mắt khép: làm tối vùng mắt."""
    out = arr.copy().astype(np.float32)

    for eye in (kps[0], kps[1]):
        ex, ey = float(eye[0]), float(eye[1])
        w = int(iod * 0.30)
        h = int(iod * 0.10)
        x0, x1 = int(ex - w / 2), int(ex + w / 2)
        y0, y1 = int(ey - h / 2), int(ey + h / 2)
        out[max(y0, 0) : y1, max(x0, 0) : x1] *= strength

    return out.astype(arr.dtype)


async def main():
    await detector.load()
    faces = await detector.detect_async(base)
    raw = faces[0]
    kps = raw["landmarks"]
    iod = float(np.linalg.norm(kps[0] - kps[1]))

    print("landmarks:", None if kps is None else kps.shape)
    print("iod:", round(iod, 1))

    openness = eye_openness(base, kps)
    print("openness open:", round(openness, 4))

    blink_img = simulate_blink(base, kps, iod)
    blink_openness = eye_openness(blink_img, kps)
    print("openness blink:", round(blink_openness, 4))

    # Chuỗi: 4 frame mở, 3 frame nhắm, 4 frame mở -> kỳ vọng 1-2 lần chớm.
    seq_frames = [base.copy() for _ in range(4)]
    seq_frames += [blink_img.copy() for _ in range(3)]
    seq_frames += [base.copy() for _ in range(4)]
    seq_lms = [kps] * len(seq_frames)

    res = count_blinks(seq_frames, None, seq_lms)
    print("blinks:", res["blinks"], "passed:", res["passed"], "method:", res["method"])
    print("scores:", res["scores"])
    print("baseline:", res.get("baseline"), "closed_th:", res.get("closed_threshold"))

    # Chuỗi tĩnh (ảnh in) -> không được đếm chớm mắt.
    still = count_blinks([base.copy() for _ in range(8)], None, [kps] * 8)
    print("still blinks:", still["blinks"], "passed:", still["passed"])


asyncio.run(main())
