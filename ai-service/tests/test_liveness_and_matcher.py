"""Kiểm thử đơn vị cho pipeline liveness và matcher (không cần model thật)."""

from __future__ import annotations

import numpy as np
import pytest

from app.liveness.blink import count_blinks
from app.liveness.motion import track_motion
from app.liveness.replay import ReplayCache, perceptual_hash, sequence_hash
from app.recognition.matcher import cosine_similarity, match_candidates


def make_frame(value: float = 120.0, size: int = 64) -> np.ndarray:
    return np.full((size, size, 3), value, dtype=np.uint8)


def make_gradient(base: float = 0.0, size: int = 64) -> np.ndarray:
    """Ảnh có gradient — dHash khác nhau theo hướng."""
    ramp = np.linspace(0, 255, size, dtype=np.float32)
    row = np.tile(ramp, (size, 1))
    frame = np.clip(row + base, 0, 255).astype(np.uint8)

    return np.stack([frame] * 3, axis=2)


def test_perceptual_hash_ổn_định_với_frame_giống_nhau():
    a = perceptual_hash(make_frame(100))
    b = perceptual_hash(make_frame(100))

    assert a == b


def test_sequence_hash_phụ_thuộc_thứ_tự_frame():
    # Ảnh uniform có dHash giống nhau, nên dùng ảnh có gradient để hash khác nhau.
    a = sequence_hash([make_gradient(10), make_gradient(200)])
    b = sequence_hash([make_gradient(200), make_gradient(10)])

    assert a != b


def test_replay_cache_phát_hiện_chuỗi_trùng():
    cache = ReplayCache(max_size=10, ttl_seconds=60)
    frames = [make_frame(10), make_frame(200)]

    assert cache.is_replay(frames) is False
    assert cache.is_replay(frames) is True


def test_replay_cache_check_sequence():
    cache = ReplayCache(max_size=10, ttl_seconds=60)
    frames = [make_frame(10), make_frame(200), make_frame(10)]

    # Lần đầu: chuỗi mới -> không phải replay.
    assert cache.check_sequence(frames)["replay_detected"] is False

    # Lần hai: cùng chuỗi -> bị phát hiện phát lại.
    result = cache.check_sequence(frames)

    assert result["replay_detected"] is True
    assert result["duplicated_frames"] >= 1


def test_replay_cache_không_báo_replay_khi_frame_lặp_giống_nhau():
    """Các frame liên tiếp từ camera thật gần như giống nhau — KHÔNG được coi là replay."""
    cache = ReplayCache(max_size=10, ttl_seconds=60)
    frames = [make_frame(100), make_frame(100), make_frame(100)]

    result = cache.check_sequence(frames)

    assert result["replay_detected"] is False
    # Nhưng một chuỗi tĩnh hoàn toàn thì bị đánh dấu `static`.
    assert result["static"] is True


def test_replay_cache_tách_theo_khoá_người_dùng():
    """Hai người khác nhau chụp cùng một chuỗi frame KHÔNG được đụng hash nhau."""
    cache = ReplayCache(max_size=10, ttl_seconds=60)
    frames = [make_frame(10), make_frame(200)]

    assert cache.is_replay(frames, key="org1:member1") is False
    # Cùng chuỗi nhưng khác người -> không phải replay.
    assert cache.is_replay(frames, key="org1:member2") is False
    # Cùng người, lần hai -> replay.
    assert cache.is_replay(frames, key="org1:member1") is True


def test_replay_cache_phát_hiện_video_phát_lại_gần_giống():
    """Video phát lại (nhiễu nhỏ) vẫn phải bị bắt."""
    cache = ReplayCache(max_size=10, ttl_seconds=60)
    original = [make_gradient(10), make_gradient(120), make_gradient(230)]
    # Thêm nhiễu nhẹ -> dHash gần như trùng.
    replayed = [np.clip(f.astype(np.int16) + 2, 0, 255).astype(np.uint8) for f in original]

    assert cache.is_replay(original, key="k") is False
    assert cache.is_replay(replayed, key="k") is True


def test_perceptual_hash_giữ_chi_tiet_16x16():
    """dHash phải đủ số bit để phân biệt hai phiên chụp khác nhau."""
    a = perceptual_hash(make_gradient(10))
    b = perceptual_hash(make_gradient(230))

    # 16x16 => 256 bit => 64 ký tự hex.
    assert len(a) == 64
    assert a != b


def test_cosine_similarity_giống_hau_bằng_1():
    a = np.array([1.0, 2.0, 3.0], dtype=np.float32)
    b = np.array([1.0, 2.0, 3.0], dtype=np.float32)

    assert abs(cosine_similarity(a, b) - 1.0) < 1e-6


def test_cosine_similarity_trái_hướng_bằng_một_âm():
    a = np.array([1.0, 0.0], dtype=np.float32)
    b = np.array([-1.0, 0.0], dtype=np.float32)

    assert abs(cosine_similarity(a, b) + 1.0) < 1e-6


def test_match_candidates_trên_ngưỡng():
    embedding = np.array([1.0, 0.0, 0.0], dtype=np.float32)
    candidates = [
        {"member_id": 1, "embedding": [0.0, 1.0, 0.0]},
        {"member_id": 2, "embedding": [1.0, 0.0, 0.0]},
    ]

    result = match_candidates(embedding, candidates, threshold=0.9)

    assert result["matched"] is True
    assert result["member_id"] == 2
    assert result["similarity"] > 0.99


def test_match_candidates_dưới_ngưỡng():
    embedding = np.array([1.0, 0.0, 0.0], dtype=np.float32)
    candidates = [{"member_id": 1, "embedding": [0.0, 1.0, 0.0]}]

    result = match_candidates(embedding, candidates, threshold=0.9)

    assert result["matched"] is False
    assert result["member_id"] is None


def test_count_blinks_không_đủ_ngưỡng():
    frames = [make_frame(120) for _ in range(5)]

    result = count_blinks(frames)

    assert result["blinks"] == 0
    assert result["passed"] is False


def test_track_motion_với_frame_tĩnh():
    frames = [make_frame(100) for _ in range(4)]

    result = track_motion(frames)

    assert result["motion"] == pytest.approx(0.0, abs=1e-6)
    assert result["passed"] is False
