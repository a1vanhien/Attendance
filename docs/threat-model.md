# Smart Attendance Platform — Mô hình đe doạ (Threat Model)

## 1. Phạm vi & giả định

- Tài sản: dữ liệu điểm danh, dữ liệu nhân sự, **dữ liệu sinh trắc học (khuôn mặt)**, thông tin thanh toán.
- Tác nhân: nội bộ hợp pháp, thành viên bất định, tổ chức A (kẻ tấn công dọc), kẻ gian lận điểm danh, bên thứ ba không tin cậy (AI service bị xâm nhập).
- Giả định: internet công cộng, HTTPS bắt buộc, hệ thống đã ở trạng thái "đã xác thực cơ bản".

## 2. Ma trận STRIDE trên các thành phần chính

| Thành phần | S | T | R | I | D | E |
|---|---|---|---|---|---|---|
| Cổng điểm danh (member) | X | X | X | | | X |
| API Laravel | X | X | X | X | X | X |
| QR | X | X | X | | | |
| GPS | X | X | X | | | |
| Dịch vụ AI | | X | X | X | X | X |
| CSDL dữ liệu | | X | X | X | X | X |
| Console Super Admin | X | | X | X | | X |
| Hệ thống file (ảnh) | X | X | X | X | X | |

## 3. Các đe doạ chính và biện pháp

### T-01 — Rò rỉ dữ liệu chéo tổ chức (IDOR / thiếu tenant scope)

| | |
|---|---|
| Mô tả | Thành viên tổ chức A đổi `organization_id` hoặc `id` trong URL để đọc dữ liệu tổ chức B |
| Khả năng | Cao |
| Tác động | Nghiêm trọng (vi phạm cam kết cách ly dữ liệu) |
| Biện pháp | Global scope tự động; middleware tenant; Policy; trả **404** thay vì 403; test tự động `TenantIsolationTest`; review checklist mọi PR |
| Phát hiện | Audit log truy cập bản ghi ngoài phạm vi; cảnh báo tỷ lệ 404 tăng |

### T-02 — Gian lận điểm danh bằng QR chụp/chuyển tiếp

| | |
|---|---|
| Mô tả | Người dùng chụp màn hình QR hoặc chuyển tiếp để điểm danh hộ |
| Khả năng | Trung bình |
| Biện pháp | Token chữ ký HMAC-SHA256, TTL 15–60s, nonce 1-lần lưu Redis; QR xoay liên tục; phát hiện chuyển tab (`visibilitychange`) khi đang xác minh; giới hạn số lần quét/thành viên/phiên; yêu cầu GPS hoặc khuôn mặt khi cấu hình |
| Phát hiện | Thống kê tỷ lệ quét bất thường, nhiều thiết bị cho 1 member trong thời gian ngắn |

### T-03 — Giả mạo GPS

| | |
|---|---|
| Mô tả | Dùng app giả lập vị trí (mock provider) hoặc emulator |
| Khả năng | Cao |
| Biện pháp | Kiểm tra `accuracy <= 50m`, timestamp mới < 60s; phát hiện provider giả (thiết bị không có GPS, dấu hiệu root/emulator); yêu cầu bán kính nhỏ; kết hợp với QR xoay và khuôn mặt; log kết quả kiểm tra để điều tra |
| Phát hiệu | Báo cáo "GPS suspicious" theo thành viên |

### T-04 — Giả mạo khuôn mặt (ảnh in, video phát lại, deepfake)

| | |
|---|---|
| Mô tả | Dùng ảnh in, video người khác, video cũ |
| Khả năth | Trung bình |
| Biện pháp | Liveness nhiều yếu tố: chớm mắt + chuyển động đầu + thay đổi ánh sáng; replay cache (hash frame + timestamp) chặn video cũ; kiểm tra chất lượng ảnh (blur, kích thước khuôn mặt, tỷ lệ); ngưỡng similarity cao; audit log template; giới hạn số lần thất bại |
| Phát hiện | Tỷ lệ liveness fail theo thiết bị/thành viên; cảnh báo khi tăng đột ngột |

### T-05 — Rò rỉ dữ liệu sinh trắc học

| | |
|---|---|
| Mô tả | Template khuôn mặt bị đọc trái phép hoặc rò rỉ ra ngoài |
| Khả năng | Trung bình |
| Biện pháp | Embedding mã hóa AES-256-GCM, khóa tách riêng trong KMS; ảnh tham chiếu tự xóa sau 30 ngày; AI service không có quyền đọc DB, chỉ nhận embedding qua API nội bộ; `biometric_access_logs` ghi mọi lần đọc; quyền `biometric.data.export` mặc định không cấp; Super Admin không đọc được dữ liệu này |

### T-06 — Nâng quyền (privilege escalation)

