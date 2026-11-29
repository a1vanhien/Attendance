# Smart Attendance Platform — Thanh toán, Thuê bao & Bảo mật (GĐ8)

Tài liệu kỹ thuật cho **Giai đoạn 8 (GĐ8)** — thanh toán, thông báo và hardening.

Áp dụng cho toàn bộ tổ chức trên nền tảng. Các khái niệm về phân quyền, cách ly tenant và cấu trúc bảng được mô tả ở [`authorization.md`](authorization.md), [`architecture.md`](architecture.md) và [`database.md`](database.md).

---

## 1. Tổng quan kiến trúc GĐ8

```
                        ┌──────────────────────────────────────┐
                        │        Tầng nền tảng (Platform)      │
   Quản trị gói  ──────▶│ PlanController                       │
   Gia hạn       ──────▶│ SubscriptionController                │
   Hóa đơn       ──────▶│ InvoiceController                    │
   Broadcast     ──────▶│ NotificationController               │
                        └───────────────┬──────────────────────┘
                                        │
                        ┌───────────────▼──────────────────────┐
                        │        Tầng dịch vụ (Services)        │
                        │ QuotaService          (hạn mức)       │
                        │ SubscriptionLifecycle (cảnh báo/hạn)  │
                        │ InvoiceService        (thanh toán)    │
                        │ OrganizationSecurity  (MFA/IP/lock)  │
                        │ BrandingService       (thương hiệu)   │
                        │ PlatformBroadcast     (broadcast)     │
                        │ MfaService            (TOTP RFC 6238) │
                        └───────────────┬──────────────────────┘
                                        │
                        ┌───────────────▼──────────────────────┐
                        │     Job định kỳ (Scheduler)           │
                        │ ProcessSubscriptionExpiryJob  02:00   │
                        │ RunMaintenanceJob            03:00   │
                        └──────────────────────────────────────┘
```

### Danh mục thành phần

| # | Hạng mục | Thành phần chính |
|---|---|---|
| 8.1 | Quản lý gói & thuê bao | `PlanController`, `SubscriptionController`, `Subscription` |
| 8.2 | Hóa đơn & thanh toán thủ công | `InvoiceService`, `InvoiceController`, `InvoiceEvidence` |
| 8.3 | Hạn mức (quota) | `QuotaService`, `AggregateQuotaCounters`, `QuotaExceededException` |
| 8.4 | Vòng đời thuê bao & cảnh báo | `SubscriptionLifecycleService`, `SubscriptionExpiryNotification` |
| 8.5 | Bảo mật tổ chức | `OrganizationSecurityService`, `MfaService`, `EnsureMfaVerified` |
| 8.6 | Thương hiệu theo tổ chức | `BrandingService`, `organization_profiles` |
| 8.7 | Broadcast nền tảng | `PlatformBroadcastService`, `PlatformNotificationDelivery` |
| 8.8 | Hardening | `SecurityHeaders`, `EncryptedAttribute`, rate limiter, audit log |
| 8.9 | Job bảo trì | `RunMaintenanceJob`, `ProcessSubscriptionExpiryJob` |

---

## 2. Gói dịch vụ & thuê bao (8.1)

### 2.1. Mô hình dữ liệu

```
plans ──1:N──▶ subscriptions ──1:1──▶ subscription_usages
                    │  │
                    │  └──1:N──▶ invoices ──1:N──▶ invoice_evidence
                    └──N:1──▶ organizations
```

- **`plans`** — danh mục gói: `code`, `price`, `currency`, `billing_period`, `duration_days` và các cột hạn mức `max_members`, `max_sessions_per_month`, `max_attempts_per_month`.
- **`subscriptions`** — thuê bao của một tổ chức: `status` ∈ {`pending`, `active`, `expired`, `cancelled`, `suspended`}, `starts_at`, `ends_at`, `auto_renew`.
- **`subscription_usages`** — bộ đếm theo chu kỳ tháng: `members_count`, `sessions_count`, `attempts_count`, `ai_recognitions_count`.

### 2.2. Trạng thái thuê bao

| Trạng thái | Ý nghĩa | Hệ quả |
|---|---|---|
| `pending` | Đã tạo, chưa kích hoạt | Tổ chức chưa được dùng dịch vụ |
| `active` | Đang hiệu lực | Mọi chức năng hoạt động |
| `expired` | Quá hạn (sau thời gian gia hạn ân hạn) | Tổ chức bị **tự khoá** |
| `suspended` | Bị tạm dừng thủ công | Tổ chức bị khoá |
| `cancelled` | Đã huỷ | Không thể gia hạn trực tiếp |

