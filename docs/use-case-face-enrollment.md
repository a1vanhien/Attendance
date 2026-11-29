# ĐẶC TẢ CA SỬ DỤNG — ĐĂNG KÝ KHUÔN MẶT (UC-BIO-02)

> Tài liệu đặc tả chi tiết cho quy trình **đăng ký khuôn mặt** của thành viên
> (biometric enrollment), triển khai ở Giai đoạn 4 (GĐ4).
>
> - **Sơ đồ Draw.io**: [`diagrams/face-enrollment.drawio`](diagrams/face-enrollment.drawio)
>   (3 trang: Lưu đồ · Sequence · Mô hình dữ liệu) — mở bằng draw.io desktop/web
>   hoặc **Draw.io Integration** trong VS Code.
> - **Tài liệu nguồn**: [`face-biometrics.md`](face-biometrics.md) · [`ai-service.md`](ai-service.md) ·
>   [`requirements.md`](requirements.md) §3.4 (AI-01, AI-02, AI-05) · [`api.md`](api.md) §5.
> - **Code hiện thực**: `app/Services/Biometric/FaceEnrollmentService.php`,
>   `app/Services/Biometric/EmbeddingCipher.php`, `app/Services/Ai/AiServiceClient.php`,
>   `app/Http/Controllers/Web/Organization/MemberFaceController.php`,
>   `resources/views/organization/biometric/face/index.blade.php`,
>   `resources/js/face-capture.js`, `ai-service/app/api/v1/enroll.py`,
>   `ai-service/app/api/v1/liveness.py`, `ai-service/app/liveness/pipeline.py`.
> - **Kiểm thử**: `backend/tests/Feature/FaceBiometricTest.php` — 26 test / 66 assertion.

---

## 1. Tổng quan

| Mục | Nội dung |
|---|---|
| **Mã** | UC-BIO-02 |
| **Tên** | Đăng ký khuôn mặt (Biometric Enrollment) |
| **Phân hệ** | D — AI nhận diện khuôn mặt · E — Cổng thành viên |
| **Yêu cầu gốc** | AI-01 (đăng ký nhiều mẫu), AI-02 (liveness), AI-04 (API độc lập), AI-05 (bảo vệ sinh trắc học), MP-02 (quy trình 3 bước) |
| **Tác nhân chính** | Thành viên (học sinh/sinh viên/nhân viên) — đăng ký cho chính mình |
| **Quyền** | `biometric.face.enroll` · `attendance.biometric.manage` (quản trị xoá/đăng ký lại cho người khác) |
| **Trạng thái** | ✅ Đã triển khai (GĐ4) |

## 2. Mục tiêu & phạm vi

**Mục tiêu**: biến ảnh khuôn mặt của thành viên thành **vector đặc trưng đã mã hoá** lưu trong hệ thống, dùng làm điều kiện xác minh khi điểm danh — **không bao giờ** lưu ảnh gốc vào database.

**Trong phạm vi**:

| # | Hạng mục |
|---|---|
| 1 | Thu thập 3–5 mẫu ảnh + chuỗi 20 frame liveness từ trình duyệt |
| 2 | Kiểm tra liveness (chớm mắt + chuyển động đầu + chống replay) |
| 3 | Trích xuất embedding 512 chiều (InsightFace `buffalo_l`) qua AI service |
| 4 | Trung bình các mẫu hợp lệ + chuẩn hóa L2 |
| 5 | Mã hoá AES-256-GCM (AAD chống hoán đổi bản ghi) |
| 6 | Ghi `face_templates` + `face_enrollments` + `biometric_access_logs` (1 transaction) |
| 7 | Tuỳ chọn: dùng ảnh chụp làm ảnh đại diện (cờ `avatar_auto_from_face`) |
| 8 | Thu hồi: xoá template + reset cache replay + gỡ avatar |

**Ngoài phạm vi**: điểm danh bằng khuôn mặt (UC-BIO-03, xem `unified-checkin.md` §5) · nhận diện 1-N trong nhóm >200 người.

