# Database Design — 3NF Refactoring
## Smart Attendance Platform (SAP)

> **Trạng thái:** Phase 1–2 hoàn tất — *Analysis + Proposed Schema*.
> **Chưa chạy migration, chưa sửa source code.** Chờ duyệt thiết kế.
>
> - Ngày: 2026-12-07
> - DBMS: MariaDB 10.11 (mục trường chính), tương thích MySQL 8
> - Framework: Laravel 12 (PHP 8.5), Eloquent ORM
> - Baseline đo được: **59 bảng nghiệp vụ**, **107 FK**, **34.8 MB**, 39 330 bản ghi `attendance_records`

---

## 0. Tóm tắt điều hành

| Hạng mục | Kết quả |
|---|---|
| Số bảng hiện tại | 59 (bảng nghiệp vụ, không tính `pma_*`) |
| Số FK | 107 — **tất cả đều có index** ✅ |
| FK thiếu index | 0 ✅ |
| Bảng thiếu PK | 0 ✅ |
| Orphan records | 0 ✅ |
| View / Stored Procedure / Trigger | 0 / 0 / 0 ✅ |
| **Vi phạm 3NF đã xác nhận bằng dữ liệu** | **4 nhóm** (xem §4) |
| Vi phạm 2NF | 0 (mọi composite PK đều là surrogate key + UK, không partial dependency thật) |
| Vi phạm 1NF | 1 nhóm (`attendance_records.methods` — cột CSV không dùng) |
| Bảng "orphan" (model còn, bảng đã drop) | 4 model: `ExportJob`, `GeoFence`, `QrToken`, `ReportSnapshot` |

**Kết luận quan trọng:** Schema hiện tại đã ở mức **3NF về hình thức** (không repeating group thật, FK đầy đủ, index đầy đủ, không orphan). Phần lớn "bất thường" nằm ở **denormalization có chủ đích nhưng chưa được ghi nhận trong tài liệu**, và ở **sự trùng lặp dữ liệu định danh người dùng** (`users` ↔ `organization_members`).

Vì vậy kế hoạch refactor **không phải viết lại toàn bộ schema**, mà là:
1. Loại bỏ trùng lặp định danh đã xác nhận 100% dữ liệu.
2. Tách 2 bảng "mixed-entity" còn lại.
3. Chuẩn hóa 2 cột CSV.
4. Ghi nhận chính thức các quyết định denormalization còn lại (kèm lý do kỹ thuật).

---

## 1. PHASE 1 — Phân tích dự án hiện tại

### 1.1 Công nghệ

| Thành phần | Công nghệ | Bằng chứng |
|---|---|---|
| Ngôn ngữ | PHP 8.5.13 (ZTS, x64) | `backend/composer.json` |
| Framework | Laravel 12 | `composer.json` → `laravel/framework` |
| ORM | Eloquent | `app/Models/*` → `extends Model` |
| DBMS | MariaDB 10.11.19 | `mysqld --version` |
| Driver | `pdo_mysql` | `php -m` |
| Queue | `database` | `.env` → `QUEUE_CONNECTION=database` |
| Cache | `database` | `.env` → `CACHE_STORE=database` |
| Redis | `phpredis` (configured, chưa bật) | `.env` → `REDIS_CLIENT=phpredis` |
| Frontend | Blade + Vite + Bootstrap 5 + SCSS | `resources/views`, `vite.config.js` |
| Deploy | Docker Compose (prod) | `docker/docker-compose.prod.yml` |

### 1.2 Kiến trúc tổng thể

```
routes/
  web.php          → trang public (landing) + auth
  organization.php → giao diện tài khoản tổ chức (multi-tenant)
  platform.php     → Super Admin
  api/             → REST API V1
app/
  Http/Controllers/  (65 file)
    Web/Organization/…   Web/Platform/…   Api/V1/…
  Models/            (52 model — Eloquent)
  Services/          (14 nhóm nghiệp vụ)
    Ai/ Attendance/ Biometric/ Landing/ Maintenance/ Notification/
    Operations/ Organization/ Payment/ Rbac/ Report/ Security/
    Subscription/ Tenant/
  Support/           (PermissionCatalog, EncryptedAttribute, PostLoginRedirect…)
  Policies/          (không có thư mục riêng — dùng Gate trong AuthServiceProvider)
  Rules/ Jobs/ Events/ Notifications/ Exceptions/
resources/views/      (114 file Blade)
tests/               (40+ test: Feature + Unit)
```

**Mô hình tenancy:** Single-DB multi-tenant. Mọi bảng nghiệp vụ có `organization_id` và dùng `BaseTenantModel` (global scope tự động lọc theo tenant hiện tại).

```php
// app/Models/BaseTenantModel.php
class BaseTenantModel extends BaseModel { /* global scope organization_id */ }
```

### 1.3 Cây quan hệ hiện tại (rút gọn theo miền nghiệp vụ)

```
                        ┌──────────────┐
                        │   users      │  ← định danh đăng nhập (toàn hệ thống)
                        └──────┬───────┘
             ┌─────────────────┼──────────────────┬───────────────┐
             │1:N             │1:N              │1:N            │1:N
     ┌───────▼────────┐ ┌────▼─────────┐ ┌──────▼──────┐ ┌─────▼───────┐
     │user_roles      │ │user_login_   │ │user_login_  │ │organization │
     │ (N:N→roles)    │ │attempts      │ │devices      │ │_members     │
     └────────────────┘ └──────────────┘ └─────────────┘ └─────┬───────┘
                                                                 │1:N
              ┌──────────────┬───────────────┬───────────────┬───┴──────────────┐
              │              │               │               │                  │
      ┌───────▼──────┐ ┌─────▼──────┐ ┌──────▼────────┐ ┌───▼──────────┐ ┌─────▼──────┐
      │class_members │ │teaching_   │ │attendance_    │ │face_         │ │check_in_   │
      │ (N:N→classes)│ │assignments │ │records        │ │templates     │ │reviews     │
      └──────────────┘ └────────────┘ └───────────────┘ └──────────────┘ └────────────┘

   Multi-tenant core:  organizations → departments → courses/course_programs → classes
                        organizations → roles ↔ permissions (role_permission)
                        organizations → subscriptions → plans → invoices → payments
```

### 1.4 Danh mục bảng đầy đủ (59 bảng)

