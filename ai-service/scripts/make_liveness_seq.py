"""Sinh 2 chuỗi liveness khác nhau (tránh replay cache)."""

import base64
import io
import json
import os
import sys
import time

import numpy as np
from PIL import Image

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, ROOT)

from app.recognition.quality import decode_base64_image, resize_long_edge

FIX = os.path.join(ROOT, "storage", "fixtures")

with open(os.path.join(FIX, "face_p1_s1.jpg.b64")) as fh:
    payload = fh.read().strip()

base = np.asarray(resize_long_edge(decode_base64_image(payload)))
IOD = 120.0
EYES = ((177.3, 321.0), (283.6, 265.4))


def simulate_blink(arr, strength=0.55):
    out = arr.copy().astype(np.float32)
    for ex, ey in EYES:
        ww = int(IOD * 0.30)
        hh = int(IOD * 0.10)
        x0, x1 = int(ex - ww / 2), int(ex + ww / 2)
        y0, y1 = int(ey - hh / 2), int(ey + hh / 2)
        out[max(y0, 0):y1, max(x0, 0):x1] *= strength
    return out.astype(arr.dtype)


def encode(arr) -> str:
    buf = io.BytesIO()
    Image.fromarray(arr).save(buf, format="JPEG", quality=85)
    return base64.b64encode(buf.getvalue()).decode()


def encode_shifted(arr, seed: int) -> str:
    rng = np.random.default_rng(seed)
    noisy = np.clip(arr.astype(np.int16) + rng.integers(-3, 4, arr.shape), 0, 255).astype(np.uint8)
    return encode(noisy)


blink = simulate_blink(base)


def build(seed0: int) -> list:
    frames = [encode_shifted(base, seed0 + i) for i in range(5)]
    frames += [encode_shifted(blink, seed0 + 10 + i) for i in range(4)]
    frames += [encode_shifted(base, seed0 + 20 + i) for i in range(4)]
    frames += [encode_shifted(blink, seed0 + 30 + i) for i in range(4)]
    frames += [encode_shifted(base, seed0 + 40 + i) for i in range(5)]
    return frames


seqs = {"a": build(int(time.time()) * 1000), "b": build(int(time.time()) * 1000 + 500000)}

for key, frames in seqs.items():
    with open(os.path.join(FIX, f"liveness_{key}.json"), "w", encoding="utf-8") as fh:
        json.dump(frames, fh)

print("wrote", {k: len(v) for k, v in seqs.items()})