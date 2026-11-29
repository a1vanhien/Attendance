"""Cấu hình ứng dụng (đọc từ biến môi trường / file .env)."""

from __future__ import annotations

from functools import lru_cache

from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    """Cấu hình cho AI service."""

    model_config = SettingsConfigDict(
        env_file=".env",
        env_file_encoding="utf-8",
        extra="ignore",
    )

    # Ứng dụng
    app_name: str = "Smart Attendance AI Service"
    debug: bool = False
    log_level: str = "INFO"

    # Bảo mật
    service_token: str = ""
    service_token_required: bool = True

    # Mô hình
    model_name: str = "buffalo_l"
    model_dir: str = "./models"
    device: str = "cpu"
    embedding_size: int = 512
    # Kích thước đầu vào của detector SCRFD. 320 là điểm cân bằng tốt
    # giữa tốc độ (~660ms) và độ chính xác trên ảnh chụp mặt.
    det_size: list[int] = [320, 320]
    # Số thread ONNX Runtime dùng cho mỗi session. Giới hạn để tránh
    # oversubscription khi chạy nhiều worker uvicorn.
    ort_intra_op_threads: int = 4

    # Ngưỡng nhận diện
    default_threshold: float = 0.55
    max_threshold: float = 0.65
    min_quality_score: float = 0.5
    max_faces: int = 1

    # Liveness
    liveness_min_blinks: int = 2
    liveness_min_motion: float = 0.15
    liveness_replay_ttl_seconds: int = 300
    liveness_max_frame_interval_ms: int = 800
    liveness_max_frames: int = 30

    # Xử lý ảnh
    max_upload_bytes: int = 5 * 1024 * 1024
    resize_long_edge: int = 640
    min_face_size_px: int = 80
    # Ngưỡng phương sai Laplacian đo trên ảnh đã resize về 640px.
    # Tham khảo đo thực tế trên ảnh chụp mặt: rõ ~7-20, nhoè GaussianBlur(2) ~3.
    blur_threshold: float = 5.0

    # Cache
    redis_url: str = ""
    replay_cache_size: int = 4096

    # Mạng
    cors_origins: list[str] = []

    @property
    def cors_origins_list(self) -> list[str]:
        return self.cors_origins


@lru_cache
def get_settings() -> Settings:
    return Settings()


settings = get_settings()
