# Smart Attendance Platform — Thiết kế API

## 1. Nguyên tắc

- Base URL: `/api/v1`. Web UI dùng Blade gọi cùng API qua session (CSRF) hoặc API qua token.
- Xác thực: **Laravel Sanctum** (Bearer token cho mobile/PWA, cookie session cho Blade).
- Mọi endpoint nghiệp vụ đều yêu cầu tenant context → header `X-Organization: {slug}` hoặc token đã gắn tenant.
- Phân quyền: `permission:{slug}` middleware + Policy.
- Phân trang: `page`, `per_page` (mặc định 20, tối đa 100).
- Định dạng lỗi thống nhất.

### 1.1. Cấu trúc response thành công

```json
{
  "success": true,
  "data": { },
  "meta": { "page": 1, "per_page": 20, "total": 137 }
}
```

### 1.2. Cấu trúc lỗi

```json
{
  "success": false,
  "message": "Dữ liệu không hợp lệ.",
  "errors": { "email": ["Email đã tồn tại."] },
  "code": "VALIDATION_ERROR",
  "trace_id": "9f1c..."
}
```

| HTTP | `code` |
|---|---|
| 400 | `BAD_REQUEST` |
| 401 | `UNAUTHENTICATED` |
| 403 | `FORBIDDEN` |
| 404 | `NOT_FOUND` (cũng dùng cho truy cập chéo tenant) |
| 409 | `CONFLICT` (trùng, xung đột trạng thái) |
| 422 | `VALIDATION_ERROR` |
| 429 | `RATE_LIMITED` |
| 503 | `SUBSCRIPTION_INACTIVE`, `SERVICE_UNAVAILABLE` |

## 2. Xác thực & token

| Endpoint | Mô tả |
|---|---|
| `POST /auth/login` | Đăng nhập email/mật khẩu → token + thông tin user + tenant hiện tại |
| `POST /auth/logout` | Thu hồi token hiện tại |
| `POST /auth/refresh` | Đổi access token |
| `POST /auth/forgot-password` / `POST /auth/reset-password` | Quy trình quên mật khẩu |
| `POST /auth/mfa/challenge` / `POST /auth/mfa/verify` | MFA (TOTP) |
| `GET /auth/me` | Thông tin tài khoản + role + quyền hiện có |

Token có scope `tenant:{organization_id}`; đổi tổ chức → phải đăng nhập lại (an toàn, tránh nhảy tenant bằng token cũ).

## 3. API nhóm Super Admin — `/api/v1/platform`

| Method | Endpoint | Quyền |
|---|---|---|
| GET | `/platform/organizations` | `platform.organizations.view` |
| POST | `/platform/organizations` | `platform.organizations.create` |
| GET | `/platform/organizations/{id}` | `platform.organizations.view` |
| PATCH | `/platform/organizations/{id}` | `platform.organizations.update` |
| POST | `/platform/organizations/{id}/approve` | `platform.organizations.approve` |
| POST | `/platform/organizations/{id}/activate` | `platform.organizations.activate` |
| POST | `/platform/organizations/{id}/suspend` | `platform.organizations.suspend` |
| GET | `/platform/organizations/{id}/usage` | `platform.organizations.view` |
| GET/POST/PATCH/DELETE | `/platform/plans[/{id}]` | `platform.plans.manage` |
| GET | `/platform/subscriptions` | `platform.subscriptions.manage` |
| POST | `/platform/subscriptions` | `platform.subscriptions.manage` |
| POST | `/platform/subscriptions/{id}/renew` | `platform.subscriptions.manage` |
| POST | `/platform/subscriptions/{id}/cancel` | `platform.subscriptions.manage` |
| GET/POST | `/platform/invoices` | `platform.invoices.manage` |
| PATCH | `/platform/invoices/{id}` | `platform.invoices.manage` |
| POST | `/platform/invoices/{id}/mark-paid` | `platform.invoices.manage` |
| GET | `/platform/admins`, POST | `platform.admins.manage` |
| GET | `/platform/metrics/overview` | `platform.metrics.view` |
| GET | `/platform/metrics/usage` | `platform.metrics.view` |
| POST | `/platform/notifications` | `platform.notifications.broadcast` |
| GET | `/platform/logs` | `platform.logs.view` |
| GET | `/platform/logs/export` | `platform.logs.view` |

## 4. API nhóm Tổ chức — `/api/v1/organization`

