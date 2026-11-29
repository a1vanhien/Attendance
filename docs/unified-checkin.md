# GĐ5 — Luồng điểm danh hợp nhất theo phiên

Tài liệu kỹ thuật cho luồng điểm danh hợp nhất, triển khai ngày **2026-11-07**.

---

## 1. Vấn đề

Trước GĐ5, mỗi phương thức điểm danh nằm ở **một trang riêng**:

| Trang | Phương thức |
|---|---|
| `/organization/attendance/check-in` | QR |
| `/organization/attendance/gps` | GPS |
| `/organization/attendance/face-check-in` | Khuôn mặt |

Hệ quả: thành viên phải tự biết phiên đang học dùng phương thức nào, và nếu phiên yêu cầu **nhiều phương thức cùng lúc** (GPS + khuôn mặt + QR) thì không có cách nào thực hiện đầy đủ — thành viên chỉ có thể chọn một.

Yêu cầu: **một nút "Điểm danh" duy nhất**, hệ thống tự chạy đúng chuỗi kiểm tra theo yêu cầu của phiên. Mã QR của giảng viên dẫn thẳng tới đường dẫn điểm danh của phiên đó.

---

## 2. Kiến trúc mới

```text
┌──────────────────── Giảng viên (Web) ─────────────────────┐
│  /organization/attendance/live/{session}                   │
│    <canvas> mã QR chứa:                                   │
│    /organization/attendance/check-in/{session}?sig=...    │
│         │                                                  │
│         ▼  GET .../qr (30s/lần)                           │
│  SessionCheckInLinkService::issue()                        │
└────────────────────────────────────────────────────────────┘
                              │
                              ▼  quét mã → mở trang
┌──────────────────── Thành viên (Mobile) ───────────────────┐
│  /organization/attendance/check-in/{session}?sig=...      │
│         │                                                  │
│         ▼  trang dựng theo allowed_methods của phiên       │
│  ┌───────────┐ ┌───────────┐                             │
│  │ Chips bước│ │ GPS icon  │  chỉ hiện bước kiểm tra thật    │
│  └───────────┘ └───────────┘                             │
│  ┌───────────┐ ┌───────────┐                             │
│  │ Camera    │ │ (không    │  QR KHÔNG phải là một bước    │
│  │ khuôn mặt │ │  có QR)   │  — QR là cổng vào phiên       │
│  └───────────┘ └───────────┘                             │
│         │                                                  │
│         ▼  nút "Điểm danh" (một lần duy nhất)             │
│  POST /organization/attendance/check-in/{session}          │
│         │                                                  │
│         ▼                                                  │
│  AttendanceCheckInService::checkInComposite()              │
│    Cổng QR → GPS → Face, dừng ngay khi một bước fail      │
│    ghi ĐÚNG MỘT bản ghi attendance_records                 │
└────────────────────────────────────────────────────────────┘
```

---

## 3. Thành phần mới

| Lớp | Đường dẫn | Trách nhiệm |
|---|---|---|
| Service | `app/Services/Attendance/SessionCheckInLinkService.php` | Phát hành & xác thực link điểm danh (HMAC-SHA256 + `sid`/`org`/`exp`) |
| Controller | `app/Http/Controllers/Web/Organization/MemberSessionCheckInController.php` | Trang điểm danh theo phiên + endpoint điểm danh hợp nhất |
| Service | `AttendanceCheckInService::checkInComposite()` | Chạy chuỗi kiểm tra theo yêu cầu phiên, ghi 1 bản ghi |
| View | `resources/views/organization/attendance/checkin-session.blade.php` | Giao diện mobile-first: chip bước + icon GPS + camera |
| View | `resources/views/organization/attendance/checkin-invalid.blade.php` | Trang báo link không hợp lệ / hết hạn |
| Migration | `2026_01_01_000940_add_methods_column_to_attendance_records_table.php` | Thêm cột `methods` (danh sách phương thức đã dùng) |

---

## 4. Cơ chế link điểm danh & thời gian hiệu lực

Mã QR **không phải là một bước kiểm tra** — nó là **đường dẫn** dẫn tới phiên điểm danh, có thời gian hiệu lực:

```text
http://127.0.0.1:8080/organization/attendance/check-in/{session}?sig={payload}.{signature}
```

