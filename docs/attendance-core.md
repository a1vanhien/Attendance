# Giai đoạn 3 — Điểm danh lõi (QR động + thủ công)

Tài liệu kỹ thuật chi tiết cho phân hệ điểm danh lõi, triển khai xong ngày **2026-11-05**.

---

## 1. Phạm vi

| Hạng mục | Nội dung | Trạng thái |
|---|---|---|
| 3.1 | Migration `attendance_methods`, `attendance_sessions`, `attendance_records`, `attendance_record_logs`, `qr_tokens`, `location_checks` | ✅ |
| 3.2 | `AttendanceSessionService` — tạo / mở / đóng / huỷ phiên, sinh mã phiên ngắn | ✅ |
| 3.3 | `QrTokenService` — HMAC-SHA256, nonce, TTL, cache chống phát lại | ✅ |
| 3.4 | `AttendanceCheckInService` — quy trình điểm danh idempotent, ghi log | ✅ |
| 3.5 | UI giảng viên — dashboard phiên, màn hình QR động (tự làm mới 30s) | ✅ |
| 3.6 | Web component `<qr-scanner>` — BarcodeDetector + fallback jsQR | ✅ |
| 3.7 | Điểm danh thủ công — bắt buộc lý do, ghi `attendance_record_logs` | ✅ |
| 3.8 | Đóng phiên → tự đánh `absent` cho thành viên chưa điểm danh | ✅ |
| 3.9 | Cấu hình phương thức theo tổ chức và theo phiên | ✅ |

**Điều kiện thoát đã đạt**: tạo phiên → quét QR → có mặt; chặn được QR hết hạn và QR phát lại (có test).

---

## 2. Kiến trúc phân hệ

```text
┌────────────────────────── Giảng viên (Web) ──────────────────────────┐
│  /organization/attendance/sessions        (danh sách + thống kê)      │
│  /organization/attendance/live/{session}  (màn hình QR động)          │
│         │  GET .../qr  (30s/lần)                                       │
│         ▼                                                            │
│  ┌─────────────┐   HMAC-SHA256   ┌──────────────┐  add (atomic)      │
│  │ QrTokenSvc  │ ──────────────► │  Redis/cache │ ◄────────────────┐  │
│  └─────────────┘                 └──────────────┘                  │  │
│         │ nonce (16 byte)                                        │  │
│         ▼                                                        │  │
│  ┌─────────────┐                                                 │  │
│  │  qr_tokens  │ (organization_id, session_id, used_at) ◄─────────┘  │
│  └─────────────┘                                                    │
└──────────────────────────────────────────────────────────────────────┘

┌────────────────────────── Thành viên (Mobile) ──────────────────────┐
│  /organization/attendance/check-in                                   │
│    <qr-scanner>  →  BarcodeDetector / jsQR → token                   │
│         │  POST {token}                                             │
│         ▼                                                            │
│  ┌──────────────────┐   verify()   ┌───────────────┐              │
│  │ AttendanceCheckIn│ ───────────► │ QrTokenService│              │
│  │     Service      │              └───────────────┘              │
│  └────────┬─────────┘                                              │
│           ▼                                                         │
│  attendance_records  +  attendance_record_logs                      │
└──────────────────────────────────────────────────────────────────────┘
```

### 2.1. Thành phần

| Lớp | Đường dẫn | Trách nhiệm |
|---|---|---|
| Model | `app/Models/AttendanceSession.php` | Phiên điểm danh, mã phiên, ngưỡng muộn, phương thức cho phép |
| Model | `app/Models/AttendanceRecord.php` | Kết quả điểm danh của 1 thành viên trong 1 phiên |
| Model | `app/Models/AttendanceRecordLog.php` | Lịch sử thay đổi trạng thái (append-only) |
| Model | `app/Models/QrToken.php` | Token QR đã phát hành, nonce, thời điểm dùng |
| Model | `app/Models/AttendanceMethod.php` | Cấu hình phương thức điểm danh theo tổ chức |
| Service | `app/Services/Attendance/AttendanceSessionService.php` | Vòng đời phiên, đồng bộ người tham gia, thống kê |
| Service | `app/Services/Attendance/QrTokenService.php` | Phát hành / xác thực / tiêu thụ token QR |
| Service | `app/Services/Attendance/AttendanceCheckInService.php` | Quy trình điểm danh (QR / thủ công / ghi đè) |
| Controller | `app/Http/Controllers/Web/Organization/AttendanceSessionController.php` | CRUD + open/close/cancel phiên |
| Controller | `app/Http/Controllers/Web/Organization/AttendanceLiveController.php` | Màn hình QR động + endpoint phát hành token |
| Controller | `app/Http/Controllers/Web/Organization/AttendanceRecordController.php` | Kết quả, điểm danh thủ công, ghi đè |
| Controller | `app/Http/Controllers/Web/Organization/AttendanceMethodController.php` | Cấu hình phương thức theo tổ chức |
| Controller | `app/Http/Controllers/Web/Organization/MemberCheckInController.php` | Cổng quét QR của thành viên |
| Frontend | `resources/js/qr-live.js` | Vẽ mã QR, đồng hồ đếm ngược, tự làm mới 30s |
| Frontend | `resources/js/qr-scanner.js` | Web component `<qr-scanner>` quét mã bằng camera |