| Method | Endpoint | Quyền |
|---|---|---|
| GET/PATCH | `/organization/profile` | `organization.profile.view/update` |
| PATCH | `/organization/branding` | `organization.branding.manage` |
| GET/POST/PATCH/DELETE | `/organization/departments[/{id}]` | `organization.departments.manage` |
| GET | `/organization/departments/tree` | `organization.departments.view` |
| GET/POST | `/organization/members` | `organization.members.view/manage` |
| GET/PATCH/DELETE | `/organization/members/{id}` | `organization.members.view/manage` |
| POST | `/organization/members/import` | `organization.members.import` |
| GET | `/organization/members/import/{jobId}` | `organization.members.import` |
| GET/POST | `/organization/classes[/{id}]` | `organization.classes.view/manage` |
| POST | `/organization/classes/{id}/members` | `organization.classes.manage` |
| POST | `/organization/classes/{id}/instructors` | `organization.classes.manage` |
| GET/POST | `/organization/courses[/{id}]` | `organization.courses.manage` |
| GET/POST/PATCH/DELETE | `/organization/roles[/{id}]` | `organization.roles.manage` |
| POST | `/organization/members/{id}/roles` | `organization.roles.manage` |
| GET/PATCH | `/organization/methods` | `organization.settings.manage` |
| GET/PATCH | `/organization/security` | `organization.security.manage` |
| GET | `/organization/settings` | `organization.settings.manage` |

## 5. API nhóm Điểm danh — `/api/v1/attendance`

> **Trạng thái GĐ3 (2026-11-05)**: các endpoint nghiệp vụ đã được triển khai dưới
> dạng **Web route** (Blade + form) tại `/organization/attendance/*` để phục vụ giao diện
> giảng viên và thành viên. Bảng dưới đây là **hợp đồng API v1** sẽ được mở cho
> mobile app ở GĐ6.

| Method | Endpoint | Quyền | Mô tả |
|---|---|---|---|
| GET | `/attendance/sessions` | `attendance.sessions.view` | Lọc: `class_id`, `from`, `to`, `status` |
| POST | `/attendance/sessions` | `attendance.sessions.create` | Tạo phiên |
| GET | `/attendance/sessions/{id}` | `attendance.sessions.view` | Chi tiết + thống kê nhanh |
| PATCH | `/attendance/sessions/{id}` | `attendance.sessions.update` | Sửa cấu hình phiên |
| POST | `/attendance/sessions/{id}/open` | `attendance.sessions.update` | Mở phiên |
| POST | `/attendance/sessions/{id}/close` | `attendance.sessions.close` | Đóng phiên + đánh absent cho chưa điểm danh |
| POST | `/attendance/sessions/{id}/cancel` | `attendance.sessions.cancel` | Hủy phiên |
| GET | `/attendance/sessions/{id}/qr` | `attendance.qr.issue` | Trả token QR ký (TTL ngắn) |
| POST | `/attendance/sessions/{id}/qr/refresh` | `attendance.qr.issue` | Cấp token QR mới |
| GET | `/attendance/sessions/{id}/records` | `attendance.records.view` | Danh sách kết quả realtime |
| POST | `/attendance/sessions/{id}/manual` | `attendance.manual.mark` | Điểm danh thủ công (bắt buộc `reason`) |
| POST | `/attendance/records/{id}/override` | `attendance.records.override` | Ghi đè trạng thái |
| GET | `/attendance/records/{id}/logs` | `attendance.records.view` | Lịch sử thay đổi |
| POST | `/attendance/scan` | `member.portal.access` | **Điểm danh bằng QR** (payload + chữ ký + nonce) |
| POST | `/attendance/face-verify` | `member.portal.access` | **Điểm danh bằng khuôn mặt** (multipart ảnh + token phiên) |
| POST | `/attendance/gps-verify` | `member.portal.access` | Kiểm tra GPS, trả khoảng cách |
| GET | `/attendance/sessions/{id}/export` | `attendance.records.export` | Xuất Excel |
| GET | `/attendance/live/{sessionId}` | `attendance.sessions.view` | Endpoint polling fallback (realtime) |

### 5.0.1. Endpoint Web đã triển khai (GĐ3)

