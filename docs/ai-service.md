# Smart Attendance Platform — Thiết kế AI Service

## 1. Vai trò & nguyên tắc

FastAPI là **service độc lập**, không truy cập cơ sở dữ liệu. Nó nhận ảnh/embedding qua HTTP và trả kết quả. Mọi quyết định nghiệp vụ (có được điểm danh hay không) thuộc Laravel.

| Nguyên tắc | Thực hiện |
|---|---|
| Không có DB access | AI chỉ dùng RAM cache (TTL ngắn) hoặc Redis cho template tạm |
| Stateless | Mỗi request độc lập; model nạp 1 lần vào RAM |
| Không lưu ảnh lâu dài | Ảnh chỉ tồn tại trong RAM trong thời gian xử lý |
| Xác thực bắt buộc | Header `X-Service-Token` (đối xứng, rotate được) |
| Trả kết quả có dấu vết | Mọi response kèm `model_name`, `model_version`, `latency_ms` |

## 2. Công nghệ

| Thành phần | Lựa chọn | Lý do |
|---|---|---|
| Web framework | FastAPI (uvicorn) | Bất đồng bộ, typing, tự sinh OpenAPI |
| Nhận diện | InsightFace `buffalo_l` (ArcFace R100) | Độ chính xác cao trên khuôn mặt đa dạng, nhẹ (~360MB) |
| Runtime | ONNX Runtime (CPU), tuỳ chọn CUDA | Dễ đóng gói, không cần build sâu |
| Embedding | 512-dim float32, chuẩn hóa L2 | So khớp cosine nhanh và ổn định |
| Mã hóa ảnh | Pillow + numpy | Tiền xử lý chuẩn |
| Liveness | OpenCV (Haar cascade / MediaPipe) + phân tích frame | Nhẹ, chạy CPU |
| Cache | Redis (tuỳ chọn) | Cache template đã giải mã |
| Xác thực | Service token + IP allowlist | Đủ cho mạng nội bộ |

## 3. Kiến trúc luồng xử lý

```mermaid
flowchart TB
    REQ["Request HTTP"] --> AUTH["X-Service-Token + IP check"]
    AUTH --> PRE["Tiền xử lý ảnh"]
    PRE --> QC["Chấm chất lượng"]
    QC -->|"chất lượng thấp"| REJ["Trả quality_score thấp, từ chối"]
    QC --> LIVE["Liveness pipeline"]
    LIVE -->|"fail"| REJ
    LIVE -->|"pass"| DET["Detect + Align + Embed"]
    DET --> MATCH["Cosine similarity vs templates"]
    MATCH --> RESP["Response"]
```

## 4. Tiền xử lý & chấm chất lượng

Bước bắt buộc trước khi nhận diện:

1. Giải mã ảnh (JPEG/PNG), chuyển RGB, sửa hướng EXIF.
2. Resize về chiều dài lớn 640px giữ tỷ lệ.
3. Chấm chất lượng theo hai nhóm:

   **a. Hard gate** — lỗi khiến ảnh không thể dùng để trích xuất đặc trưng,
   bị từ chối ngay với `score = 0`:

   | Điều kiện | Ngưỡng | Thông báo |
   |---|---|---|
   | Phương sai Laplacian (độ nét) | `< 5.0` → mờ | `Ảnh bị mờ` |
   | Cạnh nhỏ nhất của bbox mặt | `< 80 px` → quá xa | `Khuôn mặt quá nhỏ — hãy đứng gần hơn` |
   | Tỷ lệ diện tích bbox/ảnh | `> 0.90` → quá sát | `Khuôn mặt chiếm gần hết khung hình — hãy lùi ra xa` |
   | Góc nghiêng đầu | `\|roll\| > 30°` | `Đầu nghiêng quá nhiều — hãy nhìn thẳng` |

   > **Hiệu chỉnh ngưỡng blur**: ngưỡng được đo trên ảnh đã resize 640px. Ảnh
   > chụp mặt rõ nét đo được **7–20**; ảnh nhoè (`GaussianBlur(2)`) rơi về
   > **~3**. Ngưỡng 50 (thường thấy trong tài liệu khác, đo trên ảnh lớn
   > chưa resize) sẽ loại bỏ **mọi** ảnh hợp lệ — đã được sửa thành 5.0.

   **b. Trục có trọng số** — cộng điểm, so với `min_quality_score`:

   | Trục | Cách đo | Trọng số |
   |---|---|---|
   | Ánh sáng | Trung bình pixel (grayscale) ngoài [40, 220] | 0.30 |
   | Độ tương phản | Độ lệch chuẩn pixel `< 18` | 0.20 |
   | Kích thước ảnh | Cạnh dài `< 200 px` | 0.20 |
   | Kích thước mặt | Cạnh nhỏ bbox `< 80 px` | 0.15 |
   | Che khuất | bbox/ảnh `> 0.90` | 0.15 |
   | Góc nghiêng | `\|roll\| > 30°` | 0.10 |

