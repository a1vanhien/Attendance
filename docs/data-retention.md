# Smart Attendance Platform — Chính sách lưu giữ & xóa dữ liệu

Áp dụng cho dữ liệu của **mọi tổ chức** trên nền tảng. Quyết định tuân thủ Nghị định 13/2023/NĐ-CP về bảo vệ dữ liệu cá nhân tại Việt Nam và GDPR (cho tổ chức ở EU).

## 1. Nguyên tắc

1. **Thu thập tối thiểu**: chỉ thu thập dữ liệu cần cho điểm danh.
2. **Mục đích giới hạn**: dữ liệu khuôn mặt chỉ dùng để nhận diện điểm danh, không dùng mục đích khác.
3. **Bảo mật theo thiết kế**: mã hóa, phân quyền tối thiểu, audit.
4. **Quyền của chủ thể**: thành viên có quyền xem, sửa, yêu cầu xóa dữ liệu của mình.
5. **Tự động hóa**: xóa theo thời hạn bằng job, không phụ thuộc thao tác tay.
6. **Quyết định của tổ chức**: tổ chức là bên quản lý dữ liệu; nền tảng chỉ xử lý trên lệnh của tổ chức.

## 2. Bảng thời hạn lưu giữ

| Loại dữ liệu | Vị trí | Thời hạn lưu | Sau đó |
|---|---|---|---|
| Hồ sơ thành viên (tên, mã, email, đơn vị) | `organization_members` | Trong suốt thời gian là thành viên + 5 năm | Ẩn PII, giữ khóa tham chiếu ở dạng ẩn danh |
| Face embedding (đã mã hóa) | `face_templates` | Trong suốt thời gian là thành viên | Xóa vĩnh viễn |
| Ảnh tham chiếu khuôn mặt | `storage/app/private/face/` | **30 ngày** | Tự xóa (job hằng ngày) |
| Ảnh đăng ký lúc đăng ký | file tạm | **24 giờ** | Tự xóa |
| Log AI inference (metadata, hash) | `ai_inference_logs` | 90 ngày | Xóa |
| Log truy cập sinh trắc học | `biometric_access_logs` | 12 tháng | Xóa |
| Kết quả điểm danh | `attendance_records` | Theo quy định của tổ chức (mặc định 5 năm) | Lưu ẩn danh hoặc xóa |
| Lịch sử thay đổi trạng thái | `attendance_record_logs` | 5 năm | Xóa |
| Yêu cầu điều chỉnh | `adjustment_requests` | 5 năm | Xóa |
| Nhật ký hoạt động | `activity_logs` | 12 tháng (tách bảng theo tháng) | Xóa bảng cũ |
| Nhật ký thử đăng nhập | `user_login_attempts` | **6 tháng** | Xóa (job `RunMaintenanceJob`) |
| Biên nhận thanh toán | `invoice_evidence` | Theo vòng đời hóa đơn (10 năm) | Xóa cùng hóa đơn |
| Bản ghi phân phối broadcast | `platform_notification_deliveries` | 12 tháng | Xóa |
| Thông báo | `notifications` | 12 tháng sau khi đọc | Xóa |
| Hóa đơn, giao dịch tài chính | `invoices` | 10 năm (quy định kế toán) | Lưu trữ lưu trữ |
| Phiên đăng nhập | `sessions` | 30 ngày | Xóa |
| Token đặt lại mật khẩu | `password_reset_tokens` | 60 phút | Tự xóa |
| Backup | MySQL dump | 12 tháng | Xóa |

## 3. Quy trình yêu cầu của chủ thể (DSR)

### 3.1. Yêu cầu xóa dữ liệu

**Kênh tiếp nhận**: thành viên gửi yêu cầu trong Member Portal, hoặc org admin gửi yêu cầu thay mặt.

**Quy trình**
1. Tiếp nhận → tạo ticket, xác thực danh tính qua email/SMS.
2. Kiểm tra ràng buộc pháp lý: nếu dữ liệu nằm trong hồ sơ kế toán/báo cáo bắt buộc → chỉ ẩn danh PII, giữ bản ghi tổng hợp.
3. Xóa theo thứ tự: `face_templates` (vĩnh viễn) → ảnh tham chiếu → `face_enrollments` → thông báo cá nhân → PII trong `organization_members` → `attendance_records` cá nhân (trừ phần bắt buộc lưu).
4. Ghi log xóa (không chứa PII) vào `activity_logs`.
5. Phản hồi trong ≤ 30 ngày.

**Không xóa**: dữ liệu tổng hợp đã ẩn danh, dữ liệu kế toán bắt buộc, log bảo mật chống gian lận (đã khử PII).

### 3.2. Quyền truy cập dữ liệu (portability)

- Thành viên tải lịch sử điểm danh của mình (PDF/CSV) từ Member Portal.
- Dữ liệu xuất ở dạng có thể đọc bằng máy, không bao gồm dữ liệu của người khác.