| Method | URI | Quyền | Mô tả |
|---|---|---|---|
| GET/PUT | `/organization/attendance-methods` | `organization.settings.manage` | Cấu hình phương thức theo tổ chức |
| GET | `/organization/attendance/sessions` | `attendance.sessions.view` | Danh sách phiên |
| GET/POST | `/organization/attendance/sessions[/create]` | `attendance.sessions.create` | Tạo phiên |
| GET/PUT/DELETE | `/organization/attendance/sessions/{session}` | `attendance.sessions.*` | Chi tiết / sửa / xoá |
| POST | `/organization/attendance/sessions/{session}/open` | `attendance.sessions.update` | Mở phiên |
| POST | `/organization/attendance/sessions/{session}/close` | `attendance.sessions.close` | Đóng phiên |
| POST | `/organization/attendance/sessions/{session}/cancel` | `attendance.sessions.cancel` | Huỷ phiên |
| GET | `/organization/attendance/live/{session}` | `attendance.sessions.view` | Màn hình QR động |
| GET | `/organization/attendance/live/{session}/qr` | `attendance.qr.issue` | Phát hành token QR (JSON) |
| GET | `/organization/attendance/sessions/{session}/records` | `attendance.records.view` | Bảng kết quả |
| POST | `/organization/attendance/sessions/{session}/records/manual` | `attendance.manual.mark` | Điểm danh thủ công |
| PUT | `/organization/attendance/sessions/{session}/records/{record}` | `attendance.records.override` | Ghi đè trạng thái |
| GET | `/organization/attendance/check-in` | `member.portal.access` | Cổng quét QR của thành viên |
| POST | `/organization/attendance/check-in` | `member.portal.access` | Xác thực mã QR & điểm danh |

### 5.0.2. Endpoint Web đã triển khai (GĐ4 — khuôn mặt)

| Method | URI | Quyền | Mô tả |
|---|---|---|---|
| GET | `/organization/biometric/face` | `biometric.face.enroll` | Trang đăng ký khuôn mặt (3 bước) |
| POST | `/organization/biometric/face` | `biometric.face.enroll` | Gửi `samples[]` + `liveness_frames[]` → tạo template |
| DELETE | `/organization/biometric/face` | `biometric.face.enroll` | Thu hồi template của bản thân |
| GET | `/organization/attendance/face-check-in` | `member.portal.access` | Màn hình điểm danh khuôn mặt |
| POST | `/organization/attendance/face-check-in` | `member.portal.access` | Điểm danh bằng khuôn mặt (idempotent) |
| POST | `/organization/attendance/face-verify` | `member.portal.access` | Xác minh 1-1 (không ghi điểm danh) |

Payload đăng ký (JSON, ảnh base64):

```json
{
  "samples": ["data:image/jpeg;base64,...", "..."],
  "liveness_frames": ["data:image/jpeg;base64,..."]
}
```

Kết quả đăng ký:
```json
{
  "success": true,
  "message": "Đăng ký khuôn mặt thành công.",
  "code": "FACE_ENROLLED",
  "data": {
    "quality_score": 0.82,
    "model": "buffalo_l",
    "enrolled_at": "2026-11-05T10:15:00+07:00"
  }
}
```

> Ảnh base64 được giới hạn 8MB mỗi ảnh; hệ thống **không lưu ảnh gốc** vào CSDL,
> chỉ lưu hash SHA-256 trong `ai_inference_logs` và embedding mã hoá AES-256-GCM.

### 5.0.3. Endpoint Web đã triển khai (GĐ5 — GPS & realtime)

| Method | URI | Quyền | Mô tả |
|---|---|---|---|
| GET | `/organization/attendance/gps` | `member.portal.access` | Trang điểm danh bằng GPS |
| POST | `/organization/attendance/gps/verify` | `member.portal.access` | Kiểm tra vị trí (không ghi điểm danh) |
| POST | `/organization/attendance/gps/check-in` | `member.portal.access` | Điểm danh bằng GPS (idempotent) |
| GET | `/organization/attendance/geo-fences` | `attendance.gps.manage` | Danh sách vị trí điểm danh |
| POST | `/organization/attendance/geo-fences` | `attendance.gps.manage` | Tạo vị trí |
| PUT | `/organization/attendance/geo-fences/{geoFence}` | `attendance.gps.manage` | Cập nhật vị trí |
| DELETE | `/organization/attendance/geo-fences/{geoFence}` | `attendance.gps.manage` | Xoá vị trí (soft delete) |
| GET | `/organization/attendance/sessions/{session}/records/recent` | `attendance.records.view` | Polling fallback cho realtime |

Payload kiểm tra / điểm danh GPS:

```json
{
  "session_id": 12,
  "latitude": 10.823099,
  "longitude": 106.629665,
  "accuracy": 12.5,
  "timestamp": 1762320000000,
  "is_mocked": false,
  "is_emulator": false
}
```

Kết quả:

```json
{
  "success": true,
  "message": "Vị trí hợp lệ (cách trung tâm 3m).",
  "code": "OK",
  "data": {
    "session": "Buổi học GPS",
    "session_code": "A1B2C3",
    "status": "present",
    "distance_m": 3,
    "accuracy_m": 13,
    "checked_in_at": "2026-11-05T15:00:00+07:00"
  }
}
```

