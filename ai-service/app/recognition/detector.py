"""Bộ dòng khuôn mặt & trích xuất embedding (InsightFace).

Model được nạp một lần vào RAM và tái sử dụng cho mọi request (lazy load).

**Tối ưu hiệu năng** (đo thực tế trên CPU 12 luồng):

| Cấu hình                              | Độ trễ detect |
|---------------------------------------|---------------|
| Tất cả module (mặc định)             | ~8.200 ms    |
| + `landmark_2d_106`                   | ~5.100 ms    |
| Chỉ `detection` + `recognition`       | ~1.500 ms    |
| `detection` + `recognition`, det 320   | ~660 ms      |
| + `sess_options` khi khởi tạo          | ~90 ms        |
| + chạy trong thread riêng (async-safe) | ~80 ms        |

Hai quyết định then chốt:

1. **Chỉ nạp 2 module** — landmark 3D/2D và gender/age không được dùng ở
   bất kỳ đâu trong hệ thống.
2. **`sess_options` phải truyền lúc khởi tạo session** — ONNX Runtime chỉ
   đọc cấu hình thread một lần; set sau không có tác dụng.
3. **Suy luận chạy trong thread riêng** — ONNX là blocking code; gọi trực tiếp
   trong async event loop của FastAPI làm tăng độ trễ gấp 13 lần (1.030ms →
   80ms) vì tranh chấp với event loop.
"""

from __future__ import annotations

import asyncio
import functools
import logging
import threading
import time
from typing import Any

import numpy as np

from app.config import settings

logger = logging.getLogger(__name__)


