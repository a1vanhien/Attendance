"""Schemas Pydantic dùng chung cho API."""

from __future__ import annotations

from typing import Any

from pydantic import BaseModel, Field


class LivenessFrame(BaseModel):
    """Một frame liveness kèm thông tin thời gian.

    Client gửi ``{"image": "<base64>", "t": 1733000000123}``.

    ``t`` là timestamp (ms, epoch) lúc frame được chụp. Nhờ vậy server kiểm
    tra được nhịp frame — phân biệt "quay camera liên tục" với "bơm ảnh từ
    đĩa". Xem :func:`app.liveness.session.validate_frame_timing`.
    """

    image: str
    t: int | None = None
    # Hướng quay của frame — chỉ dùng cho lớp thử thách QUAY HƯỚNG.
    # Client gửi kèm để server biết frame nào thuộc hướng nào.
    # Giá trị hợp lệ: "up" | "down" | "left" | "right".
    direction: str | None = Field(default=None, max_length=16)


class GestureFrame(BaseModel):
    """Một ảnh chụp riêng cho MỘT hướng quay.

    Client gửi ``{"image": "<base64>", "t": 1733000000123, "direction": "left"}``.

    ``direction`` cho biết ảnh này thuộc hướng nào trong chuỗi server cấp —
    server dùng nó để biết nên đo góc ảnh nào vào nhóm nào, nhưng vẫn TỰ đo
    lại góc quay từ 5 mốc SCRFD (không tin client).
    """

    image: str
    t: int | None = None
    direction: str | None = Field(default=None, max_length=16)


class ErrorResponse(BaseModel):
    success: bool = False
    message: str
    code: str
    meta: dict[str, Any] | None = None


class SuccessResponse(BaseModel):
    success: bool = True
    data: dict[str, Any]


class EnrollRequest(BaseModel):
    member_id: int
    organization_id: int
    image: str = Field(..., description="Ảnh base64 (kèm hoặc không kèm data URI prefix)")
    liveness_frames: list[LivenessFrame | str] = Field(default_factory=list, max_length=30)
    threshold: float | None = None
    # Nonce của phiên liveness (do `/liveness/session` cấp).
    liveness_nonce: str | None = None


class GestureEnrollRequest(BaseModel):
    """Đăng ký khuôn mặt dựa trên thử thách QUAY HƯỚNG.

    Client chỉ cần làm MỘT việc: làm theo chuỗi hướng server cấp (quay sang
    trái / phải / ngẩng lên / cúi xuống), chụp ảnh riêng cho từng hướng. Server
    TỰ đo lại góc quay từ 5 mốc SCRFD — không tin client báo cáo.

    Nhờ vậy:
      - Client nhẹ & nhanh (không nháy màu, không quay 20 frame đếm chớm mắt).
      - Ảnh đa góc (mặt trước + các góc đã quay) được gộp thành MỘT template
        → nhận diện chính xác hơn khi người dùng không nhìn thẳng camera.
    """

    member_id: int
    organization_id: int
    # Ảnh chụp riêng cho từng hướng, kèm nhãn hướng ("up"/"down"/...).
    direction_frames: list[GestureFrame | str] = Field(default_factory=list, max_length=24)
    # Chuỗi hướng server đã cấp — thứ tự phải thực hiện.
    directions: list[str] = Field(default_factory=list, max_length=8)
    # Nonce của phiên liveness (do `/liveness/session` cấp) — dùng một lần.
    liveness_nonce: str | None = None
    threshold: float | None = None
    # Tư thế TRUNG TÍNH của người dùng (số đo khi nhìn thẳng) — dùng làm
    # mốc so sánh. Nhờ vậy ngưỡng có nghĩa "đã cử động so với tư thế thường
    # của bạn", không phụ thuộc mỗi người có hơi cúi / hơi nghiêng hay không.
    neutral_pose: dict[str, float] | None = None


class RecognizeRequest(BaseModel):
    member_id: int | None = None
    organization_id: int
    image: str
    candidates: list[dict[str, Any]] = Field(default_factory=list)
    threshold: float | None = None
    require_liveness: bool = True
    liveness_frames: list[LivenessFrame | str] = Field(default_factory=list, max_length=30)
    liveness_nonce: str | None = None


class VerifyRequest(BaseModel):
    member_id: int
    organization_id: int
    image: str
    embedding: list[float]
    threshold: float | None = None


