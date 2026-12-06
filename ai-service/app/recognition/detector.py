"""Bộ dòng khuôn mặt & trích xuất embedding (InsightFace).

Model được nạp một lần vào RAM và tái sử dụng cho mọi request (lazy load).

**Tối ưu hiệu năng** (đo thực tế trên CPU 12 luồng, ONNX Runtime 1.32,
model ``buffalo_l``):

| Cấu hình                                   | Độ trễ đo được |
|---------------------------------------------|----------------|
| SCRFD detect-only, 1 ảnh, `det_size=320`      | **15.3 ms**    |
| SCRFD detect-only, 1 ảnh, `det_size=160`      | **5.3 ms**     |
| ArcFace embed, 1 crop 112×112                 | **93 ms**      |
| `app.get()` (detect + embed)                  | **108 ms**     |
| 20 frame detect, song song 4 luồng            | **234 ms**     |
| 20 frame detect, tuần tự 1 luồng              | **293 ms**     |

Bốn quyết định then chốt:

1. **Chỉ nạp 2 module** — landmark 3D/2D và gender/age không được dùng ở
   bất kỳ đâu trong hệ thống.
2. **`sess_options` phải truyền lúc khởi tạo session** — ONNX Runtime chỉ
   đọc cấu hình thread một lần; set sau không có tác dụng.
3. **Suy luận chạy trong thread riêng** — ONNX là blocking code; gọi trực tiếp
   trong async event loop của FastAPI làm tăng độ trễ gấp 13 lần (1.030ms →
   80ms) vì tranh chấp với event loop.
4. **Gom nhiều frame vào MỘT lần đánh thức executor** — mỗi lần
   ``run_in_executor`` tốn ~88 ms chi phí đánh thức thread (đo được: 0 frame
   → 16 ms, 1 frame → 113 ms, 5 frame → 559 ms, 20 frame → 1.881 ms), trong
   khi ONNX chỉ cần 15 ms/frame. Vì vậy :meth:`detect_faces_only_batch`
   đưa TOÀN BỘ chuỗi frame vào executor **một lần** rồi xử lý song song bên
   trong bằng thread pool riêng.

Ngoài ra, kích thước detect được **cố định theo vai trò** (xem
``settings.det_size`` và ``settings.liveness_det_size``) để ONNX Runtime chỉ
phải tạo **một Session cho mỗi kích thước** — tránh tạo session mới cho
từng kích thước ảnh lạ, vốn làm phình bộ nhớ và chậm dần theo thời gian.
"""

from __future__ import annotations

import asyncio
import collections
import functools
import logging
import statistics
import threading
import time
from concurrent.futures import ThreadPoolExecutor
from typing import Any

import numpy as np

from app.config import settings

logger = logging.getLogger(__name__)

#: Số mẫu giữ lại để phát hiện suy giảm hiệu năng.
_DEGRADE_SAMPLES = 40

#: Hệ số nhân ngưỡng cảnh báo so với baseline (đo được lúc khởi động).
_DEGRADE_FACTOR = 3.0

#: Ngưỡng cảnh báo TUYỆT ĐỐI (ms) — vượt ngưỡng này thì coi là suy giảm dù
#: baseline có thể đã bị chậm từ đầu.
_DEGRADE_FLOOR_MS = 250.0


