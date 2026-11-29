# Smart Attendance Platform — Sinh trắc học khuôn mặt (phía Laravel)

Tài liệu này mô tả phần **Laravel** của GĐ4: cách lưu trữ, bảo vệ và sử dụng
khuôn mặt. Phần **AI service** (FastAPI) được mô tả trong [`ai-service.md`](ai-service.md).

---

## 1. Nguyên tắc bảo vệ dữ liệu sinh trắc học

Dữ liệu khuôn mặt là **dữ liệu sinh trắc học nhạy cảm** theo Nghị định 13/2023/NĐ-CP
(Việt Nam) và GDPR (EU). Hệ thống áp dụng các nguyên tắc sau:

| Nguyên tắc | Thực hiện |
|---|---|
| **Không lưu ảnh gốc vào database** | Database **không bao giờ** chứa ảnh khuôn mặt. Chỉ lưu vector đặc trưng (embedding) đã mã hóa. *(Ảnh đại diện là ngoại lệ duy nhất — xem mục 1.1)* |
| **Mã hóa tại chỗ** | Embedding được mã hóa **AES-256-GCM** trước khi ghi vào database. |
| **Chống hoán đổi bản ghi** | AAD (Additional Authenticated Data) gắn `organization_id` + `member_id` + `template_id` — ciphertext của người A không giải mã được ở người B. |
| **Tách khoá** | `BIOMETRIC_ENC_KEY` riêng biệt `APP_KEY`, xoay vòng định kỳ không ảnh hưởng phiên đăng nhập. |
| **Audit đầy đủ** | Mọi thao tác sinh trắc học ghi vào `biometric_access_logs` (ai gọi, ai chủ thể, kết quả). |
| **Log không chứa ảnh** | `ai_inference_logs` chỉ lưu **SHA-256 hash** của ảnh, không lưu ảnh. |
| **Thu hồi được** | Người dùng có thể xoá khuôn mặt bất kỳ lúc nào → template bị vô hiệu hoá ngay. |
| **Tách biệt tổ chức** | Mọi truy vấn template đều scope theo `organization_id` qua `BaseTenantModel` + `OrganizationScope`. |

### 1.1 Ngoại lệ: ảnh đại diện lấy từ ảnh chụp khuôn mặt

Theo yêu cầu nghiệp vụ, **ảnh chụp đầu tiên** khi đăng ký khuôn mặt có thể được dùng
làm **ảnh đại diện** của thành viên. Đây là ngoại lệ có kiểm soát so với nguyên tắc
"Không lưu ảnh gốc" ở trên:

| Biện pháp | Cách thực hiện |
|---|---|
| **Không nằm trong database** | Ảnh lưu trên disk **private** (`local`) tại `avatars/{orgId}/{memberId}.jpg` — **không** trong `public/`, **không** trong bảng `face_templates`. |
| **Tách khỏi sinh trắc học** | Đường dẫn & cơ chế lưu riêng hoàn toàn; `face_templates` vẫn chỉ chứa embedding mã hoá. |
| **Cờ bật/tắt** | `organization_profiles.settings_json['avatar_auto_from_face']` — quản trị tổ chức **tắt được** (mặc định **bật**). Xem **Cài đặt tổ chức → Bảo mật**. |
| **Ghi log** | Mỗi lần dùng ghi `biometric_access_logs` với action `avatar_from_face` → có dấu vết kiểm toán. |
| **Xoá được** | Thành viên tự xoá trong **Hồ sơ của tôi**. Thu hồi sinh trắc học → avatar từ khuôn mặt bị **xoá tự động**. |
| **Phục vụ có kiểm soát** | Route `GET /account/avatar` (của chính mình) và `GET /organization/members/{member}/avatar` (kiểm tra tenant + `MemberScope`). |
| **Cảnh báo minh bạch** | Trang đăng ký khuôn mặt hiển thị: *"Ảnh chụp cũng được dùng làm ảnh đại diện của bạn. Bạn có thể xoá ở Cài đặt."* |

> ⚠️ Vì ảnh mặt là **dữ liệu sinh trắc học nhạy cảm**, tổ chức không có nhu cầu dùng
> ảnh làm avatar nên **TẮT** cờ này.

---

## 2. Lưu đồ dữ liệu

