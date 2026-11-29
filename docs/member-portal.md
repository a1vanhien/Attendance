# Cổng thành viên & Yêu cầu điều chỉnh (GĐ6)

Tài liệu kỹ thuật cho giai đoạn 6 của Smart Attendance Platform — cổng thành viên,
luồng yêu cầu điều chỉnh kết quả điểm danh, thông báo và PWA.

> **Trạng thái**: ✅ Hoàn thành (2026-11-05) — 37 test GĐ6, tổng **152 test / 387 assertions xanh**.

---

## 1. Phạm vi

| Hạng mục | Nội dung |
|---|---|
| 6.1 | Cấp tài khoản cho thành viên (thêm thủ công / import CSV) — **luồng mã mời đã bỏ** |
| 6.2 | Trang "Điểm danh ngay" — chọn phiên → quét QR → GPS (nếu phiên bật) |
| 6.3 | Lịch sử điểm danh + thống kê cá nhân (biểu đồ Chart.js) |
| 6.4 | Gửi yêu cầu điều chỉnh kèm lý do + bằng chứng |
| 6.5 | Luồng duyệt / từ chối theo vai trò + audit trail |
| 6.6 | Thông báo trong ứng dụng (đọc/chưa đọc, deep-link) + email |
| 6.7 | PWA — manifest, service worker, cài đặt được trên điện thoại |

---

## 2. Kiến trúc

```mermaid
flowchart TD
    M["Thành viên<br/>(member.portal.access)"] --> P["MemberPortalController"]
    M --> H["MemberHistoryController"]
    M --> A["MemberAdjustmentController"]
    M --> N["MemberNotificationController"]

    A --> AS["AdjustmentRequestService"]
    AS --> CIS["AttendanceCheckInService::override()"]
    CIS --> REC[("attendance_records")]
    CIS --> LOG[("attendance_record_logs")]

    AS --> NS["NotificationService"]
    NS --> NOTIF[("notifications")]

    R["Người duyệt<br/>(adjustment.request.review)"] --> RC["AdjustmentReviewController"]
    RC --> AS

    O["Quản trị tổ chức"] --> MC["OrganizationMemberController"]
    MC --> MS["MemberService"]
    MS --> U[("users")]
    MC --> OM[("organization_members")]
```

### Thư mục liên quan

| Đường dẫn | Vai trò |
|---|---|
| `backend/app/Services/Attendance/AdjustmentRequestService.php` | Luồng gửi / duyệt / từ chối / huỷ yêu cầu |
| `backend/app/Services/Attendance/MemberAttendanceStatsService.php` | Thống kê cá nhân, chuỗi dữ liệu biểu đồ |
| `backend/app/Services/Notification/NotificationService.php` | Tạo / đánh dấu đã đọc thông báo in-app |
| `backend/app/Services/Organization/MemberService.php` | Tạo / sửa thành viên & tài khoản đăng nhập |
| `backend/app/Notifications/AdjustmentRequestNotification.php` | Notification (database + mail) |
| `backend/app/Http/Controllers/Web/Member/*` | Controller cổng thành viên |
| `backend/app/Http/Controllers/Web/Organization/AdjustmentReviewController.php` | Hàng đợi duyệt |
| `backend/app/Http/Controllers/Web/Organization/OrganizationMemberController.php` | Hub "Tài khoản" (thành viên · giáo viên · tài khoản quản trị) |
| `backend/routes/member.php` | Route cổng thành viên & duyệt điều chỉnh |
| `backend/public/manifest.webmanifest`, `backend/public/sw.js` | PWA |

---

## 3. 6.1 — Cấp tài khoản cho thành viên

> ⚠️ **Đã bỏ luồng "mã mời"** (GĐ10 — 2026-11-13). Tài khoản thành viên giờ được
> cấp **trực tiếp** từ trang **"Tài khoản"** (`/organization/members`) qua:
>
> - Nút **"+ Thêm thành viên"** (mật khẩu tạm = **ngày sinh** `ddmmyyyy`);
> - **Import danh sách** CSV (cột `dob` bắt buộc);
> - Tab **Tài khoản quản trị** → **Gửi link đặt lại** / **Đặt lại mật khẩu**.
>
> Bảng `member_invitations` vẫn **được giữ lại** (migration `2026_01_01_000600`) để
> không mất dữ liệu lịch sử — nhưng **không còn code ghi/đọc** và không có route.


### Bảo mật

