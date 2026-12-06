"""So khớp embedding bằng cosine similarity.

Hai khái niệm quan trọng được thêm vào để tránh nhầm lẫn:

**Ngưỡng (threshold)** — điểm tối thiểu mà similarity phải vượt để coi là
khớp. Ngưỡng này nên được hiệu chỉnh **theo từng thành viên** (xem
`FaceEnrollmentService::personalThreshold()`), vì độ tương đồng nội bộ của
mỗi người với chính mình là khác nhau.

**Biên (margin)** — độ chênh lệch giữa ứng viên đứng đầu và ứng viên đứng
thứ hai: ``similarity[0] - similarity[1]``.

Vì sao cần biên?
-----------------
Giả sử trong lớp có hai sinh viên rất giống mặt nhau (anh em, sinh đôi).
Cả hai đều đạt similarity 0.58 với ngưỡng 0.55. Ngưỡng đơn thuần sẽ chấp
nhận **cả hai** → hệ thống không biết ai đúng, và nếu người thứ nhất đã điểm
danh thì người thứ hai có thể bị ghi nhầm.

Biên giải quyết đúng vấn đề này: dù similarity vượt ngưỡng, nếu ứng viên
đứng đầu không **vượt rõ** ứng viên đứng thứ hai thì không đủ tin tưởng để
chấp nhận → trả về `AMBIGUOUS_MATCH` để Laravel báo cho người dùng thử lại.

Đây là cơ chế "không bị nhầm lẫn": ưu tiên **từ chối** khi không chắc chắn,
thay vì chấp nhận nhầm.
"""

from __future__ import annotations

from typing import Any

import numpy as np


def normalize(vector: np.ndarray) -> np.ndarray:
    """Chuẩn hóa L2 để dùng cho cosine similarity."""
    norm = np.linalg.norm(vector)

    if norm == 0:
        return vector

    return vector / norm


def cosine_similarity(a: np.ndarray, b: np.ndarray) -> float:
    """Cosine similarity của hai vector."""
    a = normalize(np.asarray(a, dtype=np.float32))
    b = normalize(np.asarray(b, dtype=np.float32))

    if a.shape != b.shape:
        return 0.0

    return float(np.dot(a, b))


def match_candidates(
    embedding: np.ndarray,
    candidates: list[dict[str, Any]],
    threshold: float,
    top_k: int = 5,
    min_margin: float = 0.0,
) -> dict[str, Any]:
    """So khớp một embedding với danh sách candidate.

    Mỗi candidate: ``{"member_id": int, "embedding": [float, ...]}``.

    Args:
        embedding: Embedding cần so khớp.
        candidates: Danh sách ứng viên.
        threshold: Ngưỡng similarity tối thiểu.
        top_k: Số ứng viên trả về trong ``top_k``.
        min_margin: Biên tối thiểu giữa top-1 và top-2. ``0`` = không kiểm tra.

    Returns:
        Dict gồm ``matched``, ``member_id``, ``similarity``, ``threshold``,
        ``margin``, ``second_similarity``, ``top_k``.
    """
    scored: list[dict[str, Any]] = []

    for candidate in candidates:
        raw = candidate.get("embedding")

        if not raw:
            continue

        similarity = cosine_similarity(embedding, np.asarray(raw, dtype=np.float32))

        scored.append(
            {
                "member_id": candidate.get("member_id"),
                "similarity": round(similarity, 6),
            }
        )

    scored.sort(key=lambda item: item["similarity"], reverse=True)

    best = scored[0] if scored else None
    second = scored[1] if len(scored) > 1 else None

    best_similarity = best["similarity"] if best else 0.0
    second_similarity = second["similarity"] if second else 0.0

    # Biên = độ chênh giữa top-1 và top-2.
    margin = round(best_similarity - second_similarity, 6)

    above_threshold = bool(best and best_similarity >= threshold)

    # Ứng viên đứng đầu vượt ngưỡng nhưng không vượt rõ ứng viên thứ hai
    # → KHÔNG chắc chắn ai là người đúng.
    ambiguous = bool(
        above_threshold
        and min_margin > 0
        and second is not None
        and margin < min_margin
    )

    matched = above_threshold and not ambiguous

    reason = "OK"

    if not above_threshold:
        reason = "BELOW_THRESHOLD"
    elif ambiguous:
        reason = "AMBIGUOUS_MATCH"

    return {
        "matched": matched,
        "member_id": best["member_id"] if matched else None,
        "similarity": best_similarity,
        "threshold": threshold,
        "margin": margin,
        "second_similarity": second_similarity,
        "min_margin": min_margin,
        "reason": reason,
        "top_k": scored[:top_k],
    }


def verify_against(
    embedding: np.ndarray,
    reference: np.ndarray,
    threshold: float,
    min_margin: float = 0.0,
    challengers: list[dict[str, Any]] | None = None,
) -> dict[str, Any]:
    """Xác minh 1-1 một embedding với một embedding tham chiếu.

    Dùng cho luồng điểm danh (mỗi thành viên có đúng 1 template).

    Args:
        embedding: Embedding cần xác minh.
        reference: Embedding tham chiếu đã đăng ký.
        threshold: Ngưỡng similarity tối thiểu.
        min_margin: Biên tối thiểu giữa ứng viên đúng và ứng viên "gần giống
            nhất" khác. ``0`` = không kiểm tra.
        challengers: Danh sách embedding của các thành viên KHÁC cùng tổ
            chức — dùng để tính biên.

    GHI CHÚ VỀ BIÊN
    --------------
    Ngưỡng đơn thuần không đủ: hai sinh viên rất giống mặt (anh em, sinh
    đôi) đều có thể vượt ngưỡng so với template của nhau. Nếu ứng viên
    đúng không **vượt rõ** ứng viên gần giống nhất thì không đủ tin cậy →
    trả ``AMBIGUOUS_MATCH`` để từ chối thay vì chấp nhận nhầm.
    """
    similarity = cosine_similarity(embedding, np.asarray(reference, dtype=np.float32))
    matched = similarity >= threshold

    result: dict[str, Any] = {
        "matched": matched,
        "similarity": round(similarity, 6),
        "threshold": threshold,
        "margin": 0.0,
        "second_similarity": 0.0,
        "min_margin": min_margin,
        "reason": "OK" if matched else "BELOW_THRESHOLD",
    }

    if not min_margin or min_margin <= 0 or not challengers:
        return result

    # Tính similarity với các ứng viên khác → lấy giá trị cao nhất.
    second = 0.0

    for candidate in challengers:
        raw = candidate.get("embedding") if isinstance(candidate, dict) else candidate

        if not raw:
            continue

        value = cosine_similarity(embedding, np.asarray(raw, dtype=np.float32))

        if value > second:
            second = value

    margin = round(similarity - second, 6)

    result["second_similarity"] = round(second, 6)
    result["margin"] = margin

    # Vượt ngưỡng nhưng không vượt rõ ứng viên gần giống nhất → không chắc.
    if matched and margin < min_margin:
        result["matched"] = False
        result["reason"] = "AMBIGUOUS_MATCH"

    return result