## 3. Thuật ngữ

| Thuật ngữ | Định nghĩa |
|---|---|
| **Embedding** | Vector float32 512 chiều mô tả đặc trưng khuôn mặt (ArcFace `buffalo_l`) |
| **Mẫu (sample)** | Một ảnh base64 gửi lên AI service |
| **Mẫu hợp lệ** | Mẫu AI trả về embedding (không lỗi chất lượng) |
| **Template** | Bản ghi `face_templates` — embedding đã mã hoá của 1 thành viên |
| **Liveness** | Tín hiệu sống: chớm mắt ≥2 lần + chuyển động đầu + chống replay |
| **Replay cache** | Cache hash chuỗi frame (TTL 300s) chống phát lại video cũ |
| **AAD** | Additional Authenticated Data — dữ liệu xác thực gắn `org:member:template`, chống hoán đổi bản ghi |
| **Thu hồi (revoke)** | Vô hiệu hoá template + xoá cache replay + gỡ avatar |

## 4. Điều kiện tiên quyết

| # | Điều kiện |
|---|---|
| 1 | Tài khoản đã đăng nhập (`auth`) và được liên kết với `organization_members` có `status = active` trong tổ chức hiện tại |
| 2 | Có quyền `biometric.face.enroll` |
| 3 | `BIOMETRIC_ENC_KEY` đã cấu hình (32 byte) — nếu không sẽ fallback `APP_KEY` và ghi cảnh báo vào log (**không** đạt yêu cầu tách khoá) |
| 4 | AI service khỏe (`GET /health`), model `buffalo_l` đã nạp |
| 5 | Trình duyệt hỗ trợ `getUserMedia`; người dùng đã cấp quyền camera |
| 6 | Không có template active hiện tại — hoặc người dùng chọn "Đăng ký lại" |

## 5. Kích hoạt

Thành viên vào **Cổng thành viên → Hồ sơ của tôi / Đăng ký khuôn mặt** (`GET /organization/biometric/face`),
hoặc bị chặn bởi màn hình điểm danh khi phiên yêu cầu `face` mà chưa có template
(liên kết "đăng ký ngay" trong `checkin-session.blade.php`).

## 6. Luồng chính (Main Flow)

