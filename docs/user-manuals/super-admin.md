# Sổ tay Super Admin — Smart Attendance

> Vai trò quản trị toàn hệ thống: quản lý tổ chức, gói dịch vụ, hóa đơn, thông báo và vận hành nền tảng.

## 0. Mô hình 4 tầng

Hệ thống tổ chức theo **4 tầng**:

```
Superadmin nền tảng
   └── Tổ chức (3 loại: Tổ chức chung / Trường Đại học / Trường phổ thông)
          └── Giáo viên / Giảng viên / Quản lý
                 └── Học sinh / Sinh viên / Nhân viên
```

| Tầng | Ai | Trách nhiệm chính |
|---|---|---|
| **1 — Superadmin** | Bạn | Duyệt tổ chức, duyệt thuê bao, quản lý gói & hóa đơn |
| **2 — Tổ chức** | Chủ tổ chức / quản trị | Cơ cấu, nhân sự, lớp học, cấu hình bảo mật, xin gia hạn |
| **3 — Giáo viên / Quản lý** | Giảng viên / giáo viên | Mở phiên điểm danh, quản lý học sinh, duyệt điều chỉnh lớp mình phụ trách |
| **4 — Học sinh / Nhân viên** | Thành viên | Điểm danh, xem lịch sử, gửi yêu cầu điều chỉnh |

> ⚠️ **Chỉ tầng 2 (Tổ chức) được đăng ký**. Tài khoản tầng 3 và 4 do tổ chức cấp
> (tự động qua import danh sách hoặc thủ công) — không có đăng ký tự do cho cá nhân.

---

## 1. Truy cập

Đăng nhập bằng tài khoản Super Admin được cấp khi triển khai.

> ⚠️ **Không dùng tài khoản Super Admin cho công việc hằng ngày.** Tài khoản này có
> toàn quyền trên mọi tổ chức — mọi thao tác đều được ghi vào nhật ký hoạt động.

Trang chủ Super Admin: **`/platform`**

### 1.1 Bảng điều khiển vận hành

Đường dẫn: **`/platform/operations`**

| Khối | Nội dung |
|---|---|
| Thẻ số liệu | Tổ chức hoạt động, thành viên, bản ghi điểm danh, phiên đang mở, yêu cầu chờ, đăng nhập sai 24h |
| Sức khoẻ dịch vụ | Trạng thái DB, cache, hàng đợi, ổ đĩa, AI service + độ trễ |
| Tổ chức theo trạng thái | Biểu đồ thanh ngang |
| **Cảnh báo quá hạn** | Danh sách tổ chức đã quá hạn (viền đỏ) |
| **Cảnh báo sắp hết hạn** | Sắp hết hạn trong 30 ngày (viền vàng) |
| **Sắp đạt hạn mức** | Tổ chức đã dùng ≥ 80% hạn mức thành viên (viền xanh) |
| Biểu đồ | Bản ghi điểm danh 14 ngày & doanh thu 12 tháng |

---

## 2. Quản lý tổ chức

Đường dẫn: **`/platform/organizations`**

### 2.1 Duyệt tổ chức mới

1. Vào **Quản lý tổ chức**.
2. Lọc theo trạng thái **"Chờ duyệt"**.
3. Bấm nút ✅ (Duyệt) bên cột "Thao tác".
4. Tổ chức chuyển sang **"Đang hoạt động"**, bộ vai trò chuẩn của vertical được
   cấp phát và chủ tổ chức có thể đăng nhập ngay.

> 💡 Tổ chức đăng ký kèm **yêu cầu thuê bao** (`pending`) — duyệt gói riêng tại
> `/platform/subscriptions` (mục 4.1).

### 2.2 Tạm khóa / kích hoạt lại

| Nút | Khi nào dùng | Hậu quả |
|---|---|---|
| 🔒 **Khóa** | Vi phạm điều khoản, quá hạn nghiêm trọng | Tổ chức mất quyền truy cập; dữ liệu được giữ |
| 🔓 **Kích hoạt lại** | Đã xử lý xong | Tổ chức trở lại hoạt động bình thường |

> ⚠️ Khóa tổ chức **không xóa dữ liệu**. Muốn xóa hẳn, liên hệ kỹ thuật viên vận hành.

### 2.3 Tìm kiếm & lọc

| Bộ lọc | Cách dùng |
|---|---|
| Tìm kiếm | Gõ tên, slug hoặc email liên hệ |
| Trạng thái | Chọn một trạng thái cụ thể |
| Loại | `other` / `university` / `school` |

### 2.4 Ba loại tổ chức (vertical)
Hệ thống chia tổ chức thành **3 loại (vertical)**, quyết định toàn bộ giao diện và
tính năng của tổ chức đó:

| Loại đăng ký | Vertical | Thành viên | Giáo viên | Cấu trúc | Tính năng |
|---|---|---|---|---|---|
| **Tổ chức chung** | `organization` | Nhân viên | Quản lý / Nhân sự | Phòng ban → Nhóm | Ẩn Khóa học / Lớp học; điểm danh theo phòng ban + ca |
| **Trường Đại học** | `university` | Sinh viên / Học viên | Giảng viên | Khoa / Viện → Lớp (gắn Học phần, Học kỳ, Năm học) | Đầy đủ khóa học / lớp học / học kỳ |
| **Trường phổ thông** | `school` | Học sinh | Giáo viên | Khối → Lớp (Môn học, Học kỳ) | Ẩn "Khóa học" (chỉ "Môn học"), ẩn Chương trình đào tạo |

> 💡 Loại được lưu ở `organizations.type` và quyết định nhãn hiển thị (Học sinh /
> Sinh viên / Nhân viên), danh sách vai trò được cấp phát và các module được bật.

### 2.5 Duyệt tổ chức mới (kèm yêu cầu thuê bao)

Tổ chức đăng ký qua form công khai sẽ ở trạng thái **"Chờ duyệt"** kèm một
**yêu cầu thuê bao** (`status = pending`, `source = organization`).

Khi bấm ✅ **Duyệt** trong `/platform/organizations`:

1. Tổ chức chuyển sang **"Đang hoạt động"**.
2. Bộ vai trò chuẩn của vertical tương ứng được cấp phát (ví dụ tổ chức chung
   không có vai trò `student` / `instructor`).
3. Tài khoản chủ tổ chức có thể đăng nhập ngay.

> 💡 Việc duyệt **gói dịch vụ** là thao tác riêng tại `/platform/subscriptions`
> (mục 4.1).

---

## 3. Gói dịch vụ & hạn mức

Đường dẫn: **`/platform/plans`**

Mỗi gói định nghĩa:

| Trường | Ý nghĩa |
|---|---|
| Mã / Tên | Định danh gói |
| Giá | Đơn giá theo chu kỳ |
| Chu kỳ | `monthly` / `yearly` |
| Số ngày | Thời hạn mỗi lần gia hạn |
| **Số thành viên tối đa** | Hạn mức thành viên |
| **Số phiên/tháng tối đa** | Hạn mức phiên điểm danh |
| **Số lượt điểm danh/tháng** | Hạn mức lượt check-in |
| **Số lượt AI/tháng** | Hạn mức nhận diện khuôn mặt |
| **Trạng thái** | Tắt gói để ngừng bán |

> 💡 Để mở "không giới hạn", để trống trường hạn mức.

### 3.1 Tạm dừng / kích hoạt gói

Bấm nút trên cột "Thao tác" để bật/tắt. Gói đã có tổ chức sử dụng **không bị ảnh hưởng** khi tắt.

---

## 4. Thuê bao

Đường dẫn: **`/platform/subscriptions`**

| Thao tác | Cách làm | Ý nghĩa |
|---|---|---|
| **Tạo thuê bao** | Nút "+ Tạo thuê bao" → chọn tổ chức + gói + ngày bắt đầu/kết thúc | Gán gói dịch vụ cho tổ chức |
| **Gia hạn** | Nút "Gia hạn" | Kéo dài `ends_at` theo chu kỳ gói |
| **Đổi gói** | Nút "Đổi gói" | Chuyển sang gói khác, giữ ngày hết hạn |
| **Tạm dừng** | Nút "Tạm dừng" | `status = suspended` — tổ chức mất quyền truy cập |
| **Kích hoạt lại** | Nút "Kích hoạt lại" | `status = active` |

### 4.1 Duyệt / từ chối yêu cầu thuê bao

Tổ chức có thể **tự gửi yêu cầu** gói mới hoặc gia hạn tại
`/organization/subscription`. Yêu cầu đó được lưu với `source = organization` và
`status = pending`.

Trong `/platform/subscriptions`, danh sách mặc định lọc **"Chờ duyệt"**:

| Nút | Tác động |
|---|---|
| ✅ **Duyệt** | `status = active` + kích hoạt tổ chức đang `pending` + cấp phát vai trò + sinh hóa đơn + thông báo cho chủ tổ chức |
| ❌ **Từ chối** | `status = rejected` + ghi chú lý do + thông báo cho chủ tổ chức |

> 💡 Thông báo cho Super Admin được gửi ngay khi có yêu cầu mới.

### 4.2 Vòng đời tự động

Hệ thống tự động:

- **Cảnh báo** tổ chức trước khi hết hạn **7 / 3 / 1 ngày** (in-app + email).
- **Tự khóa** tổ chức khi quá hạn quá thời gian ân hạn (mặc định theo cấu hình).

### 4.3 Ngoại lệ gia hạn

Nếu cần gia hạn thủ công cho khách hàng quan trọng:

```bash
cd /var/www/attendance/backend
php artisan tinker
>>> $sub = \App\Models\Subscription::query()->find(12);
>>> $sub->update(['ends_at' => now()->addMonths(3), 'status' => 'active']);
```

---

## 5. Hóa đơn

Đường dẫn: **`/platform/invoices`**

### 5.1 Tạo hóa đơn

1. Bấm **"+ Tạo hóa đơn"**.
2. Chọn tổ chức & kỳ thanh toán.
3. Hệ thống tự tính `amount`, `discount`, `tax_amount`, `total`.
4. Số hóa đơn được sinh tự động và **duy nhất**.

### 5.2 Ghi nhận thanh toán

| Bước | Thao tác |
|---|---|
| 1 | Bấm **"Đánh dấu đã thanh toán"** |
| 2 | Nhập mã tham chiếu ngân hàng (nếu có) |
| 3 | Tùy chọn: **tải lên biên nhận** (JPG/PNG/PDF, tối đa 5MB) |
| 4 | Xác nhận |

Khi đánh dấu đã thanh toán, hệ thống **tự động gia hạn** thuê bao của tổ chức.

### 5.3 Biên nhận thanh toán

Biên nhận được lưu ở disk **private** — chỉ Super Admin và quản trị tổ chức có quyền tải.
Biểu tượng 📎 cạnh hóa đơn để xem/tải.

---

## 6. Thông báo toàn hệ thống

Đường dẫn: **`/platform/notifications`**

### 6.1 Tạo thông báo

| Trường | Mô tả |
|---|---|
| Tiêu đề | Dòng tiêu đề hiển thị |
| Nội dung | Nội dung thông báo |
| Mẫu | Tiền/hậu tố (tiêu đề tên tổ chức) |
| Đối tượng | Tất cả / Theo gói / Theo vai trò / Theo tổ chức cụ thể |

### 6.2 Gửi (broadcast)

1. Chọn đối tượng.
2. Bấm **"Gửi thông báo"**.
3. Thông báo tới hộp thư in-app của người dùng + email (nếu cấu hình SMTP).

### 6.3 Lưu trữ

Thông báo cũ có thể lưu trữ (ẩn khỏi danh sách) bằng nút 📦.

---

## 7. Nhật ký hoạt động

Đường dẫn: **`/platform/logs`**

Nhật ký ghi lại **mọi** thao tác quan trọng: ai, làm gì, lúc nào, từ IP nào.

| Cột | Ý nghĩa |
|---|---|
| Thời gian | Mốc thực hiện |
| Tác nhân | User hoặc hệ thống |
| Hành động | Mã hành động (vd. `organization.approve`) |
| Đối tượng | Bản ghi bị tác động |
| IP | Địa chỉ nguồn |

> 💡 Dùng nhật ký để truy vết khi cần: ai đã duyệt tổ chức, ai đã khoá tài khoản,
> khi nào dữ liệu bị sửa.

---

## 8. Kiểm tra sức khoẻ hệ thống

Ngoài dashboard, có thể gọi trực tiếp:

| Endpoint | Dùng để |
|---|---|
| `GET /ops/livez` | Kiểm tra tiến trình còn sống (không gọi DB) |
| `GET /ops/readyz` | Kiểm tra sẵn sàng nhận traffic |
| `GET /ops/healthz` | Kiểm tra đầy đủ 5 thành phần |
| `GET /ops/metrics` | Chỉ số vận hành (JSON hoặc Prometheus text) |

> ⚠️ `/ops/livez` **không** dùng làm readiness — nếu DB chậm sẽ gây restart hàng loạt.

---

## 9. Xử lý tình huống thường gặp

| Tình huống | Cách xử lý |
|---|---|
| Tổ chức đăng ký nhưng không thấy trong danh sách | Kiểm tra bộ lọc trạng thái; đảo bộ lọc sang "Tất cả" |
| Gia hạn không được | Kiểm tra tổ chức còn `active` không; xem `activity_logs` |
| Hóa đơn không gia hạn tự động | Kiểm tra `payment_status = paid` và `paid_at` có được lưu |
| Thông báo không tới người nhận | Kiểm tra SMTP trong `.env`; xem `platform_notification_deliveries` |
| Thành viên vượt hạn mức bị chặn | Tăng hạn mức trong gói hoặc đổi gói của tổ chức |

Xem thêm [`../runbook.md`](../runbook.md) cho quy trình vận hành & ứng cứu sự cố.