### 2.3. Luồng gia hạn

```php
// Gia hạn kéo dài từ ngày hết hạn hiện tại (không tính lại từ hôm nay).
$renewed = $subscription->renew(30);
```

Hành vi:

1. `ends_at` mới = `max(ends_at hiện tại, hôm nay) + duration_days`.
2. `status` → `active`.
3. Nếu tổ chức đang bị khoá do hết hạn → mở khoá lại (`status` → `active`).
4. `auto_renew` được bật nếu hóa đơn tương ứng được đánh dấu đã thanh toán.

### 2.4. Giao diện quản trị

- `/platform/subscriptions` — danh sách thuê bao kèm: tổ chức, gói, ngày bắt đầu/kết thúc, số ngày còn lại, mức sử dụng thành viên, cờ tự gia hạn, trạng thái.
- Hành động: **gia hạn** (nhập số ngày), **gia hạn theo gói** (1 click), **tạm dừng**, **kích hoạt lại**.
- `/organization/subscription` — góc nhìn của tổ chức: gói hiện tại, ngày hết hạn, thanh tiến độ mức sử dụng (`members`, `sessions`, `attempts`, `ai_recognitions`).

---

## 3. Hóa đơn & thanh toán thủ công (8.2)

### 3.1. Vòng đời hóa đơn

```
        createForSubscription()
                │
                ▼
          ┌──────────┐   markPaid()    ┌───────────┐
          │ pending  │ ─────────────▶ │   paid    │
          └──────────┘                 └───────────┘
                │                             │
                │ markOverdue()               │ thanh toán
                ▼                             ▼ (auto_renew)
          ┌──────────┐                 ┌───────────────┐
          │ overdue  │                 │ thuê bao mới  │
          └──────────┘                 └───────────────┘
```

### 3.2. Số hóa đơn

`InvoiceService::nextInvoiceNumber()` sinh số theo định dạng `INV-YYYYMM-XXXX` với `XXXX` là số thứ tự tăng dần trong tháng, đảm bảo duy nhất.

### 3.3. Biên nhận thanh toán

- `InvoiceService::attachEvidence()` lưu file lên disk **`local`** (private) theo đường dẫn `invoices/{invoice_id}/{hash}.{ext}`.
- Bảng `invoice_evidence` lưu metadata: `path`, `original_name`, `mime_type`, `size_bytes`, `uploaded_by`.
- File được phục vụ qua route có kiểm tra quyền (`platform.invoices.evidence`), **không** truy cập trực tiếp qua đường dẫn công khai.

### 3.4. Ghi nhận thanh toán

```php
$invoice = $invoiceService->markPaid($invoice, [
    'amount'        => 500000,
    'payment_method'=> 'bank_transfer',
    'paid_at'       => now(),
    'reference'     => 'FT20261105001',
]);

// Nếu gói có auto_renew → thuê bao được kéo dài tự động.
```

### 3.5. Báo cáo doanh thu

`InvoiceService::revenueByMonth(int $months = 12)` trả về mảng `{month, amount, count}` — dùng để vẽ biểu đồ doanh thu trên dashboard nền tảng.

---

## 4. Hạn mức (quota) — 8.3

### 4.1. Nguyên tắc

1. **Hạn mức lấy từ gói** hiện tại của tổ chức (`plans.max_*`).
2. `NULL` hoặc `0` = **không giới hạn**.
3. Bộ đếm lưu trong `subscription_usages` theo chu kỳ tháng (lưu lần đầu trong tháng).
4. Redis (`AggregateQuotaCounters`) là **cache nóng**; DB là nguồn sự thật. Job bảo trì đối soát lại hằng ngày.

### 4.2. Tăng bộ đếm nguyên tử

```php
// QuotaService::increment()
$usage = SubscriptionUsage::firstOrCreate(
    ['subscription_id' => $subscription->id, 'period_year' => $year, 'period_month' => $month],
    ['members_count' => 0, 'sessions_count' => 0, 'attempts_count' => 0, 'ai_recognitions_count' => 0]
);

SubscriptionUsage::whereKey($usage->id)->update([
    'attempts_count' => DB::raw('attempts_count + '.$amount),
]);
```