| # | Thành viên / Hệ thống | Xử lý chi tiết |
|---|---|---|
| 1 | `GET /organization/biometric/face` | `MemberFaceController::index()` → render view, truyền `minSamples` (3), `maxSamples` (5), `threshold` (0.55), `avatarAutoFromFace` |
| 2 | Bấm "Bật lại camera" | `<face-capture>` (`face-capture.js`) gọi `getUserMedia`; báo lỗi qua `sap:error` nếu không được cấp quyền |
| 3 | Tự động chụp mẫu | Mỗi frame đạt chất lượng (Laplacian sharpness + brightness + contrast) → `sap:sample` với ảnh base64; `sap:quality` báo chỉ số cho UI |
| 4 | Thu 20 frame liveness | Sau khi đủ `totalSamples` → `sap:frames` với `frames[]` (20 ảnh base64) |
| 5 | `POST /organization/biometric/face` | Body: `{ samples: string[3..5], liveness_frames?: string[<=30] }`; validate: mỗi ảnh ≤ 8 MB |
| 6 | | `FaceEnrollmentService::enroll()` — kiểm tra tenant: `member.organization_id == organization.id` → nếu sai: `TENANT_MISMATCH` |
| 7 | | Tạo `face_enrollments` với `status = processing`, `sample_count` |
| 8 | | **Liveness (tách riêng)**: `POST /api/v1/liveness` với `scope = "enroll"`, cache key `org{org}:enroll{member}` — tách riêng để (a) payload `/enroll` không quá nặng (~1 MB), (b) hash chống replay không đánh dấu oan REPLAY khi gửi cùng chuỗi frame cho nhiều mẫu |
| 9 | | **Vòng lặp mẫu**: mỗi mẫu → `POST /api/v1/enroll` → AI decode base64 → detect face → quality → embedding 512 |
| 10 | | Mẫu lỗi chất lượng (`LOW_QUALITY`, `NO_FACE_DETECTED`, `TOO_MANY_FACES`, `INVALID_IMAGE`) → **bỏ qua mẫu đó**, ghi log, tiếp tục vòng lặp |
| 11 | | Số mẫu hợp lệ `< min_samples` → `INSUFFICIENT_SAMPLES`, `enrollment.status = failed` |
| 12 | | `averageEmbedding()`: trung bình các embedding hợp lệ → chuẩn hóa L2 (`‖v‖ = 1`) |
| 13 | | `EmbeddingCipher::encrypt()` — AES-256-GCM, IV 12 byte ngẫu nhiên, auth tag 16 byte, AAD = `face-template:{org}:{member}:{template}` |
| 14 | | **Transaction**: vô hiệu hoá template cũ (`is_active = false`) → tạo template mới (`version`, `is_active = true`) → ghi ciphertext → cập nhật `face_enrollments.status = success` |
| 15 | | `organization_members.face_status = 'enrolled'`, `face_enrolled_at = now()` |
| 16 | | `biometric_access_logs`: `action = enroll`, `result = success` |
| 17 | | *Tuỳ chọn*: `AvatarService::fromFaceCapture()` — nếu `avatar_auto_from_face = true` → lưu `avatars/{orgId}/{memberId}.jpg` trên disk **private**; lỗi avatar **không** làm hỏng quy trình |
| 18 | | Response `200 { success, message, code: "OK", data: { quality_score, model, enrolled_at } }` → UI reload, hiện badge "Đã đăng ký" |

## 7. Luồng thay thế (Alternative Flows)

| ID | Điều kiện | Xử lý |
|---|---|---|
| A1 | 1 trong 4 mẫu bị mờ | Mẫu đó bị **bỏ qua**; quy trình vẫn thành công nếu còn ≥3 mẫu hợp lệ |
| A2 | Liveness không đạt (`BLINK_NOT_DETECTED`, `MOTION_NOT_DETECTED`) | `liveness_passed = false` vẫn ghi vào template (đánh dấu cờ), ghi log `action = enroll_liveness, result = failed`; quy trình đăng ký vẫn tiếp tục |
| A3 | Liveness phát hiện replay (`REPLAY_DETECTED`) hoặc ảnh tĩnh (`STATIC_IMAGE`) | Ghi log; không chấp nhận liveness |
| A4 | AI service trả 5xx / không kết nối | `AiServiceUnavailableException` → `enrollment.status = failed`, `failure_reason = AI_UNAVAILABLE` (hoặc mã gốc như `MODEL_NOT_READY`) → **422** với thông báo *"sự cố hệ thống, không phải do bạn"* |
| A5 | Thành viên đã có template | Trang hiện thẻ "Khuôn mặt đã đăng ký" + nút **"Đăng ký lại"** / **"Xoá dữ liệu khuôn mặt"** |
| A6 | Đăng ký lại | Template mới `version++`; template cũ bị vô hiệu hoá; cache replay được reset |
| A7 | `DELETE /organization/biometric/face` (thu hồi) | `is_active = false` cho mọi template → `POST /api/v1/liveness/reset` xoá cache replay → `face_status = 'none'` → gỡ avatar nếu avatar lấy từ khuôn mặt → log `action = enroll_revoke` |
| A8 | Tổ chức tắt cờ `avatar_auto_from_face` | Ảnh chụp chỉ dùng tạm để trích xuất đặc trưng rồi bị loại bỏ; UI hiện thông báo tương ứng |

## 8. Luồng lỗi (Error Flows)