---

## 3. Cơ chế bảo mật mã QR

Mã QR là **bằng chứng điểm danh**, nên phải chống được 3 kiểu tấn công: chụp màn hình, sửa payload, phát lại mã cũ.

### 3.1. Định dạng token

```text
SAP1.{nonce}.{payload}.{signature}
```

| Phần | Giá trị | Mô tả |
|---|---|---|
| `SAP1` | hằng số | Phiên bản định dạng |
| `nonce` | 16 byte → 22 ký tự base64url | Ngẫu nhiên, mỗi token một mã duy nhất |
| `payload` | base64url của JSON | `{sid, org, code, iat, exp}` |
| `signature` | 64 ký tự hex | `HMAC-SHA256(nonce + "." + payload, APP_KEY)` |

> Toàn bộ token dùng **base64url** (không `+`, `/`, `=`) nên an toàn khi nhúng vào QR và khi copy/paste thủ công.

### 3.2. Ba lớp bảo vệ

| Lớp | Cơ chế | Chống được | Kiểm tra ở |
|---|---|---|---|
| 1. Chữ ký | HMAC-SHA256 bằng `APP_KEY` | Sửa payload, đổi phiên | `QrTokenService::verify()` — `hash_equals` |
| 2. Hạn dùng | TTL 15–60 giây (mặc định 30) | Chụp màn hình dùng lại | `payload.exp` + `qr_tokens.expires_at` |
| 3. Nonce 1-lần | `Cache::add()` nguyên tử + cột `used_at` | Phát lại mã | `QrTokenService::consume()` |

### 3.3. Vì sao dùng `Cache::add()`?

`add()` là thao tác **nguyên tử** trên Redis (`SET NX`). Hai request cùng lúc quét một mã: chỉ một request thắng, request còn lại nhận `QR_REPLAY`. Nếu dùng `get()` + `put()` sẽ có race condition.

Cache được chọn theo thứ tự:

1. `attendance.qr.nonce_store` (mặc định `redis`)
2. Nếu Redis không sẵn sàng → fallback store mặc định (database/file)
3. Nếu cả hai lỗi → cột `used_at` trong DB vẫn bảo đảm chống phát lại

### 3.4. Vòng đời một token

```text
issue()                      verify()                    consume()
   │                            │                            │
   ├─ tạo nonce 16 byte         ├─ tách 4 phần              ├─ Cache::add(used:nonce)
   ├─ ký HMAC                   ├─ hash_equals(sig)          ├─ nếu trả false → REPLAY
   ├─ lưu qr_tokens             ├─ kiểm tra payload.exp     └─ ghi used_at = now()
   └─ cache issued:<nonce>      ├─ tìm qr_tokens theo nonce
        (TTL = hạn token)       ├─ kiểm tra used_at/expired
                                 ├─ kiểm tra session khớp
                                 └─ kiểm tra cache used:nonce
```

---

## 4. Vòng đời phiên điểm danh

### 4.1. Trạng thái

```text
scheduled ──open──► open ──close──► closed
    │                   │
    └────cancel─────────┴──cancel──► cancelled
```