| Thành phần | Giá trị |
|---|---|
| `payload` | base64url của `{sid, org, exp}` |
| `signature` | `HMAC-SHA256(payload, APP_KEY)` — 64 ký tự hex |

Quy tắc:

- `sig` sai hoặc hết hạn → **403** với trang thông báo hướng dẫn quét lại.
- **Thời gian hiệu lực** (`SessionCheckInLinkService::resolveExpiry()`):
  1. Thời gian còn lại của phiên (`end_time`) nếu phiên còn đang mở.
  2. Nếu không → `attendance.qr.link_ttl_seconds` (mặc định **5 phút**).
  3. Mọi trường hợp bị chặn bởi trần `attendance.qr.link_max_ttl_minutes` (**30 phút**).
- Link của phiên A **không** dùng được cho phiên B (kiểm tra `sid` + `org`).
- Truy cập trực tiếp (không qua QR) vẫn OK nếu đã đăng nhập & đúng tổ chức — `sig` chỉ là bắt buộc khi đến từ mã QR.
- Màn hình giảng viên **xoay link mỗi 60s** (`qr-live.js` → `rotateSeconds`) và hiển thị giờ hết hạn.

> **Lưu ý**: `qr_ttl_seconds` của phiên (15–60s) là chu kỳ **xoay mã** trên màn hình, *không* phải hạn của link. Hạn link dùng `attendance.qr.link_ttl_seconds`.

---

## 5. Chuỗi kiểm tra theo yêu cầu của phiên

Thứ tự cố định: **Cổng QR → GPS → khuôn mặt**.

| Bước | Điều kiện | Hành động | Mã lỗi khi thiếu |
|---|---|---|---|
| **Cổng QR** | `qr ∈ allowed_methods` | Xác thực chữ ký link (`SessionCheckInLinkService::verify()`) — **không phải bước kiểm tra, không ghi vào `methods`** | `QR_REQUIRED` / `QR_INVALID` |
| GPS | `gps ∈ allowed_methods` | `GeoFenceService::verifyPosition()` — **chỉ verify, không ghi bản ghi** | `GPS_REQUIRED` |
| Khuôn mặt | `face ∈ allowed_methods` | `FaceVerificationService::verify()` | `FACE_REQUIRED` |

Nguyên tắc:

1. Bước nào fail → **dừng ngay**, không kiểm tra các bước sau, **không** ghi bản ghi.
2. Mọi bước đạt → ghi **đúng một** bản ghi `attendance_records`.
3. `method` = bước cuối cùng đạt (để tương thích báo cáo cũ).
4. `methods` = danh sách **bước kiểm tra thật** đã đạt, ví dụ `gps`. QR là cổng vào nên **không** có trong `methods` (trừ phiên chỉ dùng QR, khi đó `methods='qr'`).
5. Response luôn kèm `data.methods` (đã đạt) và `data.failed_step` (bước lỗi) để frontend đánh dấu lại đúng bước.

> **Lưu ý triển khai**: bước GPS trong luồng hợp nhất dùng `verifyPosition()` chứ **không** dùng `checkInWithGps()` — vì `checkInWithGps()` ghi bản ghi ngay, sẽ tạo bản ghi trùng khi phiên còn bước khác chưa đạt.

### 5.1. Ngưỡng độ chính xác GPS

Vùng điểm danh riêng của phiên (`gps_latitude`/`gps_longitude`/`gps_radius_m`) có ngưỡng độ chính xác riêng:

```php
max_accuracy_m = min(max(config('attendance.geofence.max_accuracy_m', 50), radius_m), 250)
```

Ý nghĩa: GPS điện thoại trong nhà thường có accuracy ~100–200m. Nếu khoá cứng 50m thì thành viên **đang đúng vị trí** vẫn bị từ chối. Ngưỡng được nới theo bán kính vùng, tối đa 250m.

Áp dụng giống nhau cho cả `MemberSessionCheckInController::sessionTarget()` và `AttendanceCheckInService::sessionTarget()` — và cho `GeoFenceService` khi vùng **không** cấu hình `max_accuracy_m`.

---

## 6. Giao diện (mobile-first)

### 6.1. Trang điểm danh (`/organization/attendance/check-in/{session}`)