| Mã | HTTP | Ý nghĩa | Nguồn |
|---|---|---|---|
| `INSUFFICIENT_SAMPLES` | 422 | Số mẫu hợp lệ < 3 (hoặc client gửi < 3) | Laravel / AI |
| `TENANT_MISMATCH` | 422 | Thành viên không thuộc tổ chức | Laravel |
| `LOW_QUALITY` | 422 | Ảnh mờ/tối/tương phản thấp — mẫu bị bỏ qua | AI service |
| `NO_FACE_DETECTED` | 422 | Không phát hiện khuôn mặt — mẫu bị bỏ qua | AI service |
| `TOO_MANY_FACES` | 422 | Ảnh chứa nhiều mặt (`max_faces = 1`) | AI service |
| `INVALID_IMAGE` | 422 | Không giải mã được base64 | AI service |
| `MODEL_NOT_READY` | 503 | Model chưa nạp xong | AI service |
| `AI_UNAVAILABLE` | 422/503 | AI service lỗi hoặc không kết nối | Laravel |
| `REPLAY_DETECTED` | — | Liveness: phát lại chuỗi frame cũ | AI service (liveness) |
| `STATIC_IMAGE` | — | Liveness: mọi frame giống hệt (ảnh in) | AI service (liveness) |
| `BLINK_NOT_DETECTED` | — | Liveness: không đủ số lần chớm mắt | AI service (liveness) |
| `MOTION_NOT_DETECTED` | — | Liveness: không có chuyển động đầu | AI service (liveness) |

> Lỗi liveness **không** làm hỏng quy trình đăng ký — chỉ được ghi vào cờ `liveness_passed`.

## 9. Quy tắc nghiệp vụ (Business Rules)

| # | Quy tắc |
|---|---|
| BR-1 | Database **không bao giờ** chứa ảnh khuôn mặt — chỉ lưu embedding đã mã hoá |
| BR-2 | Mỗi thành viên chỉ có **1** template `is_active = true`; đăng ký lại → template cũ bị vô hiệu hoá |
| BR-3 | Số mẫu hợp lệ tối thiểu = `ai_service.enroll.min_samples` (3); tối đa gửi = `max_samples` (5) |
| BR-4 | Vector template = trung bình các embedding hợp lệ, sau đó **chuẩn hóa L2** |
| BR-5 | Mã hoá AES-256-GCM; IV 12 byte **mới cho mỗi lần**; auth tag 16 byte |
| BR-6 | AAD = `face-template:{organization_id}:{member_id}:{template_id}` → ciphertext không thể "di chuyển" giữa người/tổ chức |
| BR-7 | Khoá mã hoá lấy từ `BIOMETRIC_ENC_KEY`, **tách biệt `APP_KEY`**; xoay vòng không ảnh hưởng phiên đăng nhập |
| BR-8 | Ghi log **mọi** thao tác sinh trắc học vào `biometric_access_logs` (ai gọi, ai chủ thể, kết quả) |
| BR-9 | `ai_inference_logs` chỉ lưu **SHA-256 hash** của ảnh — không lưu ảnh |
| BR-10 | Liveness được gọi **tách riêng** (`/liveness`, scope `enroll`) — không nhúng vào `/enroll` |
| BR-11 | Mẫu lỗi chất lượng **không** làm hỏng cả quy trình (bỏ qua mẫu đó) |
| BR-12 | Tenant isolation: `member.organization_id` phải khớp tổ chức hiện tại → `TENANT_MISMATCH` |
| BR-13 | Ngưỡng similarity: mặc định 0.55; tổ chức **không** đặt vượt 0.65 |
| BR-14 | Ảnh đại diện lấy từ ảnh chụp là **ngoại lệ có kiểm soát**: disk private, tách khỏi `face_templates`, tắt được, xoá được, log `avatar_from_face` |
| BR-15 | Lỗi lưu avatar **không** làm hỏng quy trình đăng ký |
| BR-16 | AI service **không** truy cập DB — giao tiếp qua REST + header `X-Service-Token` |

## 10. Giao diện người dùng (3 bước)