Mã lỗi GPS:

| Mã | Ý nghĩa |
|---|---|
| `INVALID_POSITION` | Toạ độ không hợp lệ |
| `MOCK_LOCATION` | Phát hiện GPS giả lập (mock / emulator / accuracy phi lý / dữ liệu cũ) |
| `ACCURACY_TOO_LOW` | Độ chính xác vị trí thấp hơn ngưỡng cho phép |
| `NO_GEOFENCE` | Tổ chức chưa cấu hình vị trí điểm danh |
| `OUT_OF_RANGE` | Nằm ngoài bán kính cho phép |
| `METHOD_NOT_ALLOWED` | Phiên không cho phép điểm danh bằng GPS |

### 5.0.4. Realtime (GĐ5)

Kênh private qua Laravel Reverb (Pusher protocol):

| Kênh | Nội dung |
|---|---|
| `private-organization.{organizationId}` | Mọi bản ghi điểm danh của tổ chức |
| `private-attendance.session.{sessionId}` | Bản ghi điểm danh của một phiên |

Sự kiện: `record.checked-in`

```json
{
  "record_id": 501,
  "session_id": 12,
  "organization_id": 3,
  "member_id": 88,
  "member_name": "Nguyễn Văn A",
  "member_code": "SV001",
  "status": "present",
  "method": "gps",
  "source": "self",
  "note": null,
  "checked_in_at": "2026-11-05T15:00:00+07:00",
  "session_title": "Buổi học GPS",
  "session_code": "A1B2C3"
}
```

Xác thực kênh: `POST /broadcasting/auth` (middleware `web` + `auth`).
Fallback polling: `GET /organization/attendance/sessions/{session}/records/recent?since=<unix_ms>`.

### 5.1. Payload điểm danh QR

> **Lưu ý (GĐ3)**: triển khai hiện tại dùng **một chuỗi token duy nhất** thay vì tách
> `token` / `signature` / `nonce` rời như bản thiết kế ban đầu. Chuỗi đã bao gồm
> chữ ký HMAC và nonce, nên client chỉ cần gửi đúng 1 giá trị — giảm bề mặt lỗi.

Định dạng token:

```text
SAP1.{nonce}.{payload}.{signature}
```

- `nonce` — 16 byte ngẫu nhiên (base64url, 22 ký tự)
- `payload` — base64url của JSON `{sid, org, code, iat, exp}`
- `signature` — HMAC-SHA256(`nonce.payload`, `APP_KEY`), 64 ký tự hex

Request:
```json
{
  "token": "SAP1.JGl8-EUPYcDCptr035oIMQ.eyJzaWQiOjcsIm9yZyI6MSwiY29kZSI6Ik5ZWDMyTiIsImlhdCI6... .9f2a...c41d"
}
```

Response thành công (`200`):
```json
{
  "success": true,
  "message": "Điểm danh thành công: Nguyễn Văn A — present.",
  "code": "OK",
  "data": {
    "session": "Buổi học 01",
    "session_code": "NYX27N",
    "status": "present",
    "checked_in_at": "2026-11-05T03:40:18+00:00"
  }
}
```

Response lỗi (`422`):
```json
{
  "success": false,
  "message": "Mã QR đã được sử dụng.",
  "code": "QR_REPLAY"
}
```

Mã lỗi nghiệp vụ (chi tiết tại [attendance-core.md](attendance-core.md)):

| `code` | HTTP | Ý nghĩa |
|---|---|---|
| `QR_INVALID` | 422 | Sai chữ ký / hết hạn / không tồn tại / sai phiên |
| `QR_REPLAY` | 422 | Mã QR đã được sử dụng |
| `METHOD_NOT_ALLOWED` | 422 | Phương thức không được phép trong phiên |
| `SESSION_NOT_OPEN` | 422 | Phiên chưa mở hoặc đã đóng |
| `REASON_REQUIRED` | 422 | Thiếu lý do khi điểm danh thủ công |
| `INVALID_STATUS` | 422 | Trạng thái điểm danh không hợp lệ |
| `TENANT_MISMATCH` | 422 | Thành viên không thuộc tổ chức của phiên |

> Các mã `QR_EXPIRED`, `QR_INVALID_SIGNATURE`, `QR_REPLAYED`, `OUT_OF_RANGE`,
> `GPS_MOCKED`, `ALREADY_CHECKED_IN`, `SESSION_CLOSED` trong bản thiết kế ban đầu
> sẽ được chuẩn hoá lại ở GĐ4–GĐ5 khi có phương thức khuôn mặt & GPS.

