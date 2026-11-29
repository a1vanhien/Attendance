"""Schemas Pydantic dùng chung cho API."""

from __future__ import annotations

from typing import Any

from pydantic import BaseModel, Field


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
    liveness_frames: list[str] | None = Field(default=None, max_length=30)
    threshold: float | None = None


class RecognizeRequest(BaseModel):
    member_id: int | None = None
    organization_id: int
    image: str
    candidates: list[dict[str, Any]] = Field(default_factory=list)
    threshold: float | None = None
    require_liveness: bool = True
    liveness_frames: list[str] | None = Field(default=None, max_length=30)


class VerifyRequest(BaseModel):
    member_id: int
    organization_id: int
    image: str
    embedding: list[float]
    threshold: float | None = None


class LivenessRequest(BaseModel):
    organization_id: int
    member_id: int | None = None
    frames: list[str] = Field(default_factory=list, max_length=30)
    # Phạm vi dùng để tách khoá cache chống replay: "enroll" (đăng ký) và
    # "checkin" (điểm danh) là hai phiên khác nhau, cùng một người có thể
    # đăng ký rồi điểm danh ngay sau đó mà không bị coi là phát lại video.
    scope: str = Field(default="checkin", max_length=32)


class LivenessResetRequest(BaseModel):
    """Xoá cache chống replay (khi người dùng bắt đầu lại từ đầu)."""

    organization_id: int
    member_id: int | None = None
    scope: str | None = Field(default=None, max_length=32)