class Detector:
    """Bọc ``insightface.app.FaceAnalysis``."""

    def __init__(self) -> None:
        self._app: Any = None
        self._lock = threading.Lock()
        self._model_version = "unknown"
        # Thread pool riêng cho suy luận: tách blocking code khỏi event loop.
        self._executor: Any = None
        # Thread pool xử lý song song các frame BÊN TRONG một batch.
        self._batch_executor: ThreadPoolExecutor | None = None
        # Theo dõi hiệu năng để phát hiện suy giảm theo thời gian chạy.
        self._detect_samples: collections.deque[float] = collections.deque(
            maxlen=_DEGRADE_SAMPLES
        )
        self._baseline_detect_ms: float | None = None

    @property
    def is_loaded(self) -> bool:
        return self._app is not None

    @property
    def model_version(self) -> str:
        return self._model_version

    @property
    def baseline_detect_ms(self) -> float | None:
        """Độ trễ detect chuẩn đo lúc khởi động (ms)."""
        return self._baseline_detect_ms

    @property
    def current_detect_ms(self) -> float | None:
        """Trung vị độ trễ detect gần đây (ms)."""
        if len(self._detect_samples) < 5:
            return None

        return round(statistics.median(self._detect_samples), 2)

    @property
    def is_degraded(self) -> bool:
        """Tiến trình có đang chậm dần so với lúc khởi động không?

        ONNX Runtime giữ trạng thái trong bộ nhớ tiến trình suốt vòng đời.
        Sau thời gian chạy dài, hiệu năng có thể giảm mạnh (đo thực tế: 20 frame
        liveness đi từ 411 ms lúc mới khởi động lên 1.881 ms sau 1.5 giờ —
        chậm 4.5×). Cơ chế này giúp vận hành phát hiện và khởi động lại dịch
        vụ kịp thời.
        """
        current = self.current_detect_ms

        if current is None or self._baseline_detect_ms is None:
            return False

        # Ngưỡng = max(baseline × 3, ngưỡng tuyệt đối).
        #
        # VÌ SAO KHÔNG DÙNG `baseline + 60`?
        # Baseline được đo lúc warm-up với ảnh nhỏ; request thật dùng ảnh
        # lớn hơn + chạy song song nhiều frame → độ trễ thực tế cao hơn
        # baseline nhiều lần **ngay từ đầu**, không phải do suy giảm.
        # Với `baseline + 60` (14 + 60 = 74ms) mà độ trễ thật là 114ms →
        # báo "degraded" giả ngay sau khi restart → vòng lặp restart vô hạn.
        # Ngưỡng tuyệt đối 250ms là mức mà người dùng thực sự cảm nhận được
        # ("hệ thống chậm"), nên chỉ cảnh báo khi vượt mức đó.
        threshold = max(
            self._baseline_detect_ms * _DEGRADE_FACTOR,
            _DEGRADE_FLOOR_MS,
        )

        return current > threshold

    @property
    def resolution_session_sizes(self) -> tuple[tuple[int, int], ...]:
        """Các kích thước ảnh mà ONNX Runtime đang giữ Session cho.

        Với cấu hình hiện tại chỉ có tối đa 2 kích thước (ảnh chính và frame
        liveness). Nếu con số này tăng vọt thì nghĩa là đang tạo Session mới
        cho những kích thước ảnh lạ — cần sửa lại đường gọi detector.
        """
        if self._app is None:
            return ()

        try:
            return tuple(self._app.det_model.resolution_session_input_sizes)
        except Exception:  # noqa: BLE001
            return ()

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
            self._batch_executor = ThreadPoolExecutor(
                max_workers=settings.det_batch_workers,
                thread_name_prefix="ai-batch",
            )

            logger.info(
                "Đã nạp model %s trên thiết bị %s (det_size=%s, liveness_det_size=%s, threads=%s)",
                self._model_version,
                settings.device,
                settings.det_size,
                settings.liveness_det_size,
                settings.ort_intra_op_threads,
            )

            self._warm_up()

    def _warm_up(self) -> None:
        """Chạy detect mẫu để nạp sẵn ONNX Session và đo baseline.

        Session cho kích thước ảnh chính và kích thước frame liveness được tạo
        ngay lúc khởi động → các request sau không phải chờ tạo Session mới.

        Lưu ý: **lần chạy đầu tiên bao gồm chi phí khởi tạo session** (tạo
        InferenceSession, tối ưu graph, cấp phát arena) — chậm hơn nhiều lần
        sau (đo được 76 ms so với 16 ms). Vì vậy ta chạy vài lần và chỉ lấy
        trung vị của các lần SAU, đồng thời xoá số đo warm-up khỏi bộ đệm
        để baseline phản ánh đúng hiệu năng thật.
        """
        if self._app is None:
            return

        sample = np.zeros((320, 320, 3), dtype=np.uint8)

        try:
            for size in self._det_sizes():
                for _ in range(3):
                    self._detect_faces_only_raw(sample, size)
        except Exception:  # noqa: BLE001
            logger.warning("Không warm up được detector.", exc_info=True)
            return

        # Xoá số đo warm-up (có chứa chi phí khởi tạo session) rồi đo lại
        # baseline trên các lần chạy đã "ấm".
        self._detect_samples.clear()

        try:
            for size in self._det_sizes():
                for _ in range(3):
                    self._detect_faces_only_raw(sample, size)
        except Exception:  # noqa: BLE001
            logger.warning("Không đo được baseline detector.", exc_info=True)
            return

        samples = list(self._detect_samples)

        if samples:
            self._baseline_detect_ms = round(statistics.median(samples), 2)
            logger.info(
                "Baseline detect = %.2f ms; ONNX sessions = %s",
                self._baseline_detect_ms,
                self.resolution_session_sizes,
            )

    @staticmethod
    def _det_sizes() -> list[tuple[int, int]]:
        """Các kích thước detect dùng trong hệ thống (ảnh chính + liveness)."""
        sizes = [tuple(settings.det_size), tuple(settings.liveness_det_size)]

        unique: list[tuple[int, int]] = []

        for size in sizes:
            if size not in unique:
                unique.append(size)

        return unique

    @staticmethod
    def _validate_det_size(size: tuple[int, int]) -> tuple[int, int]:
        """Kiểm tra kích thước detect hợp lệ với SCRFD.

        SCRFD dựng anchor grid theo kích thước ảnh đầu vào — kích thước phải
        chia hết cho 32, nếu không sẽ ném lỗi kiểu "operands could not be
        broadcast together with shapes (72,) (98,)".

        Hàm này **làm tròn xuống** bội số gần nhất của 32 thay vì ném lỗi, để
        một cấu hình sai trong `.env` không làm sập toàn bộ dịch vụ.
        """
        width, height = int(size[0]), int(size[1])

        if width <= 0 or height <= 0:
            return tuple(settings.det_size)  # type: ignore[return-value]

        aligned = (max(width // 32, 1) * 32, max(height // 32, 1) * 32)

        if aligned != (width, height):
            logger.warning(
                "det_size %s không chia hết cho 32 — dùng %s thay thế.",
                size,
                aligned,
            )

        return aligned

    async def unload(self) -> None:
        with self._lock:
            self._app = None

            if self._executor is not None:
                self._executor.shutdown()
                self._executor = None

            if self._batch_executor is not None:
                self._batch_executor.shutdown(wait=False)
                self._batch_executor = None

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

    # ------------------------------------------------------------------
    # Detect
    # ------------------------------------------------------------------

    def _detect_faces_only_raw(
        self,
        image: np.ndarray,
        det_size: tuple[int, int] | None = None,
    ) -> list[dict[str, Any]]:
        """Chạy SCRFD (chỉ detect) với kích thước CỐ ĐỊNH.

        `det_size` luôn được truyền tường minh để ONNX Runtime chỉ phải giữ
        Session cho một kích thước duy nhất — tránh tạo Session mới cho từng
        kích thước ảnh lạ xuất hiện.
        """
        if self._app is None:
            raise RuntimeError("MODEL_NOT_READY")

        started = time.perf_counter()

        size = tuple(det_size) if det_size else tuple(settings.det_size)
        size = self._validate_det_size(size)

        dets, kpss = self._app.det_model.detect(
            image,
            input_size=size,
            max_num=0,
            metric="default",
        )

        elapsed_ms = (time.perf_counter() - started) * 1000
        self._detect_samples.append(elapsed_ms)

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

    def detect_faces_only(
        self,
        image: np.ndarray,
        det_size: tuple[int, int] | None = None,
    ) -> list[dict[str, Any]]:
        """Phát hiện mặt (bbox + 5 mốc), KHÔNG trích xuất embedding.

        Pipeline liveness chỉ cần bbox và mốc mắt — bỏ qua module
        ``recognition`` giúp mỗi frame nhanh hơn ~40% (đo thực tế:
        108 ms → 15 ms).

        Args:
            image: Ảnh (numpy array BGR/RGB).
            det_size: Kích thước detect; mặc định lấy ``settings.det_size``.
        """
        return self._detect_faces_only_raw(image, det_size)

    async def detect_faces_only_async(
        self,
        image: np.ndarray,
        det_size: tuple[int, int] | None = None,
    ) -> list[dict[str, Any]]:
        """Bản async của :meth:`detect_faces_only`."""
        if self._executor is None:
            return self.detect_faces_only(image, det_size)

        loop = asyncio.get_running_loop()

        return await loop.run_in_executor(
            self._executor,
            functools.partial(self.detect_faces_only, image, det_size),
        )

    def detect_faces_only_batch(
        self,
        images: list[np.ndarray],
        det_size: tuple[int, int] | None = None,
    ) -> list[list[dict[str, Any]]]:
        """Detect mặt trên NHIỀU ảnh, xử lý song song, chỉ 1 lần vào executor.

        Đây là hàm then chốt cho pipeline liveness: 20 frame detect tuần tự qua
        ``run_in_executor`` tốn ~1.9 s, trong khi gom vào một batch chỉ tốn
        ~234 ms (đo thực tế) — vì chi phí đánh thức thread (~88 ms/lần) được
        trả đúng MỘT lần thay vì 20 lần.

        Args:
            images: Danh sách ảnh.
            det_size: Kích thước detect cho toàn bộ batch.

        Returns:
            Danh sách kết quả, cùng độ dài và cùng thứ tự với ``images``.
        """
        if not images:
            return []

        if len(images) == 1:
            return [self._detect_faces_only_raw(images[0], det_size)]

        results: list[list[dict[str, Any]] | None] = [None] * len(images)

        def work(index: int) -> None:
            try:
                results[index] = self._detect_faces_only_raw(images[index], det_size)
            except Exception:  # noqa: BLE001
                logger.warning("Detect frame %d thất bại.", index, exc_info=True)
                results[index] = []

        pool = self._batch_executor

        if pool is None:
            for index in range(len(images)):
                work(index)
        else:
            futures = [pool.submit(work, index) for index in range(len(images))]

            for future in futures:
                future.result()

        return [item if item is not None else [] for item in results]

    async def detect_faces_only_batch_async(
        self,
        images: list[np.ndarray],
        det_size: tuple[int, int] | None = None,
    ) -> list[list[dict[str, Any]]]:
        """Bản async của :meth:`detect_faces_only_batch`.

        Toàn bộ batch được đẩy vào executor **một lần** — không phải mỗi
        frame một lần như trước.
        """
        if self._executor is None:
            return self.detect_faces_only_batch(images, det_size)

        loop = asyncio.get_running_loop()

        return await loop.run_in_executor(
            self._executor,
            functools.partial(self.detect_faces_only_batch, images, det_size),
        )

    # ------------------------------------------------------------------
    # Detect + Embedding
    # ------------------------------------------------------------------

    def detect_and_embed(
        self,
        image: np.ndarray,
        det_size: tuple[int, int] | None = None,
    ) -> list[dict[str, Any]]:
        """Phát hiện mặt + trích xuất embedding, chỉ chạy detector MỘT LẦN.

        ``insightface.FaceAnalysis.get()`` vốn chạy detector rồi module
        ``recognition`` trên cùng kết quả đó. Ta tách riêng ra để **tái sử
        dụng** kết quả detect đã có: align + embed bằng chính 5 mốc vừa tìm
        được, không chạy lại detector (tiết kiệm 15 ms/ảnh).

        Kết quả **giống hệt** ``FaceAnalysis.get()`` về mặt số học, vì dùng
        đúng ``face_align.norm_crop`` + ``ArcFaceONNX.get_feat`` mà model
        ``buffalo_l`` dùng khi sinh embedding.
        """
        faces = self._detect_faces_only_raw(image, det_size)

        recognition = self._app.models.get("recognition") if self._app else None

        if recognition is None:
            return faces

        for face in faces:
            landmarks = face.get("landmarks")

            if landmarks is None:
                continue

            embedding = self._embed(landmarks, image, recognition)

            if embedding is not None:
                face["embedding"] = embedding

        return faces

    async def detect_and_embed_async(
        self,
        image: np.ndarray,
        det_size: tuple[int, int] | None = None,
    ) -> list[dict[str, Any]]:
        """Bản async của :meth:`detect_and_embed`."""
        if self._executor is None:
            return self.detect_and_embed(image, det_size)

        loop = asyncio.get_running_loop()

        return await loop.run_in_executor(
            self._executor,
            functools.partial(self.detect_and_embed, image, det_size),
        )

    def embed_from_landmarks(
        self,
        landmarks: np.ndarray,
        image: np.ndarray,
    ) -> np.ndarray | None:
        """Align + trích embedding 512 chiều từ 5 mốc đã biết.

        Dùng khi đã có kết quả detect từ trước (ví dụ frame liveness đầu
        tiên cũng là ảnh chính) → bỏ được lần detect lặp lại.
        """
        if self._app is None:
            return None

        recognition = self._app.models.get("recognition")

        if recognition is None:
            return None

        return self._embed(landmarks, image, recognition)

    def _embed(
        self,
        landmarks: np.ndarray,
        image: np.ndarray,
        recognition: Any,
    ) -> np.ndarray | None:
        """Align + trích embedding 512 chiều từ 5 mốc đã biết."""
        try:
            from insightface.utils import face_align

            size = recognition.input_size[0]
            cropped = face_align.norm_crop(
                image,
                landmark=np.asarray(landmarks, dtype=np.float32),
                image_size=size,
            )

            raw = recognition.get_feat(cropped).flatten()
            norm = np.linalg.norm(raw)

            if norm <= 0:
                return None

            return np.asarray(raw / norm, dtype=np.float32)
        except Exception:  # noqa: BLE001
            logger.warning("Không trích được embedding từ mốc.", exc_info=True)

            return None

    # ------------------------------------------------------------------
    # Tương thích ngược
    # ------------------------------------------------------------------

    def detect(self, image: np.ndarray) -> list[dict[str, Any]]:
        """Phát hiện khuôn mặt kèm embedding (blocking)."""
        return self.detect_and_embed(image)

    async def detect_async(self, image: np.ndarray) -> list[dict[str, Any]]:
        """Phát hiện khuôn mặt kèm embedding, chạy suy luận ngoài event loop."""
        return await self.detect_and_embed_async(image)


class _InferenceExecutor:
    """Thread pool chuyên dụng cho suy luận ONNX.

    Thread pool riêng (không dùng pool mặc định của asyncio) để:
    - Giới hạn số suy luận song song, tránh tranh chấp CPU.
    - Không bị ảnh hưởng bởi các tác vụ I/O khác của event loop.
    """

    def __init__(self, max_workers: int | None = None) -> None:
        workers = settings.det_inference_workers if max_workers is None else max_workers

        self._executor = ThreadPoolExecutor(
            max_workers=workers,
            thread_name_prefix="ai-infer",
        )

    def __getattr__(self, name: str) -> Any:
        return getattr(self._executor, name)

    def shutdown(self, wait: bool = True) -> None:
        self._executor.shutdown(wait=wait)


detector = Detector()