> **Lưu ý kỹ thuật**: `DB::raw()` **không** được truyền vào `updateOrCreate()` — Laravel sẽ serialize sai thành chuỗi. Phải tách `firstOrCreate()` (giá trị khởi tạo `0`) và `update()` với `DB::raw()`.

### 4.3. Chặn khi vượt hạn mức

`QuotaService::check()` ném `QuotaExceededException` (HTTP `409`) khi bộ đếm vượt hạn mức. Được áp dụng tại:

| Điểm chặn | Tài nguyên |
|---|---|
| `MemberService` — thêm thành viên | `members` |
| `AttendanceSessionService` — tạo phiên điểm danh | `sessions` |
| `AttendanceCheckInService` — ghi nhận điểm danh | `attempts` |
| Nhận diện AI | `ai_recognitions` |

### 4.4. Báo cáo tình trạng

```php
$status = $lifecycle->usageStatus($organization);
// ['members' => ['used' => 12, 'limit' => 50, 'ratio' => 0.24, 'exceeded' => false], ...]
```

---

## 5. Vòng đời thuê bao & cảnh báo (8.4)

### 5.1. Mốc cảnh báo

Cấu hình trong `config/subscription.php`:

```php
'expiry_warning_days' => [7, 3, 1],
'grace_period_days'   => 3,
```

- **Cảnh báo** tại các mốc 7 / 3 / 1 ngày trước hết hạn.
- **Gia hạn ân hạn** (`grace_period_days`): sau ngày hết hạn, tổ chức vẫn dùng được trong thời gian này.
- **Tự khoá**: quá thời gian ân hạn → `organization.status = expired` + `subscription.status = expired`.

### 5.2. Chống gửi trùng

Mỗi cảnh báo ghi một bản ghi `activity_logs` với `action = subscription.expiry_warning` và `metadata_json.days_left`. Lần chạy sau kiểm tra `alreadyWarned()` nên không gửi lại.

### 5.3. Kênh thông báo

| Kênh | Nội dung |
|---|---|
| Trong ứng dụng (`notifications`) | `subscription.expiring` / `subscription.expired` |
| Email | `SubscriptionExpiryNotification` (kênh `mail`) |

Người nhận được chọn theo thứ tự: **chủ tổ chức** → **quản trị viên** (role `org-owner`, `org-admin`) → **tất cả thành viên** (fallback).

Gửi email thất bại **không** làm hỏng job cảnh báo (bọc `try/catch` + `Log::warning`).

### 5.4. Job định kỳ

```php
// routes/console.php
Schedule::job(new ProcessSubscriptionExpiryJob)->dailyAt('02:00');
Schedule::job(new RunMaintenanceJob)->dailyAt('03:00');
```

---

## 6. Bảo mật tổ chức (8.5)

### 6.1. Cấu hình trên `organizations`

| Trường | Ý nghĩa | Mặc định |
|---|---|---|
| `mfa_required` | Bắt buộc xác thực 2 lớp cho mọi thành viên | `false` |
| `ip_whitelist` | Danh sách IP / CIDR được phép truy cập | `null` |
| `max_login_sessions` | Số phiên đăng nhập đồng thời tối đa | `null` |
| `max_failed_logins` | Số lần đăng nhập sai trước khi khoá | `5` |
| `lockout_minutes` | Thời gian khoá (phút) | `15` |

Trên `users`: `locked_until`, `failed_login_count`, `password_changed_at`.

### 6.2. Whitelist IP (hỗ trợ CIDR IPv4)

`OrganizationSecurityService::matches()` so khớp địa chỉ với dải CIDR:

| Quy tắc | Ví dụ |
|---|---|
| Địa chỉ đơn | `203.0.113.10` |
| Dải /24 | `203.0.113.0/24` |
| Dải /16 | `203.0.0.0/16` |
| Mọi địa chỉ | `0.0.0.0/0` |

Cấu hình được lưu dạng JSON trong `organizations.ip_whitelist` (mảng chuỗi).

### 6.3. Khoá sau N lần đăng nhập sai

```php
$security->recordAttempt($email, $ip, $userAgent, true);  // thất bại
// → users.failed_login_count++, users.locked_until = now() + lockout_minutes
```

- Mỗi lần thử được ghi vào bảng append-only `user_login_attempts` (email, IP, user-agent, kết quả, thời điểm).
- Bảng **không** có cột `updated_at` → model khai báo `public const UPDATED_AT = null;`.