Thiết kế **màn hình duy nhất**: toàn bộ giao diện là **MỘT màn hình camera**.

| Phần | Giao diện |
|---|---|
| **Màn hình** | `<face-capture>` chiếm gần hết màn hình (`aspect-ratio: 3/4`, `max-height: calc(100dvh - 8rem)`), bo góc trên mobile, bo tròn từ `sm` trở lên. Camera tự bật, tự chụp khi khung hình rõ nét — **không có nút bấm thủ công** |
| **Nút vị trí** | Nếu phiên yêu cầu GPS, nút tròn trạng thái vị trí được **chuyển vào lớp phủ bên trong camera** (khe `top-right`) bằng `face-capture.mount(slot, node, class)`. Màu đổi theo trạng thái: xám → xanh (hợp lệ) → đỏ (lỗi). Bấm vào để kiểm tra lại |
| **Thanh hành động** | Nút "Điểm danh" **dính đáy màn hình** (`sap-checkin-actionbar`, `position: sticky`) kèm `safe-area-inset-bottom` cho iPhone |

**Đã bỏ** (rút gọn tối đa cho điện thoại):
- Tiêu đề phiên, mã phiên, tên lớp.
- Checklist các bước kiểm tra (chips trạng thái GPS / khuôn mặt).
- Nút "Bật lại camera" / "Dừng", chỉ số nét & ánh sáng.
- Bản đồ Leaflet và ô nhập toạ độ.
- Khối thông tin thành viên.

Thông báo lỗi / kết quả hiển thị trong `sap-checkin-result` ngay trên thanh hành động.

Hành vi bổ sung:
- Tự lấy vị trí ngay khi mở trang (`setTimeout(locate, 350)`) — điện thoại đã hỏi quyền.
- Endpoint `verify-position` luôn trả **HTTP 200** với `success` = kết quả kiểm tra (không phải lỗi hệ thống) để client hiển thị đúng thông báo "ngoài vùng điểm danh".
- Phiên **không** yêu cầu khuôn mặt: dùng chung khung `sap-scan-frame sap-scan-frame-plain` chỉ để hiển thị vùng vị trí — vẫn là MỘT màn hình duy nhất.

### 6.2. Cổng thành viên & menu

- Menu thành viên gộp còn **1 mục "Điểm danh"** (bỏ "Điểm danh bằng QR / mặt / GPS").
- Danh sách phiên đang mở: mỗi phiên có **1 nút "Điểm danh"** dẫn thẳng tới trang của phiên đó, kèm badge hiển thị các phương thức phiên hỗ trợ. Badge QR ghi rõ **"QR (cổng vào)"**.
- Cổng `/organization/attendance/check-in` giữ lại làm trang quét QR + danh sách phiên; quét mã URL sẽ chuyển hướng thẳng tới trang điểm danh của phiên.

### 6.3. Màn hình QR của giảng viên

`GET /organization/attendance/live/{session}/qr` trả:

| Field | Ý nghĩa |
|---|---|
| `qr_content` | **Nội dung mã QR** — URL điểm danh của phiên |
| `check_in_url` | Trùng `qr_content` (alias) |
| `token` | Token kiểu cũ `SAP1....` (giữ tương thích client cũ) |
| `expires_at` | ISO8601 — mốc hết hạn của link |
| `ttl` | Số giây còn lại |

`qr-live.js` ưu tiên `qr_content` khi vẽ mã QR, **xoay link mỗi 60s** và hiển thị giờ hết hạn trên màn hình giảng viên.

---

## 7. Route

| Method | URI | Tên | Mô tả |
|---|---|---|---|
| GET | `/organization/attendance/check-in` | `organization.attendance.member.checkin.index` | Cổng thành viên: quét QR + danh sách phiên |
| GET | `/organization/attendance/check-in/{session}` | `organization.attendance.member.checkin.session` | **Trang điểm danh của phiên** |
| POST | `/organization/attendance/check-in/{session}` | `organization.attendance.member.checkin.session.store` | **Điểm danh hợp nhất** |
| POST | `/organization/attendance/check-in/{session}/verify-position` | `organization.attendance.member.checkin.session.verify` | Kiểm tra vị trí (không ghi bản ghi) |

Tất cả yêu cầu `permission:member.portal.access`.