| Bước | Màn hình | Hành động |
|---|---|---|
| 1 | Chụp ảnh | `<face-capture>` — camera trước, tự chụp liên tiếp 3–5 mẫu khi khung hình đạt chất lượng; thanh tiến trình `n / 3` |
| 2 | Kiểm tra liveness | Chuỗi frame có chớm mắt + chuyển động đầu; thanh tiến trình `n / 20` |
| 3 | Xác nhận | Hệ thống trích xuất đặc trưng, mã hoá, lưu trữ → badge "Đăng ký thành công" |

Hỗ trợ hiển thị: chỉ số độ nét / ánh sáng / tương phản; ngưỡng khớp hiện tại (%); thông báo minh bạch về avatar tự động.

## 11. Dữ liệu vào/ra

**Input** (`POST /organization/biometric/face`):

| Field | Kiểu | Bắt buộc | Ràng buộc |
|---|---|---|---|
| `samples` | array\<string\> | ✅ | `min:3`, mỗi phần tử `string`, `max:8000000` |
| `liveness_frames` | array\<string\> | ❌ | `max:30`, mỗi phần tử `max:8000000` |

**Output** (200): `{ success: true, message, code: "OK", data: { quality_score, model, enrolled_at } }`
**Output** (422): `{ success: false, message, code, data: { quality_score, model, enrolled_at } }`

**Ghi vào DB**:

| Bảng | Nội dung ghi |
|---|---|
| `face_enrollments` | `status = processing → success/failed`, `sample_count`, `quality_score`, `liveness_passed`, `failure_reason`, `face_template_id` |
| `face_templates` | `embedding` (ciphertext), `embedding_size`, `model_name`, `quality_score`, `liveness_passed`, `version`, `is_active` |
| `organization_members` | `face_status = 'enrolled'`, `face_enrolled_at` |
| `biometric_access_logs` | `action = enroll / enroll_liveness`, `result`, `metadata_json` |
| `ai_inference_logs` | `image_hash` (SHA-256), `model_name`, `latency_ms`, `quality_score` |
| Storage private | `avatars/{orgId}/{memberId}.jpg` (tuỳ chọn) |

## 12. Route & quyền

| Method | URI | Tên route | Quyền |
|---|---|---|---|
| GET | `/organization/biometric/face` | `organization.biometric.face.index` | `biometric.face.enroll` |
| POST | `/organization/biometric/face` | `organization.biometric.face.enroll` | `biometric.face.enroll` |
| DELETE | `/organization/biometric/face` | `organization.biometric.face.destroy` | `biometric.face.enroll` |
| GET | `/organization/attendance/face-check-in` | `organization.biometric.face.checkin.page` | `member.portal.access` |
| POST | `/organization/attendance/face-check-in` | `organization.biometric.face.checkin` | `member.portal.access` |
| POST | `/organization/attendance/face-verify` | `organization.biometric.face.verify` | `member.portal.access` |

**Nội bộ AI service** (không phải API công khai): `POST /api/v1/enroll`, `POST /api/v1/liveness`, `POST /api/v1/liveness/reset` — header `X-Service-Token`.

## 13. Cấu hình

| Khoá | Mặc định | Ý nghĩa |
|---|---|---|
| `ai_service.enroll.min_samples` | 3 | Số mẫu hợp lệ tối thiểu |
| `ai_service.enroll.max_samples` | 5 | Số mẫu tối đa client gửi |
| `ai_service.default_threshold` | 0.55 | Ngưỡng similarity |
| `ai_service.max_organization_threshold` | 0.65 | Trần ngưỡng tổ chức được đặt |
| `ai_service.min_quality_score` | 0.5 | Điểm chất lượng tối thiểu |
| `ai_service.liveness.mode` | `strict` | `strict` = chớm mắt **và** chuyển động; `relaxed` = chỉ chớm mắt |
| `ai_service.liveness.min_blinks` | 2 | Số lần chớm mắt tối thiểu |
| `ai_service.liveness.min_motion` | 0.15 | Ngưỡng chuyển động đầu |
| `ai_service.liveness.replay_ttl_seconds` | 300 | TTL cache chống replay |
| `ai_service.liveness.max_frames` | 30 | Số frame liveness tối đa |
| `ai_service.embedding_encryption_key` | env | `BIOMETRIC_ENC_KEY` — 32 byte (base64 / hex / thô) |
| `organization_profiles.settings_json['avatar_auto_from_face']` | `true` | Cờ dùng ảnh chụp làm avatar |