| Nguy cơ | Biện pháp |
|---|---|
| Email trùng giữa 2 tổ chức | `users.email` là UNIQUE toàn hệ thống — cùng 1 email chỉ có 1 tài khoản |
| Mật khẩu tạm yếu | Sinh từ **ngày sinh** (`ddmmyyyy`) + bắt buộc đổi ở lần đăng nhập đầu (`must_change_password` + middleware `EnsurePasswordChanged`) |
| Quản trị đặt lại mật khẩu hộ | Chỉ tài khoản **quản trị** của đúng tổ chức (`organization.accounts.reset-password`); kiểm tra chéo tenant → `404` |
| Link đặt lại bị lộ | `Password::sendResetLink` — hạn 60 phút, dùng 1 lần, đồng thời thu hồi session & bỏ khoá tài khoản |

---

## 4. 6.2 — Trang "Điểm danh ngay"

`GET /member` (`member.portal.index`) hiển thị:

- Thông tin thành viên (mã, loại, đơn vị).
- Danh sách **phiên đang mở** thuộc các lớp thành viên đang tham gia, kèm nút
  nhảy tới đúng phương thức được phép theo `allowed_methods` của phiên.
- 5 thẻ số liệu: tổng phiên, chuyên cần, đi muộn, vắng mặt, tỷ lệ có mặt.
- Bảng kết quả gần đây (6 bản ghi mới nhất).
- Yêu cầu điều chỉnh gần đây (5 yêu cầu mới nhất).
- Hai biểu đồ Chart.js: cơ cấu trạng thái & phương thức điểm danh.

> **Lưu ý Blade**: không dùng `@json([...])` với mảng inline — `Blade::compileJson`
> tách biểu thức theo dấu phẩy làm sinh PHP không hợp lệ. Luôn gán biến PHP trước,
> rồi `@json($bien)`.

---

## 5. 6.3 — Lịch sử điểm danh & thống kê cá nhân

### Bộ lọc

| Tham số | Ý nghĩa |
|---|---|
| `from` / `to` | Khoảng ngày (mặc định 30 ngày gần nhất) |
| `status` | `present` / `late` / `absent` / `excused` |
| `method` | `qr` / `face` / `gps` / `manual` |
| `class_id` | Lớp học |

Kết quả phân trang 20 bản ghi/trang (`?page=`), giữ nguyên query string.

### Công thức thống kê

```text
tổng        = present + late + absent + excused + pending
kết luận    = present + late + absent              (bỏ qua `pending` chưa điểm danh)
tỷ lệ có mặt = round((present + late) / kết luận × 100, 1)   → 0.0 nếu kết luận = 0
```

> `pending` **không** tính vào mẫu số: bản ghi chưa điểm danh chưa phản ánh hành vi.

### Biểu đồ

| Biểu đồ | Loại | Nguồn |
|---|---|---|
| Xu hướng 14 ngày | Cột nhóm (Chart.js `bar`) | `MemberAttendanceStatsService::dailySeries()` |
| Cơ cấu trạng thái | Tròn (`doughnut`) | `summary()` |
| Phương thức điểm danh | Tròn (`doughnut`) | `methodBreakdown()` |

`dailySeries()` luôn trả đúng `N` phần tử (mặc định 14, giới hạn 1–90 ngày) để biểu đồ
không bị lệch trục khi một ngày không có bản ghi.

---

## 6. 6.4 — Gửi yêu cầu điều chỉnh

### Quy tắc nghiệp vụ

| Quy tắc | Mã lỗi |
|---|---|
| Trạng thái đề xuất phải thuộc `present` / `late` / `absent` / `excused` | `INVALID_STATUS` |
| Lý do bắt buộc, ≥ 10 ký tự (validate) | `REASON_REQUIRED` |
| Bản ghi phải thuộc về chính thành viên, cùng tổ chức | `RECORD_NOT_FOUND` |
| Mỗi bản ghi chỉ có 1 yêu cầu đang chờ tại một thời điểm | `DUPLICATE_REQUEST` |
| Tối đa 5 bằng chứng, mỗi tệp ≤ 5120 KB, định dạng JPG/PNG/WEBP/PDF | validate |

### Bằng chứng

- Lưu trên disk **private** (`local`), đường dẫn `adjustments/{organization_id}/{request_id}/...`.
- Bảng `adjustment_attachments` có `organization_id` (bắt buộc — kế thừa `BaseTenantModel`),
  `path`, `original_name`, `mime_type`, `size_bytes`.
- Bằng chứng **không** phục vụ công khai; người duyệt xem danh sách tên tệp + kích thước.

### Trạng thái yêu cầu