| Trạng thái | Ý nghĩa | Điểm danh QR | Điểm danh thủ công |
|---|---|---|---|
| `scheduled` | Đã lên lịch, chưa bắt đầu | ✗ | ✗ (bị từ chối do phiên chưa mở) |
| `open` | Đang mở | ✓ | ✓ |
| `closed` | Đã đóng, đã chấm điểm danh | ✗ | ✓ (ghi đè kèm lý do) |
| `cancelled` | Đã huỷ | ✗ | ✗ |

### 4.2. Quy tắc chuyển trạng thái

| Hành động | Điều kiện | Kết quả |
|---|---|---|
| `open()` | `status != closed` và `!= cancelled` | `status = open`, tạo record `pending` cho thành viên dự kiến |
| `close()` | `status != cancelled` | `status = closed`, `closed_at = now()`, đánh `absent` cho record `pending` |
| `cancel()` | `status != closed` | `status = cancelled`, **không** đánh vắng mặt |

### 4.3. Mã phiên

Sinh bằng alphabet loại trừ ký tự dễ nhầm (`I`, `O`, `0`, `1`):

```text
ABCDEFGHJKLMNPQRSTUVWXYZ23456789  →  6 ký tự
```

Ràng buộc `UNIQUE(organization_id, session_code)` đảm bảo mã duy nhất trong tổ chức. Mã này dùng khi thành viên không thể quét QR (nhập tay).

---

## 5. Điểm danh thủ công (hạng mục 3.7)

### 5.1. Bắt buộc lý do

`config('attendance.manual.require_reason') = true`. Lý do:
- Bắt buộc ở **cả 3 tầng**: validation HTTP, service (`REASON_REQUIRED`), và view.
- Độ dài tối đa 500 ký tự (`attendance.manual.max_reason_length`).
- Lý do được lưu vào `attendance_records.note` **và** `attendance_record_logs.reason`.

### 5.2. Ghi log

Mọi thay đổi trạng thái đều ghi vào `attendance_record_logs`:

| Trường | Ý nghĩa |
|---|---|
| `from_status` / `to_status` | Trạng thái trước → sau |
| `changed_by_type` | `user` (giảng viên) / `member` (tự quét) / `system` (đóng phiên) |
| `changed_by` | ID người dùng (nếu có) |
| `reason` | Lý do (bắt buộc với thủ công & ghi đè) |
| `metadata_json` | `method`, `session_id` |

> **Chống log trùng**: nếu trạng thái không đổi (thao tác idempotent), **không** ghi log. Cờ `$statusChanged` trong `AttendanceCheckInService` quyết định điều này.

### 5.3. Idempotent

`writeRecord()` dùng `firstOrCreate` theo cặp `(session_id, member_id)` — có ràng buộc `UNIQUE` ở DB. Nếu trạng thái và phương thức không đổi, bản ghi **không** bị ghi đè → điểm danh lại cùng phiên không tạo dữ liệu rác.

---

## 6. Cô lập tenant (lớp bảo mật thứ 4)

Ngoài global scope + middleware, service còn kiểm tra tường minh:

```php
if ((int) $member->organization_id !== (int) $session->organization_id) {
    return $this->fail('Thành viên không thuộc tổ chức của phiên điểm danh.', 'TENANT_MISMATCH');
}
```

Áp dụng cho cả 3 đường vào: `checkInWithQr()`, `markPresent()`, `markManually()`.

Ngoài ra controller luôn kiểm tra `organization_id` của bản ghi trước khi thao tác → trả **404** (không phải 403) để không rò rỉ sự tồn tại của dữ liệu tổ chức khác.

---

## 7. Giao diện

### 7.1. Màn hình QR động (`/organization/attendance/live/{session}`)

- Canvas vẽ mã QR bằng thư viện `qrcode` (npm).
- Đồng hồ đếm ngược thời gian hạn, đổi màu khi ≤ 10s và khi hết hạn.
- Tự gọi `GET .../qr` khi còn ≤ 2 giây → mã mới được phát hành liên tục.
- Panel bên phải: thống kê tức thì + form điểm danh thủ công.

### 7.2. Cổng quét của thành viên (`/organization/attendance/check-in`)

- Web component `<qr-scanner>`:
  - Ưu tiên `BarcodeDetector` native (nhanh, ít CPU).
  - Fallback `jsQR` đọc từ canvas.
  - Sự kiện `sap:scan` với `{ value }`; chống đọc trùng trong 2,5 giây.
- Nhập tay mã QR khi camera lỗi.
- Hiển thị các phiên đang mở mà thành viên có thể tham gia.