### 2.1. Bảng `face_templates`

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| `id` | bigint | Khóa chính |
| `organization_id` | bigint | Tổ chức sở hữu (bắt buộc, index) |
| `member_id` | bigint | Thành viên sở hữu |
| `model_name` | string | Tên model, ví dụ `buffalo_l` |
| `embedding` | binary | **Ciphertext** đã mã hóa (nullable tạm thời trong transaction) |
| `embedding_size` | int | Số chiều (512) |
| `quality_score` | decimal | Điểm chất lượng trung bình lúc đăng ký |
| `liveness_passed` | bool | Đã vượt kiểm tra liveness khi đăng ký |
| `version` | int | Phiên bản template (tăng mỗi lần đăng ký lại) |
| `is_active` | bool | Chỉ một template active cho mỗi thành viên |

> **`embedding` nullable**: AAD cần `template_id`, mà `template_id` chỉ có sau
> khi `INSERT`. Template được tạo ở trạng thái "chưa có embedding" rồi mới ghi
> ciphertext — cả hai thao tác nằm trong **cùng một transaction**, nên template
> không bao giờ tồn tại ở trạng thái nửa vời ngoài transaction.
> Mọi truy vấn đọc template đều lọc `embedding IS NOT NULL`.

### 2.2. Định dạng ciphertext

```
┌─────────┬──────────────┬───────────────┬──────────────────────┐
│ version │      IV      │   auth_tag    │      ciphertext      │
│ 1 byte  │   12 bytes   │   16 bytes    │        N bytes       │
└─────────┴──────────────┴───────────────┴──────────────────────┘
```

| Thành phần | Giá trị |
|---|---|
| `version` | `\x01` — byte đầu tiên, cho phép nâng cấp định dạng sau này |
| `IV` | 12 byte ngẫu nhiên (`random_bytes(12)`) — **mới cho mỗi lần mã hóa** |
| `auth_tag` | 16 byte — GCM authentication tag, phát hiện mọi thao tác sửa đổi |
| `ciphertext` | Vector float32 đã đóng gói |

**Đóng gói vector float32** (nhỏ gọn, độc lập endian):

```
[count: uint32 big-endian][value_0: float32][value_1: float32]...
```

Dùng `pack('N', count).pack('f*', ...)` — vector 512 chiều chiếm 4 + 512×4 = **2052 byte**.

### 2.3. AAD — chống hoán đổi bản ghi

AAD là dữ liệu **không mã hóa** nhưng được xác thực bởi GCM tag. Bất kỳ thay
đổi nào trên AAD cũng làm giải mã thất bại.

```
face-template:{organization_id}:{member_id}:{template_id}
```

**Kịch bản tấn công bị chặn**:

| Kịch bản | Kết quả |
|---|---|
| Copy ciphertext của thành viên A sang thành viên B (cùng tổ chức) | ❌ `DecryptException` — AAD khác `member_id` |
| Copy ciphertext từ tổ chức A sang tổ chức B | ❌ `DecryptException` — AAD khác `organization_id` |
| Sửa 1 byte trong ciphertext | ❌ `DecryptException` — auth tag không khớp |
| Dùng lại ciphertext cũ sau khi thành viên đăng ký lại | ❌ `DecryptException` — AAD khác `template_id` |

---

## 3. Quy trình đăng ký khuôn mặt (enrollment)

### 3.1. Luồng tổng thể

```
┌─────────────┐   3 ảnh base64   ┌──────────────────────┐
│  Trình duyệt │ ──────────────► │ MemberFaceController │
└─────────────┘                  └──────────┬───────────┘
                                          │
                    ┌─────────────────────▼──────────────────────┐
                    │      FaceEnrollmentService::enroll()       │
                    │                                              │
                    │  1. Kiểm tra tenant: member.organization_id  │
                    │     phải khớp organization hiện tại          │
                    │  2. Với từng mẫu: gọi AI /api/v1/enroll    │
                    │     - mẫu lỗi (mờ/không có mặt) → BỎ QUA   │
                    │     - mẫu hợp lệ → giữ embedding            │
                    │  3. Nếu số mẫu hợp lệ < min_samples → THẤT BẠI│
                    │  4. Trung bình các embedding hợp lệ          │
                    │  5. Chuẩn hóa L2 (||v|| = 1)                  │
                    │  6. Tạo template (version++) + mã hóa         │
                    │  7. Vô hiệu hoá template cũ                   │
                    └─────────────────────┬──────────────────────┘
                                          │
                    ┌─────────────────────▼──────────────────────┐
                    │  face_templates + biometric_access_logs      │
                    └────────────────────────────────────────────┘
```

### 3.2. Đăng ký nhiều mẫu (multi-sample)