```mermaid
stateDiagram-v2
    [*] --> pending: thành viên gửi
    pending --> approved: người duyệt duyệt
    pending --> rejected: người duyệt từ chối
    pending --> cancelled: thành viên huỷ
    approved --> [*]
    rejected --> [*]
    cancelled --> [*]
```

---

## 7. 6.5 — Luồng duyệt

### Route (phía tổ chức)

| Route | Method | Permission |
|---|---|---|
| `/organization/adjustments` | GET | `adjustment.request.review` |
| `/organization/adjustments/{id}` | GET | `adjustment.request.review` |
| `/organization/adjustments/{id}/approve` | POST | `adjustment.request.review` |
| `/organization/adjustments/{id}/reject` | POST | `adjustment.request.review` |

### Khi duyệt

`AdjustmentRequestService::approve()` gọi
`AttendanceCheckInService::override($session, $member, $requested_status, $reason, $reviewer, [...])`:

- Cập nhật `attendance_records.status` → trạng thái đề xuất.
- Đặt `attendance_records.source = 'adjustment'` (giữ nguyên `method` gốc).
- Giữ nguyên `checked_in_at` (không gian lượng điểm danh không bị đổi).
- Ghi `attendance_record_logs`: `from_status`, `to_status`, `reason`, `changed_by`.
- Cập nhật yêu cầu: `status = approved`, `reviewer_id`, `review_note`, `reviewed_at`.
- Gửi thông báo cho thành viên.

### Khi từ chối

- Bản ghi điểm danh **không đổi**.
- Bắt buộc có `review_note` (lý do từ chối) để thành viên hiểu.
- Gửi thông báo cho thành viên kèm lý do.

### Audit trail

Mọi lần duyệt/từ chối đều để lại dấu vết ở **hai** nơi:

1. `adjustment_requests` — `reviewer_id`, `review_note`, `reviewed_at` (ai, khi nào, nói gì).
2. `attendance_record_logs` — thay đổi trạng thái record (chỉ khi duyệt).

### Ma trận phân quyền

| Vai trò | `adjustment.request.create` | `adjustment.request.review` |
|---|---|---|
| Chủ tổ chức (`org-owner`) | ✅ (wildcard `*`) | ✅ |
| Quản trị viên (`org-admin`) | ✅ | ✅ |
| Trưởng đơn vị (`dept-head`) | ✅ | ✅ |
| Giảng viên (`instructor`) | ✅ | ✅ |
| Nhân sự (`hr-staff`) | ✅ | ✅ |
| Nhân viên (`staff`) | ✅ | ❌ |
| Sinh viên / học viên (`student`) | ✅ | ❌ |

---

## 8. 6.6 — Thông báo

### Kênh

| Kênh | Bảng / hạ tầng | Nội dung |
|---|---|---|
| In-app | `notifications` | Tiêu đề, nội dung, `action_url` deep-link, `severity` |
| Email | Mailer (mặc định `log` ở dev) | `AdjustmentRequestNotification::toMail()` |

### Loại thông báo

| `type` | Gửi cho | Nội dung |
|---|---|---|
| `adjustment.request.created` | Người có quyền duyệt | Có yêu cầu mới cần xét |
| `adjustment.request.approved` | Thành viên | Kết quả đã được duyệt + trạng thái mới |
| `adjustment.request.rejected` | Thành viên | Bị từ chối + lý do |

### API nội bộ

| Route | Method | Tác dụng |
|---|---|---|
| `/member/notifications` | GET | Danh sách (lọc `?status=unread\|read`) |
| `/member/notifications/{id}/read` | POST | Đánh dấu đã đọc (JSON) |
| `/member/notifications/read-all` | POST | Đánh dấu đã đọc toàn bộ |

Mọi truy vấn thông báo đều lọc theo **cả** `organization_id` **và** `user_id` —
thành viên không thể đọc hay đánh dấu đã đọc thông báo của người khác.

---

## 9. 6.7 — PWA

### Thành phần

| File | Vai trò |
|---|---|
| `backend/public/manifest.webmanifest` | Metadata ứng dụng (tên, màu, icon, shortcut) |
| `backend/public/sw.js` | Service worker — offline-first |
| `backend/public/pwa/icon-192.svg` | Icon 192×192 |
| `backend/public/pwa/icon-512.svg` | Icon 512×512 |
| `backend/public/pwa/icon-maskable.svg` | Icon maskable (Android adaptive) |
| `backend/resources/js/pwa.js` | Đăng ký SW + nút cài đặt |
| `backend/resources/views/offline.blade.php` | Trang offline fallback |

### Chiến lược cache