## 14. Tiêu chí chấp nhận (Acceptance Criteria)

| AC | Điều kiện | Kết quả mong đợi |
|---|---|---|
| AC-1 | Gửi 3 mẫu hợp lệ + 20 frame liveness đạt | 200; `face_templates` có 1 bản ghi `is_active = true`, `embedding` là ciphertext (≠ plaintext) |
| AC-2 | Roundtrip giải mã | `decrypt(embedding, đúng AAD)` trả về vector 512 chiều |
| AC-3 | AAD sai (khác `member_id` hoặc `organization_id` hoặc `template_id`) | `DecryptException` — bản ghi không bị "di chuyển" được |
| AC-4 | Sửa 1 byte ciphertext | `DecryptException` (auth tag không khớp) |
| AC-5 | IV mỗi lần mã hoá khác nhau | 2 lần mã hoá → 2 IV khác nhau |
| AC-6 | Gửi 2 mẫu | 422 `INSUFFICIENT_SAMPLES` |
| AC-7 | 4 mẫu trong đó 1 mẫu mờ | Vẫn thành công với 3 mẫu hợp lệ; mẫu lỗi được log `result = failed` |
| AC-8 | Thành viên tổ chức khác | `TENANT_MISMATCH` |
| AC-9 | AI service trả 5xx | `enrollment.status = failed`, `failure_reason` lưu mã lỗi, trả 422 |
| AC-10 | Đăng ký lại | Template cũ `is_active = false`, template mới `version++` |
| AC-11 | AI service down giữa chừng | Không có template "nửa vời" ngoài transaction — `embedding` chỉ ghi trong cùng transaction |
| AC-12 | Kiểm tra DB sau khi đăng ký | **Không** có ảnh khuôn mặt trong bất kỳ bảng nào (chỉ `image_hash`) |
| AC-13 | `biometric_access_logs` | Có bản ghi `action = enroll, result = success` |
| AC-14 | Cờ `avatar_auto_from_face = true` | Avatar được lưu ở disk private; thu hồi template → avatar bị xoá |
| AC-15 | Thiếu quyền `biometric.face.enroll` | 403 |
| AC-16 | `DELETE /organization/biometric/face` | Template vô hiệu hoá, cache replay reset, `face_status = 'none'` |

## 15. Sơ đồ

### 15.1 Lưu đồ (Draw.io — trang 1)

> File: [`diagrams/face-enrollment.drawio`](diagrams/face-enrollment.drawio) → trang **"1. Luu do dong ky khuon mat"**

