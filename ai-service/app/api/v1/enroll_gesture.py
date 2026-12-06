"""API đăng ký khuôn mặt theo thử thách QUAY HƯỚNG (head-turn) — 1 round-trip.

Triết lý
--------
Thay thế hoàn toàn lớp "màn hình nháy màu" (screen-flash), vốn chỉ hoạt
động khi màn hình nằm SAU LƯNG người dùng (điện thoại) và hỏng trên webcam
laptop. Cơ chế mới dùng **hành động chủ động** của người dùng:

  1. Client xin `/liveness/session` → nhận nonce + chuỗi hướng ngẫu nhiên.
  2. Client hiển thị từng hướng (tiếng Việt + mũi tên), chờ người dùng
     quay đúng rồi **chụp ảnh riêng cho mỗi hướng**.
  3. Client gửi toàn bộ ảnh (kèm nhãn hướng) lên `/enroll/gesture`.
  4. Server TỰ đo lại:
       - đo góc quay từ 5 mốc SCRFD (chống ảnh in / video phát lại),
       - chấm chất lượng TỪNG ảnh (ảnh phải rõ khuôn mặt),
       - trích embedding & gộp bằng trung vị (đa góc),
       - kiểm tra tính nhất quán giữa các ảnh.

Vì sao chống được ảnh in / video?
    Ảnh in là một MẶT PHẲNG: tỷ lệ giữa các mốc KHÔNG BAO GIỜ đổi. Nên
    ảnh in không thể tạo ra `yaw_ratio` lệch sang trái ở bước này rồi lệch
    sang phải ở bước sau — đúng thứ tự ngẫu nhiên mà server yêu cầu.

Ba trạng thái — KHÔNG PHẢI PASS/FAIL
------------------------------------
  ``PASS``          mọi hướng đều đúng → người thật.
  ``FAIL``          có hướng SAI (đã đo được nhưng không đúng) → CHẶN.
  ``INCONCLUSIVE``  không đủ dữ liệu → KHÔNG chặn, chỉ hạ điểm tin cậy.

Phía server làm CHẶT:
  - Gesture challenge FAIL → từ chối đăng ký.
  - Gesture challenge INCONCLUSIVE → từ chối đăng ký (bắt buộc đọc được
    hướng, vì không có bước liveness thay thế).
  - Mỗi ảnh phải đạt chất lượng (rõ, đủ sáng, mặt đủ lớn).
  - Các ảnh phải nhất quán với nhau (cùng một người).
"""

from __future__ import annotations

import logging
import time

import numpy as np
from fastapi import APIRouter
from fastapi.responses import JSONResponse

from app.common.schemas import GestureEnrollRequest
from app.config import settings
from app.liveness.decode import decode_frames
from app.liveness.frames import detect_landmarks
from app.liveness.gesture import (
    consume_gesture,
    get_gesture_directions,
    measure_gesture_response,
)
from app.liveness.session import nonce_store
from app.recognition.crop import crop_face, encode_jpeg
from app.recognition.detector import detector
from app.recognition.multi_frame import build_multi_frame_embeddings
from app.recognition.quality import assess_quality, resize_long_edge

logger = logging.getLogger(__name__)

router = APIRouter(tags=["recognition"])


def _error(message: str, code: str, status: int = 422, **extra) -> JSONResponse:
    """Trả lỗi nghiệp vụ với cấu trúc thống nhất."""
    return JSONResponse(
        status_code=status,
        content={
            "success": False,
            "message": message,
            "code": code,
            "data": extra,
        },
    )


def _group_frames_by_direction(
    frames: list[np.ndarray],
    directions: list[str | None],
) -> dict[str, list[np.ndarray]]:
    """Chia frame theo nhãn hướng (frame không nhãn bị bỏ qua)."""
    grouped: dict[str, list[np.ndarray]] = {}

    for frame, direction in zip(frames, directions):
        if not direction:
            continue

        grouped.setdefault(direction, []).append(frame)

    return grouped