### 3.3. Quyền sửa dữ liệu

- Thành viên tự sửa: tên, email, số điện thoại, ảnh đại diện.
- Sửa mã định danh, đơn vị, vai trò → org admin duyệt.
- Mọi thay đổi được ghi log.

## 4. Xóa dữ liệu tổ chức (offboarding)

Khi hợp đồng kết thúc hoặc tổ chức yêu cầu:

1. **Tính thời hạn lưu trữ** theo bảng mục 2 (mặc định 90 ngày) để tổ chức còn truy xuất được trong thời gian hợp lý.
2. Xuất toàn bộ dữ liệu sang file (JSON/CSV/Parquet) → bàn giao cho tổ chức (zipped, mã hóa, chia nhỏ).
3. **Xóa sinh trắc học ngay lập tức** (không chờ hết thời hạn): `face_templates`, ảnh khuôn mặt.
4. Xóa/ẩn danh PII thành viên.
5. Giữ lại: hóa đơn, log kế toán, log bảo mật đã khử PII (theo quy định pháp lý).
6. Đặt `organizations.status = 'cancelled'`, xóa subscription.
7. Báo cáo thao tác cho super admin.

## 5. Cơ chế kỹ thuật

### 5.1. Job bảo trì

| Job | Lịch | Việc |
|---|---|---|
| `PurgeBiometricImagesCommand` | Hằng ngày 02:00 | Xóa ảnh tham chiếu > 30 ngày, ảnh tạm > 24h |
| `PurgeNotificationsCommand` | Hằng ngày 03:00 | Xóa thông báo đã đọc > 12 tháng |
| `PurgeActivityLogsCommand` | Hằng tuần | Xóa bảng log cũ hơn 12 tháng |
| `PurgeAiInferenceLogsCommand` | Hằng tuần | Xóa log AI > 90 ngày |
| `PurgeBiometricAccessLogsCommand` | Hằng tháng | Xóa log truy cập sinh trắc học > 12 tháng |
| `PurgeSessionsCommand` | Hằng tuần | Xóa session > 30 ngày |
| `RotateBiometricKeysCommand` | Hằng 90 ngày | Xoay khóa mã hóa embedding (re-encrypt theo lô) |

### 5.2. Mã hóa

| Dữ liệu | Thuật toán | Quản lý khóa |
|---|---|---|
| Face embedding | AES-256-GCM (random IV, auth tag) | `BIOMETRIC_ENC_KEY` trong secret manager, xoay 90 ngày |
| Ảnh tham chiếu | AES-256-GCM ở tầng file | Cùng khóa, file lưu `storage/app/private` ngoài web root |
| Mật khẩu | bcrypt (cost 12) hoặc Argon2id | — |
| Token nhớ | SHA-256 | Sanctum |
| PII nhạy cảm (ngày sinh, địa chỉ) | Không mã hóa mặc định; cột mã hóa tùy chọn cho tenant enterprise | `PII_ENC_KEY` |
| Dữ liệu ở lưu trữ | AES-256 ở tầng disk/backup | Quản lý hạ tầng |

### 5.3. Xóa cứng vs ẩn danh

| Loại | Cơ chế |
|---|---|
| Xóa cứng | Sinh trắc học, ảnh, file tạm — xóa khỏi storage & DB, không khôi phục được |
| Ẩn danh | PII thành viên đã nghỉ việc: `full_name` → `Thành viên #<id>`, email/phone null, giữ `member_id` để tham chiếu lịch sử điểm danh |
| Xóa mềm | Hồ sơ tổ chức: `deleted_at`, dữ liệu giữ 90 ngày rồi xóa cứng |

## 6. Trách nhiệm và tuân thủ

| Bên | Trách nhiệm |
|---|---|
| Tổ chức | Là bên quản lý dữ liệu; có nghĩa vụ thông báo mục đích xử lý cho thành viên; chịu trách nhiệm về yêu cầu DSR cuối cùng |
| Nền tảng | Cung cấp cơ chế DSR, nhật ký truy cập, công cụ xóa hàng loạt, bảo mật kỹ thuật |
| Admin nền tảng | Chỉ thực hiện xóa khi có yêu cầu hợp lệ từ tổ chức; ghi log |

## 7. Bảng theo dõi tuân thủ

| Chỉ số | Nguồn | Cảnh báo |
|---|---|---|
| Số yêu cầu DSR đang xử lý | `adjustment_requests` + bảng DSR | > 20 đơn tồn |
| Số ảnh sinh trắc học quá hạn | Job purge | > 0 |
| Số template mặt của thành viên đã nghỉ | Query đối soát | > 0 → cảnh báo xử lý |
| Tỷ lệ job purge thất bại | Queue | > 0 |
| Truy cập sinh trắc học bất thường | `biometric_access_logs` | spike bất thường |
