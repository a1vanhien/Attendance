"""Tạo bộ ảnh khuôn mặt để kiểm thử pipeline.

Nguồn ảnh: thư viện `insightface` đóng gói sẵn ảnh nhóm (`insightface/data/
images/t1.jpg`). Script dùng detector để **crop từng khuôn mặt riêng biệt**
rồi tạo 3 biến thể "chụp" cho mỗi người (crop/zoom, đổi độ sáng, nhoè nhẹ)
để mô phỏng chụp ảnh ở các điều kiện khác nhau.

Lưu ý: ảnh chỉ dùng cho kiểm thử nội bộ, KHÔNG đưa vào kho mã nguồn
(thư mục `storage/fixtures` nằm trong `.gitignore`).

Cách dùng:
    python scripts/make_test_faces.py
"""

from __future__ import annotations

import base64
import io
import os
import sys

import numpy as np
from PIL import Image, ImageEnhance, ImageFilter

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT_DIR = os.path.join(ROOT, "storage", "fixtures")

sys.path.insert(0, ROOT)


def source_images() -> list[Image.Image]:
    """Nạp ảnh nguồn từ gói insightface."""
    import insightface

    data_dir = os.path.join(os.path.dirname(insightface.__file__), "data", "images")
    path = os.path.join(data_dir, "t1.jpg")

    if not os.path.exists(path):
        raise RuntimeError(f"Không tìm thấy ảnh nguồn: {path}")

    return [Image.open(path).convert("RGB")]


def crop_faces(image: Image.Image) -> list[Image.Image]:
    """Dùng detector cắt từng khuôn mặt riêng biệt, mở rộng 40% mỗi cạnh."""
    from app.recognition.detector import detector

    faces = detector.detect(np.asarray(image))

    if not faces:
        raise RuntimeError("Không phát hiện được khuôn mặt nào trong ảnh nguồn.")

    width, height = image.size
    crops: list[Image.Image] = []

    for face in sorted(faces, key=lambda item: item["bbox"][0]):
        x1, y1, x2, y2 = face["bbox"]
        pad_x = int((x2 - x1) * 0.4)
        pad_y = int((y2 - y1) * 0.4)

        crop = image.crop((
            max(0, x1 - pad_x),
            max(0, y1 - pad_y),
            min(width, x2 + pad_x),
            min(height, y2 + pad_y),
        ))

        crops.append(crop)

    return crops


def variants(image: Image.Image, index: int) -> list[Image.Image]:
    """Tạo 3 biến thể "chụp" từ cùng một ảnh khuôn mặt."""
    # Chuẩn hoá về 480x640 (khung dọc, gần với camera trước mặt).
    base = image.copy().resize((480, 640), Image.LANCZOS)

    # Biến thể 2: zoom sát hơn + sáng hơn.
    cropped = image.crop((
        int(image.width * 0.10),
        int(image.height * 0.06),
        int(image.width * 0.90),
        int(image.height * 0.94),
    )).resize((480, 640), Image.LANCZOS)
    cropped = ImageEnhance.Brightness(cropped).enhance(1.12)

    # Biến thể 3: zoom vừa + tối hơn + nhoè nhẹ (mô phỏng camera kém).
    cropped2 = image.crop((
        int(image.width * 0.05),
        int(image.height * 0.03),
        int(image.width * 0.95),
        int(image.height * 0.97),
    )).resize((480, 640), Image.LANCZOS)
    cropped2 = ImageEnhance.Brightness(cropped2).enhance(0.9)
    cropped2 = cropped2.filter(ImageFilter.GaussianBlur(0.8))

    result = [base, cropped, cropped2]

    # Thêm nhiễu nhẹ để ảnh không quá hoàn hảo.
    rng = np.random.default_rng(index)
    noisy: list[Image.Image] = []

    for item in result:
        array = np.asarray(item).astype(np.float32)
        array += rng.normal(0, 1.8, array.shape)
        noisy.append(Image.fromarray(np.clip(array, 0, 255).astype(np.uint8), "RGB"))

    return noisy


def main() -> int:
    os.makedirs(OUT_DIR, exist_ok=True)

    # Nạp model để crop.
    import asyncio

    from app.recognition.detector import detector

    asyncio.run(detector.load())

    for old in os.listdir(OUT_DIR):
        if old.startswith("face_"):
            os.remove(os.path.join(OUT_DIR, old))

    crops = crop_faces(source_images()[0])

    print(f"Tìm thấy {len(crops)} khuôn mặt.")

    for person_index, crop in enumerate(crops, start=1):
        person_variants = variants(crop, index=person_index * 10)

        for sample_index, variant in enumerate(person_variants, start=1):
            path = os.path.join(OUT_DIR, f"face_p{person_index}_s{sample_index}.jpg")
            variant.save(path, format="JPEG", quality=88)

            with open(path, "rb") as handle:
                encoded = base64.b64encode(handle.read()).decode("ascii")

            with open(path + ".b64", "w", encoding="utf-8") as handle:
                handle.write(encoded)

            print(f"Đã tạo {path}")

    # Ảnh tĩnh dùng để thử liveness (không chớm mắt, không chuyển động).
    static = crops[0].copy().resize((480, 640), Image.LANCZOS)
    static_path = os.path.join(OUT_DIR, "face_static.jpg")
    static.save(static_path, format="JPEG", quality=88)

    print(f"Đã tạo {static_path}")

    return 0


if __name__ == "__main__":
    sys.exit(main())