### 5.2. Payload điểm danh khuôn mặt

`POST /attendance/face-verify` — `multipart/form-data`:
- `session_token`: token QR hoặc mã phiên ngắn (xác thực thiết bị/biên bản)
- `image`: file ảnh JPEG/PNG ≤ 5MB
- `liveness_frames`: JSON array các frame liveness (tùy chọn)

Kết quả:
```json
{
  "success": true,
  "data": {
    "status": "present",
    "matched": true,
    "similarity": 0.8732,
    "liveness_passed": true,
    "method": "face",
    "message": "Xác thực khuôn mặt thành công."
  }
}
```

## 6. API nhóm Biometric — `/api/v1/biometric`

> **Trạng thái (GĐ4)**: nhóm API REST này mới là **thiết kế dự kiến**. Phiên bản
> hiện tại triển khai luồng khuôn mặt qua **web endpoints** ở mục 5.0.2
> (không phải `/api/v1`), vì luồng đăng ký cần upload nhiều ảnh base64 + chuỗi
> liveness trong một request và cần CSRF/session cho form web.
>
| Method | Endpoint | Quyền | Mô tả |
|---|---|---|---|
| POST | `/biometric/face/enroll/start` | `biometric.face.enroll` | Mở phiên đăng ký, trả `enroll_token` |
| POST | `/biometric/face/enroll` | `biometric.face.enroll` | Gửi ảnh + liveness → tạo template |
| GET | `/biometric/face/status` | `biometric.face.enroll` | Trạng thái đăng ký của thành viên |
| DELETE | `/biometric/face/{id}` | `biometric.face.manage` | Xóa template (soft) |
| GET | `/biometric/face/templates` | `biometric.face.manage` | Danh sách template của thành viên |
| GET | `/biometric/logs` | `biometric.face.view-logs` | Nhật ký truy cập sinh trắc học |
| POST | `/biometric/face/verify` | nội bộ | Nội bộ: kiểm tra template tồn tại |

> Luồng đăng ký khuôn mặt chạy qua endpoint công khai `member` nhưng xác thực bằng `enroll_token` ngắn hạn để tránh lộ API nhạy cảm.

## 7. API nhóm Member — `/api/v1/member`

| Method | Endpoint | Quyền |
|---|---|---|
| GET | `/member/profile` | `member.portal.access` |
| PATCH | `/member/profile` | `member.portal.access` |
| GET | `/member/attendance/history` | `member.history.view` |
| GET | `/member/attendance/summary` | `member.history.view` |
| GET | `/member/sessions/available` | `member.portal.access` |
| POST | `/member/adjustments` | `adjustment.request.create` |
| GET | `/member/adjustments` | `adjustment.request.create` |
| GET | `/member/adjustments/{id}` | `adjustment.request.create` |
| GET | `/member/notifications` | `member.notification.view` |
| POST | `/member/notifications/{id}/read` | `member.notification.view` |
| POST | `/member/notifications/read-all` | `member.notification.view` |

### 7.1. Endpoint Web đã triển khai (GĐ6 — cổng thành viên)

> **Trạng thái GĐ6 (2026-11-05)**: nhóm API REST `/api/v1/member` ở trên là **hợp đồng
> v1** dành cho mobile app. Phiên bản hiện tại triển khai luồng cổng thành viên qua
> **web endpoints** (Blade + form) vì cần upload bằng chứng nhiều tệp và CSRF/session.

| Method | URI | Quyền | Mô tả |
|---|---|---|---|
| GET | `/member` | `member.portal.access` | Trang "Điểm danh ngay" — phiên đang mở + thống kê cá nhân |
| GET | `/member/history` | `member.history.view` | Lịch sử điểm danh (`from`, `to`, `status`, `method`, `class_id`) |
| GET | `/member/adjustments` | `adjustment.request.create` | Danh sách yêu cầu + form gửi mới |
| POST | `/member/adjustments` | `adjustment.request.create` | Gửi yêu cầu (`record_id`, `requested_status`, `reason`, `attachments[]`) |
| GET | `/member/adjustments/{id}` | `adjustment.request.create` | Chi tiết yêu cầu của chính thành viên |
| POST | `/member/adjustments/{id}/cancel` | `adjustment.request.create` | Huỷ yêu cầu đang chờ |
| GET | `/member/notifications` | `member.notification.view` | Danh sách thông báo (`?status=unread\|read`) |
| POST | `/member/notifications/{id}/read` | `member.notification.view` | Đánh dấu đã đọc (JSON) |
| POST | `/member/notifications/read-all` | `member.notification.view` | Đánh dấu đã đọc toàn bộ |

