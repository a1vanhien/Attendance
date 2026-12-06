"""Lớp chống giả mạo bằng THỬ THÁCH QUAY HƯỚNG (head-turn challenge).

NGUYÊN TẮC
------------
Thay vì "màn hình nháy màu" (screen-flash) — vốn chỉ hoạt động khi màn hình
nằm SAU LƯNG người dùng (điện thoại) và hỏng trên webcam laptop — cơ chế
này dùng **hành động chủ động** của người dùng:

  1. Server cấp ngẫu nhiên **2-3 hướng** trong tập
     ``{up (ngẩng lên), down (cúi xuống), left (quay trái), right (quay phải)}``.
  2. Frontend hiển thị hướng cần làm (tiếng Việt + mũi tên), chờ người
     dùng quay đúng rồi **chụp ảnh riêng cho mỗi hướng**.
  3. Server **TỰ ĐO** góc quay từ 5 mốc SCRFD (không tin client báo cáo)
     → đạt / không đạt mỗi hướng.
  4. Các ảnh đa góc được gộp thành MỘT template khuôn mặt → nhận diện
     chính xác hơn khi người dùng không nhìn thẳng camera.

Vì sao chống được ảnh in / video phát lại?
    Ảnh in là một MẶT PHẲNG: khi đưa vào camera, tỷ lệ giữa các mốc
    KHÔNG BAO GIỜ đổi (mọi phép biến đổi là affine/scale đồng nhất). Nên
    ảnh in không thể tạo ra `yaw_ratio` lệch sang trái ở một bước rồi lệch
    sang phải ở bước sau — đúng thứ tự mà server yêu cầu ngẫu nhiên.

BA TRẠNG THÁI — KHÔNG PHẢI PASS/FAIL
-------------------------------------
Tương tự lớp screen-flash, kết quả gồm 3 trạng thái:

  ``PASS``          đủ bằng chứng mọi hướng đều đúng → người thật.
  ``FAIL``          có bằng chứng SAI hướng (đã đo được nhưng không đúng)
                    → CHẶN.
  ``INCONCLUSIVE``  không đủ dữ liệu (mất mặt, mốc không đọc được, quay
                    quá nhẹ) → KHÔNG chặn, chỉ hạ điểm tin cậy.

Nguyên tắc an toàn: **chỉ FAIL khi có bằng chứng tích cực của giả mạo.**
"""

from __future__ import annotations

import random
import secrets
import threading
import time
from dataclasses import dataclass

import numpy as np

from app.config import settings

#: Tập hướng server có thể yêu cầu.
DIRECTIONS: tuple[str, ...] = ("up", "down", "left", "right")

#: Hướng "nhìn thẳng" — KHÔNG phải một hướng ngẫu nhiên, mà là ảnh CHÍNH
#: (nhìn thẳng vào camera).
#:
#: Vì sao cần?
#: ------------
#: - Ảnh nhìn thẳng là ảnh CHẤT LƯỢNG CAO NHẤT cho nhận diện (đối xứng,
#:   đủ cả 2 mắt, mũi chính giữa).
#: - Đây cũng là ảnh ĐẠI DIỆN duy nhất nhìn "tự nhiên" — ảnh quay nghiêng
#:   làm đại diện bị méo, mất cân đối.
#: - Nhờ ảnh này, template đăng ký có MỘT mẫu chuẩn để so khớp khi người
#:   dùng không nhìn thẳng camera (điểm danh từ xa, laptop đặt lệch).
#:
#: Vì `center` không mang tính ngẫu nhiên, nó KHÔNG đóng góp vào tính
#: chống phát lại — lớp bảo vệ đó do các hướng ngẫu nhiên (`up`/`down`/
#: `left`/`right`) đảm nhiệm.
CENTER_DIRECTION = "center"

#: Nhãn tiếng Việt cho từng hướng (frontend dùng để hiển thị).
DIRECTION_LABELS: dict[str, str] = {
    "up": "Hãy ngẩng lên",
    "down": "Hãy cúi xuống",
    "left": "Hãy quay sang trái",
    "right": "Hãy quay sang phải",
    CENTER_DIRECTION: "Hãy nhìn thẳng vào camera",
}