def _pick_avatar_image(
    cropped_by_direction: dict[str, list[str]],
    fallback: list[str],
) -> str:
    """Chọn ảnh làm ĐẠI DIỆN (avatar) từ các ảnh crop theo hướng.

    ƯU TIÊN ảnh ``center`` (nhìn thẳng) — đối xứng, đủ 2 mắt, mũi chính
    giữa → đại diện nhìn tự nhiên. Ảnh quay nghiêng làm đại diện bị méo và
    trông "lệch" so với người thật.

    Nếu không có ảnh ``center`` (client cũ, hoặc ảnh chính diện bị loại vì
    chất lượng) → lấy ảnh đầu tiên của hướng đầu tiên có sẵn.
    """
    center_images = cropped_by_direction.get("center") or []

    if center_images:
        return center_images[0]

    # Fallback: hướng nào có ảnh thì lấy ảnh đầu tiên của hướng đó.
    for direction in ("center", "left", "right", "up", "down"):
        images = cropped_by_direction.get(direction) or []

        if images:
            return images[0]

    return fallback[0] if fallback else ""


def _bbox_from(box, landmark) -> list[float] | None:
    """Suy ra bbox ``[x1, y1, x2, y2]`` từ box hoặc 5 mốc.

    ``detect_landmarks`` trả về ``[]`` (rỗng) cho frame không có mặt.
    """
    if box is not None and len(box) == 4:
        return [float(v) for v in box]

    if landmark is not None:
        points = np.asarray(landmark, dtype=np.float32)

        if points.size:
            return [
                float(points[:, 0].min()),
                float(points[:, 1].min()),
                float(points[:, 0].max()),
                float(points[:, 1].max()),
            ]

    return None


def _enroll_error_message(reason: str | None, usable: int) -> str:
    """Thông báo lỗi thân thiện cho người dùng."""
    if reason == "INSUFFICIENT_SAMPLES":
        return (
            f"Chỉ đọc rõ khuôn mặt ở {usable} ảnh — vui lòng giữ khuôn mặt "
            "rõ nét, đủ sáng và ổn định trước camera rồi thử lại."
        )

    if reason == "INCONSISTENT_SAMPLES":
        return (
            "Các ảnh không khớp nhau — vui lòng giữ yên khuôn mặt, "
            "không chuyển người trong lúc quay hướng."
        )

    return "Không đăng ký được khuôn mặt — vui lòng thử lại."