class AuthenticateRequest(BaseModel):
    """Xác thực 1-1 đầy đủ: liveness → chất lượng → so khớp.

    Gộp các bước vào MỘT round-trip để:
      - loại ảnh giả (liveness) TRƯỚC khi trích xuất embedding — rẻ hơn,
      - chỉ gọi detector một lần cho ảnh chính,
      - Laravel không phải gọi 2 endpoint (`/verify` + `/liveness`).
    """

    member_id: int
    organization_id: int
    image: str = Field(..., description="Ảnh chính (base64, có hoặc không data URI prefix)")
    embedding: list[float] = Field(..., description="Embedding tham chiếu đã đăng ký")
    liveness_frames: list[LivenessFrame | str] = Field(default_factory=list, max_length=30)
    threshold: float | None = None
    # Bỏ qua liveness (chỉ dùng cho môi trường test / dữ liệu cũ).
    require_liveness: bool = True
    # Biên tối thiểu giữa ứng viên top-1 và top-2 — chống nhầm lẫn khi có
    # nhiều ứng viên gần giống nhau.
    min_margin: float | None = None
    # Ngưỡng chất lượng tối thiểu (mặc định lấy từ settings).
    min_quality_score: float | None = None
    scope: str = Field(default="checkin", max_length=32)
    # Nonce của phiên liveness (do `/liveness/session` cấp).
    liveness_nonce: str | None = None
    # Embedding của các thành viên KHÁC cùng tổ chức — dùng để tính biên
    # top1–top2 (chống nhầm lẫn giữa hai người giống mặt).
    challengers: list[dict[str, Any]] = Field(default_factory=list, max_length=200)
    # --- Lớp thử thách QUAY HƯỚNG ---
    # Chuỗi hướng server đã cấp — dùng để đối chiếu góc quay trên mặt.
    directions: list[str] = Field(default_factory=list, max_length=8)
    # Ảnh chụp riêng cho từng hướng (mỗi frame có nhãn `direction`).
    direction_frames: list[GestureFrame | str] = Field(default_factory=list, max_length=24)
    # Tư thế TRUNG TÍNH của người dùng — mốc so sánh cho ngưỡng góc quay.
    neutral_pose: dict[str, float] | None = None


class DetectRequest(BaseModel):
    """Yêu cầu phát hiện khuôn mặt — chỉ cần bbox, không so khớp.

    Dùng cho hướng dẫn "đưa mặt vào giữa khung" trong thời gian thực.
    """

    image: str = Field(..., description="Ảnh base64 (kèm hoặc không kèm data URI prefix)")


class LivenessRequest(BaseModel):
    organization_id: int
    member_id: int | None = None
    frames: list[LivenessFrame | str] = Field(default_factory=list, max_length=30)
    # Phạm vi dùng để tách khoá cache chống replay: "enroll" (đăng ký) và
    # "checkin" (điểm danh) là hai phiên khác nhau, cùng một người có thể
    # đăng ký rồi điểm danh ngay sau đó mà không bị coi là phát lại video.
    scope: str = Field(default="checkin", max_length=32)
    # Nonce của phiên liveness (do `/liveness/session` cấp) — dùng 1 lần.
    liveness_nonce: str | None = Field(default=None, max_length=128)
    # Chuỗi hướng server đã cấp (thứ tự phải thực hiện) — dùng để đối chiếu
    # góc quay trên mặt. Rỗng = không chạy lớp thử thách quay hướng.
    directions: list[str] = Field(default_factory=list, max_length=8)
    # Ảnh chụp riêng cho từng hướng (mỗi frame có nhãn `direction`).
    direction_frames: list[GestureFrame | str] = Field(default_factory=list, max_length=24)
    # Tư thế TRUNG TÍNH của người dùng — mốc so sánh cho ngưỡng góc quay.
    neutral_pose: dict[str, float] | None = None


class LivenessResetRequest(BaseModel):
    """Xoá cache chống replay (khi người dùng bắt đầu lại từ đầu)."""

    organization_id: int
    member_id: int | None = None
    scope: str | None = Field(default=None, max_length=32)


class LivenessSessionRequest(BaseModel):
    """Yêu cầu cấp nonce cho một phiên liveness mới."""

    organization_id: int
    member_id: int | None = None
    scope: str = Field(default="checkin", max_length=32)
