# Smart Attendance Platform — Thiết kế cơ sở dữ liệu

> Quy ước chung:
> - Engine: **MySQL 8.0**, charset `utf8mb4_0900_ai_ci`, collation `utf8mb4_0900_ai_ci`.
> - Khóa chính: `BIGINT UNSIGNED AUTO_INCREMENT`.
> - Mọi bảng nghiệp vụ (thuộc tenant) có `organization_id BIGINT UNSIGNED NOT NULL` + index bắt đầu bằng `organization_id`.
> - Timestamps: `created_at`, `updated_at` kiểu `DATETIME` (UTC). Cột ngày sinh / ngày dùng dùng `DATE`.
> - Xóa mềm: `deleted_at DATETIME NULL` (áp dụng cho bảng nghiệp vụ cần khôi phục).
> - Enum chỉ dùng cho trạng thái ổn định; nghiệp vụ linh hoạt dùng bảng tra cứu.
> - Tiền tệ: `DECIMAL(15,2)` + `currency CHAR(3)`.

## 1. Danh mục bảng

### 1.1. Nhóm nền tảng (không có `organization_id`)

| Bảng | Mô tả |
|---|---|
| `users` | Tài khoản đăng nhập dùng chung cho mọi vai trò |
| `password_reset_tokens`, `sessions` | Hạ tầng Laravel |
| `roles`, `permissions`, `permission_role` | RBAC nền tảng (Super Admin) |
| `organizations` | Tổ chức khách hàng |
| `plans` | Gói dịch vụ |
| `plan_features` | Tính năng/giới hạn của gói |
| `subscriptions` | Quan hệ tổ chức ↔ gói, thời hạn, hạn mức |
| `subscription_usages` | Bộ đếm hiện tại so với hạn mức |
| `invoices` | Hóa đơn thuê bao (thanh toán thủ công) |
| `invoice_items` | Dòng hóa đơn |
| `invoice_evidence` | Biên nhận thanh toán (file private) — GĐ8 |
| `platform_notifications` | Thông báo toàn hệ thống |
| `platform_notification_deliveries` | Theo dõi phân phối broadcast — GĐ8 |
| `user_login_attempts` | Nhật ký thử đăng nhập (append-only) — GĐ8 |
| `activity_logs` | Nhật ký hoạt động toàn hệ thống |

### 1.2. Nhóm tổ chức

| Bảng | Mô tả |
|---|---|
| `organization_profiles` | Hồ sơ mở rộng (logo, địa chỉ, mã số thuế, múi giờ, ngôn ngữ) |
| `organization_settings` | Cấu hình dạng key-value (JSON) |
| `departments` | Cây phòng ban/khoa/bộ môn (tự tham chiếu) |
| `organization_members` | Thành viên (sinh viên/học viên/giảng viên/nhân viên) |
| `organization_member_roles` | Gán vai trò RBAC cho thành viên |
| `courses` | Khóa học / môn học (danh mục của tổ chức) |
| `classes` | Lớp học do tổ chức tạo (có `homeroom_teacher_id` = giáo viên chủ nhiệm) |
| `class_members` | Thành viên thuộc lớp |
| `teaching_assignments` | Phân công giảng viên dạy lớp |
| `teaching_courses` | Khóa học do giảng viên quản lý (gom sinh viên từ nhiều lớp) |
| `teaching_course_members` | Sinh viên trong khóa học (kèm `source_class_id` = lớp gốc) |

### 1.3. Nhóm điểm danh

| Bảng | Mô tả |
|---|---|
| `attendance_methods` | Cấu hình phương thức điểm danh của tổ chức |
| `attendance_sessions` | Phiên điểm danh |
| `attendance_records` | Kết quả điểm danh của từng thành viên |
| `attendance_record_logs` | Lịch sử thay đổi trạng thái một kết quả |
| `qr_tokens` | Token QR đã phát hành (nonce, chữ ký, hạn) |
| `location_checks` | Kết quả kiểm tra GPS |
| `face_templates` | Vector đặc trưng khuôn mặt (mã hóa) |
| `face_enrollments` | Lịch sử đăng ký / cập nhật khuôn mặt |
| `biometric_access_logs` | Log truy cập dữ liệu sinh trắc học |
| `adjustment_requests` | Yêu cầu điều chỉnh kết quả |
| `adjustment_attachments` | Bằng chứng kèm theo |
| `member_invitations` | Mã mời thành viên tự đặt mật khẩu (GĐ6) |

### 1.4. Nhóm báo cáo & thông báo

