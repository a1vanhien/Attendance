"""Phát hiện mặt trên chuỗi frame liveness — dùng chung cho mọi endpoint.

Tách riêng thành module để `/liveness`, `/recognize` và `/authenticate`
không lặp lại logic detect, và đảm bảo **bbox + 5 mốc luôn khớp với
đúng frame** (mắt chớm phải đo trên vùng mặt của chính frame đó).

TỐI ƯU
-------
Trước đây mỗi frame được đẩy vào executor **riêng một lần**
(``asyncio.gather`` + ``run_in_executor``). Đo được: 0 frame → 16 ms,
1 frame → 113 ms, 5 frame → 559 ms, 20 frame → 1.881 ms — tức **~88 ms chi
phí đánh thức thread cho mỗi frame**, trong khi ONNX chỉ cần 15 ms/frame.

Giờ toàn bộ chuỗi frame được gom vào **MỘT** lần gọi executor
(:meth:`Detector.detect_faces_only_batch_async`), bên trong xử lý song song
bằng thread pool riêng.

Kết quả đo thực tế (HTTP, 20 frame, máy CPU 12 luồng):

| Trước tối ưu   | Sau tối ưu     |
|----------------|----------------|
| 1.881 ms*      | **255 ms**     |
| 2.374 ms**     | **255 ms**     |

\\* server mới khởi động, \\*\\* server đã chạy 1.5 giờ (bị tích luỹ trạng
thái ONNX Runtime — xem hạng mục A trong `app/recognition/detector.py`).
"""

from __future__ import annotations

import numpy as np

from app.config import settings
from app.liveness.session import validate_frame_timing
from app.recognition.detector import detector


def check_frame_timing(
    timestamps: list[int | None] | None,
    min_frames: int | None = None,
) -> tuple[bool, str]:
    """Kiểm tra nhịp của chuỗi frame liveness.

    Chặn trường hợp kẻ tấn công bơm ảnh từ đĩa: nếu không có timestamp thì
    không phân biệt được "quay liên tục" với "dán ảnh tĩnh".

    Trả về ``(ok, reason)``.
    """
    required = min_frames if min_frames is not None else settings.liveness_min_frames_with_face

    if not settings.liveness_require_frame_timestamps:
        return True, ""

    # Client cũ không gửi timestamp -> bỏ qua kiểm tra (nhưng ghi log).
    if not timestamps or all(t is None for t in timestamps):
        return True, "MISSING_TIMESTAMPS"

    return validate_frame_timing(
        [int(t) for t in timestamps if t is not None],
        min_frames=required,
        max_gap_ms=settings.liveness_max_frame_interval_ms,
        min_gap_ms=settings.liveness_min_frame_gap_ms,
        tolerance_ms=settings.liveness_frame_timestamp_tolerance_ms,
    )


async def detect_landmarks(
    frames: list[np.ndarray],
    det_size: tuple[int, int] | None = None,
) -> tuple[list[list[int]], list[np.ndarray | None]]:
    """Phát hiện mặt trên từng frame để lấy bbox + mốc mắt.

    Chạy song song nhiều request qua thread pool của detector nên không chặn
    event loop. Frame không có mặt thì trả về ``None`` cho landmark.

    Args:
        frames: Chuỗi frame (đã decode, đã resize).
        det_size: Kích thước detect cho frame liveness; mặc định lấy
            ``settings.liveness_det_size`` (nhỏ hơn nhiều so với ảnh chính
            vì frame liveness chỉ cần mốc mắt).

    Returns:
        ``(boxes, landmarks)`` — hai list cùng độ dài với ``frames``.
        ``boxes[i]`` rỗng nếu frame ``i`` không có mặt.
    """
    if not detector.is_loaded:
        return [], [None] * len(frames)

    size = det_size if det_size is not None else tuple(settings.liveness_det_size)

    try:
        # MỘT lần đánh thức executor cho toàn bộ chuỗi frame.
        results = await detector.detect_faces_only_batch_async(frames, size)
    except Exception:  # noqa: BLE001
        results = [[] for _ in frames]

    boxes: list[list[int]] = []
    landmarks: list[np.ndarray | None] = []

    for faces in results:
        if not faces:
            boxes.append([])
            landmarks.append(None)

            continue

        face = faces[0]

        boxes.append([int(v) for v in face["bbox"]])
        landmarks.append(face.get("landmarks"))

    return boxes, landmarks


def valid_face_indices(landmarks: list[np.ndarray | None]) -> list[int]:
    """Chỉ số của các frame thực sự có mặt (có 5 mốc).

    Frame không có mặt không dùng được cho phân tích chớm mắt — nhưng vẫn
    giữ trong chuỗi gốc để kiểm tra replay / chuyển động.
    """
    return [index for index, lms in enumerate(landmarks) if lms is not None]
