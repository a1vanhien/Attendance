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
    # giữa tốc độ (~15 ms) và độ chính xác trên ảnh chụp mặt.
    det_size: list[int] = [320, 320]
    # Kích thước detect cho frame KIỂM TRA SỐNG.
    #
    # Frame liveness chỉ cần bbox + 5 mốc để đo chớm mắt — không cần độ
    # chính xác cao như ảnh chính (ảnh chính dùng để sinh embedding).
    #
    # Đo thực tế trên 18 fixture (đo độ nhạy chớm mắt bằng cách dựng chuỗi
    # 20 frame có che mắt ở 3 frame giữa, so với chuỗi tĩnh):
    #
    # | det_size | bắt chớm mắt | chớm giả | ms/frame |
    # |----------|--------------|----------|---------|
    # | 320×320  | 17/18        | 0        | 18.8    |
    # | 256×256  |  5/18        | 0        | 12.7    |
    # | 192×192  | 13/18        | 0        |  7.9    |
    # | 160×160  | **16/18**    | 0        |  5.8    |
    # | 128×128  | 12/18        | 0        |  4.4    |
    #
    # 128×128 (giá trị trong kế hoạch ban đầu) **giảm độ nhạy rõ rệt** — chỉ
    # bắt được 12/18 cú chớm mắt do mốc mắt kém chính xác, làm tín hiệu
    # biên độ quá nhỏ. 160×160 giữ được 16/18 (gần bằng 320px) trong khi
    # nhanh gấp 3.2×.
    #
    # Lưu ý: kích thước phải là bội số của 32 — SCRFD ném lỗi
    # "operands could not be broadcast" với kích thước không chia hết cho 32
    # (208, 176, 144...).
    #
    # Giữ riêng setting này cũng giữ cho ONNX Runtime chỉ cần 2 Session
    # (một cho ảnh chính, một cho frame liveness) thay vì tạo Session mới
    # cho từng kích thước ảnh lạ.
    liveness_det_size: list[int] = [160, 160]
    # Số thread ONNX Runtime dùng cho mỗi session. Giới hạn để tránh
    # oversubscription khi chạy nhiều worker uvicorn.
    ort_intra_op_threads: int = 4
    # Số worker của pool suy luận (mỗi worker = 1 request AI đồng thời).
    # Đo thực tế: 2 worker → 256 ms cho 20 frame detect, 4 worker → 234 ms.
    det_inference_workers: int = 4
    # Số thread xử lý song song các frame BÊN TRONG một batch detect.
    # (Đo thực tế: tuần tự 293 ms, 4 luồng 234 ms, 6 luồng 235 ms.)
    det_batch_workers: int = 4

    # Ngưỡng nhận diện
    #
    # Đo thực tế trên fixture (6 người × 18 ảnh gồm biến thể mờ/tối/sáng/
    # nhiễu): similarity nội bộ min = 0.833, giữa hai người khác max = 0.199.
    # Khoảng phân tách rất rộng → đặt ngưỡng ở GIỮA khoảng này để vừa không
    # từ chối người thật (FRR thấp) vừa không chấp nhận nhầm (FAR = 0).
    #
    # Giá trị cũ 0.55 nằm trong khoảng phân tách nhưng quá xa về phía "an
    # toàn" → mọi ảnh đủ rõ đều vượt ngưỡng, kể cả ảnh của người KHÁC.
    # 0.65 vẫn giữ FAR = 0 trên bộ đo hiện tại, đồng thời là trần cho tổ chức.
    default_threshold: float = 0.65
    max_threshold: float = 0.65
    min_quality_score: float = 0.5
    max_faces: int = 1
    # Biên tối thiểu giữa ứng viên top-1 và top-2.
    #
    # Dùng để chống nhầm lẫn khi hai người rất giống mặt nhau: dù similarity
    # đã vượt ngưỡng, nếu ứng viên đứng đầu không vượt rõ ứng viên thứ hai thì
    # không đủ tin tưởng → trả AMBIGUOUS_MATCH, ưu tiên từ chối thay vì
    # chấp nhận nhầm.
    min_match_margin: float = 0.05

    # Liveness
    #
    # `min_blinks = 1` là mặc định: trong 20 frame @ 250ms (≈5 giây) một cú
    # chớm mắt là đủ để chống ảnh in/video tĩnh. Yêu cầu 2 lần chớm khiến
    # người dùng thật bị từ chối sai (FRR cao) — người dùng có thể chớm mắt
    # 1 lần rồi không chớm nữa vì đã thấy yêu cầu.
    liveness_min_blinks: int = 1
    liveness_min_motion: float = 0.15
    liveness_replay_ttl_seconds: int = 300
    liveness_max_frame_interval_ms: int = 800
    liveness_max_frames: int = 30
    # Số frame tối thiểu phải có mặt để coi là liveness đủ tin cậy.
    liveness_min_frames_with_face: int = 8

    # ------------------------------------------------------------------
    # Lớp hình học — chống ảnh in / video phát lại
    # ------------------------------------------------------------------
    #
    # Nguyên lý: ảnh in là một MẶT PHẲNG nên mọi biến động của nó đều là
    # biến đổi affine/scale đồng nhất → TỶ LỆ giữa các mốc không đổi.
    # Mặt người thật có độ sâu (mũi nhô ra) nên khi nghiêng/nghiêng ngang, các
    # tỷ lệ thay đổi rõ rệt.
    #
    # Bật/tắt lớp này bằng `liveness_require_geometry`. Tắt chỉ dùng để
    # chẩn đoán (đo xem lớp hình học bắt được bao nhiêu % ảnh giả).
    liveness_require_geometry: bool = True
    # Biến động tối thiểu của yaw_ratio (tỷ lệ khoảng cách mắt–mũi trái/phải).
    liveness_geometry_yaw_min: float = 0.06
    # Biến động tối thiểu của parallax_ratio (khoảng cách mắt–mũi / IOD).
    liveness_geometry_parallax_min: float = 0.04
    # Biến động tối thiểu của roll (độ).
    liveness_geometry_roll_min_deg: float = 3.0

    # ------------------------------------------------------------------
    # Lớp chớm mắt — hai tín hiệu độc lập + sàn tuyệt đối
    # ------------------------------------------------------------------
    #
    # Tín hiệu 1: độ sáng lòng trắng mắt (phân vị 90) / độ sáng vùng má.
    # Tín hiệu 2: hình học — khoảng cách mốc mắt đến mốc mũi / IOD.
    #
    # Cú chớm chỉ được tính khi CẢ HAI tín hiệu cùng biến động → ảnh in
    # không thể tạo ra cả hai cùng lúc.
    #
    # Sàn tuyệt đối: mức đóng phải thấp hơn baseline mở tối thiểu
    # `liveness_blink_absolute_drop` → chuỗi chỉ biến động nhẹ (nhiễu
    # nén video) không tự sinh ra "cú chớm mắt" hợp lệ.
    #
    # Chọn từ dữ liệu đo (6 chuỗi ảnh in × 15 biến thể):
    #   drop_max của ảnh in = 0.0075 … 0.0357
    # Một cú chớm thật giảm độ sáng lòng trắng mắt mạnh hơn nhiều.
    # => 0.045 nằm giữa hai vùng: chặn ảnh in, lọt cú chớm thật.
    liveness_blink_absolute_drop: float = 0.045
    # Tỷ lệ giảm tối thiểu so với biên độ chuỗi (điều kiện bổ sung).
    #
    #   (baseline - ngưỡng_đóng) / spread >= min_relative_drop
    #   ⇔ spread <= absolute_drop / min_relative_drop
    #
    # Với absolute_drop = 0.045 và min_relative_drop = 0.15:
    #   spread <= 0.30
    #
    # Nghĩa là chuỗi chỉ được coi là có chớm mắt khi biên độ chuỗi KHÔNG
    # quá lớn — chuỗi biến động mạnh (ảnh in xoay, người dùng cử động
    # nhiều) sẽ bị loại, đúng hướng "ưu tiên từ chối".
    liveness_blink_min_relative_drop: float = 0.15
    # Yêu cầu cả 2 tín hiệu cùng đạt (bật/tắt cho phép chẩn đoán).
    #
    # `True`  = dùng `min(pixel, geometry)` → cực chặt, nhưng trên webcam
    #           thật hai tín hiệu hiếm khi trùng khớp nên FRR rất cao
    #           (đo thực tế: `blink=0,geo=1` hoặc `blink=1,geo=0`).
    # `False` = tín hiệu PIXEL là quyết định; hình học chỉ để đối chiếu.
    #           An toàn vì ảnh in không tạo được cú chớm ở tín hiệu pixel.
    liveness_blink_require_both: bool = False

    # ------------------------------------------------------------------
    # Lớp nhịp frame — chặn bơm frame từ đĩa
    # ------------------------------------------------------------------
    #
    # Client phải gửi kèm timestamp của từng frame. Nếu thiếu hoặc sai
    # nhịp (bơm quá nhanh / quá chậm) → coi như không đạt.
    #
    # `liveness_require_frame_timestamps = False` chỉ dùng cho client cũ
    # hoặc môi trường test.
    liveness_require_frame_timestamps: bool = True
    # Khoảng cách tối thiểu giữa 2 frame liên tiếp (ms) — chống bơm nhanh.
    liveness_min_frame_gap_ms: int = 60
    # Dung sai cho timestamp (ms) — client và server có thể lệch đồng hồ.
    #
    # QUAN TRỌNG: dung sai này phải CHỨA ĐỦ cả chuỗi quay, không chỉ độ lệch
    # đồng hồ. Một phiên liveness gồm `liveness_max_frames` frame, mỗi frame
    # cách nhau `AUTO_LIVENESS_INTERVAL_MS` (250ms) → 20 frame = 5 giây, cộng
    # thời gian chụp/encode mỗi frame và độ trễ upload.
    #
    # Trước đây đặt 5000ms → mọi phiên thật đều bị từ chối với
    # `TIMESTAMP_OUT_OF_RANGE` vì frame ĐẦU TIÊN đã quá 5 giây tuổi khi
    # request tới server. Dung sai phải >= (span của chuỗi) + (độ trễ
    # upload + xử lý) + (độ lệch đồng hồ client/server).
    #
    # Công thức: 20 frame × 250ms = 5.0s, + 2s độ trễ upload/xử lý,
    # + 5s độ lệch đồng hồ → 12s. Lấy 30s cho an toàn (vẫn chặn được
    # việc phát lại chuỗi cũ vì nonce là single-use).
    liveness_frame_timestamp_tolerance_ms: int = 30000
    # Nonce phải khớp giữa lúc cấp và lúc xác minh (chống dùng lại phiên cũ).
    liveness_require_nonce: bool = True
    # Thời gian sống của nonce (giây).
    liveness_nonce_ttl_seconds: int = 600
    # File lưu nonce để KHÔNG mất khi restart (rỗng = chỉ dùng RAM).
    liveness_nonce_path: str = ""

    # ------------------------------------------------------------------
    # Lop thu thach QUAY HUONG - chong anh in / video phat lai
    # ------------------------------------------------------------------
    #
    # NGUYEN TAC
    # Server cap ngau nhien 2-3 huong trong {nang len, cui xuong, quay trai,
    # quay phai}. Frontend huong dan nguoi dung thuc hien tung huong va chup
    # anh rieng cho moi huong. Server TU DO lai goc quay tu 5 moc SCRFD -
    # khong tin client bao cao.
    #
    # Anh in la MOT MAT PHANG -> ty le giua cac moc khong bao gio doi ->
    # khong the tao ra chuoi hanh dong dung thu tu ngau nhien ma server yeu cau.
    #
    # Ket qua co **3 trang thai** (pass / fail / inconclusive): chi FAIL khi
    # co bang chung SAI huong; thieu du lieu -> inconclusive, KHONG chan.
    liveness_gesture_enabled: bool = True
    # So huong trong mot thu thach (2-4, bi kep trong khoang nay).
    liveness_gesture_length: int = 3
    # Thoi gian danh cho MOI huong (ms).
    liveness_gesture_duration_ms: int = 4000
    # Nguong lech `yaw_ratio` so voi 1.0 de coi la da quay ngang du ro.
    #
    # yaw_ratio = d(eye_trai, mui) / d(eye_phai, mui) - anh tho (khong mirror).
    # Nguoi dung quay dau sang trai -> mui dich sang phai anh -> ratio > 1.
    liveness_gesture_yaw_min: float = 0.10
    # Nguong lech `pitch_ratio` so voi 1.0 de coi la da nang/cui du ro.
    #
    # pitch_ratio = d(nose, mouth_mid) / d(nose, eye_mid) - to hai khoang
    # cach tren cung mot khuon mat nen doc lap co mat.
    # Nang len -> ratio > 1; cui xuong -> ratio < 1.
    liveness_gesture_pitch_min: float = 0.06

    # ------------------------------------------------------------------
    # Dang ky khuon mat theo cac huong quay - gop embedding da goc
    # ------------------------------------------------------------------
    #
    # Server siet chet: moi frame phai ro khuon mat, va cac frame phai
    # nhat quan voi nhau (cung mot nguoi, khong chuyen dong nhieu).

    enroll_min_samples: int = 3
    # Độ tương đồng trung bình giữa các frame (0..1).
    enroll_min_consistency: float = 0.55
    # Độ tương đồng tối thiểu giữa mọi cặp frame (0..1).
    enroll_min_similarity: float = 0.45

    # Xử lý ảnh
    max_upload_bytes: int = 5 * 1024 * 1024
    resize_long_edge: int = 640

    # Kích thước tối thiểu của mặt (px) để SCRFD nhận diện + ArcFace trích đặc
    # trưng. Nới xuống 56 để người dùng ngồi xa camera vẫn đăng ký/điểm danh
    # được — ảnh crop sát mặt vẫn đủ thông tin ở 56px.
    min_face_size_px: int = 56

    # Ngưỡng phương sai Laplacian đo trên ảnh đã resize về 640px.
    # Tham khảo đo thực tế trên ảnh chụp mặt: rõ ~7-20, nhoè GaussianBlur(2) ~3.
    # Nới xuống 3.2 để ảnh chụp từ xa (webcam laptop) không bị từ chối oan.
    blur_threshold: float = 3.2

    # Suy giảm hiệu năng
    #
    # ONNX Runtime giữ trạng thái trong bộ nhớ tiến trình suốt vòng đời.
    # Sau thời gian chạy dài, hiệu năng giảm mạnh: đo thực tế, 20 frame
    # liveness đi từ 411 ms lúc mới khởi động lên 1.881 ms sau 1.5 giờ
    # (chậm 4.5×) — trong khi code và model không đổi.
    #
    # `/health` sẽ báo `degraded=true` khi độ trễ detect vượt ngưỡng dưới
    # đây, để lớp vận hành khởi động lại tiến trình kịp thời.
    degrade_baseline_factor: float = 3.0
    degrade_floor_ms: float = 60.0

    # Cache
    redis_url: str = ""
    replay_cache_size: int = 4096
    # Đường dẫn file lưu cache chống replay (JSONL). Rỗng = chỉ dùng RAM.
    # Nên đặt ngoài thư mục mã nguồn (ví dụ /var/lib/ai-service/replay.jsonl).
    replay_cache_path: str = ""

    # Mạng
    cors_origins: list[str] = []

    @property
    def cors_origins_list(self) -> list[str]:
        return self.cors_origins

@lru_cache
def get_settings() -> Settings:
    return Settings()


settings = get_settings()