### 7.2. Endpoint Web đã triển khai (GĐ6 — duyệt điều chỉnh)

| Method | URI | Quyền | Mô tả |
|---|---|---|---|
| GET | `/organization/adjustments` | `adjustment.request.review` | Hàng đợi duyệt (`?status=pending\|approved\|rejected\|cancelled`) |
| GET | `/organization/adjustments/{id}` | `adjustment.request.review` | Chi tiết yêu cầu + bằng chứng |
| POST | `/organization/adjustments/{id}/approve` | `adjustment.request.review` | Duyệt & cập nhật trạng thái record (`review_note` tuỳ chọn) |
| POST | `/organization/adjustments/{id}/reject` | `adjustment.request.review` | Từ chối (`review_note` bắt buộc) |

### 7.3. Hub "Tài khoản" (gộp Giáo viên · Học sinh · Tài khoản quản trị)

| Method | URI | Quyền | Mô tả |
|---|---|---|---|
| GET | `/organization/members` | `organization.members.view` | Trang "Tài khoản" — tab `?group=all\|teachers\|students\|accounts`; `?modal=create` mở popup thêm, `?edit={id}` mở popup sửa |
| POST | `/organization/members` | `organization.members.manage` / `organization.teachers.manage` / `organization.students.manage` | Tạo thành viên — `group` quyết định loại cố định (`teachers`→`lecturer`, `students`→`student`); `email` bắt buộc; `member_code` bỏ trống thì tự sinh theo loại |
| POST | `/organization/members/accounts` | `organization.members.manage` / `organization.accounts.reset-password` | Tạo **tài khoản quản trị** (User-only, không tạo hồ sơ thành viên) |
| PUT | `/organization/members/{member}/classes` | `organization.teachers.manage` / `organization.teachers.assign` | Phân công lớp phụ trách cho giáo viên |
| POST | `/organization/members/{user}/reset-link` | `organization.accounts.reset-password` | Gửi link đặt lại mật khẩu cho tài khoản quản trị |
| POST | `/organization/members/{user}/reset-password-direct` | `organization.accounts.reset-password` | Đặt lại mật khẩu trực tiếp cho tài khoản quản trị |

### 7.4. PWA (GĐ6)

| Method | URI | Quyền | Mô tả |
|---|---|---|---|
| GET | `/manifest.webmanifest` | công khai | Manifest PWA (`application/manifest+json`) |
| GET | `/offline` | công khai | Trang fallback khi mất mạng |
| GET | `/sw.js` | công khai | Service worker (file tĩnh trong `public/`) |

Chi tiết luồng & mã lỗi: [`member-portal.md`](member-portal.md).

## 8. API nhóm Báo cáo — `/api/v1/reports`

| Method | Endpoint | Quyền | Mô tả |
|---|---|---|---|
| GET | `/reports/overview` | `reports.view.department` | Tổng quan: tỷ lệ chuyên cần, muộn, vắng |
| GET | `/reports/attendance-rate` | `reports.view.department` | Theo ngày/tuần/tháng, `group_by=day|week|month` |
| GET | `/reports/by-class` | `reports.view.department` | Theo lớp |
| GET | `/reports/by-department` | `reports.view.department` | Theo khoa/phòng ban |
| GET | `/reports/by-course` | `reports.view.department` | Theo khóa học của giảng viên |
| GET | `/reports/by-teacher` | `reports.view.department` | Theo giảng viên (gộp nhiều khóa học) |
| GET | `/reports/absences` | `reports.view.department` | Danh sách vắng mặt |
| GET | `/reports/late` | `reports.view.department` | Danh sách đi muộn |
| GET | `/reports/biometric` | `reports.view.department` | Tỷ lệ khớp mặt, liveness fail |
| POST | `/reports/snapshot` | `reports.snapshot.manage` | Lưu snapshot |
| POST | `/reports/export` | `reports.export` | Tạo job xuất Excel → trả `job_id` |
| GET | `/reports/export/{jobId}` | `reports.export` | Trạng thái + link tải |

Tham số chung: `class_id`, `department_id`, `teaching_course_id`, `teacher_id`, `from`, `to`, `status`, `group_by`.

### 8.1. Endpoint Web đã triển khai (GĐ7 — báo cáo & xuất Excel)

