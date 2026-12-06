"""API kiểm tra liveness độc lập."""

from __future__ import annotations

import logging

from fastapi import APIRouter
from fastapi.responses import JSONResponse

from app.common.schemas import LivenessRequest, LivenessResetRequest, LivenessSessionRequest
from app.config import settings
from app.liveness.decode import decode_frames
from app.liveness.frames import check_frame_timing, detect_landmarks, valid_face_indices
from app.liveness.gesture import (
    consume_gesture,
    get_gesture_directions,
    issue_gesture_challenge,
    measure_gesture_response,
    register_gesture,
)
from app.liveness.pipeline import check_liveness
from app.liveness.replay import replay_cache
from app.liveness.session import nonce_store

router = APIRouter(tags=["recognition"])

logger = logging.getLogger(__name__)


@router.post("/liveness/session")
async def liveness_session(payload: LivenessSessionRequest) -> JSONResponse:
    """Cấp nonce + thử thách quay hướng cho một phiên liveness mới.

    Client phải gọi endpoint này TRƯỚC khi bắt đầu quay, rồi gửi kèm
    nonce + timestamp từng frame khi xác minh.

    Nonce chỉ dùng được MỘT lần — dùng lại sẽ bị từ chối. Điều này chặn
    việc ghi lại một chuỗi frame hợp lệ rồi phát lại nhiều lần.

    Nếu bật thử thách quay hướng, response kèm thêm `directions` — chuỗi
    hướng ngẫu nhiên client phải thực hiện (ngẩng lên / cúi xuống / quay
    trái / quay phải). Chuỗi này do server sinh ngẫu nhiên và gắn với nonce,
    nên ảnh in hay video quay trước không thể chứa được đúng thứ tự hành
    động này.
    """
    nonce = nonce_store.issue()

    data: dict = {
        "nonce": nonce,
        "expires_in": settings.liveness_nonce_ttl_seconds,
        "max_frame_interval_ms": settings.liveness_max_frame_interval_ms,
    }

    if settings.liveness_gesture_enabled:
        # Luồng ĐĂNG KÝ cần thêm hướng "center" (nhìn thẳng):
        #   - ảnh nhìn thẳng là mẫu chuẩn để so khớp khi người dùng không
        #     nhìn thẳng camera,
        #   - và là ảnh đại diện duy nhất nhìn tự nhiên (ảnh quay nghiêng bị méo).
        # Luồng ĐIỂM DANH không cần → nhanh hơn (chỉ 3 hướng quay).
        include_center = payload.scope == "enroll"

        challenge = issue_gesture_challenge(nonce=nonce, include_center=include_center)
        # Ghi nhớ chuỗi hướng → server tự so với chuỗi client gửi lại.
        register_gesture(nonce, challenge.directions)
        data["directions"] = list(challenge.directions)
        data["gesture_duration_ms"] = challenge.duration_ms

    return JSONResponse(content={"success": True, "data": data})