| Tham số | Mặc định | Ý nghĩa |
|---|---|---|
| `min_samples` | 3 | Số mẫu hợp lệ tối thiểu để đăng ký thành công |
| `max_samples` | 5 | Số mẫu tối đa client được gửi lên |

**Resilience với mẫu lỗi**: nếu trong 4 mẫu gửi lên có 1 mẫu bị mờ, mẫu đó bị
bỏ qua nhưng quá trình vẫn thành công nếu còn đủ `min_samples` mẫu hợp lệ.
Chỉ khi **toàn bộ** mẫu hợp lệ không đủ `min_samples` mới thất bại.

**Chuẩn hóa vector mẫu**: trung bình các embedding của các mẫu hợp lệ, sau
đó chuẩn hóa L2. Cách này giảm nhiễu từ điều kiện chụp và tăng độ ổn định
của template so với lấy nguyên một mẫu.

### 3.3. Giao diện người dùng

| Bước | Màn hình | Hành động |
|---|---|---|
| 1 | Chụp ảnh | Web Component `<face-capture>` — camera trước, chụp liên tiếp 3–5 mẫu |
| 2 | Kiểm tra liveness | Chuỗi frame có chớm mắt + chuyển động |
| 3 | Xác nhận | Submit 3 mẫu base64 + chuỗi liveness |

Component: `backend/resources/js/face-capture.js` (Web Component thuần, không phụ thuộc framework).

---

## 4. Quy trình xác minh & điểm danh

### 4.1. Luồng xác minh 1-1

```
┌──────────────────┐  ảnh + liveness frames  ┌────────────────────────┐
│ MemberFaceCtrl   │ ──────────────────────► │ FaceVerificationService│
└──────────────────┘                         └───────────┬────────────┘
                                                        │
                          ┌─────────────────────────────▼──────────────────────┐
                          │ 1. Lấy template ACTIVE của member (giải mã)      │
                          │ 2. Gọi AI /api/v1/verify → similarity             │
                          │ 3. Kiểm tra liveness (nếu có frames)              │
                          │ 4. Ghi ai_inference_logs (chỉ hash SHA-256)        │
                          │ 5. Nếu đạt: AttendanceCheckInService::markPresent  │
                          └───────────────────────────────────────────────────┘
```

### 4.2. Ngưỡng similarity

| Tham số | Mặc định | Ghi chú |
|---|---|---|
| `default_threshold` | 0.55 | Ngưỡng chuẩn ArcFace |
| `max_organization_threshold` | 0.65 | Tổ chức **không** được đặt vượt ngưỡng này |
| `min_quality_score` | 0.5 | Điểm chất lượng tối thiểu |

**Số liệu đo thực tế** (model `buffalo_l`, 6 người × 3 mẫu):

| Trường hợp | Similarity |
|---|---|
| Cùng người | **0.978** |
| Người khác | 0.041 – 0.125 |

Biên quyết định (0.125 → 0.978) rất rộng so với ngưỡng 0.55 → độ tin cậy cao.

### 4.3. Điểm danh idempotent

`AttendanceCheckInService::markPresent` được gọi lại một lần nữa cho cùng
thành viên + cùng phiên là **không tạo bản ghi trùng**. Bản ghi điểm danh lưu
thêm `face_similarity` và `liveness_passed` để truy vết.

---

## 5. Nhật ký & audit

### 5.1. `biometric_access_logs`

Ghi lại **mọi** lần truy cập sinh trắc học:

| Trường | Ý nghĩa |
|---|---|
| `organization_id` | Tổ chức |
| `member_id` | Chủ thể sinh trắc học |
| `action` | `enroll` / `verify` / `checkin` / `revoke` / `export` |
| `result` | `success` / `failed` / `denied` |
| `ip_address`, `user_agent` | Dấu vết truy cập |
| `metadata` | JSON: similarity, threshold, mã lý do |

### 5.2. `ai_inference_logs`

| Trường | Ý nghĩa |
|---|---|
| `image_hash` | SHA-256 của ảnh đầu vào — **không phải ảnh** |
| `model_name`, `model_version` | Model đã dùng |
| `latency_ms` | Độ trễ suy luận |
| `quality_score` | Điểm chất lượng |
| `success`, `failure_reason` | Kết quả |

> **Không bao giờ** lưu ảnh gốc vào database. Ảnh chỉ tồn tại trong RAM
> trong thời gian xử lý request.

---

## 6. Thu hồi & quản lý vòng đời

