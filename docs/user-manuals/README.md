# Sổ tay người dùng — Smart Attendance

> Hướng dẫn cho **4 tầng vai trò** trong hệ thống.

## Mô hình 4 tầng & 3 loại tổ chức

```
Superadmin nền tảng
   └── Tổ chức  (Tổ chức chung | Trường Đại học | Trường phổ thông)
          └── Giáo viên / Giảng viên / Quản lý
                 └── Học sinh / Sinh viên / Nhân viên
```

| Vai trò | Tài liệu | Mục tiêu sử dụng chính |
|---|---|---|
| **Super Admin** | [super-admin.md](super-admin.md) | Quản lý nền tảng: duyệt tổ chức, duyệt thuê bao, gói dịch vụ, hóa đơn, vận hành |
| **Quản trị viên tổ chức** | [org-admin.md](org-admin.md) | Quản lý tổ chức: cơ cấu, nhân sự, lớp, cấu hình bảo mật, xin gia hạn |
| **Giảng viên / Giáo viên** | [lecturer.md](lecturer.md) | Tổ chức phiên điểm danh, quản lý học sinh, xem kết quả, duyệt điều chỉnh |
| **Thành viên** | [member.md](member.md) | Điểm danh, xem lịch sử, gửi yêu cầu điều chỉnh |

### Ba loại tổ chức (vertical)

| Loại | Nhãn thành viên | Nhãn giáo viên | Cấu trúc | Module đặc biệt |
|---|---|---|---|---|
| **Tổ chức chung** | Nhân viên | Nhân sự / Quản lý | Phòng ban → Nhóm | Ẩn Khóa học & Lớp học |
| **Trường Đại học** | Sinh viên / Học viên | Giảng viên | Khoa / Viện → Lớp | Học phần, Học kỳ, Năm học |
| **Trường phổ thông** | Học sinh | Giáo viên | Khối → Lớp | Môn học, Học kỳ, Năm học |

> 💡 Loại tổ chức được chọn lúc **đăng ký** và do Super Admin duyệt — nó quyết định
> nhãn, cấu trúc & tính năng của toàn bộ giao diện.

### Đăng ký & cấp tài khoản

| Bước | Ai thực hiện | Mô tả |
|---|---|---|
| 1 | **Tổ chức** | Đăng ký tại `/register` — chọn loại tổ chức + **gói dịch vụ** (bắt buộc) |
| 2 | **Super Admin** | Duyệt tổ chức & duyệt yêu cầu thuê bao |
| 3 | **Tổ chức** | Cấp tài khoản cho giáo viên & học sinh/nhân viên (import CSV/XLSX hoặc thủ công) |

> 🔑 Tài khoản học sinh / sinh viên / nhân viên được tạo **tự động** với mật khẩu =
> **ngày sinh** (`ddmmyyyy`) và **bắt buộc đổi mật khẩu** ở lần đăng nhập đầu tiên.

---

## Vài nét chung

### Đăng nhập

1. Mở trang đăng nhập của tổ chức.
2. Nhập email + mật khẩu.
3. Nếu tổ chức bắt buộc 2FA, nhập mã OTP 6 chữ số từ ứng dụng xác thực.

> 💡 Quên mật khẩu? Bấm **"Quên mật khẩu?"** ở trang đăng nhập để nhận link đặt lại qua email.
>
> 🔑 Lần đăng nhập đầu tiên với mật khẩu tạm (ngày sinh) → hệ thống **bắt buộc đổi mật khẩu**.

### Bảng điều khiển

Sau khi đăng nhập, bạn thấy:

| Thẻ | Ý nghĩa |
|---|---|
| **Phiên đang mở** | Số phiên điểm danh đang chạy |
| **Tỷ lệ chuyên cần** | (Có mặt + Đi muộn) / (Có mặt + Đi muộn + Vắng) |
| **Bản ghi hôm nay** | Tổng số lượt điểm danh trong ngày |
| **Yêu cầu chờ xử lý** | Số yêu cầu điều chỉnh đang chờ (quản trị & giảng viên) |

### Phân quyền theo vai trò

```
                    Super Admin
                          │
        ┌─────────────────┼─────────────────┐
        │                 │                 │
   Quản trị viên      Giảng viên       Thành viên
   tổ chức               │                 │
        │                │                 │
        └── Quản lý nhân sự ── Điểm danh & xem lịch sử ──┘
```

### Liên hệ hỗ trợ

| Vấn đề | Liên hệ |
|---|---|
| Không đăng nhập được | Quản trị viên tổ chức |
| Điểm danh không ghi nhận | Giảng viên phụ trách phiên |
| Báo cáo số liệu sai | Quản trị viên tổ chức |
| Vấn đề tài khoản / gói dịch vụ | Super Admin |
| Lỗi hệ thống (5xx, mất kết nối) | Kỹ thuật viên vận hành |
