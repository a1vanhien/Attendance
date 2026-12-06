"""Phan tich bien dang hinh hoc cua khuon mat theo thoi gian - lop chong anh in.

LY DO CAN LAYP NAY
------------------
Cac lop liveness hien tai (chom mat theo do sang, chuyen dong theo pixel) deu
dung MOT nguyen tac: "so sanh frame nao voi frame nao". Chung ta day manh
them mot tinh huong: doc MOT ANH IN (hoac video phat lai) vao camera.

Anh in la MOT MAT PHANG. Khi ta nhung anh in vao khung hinh, moi bien dong
quan sat deu la bien doi affine/scale DONG NHAT cua ca tam anh. Do do:

  - Ty le giua cac moc (mat, mui, mieng) **khong doi**.
  - Khi nhung anh in xoay trong mat phang, tat ca khoang cach scale dong deu
    -> ty le van khong doi.
  - Khi dua anh in gan/xa camera, moi thu scale deu -> ty le van khong doi.

Nguoc lai, MOT NGUOI THAT co do sau: mui nho ra, tai an sau, xuong mat
cong khac nhau theo goc nhin. Khi nguoi nghieng ngang hoac dua gan/xa:

  - Ty le giua cac moc **thay doi ro ret** (parallax / perspective).
  - Góc nghieng cua khuon mat (roll) doi theo that.

Vay vay, mot chuoi frame ma "ty le moc khong doi" trong khi co bien dong
pixel -> bat buoc la mat phang -> la ANH IN.

Ham nay chi DUNG 5 moc SCRFD da co san (2 mat, mui, 2 khoe mieng) - KHONG
can them mo hinh nao, KHONG can tap them thu vien.

BA TIN HIEU
-----------
1. ``yaw_ratio``  = d(left_eye, nose) / d(right_eye, nose)
   - Anh in xoay/phong to trong mat phang -> ty le khong doi.
   - Mat that nghieng ngang -> mui dich ve mot ben -> ty le doi ro.

2. ``parallax_ratio`` = d(eye_mid, nose) / IOD
   - Anh in phang -> khi scale, moi thu scale deu -> ty le gan nhu khong doi.
   - Mat that -> mui nho ra nen khoang cach mat-mui doi KHAC ty le voi IOD.

3. ``roll`` (do) = atan2 vector noi 2 moc mat.

TIN HIEU TONG HOP
-----------------
``variation`` = max(bien dong yaw_ratio, bien dong parallax_ratio, bien dong roll
/ 30). Chuan hoa ve cung thang 0..1 de so sanh duoc voi cac lop khac.
"""

from __future__ import annotations

import math

import numpy as np

#: Khoang cach toi thieu giua 2 moc (px) de tinh lai duoc IOD.
MIN_EYE_SEPARATION = 12.0

#: Bien dong toi thieu cua yaw_ratio de coi la co nghieng ngang that.
#:
#: Do tren fixture: anh in xoay trong mat phang cho bien dong < 0.02;
#: mat that nghieng nhung 15-30 do cho bien dong 0.08-0.35.
YAW_VARIATION_MIN = 0.06

#: Bien dong toi thieu cua parallax_ratio (ty le mat-mui so voi IOD).
#:
#: Anh in phang cho bien dong < 0.03; mat that nhung gan/xa cho 0.05-0.20.
PARALLAX_VARIATION_MIN = 0.04

#: Bien dong toi thieu cua roll (do), chuan hoa ve 0..1.
ROLL_VARIATION_MIN_DEG = 3.0

#: He so chuan hoa roll: 30 do = bien dong 1.0.
ROLL_NORMALIZE_DEG = 30.0

#: So frame toi thieu de phan tich hinh hoc.
MIN_FRAMES = 3


def _safe_div(numerator: float, denominator: float) -> float:
    """Chia an toan - tra 0.0 khi mau so bang 0."""
    if abs(denominator) < 1e-6:
        return 0.0

    return numerator / denominator


def _distance(a: np.ndarray, b: np.ndarray) -> float:
    return float(np.linalg.norm(np.asarray(a, dtype=np.float32) - np.asarray(b, dtype=np.float32)))