---

## 8. Mã lỗi

| Mã | HTTP | Ý nghĩa |
|---|---|---|
| `GPS_REQUIRED` | 422 | Thiếu toạ độ |
| `FACE_REQUIRED` | 422 | Thiếu ảnh khuôn mặt |
| `QR_REQUIRED` | 422 | Thiếu chữ ký link QR (chưa quét mã) |
| `NO_METHOD` | 422 | Phiên không bật phương thức tự điểm danh nào |
| `OUT_OF_RANGE` | 422 | Ngoài vùng điểm danh |
| `ACCURACY_TOO_LOW` | 422 | Độ chính xác GPS thấp hơn yêu cầu |
| `QR_INVALID` | 422 | Chữ ký link sai / đã hết hạn |
| `FACE_NOT_MATCHED` / `LIVENESS_FAILED` | 422 | Khuôn mặt không khớp / liveness không đạt |

> Endpoint `verify-position` (kiểm tra vị trí, **không** ghi điểm danh) trả **HTTP 200** với `success=true|false` — đây là *kết quả kiểm tra* chứ không phải lỗi hệ thống. Các mã ở bảng trên áp dụng cho endpoint điểm danh `POST .../check-in/{session}`.

---

## 9. Kiểm thử

`tests/Feature/UnifiedCheckInTest.php` — 20 test:

| Nhóm | Test |
|---|---|
| Link điểm danh | Tạo link đúng chữ ký; link giả bị từ chối; link của phiên A không dùng cho phiên B; **link có thời gian hiệu lực** (hết hạn -> verify fail) |
| Mã QR giảng viên | `qr_content` chứa đường dẫn `/attendance/check-in/{session}?sig=` |
| Trang điểm danh | Dựng đúng bước theo yêu cầu phiên; **giao diện MỘT màn hình camera duy nhất** (không tiêu đề, không checklist, không bản đồ); **trang khuôn mặt chỉ có camera**; 404 khi khác tổ chức; 403 khi sai chữ ký |
| Ngưỡng GPS | Vùng riêng của phiên chấp nhận accuracy thông thường (~105m); điểm danh hợp nhất với accuracy 105m ghi được bản ghi |
| Hồi sinh bản ghi | Bản ghi đã xoá mềm vẫn chiếm unique key `(session_id, member_id)` → lần điểm danh sau **hồi sinh** bản ghi thay vì lỗi "Duplicate entry" |
| Điểm danh | Phiên GPS; phiên QR; ngoài vùng bị từ chối; phiên chỉ thủ công bị từ chối; idempotent |
| **Phiên kết hợp** | GPS + QR: thiếu QR → `QR_REQUIRED` (**cổng chặn trước, `failed_step=null`**) + **không** ghi bản ghi; đủ cả hai → 1 bản ghi `methods='gps'` (QR không nằm trong methods); thiếu GPS → dừng ở bước GPS |

**Tổng toàn dự án: 356 test / 1263 assertion xanh.**

---

## 10. Hạn chế đã biết

| Vấn đề | Ảnh hưởng | Hướng xử lý |
|---|---|---|
| Bước khuôn mặt cần AI service | Phiên yêu cầu mặt sẽ fail nếu AI không khả dụng | Đã xử lý — trả mã lỗi rõ ràng, **không** tự cho điểm danh |
| `methods` chưa có chỉ mục | Báo cáo theo nhiều phương thức phải lọc ở tầng ứng dụng | Chấp nhận được ở GĐ5; cân nhắc thêm index nếu báo cáo lớn |
| Các trang QR/GPS/mặt cũ vẫn tồn tại | Trùng chức năng | Giữ để tương thích; menu đã ẩn, đề xuất gỡ ở GĐ9 |
| Bản đồ bị gỡ khỏi trang điểm danh | Thành viên không xem được vùng điểm danh trực quan | Cố ý — thiết kế mobile-first; giảng viên vẫn xem bản đồ ở trang cấu hình phiên & geo fence |
| Ngưỡng GPS 250m có thể quá rộng | Vùng bán kính lớn sẽ chấp nhận vị trí cách xa | Ngưỡng = min(max(50, bán kính), 250); giảng viên có thể đặt `max_accuracy_m` thủ công trong geo fence |
