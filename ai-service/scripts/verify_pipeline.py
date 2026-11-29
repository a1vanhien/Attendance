"""Kiểm chứng end-to-end pipeline AI với model thật.

Chạy:
    python scripts/verify_pipeline.py

Script này gọi trực tiếp các hàm trong `app` (không qua HTTP) để kiểm tra:
  1. Enroll: trích xuất embedding từ 3 mẫu.
  2. Verify: cùng người -> similarity cao; người khác -> similarity thấp.
  3. Quality: ảnh mờ bị từ chối.
  4. Liveness: chuỗi frame tĩnh bị từ chối (replay/motion).
"""

from __future__ import annotations

import base64
import os
import sys

import numpy as np

sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

from app.liveness.pipeline import check_liveness  # noqa: E402
from app.recognition.detector import detector  # noqa: E402
from app.recognition.matcher import cosine_similarity  # noqa: E402
from app.recognition.quality import assess_quality, decode_base64_image, resize_long_edge  # noqa: E402

FIXTURES = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "storage", "fixtures")


def load_base64(name: str) -> str:
    """Đọc ảnh JPEG và trả về chuỗi base64."""
    path = os.path.join(FIXTURES, f"{name}.jpg")

    with open(path, "rb") as handle:
        return base64.b64encode(handle.read()).decode("ascii")


def embed(name: str) -> np.ndarray:
    image = resize_long_edge(decode_base64_image(load_base64(name)))
    faces = detector.detect(np.asarray(image))

    if not faces:
        raise RuntimeError(f"Không phát hiện được khuôn mặt trong {name}.")

    return faces[0]["embedding"]


def main() -> int:
    print("Đang nạp model...")

    import asyncio

    asyncio.run(detector.load())

    if not detector.is_loaded:
        print("KHÔNG nạp được model.")
        return 1

    # 1) Enroll — 3 mẫu của người 1, trung bình thành vector mẫu.
    print("\n[1] Enroll — 3 mẫu người #1")

    samples = [embed(f"face_p1_s{i}") for i in (1, 2, 3)]
    template = np.mean(samples, axis=0)
    template = template / np.linalg.norm(template)

    print(f"    Kích thước embedding: {template.shape[0]}")
    print(f"    Mẫu 1 vs mẫu 2: {cosine_similarity(samples[0], samples[1]):.4f}")
    print(f"    Mẫu 1 vs mẫu 3: {cosine_similarity(samples[0], samples[2]):.4f}")

    # 2) Verify — cùng người vs người khác.
    print("\n[2] Verify — cùng người / người khác")

    same = embed("face_p1_s2")
    other = embed("face_p2_s1")
    third = embed("face_p3_s1")

    sim_same = cosine_similarity(same, template)
    sim_other = cosine_similarity(other, template)
    sim_third = cosine_similarity(third, template)

    print(f"    Cùng người:  {sim_same:.4f}")
    print(f"    Người #2:    {sim_other:.4f}")
    print(f"    Người #3:    {sim_third:.4f}")

    threshold = 0.55
    ok_same = sim_same >= threshold
    ok_other = sim_other < threshold
    ok_third = sim_third < threshold

    # 3) Quality — ảnh gốc đạt chất lượng.
    print("\n[3] Quality")

    image = resize_long_edge(decode_base64_image(load_base64("face_p1_s1")))
    faces = detector.detect(np.asarray(image))
    quality = assess_quality(image, bbox=faces[0]["bbox"], roll=faces[0].get("roll"))

    print(f"    Điểm chất lượng: {quality['score']} (ok={quality['ok']})")
    print(f"    Lý do: {quality['reason'] or '(không có)'}")

    # Ảnh blur mạnh phải bị từ chối.
    blurred = image.filter(__import__("PIL.ImageFilter", fromlist=["ImageFilter"]).GaussianBlur(12))
    blurred_quality = assess_quality(blurred, bbox=faces[0]["bbox"])
    print(f"    Ảnh làm mờ: {blurred_quality['score']} (ok={blurred_quality['ok']}) — {blurred_quality['reason']}")

    # 4) Liveness — chuỗi frame tĩnh bị từ chối.
    print("\n[4] Liveness")

    static_frames = [np.asarray(resize_long_edge(decode_base64_image(load_base64("face_static")))) for _ in range(5)]
    static_result = check_liveness(static_frames, [faces[0]["bbox"]])

    print(f"    Frame tĩnh: passed={static_result['passed']} reason={static_result['reason']}")

    # 5) Tổng kết.
    print("\n=== KẾT QUẢ ===")
    checks = [
        ("Embedding 512 chiều", template.shape[0] == 512),
        ("Cùng người vượt ngưỡng", ok_same),
        ("Người #2 dưới ngưỡng", ok_other),
        ("Người #3 dưới ngưỡng", ok_third),
        ("Ảnh thường đạt chất lượng", quality["ok"]),
        ("Ảnh mờ bị từ chối", not blurred_quality["ok"]),
        ("Frame tĩnh bị từ chối liveness", not static_result["passed"]),
    ]

    for label, passed in checks:
        print(f"  [{'OK ' if passed else 'FAIL'}] {label}")

    failed = [label for label, passed in checks if not passed]

    if failed:
        print(f"\n{len(failed)} kiểm tra thất bại.")
        return 1

    print("\nToàn bộ kiểm tra đạt.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
