"""Đo độ trễ thực tế của AI service qua HTTP."""

from __future__ import annotations

import base64
import json
import os
import statistics
import time
import urllib.request

BASE_URL = os.environ.get("AI_SERVICE_URL", "http://127.0.0.1:8001")
TOKEN = os.environ.get("AI_SERVICE_TOKEN", "dev-token")
IMAGE = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "storage", "fixtures", "face_p1_s1.jpg")


def call(path: str, payload: dict) -> dict:
    data = json.dumps(payload).encode("utf-8")

    request = urllib.request.Request(
        f"{BASE_URL}{path}",
        data=data,
        headers={"Content-Type": "application/json", "X-Service-Token": TOKEN},
        method="POST",
    )

    started = time.perf_counter()

    with urllib.request.urlopen(request, timeout=120) as response:
        body = json.loads(response.read().decode("utf-8"))

    wall = (time.perf_counter() - started) * 1000

    return {"wall_ms": round(wall, 1), "server_ms": body.get("data", {}).get("latency_ms")}


def main() -> int:
    with open(IMAGE, "rb") as handle:
        image = base64.b64encode(handle.read()).decode("ascii")

    payload = {"member_id": 1, "organization_id": 1, "image": image}

    print("Làm nóng (warm-up)...")

    call("/api/v1/enroll", payload)

    walls: list[float] = []
    servers: list[float] = []

    for index in range(5):
        result = call("/api/v1/enroll", payload)
        walls.append(result["wall_ms"])
        servers.append(float(result["server_ms"]))
        print(f"  lần {index + 1}: wall={result['wall_ms']}ms server={result['server_ms']}ms")

    print()
    print(f"wall  p50={statistics.median(walls):.0f}ms  min={min(walls):.0f}ms  max={max(walls):.0f}ms")
    print(f"server p50={statistics.median(servers):.0f}ms  min={min(servers):.0f}ms  max={max(servers):.0f}ms")

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