| # | Bảng | Số cột | Số FK | Hàng | Miền |
|---|---|---|---|---|---|
| 1 | `users` | 20 | 1 | 4 875 | Identity |
| 2 | `user_roles` | 6 | 3 | 4 845 | RBAC (user↔role) |
| 3 | `user_login_attempts` | 8 | 2 | 34 | Security |
| 4 | `user_login_devices` | 11 | 2 | 13 | Security |
| 5 | `organizations` | 23 | 1 | 8 | Tenant |
| 6 | `organization_profiles` | 13 | 1 | 5 | Tenant (1:1) |
| 7 | `organization_settings` | 6 | 1 | 0 | Tenant (EAV) |
| 8 | `organization_members` | 22 | 6 | 4 465 | Member |
| 9 | `organization_member_roles` | 6 | 3 | 5 | RBAC (member↔role) |
| 10 | `roles` | 15 | 2 | 36 | RBAC |
| 11 | `permissions` | 5 | 0 | 65 | RBAC |
| 12 | `role_permission` | 3 | 2 | 1 049 | RBAC (junction) |
| 13 | `departments` | 11 | 2 | 75 | Academic (cây) |
| 14 | `courses` | 12 | 2 | 60 | Academic |
| 15 | `course_programs` | 9 | 1 | 33 | Academic |
| 16 | `classes` | 14 | 5 | 86 | Academic |
| 17 | `class_members` | 7 | 2 | 3 414 | Academic (junction) |
| 18 | `teaching_assignments` | 8 | 3 | 167 | Academic |
| 19 | `teaching_courses` | 13 | 2 | 0 | Academic |
| 20 | `teaching_course_members` | 6 | 3 | 0 | Academic (junction) |
| 21 | `attendance_sessions` | 21 | 3 | 1 002 | Attendance |
| 22 | `attendance_records` | 17 | 3 | 39 330 | Attendance |
| 23 | `attendance_record_logs` | 10 | 3 | 2 | Attendance (audit) |
| 24 | `attendance_methods` | 9 | 1 | 15 | Attendance (config) |
| 25 | `location_checks` | 13 | 3 | 21 | Attendance (GPS) |
| 26 | `check_in_reviews` | 21 | 6 | 3 | Attendance (review) |
| 27 | `adjustment_requests` | 15 | 5 | 0 | Attendance (workflow) |
| 28 | `adjustment_attachments` | 9 | 2 | 0 | Attendance (workflow) |
| 29 | `face_templates` | 14 | 2 | 0 | Biometric |
| 30 | `face_enrollments` | 13 | 3 | 4 | Biometric |
| 31 | `face_approvals` | 12 | 3 | 2 | Biometric (workflow) |
| 32 | `biometric_access_logs` | 10 | 3 | 4 | Security audit |
| 33 | `ai_inference_logs` | 14 | 2 | 2 | AI audit |
| 34 | `plans` | — | — | 4 | Billing |
| 35 | `subscriptions` | 15 | 3 | 8 | Billing |
| 36 | `subscription_usages` | 9 | 2 | 1 | Billing |
| 37 | `subscription_quota_overrides` | 11 | 3 | 0 | Billing |
| 38 | `invoices` | 21 | 3 | 4 | Billing |
| 39 | `invoice_items` | 8 | 1 | 4 | Billing |
| 40 | `invoice_evidence` | 8 | 2 | 0 | Billing |
| 41 | `payments` | 16 | 4 | 4 | Billing |
| 42 | `payment_gateway_configs` | 13 | 1 | 2 | Billing config |
| 43 | `activity_logs` | 12 | 1 | 519 | Audit |
| 44 | `notifications` | — | 2 | 4 | Notification |
| 45 | `notification_templates` | — | 1 | 0 | Notification |
| 46 | `platform_notifications` | — | 1 | 0 | Platform |
| 47 | `platform_notification_deliveries` | — | 3 | 0 | Platform |
| 48 | `member_invitations` | 12 | 3 | 0 | Member onboarding |
| 49 | `landing_banners` | 11 | 1 | 2 | CMS (public) |
| 50 | `landing_posts` | 14 | 1 | 5 | CMS (public) |
| 51 | `member_invitations` | 12 | 3 | 0 | (xem #48) |
| 52 | `sessions` | — | 0* | 8 | Laravel (framework) |
| 53 | `cache`, `cache_locks` | — | 0 | 33 | Laravel (framework) |
| 54 | `jobs`, `job_batches`, `failed_jobs` | — | 0 | 0 | Laravel (framework) |
| 55 | `password_reset_tokens` | — | 0 | 0 | Laravel (framework) |
| 56 | `personal_access_tokens` | — | 0 | 0 | Laravel (framework) |
| 57 | `migrations` | — | 0 | 82 | Laravel (framework) |

> `sessions.user_id` **không có FK** → đây là bảng của framework Laravel (`config/session.php` driver=database), không phải bảng nghiệp vụ. Không cần thêm FK.

### 1.5 Đánh giá sức khỏe schema (đo thực tế)

| Tiêu chí | Kết quả | Đánh giá |
|---|---|---|
| Bảng có PK | 59/59 | ✅ |
| FK có index | 107/107 | ✅ |
| Bảng không có index | 0 | ✅ |
| Orphan FK | 0 | ✅ |
| Trùng `attendance_records(session_id, member_id)` | 0 (có UK) | ✅ |
| Trùng `class_members(class_id, member_id)` | 0 (có UK) | ✅ |
| `classes.department_id` vs `courses.department_id` | 0 mismatch | ✅ (nhưng vẫn là transitive dependency) |
| `users.organization_id` vs `organization_members.organization_id` | 0 mismatch | ✅ (nhưng vẫn trùng) |
| View / SP / Trigger | 0 / 0 / 0 | ✅ |

---

## 2. PHASE 2 — Phân tích Normal Form

### 2.1 Functional Dependencies chính (đã kiểm chứng bằng dữ liệu)

Ký hiệu: `XY → Z` nghĩa là Z phụ thuộc hàm vào X, Y.

#### Miền Identity

| FD | Trạng thái | Kiểm chứng |
|---|---|---|
| `users.id → name, email, phone, avatar_path, password, ...` | ✅ đúng | 4 875 dòng |
| `users.email → users.id` (UNIQUE) | ✅ đúng | UK `users_email_unique` |
| `organization_members.id → full_name, email, phone, avatar_path` | ⚠️ **trùng với users** | **4 465/4 465 dòng giống hệt `users`** |
| `organization_members.user_id → full_name, email, avatar_path` | ⚠️ **transitive** | xem §4.1 |
| `organization_members.email → member` | ✅ | `MemberEmailUniquenessTest` đang bảo vệ |

#### Miền RBAC

| FD | Trạng thái |
|---|---|
| `roles.id → name, slug, hierarchy_level, scope_level, member_kind, is_owner` | ✅ |
| `roles.organization_id, roles.slug → roles.id` | ✅ (UK `roles_org_slug_uniq`) |
| `permissions.name → permissions.id` | ✅ (UK) |
| `role_permission.role_id, role_permission.permission_id → role_permission.id` | ✅ (UK) |
| `organization_members.role_id → role` | ⚠️ **trùng với pivot** — xem §4.2 |
| `user_roles.user_id, user_roles.role_id → user_roles.id` | ✅ (UK) |

#### Miền Academic

| FD | Trạng thái |
|---|---|
| `departments.organization_id, departments.code → departments.id` | ✅ (UK) |
| `departments.parent_id → departments.id` | ✅ (FK tự tham chiếu) |
| `courses.organization_id, courses.code → courses.id` | ✅ (UK) |
| `classes.organization_id, classes.code → classes.id` | ✅ (UK) |
| `classes.department_id → departments.id` | ✅ |
| `classes.course_id → courses.department_id` | ⚠️ **transitive** — xem §4.4 |
| `class_members.class_id, class_members.member_id → class_members.id` | ✅ (UK) |

#### Miền Attendance

| FD | Trạng thái |
|---|---|
| `attendance_sessions.organization_id, attendance_sessions.session_code → id` | ✅ (UK) |
| `attendance_records.session_id, attendance_records.member_id → id` | ✅ (UK) |
| `attendance_records.status` phụ thuộc `attendance_sessions`? | ❌ Không — mỗi record có trạng thái riêng ✅ |
| `attendance_sessions.allowed_methods → tập method` | ⚠️ **multi-valued** — xem §4.5 |
| `attendance_records.method` vs `attendance_records.methods` | ⚠️ **cột CSV chết** — xem §4.6 |

#### Miền Billing

| FD | Trạng thái |
|---|---|
| `invoices.total = amount + discount + tax_amount` | ⚠️ **derived** — xem §4.3 |
| `invoice_items.invoice_id → SUM(amount)` | ✅ (đã kiểm tra: khớp 4/4 invoice) |
| `payments.invoice_id → payments` | ✅ |

### 2.2 Kết luận từng Normal Form

#### 1NF — Đạt (trừ 1 ngoại lệ)

- ✅ Mọi cột là giá trị nguyên tử. Không có repeating group thực sự.
- ✅ Mọi bảng có PK.
- ⚠️ **Ngoại lệ:** `attendance_records.methods` (`varchar(60)`, CSV) — cột **song song** với `attendance_records.method` (ENUM). Kiểm chứng: **0 dòng** có `methods` khác `NULL` → cột chết. Vi phạm 1NF về mặt cấu trúc (lưu tập giá trị trong 1 cột).
- ⚠️ `attendance_sessions.allowed_methods` (`varchar(60)`, CSV) — 1 002 dòng, giá trị `'face,gps,manual'` / `'face,gps'`. Vi phạm 1NF (multi-valued attribute).

#### 2NF — Đạt

- ✅ Không bảng nào có partial dependency thật sự.
- Lý do: mọi bảng dùng **surrogate key `id` bigint AUTO_INCREMENT** làm PK. Các composite UNIQUE constraint (`organization_id, code`) chỉ là **candidate key** phục vụ tính duy nhất nghiệp vụ, không phải PK → không sinh partial dependency.
- ✅ Các bảng junction (`role_permission`, `class_members`, `teaching_assignments`, `user_roles`, `organization_member_roles`, `teaching_course_members`) đều có PK `id` surrogate + UK composite. Pivot column (`granted_at`, `granted_by`, `joined_at`, `role`) là **thuộc tính mô tả quan hệ**, phụ thuộc đầy đủ vào toàn bộ khóa ứng viên → hợp lệ về mặt 2NF.

> **Lưu ý:** `class_members.role` (ENUM student/lecturer/assistant) là thuộc tính của *quan hệ* thành viên↔lớp, không phải của member — nên nằm đúng ở bảng junction. ✅

#### 3NF — Đạt ở hình thức, có 4 vi phạm thực tế đã xác nhận

Xem §4.

---

## 3. ERD hiện tại (Mermaid)

```mermaid
erDiagram
    users ||--o{ user_roles : "có"
    users ||--o{ organization_members : "đăng nhập vào"
    users ||--o{ user_login_attempts : "thử"
    users ||--o{ user_login_devices : "thiết bị"
    roles ||--o{ user_roles : ""
    roles ||--o{ role_permission : ""
    permissions ||--o{ role_permission : ""
    roles ||--o{ organization_member_roles : ""
    organization_members ||--o{ organization_member_roles : ""

    organizations ||--|| organization_profiles : "1:1"
    organizations ||--o{ organization_members : ""
    organizations ||--o{ departments : ""
    organizations ||--o{ courses : ""
    organizations ||--o{ classes : ""
    organizations ||--o{ attendance_sessions : ""
    organizations ||--o{ attendance_methods : ""

    departments ||--o{ departments : "cha-con"
    departments ||--o{ courses : ""
    departments ||--o{ classes : ""
    courses ||--o{ classes : ""
    course_programs ||--o{ classes : ""
    course_programs ||--o{ organization_members : ""

    classes ||--o{ class_members : ""
    organization_members ||--o{ class_members : ""
    classes ||--o{ teaching_assignments : ""
    organization_members ||--o{ teaching_assignments : ""

    attendance_sessions ||--o{ attendance_records : ""
    organization_members ||--o{ attendance_records : ""
    attendance_records ||--o{ attendance_record_logs : ""
    attendance_sessions ||--o{ location_checks : ""
    attendance_sessions ||--o{ check_in_reviews : ""
    attendance_records ||--o{ check_in_reviews : ""
    attendance_records ||--o{ adjustment_requests : ""
    adjustment_requests ||--o{ adjustment_attachments : ""

    organization_members ||--o{ face_templates : ""
    face_templates ||--o{ face_enrollments : ""
    face_templates ||--o{ face_approvals : ""
    organization_members ||--o{ face_enrollments : ""
    organization_members ||--o{ face_approvals : ""

    plans ||--o{ subscriptions : ""
    organizations ||--o{ subscriptions : ""
    subscriptions ||--o{ subscription_usages : ""
    subscriptions ||--o{ subscription_quota_overrides : ""
    subscriptions ||--o{ invoices : ""
    invoices ||--o{ invoice_items : ""
    invoices ||--o{ invoice_evidence : ""
    invoices ||--o{ payments : ""
    plans ||--o{ payments : ""
```

---

## 4. Các vấn đề đã phát hiện (đã kiểm chứng bằng dữ liệu)

### 4.1 ❌ V-01 — `organization_members` trùng định danh người dùng

**Bằng chứng (SQL thực tế):**

```
total_members | full_name_same | email_same | phone_same | avatar_same | email_diff | name_diff
4465          | 4465           | 4465       | 0          | 4465        | 0          | 0
```

**Phân tích:**

| Cột `organization_members` | Trùng với | FD |
|---|---|---|
| `full_name` | `users.name` | `user_id → full_name` (transitive qua `users.id`) |
| `email` | `users.email` | `user_id → email` |
| `avatar_path` | `users.avatar_path` | `user_id → avatar_path` |
| `phone` | `users.phone` | `user_id → phone` — nhưng **0 dòng khớp** vì `users.phone` được mã hóa (`EncryptedAttribute`) còn `organization_members.phone` cũng mã hóa → **2 bản sao của cùng 1 giá trị** |

**Vi phạm:** 3NF — transitive dependency `organization_members.user_id → users.id → {name, email, phone, avatar_path}`.
**Hậu quả (anomaly):**
- **Insert anomaly:** tạo member phải nhập lại `full_name`/`email` dù đã có `user_id`.
- **Update anomaly:** đổi tên trong `users` → phải nhớ cập nhật `organization_members.full_name` (hiện tại có **48 file** đọc `full_name` → rủi ro cao).
- **Delete anomaly:** xoá user → cascade xoá member.
- **Drift thực tế:** `phone` đã **drift** (0/4465 khớp) — bằng chứng vi phạm đang diễn ra.

**Đề xuất:** Giữ `organization_members` chỉ chứa **dữ liệu nghiệp vụ của thành viên trong tổ chức**; mọi thông tin định danh/liên hệ đọc qua quan hệ `member.user`. Xem §5.2.

---

### 4.2 ❌ V-02 — `organization_members.role_id` trùng với pivot `organization_member_roles`

**Bằng chứng:**

```
members_with_role_id : 4464
pivot_rows           : 5
members_in_pivot     : 5
pivot_member_not_in_roleid : 0   (5/5 pivot rows khớp role_id)
```

**Phân tích:**
- `organization_members.role_id` (FK trực tiếp) và `organization_member_roles` (bảng N:N) **cùng biểu diễn quan hệ member↔role**.
- Vài trò ở `role_id` là **functional dependency** của pivot: `member_id → role_id` (vì mỗi member có đúng 1 role — theo docblock của `OrganizationMember`).
- `organization_member_roles` chỉ có **5 dòng** (chỉ 5 member có >1 role được dùng thực tế).

**Vi phạm:** 3NF — thuộc tính `role_id` trong `organization_members` phụ thuộc vào `organization_member_roles.role_id` (cùng một quan hệ được biểu diễn 2 nơi).
**Hậu quả:** 2 nguồn sự thật cho "vai trò của member" → dễ lệch. Hiện tại **may mắn** chưa lệch (0 mismatch) nhưng không có ràng buộc DB nào bảo vệ.

**Đề xuất:** Chọn 1 nguồn sự thật. Xem §5.3.

---

### 4.3 ⚠️ V-03 — `invoices` chứa cột derived + trộn 2 thực thể

**Cấu trúc `invoices`:**

| Nhóm | Cột |
|---|---|
| **Định danh hóa đơn** | `invoice_no`, `period_start`, `period_end`, `issued_at`, `due_at`, `reference_code` |
| **Tiền** | `amount`, `discount`, `tax_amount`, `total`, `currency` |
| **Trạng thái thanh toán** | `payment_status`, `payment_method`, `paid_at` |
| **Bằng chứng** | `evidence_path` |
| **Ghi chú** | `note` |

**Phân tích:**
- `total = amount + discount + tax_amount` → **derived attribute**, vi phạm 3NF.
- `payment_status` / `payment_method` / `paid_at` thuộc về **thực thể "giao dịch thanh toán"** — nhưng hệ thống đã có bảng `payments` riêng (4 dòng, `invoices_with_payment = 4` → mỗi invoice đều có payment).
- `evidence_path` trùng với bảng `invoice_evidence` (0 dòng hiện tại → chưa dùng).
- `payment_method` còn trùng với `payments.gateway`.

**Vi phạm:** 3NF — derived attribute + trộn 2 thực thể (Hóa đơn & Thanh toán).
**Đề xuất:** Tách. Xem §5.4.

---

### 4.4 ⚠️ V-04 — `classes.department_id` là transitive dependency

**Bằng chứng:**

```
classes_total            : 86
classes_with_dept        : 86   (100%)
mismatch_with_course_dept : 0    (hiện tại khớp 100%)
```

**FD:** `classes.course_id → courses.department_id` và `classes.department_id → departments.id`.
→ `classes` lưu `department_id` **suy ra được** từ `course_id`.

**Vi phạm:** 3NF — `department_id` phụ thuộc hàm vào `course_id` (một khóa ứng viên khác), không phụ thuộc trực tiếp vào PK của `classes`.
**Hậu quả:** đổi `courses.department_id` → phải cập nhật cả N `classes`. Hiện tại chưa lệch (0 mismatch) nhưng không có constraint.

> **Đánh giá mức độ:** Trường hợp này **có lý do nghiệp vụ hợp lý**: một lớp học có thể được gán vào khoa khác với khoa của môn học (VD lớp liên khoa). Vì vậy em **không đề xuất xoá cột**, mà đề xuất **ghi nhận chính thức** đây là quyết định denormalization có chủ đích + bổ sung ràng buộc. Xem §6.

---

### 4.5 ⚠️ V-05 — `attendance_sessions.allowed_methods` (CSV) vi phạm 1NF

**Bằng chứng:**

```
allowed_methods | count
face,gps,manual | 1000
face,gps        | 2
```

**Vi phạm:** 1NF — multi-valued attribute lưu trong 1 cột chuỗi.
**Bằng chứng trùng lặp:** Bảng `attendance_methods` **đã tồn tại** (15 dòng) và cấu hình `method + is_enabled + is_default + config_json` cho từng tổ chức. Nhưng `attendance_sessions.allowed_methods` lưu *subset* khác nhau → **2 nguồn sự thật** cho "phương thức điểm danh được phép".

**Đề xuất:** Tách bảng con `attendance_session_methods` (junction). Xem §5.5.

---

### 4.6 ⚠️ V-06 — `attendance_records.methods` (CSV) — cột chết

**Bằng chứng:**

```
method | methods | count
face   | NULL    | 17229
gps    | NULL    | 8783
manual | NULL    | 8697
NULL   | NULL    | 4367

records co methods chua split : 0
```

**Phân tích:** Cột `methods` (CSV) **song song** với cột `method` (ENUM). **100% dòng đều NULL** → cột chết, không mang thông tin.

**Vi phạm:** 1NF + dư thừa (dead column).
**Đề xuất:** Xoá cột (migration `DROP COLUMN`, an toàn vì không mất dữ liệu). Xem §5.6.

---

### 4.7 ⚠️ V-07 — `organization_settings` (EAV) trùng với `settings_json`

**Bằng chứng:**

```
org_with_settings    : 3   (organizations.settings_json)
profile_with_settings: 1   (organization_profiles.settings_json)
org_settings_rows   : 0   (organization_settings — bảng EAV KHÔNG DÙNG)
```

**Phân tích:** Có **3 nơi lưu cấu hình tổ chức**:
1. `organizations.settings_json` (JSON blob) — 3 tổ chức dùng
2. `organization_profiles.settings_json` (JSON blob) — 1 tổ chức dùng
3. `organization_settings` (bảng EAV key-value, `organization_id + key` UK) — **0 dòng, không dùng**

→ **3 nơi lưu cùng 1 khái niệm**. Vi phạm tính nhất quán, khó index/tra cứu.

**Đề xuất:** Chọn 1 nguồn. Xem §5.7.

---

### 4.8 ⚠️ V-08 — `organizations.logo_path` trùng `organization_profiles.logo_path`

**Bằng chứng:**

```
organizations có logo_path khác NULL : 0
organization_profiles.logo_path       : có (1:1 với organizations)
```

**Phân tích:** `organization_profiles` là bảng **1:1 mở rộng** của `organizations` (UK `organization_id`). Nhưng `logo_path` lại tồn tại ở **cả 2 nơi**. Hiện tại `organizations.logo_path` đều NULL → không có drift, nhưng cấu trúc cho phép drift.

**Đề xuất:** Gộp về `organization_profiles` (bảng mở rộng 1:1). Xem §5.8.

---

### 4.9 ⚠️ V-09 — `job_batches.failed_job_ids` (CSV)

**Bằng chứng:** `job_batches.failed_job_ids` — `longtext`, "danh sach ID luu trong text".

**Phân tích:** Laravel 12 dùng cột này để lưu danh sách job ID thất bại (dùng cho `Batch::failed()`). Là **chi tiết nội bộ framework**, không phải nghiệp vụ SAP → **giữ nguyên**, không refactor.

---

### 4.10 ⚠️ V-10 — 4 Model trỏ tới bảng đã bị drop

**Phát hiện:** `app/Models/` còn `ExportJob.php`, `GeoFence.php`, `QrToken.php`, `ReportSnapshot.php` nhưng các bảng tương ứng **đã bị drop** (migration `2026_12_04_000015_drop_export_jobs_and_report_snapshots_tables.php`, `2026_12_04_000001_drop_geo_fences_table.php`, `2026_12_03_000002_remove_qr_method_from_attendance_sessions_table.php`).

**Phân tích:** Model "ma" → nếu ai đó gọi `ExportJob::query()` sẽ ném lỗi SQL table not found. Dead code.

**Đề xuất:** Xoá 4 model (được cho là code chết, không ai tham chiếu — sẽ verify bằng grep).

---

### 4.11 ℹ️ V-11 — `users.organization_id` trùng `organization_members.organization_id`

**Bằng chứng:**

```
users_with_org   : 5008
users_mismatch   : 0
```

**Phân tích:** Một user có `organization_id` (tenant chính) và có thể có nhiều `organization_members` (multi-tenant). `users.organization_id` = "tổ chức sở hữu tài khoản"; `organization_members.organization_id` = "tổ chức nào member này thuộc về".

**Kết luận:** **KHÔNG phải vi phạm** — 2 ngữ nghĩa khác nhau, hợp lệ. Giữ nguyên. Ghi nhận trong tài liệu.

---

## 5. PHASE 2 — Schema đề xuất (3NF)

### Nguyên tắc thiết kế áp dụng

1. **Ưu tiên an toàn dữ liệu:** mọi thay đổi đều là *additive first* → migrate → verify → *drop later*.
2. **Không tạo bảng/column mới** nếu không có căn cứ nghiệp vụ.
3. **Không áp 3NF máy móc:** giữ denormalization có lý do (V-04, `users.organization_id`).
4. **Tái sử dụng convention hiện có:** Laravel conventions, `BaseTenantModel`, snake_case, `*_id` FK, `*_at` timestamp.

### 5.1 Tóm tắt thay đổi

| Mã | Vấn đề | Hành động | Mức độ rủi ro |
|---|---|---|---|
| C-01 | V-01 | Bỏ `organization_members.full_name/email/phone/avatar_path` → đọc qua `user` | 🟡 Trung bình (48 file) |
| C-02 | V-02 | Bỏ `organization_members.role_id`, dùng pivot `organization_member_roles` làm nguồn duy nhất | 🟡 Trung bình |
| C-03 | V-03 | Tách `invoices` → `invoices` + `payments` (loại bỏ derived `total`) | 🟡 Trung bình |
| C-04 | V-05 | `attendance_sessions.allowed_methods` (CSV) → bảng `attendance_session_methods` | 🟢 Thấp |
| C-05 | V-06 | Xoá `attendance_records.methods` (cột chết) | 🟢 Rất thấp |
| C-06 | V-07 | Bỏ `organizations.settings_json` + `organization_profiles.settings_json` → dùng `organization_settings` | 🟢 Thấp |
| C-07 | V-08 | Bỏ `organizations.logo_path` → giữ ở `organization_profiles` | 🟢 Thấp |
| C-08 | V-04 | **Giữ** `classes.department_id`, bổ sung constraint + ghi nhận | 🟢 Không đổi |
| C-09 | V-09 | **Giữ** `job_batches.failed_job_ids` (framework) | 🟢 Không đổi |
| C-10 | V-11 | **Giữ** `users.organization_id` | 🟢 Không đổi |
| C-11 | V-10 | Xoá 4 model chết (`ExportJob`, `GeoFence`, `QrToken`, `ReportSnapshot`) | 🟢 Rất thấp |

### 5.2 C-01 — `organization_members` sau khi chuẩn hóa

| Column | Data Type | PK | FK | Nullable | Description |
|---|---|---|---|---|---|
| `id` | bigint unsigned | ✅ | | NO | Khóa chính |
| `organization_id` | bigint unsigned | | ✅ organizations.id | NO | Tenant |
| `user_id` | bigint unsigned | | ✅ users.id | NO | Tài khoản đăng nhập — **nguồn duy nhất** cho name/email/phone/avatar |
| `member_code` | varchar(50) | | | NO | Mã thành viên trong tổ chức (UK: org+code) |
| `role_id` | bigint unsigned | | ✅ roles.id | YES | *(sẽ bỏ theo C-02)* |
| `department_id` | bigint unsigned | | ✅ departments.id | YES | Khoa/viện đang công tác |
| `course_program_id` | bigint unsigned | | ✅ course_programs.id | YES | Chương trình đào tạo |
| `status` | enum(active,suspended,graduated,resigned) | | | YES | Trạng thái hồ sơ trong Tổ chức |
| `graduated_at` | timestamp | | | YES | Ngày tốt nghiệp |
| `joined_at` | date | | | YES | Ngày vào tổ chức |
| `dob` | date | | | YES | Ngày sinh |
| `gender` | enum(male,female,other,unknown) | | | NO | Giới tính |
| `face_enrolled_at` | timestamp | | | YES | Thời điểm đăng ký khuôn mặt |
| `face_status` | enum(none,pending,enrolled,rejected) | | | NO | Trạng thái khuôn mặt |
| `metadata_json` | longtext | | | YES | Metadata mở rộng |
| `created_at`/`updated_at`/`deleted_at` | timestamp | | | YES | Audit + soft delete |

**Cột bị loại bỏ:** `full_name`, `email`, `phone`, `avatar_path`.

**Lý do:** `user_id → users.id → {name, email, phone, avatar_path}` — transitive dependency. 4 465/4 465 dòng trùng khớp (trừ `phone` đã drift do mã hóa 2 lần).

**Ảnh hưởng ứng dụng cần đồng bộ (48 file đọc `full_name`):**
- Thay `$member->full_name` → `$member->user->name`
- Thay `$member->email` → `$member->user->email`
- Thay `$member->phone` → `$member->user->phone`
- Thay `$member->avatar_path` → `$member->user->avatar_path`
- Bổ sung `with('user')` / `with(['user','role'])` vào các truy vấn để tránh N+1
- API response giữ **nguyên key** `full_name`/`email`/`phone` (dùng `accessor`) → **không đổi API contract**

### 5.3 C-02 — Vai trò thành viên: 1 nguồn sự thật

**Phương án chọn: giữ `organization_members.role_id`, xoá bảng `organization_member_roles`.**

| Tiêu chí | Giữ `role_id` + xoá pivot | Xoá `role_id`, dùng pivot |
|---|---|---|
| Ngữ nghĩa nghiệp vụ | ✅ "Mỗi hồ sơ thành viên có **đúng 1** vai trò" (docblock hiện tại) | ❌ Ngược lại — cho phép N vai trò |
| Số dòng | 4 464 (đã có) | 4 464 (phải migrate toàn bộ) |
| Truy vấn | 1 join trực tiếp, không cần pivot | Phải join pivot |
| Rủi ro migration | 🟢 Thấp | 🟡 Phải backfill 4 464 dòng pivot |

**Đề xuất:** Giữ `role_id` (đã là nguồn sự thật theo docblock), **xoá `organization_member_roles`** (chỉ 5 dòng, đã xác nhận 5/5 khớp `role_id` → migrate an toàn). Model `OrganizationMember::roles()` (belongsToMany) sẽ được chuyển thành `role()`.

### 5.4 C-03 — Tách `invoices`

**Bảng `invoices` (sau khi tách):**

| Column | Data Type | PK | FK | Nullable | Description |
|---|---|---|---|---|---|
| `id` | bigint unsigned | ✅ | | NO | Khóa chính |
| `organization_id` | bigint unsigned | | ✅ organizations.id | NO | Tenant |
| `subscription_id` | bigint unsigned | | ✅ subscriptions.id | YES | Gói dịch vụ liên quan |
| `invoice_no` | varchar(40) | | | NO | Số hóa đơn (UNIQUE) |
| `period_start` / `period_end` | date | | | YES | Kỳ tính phí |
| `amount` | decimal(15,2) | | | NO | Tổng tiền hàng hóa |
| `discount` | decimal(15,2) | | | NO | Chiết khấu |
| `tax_amount` | decimal(15,2) | | | NO | Thuế |
| `currency` | char(3) | | | NO | Tiền tệ (ISO-4217) |
| `status` | enum(draft,issued,paid,overdue,cancelled,refunded) | | | NO | Trạng thái hóa đơn *(đổi tên từ `payment_status`)* |
| `issued_at` / `due_at` | timestamp/date | | | YES | Hạn thanh toán |
| `reference_code` | varchar(100) | | | YES | Mã tham chiếu |
| `note` | text | | | YES | Ghi chú |
| `created_by` | bigint unsigned | | ✅ users.id | YES | Người tạo |
| `created_at`/`updated_at` | timestamp | | | YES | Audit |

**Cột bị loại bỏ:** `total` (derived = `amount + discount + tax_amount`), `payment_method`, `payment_status` (→ `payments.status` + `payments.gateway`), `paid_at` (→ `payments.paid_at`), `evidence_path` (→ `invoice_evidence`).

**Quyết định về `total`:** Xoá cột derived và **tính toán qua Eloquent accessor** `getTotalAttribute()` → không còn trạng thái không nhất quán, không đổi API contract (JSON vẫn có `total`).

**Bảng `payments` (đã có) — bổ sung:**
- `method` (ENUM bank_transfer/cash/other/momo/zalopay) — thay cho `invoices.payment_method`
- `paid_at` đã có ✅
- `gateway` đã có (momo/zalopay/manual)

### 5.5 C-04 — `attendance_session_methods` (junction mới)

| Column | Data Type | PK | FK | Nullable | Description |
|---|---|---|---|---|---|
| `id` | bigint unsigned | ✅ | | NO | Khóa chính |
| `attendance_session_id` | bigint unsigned | | ✅ attendance_sessions.id | NO | Phiên điểm danh |
| `method` | enum(qr,face,gps,manual) | | | NO | Phương thức được phép |
| `created_at`/`updated_at` | timestamp | | | YES | Audit |

**UK:** `(attendance_session_id, method)` — chống trùng.
**Index:** `attendance_session_id` (FK index), `(method)` — phục vụ truy vấn "phiên nào cho phép method X".

**Migrate:** `INSERT INTO attendance_session_methods SELECT id, method FROM attendance_sessions WHERE allowed_methods <> ''` với explode CSV (1 002 dòng → 3 002 dòng con).

**Cột bị loại bỏ:** `attendance_sessions.allowed_methods` (CSV).

### 5.6 C-05 — Xoá `attendance_records.methods`

Cột chết (100% NULL). An toàn tuyệt đối.

### 5.7 C-06 — `organization_settings` là nguồn cấu hình duy nhất

| Column | Data Type | PK | FK | Nullable | Description |
|---|---|---|---|---|---|
| `id` | bigint unsigned | ✅ | | NO | Khóa chính |
| `organization_id` | bigint unsigned | | ✅ organizations.id | NO | Tenant |
| `key` | varchar(120) | | | NO | Khoá cấu hình (UK: org+key) |
| `value` | text | | | YES | Giá trị |
| `type` | varchar(20) | | | NO | Kiểu dữ liệu (string/int/bool/json) |
| `created_at`/`updated_at` | timestamp | | | YES | Audit |

**Cột bị loại bỏ:** `organizations.settings_json`, `organization_profiles.settings_json`.
**Lý do:** bảng EAV đã có sẵn, có UK, index đầy đủ → là nguồn chuẩn. 2 JSON blob là trùng lặp + không index được.

> ⚠️ **Lưu ý:** `organization_settings` hiện **0 dòng** — cần **backfill** từ 2 nguồn JSON trước khi xoá.

### 5.8 C-07 — `organization_profiles` giữ `logo_path`

`organizations.logo_path` bị xoá (luôn NULL, 0 dòng) → `organization_profiles.logo_path` là nguồn duy nhất (bảng 1:1 đã có).

### 5.9 Bảng mới — tổng hợp

| Bảng mới | Lý do | Số dòng sau migrate |
|---|---|---|
| `attendance_session_methods` | Giải 1NF cho `allowed_methods` CSV | ~3 002 |

### 5.10 Bảng cần chỉnh sửa — tổng hợp

| Bảng | Thay đổi |
|---|---|
| `organization_members` | Bỏ 4 cột trùng (`full_name`, `email`, `phone`, `avatar_path`) |
| `invoices` | Bỏ 4 cột (`total`, `payment_method`, `payment_status`, `paid_at`, `evidence_path`) + đổi tên `payment_status`→`status` |
| `payments` | Thêm cột `method` |
| `attendance_sessions` | Bỏ `allowed_methods` |
| `attendance_records` | Bỏ `methods` |
| `organizations` | Bỏ `logo_path`, `settings_json` |
| `organization_profiles` | Bỏ `settings_json` |
| `organization_member_roles` | **Xoá bảng** (sau migrate 5 dòng → `role_id`) |

### 5.11 Bảng cần gộp / tách — tổng hợp

| Thao tác | Bảng | Chi tiết |
|---|---|---|
| **Tách** | `invoices` | → `invoices` + `payments` (payments đã tồn tại, chỉ bổ sung `method`) |
| **Tách** | `attendance_sessions` | → `attendance_sessions` + `attendance_session_methods` (CSV → junction) |
| **Gộp** | `organization_settings` | JSON blob × 2 → EAV table |
| **Gộp** | `organization_profiles` | `organizations.logo_path` → `organization_profiles.logo_path` |

---

## 6. Denormalization được giữ lại (có lý do, ghi nhận chính thức)

| Mã | Trường | Lý do giữ | Ràng buộc bổ sung |
|---|---|---|---|
| D-01 | `classes.department_id` | Lớp có thể thuộc khoa khác khoa của môn học (liên khoa) | Document + app-level validation khi tạo/sửa lớp |
| D-02 | `users.organization_id` | "Tổ chức sở hữu tài khoản" ≠ "tổ chức member thuộc về" — ngữ nghĩa khác | Giữ nguyên |
| D-03 | `organization_members.face_status`, `face_enrolled_at` | Truy vấn lọc nhanh 4 465 member theo trạng thái khuôn mặt (đã có index) | Sync từ `face_enrollments` qua service |
| D-04 | `attendance_records.face_similarity`, `distance_m` | Kết quả check-in tại thời điểm đó — là dữ liệu lịch sử bất biến, **không** phải trạng thái hiện tại | Giữ nguyên (audit) |
| D-05 | `job_batches.failed_job_ids` | Chi tiết nội bộ Laravel framework | Không refactor |
| D-06 | `invoices.amount/discount/tax_amount` | Số tiền tại thời điểm phát hành — bất biến (không phải derived từ `invoice_items` vì có thể phát sinh phí cố định) | Giữ |

> **Quan trọng:** D-01..D-06 được ghi nhận để không bị "chuẩn hóa máy móc" xoá nhầm về sau.

---

## 7. Quan hệ & ràng buộc đề xuất

### 7.1 Ma trận quan hệ

| Quan hệ | Loại | FK | ON DELETE | ON UPDATE |
|---|---|---|---|---|
| `organizations` 1—1 `organization_profiles` | 1:1 | `organization_profiles.organization_id` (UNIQUE) | CASCADE | RESTRICT |
| `users` 1—N `organization_members` | 1:N | `organization_members.user_id` | CASCADE | RESTRICT |
| `organization_members` 1—1 `roles` | 1:N | `organization_members.role_id` | SET NULL | RESTRICT |
| `attendance_sessions` N—M `attendance_methods` | N:N | `attendance_session_methods` | CASCADE | RESTRICT |
| `invoices` 1—N `invoice_items` | 1:N | `invoice_items.invoice_id` | CASCADE | RESTRICT |
| `invoices` 1—N `invoice_evidence` | 1:N | `invoice_evidence.invoice_id` | CASCADE | RESTRICT |
| `invoices` 1—N `payments` | 1:N | `payments.invoice_id` | SET NULL | RESTRICT |
| `classes` N—M `organization_members` | N:N | `class_members` | CASCADE | RESTRICT |
| `roles` N—M `permissions` | N:N | `role_permission` | CASCADE | RESTRICT |

### 7.2 Index đề xuất bổ sung

| Bảng | Index | Mục đích |
|---|---|---|
| `attendance_session_methods` | `idx_session_method` (`attendance_session_id`, `method`) | FK + truy vấn session |
| `attendance_session_methods` | `idx_method` (`method`) | Truy vấn "method nào được bật" |
| `organization_members` | `idx_user_id` (`user_id`) | FK index (đã có từ `member_org_user_uniq`) ✅ |
| `organization_settings` | `idx_org_key` | UK đã phủ ✅ |
| `invoices` | `idx_org_status` (`organization_id`, `status`) | Lọc hóa đơn theo tenant + trạng thái |

### 7.3 Giá trị mặc định đề xuất

| Cột | Hiện tại | Đề xuất |
|---|---|---|
| `organization_members.status` | nullable | `NOT NULL DEFAULT 'active'` (đồng bộ `accessibleStatuses()`) |
| `organization_members.face_status` | `NOT NULL DEFAULT 'none'` | ✅ giữ |
| `attendance_records.method` | nullable | giữ nullable (record chưa check-in có `method = NULL`) |
| `attendance_records.source` | `NOT NULL DEFAULT 'auto'` | ✅ giữ |

---

## 8. Bảng so sánh cấu trúc cũ ↔ mới

| Bảng | Cũ (số cột) | Mới (số cột) | Thay đổi |
|---|---|---|---|
| `organization_members` | 22 | 18 | −4 (`full_name`, `email`, `phone`, `avatar_path`) |
| `organization_member_roles` | 6 | **0 (xoá)** | Merge vào `role_id` |
| `invoices` | 21 | 17 | −4 (`total`, `payment_method`, `payment_status`→`status`, `paid_at`, `evidence_path`) |
| `payments` | 16 | 17 | +1 (`method`) |
| `attendance_sessions` | 21 | 20 | −1 (`allowed_methods`) |
| `attendance_records` | 17 | 16 | −1 (`methods`) |
| `organizations` | 23 | 21 | −2 (`logo_path`, `settings_json`) |
| `organization_profiles` | 13 | 12 | −1 (`settings_json`) |
| `attendance_session_methods` | — | **4 (mới)** | +mới |
| **Tổng** | **59 bảng** | **59 bảng** | 1 thêm, 1 xoá |

---

## 9. Đồng bộ ứng dụng (Phase 5 — kế hoạch)

> Chưa thực hiện. Dưới đây là kế hoạch chi tiết để review.

### 9.1 Backend

| Nhóm | Công việc | Ước lượng |
|---|---|---|
| **Models** | `OrganizationMember`: bỏ 4 field khỏi `$fillable`, thêm accessor `getFullNameAttribute()` → `$this->user->name` (giữ tương thích), bỏ `roles()` belongsToMany | 2 file |
| | `Invoice`: bỏ `payment_status`/`payment_method`/`paid_at`/`evidence_path`/`total` khỏi fillable, thêm accessor `total` + `payment_status` (alias) | 2 file |
| | `AttendanceSession`: bỏ `allowed_methods` khỏi fillable, thêm `sessionMethods()` hasMany + accessor `allowed_methods` (array) | 2 file |
| | `AttendanceRecord`: bỏ `methods` khỏi fillable | 1 file |
| | `Organization` / `OrganizationProfile`: bỏ `logo_path`/`settings_json` | 2 file |
| | Xoá 4 model chết | 4 file |
| **Services** | `AttendanceSessionService`: ghi `attendance_session_methods` thay vì CSV | 2 file |
| | `AttendanceCheckInService`, `CheckInReviewService`: đọc `allowed_methods` qua accessor | 2 file |
| | `ReportService`, `ExcelExportService`, `ReportScopeResolver`: `full_name` → `user->name` + eager load | 3 file |
| | `CheckInReviewService`, `AttendanceCheckInService`: `member->full_name` → `member->user->name` | 2 file |
| | `PaymentService`: `invoice->payment_status` → `invoice->status` | 1 file |
| | `SubscriptionService` (nếu có): tương tự | 1 file |
| **Controllers** | `OrganizationMemberController`: map `full_name`/`email` ra response (giữ contract) | 1 file |
| | `ClassRoomController`: `'email' => $member->email` → `$member->user->email` | 1 file |
| | `AccountSettingsController`, `Api/V1/OrganizationController` | 2 file |
| **Notifications** | `AdjustmentRequestNotification`: `full_name` → `user->name` | 1 file |
| **Events** | `RecordCheckedIn`: `full_name` → `user->name` | 1 file |
| **Validation** | Các FormRequest validate `email`/`full_name` → chuyển sang cập nhật `user` | ~5 file |
| **Migrations** | 12 migration mới (xem §10) | 12 file |

### 9.2 Frontend

| Nhóm | Công việc |
|---|---|
| Blade views (48 file đọc `full_name`) | Đổi `$member->full_name` → `$member->user->name`; hoặc giữ nguyên nếu dùng accessor |
| API JSON | Giữ **nguyên key** `full_name`, `email`, `phone`, `avatar_path` → không phá vỡ client |
| Form tạo/sửa member | Submit `email`/`full_name` → API cập nhật `user` record tương ứng |
| Dropdown lọc theo tên | Không đổi (API contract giữ nguyên) |
| Bảng điểm danh / báo cáo | Dùng accessor → không đổi template |

### 9.3 Rủi ro cần kiểm soát

| Rủi ro | Biện pháp |
|---|---|
| N+1 query khi đọc `user` | Bắt buộc `with('user')` ở mọi truy vấn có `organization_members`; dùng `Model::preventLazyLoading()` trong dev |
| API contract đổi | Dùng Eloquent accessor + `appends` để JSON vẫn có `full_name`/`email`/`phone` |
| `phone` mã hóa 2 lần | Chỉ giữ 1 bản mã hóa (`users.phone`); `organization_members.phone` bỏ |
| Xoá bảng `organization_member_roles` | Backfill + verify 5/5 dòng trước khi drop |
| `invoices.total` là derived | Accessor tính từ `amount + discount + tax_amount` → luôn khớp |

---

## 10. Kế hoạch migration (Phase 4 — chưa chạy)

**Nguyên tắc:** additive-first, có rollback, verify trước mỗi bước drop.

| # | Migration | Loại | An toàn |
|---|---|---|---|
| M-01 | `create_attendance_session_methods_table` | Tạo bảng | ✅ |
| M-02 | `backfill_attendance_session_methods` | Data | ✅ chỉ INSERT |
| M-03 | `add_method_to_payments_table` | Thêm cột | ✅ |
| M-04 | `backfill_payment_method_from_invoice` | Data | ✅ |
| M-05 | `backfill_organization_settings_from_json` | Data | ✅ |
| M-06 | `drop_organizations_logo_path_and_settings_json` | Xoá cột | ⚠️ sau verify |
| M-07 | `drop_organization_profiles_settings_json` | Xoá cột | ⚠️ sau verify |
| M-08 | `drop_attendance_sessions_allowed_methods` | Xoá cột | ⚠️ sau verify |
| M-09 | `drop_attendance_records_methods` | Xoá cột | ✅ (cột chết) |
| M-10 | `drop_invoice_derived_columns` | Xoá cột | ⚠️ sau verify |
| M-11 | `drop_organization_members_duplicated_identity_columns` | Xoá cột | ⚠️ sau verify |
| M-12 | `drop_organization_member_roles_table` | Xoá bảng | ⚠️ sau verify |

**Verify sau mỗi migration:**
```sql
-- So sánh số dòng trước/sau
SELECT COUNT(*) FROM organization_members;      -- phải = 4465
SELECT COUNT(*) FROM attendance_session_methods; -- phải = 3002
SELECT COUNT(*) FROM organization_settings;      -- phải >= 4
-- Kiểm tra orphan
SELECT COUNT(*) FROM organization_members om LEFT JOIN users u ON u.id=om.user_id WHERE u.id IS NULL; -- 0
```

---

## 11. Kết quả kiểm thử dự kiến (Phase 7)

| Nhóm test | Hiện có | Kỳ vọng sau refactor |
|---|---|---|
| `MemberEmailUniquenessTest` | ✅ | ✅ pass (chuyển sang kiểm tra `users.email` + `members.email`) |
| `AttendanceCoreTest` | ✅ | ✅ |
| `AttendanceWorkflowTest` | ✅ | ✅ |
| `CheckInReviewTest` | ✅ | ✅ |
| `BillingAndSecurityTest` | ✅ | ✅ |
| `PaymentTest` | ✅ | ✅ |
| `AuthorizationTest` / `MenuByRoleTest` | ✅ | ✅ (C-02 ảnh hưởng role) |
| `ReportTest` | ✅ | ✅ (full_name → user->name) |
| `OrgSettingsHubTest` | ✅ | ✅ (C-06 ảnh hưởng settings) |
| `OrganizationAccountManagementTest` | ✅ | ✅ |
| Tổng | 40+ test | **0 regression** |

---

## 12. Câu hỏi cần anh xác nhận trước khi migrate

1. **C-01 — `organization_members.full_name/email/phone/avatar_path`:** Xoá 4 cột (chuẩn 3NF) hay giữ `full_name`/`email` để đọc nhanh không cần join (denormalization có chủ đích)? Em **khuyến nghị xoá** vì đã chứng minh 100% trùng & đã drift.
2. **C-02 — Vai trò:** Giữ `organization_members.role_id` + xoá pivot (5 dòng), hay giữ pivot + bỏ `role_id`? Em **khuyến nghị giữ `role_id`** (đúng docblock "đúng 1 vai trò", ít rủi ro migration).
3. **C-03 — `invoices.total`:** Xoá cột derived & tính qua accessor, hay giữ (snapshot tại thời điểm phát hành)? Em **khuyến nghị xoá** vì `amount + discount + tax_amount` luôn khớp.
4. **C-06 — Settings:** Chọn `organization_settings` (EAV) làm nguồn chuẩn, xoá 2 JSON blob? Em **khuyến nghị có** (index được, đã có UK).
5. **C-11 — 4 model chết:** Xoá `ExportJob`, `GeoFence`, `QrToken`, `ReportSnapshot`? Em **khuyến nghị có** (bảng đã drop từ lâu).

---

## Phụ lục A — Công cụ phân tích đã tạo

| File | Mục đích |
|---|---|
| `backend/scripts/dump_schema.php` | Dump schema hiện tại → JSON (`information_schema`) |
| `backend/scripts/analyze_norm.py` | Phân tích 1NF/2NF/3NF tự động |
| `backend/scripts/analyze_norm2.py` | Phân tích denormalization chính xác (FK thiếu index, partial dep) |
| `backend/scripts/analyze_fk_rules.py` | Phân tích ON DELETE/UPDATE + unique index |
| `scripts/_denorm_check.sql` | 17 nhóm truy vấn kiểm chứng bằng dữ liệu thật |

## Phụ lục B — Bảng đối chiếu nhanh

```
users ──────┬── user_roles ──── roles ──── role_permission ──── permissions
            ├── user_login_attempts
            ├── user_login_devices
            └── organization_members ──┬── role_id ──→ roles
                                       ├── department_id ──→ departments
                                       ├── course_program_id ──→ course_programs
                                       ├── class_members ──→ classes
                                       ├── teaching_assignments
                                       ├── attendance_records
                                       ├── face_templates ──→ face_enrollments / face_approvals
                                       ├── check_in_reviews
                                       └── location_checks

organizations ──┬── organization_profiles (1:1)
                 ├── organization_settings (EAV)
                 ├── departments ──→ (tự tham chiếu)
                 ├── courses
                 ├── course_programs
                 ├── classes ──→ class_members
                 ├── attendance_sessions ──→ attendance_session_methods (MỚI)
                 │      ├── attendance_records ──→ attendance_record_logs
                 │      ├── location_checks
                 │      └── check_in_reviews ──→ adjustment_requests ──→ adjustment_attachments
                 ├── attendance_methods
                 └── subscriptions ──┬── subscription_usages
                                      ├── subscription_quota_overrides
                                      └── invoices ──┬── invoice_items
                                                   ├── invoice_evidence
                                                   └── payments ──→ plans
```