#: Số hướng tối thiểu / tối đa trong một thử thách (chỉ tính hướng NGẪU NHIÊN).
MIN_DIRECTIONS = 2
MAX_DIRECTIONS = 4

#: Ngưỡng ĐỐI XỨNG cho ảnh "center" (nhìn thẳng).
#:
#: Lỏng hơn ngưỡng quay hướng (`liveness_gesture_yaw_min` = 0.10) vì
#: "center" không phải hành động khó — chỉ là giữ nguyên tư thế. Nhưng vẫn
#: đủ chặt để ảnh đại diện không bị méo.
CENTER_YAW_TOLERANCE = 0.15
CENTER_PITCH_TOLERANCE = 0.18


@dataclass(frozen=True)
class GestureChallenge:
    """Thử thách quay hướng do server cấp.

    Attributes:
        directions: Thứ tự hướng người dùng phải thực hiện, ví dụ
            ``("left", "up", "right")``.
        nonce: Mã định danh phiên (dùng 1 lần).
        duration_ms: Thời gian dành cho MỖI hướng (ms).
        issued_at: Thời điểm cấp (epoch giây).
    """

    directions: tuple[str, ...]
    nonce: str
    duration_ms: int
    issued_at: float = 0.0

    def __post_init__(self) -> None:
        if not self.issued_at:
            object.__setattr__(self, "issued_at", time.time())

    def to_dict(self) -> dict:
        return {
            "directions": list(self.directions),
            "nonce": self.nonce,
            "duration_ms": self.duration_ms,
        }


def issue_gesture_challenge(
    length: int | None = None,
    nonce: str | None = None,
    include_center: bool = False,
) -> GestureChallenge:
    """Sinh một chuỗi hướng quay ngẫu nhiên.

    Chọn NGẪU NHIÊN không lặp lại 2-3 hướng từ 4 hướng, thứ tự cũng ngẫu
    nhiên. Nhờ vậy video/ảnh quay trước không thể chứa được đúng chuỗi
    hành động này — đúng tinh thần "one-time biometric" của iProov.

    Args:
        length: Số hướng NGẪU NHIÊN (bỏ qua giá trị mặc định nếu ``None``).
        nonce: Nonce để gắn vào thử thách.
        include_center: Có thêm hướng ``center`` (nhìn thẳng) vào ĐẦU chuỗi
            hay không. Chỉ dùng cho luồng ĐĂNG KÝ — ảnh nhìn thẳng làm mẫu
            chuẩn và làm ảnh đại diện. Luồng điểm danh không cần (nhanh hơn).
    """
    count = int(length or settings.liveness_gesture_length)
    count = max(MIN_DIRECTIONS, min(MAX_DIRECTIONS, count))

    directions = list(random.sample(DIRECTIONS, count))

    if include_center:
        directions.insert(0, CENTER_DIRECTION)

    return GestureChallenge(
        directions=tuple(directions),
        nonce=nonce or secrets.token_urlsafe(24),
        duration_ms=int(settings.liveness_gesture_duration_ms),
    )


# ----------------------------------------------------------------------
# KHO THỬ THÁCH — gắn chuỗi hướng với nonce
# ----------------------------------------------------------------------
#
# Vì sao cần?
# --------
# Nonce chỉ chứng minh "phiên này là do server cấp". Nhưng nếu server tin
# client gửi lại `directions` thì kẻ tấn công có thể tự chọn hướng dễ
# (chỉ cần hơi nghiêng đầu) rồi gửi lên → vượt qua được.
#
# Vì vậy server PHẢI tự nhớ chuỗi hướng đã cấp cho nonce đó, và so với
# chuỗi client gửi lại. Khớp → OK. Lệch → chặn.
#
# Lưu ý: kho này chỉ tồn tại trong RAM. Nếu AI service restart giữa lúc
# cấp nonce và lúc client gửi frame thì phiên đó không dùng được — chấp
# nhận được (client sẽ tự xin phiên mới).

_challenge_store: dict[str, tuple[str, ...]] = {}
_challenge_lock = threading.Lock()

#: Số thử thách tối đa giữ trong RAM (nonce đã dùng sẽ bị xoá).
MAX_STORED_CHALLENGES = 4096