> **Trạng thái GĐ7 (2026-11-05)**: nhóm API REST `/api/v1/reports` ở trên là **hợp đồng
> v1** dành cho mobile app. Phiên bản hiện tại triển khai qua **web endpoints** (Blade + form)
> vì xuất Excel cần job nền, thông báo và tải file có kiểm tra quyền sở hữu.

| Method | URI | Quyền | Mô tả |
|---|---|---|---|
| GET | `/organization/reports` | `reports.view.all\|.department\|.own` | Dashboard báo cáo + biểu đồ Chart.js |
| GET | `/organization/reports/data` | `reports.view.all\|.department\|.own` | Dữ liệu JSON cho biểu đồ (đổi bộ lọc không tải lại trang) |
| GET | `/organization/reports/exports` | `reports.export` | Danh sách lần xuất của người dùng |
| POST | `/organization/reports/exports` | `reports.export` | Tạo `export_jobs` + dispatch `GenerateAttendanceExportJob` |
| GET | `/organization/reports/exports/{id}/download` | `reports.export` | Tải file `.xlsx` (404 nếu sai tổ chức, 403 nếu của người khác) |
| DELETE | `/organization/reports/exports/{id}` | `reports.export` | Xoá lần xuất + file trên disk |
| GET | `/organization/reports/snapshots` | `reports.snapshot.manage` | Danh sách ảnh chụp báo cáo |
| POST | `/organization/reports/snapshots` | `reports.snapshot.manage` | Tạo ảnh chụp từ bộ lọc hiện tại |
| GET | `/organization/reports/snapshots/{id}` | `reports.snapshot.manage` | Chi tiết + so sánh với kỳ trước |
| GET | `/organization/reports/snapshots/{id}/download` | `reports.snapshot.manage` | Tải snapshot dạng JSON (tích hợp BI) |
| DELETE | `/organization/reports/snapshots/{id}` | `reports.snapshot.manage` | Xoá ảnh chụp (soft delete) |

Tham số lọc chung: `from`, `to`, `department_id`, `class_id`, `teaching_course_id`, `teacher_id`,
`member_id`, `status` (`present`/`late`/`absent`/`excused`/`pending`), `method` (`qr`/`face`/`gps`/`manual`).

Chi tiết kỹ thuật: [`reporting-and-export.md`](reporting-and-export.md).

### 8.2. Endpoint Web đã triển khai (GĐ8 — thanh toán, bảo mật, broadcast)

> **Trạng thái GĐ8 (2026-11-05)**: thuê bao, hóa đơn, hạn mức, bảo mật tổ chức,
> branding và broadcast được triển khai qua **web endpoints** (Blade + form).
> Các endpoint `/api/v1/platform/*` mô tả ở mục 3 là hợp đồng v1 dành cho mobile app.

#### Nền tảng — thuê bao & hóa đơn

| Method | URI | Mô tả |
|---|---|---|
| GET | `/platform/subscriptions` | Danh sách thuê bao + mức sử dụng + số ngày còn lại |
| POST | `/platform/subscriptions` | Tạo thuê bao mới cho tổ chức |
| POST | `/platform/subscriptions/{id}/renew` | Gia hạn thêm N ngày (kéo dài từ ngày hết hạn) |
| POST | `/platform/subscriptions/{id}/renew-by-plan` | Gia hạn 1 click theo `plans.duration_days` |
| POST | `/platform/subscriptions/{id}/suspend` | Tạm dừng thuê bao |
| POST | `/platform/subscriptions/{id}/reactivate` | Kích hoạt lại + mở khoá tổ chức |
| GET | `/platform/invoices` | Danh sách hóa đơn |
| POST | `/platform/invoices` | Tạo hóa đơn cho thuê bao |
| POST | `/platform/invoices/{id}/pay` | Ghi nhận thanh toán (gia hạn tự động nếu `auto_renew`) |
| POST | `/platform/invoices/{id}/evidence` | Upload biên nhận (disk private) |
| GET | `/platform/invoices/{id}/evidence/{evidenceId}` | Tải biên nhận (kiểm tra quyền sở hữu) |

#### Nền tảng — broadcast

| Method | URI | Mô tả |
|---|---|---|
| GET | `/platform/notifications` | Danh sách chiến dịch + số lượng đã gửi |
| POST | `/platform/notifications` | Broadcast tới tổ chức / theo gói / theo vai trò / theo người dùng |

#### Tổ chức — gói dịch vụ & hạn mức

| Method | URI | Quyền | Mô tả |
|---|---|---|---|
| GET | `/organization/subscription` | `organization.profile.view` | Gói hiện tại + thanh tiến độ mức sử dụng |