### 6.4. MFA — TOTP (RFC 6238)

`MfaService` là triển khai TOTP **không phụ thuộc thư viện ngoài**:

| Thành phần | Thuật toán |
|---|---|
| HMAC | `hash_hmac('sha1', $counter, $secret)` |
| Mã hóa secret | Base32 (bảng chuẩn RFC 4648) |
| Chu kỳ | 30 giây |
| Cửa sổ chấp nhận | ± 1 bước (± 30 giây) |
| Số chữ số mã | 6 |

Sinh `otpauth://` URI để quét bằng Google Authenticator / Authy:

```
otpauth://totp/SAP:{email}?secret={SECRET}&issuer=SAP&algorithm=SHA1&digits=6&period=30
```

### 6.5. Middleware `EnsureMfaVerified`

Được gắn vào nhóm route của tổ chức. Nếu `organization.mfa_required = true` và người dùng chưa xác minh MFA → chuyển hướng tới `/mfa/setup` hoặc `/mfa/verify`.

### 6.6. Giao diện cấu hình

`/organization/security` — quản trị viên tổ chức bật/tắt MFA, khai báo IP whitelist, đặt số phiên tối đa & ngưỡng khoá. Quyền: `organization.security.update`.

---

## 7. Thương hiệu theo tổ chức (8.6)

### 7.1. Cấu trúc

| Trường (`organization_profiles`) | Ý nghĩa |
|---|---|
| `logo_path` | Đường dẫn logo trên disk `local` |
| `primary_color` / `secondary_color` | Mã màu thương hiệu |
| `notification_prefix` / `notification_suffix` | Tiền/hậu tố cho nội dung thông báo |

### 7.2. Logo

- Upload qua `/organization/branding/logo` → lưu vào disk `local` (private).
- Phục vụ qua route xác thực `organization.branding.logo` — không public.
- `removeLogo()` xoá file vật lý và đặt `logo_path = null`.

### 7.3. Biến CSS

`BrandingService::cssVariables()` được inject vào mọi view qua View Composer, phát ra dưới dạng biến CSS trong `:root`:

```css
:root {
    --sap-primary: #1d4ed8;
    --sap-secondary: #0ea5e9;
}
```

### 7.4. Mẫu thông báo

```php
BrandingService::applyTemplate('[Alpha]', 'Nội dung', '— Hết.');
// "[Alpha]\nNội dung\n— Hết."
```

Dùng `\n` **cố định** (không dùng `PHP_EOL`) để nội dung nhất quán giữa web / email / PWA.

---

## 8. Broadcast nền tảng (8.7)

### 8.1. Mô hình

```
platform_notifications ──1:N──▶ platform_notification_deliveries
        │                                  │
        │                                  └──▶ notifications (in-app)
        └── (phân phối tới tổ chức / vai trò / người dùng)
```

### 8.2. Đối tượng nhận

`PlatformBroadcastService::resolveAudience()` hỗ trợ:

| Tiêu chí | Ý nghĩa |
|---|---|
| `organization_ids` | Chỉ định danh sách tổ chức |
| `plan_codes` | Theo gói dịch vụ |
| `status` | Theo trạng thái tổ chức (`active`, `expired`, …) |
| `roles` | Theo vai trò (`org-owner`, `org-admin`, …) |
| `user_ids` | Chỉ định người dùng |

### 8.3. Giao diện

`/platform/notifications` — tạo broadcast chọn đối tượng, theo dõi số lượng đã gửi (`platform_notification_deliveries`), và xem danh sách chiến dịch.

---

## 9. Hardening (8.8)

### 9.1. Security headers

`SecurityHeaders` middleware gắn vào mọi response HTML:

| Header | Giá trị |
|---|---|
| `Content-Security-Policy` | `default-src 'self'; script-src 'self' 'nonce-...'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'` |
| `X-Content-Type-Options` | `nosniff` |
| `X-Frame-Options` | `SAMEORIGIN` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Permissions-Policy` | `geolocation=(self), camera=(self), microphone=()` |

### 9.2. Rate limiting

Định nghĩa trong `AppServiceProvider`:

| Limiter | Phạm vi | Mặc định |
|---|---|---|
| `login` | Đăng nhập | 5 lần / phút theo IP + email |
| `api` | Toàn bộ API | 60 lần / phút |
| `reports` | Báo cáo nặng | 10 lần / phút |
| `export` | Xuất dữ liệu | 5 lần / phút |

### 9.3. Mã hóa thuộc tính nhạy cảm

`App\Support\EncryptedAttribute` — Eloquent cast tự mã hóa:

```php
protected function casts(): array
{
    return [
        'phone'   => EncryptedAttribute::class,
        'address' => EncryptedAttribute::class,
    ];
}
```

- Thuật toán: **AES-256-CBC** qua `Illuminate\Support\Facades\Crypt` (khóa lấy từ `APP_KEY`).
- Định dạng lưu trữ: `enc:{base64}` — tiền tố cho phép **tương thích ngược** với dữ liệu cũ dạng plaintext (đọc được, nhưng ghi mới sẽ mã hóa).

Áp dụng cho: `OrganizationMember.phone`, `OrganizationMember.address`, `User.phone`, `Organization.tax_code`.

### 9.4. Audit log mở rộng

`LogActivity` middleware ghi `activity_logs` cho mọi request ghi (POST/PUT/PATCH/DELETE) thành công:

| Trường metadata | Ý nghĩa |
|---|---|
| `status` | HTTP status |
| `route` | Tên route |
| `method` | Phương thức HTTP |
| `duration_ms` | Thời gian xử lý |
| `slow` | `true` nếu ≥ 1500 ms |

Hành động mặc định theo phương thức: `POST → create`, `PUT/PATCH → update`, `DELETE → delete`. Ghi đè bằng middleware `activity:{action}`.

Lỗi ghi log **không** làm hỏng request chính (bọc `try/catch` + `report()`).

### 9.5. Ẩn stack trace

`bootstrap/app.php` đăng ký render closure cho mọi `Throwable`:

- Ngoài `APP_DEBUG=false`, response lỗi **không bao giờ** chứa stack trace / đường dẫn file / thông tin nội bộ.
- Sinh mã tra cứu ngẫu nhiên (`Str::uuid()`) hiển thị cho người dùng.
- Chi tiết lỗi đầy đủ được ghi vào log nội bộ kèm mã tra cứu.

---

## 10. Job bảo trì (8.9)

### 10.1. `ProcessSubscriptionExpiryJob` — 02:00 hằng ngày

1. Quét các thuê bao `active`.
2. Gửi cảnh báo theo mốc 7 / 3 / 1 ngày (có chống trùng).
3. Tự khoá tổ chức quá hạn (sau thời gian ân hạn).

### 10.2. `RunMaintenanceJob` — 03:00 hằng ngày

| Việc | Chi tiết |
|---|---|
| Dọn ảnh sinh trắc học | Xoá `face_templates.image_ref` cũ hơn **30 ngày** (chỉ xoá file trong `biometrics/`) |
| Dọn lượt đăng ký mồ côi | Xoá `face_enrollments` không thành công & không còn template |
| Cắt log đăng nhập | Xoá `user_login_attempts` cũ hơn **180 ngày** |
| Cắt nhật ký hoạt động | Xoá `activity_logs` cũ hơn **365 ngày** |
| **Tách bảng log theo tháng** | `LogPartitioner` chuyển dữ liệu tháng đã kết thúc sang `activity_logs_YYYY_MM`, dọn bảng gốc, xoá bảng partition quá **12 tháng** |
| Đánh dấu hóa đơn quá hạn | `invoices` → `overdue` |
| Quét thuê bao | Gọi `SubscriptionLifecycleService::processAll()` |
| Đối soát bộ đếm quota | Đồng bộ Redis ↔ DB; **tính lại** `members_count` từ bảng `organization_members` |

### 10.3. Tách bảng log theo tháng (`LogPartitioner`)

Bảng `activity_logs` liên tục tăng kích thước → làm chậm truy vấn & backup.
`LogPartitioner` giải quyết bằng cách **chuyển dữ liệu theo tháng** sang các bảng vật lý riêng:

```
activity_logs          ← bảng "nóng": tháng hiện tại + vài tháng gần nhất
activity_logs_2026_05  ← bảng partition: dữ liệu tháng 05/2026
activity_logs_2026_04  ← bảng partition: dữ liệu tháng 04/2026
...
```

**Cơ chế mỗi lần chạy (03:00 hằng ngày):**

1. Quét các tháng **đã kết thúc** và **ngoài cửa sổ giữ lại** (`KEEP_MONTHS = 12`).
2. Nếu bảng đích chưa tồn tại → tạo với cùng cấu trúc & index:
   - MySQL/MariaDB: `CREATE TABLE activity_logs_YYYY_MM LIKE activity_logs`
   - SQLite (test): `CREATE TABLE ... AS SELECT * FROM activity_logs WHERE 0`
3. `INSERT INTO activity_logs_YYYY_MM SELECT * FROM activity_logs WHERE created_at BETWEEN ...`
4. `DELETE FROM activity_logs WHERE created_at BETWEEN ...` — dọn bảng gốc.
5. Xoá các bảng partition đã quá **12 tháng**.

**Lưu ý:**
- Tháng hiện tại **luôn** ở lại bảng gốc (không tách) để truy vấn audit gần đây nhanh.
- Nếu bảng đích đã tồn tại (lần chạy trước bị gián đoạn) → **chỉ dọn bảng gốc**, không nhân bản dữ liệu.
- Toàn bộ thao tác copy + delete nằm trong **một transaction** → không mất dữ liệu.
- Lỗi tạo/chuyển bảng được bắt và ghi log, **không** làm hỏng job bảo trì.

### 10.4. Cấu hình giữ lại

Trong `RunMaintenanceJob`:

```php
protected const BIOMETRIC_IMAGE_RETENTION_DAYS = 30;
protected const LOGIN_ATTEMPT_RETENTION_DAYS   = 180;
protected const ACTIVITY_LOG_RETENTION_DAYS    = 365;
```

---

## 11. Kiểm thử

File: `backend/tests/Feature/BillingAndSecurityTest.php` — **54 test** bao phủ toàn bộ GĐ8.

| Nhóm | Nội dung |
|---|---|
| Hạn mức | Chặn khi vượt hạn mức, tỷ lệ sử dụng, hạn mức AI riêng biệt, đối soát counter |
| Vòng đời | Cảnh báo 7/3/1 ngày, chống gửi trùng, tự khoá, gia hạn kéo dài |
| Hóa đơn | Tạo hóa đơn, ghi nhận thanh toán, đính kèm biên nhận, doanh thu theo tháng |
| Bảo mật | Whitelist IP/CIDR, khoá sau N lần sai, MFA bắt buộc, quyền xem trang cấu hình |
| Thương hiệu | Upload/xoá logo, biến CSS, mẫu thông báo tiền/hậu tố |
| Broadcast | Gửi tới tổ chức, tới vai trò, tới người dùng cụ thể |
| Hardening | CSP & security headers, rate limit, mã hóa cột nhạy cảm, audit log |
| Bảo trì | Cắt log, dọn ảnh, đối soát counter, đánh dấu hóa đơn quá hạn, tách bảng log theo tháng |
| Giao diện thuê bao | Trang quản lý thuê bao, gia hạn, tạm dừng/kích hoạt lại, trang hạn mức tổ chức |

### Chạy kiểm thử

```bash
cd backend
php artisan test --filter=BillingAndSecurityTest   # 54 test của GĐ8
php artisan test                                     # toàn bộ: 229 test
vendor/bin/phpstan analyse --memory-limit=1G       # phân tích tĩnh (level max)
vendor/bin/pint --test                             # kiểm tra định dạng
```

> **Lưu ý môi trường**: các test upload file dùng `UploadedFile::fake()->create()` (không dùng `->image()`) vì extension **GD** có thể không được cài đặt trên máy chạy CI.

---

## 12. Checklist triển khai

- [ ] Đặt `APP_KEY` (sinh bằng `php artisan key:generate`) — bắt buộc cho mã hóa AES-256-CBC.
- [ ] Đặt `APP_DEBUG=false` trong production.
- [ ] Cấu hình `MAIL_*` để gửi email cảnh báo hết hạn.
- [ ] Đảm bảo Redis khả dụng cho rate limiter & cache bộ đếm quota.
- [ ] Đăng ký cron: `php artisan schedule:run` mỗi phút.
- [ ] Kiểm tra CSP không chặn CDN/icon/font bên thứ ba (nếu dùng, thêm vào `script-src`/`style-src`).
- [ ] Thiết lập backup DB định kỳ trước khi bật job bảo trì (job có th�� xoá dữ liệu theo chính sách lưu giữ).
- [ ] Cấu hình `ip_whitelist` cẩn thận — tổ chức bị chặn sẽ không đăng nhập được.