def register_gesture(nonce: str, directions: tuple[str, ...]) -> None:
    """Ghi nhớ chuỗi hướng đã cấp cho nonce."""
    with _challenge_lock:
        if len(_challenge_store) >= MAX_STORED_CHALLENGES:
            # Xoá thử thách cũ nhất (dict giữ thứ tự chèn).
            _challenge_store.pop(next(iter(_challenge_store)), None)

        _challenge_store[nonce] = tuple(directions)


def get_gesture_directions(nonce: str | None) -> tuple[str, ...] | None:
    """Lấy chuỗi hướng đã cấp cho nonce (None nếu không có / đã dùng)."""
    if not nonce:
        return None

    with _challenge_lock:
        return _challenge_store.get(nonce)


def consume_gesture(nonce: str | None) -> tuple[str, ...] | None:
    """Lấy & XOÁ chuỗi hướng của nonce (dùng một lần)."""
    if not nonce:
        return None

    with _challenge_lock:
        return _challenge_store.pop(nonce, None)


# ----------------------------------------------------------------------
# ĐO GÓC QUAY TỪ 5 MỐC SCRFD
# ----------------------------------------------------------------------
#
# SCRFD trả 5 mốc theo thứ tự:
#   ``[mắt trái, mắt phải, mũi, khóe miệng trái, khóe miệng phải]``
#
# Toạ độ là pixel THÔ của ảnh gốc (KHÔNG mirror). Vì vậy quy ước dấu
# như sau (góc nhìn của người dùng):
#
#   - Người dùng quay đầu sang TRÁI → mũi dịch sang PHẢI trong ảnh →
#     khoảng cách mũi–mắt trái (ảnh) TĂNG, mũi–mắt phải GIẢM →
#     ``yaw_ratio > 1``.
#   - Người dùng quay đầu sang PHẢI → ngược lại → ``yaw_ratio < 1``.
#
#   - Người dùng NGẨNG LÊN → mũi dịch lên trong ảnh (gần mắt, xa miệng) →
#     ``pitch_ratio = (d(nose, mouth) - d(nose, eye)) / (d(nose, mouth) + d(nose, eye))``
#     TĂNG (dương).
#   - Người dùng CÚI XUỐNG → mũi dịch xuống (xa mắt, gần miệng) →
#     ``pitch_ratio`` GIẢM (âm).
#
# Vì sao không dùng `nose_offset_y = (nose_y - eye_mid_y) / IOD`?
# -----------------------------------------------------------
# Vị trí mũi so với đường mắt LUÔN dương khi nhìn thẳng (mũi nằm dưới
# mắt), và giá trị này thay đổi theo tỷ lệ khuôn mặt của từng người —
# không dùng để so sánh "ngẩng lên" với "cúi xuống" một cách ổn định.
#
# `pitch_ratio` thay vào đó là sự chênh lệch giữa HAI khoảng cách trên cùng
# một khuôn mặt: khi ngẩng/cúi, mũi "di chuyển" so với cả mắt lẫn miệng theo
# hai hướng NGƯỢC chiều → chênh lệch này đổi rõ rệt. Chuẩn hoá theo TỔNG
# hai khoảng cách giúp giá trị gần 0 khi nhìn thẳng, bất kể tỷ lệ khuôn
# mặt của từng người (mũi cao hay thấp).

#: Khoảng cách tối thiểu giữa 2 mốc mắt (px) để tính được tỷ lệ.
MIN_EYE_SEPARATION = 8.0

#: Ngưỡng lệch `yaw_ratio` so với 1.0 để coi là đã quay ngang đủ rõ.
DEFAULT_YAW_MIN = 0.10

#: Ngưỡng lệch `pitch_ratio` so với 0 để coi là đã ngẩng/cúi đủ rõ.
DEFAULT_PITCH_MIN = 0.06


def _distance(a: np.ndarray, b: np.ndarray) -> float:
    return float(np.linalg.norm(np.asarray(a, dtype=np.float32) - np.asarray(b, dtype=np.float32)))