| Bảng | Mô tả |
|---|---|
| `report_snapshots` | Ảnh chụp số liệu báo cáo đã tính |
| `export_jobs` | Job xuất Excel |
| `notifications` | Thông báo trong ứng dụng (thuộc tenant) |
| `notification_templates` | Mẫu thông báo |

## 2. Sơ đồ quan hệ (ERD)

```mermaid
erDiagram
    users ||--o{ organizations : "quản lý bởi"
    organizations ||--o{ organization_profiles : "1-1"
    organizations ||--o{ organization_settings : "1-1"
    organizations ||--o{ departments : "cây đơn vị"
    departments ||--o{ departments : "cha-con"
    organizations ||--o{ organization_members : "thành viên"
    organization_members ||--o{ organization_member_roles : "gán quyền"
    organization_members ||--o{ class_members : "lớp"
    classes ||--o{ class_members : "lớp"
    departments ||--o{ classes : "thuộc khoa"
    organization_members ||--o{ classes : "giáo viên chủ nhiệm"
    classes ||--o{ teaching_assignments : "giảng viên"
    organization_members ||--o{ teaching_assignments : "giảng viên"
    organizations ||--o{ attendance_methods : "phương thức"
    classes ||--o{ attendance_sessions : "phiên"
    attendance_sessions ||--o{ attendance_records : "kết quả"
    organization_members ||--o{ attendance_records : "thành viên"
    attendance_records ||--o{ attendance_record_logs : "lịch sử"
    attendance_sessions ||--o{ qr_tokens : "token QR"
    attendance_records ||--o{ location_checks : "kiểm tra GPS"
    organization_members ||--o{ face_templates : "template mặt"
    organization_members ||--o{ face_enrollments : "lịch sử đăng ký"
    attendance_records ||--o{ adjustment_requests : "yêu cầu sửa"
    adjustment_requests ||--o{ adjustment_attachments : "bằng chứng"
    organization_members ||--o{ member_invitations : "mã mời"
    plans ||--o{ subscriptions : "gói"
    organizations ||--o{ subscriptions : "thuê bao"
    subscriptions ||--o{ subscription_usages : "hạn mức"
    subscriptions ||--o{ invoices : "hóa đơn"
    invoices ||--o{ invoice_items : "dòng"
    organizations ||--o{ notifications : "thông báo"
    organizations ||--o{ activity_logs : "nhật ký"
```

## 3. Định nghĩa bảng cốt lõi

### 3.1. `organizations`

```sql
CREATE TABLE organizations (
  id              BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  name            VARCHAR(200) NOT NULL,
  slug            VARCHAR(120) NOT NULL,
  type            ENUM('university','college','school','training_center','company','other') NOT NULL DEFAULT 'other',
  status          ENUM('pending','active','suspended','expired','cancelled') NOT NULL DEFAULT 'pending',
  owner_user_id   BIGINT UNSIGNED NULL,
  contact_email   VARCHAR(190) NOT NULL,
  contact_phone   VARCHAR(30) NULL,
  address         TEXT NULL,
  tax_code        VARCHAR(50) NULL,
  timezone        VARCHAR(64) NOT NULL DEFAULT 'Asia/Ho_Chi_Minh',
  locale          VARCHAR(10) NOT NULL DEFAULT 'vi',
  logo_path       VARCHAR(255) NULL,
  custom_domain   VARCHAR(190) NULL,
  settings_json   JSON NULL,
  approved_at     DATETIME NULL,
  activated_at    DATETIME NULL,
  -- GĐ8: cấu hình bảo mật của tổ chức
  mfa_required    TINYINT(1) NOT NULL DEFAULT 0,
  ip_whitelist    JSON NULL,               -- ["203.0.113.10", "198.51.100.0/24"]
  max_login_sessions   INT NULL,
  max_failed_logins    INT NOT NULL DEFAULT 5,
  lockout_minutes      INT NOT NULL DEFAULT 15,
  created_at      DATETIME NOT NULL,
  updated_at      DATETIME NOT NULL,
  deleted_at      DATETIME NULL,
  UNIQUE KEY uq_org_slug (slug),
  UNIQUE KEY uq_org_domain (custom_domain),
  KEY idx_org_status (status),
  KEY idx_org_created (created_at),
  CONSTRAINT fk_org_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
```

### 3.2. `organization_members`

