"""So khớp embedding bằng cosine similarity."""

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
) -> dict[str, Any]:
    """So khớp một embedding với danh sách candidate.

    Mỗi candidate: ``{"member_id": int, "embedding": [float, ...]}``.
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

    return {
        "matched": bool(best and best["similarity"] >= threshold),
        "member_id": best["member_id"] if best and best["similarity"] >= threshold else None,
        "similarity": best["similarity"] if best else 0.0,
        "threshold": threshold,
        "top_k": scored[:top_k],
    }