| | |
|---|---|
| Mô tả | Thành viên tự gán role admin, hoặc đổi `organization_id` trong payload |
| Khả năng | Trung bình |
| Biện pháp | Không bao giờ nhận `organization_id` từ client — luôn lấy từ token/session; mass-assignment protection (`$fillable`/`$guarded`); Policy kiểm tra quyền ở server; role hierarchy ngăn tự nâng quyền; re-auth cho thao tác nhạy cảm; log mọi thay đổi quyền |

### T-07 — SQL Injection / XSS / CSRF

| | |
|---|---|
| Mô tả | Lỗ hổng đầu vào chuẩn |
| Khả năng | Trung bình |
| Biện pháp | Eloquent + binding; không nối chuỗi SQL; Blade escaping mặc định `{{ }}`; CSRF token cho mọi form Blade; CSP header; validate mọi input qua FormRequest; sanitize rich-text ở mô tả lý do |

### T-08 — Replay API điểm danh (gọi lại endpoint scan)

| | |
|---|---|
| Mô tả | Script gọi `/attendance/scan` hàng loạt bằng token bị lộ |
| Khả năng | Trung bình |
| Biện pháp | Nonce 1-lần; `Idempotency-Key`; rate limit theo thành viên và thiết bị; kiểm tra thiết bị/fingerprint; CAPTCHA sau N lần thất bại; audit log |

### T-09 — Tấn công chuỗi cung ứng / dependency

| | |
|---|---|
| Khả nănh | Thấp–Trung bình |
| Biện pháp | `composer audit` + `pip-audit` trong CI; pin phiên bản; quét image container (Trivy); model InsightFace chỉ tải từ nguồn tin cậy, kiểm tra checksum; secret không commit |

### T-10 — Lộ bí mật (secret)

| | |
|---|---|
| Khả năng | Trung bình |
| Biện pháp | `.env` ngoài git; secret trong Docker secrets / biến môi trường CI; APP_KEY tách riêng; service token AI rotate được; log không chứa token; quét secret bằng gitleaks |

### T-11 — Lạm dụng tài khoản dùng chung

| | |
|---|---|
| Khả năng | Cao (bối cảnh Việt Nam hay dùng chung) |
| Biện pháp | MFA cho admin; cảnh báo đăng nhập bất thường; giới hạn thiết bị; buộc đổi mật khẩu lần đầu; ghi log thiết bị; rate limit đăng nhập |

### T-12 — Khai thác quota/hạn mức

| | |
|---|---|
| Mô tả | Vượt hạn mức gói bằng race condition hoặc gọi song song |
| Khả nănh | Trung bình |
| Biện pháp | Counter atomic trong transaction; middleware quota chặn sớm; job đối soát định kỳ; cache quota với TTL ngắn |
| **Hiện thực (GĐ8)** | `QuotaService::increment()` dùng `firstOrCreate()` + `update([$col => DB::raw("$col + $n")])` — thao tác nguyên tử ở tầng DB. `RunMaintenanceJob` đối soát lại Redis ↔ DB hằng ngày và **tính lại** `members_count` từ `organization_members`. Vượt hạn mức → `QuotaExceededException` (HTTP 409) chặn tại `MemberService`, `AttendanceSessionService`, `AttendanceCheckInService` |

### T-13 — Mất dữ liệu / không khôi phục được

| | |
|---|---|
| Biện pháp | Backup MySQL hằng tuần + binlog liên tục; versioning lưu trữ đối tượng; khôi phục thử hằng tháng; môi trường staging tách biệt |

### T-14 — Đăng nhập từ mạng không tin cậy (GĐ8)

| | |
|---|---|
| Mô tả | Truy cập hệ thống từ IP lạ, đặc biệt với tài khoản quản trị |
| Khả năng | Trung bình |
| Biện pháp | Whitelist IP/CIDR theo tổ chức (`organizations.ip_whitelist`, hỗ trợ IPv4 CIDR); số phiên đăng nhập tối đa; khoá tạm thời sau N lần sai (`users.locked_until`, `users.failed_login_count`); nhật ký append-only `user_login_attempts` |
| **Hiện thực (GĐ8)** | `OrganizationSecurityService` (`ipAllowed()`, `matches()` cho CIDR /16–/32, `recordAttempt()`, `registerFailure()`, `registerSuccess()`, `isLocked()`) |

### T-15 — Chiếm đoạt tài khoản, bỏ qua MFA (GĐ8)

| | |
|---|---|
| Mô tả | Credential stuffing khi mật khẩu bị lộ, hoặc bỏ qua xác thực 2 lớp |
| Khả năng | Trung bình |
| Biện pháp | TOTP theo RFC 6238 (HMAC-SHA1, 6 chữ số, chu kỳ 30 giây, cửa sổ ±1 bước); secret mã hóa bằng `Crypt`; middleware `EnsureMfaVerified` chặn route khi tổ chức bật `mfa_required`; rate limit `login` 5 lần/phút |
| **Hiện thực (GĐ8)** | `MfaService` tự viết không phụ thuộc thư viện ngoài (`hash_hmac('sha1', ...)` + Base32 thuần); sinh `otpauth://` URI để quét bằng authenticator |

