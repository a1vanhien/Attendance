"""Kiểm thử end-to-end AI service qua HTTP (giống hệt cách Laravel gọi).

Cách dùng:
    python scripts/http_smoke_test.py
"""

from __future__ import annotations

import base64
import json
import os
import sys
import urllib.error
import urllib.request

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
FIXTURES = os.path.join(ROOT, "storage", "fixtures")

BASE_URL = os.environ.get("AI_SERVICE_URL", "http://127.0.0.1:8001")
TOKEN = os.environ.get("AI_SERVICE_TOKEN", "dev-token")


def load_image(name: str) -> str:
    path = os.path.join(FIXTURES, f"{name}.jpg")

    with open(path, "rb") as handle:
        return base64.b64encode(handle.read()).decode("ascii")


def post(path: str, payload: dict, token: str | None = TOKEN) -> tuple[int, dict]:
    data = json.dumps(payload).encode("utf-8")

    request = urllib.request.Request(
        f"{BASE_URL}{path}",
        data=data,
        headers={
            "Content-Type": "application/json",
            "X-Service-Token": token or "",
        },
        method="POST",
    )

    try:
        with urllib.request.urlopen(request, timeout=30) as response:
            return response.status, json.loads(response.read().decode("utf-8"))
    except urllib.error.HTTPError as error:
        return error.code, json.loads(error.read().decode("utf-8"))


def main() -> int:
    print(f"AI service: {BASE_URL}\n")

    # 1) Enroll — 3 mẫu người #1.
    print("[1] POST /api/v1/enroll")

    embeddings: list[list[float]] = []

    for sample in (1, 2, 3):
        status, body = post(
            "/api/v1/enroll",
            {
                "member_id": 1,
                "organization_id": 1,
                "image": load_image(f"face_p1_s{sample}"),
            },
        )

        if status != 200:
            print(f"    LỖI ({status}): {body}")
            return 1

        data = body["data"]
        embeddings.append(data["embedding"])
        print(f"    mẫu {sample}: quality={data['quality_score']} size={data['embedding_size']} "
              f"latency={data['latency_ms']}ms")

    # Trung bình thành vector mẫu (giống Laravel).
    template = [
        sum(values[i] for values in embeddings) / len(embeddings)
        for i in range(len(embeddings[0]))
    ]

    norm = sum(value * value for value in template) ** 0.5
    template = [value / norm for value in template]

    # 2) Verify — cùng người.
    print("\n[2] POST /api/v1/verify")

    status, body = post(
        "/api/v1/verify",
        {
            "member_id": 1,
            "organization_id": 1,
            "image": load_image("face_p1_s2"),
            "embedding": template,
        },
    )

    print(f"    cùng người: status={status} verified={body['data']['verified']} "
          f"similarity={body['data']['similarity']} latency={body['data']['latency_ms']}ms")

    same_ok = status == 200 and body["data"]["verified"] is True

    # 3) Verify — người khác.
    print("\n[3] POST /api/v1/verify (người khác)")

    status, body = post(
        "/api/v1/verify",
        {
            "member_id": 2,
            "organization_id": 1,
            "image": load_image("face_p3_s1"),
            "embedding": template,
        },
    )

    print(f"    người khác: status={status} verified={body['data']['verified']} "
          f"similarity={body['data']['similarity']}")

    other_ok = status == 200 and body["data"]["verified"] is False

    # 4) Liveness — frame tĩnh bị chặn.
    print("\n[4] POST /api/v1/liveness")

    static = load_image("face_static")

    status, body = post(
        "/api/v1/liveness",
        {
            "organization_id": 1,
            "member_id": 1,
            "frames": [static for _ in range(5)],
        },
    )

    print(f"    frame tĩnh: status={status} passed={body['data']['liveness_passed']} "
          f"reason={body['data']['reason']}")

    liveness_ok = status == 200 and body["data"]["liveness_passed"] is False

    # 5) Thiếu service token.
    print("\n[5] Thiếu service token")

    status, body = post("/api/v1/verify", {"member_id": 1, "organization_id": 1}, token=None)
    print(f"    status={status} code={body.get('code')}")

    auth_ok = status == 401

    print("\n=== KẾT QUẢ ===")

    for label, passed in [
        ("Enroll trả embedding 512 chiều", len(embeddings[0]) == 512),
        ("Verify cùng người -> khớp", same_ok),
        ("Verify người khác -> không khớp", other_ok),
        ("Liveness frame tĩnh -> bị chặn", liveness_ok),
        ("Thiếu service token -> 401", auth_ok),
    ]:
        print(f"  [{'OK ' if passed else 'FAIL'}] {label}")

    return 0 if all([same_ok, other_ok, liveness_ok, auth_ok]) else 1


if __name__ == "__main__":
    sys.exit(main())