| Hành động | Kết quả |
|---|---|
| `DELETE /organization/biometric/face` | Template bị vô hiệu hoá (`is_active = 0`), ghi log `revoke` |
| Đăng ký lại | Template mới (`version++`), template cũ bị vô hiệu hoá |
| Member bị xoá khỏi tổ chức | Template mất hiệu lực theo cascade |
| Yêu cầu dữ liệu của chủ thể | `GDPR`/`NĐ-CP 13` → xoá template + log liên quan |

Thời gian lưu trữ: xem [`data-retention.md`](data-retention.md).

---

## 7. Cấu hình

### 7.1. Biến môi trường

| Biến | Mặc định | Mô tả |
|---|---|---|
| `BIOMETRIC_ENC_KEY` | (rỗng → fallback `APP_KEY`) | Khoá 32 byte: base64, hex 64 ký tự, hoặc chuỗi 32 byte thô |
| `AI_SERVICE_URL` | `http://ai-service:8000` | Địa chỉ FastAPI |
| `AI_SERVICE_TOKEN` | (null) | Header `X-Service-Token` |
| `AI_SERVICE_TIMEOUT` | 5 | Timeout request (giây) |
| `AI_SERVICE_CONNECT_TIMEOUT` | 2 | Timeout kết nối (giây) |
| `AI_SERVICE_RETRIES` | 1 | Số lần thử lại cho lỗi mạng/5xx |
| `AI_SIMILARITY_THRESHOLD` | 0.55 | Ngưỡng similarity |
| `AI_MIN_QUALITY_SCORE` | 0.5 | Điểm chất lượng tối thiểu |
| `AI_ENROLL_MIN_SAMPLES` | 3 | Số mẫu tối thiểu khi đăng ký |
| `AI_LIVENESS_MIN_BLINKS` | 2 | Số lần chớm mắt tối thiểu |
| `AI_LOG_INFERENCE` | true | Ghi `ai_inference_logs` |

> **Cảnh báo**: nếu `BIOMETRIC_ENC_KEY` chưa được đặt, hệ thống dùng `APP_KEY`
> làm khoá và ghi cảnh báo vào log. Điều này **không đạt yêu cầu tách khoá**
> của chính sách bảo mật — phải đặt khoá riêng trước khi đưa vào production.

### 7.2. Sinh khoá mã hóa

```bash
# Base64 (khuyến nghị)
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"

# Hex
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

---

## 8. Quyền & phân quyền

| Quyền | Ý nghĩa | Ai có |
|---|---|---|
| `attendance.face.checkin` | Điểm danh bằng khuôn mặt | Sinh viên, giảng viên, nhân viên |
| `attendance.face.enroll` | Đăng ký khuôn mặt | Thành viên (chính mình) |
| `attendance.biometric.manage` | Xoá/đăng ký lại khuôn mặt của người khác | Admin tổ chức |

Ma trận RBAC đầy đủ: [`authorization.md`](authorization.md).

---

## 9. Kiểm thử

`backend/tests/Feature/FaceBiometricTest.php` — **26 test, 66 assertions**:

| Nhóm | Nội dung |
|---|---|
| Mã hóa | Roundtrip, AAD sai bị từ chối, ciphertext bị sửa bị phát hiện, IV ngẫu nhiên |
| Đăng ký | Lưu template mã hóa, cập nhật hồ sơ, thiếu số mẫu bị từ chối, tenant khác bị từ chối, mẫu lỗi bị bỏ qua, đăng ký lại thay template cũ, AI service lỗi 5xx → bãi |
| Xác minh | Thành công, chưa đăng ký bị từ chối, không khớp bị từ chối, liveness thất bại bị từ chối |
| Điểm danh | Tạo bảo gi có mặt, phiên tổ chức khác bị từ chối, AI service hỏng bị từ chối, idempotent |
| Nhật ký | Ghi log suy luận, không lưu ảnh gốc |
| RBAC | Xoá khuôn mặt đặt lại hồ sơ, trang đăng ký, thiếu thành viên bị từ chối, vai trò không có quyền |

---

## 10. Xem thêm

- [`ai-service.md`](ai-service.md) — Kiến trúc AI service, liveness, hiệu năng
- [`threat-model.md`](threat-model.md) — Phân tích rủi ro
- [`data-retention.md`](data-retention.md) — Chính sách lưu trữ dữ liệu
- [`authorization.md`](authorization.md) — Ma trận RBAC
- [`api.md`](api.md) — Đặc tả API