### 7.3. Cấu hình phương thức (`/organization/attendance-methods`)

| Phương thức | Mô tả | Giai đoạn |
|---|---|---|
| `qr` | Mã QR làm mới mỗi 30s, mỗi mã dùng 1 lần | GĐ3 ✅ |
| `face` | Nhận diện khuôn mặt + liveness | GĐ4 |
| `gps` | Vị trí trong bán kính cho phép | GĐ5 |
| `manual` | Giảng viên đánh dấu, bắt buộc lý do | GĐ3 ✅ |

Cấu hình tổ chức chỉ là **mặc định** khi tạo phiên mới. Mỗi phiên có `allowed_methods` riêng nên có thể bật QR cho một phiên, thủ công cho phiên khác.

---

## 8. Kiểm thử

`backend/tests/Feature/AttendanceCoreTest.php` — **25 test**, tất cả xanh.

| Nhóm | Test |
|---|---|
| Vòng đời phiên | Mã phiên đúng quy tắc, mã duy nhất, mở/đóng, không mở lại phiên đã đóng, huỷ không đánh vắng mặt |
| Token QR | Có chữ ký + hạn, payload bị tam không xác thực được, token hết hạn bị từ chối, token chỉ dùng 1 lần, `consume()` nguyên tử |
| Điểm danh | Quét QR tạo bản ghi có mặt, quét lại bị `QR_REPLAY`, idempotent không tạo bản ghi trùng, quá ngưỡng thì `late`, thủ công bắt buộc lý do, thủ công ghi log, đóng phiên đánh `absent`, phương thức không được phép bị chặn, phiên đóng không điểm danh được |
| Cô lập tenant | Không điểm danh được vào phiên tổ chức khác, trang phiên tổ chức khác 404, trang quét/thủ công 404, giảng viên không xoá được phiên |
| Giao diện | Giảng viên tạo phiên qua UI, lưu cấu hình phương thức |

**Tổng toàn dự án: 58 test / 140 assertion xanh** — Pint (`laravel/pint`) sạch.

---

## 9. Cấu hình liên quan

File `backend/config/attendance.php`:

| Khoá | Mặc định | Ý nghĩa |
|---|---|---|
| `methods` | `['qr','face','gps','manual']` | Danh sách phương thức hệ thống hỗ trợ |
| `qr.ttl_seconds` | 30 | Hạn mặc định của mã QR |
| `qr.min_ttl_seconds` / `max_ttl_seconds` | 15 / 60 | Khoảng giới hạn TTL theo phiên |
| `qr.nonce_bytes` | 16 | Độ dài nonce |
| `qr.redis_prefix` | `attendance:qr:nonce:` | Tiền tố khoá cache chống phát lại |
| `qr.nonce_store` | `redis` | Store cache dùng cho nonce |
| `manual.require_reason` | `true` | Bắt buộc lý do khi điểm danh thủ công |
| `manual.max_reason_length` | 500 | Độ dài tối đa lý do |
| `geofence.default_radius_m` | 150 | Bán kính GPS mặc định (GĐ5) |
| `session.default_late_after_minutes` | 10 | Số phút sau đó tính là muộn |
| `per_page` | 20 | Số bản ghi mỗi trang |

Biến môi trường: `ATTENDANCE_QR_TTL`, `ATTENDANCE_GPS_RADIUS`, `ATTENDANCE_GPS_MAX_ACCURACY`, `ATTENDANCE_GPS_MAX_AGE`, `ATTENDANCE_PER_PAGE`.

---

## 10. Route