def measure_pose(landmarks: np.ndarray | None) -> dict[str, float] | None:
    """Tính các đại lượng hình học từ 5 mốc SCRFD.

    Returns:
        Dict gồm ``yaw_ratio``, ``pitch_ratio`` và ``nose_offset_y``, hoặc
        ``None`` nếu mốc không đủ dùng (thiếu mốc, khoảng cách mắt quá nhỏ).
    """
    if landmarks is None:
        return None

    points = np.asarray(landmarks, dtype=np.float32)

    if points.shape[0] < 3:
        return None

    left_eye = points[0]
    right_eye = points[1]
    nose = points[2]

    iod = _distance(left_eye, right_eye)

    if iod < MIN_EYE_SEPARATION:
        return None

    eye_mid_y = (float(left_eye[1]) + float(right_eye[1])) / 2.0
    nose_y = float(nose[1])

    # --------------------------------------------------------------
    # pitch_ratio — đo góc ngẩng/cúi
    # --------------------------------------------------------------
    #
    # Khoảng cách mũi → mắt giữa và mũi → miệng giữa.
    # Khi NGẨNG LÊN: mũi tiến lên gần mắt, xa miệng → chênh lệch TĂNG.
    # Khi CÚI XUỐNG: mũi lùi xa mắt, gần miệng → chênh lệch GIẢM.
    eye_mid = np.array(
        [
            (float(left_eye[0]) + float(right_eye[0])) / 2.0,
            eye_mid_y,
        ],
        dtype=np.float32,
    )

    nose_to_eye = _distance(nose, eye_mid)

    if nose_to_eye < 1e-6:
        return None

    nose_to_mouth = None

    if points.shape[0] >= 5:
        mouth_mid = np.array(
            [
                (float(points[3][0]) + float(points[4][0])) / 2.0,
                (float(points[3][1]) + float(points[4][1])) / 2.0,
            ],
            dtype=np.float32,
        )

        nose_to_mouth = _distance(nose, mouth_mid)

    pitch_ratio = None

    if nose_to_mouth is not None:
        total = nose_to_mouth + nose_to_eye

        if total > 1e-6:
            pitch_ratio = (nose_to_mouth - nose_to_eye) / total

    return {
        "yaw_ratio": _distance(left_eye, nose) / max(_distance(right_eye, nose), 1e-6),
        "nose_offset_y": (nose_y - eye_mid_y) / iod,
        "pitch_ratio": pitch_ratio,
    }