```mermaid
flowchart TB
    subgraph C["Thành viên (trình duyệt)"]
        C1["GET /organization/biometric/face<br/>mở trang đăng ký"]
        C2["&lt;face-capture&gt;<br/>tự chụp 3–5 mẫu khi ảnh sắc + đủ sáng"]
        C3["Thu 20 frame liveness<br/>(chớm mắt 2 lần + nghiêng đầu)"]
        C4["POST /organization/biometric/face<br/>{ samples[], liveness_frames[] }"]
        C5["Hiển thị kết quả / thông báo lỗi<br/>(tự động chụp lại nếu thất bại)"]
        C1 --> C2 --> C3 --> C4 --> C5
    end

    subgraph L["Laravel (backend)"]
        L1["MemberFaceController::enroll()<br/>validate samples ≥ 3, mỗi ảnh ≤ 8 MB"]
        L2["FaceEnrollmentService::enroll()<br/>kiểm tra tenant: member.organization_id == org"]
        L3["evaluateLiveness()<br/>POST /api/v1/liveness (scope = enroll)"]
        L4["Vòng lặp mẫu:<br/>POST /api/v1/enroll → embedding[] + quality_score"]
        L5["Mẫu lỗi chất lượng → BỎ QUA mẫu đó"]
        L6["averageEmbedding()<br/>trung bình + chuẩn hóa L2"]
        L7["EmbeddingCipher::encrypt()<br/>AES-256-GCM + AAD"]
        L8["Transaction:<br/>face_templates + face_enrollments + biometric_access_logs<br/>member.face_status = enrolled"]
        L9["Lỗi: enrollment.status = failed + failure_reason"]
        L10["AvatarService::fromFaceCapture() (tuỳ chọn)"]
        L1 --> L2 --> L3 --> L4 --> L5 --> L6 --> L7 --> L8
        L4 -->|mẫu hợp lệ| L6
        L5 -->|số mẫu hợp lệ < 3| L9
        L8 -.-> L10
    end

    subgraph A["AI Service (FastAPI)"]
        A1["POST /api/v1/liveness<br/>replay cache → chớm mắt → chuyển động đầu"]
        A2["POST /api/v1/enroll<br/>decode → detect face (buffalo_l) → quality → embedding 512"]
        A3["Lỗi 5xx → AI_UNAVAILABLE (lỗi hệ thống)"]
        A1 --> A2
        A2 -.-> A3
    end

    subgraph D["Dữ liệu"]
        D1[("face_templates<br/>embedding BLOB (ciphertext)")]
        D2[("face_enrollments<br/>status / sample_count / quality")]
        D3[("biometric_access_logs<br/>action / result")]
        D4[("Storage private<br/>avatars/{org}/{member}.jpg")]
    end

    C4 -->|HTTP POST| L1
    L3 -->|X-Service-Token| A1
    L4 -->|X-Service-Token| A2
    A1 -->|liveness_passed| L3
    A2 -->|embedding[]| L4
    A3 -->|AI_UNAVAILABLE| L9
    L8 --> D1
    L8 --> D2
    L8 --> D3
    L8 -.-> D4
    L8 -->|JSON| C5
    L9 -->|422| C5
```

### 15.2 Sequence (Draw.io — trang 2)

```mermaid
sequenceDiagram
    autonumber
    participant U as Thành viên
    participant C as MemberFaceController
    participant S as FaceEnrollmentService
    participant A as AiServiceClient
    participant AI as AI Service (FastAPI)
    participant DB as MySQL / Storage

    U->>C: GET /organization/biometric/face
    C-->>U: view + camera (yêu cầu quyền)
    U->>U: chụp 3–5 mẫu + 20 frame liveness
    U->>C: POST { samples[], liveness_frames[] }
    C->>C: validate (samples ≥ 3, mỗi ảnh ≤ 8 MB)
    C->>S: enroll(org, member, samples, frames)
    S->>S: kiểm tra tenant
    S->>A: POST /api/v1/liveness (scope=enroll)
    A->>AI: X-Service-Token + frames[]
    AI-->>A: liveness_passed + reason
    A-->>S: kết quả liveness
    loop Mỗi mẫu
        S->>A: POST /api/v1/enroll (image base64)
        A->>AI: X-Service-Token + image
        AI-->>A: embedding[] + quality_score
        A-->>S: embedding[]
    end
    S->>S: trung bình + chuẩn hóa L2 + AES-256-GCM
    S->>DB: INSERT face_templates / face_enrollments / biometric_access_logs
    DB-->>S: OK
    S-->>C: ok + template + quality_score
    C-->>U: 200 { success, quality_score, model, enrolled_at }
```

### 15.3 Mô hình dữ liệu (Draw.io — trang 3)