```sql
CREATE TABLE organization_members (
  id               BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  organization_id  BIGINT UNSIGNED NOT NULL,
  user_id          BIGINT UNSIGNED NOT NULL,
  member_code      VARCHAR(50) NOT NULL,          -- mã sinh viên / nhân viên
  full_name        VARCHAR(190) NOT NULL,
  email            VARCHAR(190) NULL,
  phone            VARCHAR(30) NULL,
  member_type      ENUM('student','trainee','lecturer','employee','manager','other') NOT NULL DEFAULT 'student',
  department_id    BIGINT UNSIGNED NULL,
  status           ENUM('invited','active','suspended','graduated','resigned') NOT NULL DEFAULT 'active',
  joined_at        DATE NULL,
  dob              DATE NULL,
  gender           ENUM('male','female','other','unknown') NOT NULL DEFAULT 'unknown',
  address          VARCHAR(255) NULL,
  avatar_path      VARCHAR(255) NULL,
  face_enrolled_at DATETIME NULL,                 -- mốc đăng ký mặt gần nhất
  face_status      ENUM('none','pending','enrolled','rejected') NOT NULL DEFAULT 'none',
  metadata_json    JSON NULL,
  created_at       DATETIME NOT NULL,
  updated_at       DATETIME NOT NULL,
  deleted_at       DATETIME NULL,
  UNIQUE KEY uq_member_org_code (organization_id, member_code),
  UNIQUE KEY uq_member_org_user (organization_id, user_id),
  KEY idx_member_org_dept (organization_id, department_id),
  KEY idx_member_org_status (organization_id, status),
  KEY idx_member_org_type (organization_id, member_type),
  KEY idx_member_name (organization_id, full_name),
  CONSTRAINT fk_member_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
  CONSTRAINT fk_member_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_member_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB;
```

### 3.3. `departments` (cây phân cấp)