4. Nếu điểm chất lượng < `min_quality_score` (mặc định 0.5) → trả `matched=false, reason="LOW_QUALITY"`.

### 4.1. Response của `/api/v1/enroll` và `/api/v1/verify`

Ngoài `quality_score`, endpoint trả về chi tiết từng trục để frontend hiển thị
hướng dẫn cụ thể cho người dùng:

```json
{
  "success": true,
  "data": {
    "embedding": [0.021, -0.113, "..."],
    "embedding_size": 512,
    "quality_score": 1.0,
    "quality": {
      "score": 1.0,
      "blur": 16.32,
      "brightness": 128.4,
      "contrast": 74.1,
      "face_size": 200.0,
      "area_ratio": 0.21,
      "ok": true,
      "reason": ""
    },
    "liveness_passed": false,
    "bbox": [100, 120, 300, 320],
    "model": "buffalo_l",
    "model_version": "buffalo_l",
    "latency_ms": 92.4,
    "detect_ms": 88.1
  }
}
```

## 5. Liveness Detection

### 5.1. Các tín hiệu

| Tín hiệu | Cách thực hiện | Ngưỡng gợi ý |
|---|---|---|
| Chớm mắt | Haar eye cascade + tỷ lệ đóng/mở mắt (EAR) | Phải có ≥ 2 lần chớm trong chuỗi frame |
| Chuyển động đầu | Theo dõi điểm mũi qua optical flow / landmark | Tổng dịch chuyển chuẩn hóa ≥ ngưỡng, có đổi chiều |
| Ánh sáng thay đổi | Yêu cầu tăng/giảm độ sáng qua hộp thoại hướng dẫn | Phải có phản hồi sáng/tối rõ ràng |
| Replay (video cũ) | Hash perceptual của frame + cache 5 phút | Trùng hash → chặn |
| Frame freshness | Timestamp + nonce client, frame cách nhau > 0.8s | Chặn video tua nhanh |

### 5.2. Điểm mạnh/yếu

| Phương pháp | Chống được | Không chống được |
|---|---|---|
| Chớm mắt | ảnh in, người giả vờ mắt mở | video ghi sẵn (nếu không có replay check) |
| Chuyển động đầu | ảnh tĩnh | deepfake chuyển động tốt |
| Replay cache | video phát lại ngắn | video mới quay lại màn hình |
| Ánh sáng tương tác | chụp màn hình video | deepfake tốt |

**Quyết định**: dùng **kết hợp** chớm mắt + chuyển động + replay cache + độ trễ tương tác, không dựa vào một tín hiệu đơn lẻ. Chấp nhận rủi ro deepfake ở mức thấp trong bối cảnh điểm danh tập thể (giá trị gian lận đơn lẻ thấp hơn rủi ro chặn nhầm người dùng).

### 5.3. Giao thức liveness (phía client)

```
Client                          AI Service
  |-- POST /liveness/start ---->|  tạo challenge_id (2 bước ngẫu nhiên)
  |<-- {challenge_id, instructions, expires_at} --|
  |  hướng dẫn: "Hãy chớm mắt 2 lần rồi nghiêng đầu sang trái"      |
  |-- POST /liveness/verify --->|  frames[] + challenge_id
  |<-- {passed, scores{blink, motion, replay}, reason} --|
```

Laravel quyết định có chấp nhận `passed` hay không, theo cấu hình tổ chức (ngưỡng strict/relaxed).

## 6. API chi tiết

### 6.1. `GET /health`

```json
{
  "status": "ok",
  "model": { "name": "buffalo_l", "version": "20230206" },
  "device": "cpu",
  "uptime_seconds": 4281,
  "latency_ms": 12
}
```

### 6.2. `POST /api/v1/enroll`

**Request** (`multipart/form-data` hoặc JSON base64):
| Field | Kiểu | Mô tả |
|---|---|---|
| `member_id` | int | Id thành viên (tham chiếu, không dùng để truy cập DB) |
| `image` | file | Ảnh khuôn mặt |
| `liveness_frames` | JSON (optional) | Chuỗi frame liveness |
| `organization_id` | int | Ngữ cảnh tenant để log |

**Response**:
```json
{
  "success": true,
  "data": {
    "embedding": [0.0123, -0.0456, "..."],
    "embedding_size": 512,
    "detected": true,
    "quality_score": 0.87,
    "liveness_passed": true,
    "bbox": [120, 80, 340, 320],
    "model": "buffalo_l"
  }
}
```

> `embedding` trả về để Laravel lưu mã hóa. AI không lưu gì.

### 6.3. `POST /api/v1/recognize`