| Method | URI | Tên | Quyền |
|---|---|---|---|
| GET | `/organization/attendance-methods` | `organization.methods.edit` | `organization.settings.manage` |
| PUT | `/organization/attendance-methods` | `organization.methods.update` | `organization.settings.manage` |
| GET | `/organization/attendance/sessions` | `organization.attendance.sessions.index` | `attendance.sessions.view` |
| GET | `/organization/attendance/sessions/create` | `organization.attendance.sessions.create` | `attendance.sessions.create` |
| POST | `/organization/attendance/sessions` | `organization.attendance.sessions.store` | `attendance.sessions.create` |
| GET | `/organization/attendance/sessions/{session}` | `organization.attendance.sessions.show` | `attendance.sessions.view` |
| GET | `/organization/attendance/sessions/{session}/edit` | `organization.attendance.sessions.edit` | `attendance.sessions.update` |
| PUT | `/organization/attendance/sessions/{session}` | `organization.attendance.sessions.update` | `attendance.sessions.update` |
| DELETE | `/organization/attendance/sessions/{session}` | `organization.attendance.sessions.destroy` | `attendance.sessions.cancel` |
| POST | `/organization/attendance/sessions/{session}/open` | `organization.attendance.sessions.open` | `attendance.sessions.update` |
| POST | `/organization/attendance/sessions/{session}/close` | `organization.attendance.sessions.close` | `attendance.sessions.close` |
| POST | `/organization/attendance/sessions/{session}/cancel` | `organization.attendance.sessions.cancel` | `attendance.sessions.cancel` |
| GET | `/organization/attendance/live/{session}` | `organization.attendance.live.index` | `attendance.sessions.view` |
| GET | `/organization/attendance/live/{session}/qr` | `organization.attendance.live.qr` | `attendance.qr.issue` |
| GET | `/organization/attendance/sessions/{session}/records` | `organization.attendance.records.index` | `attendance.records.view` |
| POST | `/organization/attendance/sessions/{session}/records/manual` | `organization.attendance.records.manual` | `attendance.manual.mark` |
| PUT | `/organization/attendance/sessions/{session}/records/{record}` | `organization.attendance.records.override` | `attendance.records.override` |
| POST | `/organization/attendance/sessions/{session}/check-in` | `organization.attendance.checkin.code` | `attendance.manual.mark` |
| GET | `/organization/attendance/check-in` | `organization.attendance.member.checkin.index` | `member.portal.access` |
| POST | `/organization/attendance/check-in` | `organization.attendance.member.checkin.store` | `member.portal.access` |

---

## 11. Mã lỗi

| Mã | HTTP | Ý nghĩa |
|---|---|---|
| `OK` | 200 | Thành công |
| `QR_INVALID` | 422 | Mã QR sai chữ ký / hết hạn / không tồn tại / sai phiên |
| `QR_REPLAY` | 422 | Mã QR đã được sử dụng |
| `METHOD_NOT_ALLOWED` | 422 | Phương thức không nằm trong `allowed_methods` của phiên |
| `SESSION_NOT_OPEN` | 422 | Phiên chưa mở hoặc đã đóng |
| `REASON_REQUIRED` | 422 | Thiếu lý do khi điểm danh thủ công / ghi đè |
| `INVALID_STATUS` | 422 | Trạng thái điểm danh không hợp lệ |
| `TENANT_MISMATCH` | 422 | Thành viên không thuộc tổ chức của phiên |

---

## 12. Việc còn lại cho GĐ4–GĐ5

| Giai đoạn | Phần mở rộng từ GĐ3 |
|---|---|
| GĐ4 | `markPresent()` đã có sẵn tham số `face_similarity`, `liveness_passed` → nối vào `FaceVerificationService`; cột `location_checks` đã có sẵn cho GĐ5 |
| GĐ5 | `require_gps` + `gps_radius_m` đã có trên phiên → thêm `GeoFenceService` và ghi `location_checks` |
| GĐ5 | Sự kiện `RecordCheckedIn` → broadcast realtime qua Laravel Reverb |
| GĐ6 | Cổng thành viên hiện đã có trang quét QR; GĐ6 bổ sung lịch sử, điều chỉnh, PWA |

---

## 13. Đã biết & hạn chế

| Vấn đề | Ảnh hưởng | Hướng xử lý |
|---|---|---|
| Redis chưa bật ở môi trường dev | Chống phát lại dựa vào `used_at` trong DB thay vì cache | Đã xử lý — fallback tự động, không lỗi |
| QR TTL tối đa 60s | Giảng viên chuyển màn hình xa vẫn phải giảng viên nhìn thấy mã | Đủ dùng cho lớp học; mã phiên 6 ký tự là phương án dự phòng |
| Chưa có realtime cập nhật danh sách điểm danh | Giảng viên phải tải lại trang để xem thành viên vừa quét | Sẽ xử lý ở GĐ5 (Reverb + fallback polling) |
| `qr_tokens` tích luỹ | Bảng phình to theo thời gian | `QrTokenService::purgeExpired()` đã có — cần đăng ký job định kỳ ở GĐ8 |
