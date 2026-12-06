"""API xác thực 1-1 đầy đủ — liveness → chất lượng → so khớp trong 1 round-trip.

Đây là endpoint CHÍNH cho luồng điểm danh. Thay vì Laravel gọi `/verify`
rồi `/liveness` (2 round-trip, và similarity được tính trên ảnh có thể là
ảnh in), ta gộp mọi bước vào đây theo đúng thứ tự **rẻ và chặn trước**:

```
1. Liveness  (replay → chớm mắt → chuyển động)   ← rẻ, chặn ảnh giả
2. Quality   (nét / sáng / tương phản / pose)      ← rẻ, chặn ảnh kém
3. Embedding (SCRFD + ArcFace)                     ← đắt, chỉ khi cần
4. So khớp   (cosine similarity + biên top1–top2)   ← quyết định
```

Lý do sắp xếp như vậy: bước 1 và 2 chỉ cần detector (module `detection`),
không cần module `recognition` — nên rẻ hơn nhiều. Ảnh giả bị loại ở bước 1
thì không bao giờ tới bước 3. Đồng thời Laravel chỉ cần **1** lần gọi
HTTP thay vì 2, giảm độ trễ tổng thể.

Nguồn bằng chứng sống chính: **thử thách QUAY HƯỚNG** (gesture challenge).
Server cấp ngẫu nhiên 2-3 hướng, người dùng phải quay đúng từng hướng, và
server TỰ đo lại góc quay từ 5 mốc SCRFD — ảnh in / video phát lại không
thể tái hiện được chuỗi hành động ngẫu nhiên đó.
"""

from __future__ import annotations

import logging
import time

import numpy as np
from fastapi import APIRouter
from fastapi.responses import JSONResponse

from app.common.schemas import AuthenticateRequest
from app.config import settings
from app.liveness.decode import decode_frames
from app.liveness.frames import check_frame_timing, detect_landmarks, valid_face_indices
from app.liveness.gesture import (
    consume_gesture,
    get_gesture_directions,
    measure_gesture_response,
)
from app.liveness.pipeline import check_liveness
from app.liveness.session import nonce_store
from app.recognition.detector import detector
from app.recognition.matcher import verify_against
from app.recognition.quality import (
    ImageDecodeError,
    assess_quality,
    decode_base64_image,
    resize_long_edge,
)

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
            "data": {"authenticated": False, **extra},
        },
    )


def _liveness_message(reason: str) -> str:
    """Thông báo tiếng Việt cho từng lý do liveness thất bại."""
    return {
        "REPLAY_DETECTED": "Phát hiện video phát lại — vui lòng dùng camera trực tiếp.",
        "STATIC_IMAGE": "Ảnh không có chuyển động — vui lòng ngồi trước camera thật.",
        "BLINK_NOT_DETECTED": "Không nhận diện được cú chớm mắt — hãy nhìn camera và chớm mắt.",
        "MOTION_NOT_DETECTED": "Không nhận diện được chuyển động — hãy nghiêng đầu nhẹ.",
        "NO_FACE_DETECTED": "Không nhận diện được khuôn mặt trong camera.",
        "NO_FRAMES": "Không thu được khung hình nào.",
    }.get(reason, "Kiểm tra sống không đạt — vui lòng thử lại.")


async def _detect_main_face(
    image: np.ndarray,
    known_landmarks: np.ndarray | None,
    known_bbox: list[int] | None = None,
) -> list[dict]:
    """Phát hiện mặt + embedding cho ảnh chính, tái sử dụng kết quả đã có.

    Client thường gửi ``image`` chính là ảnh chụp ở thời điểm bắt đầu chuỗi
    liveness — tức đã có sẵn 5 mốc trong kết quả detect frame tương ứng. Khi
    đó ta chỉ cần **align + embed** (93 ms) mà bỏ được lần detect lặp lại
    (15 ms) và không phải chạy lại toàn bộ pipeline detect.

    Quan trọng: ``known_landmarks`` chỉ được truyền khi ảnh chính **giống
    hệt** frame đã detect (xem :func:`_match_main_frame`). Dùng mốc của
    frame khác để align ảnh chính sẽ cho ra embedding sai lệch.

    Nếu không có mốc (liveness bị bỏ qua, hoặc ảnh chính khác frame nào) thì
    chạy detect + embed đầy đủ.
    """
    if known_landmarks is not None:
        faces = detector.detect_faces_only(image)

        if faces:
            face = max(faces, key=lambda item: item["det_score"])
            embedding = detector.embed_from_landmarks(known_landmarks, image)

            if embedding is not None:
                face["embedding"] = embedding
                # Dùng lại bbox đã detect ở kích thước liveness (chính xác
                # hơn cho ảnh chính vì đã ở độ phân giải đầy đủ).
                if known_bbox:
                    face["bbox"] = list(known_bbox)

                return [face]

    return await detector.detect_and_embed_async(image)


