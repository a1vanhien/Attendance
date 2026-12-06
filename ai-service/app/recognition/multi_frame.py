"""Trích embedding từ nhiều frame — dùng cho quy trình đăng ký dựa trên
bước nháy màu (screen-flash).

Bối cảnh
---------
Trước đây quy trình đăng ký gồm 2 bước:
  1. Chụp 3-5 ảnh riêng (mỗi ảnh một lần chớp camera).
  2. Quay 20 frame liveness để đếm chớm mắt.

Cả hai bước đều tốn thời gian và không tạo thêm giá trị bảo mật nào: ảnh
chụp từ màn hình điện thoại vẫn qua được, còn đếm chớm mắt thì không
đáng tin với video phát lại.

Luồng mới: chỉ MỘT bước — nháy màu, đồng thời chụp frame. Chính những
frame đó vừa là nguồn ảnh đăng ký, vừa là dữ liệu đo phản chiếu.

Module này gộp embedding từ nhiều frame theo **trung vị từng chiều** —
bền hơn trung bình (một mẫu lạc lõang không kéo lệch vector), và kiểm
tra tính nhất quán giữa các mẫu (mọi cặp mẫu phải tương đồng trên
ngưỡng) để loại các frame chụp sai góc / che khuất.
"""

from __future__ import annotations

import logging
from dataclasses import dataclass, field

import numpy as np

logger = logging.getLogger(__name__)


@dataclass
class MultiFrameEmbeddings:
    """Kết quả trích embedding từ nhiều frame."""

    #: Embedding đã gộp (trung vị từng chiều), chuẩn hoá L2.
    embedding: np.ndarray | None = None

    #: Danh sách embedding từng frame hợp lệ.
    samples: list[np.ndarray] = field(default_factory=list)

    #: Điểm chất lượng của từng frame hợp lệ.
    quality_scores: list[float] = field(default_factory=list)

    #: Mức độ tương đồng nội bộ giữa các frame (0..1).
    consistency: float = 0.0

    #: Mức tương đồng thấp nhất giữa hai frame bất kỳ.
    min_similarity: float = 0.0

    #: Số frame dùng được.
    used: int = 0

    #: Số frame bị loại.
    skipped: int = 0

    #: Lý do thất bại (nếu có).
    reason: str | None = None


def cosine_similarity(a: np.ndarray, b: np.ndarray) -> float:
    """Độ tương đồng cosine của hai vector."""
    na = float(np.linalg.norm(a))
    nb = float(np.linalg.norm(b))

    if na <= 0 or nb <= 0:
        return 0.0

    return float(np.dot(a, b) / (na * nb))


def median_embedding(samples: list[np.ndarray]) -> np.ndarray | None:
    """Gộp nhiều embedding bằng TRUNG VỊ từng chiều, rồi chuẩn hoá L2.

    Vì sao trung vị chứ không phải trung bình?
    ------------------------------------------
    Nếu một frame bị chụp lệch (nghiêng đầu, mất nét, che khuất) thì
    embedding của nó lệch khá xa so với phần còn lại. Trung bình sẽ bị
    frame đó kéo lệch; trung vị thì bỏ qua nó.

    Vì sao chuẩn hoá L2 lại?
    -----------------------
    InsightFace đã chuẩn hoá sẵn, nhưng trung vị của các vector đã chuẩn
    hoá thì KHÔNG còn chuẩn hoá. Chuẩn hoá lại để đảm bảo độ tương
    đồng cosine so với template khác là so trên cùng thang đo.
    """
    if not samples:
        return None

    stacked = np.vstack(samples).astype(np.float32)

    median = np.median(stacked, axis=0)

    norm = float(np.linalg.norm(median))

    if norm <= 0:
        return None

    return (median / norm).astype(np.float32)


def pair_similarity(samples: list[np.ndarray]) -> tuple[float, float]:
    """Tính độ tương đồng giữa các cặp sample.

    Returns:
        ``(trung_bình, nhỏ_nhất)`` của độ tương đồng cosine giữa mọi cặp.
    """
    if len(samples) < 2:
        return 1.0, 1.0

    values: list[float] = []

    for i in range(len(samples)):
        for j in range(i + 1, len(samples)):
            values.append(cosine_similarity(samples[i], samples[j]))

    return float(np.mean(values)), float(min(values))


def build_multi_frame_embeddings(
    samples: list[np.ndarray],
    quality_scores: list[float],
    min_samples: int,
    min_consistency: float,
    min_similarity: float,
) -> MultiFrameEmbeddings:
    """Gộp & kiểm tra tính nhất quán của các embedding trích từ nhiều frame.

    Args:
        samples: Embedding từng frame (đã lọc frame không có mặt).
        quality_scores: Điểm chất lượng tương ứng từng frame.
        min_samples: Số frame tối thiểu bắt buộc.
        min_consistency: Ngưỡng độ tương đồng nội bộ tối thiểu (trung bình).
        min_similarity: Ngưỡng độ tương đồng tối thiểu giữa mọi cặp frame.

    Returns:
        :class:`MultiFrameEmbeddings` — ``embedding`` là ``None`` nếu không
        đủ điều kiện.
    """
    result = MultiFrameEmbeddings()

    if len(samples) < min_samples:
        result.reason = "INSUFFICIENT_SAMPLES"
        result.used = len(samples)

        return result

    mean_similarity, min_pair = pair_similarity(samples)

    result.used = len(samples)
    result.samples = list(samples)
    result.quality_scores = list(quality_scores)
    result.consistency = round(mean_similarity, 4)
    result.min_similarity = round(min_pair, 4)

    # Mọi cặp frame phải tương đồng — nghĩa là cùng một người.
    # Nếu không, có frame chụp sai (người khác, mặt khác) → loại bỏ.
    if min_pair < min_similarity:
        result.reason = "INCONSISTENT_SAMPLES"

        return result

    if mean_similarity < min_consistency:
        result.reason = "INCONSISTENT_SAMPLES"

        return result

    result.embedding = median_embedding(samples)

    if result.embedding is None:
        result.reason = "INVALID_EMBEDDING"

    return result