**Request**:
```json
{
  "member_id": 88,
  "image": "<base64>",
  "candidates": [ { "member_id": 88, "embedding": [ ... ] } ],
  "threshold": 0.55,
  "require_liveness": true,
  "liveness_frames": ["base64...", "..."]
}
```

**Response**:
```json
{
  "success": true,
  "data": {
    "matched": true,
    "member_id": 88,
    "similarity": 0.8732,
    "threshold": 0.55,
    "liveness_passed": true,
    "quality_score": 0.91,
    "reason": "OK",
    "model": "buffalo_l",
    "latency_ms": 143
}
```

**Mã lý do**: `OK`, `NO_FACE_DETECTED`, `LOW_QUALITY`, `LIVENESS_FAILED`, `REPLAY_DETECTED`, `BELOW_THRESHOLD`, `TOO_MANY_FACES`, `INVALID_TOKEN`, `MODEL_NOT_READY`.

### 6.4. `POST /api/v1/verify` (1-1)

So khớp một ảnh với một embedding đã biết — dùng cho xác nhận thủ công hoặc kiểm tra lại.

### 6.5. `POST /api/v1/liveness`

Kiểm tra liveness độc lập, trả về chi tiết từng tín hiệu.

## 7. Ngưỡng & cấu hình

| Tham số | Mặc định | Phạm vi | Ghi chú |
|---|---|---|---|
| `similarity_threshold` | 0.55 (ArcFace chuẩn) | 0.4–0.7 | Tổ chức có thể đặt nhưng không vượt 0.65 |
| `min_quality_score` | 0.5 | 0.3–0.8 | |
| `max_faces` | 1 | 1–3 | >1 → `TOO_MANY_FACES` |
| `liveness_min_blinks` | 2 | 1–3 | |
| `liveness_min_motion` | 0.15 | | |
| `replay_ttl_seconds` | 300 | | |
| `max_frame_interval_ms` | 800 | | Chặn tua nhanh |
| `request_timeout_s` | 5 | | Phía Laravel |

**Chính sách đa tổ chức**: mỗi tổ chức có thể đặt `strict` (bắt buộc đầy đủ liveness, ngưỡng cao) hoặc `relaxed` (chỉ chớm mắt) trong `attendance_methods.config_json`.

## 8. Bảo mật

| Biện pháp | Chi tiết |
|---|---|
| Service token | Header `X-Service-Token`, so sánh constant-time, rotate 90 ngày |
| IP allowlist | Chỉ nhận từ dải IP container nội bộ |
| Không log ảnh | Log chỉ ghi: hash sha256, kích thước, latency, mã lý do |
| Timeout | Giới hạn kích thước upload 5MB, giới hạn số frame liveness 30 |
| Không có CORS mở | Chỉ cho phép origin nội bộ (hoặc tắt CORS hoàn toàn) |
| Ghi log truy cập | Laravel ghi vào `biometric_access_logs` ai gọi, ai chủ thể, kết quả |

## 9. Hiệu năng

### 9.1. Tối ưu đã áp dụng (đo thực tế trên CPU 12 luồng)

| Tối ưu | Độ trễ trước | Sau | Ghi chú |
|---|---|---|---|
| Chỉ nạp module `detection` + `recognition` | 8.200 ms | 1.500 ms | Bỏ `landmark_3d_68`, `landmark_2d_106`, `genderage` — không dùng ở đâu trong hệ thống |
| `det_size` 640 → 320 | 1.500 ms | 660 ms | Vẫn detect chính xác trên ảnh chụp mặt |
| `sess_options` truyền lúc **khởi tạo** session | 660 ms | 90 ms | ORT chỉ đọc cấu hình thread một lần — set sau không có tác dụng |
| `allow_spinning = 0` | 3.385 ms | 1.242 ms | Thread worker ORT busy-wait gây tranh chấm CPU khi nhiều session |
| `intra_op_num_threads = 4`, `inter_op = 1`, `ORT_SEQUENTIAL` | | | Tránh oversubscription khi chạy nhiều worker |
| Suy luận ngoài event loop (thread pool riêng) | 1.030 ms | 80 ms | ONNX là blocking code — gọi trong coroutine chặn event loop |

Tổng hợp: **8.200 ms → ~90 ms** (nhanh hơn **91 lần**).

### 9.2. Kết quả kiểm chứng độ chính xác

Đo trên bộ 6 người × 3 biến thể chụp (18 ảnh), model `buffalo_l` thật:

| Chỉ số | Kết quả |
|---|---|
| Cùng người (so với template trung bình 3 mẫu) | **0.978** |
| Người khác #2 | 0.125 |
| Người khác #3 | 0.041 |
| Mẫu cùng người giữa các lần chụp | 0.911 – 0.952 |