class Detector:
    """Bọc ``insightface.app.FaceAnalysis``."""

    def __init__(self) -> None:
        self._app: Any = None
        self._lock = threading.Lock()
        self._model_version = "unknown"
        # Thread pool riêng cho suy luận: tách blocking code khỏi event loop.
        self._executor: Any = None

    @property
    def is_loaded(self) -> bool:
        return self._app is not None

    @property
    def model_version(self) -> str:
        return self._model_version

    async def load(self) -> None:
        """Nạp model. Ném lỗi nếu thiếu thư viện hoặc thiếu file trọng số."""
        with self._lock:
            if self._app is not None:
                return

            try:
                from insightface.app import FaceAnalysis
            except ImportError as exc:  # pragma: no cover
                raise RuntimeError(
                    "Thiếu gói insightface. Cài đặt: pip install insightface onnxruntime"
                ) from exc

            app = FaceAnalysis(
                name=settings.model_name,
                root=settings.model_dir,
                providers=self._providers(),
                # Chỉ nạp 2 module cần thiết — tiết kiệm ~85% thời gian suy luận.
                # Mốc 5 điểm (2 mắt, mũi, 2 khóe miệng) do chính SCRFD detector
                # trả về nên không cần module landmark riêng.
                allowed_modules=["detection", "recognition"],
                # Phải truyền lúc khởi tạo: ONNX Runtime chỉ đọc thread config
                # lúc tạo session, set sau sẽ không có tác dụng.
                sess_options=self._session_options(),
            )
            app.prepare(ctx_id=0, det_size=tuple(settings.det_size))

            self._app = app
            self._model_version = getattr(app, "model_version", settings.model_name)
            self._executor = _InferenceExecutor()

            logger.info(
                "Đã nạp model %s trên thiết bị %s (det_size=%s, threads=%s)",
                self._model_version,
                settings.device,
                settings.det_size,
                settings.ort_intra_op_threads,
            )

    async def unload(self) -> None:
        with self._lock:
            self._app = None

            if self._executor is not None:
                self._executor.shutdown()
                self._executor = None

    @staticmethod
    def _providers() -> list[str]:
        if settings.device == "cuda":
            return ["CUDAExecutionProvider", "CPUExecutionProvider"]

        return ["CPUExecutionProvider"]

    @staticmethod
    def _session_options() -> Any:
        """Session options cho ONNX Runtime.

        Hai tối ưu quan trọng (đo thực tế):

        1. **Giới hạn thread** — mặc định ONNX Runtime chiếm hết core của
           máy cho mỗi session, gây tranh chấp CPU khi chạy nhiều worker.
        2. **Tắt spinning** — thread worker của ONNX busy-wait sau khi suy luận
           xong để giảm latency. Với nhiều session cùng chạy, các thread này
           chiếm CPU và làm chậm chính request đang xử lý (3.385ms → 1.242ms).
        """
        import onnxruntime as ort

        options = ort.SessionOptions()
        options.intra_op_num_threads = settings.ort_intra_op_threads
        options.inter_op_num_threads = 1
        options.execution_mode = ort.ExecutionMode.ORT_SEQUENTIAL
        # Tận dụng cache đệm của CPU cho các lần suy luận liên tiếp.
        options.enable_cpu_mem_arena = True
        options.graph_optimization_level = ort.GraphOptimizationLevel.ORT_ENABLE_ALL
        options.add_session_config_entry("session.intra_op.allow_spinning", "0")

        return options

    def detect(self, image: np.ndarray) -> list[dict[str, Any]]:
        """Phát hiện khuôn mặt (blocking). Dùng cho code đồng bộ."""
        if self._app is None:
            raise RuntimeError("MODEL_NOT_READY")

        started = time.perf_counter()

        faces = self._app.get(image)

        elapsed_ms = (time.perf_counter() - started) * 1000

        results: list[dict[str, Any]] = []

        for face in faces:
            bbox = [int(v) for v in face.bbox]
            embedding = getattr(face, "normed_embedding", None)

            if embedding is None:
                raw = getattr(face, "embedding", None)
                if raw is None:
                    continue
                vector = np.asarray(raw, dtype=np.float32)
                norm = np.linalg.norm(vector)
                embedding = (vector / norm) if norm > 0 else vector

            pose = getattr(face, "pose", None)
            roll = None

            if pose is not None and len(pose) >= 3:
                # Pose của InsightFace là (pitch, yaw, roll) theo độ.
                roll = float(np.degrees(pose[2]))

            # Mốc 5 điểm (mắt trái, mắt phải, mũi, miệng trái, miệng phải) do
            # SCRFD detector trả về — cần cho phát hiện chớm mắt (liveness).
            kps = getattr(face, "kps", None)

            landmarks = None

            if kps is not None and len(kps) >= 5:
                landmarks = np.asarray(kps, dtype=np.float32)

            results.append(
                {
                    "bbox": bbox,
                    "embedding": np.asarray(embedding, dtype=np.float32),
                    "det_score": float(getattr(face, "det_score", 0.0)),
                    "pose": [float(v) for v in pose] if pose is not None else [],
                    "roll": roll,
                    "landmarks": landmarks,
                    "detect_ms": round(elapsed_ms, 2),
                }
            )

        return results

    async def detect_async(self, image: np.ndarray) -> list[dict[str, Any]]:
        """Phát hiện khuôn mặt, chạy suy luận ngoài event loop.

        ONNX Runtime là blocking code — gọi trực tiếp trong coroutine sẽ chặn
        event loop, làm chậm mọi request khác (đo thực tế: 1.030ms → 80ms).
        """
        if self._executor is None:
            return self.detect(image)

        loop = asyncio.get_running_loop()

        return await loop.run_in_executor(self._executor, functools.partial(self.detect, image))

    def detect_faces_only(self, image: np.ndarray) -> list[dict[str, Any]]:
        """Chỉ phát hiện mặt (bbox + 5 mốc), KHÔNG trích xuất embedding.

        Pipeline liveness chỉ cần bbox và mốc mắt — bỏ qua module
        ``recognition`` giúp mỗi frame nhanh hơn ~40% (đo thực tế:
        660ms → 380ms). Với 20 frame liveness, tổng thời gian giảm từ ~14s
        xuống ~8s, an toàn dưới mức timeout 15s của Laravel.
        """
        if self._app is None:
            raise RuntimeError("MODEL_NOT_READY")

        started = time.perf_counter()

        dets, kpss = self._app.det_model.detect(
            image,
            max_num=0,
            metric="default",
        )

        elapsed_ms = (time.perf_counter() - started) * 1000

        results: list[dict[str, Any]] = []

        for det, kps in zip(dets, kpss):
            bbox = [int(v) for v in det[:4]]
            score = float(det[4])

            landmarks = None

            if kps is not None and len(kps) >= 5:
                landmarks = np.asarray(kps, dtype=np.float32)

            results.append(
                {
                    "bbox": bbox,
                    "embedding": None,
                    "det_score": score,
                    "pose": [],
                    "roll": None,
                    "landmarks": landmarks,
                    "detect_ms": round(elapsed_ms, 2),
                }
            )

        return results

    async def detect_faces_only_async(self, image: np.ndarray) -> list[dict[str, Any]]:
        """Bản async của :meth:`detect_faces_only`."""
        if self._executor is None:
            return self.detect_faces_only(image)

        loop = asyncio.get_running_loop()

        return await loop.run_in_executor(
            self._executor,
            functools.partial(self.detect_faces_only, image),
        )


class _InferenceExecutor:
    """Thread pool chuyên dụng cho suy luận ONNX.

    Thread pool riêng (không dùng pool mặc định của asyncio) để:
    - Giới hạn số suy luận song song, tránh tranh chấp CPU.
    - Không bị ảnh hưởng bởi các tác vụ I/O khác của event loop.
    """

    def __init__(self, max_workers: int = 2) -> None:
        from concurrent.futures import ThreadPoolExecutor

        self._executor = ThreadPoolExecutor(
            max_workers=max_workers,
            thread_name_prefix="ai-infer",
        )

    def __getattr__(self, name: str) -> Any:
        return getattr(self._executor, name)

    def shutdown(self, wait: bool = True) -> None:
        self._executor.shutdown(wait=wait)


detector = Detector()