```mermaid
erDiagram
    organizations ||--o{ organization_members : "1 : N"
    organizations ||--o{ face_templates : "1 : N"
    organization_members ||--o{ face_templates : "1 : N"
    organization_members ||--o{ face_enrollments : "1 : N"
    organization_members ||--o{ biometric_access_logs : "1 : N"
    face_templates ||--o{ face_enrollments : "1 : 0..1"

    face_templates {
        bigint id PK
        bigint organization_id FK
        bigint member_id FK
        string model_name "buffalo_l"
        binary embedding "AES-256-GCM ciphertext"
        int embedding_size "512"
        decimal quality_score
        bool liveness_passed
        int version
        bool is_active
    }
    face_enrollments {
        bigint id PK
        bigint organization_id FK
        bigint member_id FK
        bigint face_template_id FK
        string status "processing/success/failed"
        int sample_count
        decimal quality_score
        bool liveness_passed
        string failure_reason
    }
    biometric_access_logs {
        bigint id PK
        bigint organization_id FK
        bigint member_id FK
        string actor_type
        bigint actor_id
        string action "enroll/enroll_liveness/..."
        string result "success/failed/denied"
        string ip_address
        string user_agent
        json metadata_json
    }
    ai_inference_logs {
        bigint id PK
        bigint organization_id
        string image_hash "SHA-256 - KHÔNG phải ảnh"
        string model_name
        int latency_ms
        decimal quality_score
        bool success
        string failure_reason
    }
```

## 16. Bảo mật & tuân thủ

| Biện pháp | Chi tiết |
|---|---|
| Mã hoá tại chỗ | AES-256-GCM, IV ngẫu nhiên 12 byte / lần |
| Chống hoán đổi bản ghi | AAD gắn `org:member:template` |
| Tách khoá | `BIOMETRIC_ENC_KEY` riêng `APP_KEY` |
| Không lưu ảnh | DB chỉ có embedding mã hoá + `image_hash` |
| Audit đầy đủ | `biometric_access_logs` cho mọi thao tác |
| Xác thực service | Header `X-Service-Token`, AI không truy cập DB |
| Thu hồi được | Người dùng tự xoá; tổ chức xoá hộ (quyền `attendance.biometric.manage`) |
| Tuân thủ | Nghị định 13/2023/NĐ-CP (VN) & GDPR — xem `data-retention.md` |

## 17. Rủi ro & hạn chế đã biết

| Vấn đề | Ảnh hưởng | Hướng xử lý |
|---|---|---|
| Liveness `strict` chặn quá chặt trên điện thoại giá rẻ | Người dùng không đăng ký được | Chuyển tổ chức sang `relaxed`; PoC 20 thiết bị Android giá rẻ (`requirements.md` §7) |
| Độ trùng khớp InsightFace trên camera giám sát | Đăng ký sai người | PoC 50 người × 3 điều kiện ánh sáng; ngưỡng trần 0.65 |
| FAR/FRR mới đo trên 6 người (18 ảnh) | Chưa đủ cơ sở thống kê | Mục tiêu FAR ≤ 1%, FRR ≤ 5% |
| AI service là điểm phụ thuộc đơn lẻ | Đăng ký fail khi service down | Retry + thông báo "sự cố hệ thống"; cân nhắc hàng đợi queue |
| Ảnh đại diện từ ảnh sinh trắc học | Rủi ro riêng tư nếu tổ chức bật | Cờ `avatar_auto_from_face` tắt được; tách disk riêng; xoá tự động khi thu hồi |
| `embedding` nullable tạm trong transaction | Rủi ro template nửa vời | Cả hai thao tác trong **cùng** transaction; mọi truy vấn đọc lọc `embedding IS NOT NULL` |

## 18. Ngoài phạm vi

- Điểm danh bằng khuôn mặt → UC-BIO-03 / `unified-checkin.md` §5.
- Nhận diện 1-N trong nhóm >200 người (`requirements.md` §6).
- Xác thực đa yếu tố / sinh trắc học vân tay.