@router.post("/enroll/gesture")
async def enroll_gesture(payload: GestureEnrollRequest) -> JSONResponse:
    """Đăng ký khuôn mặt bằng chuỗi ảnh chụp theo hướng quay."""
    started = time.perf_counter()

    if not detector.is_loaded:
        return _error("Model chưa sẵn sàng.", "MODEL_NOT_READY", 503)

    if not payload.direction_frames:
        return _error("Không có ảnh nào được gửi.", "NO_FRAMES")

    if not payload.directions:
        return _error("Thiếu chuỗi hướng thử thách.", "NO_DIRECTION_SEQUENCE")

    # Nonce: bắt buộc — chuỗi hướng gắn với nonce này, dùng một lần.
    if settings.liveness_require_nonce and not nonce_store.consume(payload.liveness_nonce):
        return _error(
            "Phiên kiểm tra sống không hợp lệ hoặc đã hết hạn — vui lòng tải lại trang.",
            "INVALID_LIVENESS_SESSION",
        )

    # ------------------------------------------------------------------
    # Chuỗi hướng: phải ĐÚNG chuỗi server đã cấp cho nonce này.
    # ------------------------------------------------------------------
    #
    # Nếu tin client gửi lại `directions` thì kẻ tấn công tự chọn hướng dễ
    # (chỉ cần hơi nghiêng đầu) rồi gửi lên → vượt qua được. Vì vậy server
    # so với chuỗi ĐÃ LƯU theo nonce.
    expected_directions = get_gesture_directions(payload.liveness_nonce)

    if expected_directions is None:
        return _error(
            "Thử thách quay hướng không còn hiệu lực — vui lòng tải lại trang.",
            "INVALID_GESTURE_CHALLENGE",
        )

    if tuple(payload.directions) != expected_directions:
        return _error(
            "Chuỗi hướng quay không khớp — vui lòng tải lại trang.",
            "DIRECTION_SEQUENCE_MISMATCH",
        )

    # Chỉ dùng được một lần → xoá khỏi kho sau khi đã đối chiếu.
    consume_gesture(payload.liveness_nonce)

    # ------------------------------------------------------------------
    # Giải mã ảnh
    # ------------------------------------------------------------------
    try:
        frames, _timestamps, directions = decode_frames(payload.direction_frames, max_frames=24)
    except Exception as exc:  # noqa: BLE001
        return _error(str(exc), "INVALID_IMAGE")

    if not frames:
        return _error("Không giải mã được ảnh nào.", "INVALID_IMAGE")

    # ------------------------------------------------------------------
    # Lớp 1 — ĐO GÓC QUAY (chống ảnh in / video phát lại)
    # ------------------------------------------------------------------
    frames_by_direction = _group_frames_by_direction(frames, directions)

    boxes, landmarks = await detect_landmarks(frames)

    # Gom mốc theo hướng — PHẢI giữ đúng độ dài tương ứng từng nhóm.
    landmarks_by_direction: dict[str, list[np.ndarray | None]] = {}

    for direction, group in frames_by_direction.items():
        landmarks_by_direction[direction] = []

    for index, direction in enumerate(directions):
        if not direction:
            continue

        landmark = landmarks[index] if index < len(landmarks) else None

        landmarks_by_direction.setdefault(direction, []).append(landmark)

    gesture_result = measure_gesture_response(
        frames_by_direction,
        landmarks_by_direction=landmarks_by_direction,
        expected_directions=list(expected_directions),
        # Tư thế trung tính do client đo — làm mốc so sánh (nếu thiếu thì
        # dùng mốc mặc định 1.0 / 0.0).
        baseline=payload.neutral_pose,
    )

    logger.info(
        "Gesture enroll challenge result",
        extra={
            "org": payload.organization_id,
            "member": payload.member_id,
            "directions": list(expected_directions),
            "frames": len(frames),
            "status": gesture_result.get("status"),
            "reason": gesture_result.get("reason"),
            "detected": gesture_result.get("directions_detected"),
            "per_direction": gesture_result.get("per_direction"),
        },
    )

    # FAIL = bằng chứng giả mạo (sai hướng) → chặn.
    if gesture_result.get("status") == "fail":
        return _error(
            "Bạn chưa quay đúng hướng được yêu cầu — vui lòng thử lại.",
            "GESTURE_CHALLENGE_FAILED",
            gesture=gesture_result,
        )

    # INCONCLUSIVE = không đọc rõ hướng (mất mặt, quay quá nhẹ). Vì đã bỏ
    # bước liveness chớm mắt, không có lớp bảo vệ thay thế → từ chối đăng ký.
    if gesture_result.get("status") != "pass":
        return _error(
            "Không nhận ra rõ hướng quay của bạn — vui lòng giữ khuôn mặt rõ nét "
            "và quay theo hướng được bảo.",
            "GESTURE_CHALLENGE_INCONCLUSIVE",
            gesture=gesture_result,
        )

    # ------------------------------------------------------------------
    # Lớp 2 — CHẤM CHẤT LƯỢNG & TRÍCH EMBEDDING TỪNG ẢNH
    # ------------------------------------------------------------------
    #
    # Server làm CHẶT: mỗi ảnh phải rõ khuôn mặt. Ảnh mờ / tối / mặt quá
    # nhỏ đều bị loại. Ảnh dùng để đăng ký là ảnh ĐÃ CẮT chuẩn ArcFace.
    embeddings: list[np.ndarray] = []
    quality_scores: list[float] = []
    per_frame: list[dict] = []
    cropped_samples: list[str] = []

    # Ảnh CROP theo hướng — dùng để chọn ảnh đại diện.
    cropped_by_direction: dict[str, list[str]] = {}

    from PIL import Image

    for index, frame in enumerate(frames):
        array = np.asarray(frame)

        landmark = landmarks[index] if landmarks and index < len(landmarks) else None
        box = boxes[index] if boxes and index < len(boxes) else None

        direction = directions[index] if index < len(directions) else None

        if landmark is None and box is None:
            per_frame.append(
                {"index": index, "direction": direction, "ok": False, "reason": "NO_FACE_DETECTED"}
            )

            continue

        bbox = _bbox_from(box, landmark)

        if bbox is None:
            per_frame.append(
                {"index": index, "direction": direction, "ok": False, "reason": "NO_FACE_DETECTED"}
            )

            continue

        # Chấm chất lượng trên ảNH ĐÃ RESIZE (đúng như pipeline chuẩn).
        pil_image = Image.fromarray(array[:, :, ::-1] if array.ndim == 3 else array)
        resized = resize_long_edge(pil_image)

        quality = assess_quality(resized, bbox=[int(v) for v in bbox], roll=None)

        if not quality["ok"]:
            per_frame.append(
                {
                    "index": index,
                    "direction": direction,
                    "ok": False,
                    "reason": quality.get("reason"),
                    "quality_score": quality.get("score"),
                }
            )

            continue

        embedding = None

        if landmark is not None:
            embedding = detector.embed_from_landmarks(landmark, array)

        if embedding is None:
            per_frame.append(
                {"index": index, "direction": direction, "ok": False, "reason": "EMBEDDING_FAILED"}
            )

            continue

        embeddings.append(embedding)
        quality_scores.append(float(quality["score"]))

        # Lưu ảnh crop ArcFace để giảng viên xác minh.
        try:
            cropped = crop_face(array, bbox=[int(v) for v in bbox], landmarks=landmark)

            if cropped is not None:
                encoded = encode_jpeg(cropped)

                cropped_samples.append(encoded)

                if direction:
                    cropped_by_direction.setdefault(direction, []).append(encoded)
        except Exception:  # noqa: BLE001
            logger.warning("Không cắt được ảnh khuôn mặt.", exc_info=True)

        per_frame.append(
            {
                "index": index,
                "direction": direction,
                "ok": True,
                "quality_score": quality["score"],
                "blur": quality.get("blur"),
                "brightness": quality.get("brightness"),
            }
        )

    # ------------------------------------------------------------------
    # Lớp 3 — GỘP & KIỂM TRA NHẤT QUÁN
    # ------------------------------------------------------------------
    merged = build_multi_frame_embeddings(
        embeddings,
        quality_scores,
        min_samples=settings.enroll_min_samples,
        min_consistency=settings.enroll_min_consistency,
        min_similarity=settings.enroll_min_similarity,
    )

    if merged.embedding is None:
        return _error(
            _enroll_error_message(merged.reason, len(embeddings)),
            merged.reason or "ENROLL_FAILED",
            gesture=gesture_result,
            frames_usable=len(embeddings),
            frames_total=len(frames),
            per_frame=per_frame,
        )

    latency_ms = (time.perf_counter() - started) * 1000

    return JSONResponse(
        content={
            "success": True,
            "data": {
                "embedding": [float(v) for v in merged.embedding],
                "embedding_size": int(merged.embedding.shape[0]),
                "quality_score": round(
                    float(np.mean(quality_scores)) if quality_scores else 0.0, 4
                ),
                "quality_scores": [round(float(s), 4) for s in quality_scores],
                "consistency": merged.consistency,
                "min_similarity": merged.min_similarity,
                "samples_used": merged.used,
                "samples_total": len(frames),
                # Các embedding riêng lẻ — Laravel dùng để tính ngưỡng khớp
                # CÁ NHÂN cho thành viên này (độ tương đồng nội bộ).
                "sample_embeddings": [[float(v) for v in sample] for sample in merged.samples],
                "liveness_passed": True,
                "liveness": {"passed": True, "reason": "OK", "gesture": gesture_result},
                "gesture": gesture_result,
                # Ảnh khuôn mặt đã cắt chuẩn ArcFace (để Laravel lưu lại cho
                # giảng viên xác minh) — và làm ảnh ĐẠI DIỆN.
                #
                # ƯU TIÊN ảnh "center" (nhìn thẳng): đối xứng, đủ 2 mắt, mũi
                # chính giữa → ảnh đại diện tự nhiên. Ảnh quay nghiêng làm
                # đại diện bị méo, nhìn "lệch" như ảnh chụp ngoài đời.
                "cropped_image": _pick_avatar_image(cropped_by_direction, cropped_samples),
                "model": settings.model_name,
                "model_version": detector.model_version,
                "latency_ms": round(latency_ms, 2),
                "per_frame": per_frame,
            },
        }
    )