#### Tổ chức — bảo mật & branding

| Method | URI | Quyền | Mô tả |
|---|---|---|---|
| GET | `/organization/security` | `organization.security.view` | Cấu hình MFA / IP whitelist / số phiên / ngưỡng khoá |
| PUT | `/organization/security` | `organization.security.update` | Lưu cấu hình bảo mật |
| GET | `/mfa/setup` | — | Trang thiết lập MFA (quét QR TOTP) |
| POST | `/mfa/setup` | — | Kích hoạt MFA (lưu secret + tạo recovery codes) |
| GET | `/mfa/verify` | — | Trang nhập mã TOTP |
| POST | `/mfa/verify` | — | Xác minh mã TOTP (±1 bước 30 giây) |
| POST | `/mfa/disable` | — | Tắt MFA (yêu cầu mật khẩu hiện tại) |
| GET | `/organization/branding` | `organization.branding.view` | Logo & màu thương hiệu |
| PUT | `/organization/branding` | `organization.branding.update` | Lưu màu + mẫu thông báo |
| POST | `/organization/branding/logo` | `organization.branding.update` | Upload logo (disk private) |
| DELETE | `/organization/branding/logo` | `organization.branding.update` | Xoá logo |
| GET | `/organization/branding/logo` | `organization.branding.view` | Phục vụ file logo (route có xác thực) |

#### Mã lỗi riêng của GĐ8

| HTTP | `code` | Ý nghĩa |
|---|---|---|
| 409 | `QUOTA_EXCEEDED` | Vượt hạn mức của gói dịch vụ |
| 403 | `SUBSCRIPTION_INACTIVE` | Thuê bao không còn hiệu lực (hết hạn / bị khoá) |
| 403 | `TENANT_MISMATCH` | Truy cập chéo tổ chức |
| 403 | `MFA_REQUIRED` | Cần xác thực 2 lớp trước khi truy cập |
| 423 | `ACCOUNT_LOCKED` | Tài khoản bị khoá tạm thời sau N lần đăng nhập sai |
| 403 | `IP_NOT_ALLOWED` | IP không nằm trong whitelist của tổ chức |
| 500 | `INTERNAL_ERROR` | Lỗi hệ thống — kèm mã tra cứu UUID, không lộ stack trace |

Chi tiết kỹ thuật: [`billing-and-security.md`](billing-and-security.md).

## 9. API nội bộ AI (FastAPI) — `ai-service`

Không public; chỉ Laravel gọi qua mạng nội bộ với header `X-Service-Token`.

| Method | Endpoint | Mô tả |
|---|---|---|
| GET | `/health` | Healthcheck, trạng thái model |
| POST | `/api/v1/enroll` | Nhận ảnh → trả embedding + quality + liveness |
| POST | `/api/v1/recognize` | Nhận ảnh + danh sách template → trả kết quả khớp |
| POST | `/api/v1/liveness` | Kiểm tra liveness độc lập |
| POST | `/api/v1/verify` | So khớp 1-1 (thành viên đã biết) |

Request/Response mô tả chi tiết ở `ai-service.md`.

## 10. Realtime (WebSocket)

- Endpoint: `wss://{host}/app/{token}` (Reverb), kênh private theo `organization_id`.
- Subscribe: `attendance.session.{sessionId}` — cần `attendance.sessions.view` và thuộc lớp được phân công.
- Event: `attendance.record.updated` payload:
```json
{ "session_id": 42, "member_id": 88, "member_name": "Nguyễn Văn A", "status": "present", "method": "face", "checked_in_at": "2026-11-02T08:05:12Z" }
```
- Event khác: `attendance.session.stats`, `notification.new`.

## 11. Rate limit

| Nhóm endpoint | Giới hạn |
|---|---|
| `/auth/*` | 5 req/phút/IP, 20 req/giờ/tài khoản |
| `/attendance/scan` | 30 req/phút/thành viên, 10 req/phút/thiết bị |
| `/attendance/face-verify` | 10 req/phút/thành viên |
| `/biometric/*` | 20 req/giờ/thành viên |
| `/reports/*` | 60 req/phút |
| `/platform/*` | 120 req/phút |

## 12. Idempotency & xử lý lỗi

- `POST` nhạy cảm nhận header `Idempotency-Key`; Laravel cache kết quả 24h.
- Lỗi validation trả 422 kèm field lỗi (tiếng Việt).
- Lỗi nghiệp vụ trả 409 kèm `code` để frontend hiển thị thông báo thích hợp.
- Mọi lỗi trả kèm `trace_id` để tra cứu log.