| Loại request | Chiến lược | Lý do |
|---|---|---|
| Navigation (trang) | Network-first → cache → `/offline` | Luôn hiển thị dữ liệu mới nhất khi có mạng |
| `/build/*`, `/icons/*` | Stale-while-revalidate | Tài nguyên tĩnh, tải nền |
| `/api/*`, điểm danh, thông báo | **Network-only** | Dữ liệu nhạy cảm, tuyệt đối không cache |

### Đăng ký

Service worker chỉ đăng ký trên **HTTPS** hoặc `localhost` (yêu cầu của trình duyệt).
Khi có phiên bản mới, hiện toast *"Đã có phiên bản mới. Tải lại trang để áp dụng."*.

Nút cài đặt (`[data-pwa-install]`) ẩn mặc định, hiện khi trình duyệt phát
`beforeinstallprompt`, ẩn lại sau khi người dùng cài xong (`appinstalled`).

---

## 10. Bảo mật & cách ly tenant

| Lớp | Cơ chế |
|---|---|
| 1 — Global scope | `BaseTenantModel` + `OrganizationScope` lọc theo `organization_id` |
| 2 — Middleware | `EnsureTenantContext` xác thực lại tổ chức qua DB |
| 3 — Không nhận `organization_id` từ client | Mọi controller lấy từ `$request->attributes->get('organization')` |
| 4 — Test tự động | `MemberPortalTest` kiểm tra chéo tenant |

### Kiểm tra bắt buộc

- Thành viên chỉ xem/gửi/huỷ được yêu cầu **của chính mình**.
- Người duyệt của tổ chức A **không** thấy yêu cầu của tổ chức B → `404` (không `403`,
  tránh rò rỉ sự tồn tại của bản ghi).
- Thông báo chỉ đọc được của chính người nhận.
- Quản trị tổ chức A **không** đặt lại được mật khẩu tài khoản của tổ chức B → `404`.

### Sửa lỗi phát hiện trong GĐ6

`User::member()` đã khai báo sai `belongsTo(OrganizationMember::class)` — quan hệ đúng
phải là `hasOne`. Ngoài ra `Gate::before` chỉ tra cứu `user_roles`, bỏ qua
`organization_member_roles` (vai trò gán ở hồ sơ thành viên) — đã bổ sung
`memberHasPermission()` để thành viên có đủ quyền cổng thành viên.

---

## 11. Cấu hình

`.env`:

```dotenv
# Bằng chứng yêu cầu điều chỉnh
ATTENDANCE_ADJUSTMENT_DISK=local
ATTENDANCE_ADJUSTMENT_MAX_KB=5120

# Phân trang
ATTENDANCE_PER_PAGE=20
```

---

## 12. Kiểm thử

`backend/tests/Feature/MemberPortalTest.php` — 37 test / 102 assertions:

| Nhóm | Nội dung |
|---|---|
| Gửi yêu cầu | Thành công, lưu bằng chứng, thiếu lý do, chặn trùng, chặn bản ghi người khác, chặn tenant khác |
| Duyệt / từ chối | Cập nhật trạng thái, ghi log, từ chối không đổi record, bắt buộc lý do từ chối, không duyệt lại |
| Cách ly tenant | Người duyệt tổ chức khác không xem/duyệt được; thành viên không xem yêu cầu người khác |
| Thông báo | Tạo thông báo cho duyệt & cho thành viên, đánh dấu đã đọc, đánh dấu tất cả, chặn thông báo người khác |
| Cấp tài khoản | Thêm thủ công / import CSV; mật khẩu tạm = ngày sinh; bắt buộc đổi ở lần đăng nhập đầu |
| Phân quyền | Thành viên không duyệt được, sinh viên không quản lý được tài khoản quản trị, các trang cổng thành viên trả `200` |
| Thống kê | Tổng hợp đúng, chỉ tính bản ghi của riêng thành viên, chuỗi 14 ngày đủ số phần tử |
| PWA | Manifest đúng MIME & nội dung, trang offline, file service worker & icon tồn tại |

---

## 13. Liên kết tài liệu

- [`authorization.md`](authorization.md) — ma trận quyền & vai trò
- [`attendance-core.md`](attendance-core.md) — luồng điểm danh, ghi log
- [`gps-realtime.md`](gps-realtime.md) — GPS & realtime (GĐ5)
- [`database.md`](database.md) — lược đồ CSDL
- [`api.md`](api.md) — endpoint
- [`threat-model.md`](threat-model.md) — phân tích STRIDE
- [`roadmap.md`](roadmap.md) — kế hoạch tổng thể