```sql
CREATE TABLE departments (
  id              BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  organization_id BIGINT UNSIGNED NOT NULL,
  parent_id       BIGINT UNSIGNED NULL,
  code            VARCHAR(50) NOT NULL,
  name            VARCHAR(190) NOT NULL,
  type            ENUM('faculty','department','division','team') NOT NULL DEFAULT 'department',
  leader_member_id BIGINT UNSIGNED NULL,
  sort_order      INT NOT NULL DEFAULT 0,
  created_at      DATETIME NOT NULL,
  updated_at      DATETIME NOT NULL,
  deleted_at      DATETIME NULL,
  UNIQUE KEY uq_dept_org_code (organization_id, code),
  KEY idx_dept_org_parent (organization_id, parent_id),
  CONSTRAINT fk_dept_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
  CONSTRAINT fk_dept_parent FOREIGN KEY (parent_id) REFERENCES departments(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 3.4. `attendance_methods` (cấu hình phương thức theo tổ chức)

```sql
CREATE TABLE attendance_methods (
  id               BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  organization_id  BIGINT UNSIGNED NOT NULL,
  method           ENUM('qr','face','gps','manual') NOT NULL,
  is_enabled       TINYINT(1) NOT NULL DEFAULT 0,
  is_default       TINYINT(1) NOT NULL DEFAULT 0,
  config_json      JSON NULL,   -- mặc định: qr_ttl, radius_m, threshold, max_attempts...
  created_at       DATETIME NOT NULL,
  updated_at       DATETIME NOT NULL,
  UNIQUE KEY uq_method_org (organization_id, method),
  CONSTRAINT fk_method_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 3.5. `attendance_sessions`

```sql
CREATE TABLE attendance_sessions (
  id                 BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  organization_id    BIGINT UNSIGNED NOT NULL,
  class_id           BIGINT UNSIGNED NULL,
  session_code       VARCHAR(12) NOT NULL,          -- mã ngắn hiển thị cho giảng viên
  title              VARCHAR(190) NOT NULL,
  session_date       DATE NOT NULL,
  start_time         DATETIME NOT NULL,
  end_time           DATETIME NULL,
  late_after_minutes INT NOT NULL DEFAULT 10,
  allowed_methods    SET('qr','face','gps','manual') NOT NULL DEFAULT 'qr,face',
  require_face       TINYINT(1) NOT NULL DEFAULT 0,
  require_gps        TINYINT(1) NOT NULL DEFAULT 0,
  gps_radius_m       INT NOT NULL DEFAULT 150,
  qr_ttl_seconds     INT NOT NULL DEFAULT 30,
  status             ENUM('scheduled','open','closed','cancelled') NOT NULL DEFAULT 'scheduled',
  created_by         BIGINT UNSIGNED NOT NULL,      -- organization_members.id
  closed_at          DATETIME NULL,
  created_at         DATETIME NOT NULL,
  updated_at         DATETIME NOT NULL,
  deleted_at         DATETIME NULL,
  UNIQUE KEY uq_session_org_code (organization_id, session_code),
  KEY idx_session_org_class (organization_id, class_id),
  KEY idx_session_org_date (organization_id, session_date),
  KEY idx_session_org_status (organization_id, status),
  CONSTRAINT fk_session_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
  CONSTRAINT fk_session_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE SET NULL
) ENGINE=InnoDB;
```

### 3.6. `attendance_records`

```sql
CREATE TABLE attendance_records (
  id                BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  organization_id   BIGINT UNSIGNED NOT NULL,
  session_id        BIGINT UNSIGNED NOT NULL,
  member_id         BIGINT UNSIGNED NOT NULL,
  status            ENUM('present','late','absent','excused','pending') NOT NULL DEFAULT 'pending',
  method            ENUM('qr','face','gps','manual') NULL,
  face_similarity   DECIMAL(5,4) NULL,             -- 0.0000 - 1.0000
  liveness_passed   TINYINT(1) NULL,
  distance_m        INT NULL,
  checked_in_at     DATETIME NULL,
  source            ENUM('self','instructor','auto','adjustment') NOT NULL DEFAULT 'self',
  note              VARCHAR(500) NULL,
  created_at        DATETIME NOT NULL,
  updated_at        DATETIME NOT NULL,
  UNIQUE KEY uq_record_session_member (session_id, member_id),
  KEY idx_record_org_status (organization_id, status),
  KEY idx_record_org_session (organization_id, session_id),
  KEY idx_record_member (organization_id, member_id, session_id),
  KEY idx_record_checkedin (organization_id, checked_in_at),
  CONSTRAINT fk_record_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
  CONSTRAINT fk_record_session FOREIGN KEY (session_id) REFERENCES attendance_sessions(id) ON DELETE CASCADE,
  CONSTRAINT fk_record_member FOREIGN KEY (member_id) REFERENCES organization_members(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 3.7. `qr_tokens`

```sql
CREATE TABLE qr_tokens (
  id              BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  organization_id BIGINT UNSIGNED NOT NULL,
  session_id      BIGINT UNSIGNED NOT NULL,
  nonce           CHAR(32) NOT NULL,
  payload         TEXT NOT NULL,        -- base64url: {org, session, issued_at, exp, nonce}
  signature       CHAR(64) NOT NULL,     -- HMAC-SHA256 hex
  issued_at       DATETIME NOT NULL,
  expires_at      DATETIME NOT NULL,
  used_at         DATETIME NULL,        -- set khi member quét lần đầu
  used_by_member  BIGINT UNSIGNED NULL,
  created_at      DATETIME NOT NULL,
  UNIQUE KEY uq_qr_nonce (organization_id, nonce),
  KEY idx_qr_session (organization_id, session_id, expires_at),
  CONSTRAINT fk_qr_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
  CONSTRAINT fk_qr_session FOREIGN KEY (session_id) REFERENCES attendance_sessions(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Redis giữ nonce đã dùng (TTL = hạn token) như lớp chống phát lại tức thời; bảng này là nguồn lịch sử đối soát.

### 3.8. `face_templates` (bảo mật sinh trắc học)

```sql
CREATE TABLE face_templates (
  id               BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  organization_id  BIGINT UNSIGNED NOT NULL,
  member_id        BIGINT UNSIGNED NOT NULL,
  model_name       VARCHAR(50) NOT NULL DEFAULT 'buffalo_l',
  embedding        BLOB NOT NULL,               -- AES-256-GCM, IV + tag + ciphertext
  embedding_size   SMALLINT UNSIGNED NOT NULL,
  image_ref        VARCHAR(255) NULL,           -- ảnh tham chiếu đã mã hóa, tự xóa sau 30 ngày
  quality_score    DECIMAL(5,4) NULL,
  liveness_passed  TINYINT(1) NOT NULL DEFAULT 0,
  version          INT UNSIGNED NOT NULL DEFAULT 1,
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  created_at       DATETIME NOT NULL,
  updated_at       DATETIME NOT NULL,
  deleted_at       DATETIME NULL,
  KEY idx_face_org_member (organization_id, member_id, is_active),
  CONSTRAINT fk_face_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
  CONSTRAINT fk_face_member FOREIGN KEY (member_id) REFERENCES organization_members(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Không có `organization_id` cho AI service: AI chỉ nhận embedding đã trích xuất hoặc ảnh qua HTTP và trả kết quả, không đọc DB.

### 3.9. `adjustment_requests`

```sql
CREATE TABLE adjustment_requests (
  id              BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  organization_id BIGINT UNSIGNED NOT NULL,
  record_id       BIGINT UNSIGNED NOT NULL,
  member_id       BIGINT UNSIGNED NOT NULL,
  requested_status ENUM('present','late','absent','excused') NOT NULL,
  final_status    ENUM('present','late','absent','excused') NULL,   -- Mô hình trường học: trạng thái giáo viên chốt
  current_status  ENUM('present','late','absent','excused') NULL,   -- GĐ6: trạng thái tại lúc gửi
  reason          TEXT NOT NULL,
  status          ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  reviewer_id     BIGINT UNSIGNED NULL,
  review_note     TEXT NULL,
  reviewed_at     DATETIME NULL,
  created_at      DATETIME NOT NULL,
  updated_at      DATETIME NOT NULL,
  KEY idx_adj_org_status (organization_id, status),
  KEY idx_adj_member (organization_id, member_id),
  CONSTRAINT fk_adj_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
  CONSTRAINT fk_adj_record FOREIGN KEY (record_id) REFERENCES attendance_records(id) ON DELETE CASCADE,
  CONSTRAINT fk_adj_member FOREIGN KEY (member_id) REFERENCES organization_members(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

`current_status` lưu trạng thái điểm danh tại thời điểm thành viên gửi yêu cầu — người
duyệt thấy ngay sự khác biệt so với trạng thái đề xuất.

`final_status` lưu trạng thái **thực sự được áp dụng** sau khi duyệt. Nếu
`final_status` khác `requested_status` → giáo viên đã **điều chỉnh** đề xuất của học
sinh. Khi duyệt đúng đề xuất, `final_status = requested_status`.

### 3.9.0. `teaching_assignments` (mô hình trường học)

```sql
CREATE TABLE teaching_assignments (
  id              BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  organization_id BIGINT UNSIGNED NOT NULL,
  class_id        BIGINT UNSIGNED NOT NULL,
  member_id       BIGINT UNSIGNED NOT NULL,
  starts_on       DATE NULL,
  ends_on         DATE NULL,
  created_at      DATETIME NOT NULL,
  updated_at      DATETIME NOT NULL,
  UNIQUE KEY uniq_teaching_class_member (class_id, member_id),
  KEY idx_teaching_org_member (organization_id, member_id),
  CONSTRAINT fk_teaching_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
  CONSTRAINT fk_teaching_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
  CONSTRAINT fk_teaching_member FOREIGN KEY (member_id) REFERENCES organization_members(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Nguồn sự thật cho "giáo viên này phụ trách lớp này". Dùng để giới hạn phạm vi duyệt
yêu cầu điều chỉnh, dựng màn hình *"Lớp của tôi"* và gửi thông báo cho đúng người.
Được đồng bộ tự động với `class_members.role = 'lecturer'` khi gán/huỷ giáo viên khỏi lớp.

### 3.9.1. `adjustment_attachments`

```sql
CREATE TABLE adjustment_attachments (
  id                   BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  organization_id      BIGINT UNSIGNED NOT NULL,   -- GĐ6: bắt buộc (BaseTenantModel)
  adjustment_request_id BIGINT UNSIGNED NOT NULL,
  path                 VARCHAR(255) NOT NULL,      -- disk private
  original_name        VARCHAR(190) NULL,          -- GĐ6: tên tệp gốc khi tải lên
  mime_type            VARCHAR(100) NULL,
  size_bytes           BIGINT UNSIGNED NULL,
  created_at           DATETIME NOT NULL,
  updated_at           DATETIME NOT NULL,
  KEY idx_adj_attach_org_request (organization_id, adjustment_request_id),
  CONSTRAINT fk_adj_attach_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
  CONSTRAINT fk_adj_attach_req FOREIGN KEY (adjustment_request_id) REFERENCES adjustment_requests(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Bằng chứng nằm trên disk **private** (`local`), đường dẫn
`adjustments/{organization_id}/{adjustment_request_id}/{file}` — không public, không
truy cập được bằng URL trực tiếp.

### 3.9.2. `member_invitations` (GĐ6)

```sql
CREATE TABLE member_invitations (
  id              BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  organization_id BIGINT UNSIGNED NOT NULL,
  member_id       BIGINT UNSIGNED NOT NULL,
  created_by      BIGINT UNSIGNED NULL,
  code            VARCHAR(24) NOT NULL,            -- mã 11 ký tự
  email           VARCHAR(190) NULL,
  status          ENUM('pending','accepted','revoked','expired') NOT NULL DEFAULT 'pending',
  expires_at      DATETIME NULL,
  accepted_at     DATETIME NULL,
  accepted_ip     VARCHAR(45) NULL,
  created_at      DATETIME NOT NULL,
  updated_at      DATETIME NOT NULL,
  deleted_at      DATETIME NULL,
  UNIQUE KEY uq_invitation_code (code),
  KEY idx_invite_org_status (organization_id, status),
  KEY idx_invite_org_member (organization_id, member_id),
  CONSTRAINT fk_invite_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
  CONSTRAINT fk_invite_member FOREIGN KEY (member_id) REFERENCES organization_members(id) ON DELETE CASCADE,
  CONSTRAINT fk_invite_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
```

### 3.10. `plans` / `subscriptions` / `subscription_usages`

```sql
CREATE TABLE plans (
  id                BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  code              VARCHAR(50) NOT NULL,
  name              VARCHAR(150) NOT NULL,
  description       TEXT NULL,
  price             DECIMAL(15,2) NOT NULL DEFAULT 0,
  currency          CHAR(3) NOT NULL DEFAULT 'VND',
  billing_period    ENUM('monthly','quarterly','yearly','lifetime') NOT NULL DEFAULT 'yearly',
  duration_days     INT NOT NULL DEFAULT 365,
  max_members       INT NULL,
  max_sessions_per_month INT NULL,
  max_attempts_per_month BIGINT NULL,
  features_json     JSON NULL,
  is_active         TINYINT(1) NOT NULL DEFAULT 1,
  created_at        DATETIME NOT NULL,
  updated_at        DATETIME NOT NULL,
  UNIQUE KEY uq_plan_code (code)
) ENGINE=InnoDB;

CREATE TABLE subscriptions (
  id               BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  organization_id  BIGINT UNSIGNED NOT NULL,
  plan_id          BIGINT UNSIGNED NOT NULL,
  status           ENUM('pending','active','expired','cancelled','suspended') NOT NULL DEFAULT 'pending',
  starts_at        DATE NOT NULL,
  ends_at          DATE NOT NULL,
  auto_renew       TINYINT(1) NOT NULL DEFAULT 0,
  auto_renew_days  INT NOT NULL DEFAULT 30,
  cancelled_at     DATETIME NULL,
  created_at       DATETIME NOT NULL,
  updated_at       DATETIME NOT NULL,
  UNIQUE KEY uq_sub_active (organization_id, status, ends_at),
  KEY idx_sub_org (organization_id),
  KEY idx_sub_expiry (status, ends_at),
  CONSTRAINT fk_sub_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
  CONSTRAINT fk_sub_plan FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE subscription_usages (
  id                    BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  organization_id       BIGINT UNSIGNED NOT NULL,
  subscription_id       BIGINT UNSIGNED NOT NULL,
  period_year           SMALLINT UNSIGNED NOT NULL,
  period_month          TINYINT UNSIGNED NOT NULL,
  members_count         INT NOT NULL DEFAULT 0,
  sessions_count        INT NOT NULL DEFAULT 0,
  attempts_count        BIGINT NOT NULL DEFAULT 0,
  ai_recognitions_count BIGINT NOT NULL DEFAULT 0,
  updated_at            DATETIME NOT NULL,
  UNIQUE KEY uq_usage_period (subscription_id, period_year, period_month),
  KEY idx_usage_org (organization_id),
  CONSTRAINT fk_usage_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 3.11. `invoices` (thanh toán thủ công)

```sql
CREATE TABLE invoices (
  id               BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  organization_id  BIGINT UNSIGNED NOT NULL,
  subscription_id  BIGINT UNSIGNED NULL,
  invoice_no       VARCHAR(40) NOT NULL,
  period_start     DATE NULL,
  period_end       DATE NULL,
  amount           DECIMAL(15,2) NOT NULL DEFAULT 0,
  discount         DECIMAL(15,2) NOT NULL DEFAULT 0,
  tax_amount       DECIMAL(15,2) NOT NULL DEFAULT 0,
  total            DECIMAL(15,2) NOT NULL DEFAULT 0,
  currency         CHAR(3) NOT NULL DEFAULT 'VND',
  payment_method   ENUM('bank_transfer','cash','other') NOT NULL DEFAULT 'bank_transfer',
  payment_status   ENUM('draft','issued','paid','overdue','cancelled','refunded') NOT NULL DEFAULT 'draft',
  paid_at          DATETIME NULL,
  issued_at        DATETIME NULL,
  due_at           DATE NULL,
  reference_code   VARCHAR(100) NULL,   -- mã chuyển khoản / biên nhận
  evidence_path    VARCHAR(255) NULL,   -- ảnh biên nhận
  note             TEXT NULL,
  created_by       BIGINT UNSIGNED NULL,
  created_at       DATETIME NOT NULL,
  updated_at       DATETIME NOT NULL,
  UNIQUE KEY uq_invoice_no (invoice_no),
  KEY idx_inv_org_status (organization_id, payment_status),
  KEY idx_inv_due (payment_status, due_at),
  CONSTRAINT fk_inv_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 3.11.1. `invoice_evidence` (GĐ8)

Bảng phụ lưu biên nhận thanh toán (nhiều file cho mỗi hóa đơn). File được đặt trên disk `local` (private), bảng chỉ giữ metadata.

```sql
CREATE TABLE invoice_evidence (
  id               BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  invoice_id       BIGINT UNSIGNED NOT NULL,
  path             VARCHAR(255) NOT NULL,   -- invoices/{invoice_id}/{hash}.{ext}
  original_name    VARCHAR(255) NULL,
  mime_type        VARCHAR(120) NULL,
  size_bytes       BIGINT UNSIGNED NULL,
  uploaded_by      BIGINT UNSIGNED NULL,
  created_at       DATETIME NULL,
  updated_at       DATETIME NULL,
  KEY idx_evidence_invoice (invoice_id),
  CONSTRAINT fk_evidence_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 3.11.2. `user_login_attempts` (GĐ8)

Nhật ký append-only mọi lần thử đăng nhập (dùng cho khoá sau N lần sai). **Không** có `updated_at`.

```sql
CREATE TABLE user_login_attempts (
  id               BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  organization_id  BIGINT UNSIGNED NULL,
  user_id          BIGINT UNSIGNED NULL,
  email            VARCHAR(190) NOT NULL,
  ip_address       VARCHAR(45) NULL,
  user_agent       VARCHAR(255) NULL,
  result           ENUM('success','failure','locked','blocked_ip') NOT NULL DEFAULT 'failure',
  created_at       DATETIME NULL,
  KEY idx_attempt_email (email, created_at),
  KEY idx_attempt_org_time (organization_id, created_at)
) ENGINE=InnoDB;
```

### 3.11.3. `platform_notifications` / `platform_notification_deliveries` (GĐ8)

```sql
CREATE TABLE platform_notifications (
  id               BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  title            VARCHAR(190) NOT NULL,
  body             TEXT NOT NULL,
  severity         ENUM('info','warning','critical') NOT NULL DEFAULT 'info',
  action_url       VARCHAR(255) NULL,
  audience_json    JSON NULL,               -- đối tượng nhận: org_ids / plan_codes / roles / user_ids
  sent_at          DATETIME NULL,
  created_by       BIGINT UNSIGNED NULL,
  created_at       DATETIME NULL,
  updated_at       DATETIME NULL
) ENGINE=InnoDB;

CREATE TABLE platform_notification_deliveries (
  id                       BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  platform_notification_id BIGINT UNSIGNED NOT NULL,
  organization_id          BIGINT UNSIGNED NOT NULL,
  user_id                  BIGINT UNSIGNED NULL,
  channel                  ENUM('in_app','email') NOT NULL DEFAULT 'in_app',
  delivered_at             DATETIME NULL,
  read_at                  DATETIME NULL,
  KEY idx_delivery_notification (platform_notification_id),
  KEY idx_delivery_org (organization_id),
  UNIQUE KEY uq_delivery (platform_notification_id, user_id, channel)
) ENGINE=InnoDB;
```

### 3.12. `activity_logs`

```sql
CREATE TABLE activity_logs (
  id               BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  organization_id  BIGINT UNSIGNED NULL,   -- NULL = hành động phạm vi nền tảng
  actor_type       ENUM('user','member','system','api') NOT NULL,
  actor_id         BIGINT UNSIGNED NULL,
  action           VARCHAR(100) NOT NULL,   -- ví dụ: attendance.manual_override
  subject_type     VARCHAR(80) NULL,
  subject_id       BIGINT UNSIGNED NULL,
  description      VARCHAR(500) NULL,
  ip_address       VARCHAR(45) NULL,
  user_agent       VARCHAR(255) NULL,
  metadata_json    JSON NULL,
  created_at       DATETIME NOT NULL,
  KEY idx_log_org_time (organization_id, created_at),
  KEY idx_log_actor (actor_type, actor_id),
  KEY idx_log_action (action, created_at)
) ENGINE=InnoDB;
```

> Khi số dòng vượt ~5 triệu, tách theo tháng: `activity_logs_2026_11` (Laravel partition hoặc bảng riêng + job dọn dữ liệu).

### 3.13. Các bảng RBAC trong tenant

```sql
CREATE TABLE roles (
  id              BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  organization_id BIGINT UNSIGNED NOT NULL,
  name            VARCHAR(100) NOT NULL,
  slug            VARCHAR(100) NOT NULL,
  description     VARCHAR(255) NULL,
  is_system       TINYINT(1) NOT NULL DEFAULT 0,  -- role mặc định không sửa/xóa
  hierarchy_level INT NOT NULL DEFAULT 0,        -- số lớp quyền cha
  created_at      DATETIME NOT NULL,
  updated_at      DATETIME NOT NULL,
  UNIQUE KEY uq_role_org_slug (organization_id, slug),
  CONSTRAINT fk_role_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE permissions (
  id          BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  name        VARCHAR(120) NOT NULL,
  module      VARCHAR(60) NOT NULL,      -- attendance, members, classes, reports...
  description VARCHAR(255) NULL,
  created_at  DATETIME NOT NULL,
  UNIQUE KEY uq_perm_name (name)
) ENGINE=InnoDB;

CREATE TABLE role_permission (
  role_id       BIGINT UNSIGNED NOT NULL,
  permission_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
  CONSTRAINT fk_rp_perm FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE organization_member_roles (
  member_id  BIGINT UNSIGNED NOT NULL,
  role_id    BIGINT UNSIGNED NOT NULL,
  granted_at DATETIME NOT NULL,
  granted_by BIGINT UNSIGNED NULL,
  PRIMARY KEY (member_id, role_id),
  CONSTRAINT fk_omr_member FOREIGN KEY (member_id) REFERENCES organization_members(id) ON DELETE CASCADE,
  CONSTRAINT fk_omr_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

## 4. Chính sách index

| Bảng | Index quan trọng | Phục vụ truy vấn |
|---|---|---|
| `attendance_records` | `(organization_id, session_id)`, `(organization_id, status)`, `(organization_id, member_id, session_id)`, **(organization_id, checked_in_at)**, **(organization_id, status, checked_in_at)**, **(organization_id, method, checked_in_at)** | Báo cáo phiên, tổng hợp chuyên cần, lịch sử cá nhân, báo cáo theo ngày/trạng thái/phương thức |
| `attendance_sessions` | `(organization_id, session_date)`, `(organization_id, class_id, session_date)`, **(organization_id, session_date, status)** | Báo cáo theo ngày, theo lớp, tổng số phiên theo kỳ |
| `organization_members` | `(organization_id, department_id)`, `(organization_id, member_type)`, **(organization_id, department_id, status)** | Báo cáo theo khoa, theo loại, lọc thành viên theo đơn vị |
| `attendance_record_logs` | `(record_id, created_at)` | Truy vết thay đổi trạng thái |
| `activity_logs` | `(organization_id, created_at)` | Nhật ký theo thời gian |
| `face_templates` | `(organization_id, member_id, is_active)` | Lấy template khi nhận diện |
| `report_snapshots` | `(organization_id, report_type)` | Liệt kê ảnh chụp theo loại báo cáo |
| `export_jobs` | `(organization_id, status)` | Theo dõi trạng thái job xuất |

> Index in đậm là index **composite bổ sung ở GĐ7** (migration `2026_01_01_000720`) nhằm phục vụ
> truy vấn báo cáo: luôn lọc `organization_id` trước, rồi tới khoảng thời gian / điều kiện phụ.
> Chi tiết: [`reporting-and-export.md`](reporting-and-export.md).

Báo cáo theo thời gian dài dùng `session_date` và `checked_in_at`; tránh `LIKE '%...%'` trên `full_name` (nếu cần tìm kiếm nhanh thì bổ sung fulltext index).

## 5. Quy tắc toàn vẹn dữ liệu

1. **Tenant không rò rỉ**: mọi khóa ngoại chéo tenant phải cùng `organization_id`; kiểm tra bằng trigger hoặc test tự động.
2. **Xóa**: tổ chức bị xóa mềm → dữ liệu giữ nguyên để khôi phục; xóa cứng chỉ cho tổ chức `cancelled` quá 90 ngày và đã export dữ liệu.
3. **Cascade**: `ON DELETE CASCADE` cho bảng con thuộc tenant (member → records, templates); `SET NULL` cho tham chiếu mềm (department, class).
4. **Tính toàn vẹn số liệu**: `subscription_usages` cập nhật bằng counter atomic (`UPDATE ... SET x = x + 1`) trong cùng transaction với ghi record, đối soát bằng job hằng đêm.
5. **Tính nhất quán cuối ngày**: job `maintenance` kiểm tra `absent` mặc định cho thành viên chưa điểm danh trong phiên đã đóng.