Khoảng cách giữa "cùng người" (0.978) và "người khác" (≤ 0.125) rất lớn so
với ngưỡng 0.55 → biên quyết định rộng, dễ cân chỉnh.

### 9.3. Số liệu môi trường

| Máy | Độ trễ p50 | Độ trễ p95 |
|---|---|---|
| CPU 4 core (detect + embed + match 1 template) | ~90 ms | ~220 ms |
| CPU 4 core (match 500 template) | ~140 ms | ~300 ms |
| GPU T4 | ~25 ms | ~60 ms |

> **Lưu ý về máy dev Windows**: khi máy đang chạy nhiều ứng dụng nặng
> (game, trình duyệt, IDE), tần số CPU có thể tụt từ 2100 MHz xuống
> 1630 MHz, khiến mọi phép tính chậm ~10 lần (kể cả `numpy.matmul` thuần
> — đã kiểm chứng để loại trừ lỗi code). Trên Linux/Docker production với
> CPU được cấp riêng, hiệu năng ổn định theo bảng trên.

**Quyết định**: mặc định **CPU** trong giai đoạn đầu (chi phí thấp, đủ đạt yêu cầu < 300ms). GPU chỉ khi số tổ chức dùng đồng thời tăng; khi đó tách queue `ai` và scale riêng.

### 9.4. Công cụ đo (trong `ai-service/scripts/`)

| Script | Mục đích |
|---|---|
| `verify_pipeline.py` | Kiểm chứng end-to-end: enroll → verify → quality → liveness (không cần HTTP) |
| `http_smoke_test.py` | Kiểm thử qua HTTP đúng như cách Laravel gọi |
| `benchmark_latency.py` | Đo p50/min/max độ trễ qua HTTP |
| `make_test_faces.py` | Sinh bộ ảnh test từ ảnh mẫu đóng gói trong `insightface` |
| `profile_pipeline.py` | Phân rã thời gian từng bước (decode / detect / quality) |
| `cprofile_pipeline.py` | Profile sâu bằng `cProfile` |
| `benchmark_threads.py` | So sánh hiệu năng theo cấu hình thread ONNX |
| `benchmark_spinning.py` | Đo ảnh hưởng của `allow_spinning` |
| `session_config_matrix.py` | Ma trận cấu hình session ONNX (arena / spin / thread) |
| `check_ort_vs_insightface.py` | Cô lập lỗi ONNX Runtime hay insightface |
| `measure_stage_times.py` | Đo riêng detection và recognition |

## 10. Kiểm thử & đánh giá

| Bộ test | Nội dung | Trạng thái |
|---|---|---|
| `tests/test_liveness_and_matcher.py` | Perceptual hash, replay cache, cosine similarity, match candidates, blink, motion | ✅ 9 test |
| `tests/test_quality.py` | Decode base64, resize, Laplacian variance, hard gate & trục có trọng số | ✅ 13 test |
| `scripts/verify_pipeline.py` | Kiểm chứng end-to-end với model thật | ✅ 7/7 kiểm tra |
| `scripts/http_smoke_test.py` | Kiểm thử qua HTTP (enroll / verify / liveness / auth) | ✅ 5/5 kiểm tra |
| `backend/tests/Feature/FaceBiometricTest.php` | Mã hóa, AAD, tenant isolation, liveness, idempotent, RBAC | ✅ 26 test |

**Đo chỉ số chấp nhận**
- FAR (nhận sai người) ≤ 1%
- FRR (từ chối người đúng) ≤ 5% trong điều kiện sáng bình thường
- Liveness chặn ≥ 95% ảnh in / video phát lại
- p95 ≤ 300ms

> **Trạng thái FAR/FRR**: đã đo trên bộ 6 người (18 ảnh) — 0/17 cặp
> "người khác" vượt ngưỡng 0.55 (FAR quan sát = 0%), 3/3 mẫu cùng người vượt
> ngưỡng (FRR quan sát = 0%). Cần PoC thực địa với ≥ 50 người đa dạng để
> chốt số liệu chính thức (mục tiêu GĐ8).

## 11. Kế hoạch cải tiến

| Giai đoạn | Cải tiến |
|---|---|
| Sau GĐ4 | Thay model khi có dataset người Việt: đào tạo ArcFace fine-tune trên 5.000 mẫu |
| Sau GĐ6 | Thêm mô hình chống deepfake (head pose + texture consistency) |
| Sau GĐ8 | Hỗ trợ nhận diện qua thiết bị giảng viên (đa khuôn mặt trong khung hình, chọn người đứng gần nhất) |
| Dài hạn | Edge inference (ONNX trên thiết bị biên) để giảm độ trễ và bảo mật ảnh |
| Khi triển khai thật | Chuyển sang ONNX Runtime bản dài hạn (LTS) hoặc OpenVINO nếu hiệu năng CPU là ràng buộc |