def _extract_metrics(landmarks: np.ndarray) -> dict[str, float] | None:
    """Tính 3 tỷ lệ hình học từ 5 mốc SCRFD.

    SCRFD trả về theo thứ tự: ``[mắt trái, mắt phải, mũi, miệng trái, miệng phải]``.
    """
    points = np.asarray(landmarks, dtype=np.float32)

    if points.shape[0] < 3:
        return None

    left_eye = points[0]
    right_eye = points[1]
    nose = points[2]

    iod = _distance(left_eye, right_eye)

    if iod < MIN_EYE_SEPARATION:
        return None

    eye_mid = (left_eye + right_eye) / 2.0

    return {
        "yaw_ratio": _safe_div(_distance(left_eye, nose), _distance(right_eye, nose)),
        "parallax_ratio": _safe_div(_distance(eye_mid, nose), iod),
        "roll": math.degrees(
            math.atan2(
                float(right_eye[1] - left_eye[1]),
                float(right_eye[0] - left_eye[0]),
            )
        ),
    }


def _variation(values: list[float]) -> float:
    """Bien dong cuc dai - nhiet (max - min) cua mot chuoi gia tri.

    Dung bien cuc dai thay vi do lech chuan: mot gia tri lan trong chuoi
    (nguoi dung nghieng dau manh mot lan) van phai duoc tinh den.
    """
    if len(values) < 2:
        return 0.0

    array = np.asarray(values, dtype=np.float64)

    return float(array.max() - array.min())


def analyze_face_geometry(
    landmarks: list[np.ndarray | None],
    boxes: list[list[int]] | None = None,
) -> dict:
    """Phan tich bien dong hinh hoc cua khuon mat theo thoi gian.

    Args:
        landmarks: Danh sach 5 moc SCRFD cho tung frame (``None`` cho frame
            khong co mat).
        boxes: Danh sach bbox tuong ung (tuỳ chọn, hiện chưa dùng — giữ để
            tương lai có thể bổ sung cue khác).

    Returns:
        Dict gồm ``variation`` (0..1), các biến động thành phần, cờ
        ``passed`` và lý do.
    """
    metrics: list[dict[str, float]] = []

    for lms in landmarks:
        if lms is None:
            continue

        values = _extract_metrics(lms)

        if values is not None:
            metrics.append(values)

    if len(metrics) < MIN_FRAMES:
        return {
            "passed": False,
            "variation": 0.0,
            "yaw_variation": 0.0,
            "parallax_variation": 0.0,
            "roll_variation": 0.0,
            "frames_analyzed": len(metrics),
            "reason": "NOT_ENOUGH_FRAMES",
        }

    yaw_variation = _variation([m["yaw_ratio"] for m in metrics])
    parallax_variation = _variation([m["parallax_ratio"] for m in metrics])
    roll_variation = _variation([m["roll"] for m in metrics]) / ROLL_NORMALIZE_DEG

    # Tong hop: lay bien dong lon nhat trong 3 tin hieu.
    variation = max(yaw_variation, parallax_variation, roll_variation)

    yaw_ok = yaw_variation >= YAW_VARIATION_MIN
    parallax_ok = parallax_variation >= PARALLAX_VARIATION_MIN
    roll_ok = roll_variation >= (ROLL_VARIATION_MIN_DEG / ROLL_NORMALIZE_DEG)

    # Chi can MOT trong BA tin hieu dat la du - dung thuc te, nguoi that
    # khong phai luc nao cung vua ngoi vua nghien.
    passed = bool(yaw_ok or parallax_ok or roll_ok)

    if passed:
        reason = "OK"
    elif not roll_ok and yaw_variation < YAW_VARIATION_MIN:
        reason = "NO_YAW_CHANGE"
    else:
        reason = "NO_PARALLAX_CHANGE"

    return {
        "passed": passed,
        "variation": round(variation, 4),
        "yaw_variation": round(yaw_variation, 4),
        "parallax_variation": round(parallax_variation, 4),
        "roll_variation": round(roll_variation, 4),
        "yaw_ok": yaw_ok,
        "parallax_ok": parallax_ok,
        "roll_ok": roll_ok,
        "frames_analyzed": len(metrics),
        "reason": reason,
    }