def _match_main_frame(main_image_b64: str, frame_encodings: list[str]) -> int | None:
    """Tìm chỉ số của frame liveness giống hệt ảnh chính.

    So sánh trên **byte đã mã hoá**, không decode ảnh — nhanh và chính xác
    tuyệt đối (không có nguy cơ nhầm ảnh giống nhau).

    Lưu ý: `payload.image` có thể kèm tiền tố ``data:image/...;base64,``
    còn frame liveness thường không có → so sánh phần payload sau dấu phẩy.
    """
    if not main_image_b64 or not frame_encodings:
        return None

    main_payload = main_image_b64.split(",", 1)[-1].strip()

    if not main_payload:
        return None

    for index, encoded in enumerate(frame_encodings):
        if encoded.split(",", 1)[-1].strip() == main_payload:
            return index

    return None


def _raw_images(raw_frames: list) -> list[str]:
    """Lấy chuỗi base64 gốc từ danh sách frame thô (giữ nguyên thứ tự)."""
    return [
        raw.image
        if hasattr(raw, "image")
        else str(raw.get("image", "") if isinstance(raw, dict) else raw)
        for raw in raw_frames
    ]


@router.post("/authenticate")
async def authenticate(payload: AuthenticateRequest) -> JSONResponse:
    """Xác thực khuôn mặt 1-1 với liveness + chất lượng + biên so khớp."""
    started = time.perf_counter()

    if not detector.is_loaded:
        return _error("Model chưa sẵn sàng.", "MODEL_NOT_READY", 503)

    threshold = payload.threshold if payload.threshold is not None else settings.default_threshold
    threshold = min(threshold, settings.max_threshold)

    min_margin = payload.min_margin if payload.min_margin is not None else settings.min_match_margin

    # ------------------------------------------------------------------
    # BƯỚC 1 — LIVENESS (chạy trước, rẻ hơn, chặn ảnh giả)
    # ------------------------------------------------------------------
    liveness_passed = False
    liveness_detail: dict = {"passed": False, "reason": "SKIPPED", "scores": {}}

    # Ảnh chính (base64) — dùng để tìm frame liveness TRÙNG KHỚP ảnh này.
    #
    # Chỉ khi ảnh chính **giống hệt** một frame liveness mới tái sử dụng được
    # kết quả detect của frame đó. Nếu ảnh chính là một ảnh khác (client
    # chụp riêng), thì mốc của frame liveness KHÔNG áp dụng được — dùng nó
    # để align sẽ cho ra embedding sai lệch.
    main_frame_landmarks: np.ndarray | None = None
    main_frame_bbox: list[int] | None = None

    if payload.require_liveness:
        # ------------------------------------------------------------------
        # Nguồn bằng chứng sống: ưu tiên thử thách QUAY HƯỚNG (gesture).
        # ------------------------------------------------------------------
        #
        # Bước quay hướng đã thay thế hoàn toàn chuỗi 20 frame đếm chớm mắt.
        # Chính những ảnh quay hướng là bằng chứng sống: mặt người thật
        # phải quay đúng theo THỨ TỰ server cấp — ảnh in / video quay trước
        # KHÔNG THỂ chứa được chuỗi hành động đó.
        #
        # Vì vậy: client gửi ảnh quay hướng → dùng chúng làm nguồn liveness
        # (bỏ qua pipeline chớm mắt). Không gửi → dùng pipeline liveness cũ.
        direction_frames: list[np.ndarray] = []
        frame_directions: list[str | None] = []

        if payload.direction_frames and payload.directions:
            direction_frames, _stamps, frame_directions = decode_frames(
                payload.direction_frames,
                max_frames=24,
            )

        if direction_frames:
            # Nonce: bắt buộc nếu bật — chặn dùng lại phiên liveness cũ.
            if settings.liveness_require_nonce and not nonce_store.consume(payload.liveness_nonce):
                return _error(
                    "Phiên kiểm tra sống không hợp lệ hoặc đã hết hạn — vui lòng tải lại trang.",
                    "INVALID_LIVENESS_SESSION",
                    liveness_passed=False,
                )

            # ------------------------------------------------------------------
            # Chuỗi hướng: phải ĐÚNG chuỗi server đã cấp cho nonce này.
            # ------------------------------------------------------------------
            #
            # KHÔNG được tin `payload.directions` do client gửi lên: kẻ tấn
            # công sẽ tự chọn hướng dễ (chỉ cần hơi nghiêng đầu) rồi gửi lên
            # → vượt qua được bước kiểm tra sống.
            #
            # Vì vậy server so với chuỗi ĐÃ LƯU theo nonce (xem
            # `register_gesture` trong `/liveness/session`).
            expected_directions = get_gesture_directions(payload.liveness_nonce)

            if expected_directions is None:
                return _error(
                    "Thử thách quay hướng không còn hiệu lực — vui lòng tải lại trang.",
                    "INVALID_GESTURE_CHALLENGE",
                    liveness_passed=False,
                )

            if tuple(payload.directions) != expected_directions:
                return _error(
                    "Chuỗi hướng quay không khớp — vui lòng tải lại trang.",
                    "DIRECTION_SEQUENCE_MISMATCH",
                    liveness_passed=False,
                )

            # Chỉ dùng được một lần → xoá khỏi kho sau khi đã đối chiếu.
            consume_gesture(payload.liveness_nonce)

            direction_boxes, direction_landmarks = await detect_landmarks(direction_frames)

            frames_by_direction: dict[str, list] = {}
            landmarks_by_direction: dict[str, list] = {}

            for index, direction in enumerate(frame_directions):
                if not direction:
                    continue

                frames_by_direction.setdefault(direction, []).append(direction_frames[index])

                landmark = (
                    direction_landmarks[index] if index < len(direction_landmarks) else None
                )

                landmarks_by_direction.setdefault(direction, []).append(landmark)

            gesture_detail = measure_gesture_response(
                frames_by_direction,
                landmarks_by_direction=landmarks_by_direction,
                # Dùng chuỗi ĐÃ ĐƯỢC XÁC MINH (lưu theo nonce), không phải
                # giá trị client gửi lên.
                expected_directions=list(expected_directions),
                baseline=payload.neutral_pose,
            )

            logger.info(
                "Gesture challenge result (authenticate)",
                extra={
                    "org": payload.organization_id,
                    "member": payload.member_id,
                    "directions": list(expected_directions),
                    "frames": len(direction_frames),
                    "status": gesture_detail.get("status"),
                    "reason": gesture_detail.get("reason"),
                    "detected": gesture_detail.get("directions_detected"),
                },
            )

            # FAIL = bằng chứng giả mạo (quay sai hướng) → chặn.
            if gesture_detail.get("status") == "fail":
                message = (
                    "Bạn chưa quay đúng hướng được yêu cầu — vui lòng thử lại "
                    "và làm theo đúng chỉ dẫn."
                )

                return _error(
                    message,
                    "GESTURE_CHALLENGE_FAILED",
                    liveness_passed=False,
                    gesture=gesture_detail,
                )

            # INCONCLUSIVE = không đọc rõ hướng (mất mặt, quay quá nhẹ). Vì
            # không còn bước chớm mắt thay thế → chặn.
            if gesture_detail.get("status") != "pass":
                return _error(
                    "Không nhận ra rõ hướng quay của bạn — vui lòng giữ khuôn mặt "
                    "rõ nét và quay theo hướng được bảo.",
                    "GESTURE_CHALLENGE_INCONCLUSIVE",
                    liveness_passed=False,
                    gesture=gesture_detail,
                )

            # Chỉ dùng lại mốc/bbox của ảnh quay hướng cho ảnh chính khi ảnh
            # chính GIỐNG HỆT một ảnh trong chuỗi đó.
            main_index = _match_main_frame(
                payload.image,
                _raw_images(payload.direction_frames)[: len(direction_frames)],
            )

            if main_index is not None and main_index < len(direction_landmarks):
                main_frame_landmarks = direction_landmarks[main_index]

                # `direction_boxes` có thể NGẮN HƠN `direction_landmarks`
                # (detector bỏ qua ảnh không có mặt) → phải kiểm tra độ dài
                # trước khi truy cập, nếu không sẽ ném IndexError → 500.
                if main_index < len(direction_boxes):
                    main_frame_bbox = direction_boxes[main_index] or None

            liveness_passed = True
            liveness_detail = {
                "passed": True,
                "reason": "OK",
                "method": "gesture_challenge",
                "gesture": gesture_detail,
                "scores": {},
            }

        elif not payload.liveness_frames:
            return _error(
                "Thiếu dữ liệu kiểm tra sống (liveness).",
                "LIVENESS_MISSING",
                liveness_passed=False,
            )

        else:
            # Nonce: bắt buộc nếu bật — chặn dùng lại phiên liveness cũ.
            if settings.liveness_require_nonce and not nonce_store.consume(payload.liveness_nonce):
                return _error(
                    "Phiên kiểm tra sống không hợp lệ hoặc đã hết hạn — vui lòng tải lại trang.",
                    "INVALID_LIVENESS_SESSION",
                    liveness_passed=False,
                )

            frames, timestamps, _directions = decode_frames(
                payload.liveness_frames,
                max_frames=settings.liveness_max_frames,
            )

            if not frames:
                return _error(
                    "Không giải mã được frame kiểm tra sống.",
                    "INVALID_IMAGE",
                    liveness_passed=False,
                )

            # Giữ lại phần payload gốc để tìm frame trùng khớp ảnh chính.
            frame_encodings = _raw_images(payload.liveness_frames)[: len(frames)]

            # Lớp 0 — nhịp frame (chặn bơm ảnh từ đĩa).
            timing_ok, timing_reason = check_frame_timing(timestamps)

            if not timing_ok:
                return _error(
                    "Chuỗi khung hình kiểm tra sống không hợp lệ (nhịp thời gian bất thường). "
                    "Vui lòng thử lại.",
                    "INVALID_FRAME_TIMING",
                    liveness_passed=False,
                    timing_reason=timing_reason,
                )

            # Detect TỪNG frame để bbox + mốc mắt khớp đúng frame đó.
            # (Xem bug cũ ở `/recognize`: truyền 1 bbox cho 20 frame khiến tín
            # hiệu chớm mắt bị đo sai.)
            boxes, landmarks = await detect_landmarks(frames)

            valid = valid_face_indices(landmarks)

            # Tìm frame liveness GIỐNG HỆT ảnh chính — chỉ khi đó mới tái sử
            # dụng được bbox/mốc đã detect (bỏ được 1 lần detect + align).
            main_index = _match_main_frame(payload.image, frame_encodings)

            if main_index is not None and main_index < len(landmarks):
                main_frame_landmarks = landmarks[main_index]

                # `boxes` có thể ngắn hơn `landmarks` → kiểm tra độ dài.
                if main_index < len(boxes):
                    main_frame_bbox = boxes[main_index] or None

            if len(valid) < settings.liveness_min_frames_with_face:
                return _error(
                    "Không nhận diện được khuôn mặt đủ ổn định trong camera. "
                    "Hãy giữ mặt trong khung hình và thử lại.",
                    "NO_FACE_DETECTED",
                    liveness_passed=False,
                    frames_with_face=len(valid),
                )

            cache_key = f"org{payload.organization_id}:{payload.scope}:member{payload.member_id}"

            liveness_detail = check_liveness(
                [frames[i] for i in valid],
                face_boxes=[boxes[i] for i in valid] or None,
                landmarks=[landmarks[i] for i in valid],
                cache_key=cache_key,
                frame_timestamps=[timestamps[i] for i in valid] if timestamps else None,
                timing_ok=timing_ok,
            )

            liveness_passed = bool(liveness_detail["passed"])

        if not liveness_passed:
            return _error(
                _liveness_message(liveness_detail.get("reason", "")),
                "LIVENESS_FAILED",
                liveness_passed=False,
                liveness=liveness_detail,
            )

    # ------------------------------------------------------------------
    # BƯỚC 2 — CHẤM CHẤT LƯỢNG ẢNH
    # ------------------------------------------------------------------
    try:
        image = decode_base64_image(payload.image)
    except ImageDecodeError as exc:
        return _error(str(exc), "INVALID_IMAGE", liveness_passed=liveness_passed)

    image = resize_long_edge(image)
    main_array = np.asarray(image)

    try:
        faces = await _detect_main_face(
            main_array,
            main_frame_landmarks,
            main_frame_bbox,
        )
    except Exception:  # noqa: BLE001
        logger.exception("Lỗi khi phát hiện khuôn mặt.")

        return _error(
            "Lỗi nhận diện nội bộ.",
            "INTERNAL_ERROR",
            500,
            liveness_passed=liveness_passed,
        )

    if not faces:
        return _error(
            "Không phát hiện được khuôn mặt trong ảnh.",
            "NO_FACE_DETECTED",
            liveness_passed=liveness_passed,
        )

    if len(faces) > settings.max_faces:
        return _error(
            "Ảnh chứa nhiều khuôn mặt, vui lòng chụp riêng.",
            "TOO_MANY_FACES",
            liveness_passed=liveness_passed,
        )

    # Chọn mặt có điểm detector cao nhất — ổn định hơn là "mặt đầu tiên".
    face = max(faces, key=lambda item: item["det_score"])

    quality = assess_quality(image, bbox=face["bbox"], roll=face.get("roll"))

    min_quality = (
        payload.min_quality_score
        if payload.min_quality_score is not None
        else settings.min_quality_score
    )

    if not quality["ok"] or quality["score"] < min_quality:
        return _error(
            f"Ảnh không đạt chất lượng: {quality['reason']}",
            "LOW_QUALITY",
            liveness_passed=liveness_passed,
            quality_score=quality["score"],
            quality=quality,
        )

    # ------------------------------------------------------------------
    # BƯỚC 3 — SO KHỚP
    # ------------------------------------------------------------------
    match = verify_against(
        face["embedding"],
        np.asarray(payload.embedding, dtype=np.float32),
        threshold,
        min_margin=min_margin,
        challengers=payload.challengers,
    )

    latency_ms = (time.perf_counter() - started) * 1000

    if not match["matched"]:
        return JSONResponse(
            content={
                "success": True,
                "data": {
                    "authenticated": False,
                    "member_id": None,
                    "similarity": match["similarity"],
                    "threshold": threshold,
                    "margin": match.get("margin", 0.0),
                    "second_similarity": match.get("second_similarity", 0.0),
                    "min_margin": min_margin,
                    "reason": match["reason"],
                    "liveness_passed": liveness_passed,
                    "liveness": liveness_detail,
                    "quality_score": quality["score"],
                    "quality": quality,
                    "model": settings.model_name,
                    "model_version": detector.model_version,
                    "latency_ms": round(latency_ms, 2),
                },
            }
        )

    return JSONResponse(
        content={
            "success": True,
            "data": {
                "authenticated": True,
                "member_id": payload.member_id,
                "similarity": match["similarity"],
                "threshold": threshold,
                "margin": match.get("margin", 0.0),
                "second_similarity": match.get("second_similarity", 0.0),
                "min_margin": min_margin,
                "reason": "OK",
                "liveness_passed": liveness_passed,
                "liveness": liveness_detail,
                "quality_score": quality["score"],
                "quality": quality,
                "bbox": face["bbox"],
                "model": settings.model_name,
                "model_version": detector.model_version,
                "latency_ms": round(latency_ms, 2),
                "detect_ms": face.get("detect_ms"),
            },
        }
    )