def evaluate_direction(
    direction: str,
    poses: list[dict[str, float]],
    baseline: dict[str, float] | None = None,
) -> dict:
    """Đánh giá MỘT hướng dựa trên các số đo đã thu được.

    Args:
        direction: Hướng cần đánh giá (``up``/``down``/``left``/``right``).
        poses: Danh sách số đo của các frame ứng với hướng này.
        baseline: Tư thế TRUNG TÍNH của người dùng (số đo khi nhìn thẳng).
            Nếu ``None`` → dùng mốc mặc định (``yaw_ratio`` = 1.0,
            ``pitch_ratio`` = 0.0).

    Returns:
        Dict gồm ``status`` (``ok``/``mismatch``/``uncertain``) và các số
        đo chi tiết.
    """
    yaw_min = float(getattr(settings, "liveness_gesture_yaw_min", DEFAULT_YAW_MIN))
    pitch_min = float(getattr(settings, "liveness_gesture_pitch_min", DEFAULT_PITCH_MIN))

    entry: dict = {
        "direction": direction,
        "frames": len(poses),
        "status": "uncertain",
        "reason": "NO_FACE",
        "yaw_ratio": None,
        "nose_offset_y": None,
        "pitch_ratio": None,
    }

    if not poses:
        return entry

    # Lấy giá trị TRUNG VỊ để chống nhiễu từ một frame lệch.
    yaw_values = sorted(float(p["yaw_ratio"]) for p in poses)
    nose_values = sorted(float(p["nose_offset_y"]) for p in poses)
    pitch_values = sorted(
        float(p["pitch_ratio"]) for p in poses if p.get("pitch_ratio") is not None
    )

    yaw_ratio = yaw_values[len(yaw_values) // 2]
    nose_offset_y = nose_values[len(nose_values) // 2]

    entry["yaw_ratio"] = round(yaw_ratio, 4)
    entry["nose_offset_y"] = round(nose_offset_y, 4)

    pitch_ratio = pitch_values[len(pitch_values) // 2] if pitch_values else None

    if pitch_ratio is not None:
        entry["pitch_ratio"] = round(pitch_ratio, 4)

    # ------------------------------------------------------------------
    # Tư thế trung tính tham chiếu
    # ------------------------------------------------------------------
    #
    # Mỗi người có một tư thế "bình thường" khác nhau: một số hơi cúi, một
    # số hơi ngẩng, một số hơi nghiêng trái. Nếu so với mốc tuyệt đối
    # (yaw = 1.0, pitch = 0.0) thì người dùng đó sẽ bị coi là "đã quay đúng
    # hướng" NGAY khi bắt đầu, trước khi kịp cử động.
    #
    # Vì vậy ta so ĐỘ THAY ĐỔI so với tư thế trung tính đã đo được. Nhờ vậy
    # ngưỡng luôn mang nghĩa "đã cử động rõ so với tư thế thường của bạn".
    base_yaw = 1.0
    base_pitch = 0.0

    if baseline:
        if baseline.get("yaw_ratio") is not None:
            base_yaw = float(baseline["yaw_ratio"])
        if baseline.get("pitch_ratio") is not None:
            base_pitch = float(baseline["pitch_ratio"])

    entry["baseline_yaw_ratio"] = round(base_yaw, 4)
    entry["baseline_pitch_ratio"] = round(base_pitch, 4)

    if direction == CENTER_DIRECTION:
        # Ảnh CHÍNH DIỆN — phải NHÌN THẲNG thật sự.
        #
        # Đây là ảnh đại diện + mẫu chuẩn để so khớp, nên nó PHẢI đối
        # xứng: mặt không nghiêng quá, không cúi quá. Nếu chỉ yêu cầu
        # "có mặt" thì ảnh lấy được có thể lệch → đại diện bị méo.
        #
        # Ngưỡng ở đây DỄ hơn ngưỡng quay hướng (vì "center" không phải
        # hành động khó, chỉ là giữ nguyên tư thế), nhưng vẫn chặn
        # trường hợp mặt lệch rõ.
        yaw_dev = abs(yaw_ratio - base_yaw)
        pitch_dev = abs(pitch_ratio - base_pitch) if pitch_ratio is not None else 0.0

        entry["signal"] = round(max(yaw_dev, pitch_dev), 4)

        if yaw_dev <= CENTER_YAW_TOLERANCE and pitch_dev <= CENTER_PITCH_TOLERANCE:
            entry["status"] = "ok"
            entry["reason"] = "OK"
        else:
            entry["status"] = "uncertain"
            entry["reason"] = "NOT_FRONTAL"

        return entry

    if direction == "left":
        # Quay trái → mũi dịch sang phải ảnh → yaw_ratio TĂNG so với nền.
        margin = yaw_ratio - base_yaw
        reached = margin >= yaw_min
        # Sai hướng: yaw_ratio lệch mạnh sang phía kia (quay phải).
        mismatched = (base_yaw - yaw_ratio) >= yaw_min
        signal = margin
    elif direction == "right":
        margin = base_yaw - yaw_ratio
        reached = margin >= yaw_min
        mismatched = (yaw_ratio - base_yaw) >= yaw_min
        signal = margin
    elif direction in ("up", "down"):
        if pitch_ratio is None:
            entry["reason"] = "NO_PITCH_SIGNAL"

            return entry

        # Ngẩng lên → pitch_ratio TĂNG so với nền; cúi xuống → GIẢM.
        if direction == "up":
            signal = pitch_ratio - base_pitch
            mismatched = (base_pitch - pitch_ratio) >= pitch_min
        else:
            signal = base_pitch - pitch_ratio
            mismatched = (pitch_ratio - base_pitch) >= pitch_min

        reached = signal >= pitch_min
    else:
        entry["reason"] = "UNKNOWN_DIRECTION"

        return entry

    entry["signal"] = round(float(signal), 4)

    if reached:
        entry["status"] = "ok"
        entry["reason"] = "OK"
    elif mismatched:
        entry["status"] = "mismatch"
        entry["reason"] = "WRONG_DIRECTION"
    else:
        entry["status"] = "uncertain"
        entry["reason"] = "DIRECTION_TOO_SUBTLE"

    return entry


def measure_gesture_response(
    frames_by_direction: dict[str, list[np.ndarray]],
    landmarks_by_direction: dict[str, list[np.ndarray | None]],
    expected_directions: list[str] | tuple[str, ...],
    baseline: dict[str, float] | None = None,
) -> dict:
    """Đo đáp ứng của người dùng cho từng hướng server yêu cầu.

    Args:
        frames_by_direction: ``{hướng: [frame, ...]}``.
        landmarks_by_direction: ``{hướng: [landmark hoặc None, ...]}``.
        expected_directions: Chuỗi hướng server đã cấp (đã xác thực).
        baseline: Tư thế TRUNG TÍNH của người dùng (số đo khi nhìn thẳng).
            Dùng làm mốc so sánh — nếu ``None`` thì so với mốc mặc định
            (``yaw_ratio`` = 1.0, ``pitch_ratio`` = 0.0).

    Returns:
        Dict gồm ``status`` (``pass``/``fail``/``inconclusive``),
        ``per_direction`` và ``directions_detected``.
    """
    directions = list(expected_directions or [])

    empty = {
        "status": "inconclusive",
        "passed": False,
        "inconclusive": True,
        "confidence": 0.0,
        "reason": "NO_GESTURE_FRAMES",
        "per_direction": [],
        "directions_detected": 0,
        "directions_expected": len(directions),
    }

    if not directions:
        empty["reason"] = "NO_DIRECTIONS"

        return empty

    per_direction: list[dict] = []
    detected = 0
    mismatched = 0

    # Hướng "center" (nhìn thẳng) KHÔNG phải thử thách quay — không đánh giá
    # góc quay cho nó. Nó chỉ là ảnh chính diện để làm mẫu chuẩn / đại diện.
    # Vì vậy nó không tính vào `directions_expected` (số hướng cần đạt).
    gesture_directions = [d for d in directions if d != CENTER_DIRECTION]

    for direction in directions:
        frames = frames_by_direction.get(direction) or []
        landmarks = landmarks_by_direction.get(direction) or []

        poses: list[dict[str, float]] = []

        for index in range(len(frames)):
            landmark = landmarks[index] if index < len(landmarks) else None
            pose = measure_pose(landmark)

            if pose is not None:
                poses.append(pose)

        entry = evaluate_direction(direction, poses, baseline)

        # Chỉ hướng QUAY thật mới tính vào kết luận "đạt/đạt được bao nhiêu".
        # "center" là ảnh chính diện — không phải hành động cần đạt.
        if direction != CENTER_DIRECTION:
            if entry["status"] == "ok":
                detected += 1
            elif entry["status"] == "mismatch":
                mismatched += 1

        per_direction.append(entry)

    # ------------------------------------------------------------------
    # Kết luận 3 trạng thái
    # ------------------------------------------------------------------
    #
    # - Có hướng SAI (mismatch) → FAIL: bằng chứng người dùng KHÔNG
    #   thực hiện đúng yêu cầu → có thể là ảnh in / video phát lại.
    # - Mọi hướng đạt → PASS.
    # - Còn lại (thiếu dữ liệu / quá nhẹ) → INCONCLUSIVE (không chặn).
    #
    # Lưu ý: hướng `center` không tính vào điều kiện "đạt" (xem trên).
    if mismatched > 0:
        status = "fail"
        reason = "WRONG_DIRECTION"
    elif detected == len(gesture_directions):
        status = "pass"
        reason = "OK"
    else:
        status = "inconclusive"
        reason = "PARTIAL_DIRECTIONS"

    confidence = detected / max(len(gesture_directions), 1)

    return {
        "status": status,
        "passed": status == "pass",
        "inconclusive": status == "inconclusive",
        "confidence": round(confidence, 3),
        "reason": reason,
        "per_direction": per_direction,
        "directions_detected": detected,
        "directions_expected": len(gesture_directions),
    }
