"""Kiểm thử đơn vị cho chấm chất lượng ảnh (không cần model thật)."""

from __future__ import annotations

import base64
import io

import numpy as np
import pytest
from PIL import Image, ImageFilter

from app.recognition.quality import (
    ImageDecodeError,
    assess_quality,
    decode_base64_image,
    laplacian_variance,
    resize_long_edge,
)


def encode(image: Image.Image) -> str:
    buffer = io.BytesIO()
    image.save(buffer, format="JPEG", quality=90)

    return base64.b64encode(buffer.getvalue()).decode("ascii")


def make_noise_image(size: int = 480) -> Image.Image:
    """Ảnh nhiễu ngẫu nhiên — độ nét cao, tương phản cao."""
    rng = np.random.default_rng(42)

    array = rng.integers(0, 256, (size, size, 3), dtype=np.uint8)

    return Image.fromarray(array, "RGB")


def test_decode_base64_thành_công():
    image = decode_base64_image(encode(make_noise_image(120)))

    assert image.size == (120, 120)
    assert image.mode == "RGB"


def test_decode_base64_từ_chối_chuỗi_rỗng():
    with pytest.raises(ImageDecodeError):
        decode_base64_image("")


def test_decode_base64_từ_chối_dữ_liệu_garbage():
    with pytest.raises(ImageDecodeError):
        decode_base64_image(base64.b64encode(b"khong phai anh").decode("ascii"))


def test_decode_base64_chấp_nhận_data_uri():
    payload = encode(make_noise_image(80))
    image = decode_base64_image(f"data:image/jpeg;base64,{payload}")

    assert image.size == (80, 80)


def test_resize_long_edge_giữ_tỷ_lệ():
    image = Image.new("RGB", (1200, 800), "white")
    resized = resize_long_edge(image, size=640)

    assert max(resized.size) == 640
    assert resized.size == (640, 426)


def test_resize_long_edge_giữ_nguyên_ảnh_nhỏ():
    image = Image.new("RGB", (100, 80), "white")
    resized = resize_long_edge(image, size=640)

    assert resized.size == (100, 80)


def test_laplacian_variance_ảnh_nhiễu_cao_hơn_ảnh_phẳng():
    noisy = np.asarray(make_noise_image(200).convert("L"), dtype=np.float32)
    flat = np.full((200, 200), 120.0, dtype=np.float32)

    assert laplacian_variance(noisy) > laplacian_variance(flat)


def test_assess_quality_chấp_nhận_ảnh_rõ():
    image = resize_long_edge(make_noise_image(480))
    quality = assess_quality(image, bbox=[100, 100, 300, 300])

    assert quality["ok"] is True
    assert quality["score"] >= 0.5
    assert quality["reason"] == ""


def test_assess_quality_từ_chối_ảnh_mờ():
    image = resize_long_edge(make_noise_image(480)).filter(ImageFilter.GaussianBlur(12))
    quality = assess_quality(image, bbox=[100, 100, 300, 300])

    assert quality["ok"] is False
    assert "mờ" in quality["reason"]
    assert quality["score"] == 0.0


def test_assess_quality_từ_chối_mặt_quá_nhỏ():
    image = resize_long_edge(make_noise_image(480))
    quality = assess_quality(image, bbox=[10, 10, 30, 30])

    assert quality["ok"] is False
    assert "nhỏ" in quality["reason"]


def test_assess_quality_từ_chối_mặt_che_khuất():
    image = resize_long_edge(make_noise_image(480))
    # Bbox chiếm gần hết khung hình.
    quality = assess_quality(image, bbox=[0, 0, 480, 640])

    assert quality["ok"] is False
    assert "lùi ra xa" in quality["reason"]


def test_assess_quality_từ_chối_đầu_nghiêng():
    image = resize_long_edge(make_noise_image(480))
    quality = assess_quality(image, bbox=[100, 100, 300, 300], roll=55.0)

    assert quality["ok"] is False
    assert "nghiêng" in quality["reason"]


def test_assess_quality_giữ_điểm_riêng_cho_từng_trục():
    image = resize_long_edge(make_noise_image(480))
    quality = assess_quality(image, bbox=[100, 100, 300, 300])

    for key in ("score", "blur", "brightness", "contrast", "face_size"):
        assert key in quality