### T-16 — Rò rỉ thông tin qua lỗi hệ thống (GĐ8)

| | |
|---|---|
| Mô tả | Stack trace / đường dẫn file / thông tin nội bộ lộ ra cho người dùng |
| Khả nănh | Trung bình |
| Biện pháp | `APP_DEBUG=false` ở production; render closure chuyên dụng trong `bootstrap/app.php` luôn ghi log chi tiết kèm **mã tra cứu UUID** và trả về trang lỗi tối giản; API trả `INTERNAL_ERROR` không kèm chi tiết |
| **Hiện thực (GĐ8)** | `resources/views/errors/500.blade.php` chỉ hiển thị mã tra cứu, không có stack trace |

### T-17 — Lạm dụng phiên đăng nhập (GĐ8)

| | |
|---|---|
| Mô tả | Phiên cũ vẫn dùng được sau khi đổi mật khẩu hoặc đăng xuất nơi khác |
| Khả năng | Trung bình |
| Biện pháp | Số phiên đồng thời tối đa theo tổ chức (`organizations.max_login_sessions`); dấu thời gian đổi mật khẩu (`users.password_changed_at`) |

### T-18 — Rò rỉ dữ liệu cá nhân qua bản ghi thô (GĐ8)

| | |
|---|---|
| Mô tả | Số điện thoại / địa chỉ / mã số thuế nằm plaintext trong DB hoặc backup |
| Khả nănh | Trung bình |
| Biện pháp | Mã hóa cột nhạy cảm bằng AES-256-CBC (`Crypt`); prefix `enc:` cho phép đọc tương thích dữ liệu cũ |
| **Hiện thực (GĐ8)** | `App\Support\EncryptedAttribute` áp dụng cho `organization_members.phone`, `organization_members.address`, `users.phone`, `organizations.tax_code` |

## 4. Ma trận rủi ro (xếp theo mức)

| Rủi ro | Khả năng | Tác động | Mức | Biện pháp chính |
|---|---|---|---|---|
| Rò rỉ tenant | Cao | Nghiêm trọng | **Critical** | Global scope + test + review |
| Gian lận QR/GPS | Cao | Trung bình | **High** | Nonce + GPS check + kết hợp phương thức |
| Giả mạo khuôn mặt | TB | Cao | **High** | Liveness + replay cache |
| Nâng quyền | TB | Cao | **High** | Policy + không nhận org_id từ client |
| Lộ dữ liệu sinh trắc học | TB | Rất cao | **High** | Mã hóa + audit + tách quyền |
| Lộ secret | TB | Cao | **High** | Secret manager + CI scan |
| SQLi/XSS/CSRF | TB | Cao | **High** | Eloquent + Blade escape + CSRF + CSP |
| Vượt quota | TB | Thấp | **Medium** | Atomic counter + job đối soát |
| Mất dữ liệu | Thấp | Cao | **Medium** | Backup + PITR |
| Dependency/supply chain | Thấp | Cao | **Medium** | Audit + pin + scan |

## 5. Kiểm soát bảo mật tích hợp

| Lớp | Biện pháp |
|---|---|
| Mạng | TLS 1.2+, HSTS, Nginx rate limit, WAF cơ bản, chỉ mở 80/443 |
| Ứng dụng | Middleware chuỗi: `throttle` → `auth` → `tenant` → `quota` → `permission` → `policy` |
| Dữ liệu | Mã hóa cột nhạy cảm, hash mật khẩu, backup mã hóa, RLS logic ở tầng ứng dụng |
| Ứng dụng AI | Service token, mạng nội bộ, không có quyền DB, log không chứa ảnh |
| Vận hành | Audit log bất biến, giám sát bất thường, quy trình ứng cứu sự cố, đào tạo nhân sự |

## 6. Checklist review PR (bắt buộc)

- [ ] Mọi model mới kế thừa `BaseTenantModel` và có `organization_id` với index bắt đầu bằng `organization_id`
- [ ] Không nhận `organization_id` từ request; dùng `currentOrganization()`
- [ ] Có Policy cho model mới; route có middleware `permission:`
- [ ] Query lọc theo phạm vi dữ liệu của vai trò (không chỉ lọc tenant)
- [ ] Action nhạy cảm (`override`, `manual.mark`, `biometric.manage`) có ghi `activity_logs`
- [ ] Input đã validate qua FormRequest; không nối chuỗi SQL
- [ ] Không log dữ liệu nhạy cảm (ảnh, embedding, mật khẩu, token)
- [ ] Test `TenantIsolationTest` và test phân quyền mới đã bổ sung
- [ ] Migration có `down()` và index phù hợp