@router.post("/liveness")
async def liveness(payload: LivenessRequest) -> JSONResponse:
    """Kiểm tra chớm mắt + hình học + replay trên chuỗi frame."""
    if not payload.frames:
        return JSONResponse(
            status_code=422,
            content={
                "success": False,
                "message": "Không có frame nào được gửi.",
                "code": "NO_FRAMES",
            },
        )

    # Nonce: bắt buộc nếu bật (chặn dùng lại phiên liveness cũ).
    if settings.liveness_require_nonce:
        if not nonce_store.consume(payload.liveness_nonce):
            return JSONResponse(
                status_code=422,
                content={
                    "success": False,
                    "message": "Phiên kiểm tra sống không hợp lệ hoặc đã hết hạn — vui lòng tải lại trang.",
                    "code": "INVALID_LIVENESS_SESSION",
                },
            )

    frames, timestamps, _directions = decode_frames(
        payload.frames,
        max_frames=settings.liveness_max_frames,
    )

    if not frames:
        return JSONResponse(
            status_code=422,
            content={
                "success": False,
                "message": "Không giải mã được frame nào.",
                "code": "INVALID_IMAGE",
            },
        )

    # Lớp 0 — nhịp frame (chặn bơm ảnh từ đĩa).
    timing_ok, timing_reason = check_frame_timing(timestamps)

    logger.info(
        "Liveness frames decoded",
        extra={
            "org": payload.organization_id,
            "member": payload.member_id,
            "scope": payload.scope,
            "frames": len(frames),
            "timestamps_present": sum(1 for t in timestamps if t is not None),
            "timing_ok": timing_ok,
            "timing_reason": timing_reason,
        },
    )

    boxes, landmarks = await detect_landmarks(frames)

    # Khoá cache replay theo tổ chức + thành viên + phạm vi: hai người khác
    # nhau không đụng hash của nhau, và phiên đăng ký không vô hiệu hoá
    # phiên điểm danh của cùng một người.
    cache_key = f"org{payload.organization_id}:{payload.scope}:member{payload.member_id or 0}"

    # Chỉ những frame có mặt mới dùng được cho phân tích mắt.
    valid = valid_face_indices(landmarks)

    if valid:
        result = check_liveness(
            [frames[i] for i in valid],
            face_boxes=[boxes[i] for i in valid] or None,
            landmarks=[landmarks[i] for i in valid],
            cache_key=cache_key,
            frame_timestamps=[timestamps[i] for i in valid] if timestamps else None,
            timing_ok=timing_ok,
        )
    else:
        # Không tìm thấy mặt nào -> vẫn chạy pipeline (motion/replay) nhưng
        # không thể đánh giá chớm mắt.
        result = check_liveness(
            frames,
            cache_key=cache_key,
            frame_timestamps=timestamps,
            timing_ok=timing_ok,
        )

        if result["passed"]:
            result["passed"] = False
            result["reason"] = "NO_FACE_DETECTED"

    # ------------------------------------------------------------------
    # Lớp thử thách QUAY HƯỚNG — server tự đo góc quay từ 5 mốc SCRFD.
    # ------------------------------------------------------------------
    #
    # Chạy ĐỘC LẬP với pipeline liveness chính: một ảnh của bước quay hướng
    # không có nghĩa là "frame liveness" (không chớm mắt, không chuyển động
    # liên tục), nên không được trộn vào.
    #
    # Vị trí này (SAU pipeline) để mọi biến `result` / `valid` đã sẵn sàng.
    gesture_result: dict | None = None

    if settings.liveness_gesture_enabled and payload.directions:
        direction_frames, _stamps, frame_directions = decode_frames(
            payload.direction_frames,
            max_frames=24,
        )

        if direction_frames:
            # Chuỗi hướng phải ĐÚNG chuỗi server đã cấp cho nonce này.
            expected_directions = get_gesture_directions(payload.liveness_nonce)

            if expected_directions is None:
                return JSONResponse(
                    status_code=422,
                    content={
                        "success": False,
                        "message": "Thử thách quay hướng không còn hiệu lực — vui lòng tải lại trang.",
                        "code": "INVALID_GESTURE_CHALLENGE",
                    },
                )

            if tuple(payload.directions) != expected_directions:
                return JSONResponse(
                    status_code=422,
                    content={
                        "success": False,
                        "message": "Chuỗi hướng quay không khớp — vui lòng tải lại trang.",
                        "code": "DIRECTION_SEQUENCE_MISMATCH",
                    },
                )

            # Dùng một lần → xoá khỏi kho sau khi đã đối chiếu.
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

            gesture_result = measure_gesture_response(
                frames_by_direction,
                landmarks_by_direction=landmarks_by_direction,
                expected_directions=list(expected_directions),
                baseline=payload.neutral_pose,
            )

            logger.info(
                "Gesture challenge result",
                extra={
                    "org": payload.organization_id,
                    "member": payload.member_id,
                    "scope": payload.scope,
                    "directions": list(expected_directions),
                    "frames": len(direction_frames),
                    "status": gesture_result.get("status"),
                    "reason": gesture_result.get("reason"),
                    "detected": gesture_result.get("directions_detected"),
                    "per_direction": gesture_result.get("per_direction"),
                },
            )

            # FAIL = có bằng chứng giả mạo → chặn.
            # INCONCLUSIVE = không đọc được hướng → KHÔNG chặn.
            if gesture_result.get("status") == "fail":
                return JSONResponse(
                    status_code=422,
                    content={
                        "success": False,
                        "message": "Bạn chưa quay đúng hướng được yêu cầu — vui lòng thử lại.",
                        "code": "GESTURE_CHALLENGE_FAILED",
                        "data": {"gesture": gesture_result},
                    },
                )

            # PASS = đã quay đúng hướng → ĐÂY là bằng chứng sống mạnh,
            # và nó THAY THẾ hoàn toàn lớp chớm mắt cũ.
            #
            # Vì sao cần đoạn này: ảnh của bước quay hướng không phải frame
            # "chớm mắt" — người dùng nhìn thẳng vào màn hình suốt quá
            # trình. Nếu để pipeline blink quyết định, mọi phiên quay hướng
            # hợp lệ sẽ bị chặn với lý do BLINK_NOT_DETECTED.
            if gesture_result.get("status") == "pass":
                logger.info(
                    "Gesture challenge PASS — bỏ qua yêu cầu chớm mắt",
                    extra={
                        "org": payload.organization_id,
                        "member": payload.member_id,
                        "scope": payload.scope,
                        "directions": list(expected_directions),
                    },
                )

                result["passed"] = True
                result["reason"] = "GESTURE_CHALLENGE_PASSED"

    logger.info(
        "Liveness result",
        extra={
            "org": payload.organization_id,
            "member": payload.member_id,
            "scope": payload.scope,
            "passed": result["passed"],
            "reason": result["reason"],
            "frames_with_face": len(valid),
            "scores": result.get("scores"),
        },
    )

    # Ghi riêng chuỗi tín hiệu chớm mắt — cần để đo biên độ thực tế và
    # hiệu chỉnh ngưỡng (sàn tuyệt đối, CLOSED/OPEN level) theo điều kiện
    # webcam thật thay vì đoán.
    blink_scores = (result.get("scores") or {}).get("scores")
    geo_scores = (result.get("scores") or {}).get("geo_scores")

    if blink_scores or geo_scores:
        logger.info(
            "Liveness blink signals",
            extra={
                "org": payload.organization_id,
                "member": payload.member_id,
                "scope": payload.scope,
                "pixel_scores": blink_scores,
                "geo_scores": geo_scores,
                "baseline": (result.get("scores") or {}).get("baseline"),
                "spread": (result.get("scores") or {}).get("spread"),
                "geo_baseline": (result.get("scores") or {}).get("geo_baseline"),
                "geo_spread": (result.get("scores") or {}).get("geo_spread"),
                "closed_threshold": (result.get("scores") or {}).get("closed_threshold"),
                "absolute_closed_threshold": (result.get("scores") or {}).get(
                    "absolute_closed_threshold"
                ),
                "geo_closed_threshold": (result.get("scores") or {}).get(
                    "geo_closed_threshold"
                ),
            },
        )

    scores = dict(result.get("scores") or {})

    if gesture_result is not None:
        scores["gesture"] = gesture_result

    return JSONResponse(
        content={
            "success": True,
            "data": {
                "liveness_passed": result["passed"],
                "reason": result["reason"],
                "scores": scores,
                "frames_analyzed": len(valid) if valid else len(frames),
                "timing_ok": timing_ok,
                "timing_reason": timing_reason,
            },
        }
    )


@router.post("/liveness/reset")
async def liveness_reset(payload: LivenessResetRequest) -> JSONResponse:
    """Xoá cache chống replay của một tổ chức / thành viên.

    Được gọi khi người dùng chủ động bắt đầu lại (xoá template rồi đăng ký
    mới). Nếu không xoá, phiên mới sẽ bị coi là phát lại video phiên cũ.
    """
    removed = replay_cache.clear_prefix(
        organization_id=payload.organization_id,
        member_id=payload.member_id,
        scope=payload.scope,
    )

    return JSONResponse(
        content={
            "success": True,
            "data": {"removed": removed},
        }
    )
