# ERD — SAP 3NF (đề xuất)

> Bản đồ quan hệ sau khi chuẩn hóa 3NF.
> `MOI` = bảng/cột tạo mới. `C-0x` / `D-0x` = mã thay đổi, tra cứu `docs/database-3nf-design.md`.

## 1. ERD tổng thể — miền Identity & Tenant

```mermaid
erDiagram
    users ||--o{ user_roles : "user_role_uniq(user_id,role_id)"
    users ||--o{ user_login_attempts : "FK user_id"
    users ||--o{ user_login_devices : "FK user_id"
    users ||--o{ organization_members : "FK user_id"

    organizations ||--|| organization_profiles : "1:1 FK organization_id UNIQUE"
    organizations ||--o{ organization_settings : "FK organization_id UK(org,key)"
    organizations ||--o{ organization_members : "FK organization_id"
    organizations ||--o{ roles : "FK organization_id"

    roles ||--o{ role_permission : "FK role_id CASCADE"
    permissions ||--o{ role_permission : "FK permission_id CASCADE"
    users ||--o{ user_roles : "FK user_id CASCADE"
    roles ||--o{ user_roles : "FK role_id CASCADE"

    organization_members }o--|| roles : "FK role_id nguon vai tro duy nhat"

    users {
        bigint id PK
        bigint organization_id FK "owner cua tai khoan D-02 giu nguyen"
        varchar name
        varchar email UK
        varchar phone "EncryptedAttribute nguon duy nhat"
        varchar avatar_path
        varchar password
        tinyint is_platform_admin
        varchar mfa_secret
        smallint failed_login_count
        timestamp locked_until
        timestamp last_login_at
    }

    organization_members {
        bigint id PK
        bigint organization_id FK
        bigint user_id FK "nguon duy nhat cho name email phone avatar"
        bigint role_id FK "C-02 nguon vai tro duy nhat"
        varchar member_code "UK(org,code)"
        bigint department_id FK
        bigint course_program_id FK
        enum status
        date joined_at
        date dob
        enum gender
        enum face_status "D-03 giu nguyen"
        timestamp face_enrolled_at
        longtext metadata_json
    }

    organization_profiles {
        bigint id PK
        bigint organization_id FK "UNIQUE 1:1"
        varchar logo_path "C-07 nguon duy nhat"
        varchar primary_color
        varchar secondary_color
        varchar support_email
        varchar support_phone
        varchar website
        varchar description
        text attendance_notice
    }

    organization_settings {
        bigint id PK
        bigint organization_id FK
        varchar key "UK(org,key)"
        text value
        varchar type
    }
```

## 2. Miền RBAC (đã đạt 3NF — giữ nguyên)

```mermaid
erDiagram
    roles ||--o{ role_permission : "FK role_id CASCADE"
    permissions ||--o{ role_permission : "FK permission_id CASCADE"
    users ||--o{ user_roles : "FK user_id CASCADE"
    roles ||--o{ user_roles : "FK role_id CASCADE"

    roles {
        bigint id PK
        bigint organization_id FK "NULL = system role"
        varchar name
        varchar slug "UK(org,slug)"
        varchar description
        tinyint is_system
        int hierarchy_level
        varchar scope_level
        varchar member_kind "student teacher staff"
        tinyint is_owner
        varchar based_on_slug
        timestamp permissions_modified_at
        bigint permissions_modified_by FK
    }

    permissions {
        bigint id PK
        varchar name UK
        varchar module
        varchar description
    }

    role_permission {
        bigint id PK
        bigint role_id FK
        bigint permission_id FK
    }

    user_roles {
        bigint id PK
        bigint user_id FK
        bigint role_id FK
        timestamp granted_at
        bigint granted_by FK
    }
```

## 3. Miền Academic (đã đạt 3NF — giữ nguyên + ghi nhận D-01)

```mermaid
erDiagram
    departments ||--o{ departments : "FK parent_id CASCADE"
    departments ||--o{ courses : "FK department_id"
    departments ||--o{ classes : "FK department_id D-01 giu nguyen"
    courses ||--o{ classes : "FK course_id"
    course_programs ||--o{ classes : "FK course_program_id"
    classes ||--o{ class_members : "FK class_id CASCADE"
    organization_members ||--o{ class_members : "FK member_id CASCADE"
    classes ||--o{ teaching_assignments : "FK class_id CASCADE"
    organization_members ||--o{ teaching_assignments : "FK member_id CASCADE"
    teaching_courses ||--o{ teaching_course_members : "FK teaching_course_id"
    organization_members ||--o{ teaching_course_members : "FK member_id"

    departments {
        bigint id PK
        bigint organization_id FK
        bigint parent_id FK "tu tham chieu cay khoa nganh"
        varchar code "UK(org,code)"
        varchar name
        enum type "faculty major"
        int sort_order
    }

    courses {
        bigint id PK
        bigint organization_id FK
        bigint department_id FK
        varchar code "UK(org,code)"
        varchar name
        text description
        int credit_hours
        enum type
        tinyint is_active
    }

    course_programs {
        bigint id PK
        bigint organization_id FK
        varchar name
        date start_date
        date end_date
        tinyint is_active
    }

    classes {
        bigint id PK
        bigint organization_id FK
        bigint department_id FK "D-01 lop co the o khoa khac"
        bigint course_id FK
        bigint course_program_id FK
        varchar code "UK(org,code)"
        varchar name
        bigint homeroom_teacher_id FK
        varchar academic_year
        varchar term
        int capacity
        enum status
    }

    class_members {
        bigint id PK
        bigint class_id FK
        bigint member_id FK
        bigint student_member_id FK "UK 1 lop 1 sinh vien"
        enum role "thuoc tinh cua QUAN HE 2NF hop le"
        timestamp joined_at
    }
```

## 4. Miền Attendance (C-04, C-05)

```mermaid
erDiagram
    attendance_sessions ||--o{ attendance_session_methods : "FK BANG MOI C-04"
    attendance_sessions ||--o{ attendance_records : "FK CASCADE"
    organization_members ||--o{ attendance_records : "FK CASCADE"
    attendance_records ||--o{ attendance_record_logs : "FK CASCADE"
    attendance_sessions ||--o{ location_checks : "FK SET NULL"
    attendance_sessions ||--o{ check_in_reviews : "FK CASCADE"
    attendance_records ||--o{ check_in_reviews : "FK SET NULL"
    attendance_records ||--o{ adjustment_requests : "FK CASCADE"
    adjustment_requests ||--o{ adjustment_attachments : "FK CASCADE"
    organizations ||--o{ attendance_methods : "FK config mac dinh"

    attendance_sessions {
        bigint id PK
        bigint organization_id FK
        bigint teaching_course_id FK
        varchar session_code "UK(org,session_code)"
        varchar title
        date session_date
        datetime start_time
        datetime end_time
        int late_after_minutes
        tinyint require_face
        tinyint require_gps
        int gps_radius_m
        decimal gps_latitude
        decimal gps_longitude
        enum status
        bigint created_by
        timestamp closed_at
    }

    attendance_session_methods {
        bigint id PK "MOI C-04"
        bigint attendance_session_id FK "CASCADE"
        enum method "qr face gps manual"
    }

    attendance_records {
        bigint id PK
        bigint organization_id FK
        bigint session_id FK
        bigint member_id FK
        enum status
        enum method "nullable record chua check-in"
        decimal face_similarity "D-04 audit bat bien"
        tinyint liveness_passed
        int distance_m
        timestamp checked_in_at
        enum source
        varchar note
    }

    check_in_reviews {
        bigint id PK
        bigint organization_id FK
        bigint session_id FK
        bigint member_id FK
        bigint record_id FK
        varchar reason_type
        varchar status
        varchar gps_code
        decimal latitude
        decimal longitude
        int accuracy_m
        int distance_m
        varchar face_image_path
        decimal face_similarity
        smallint face_attempts
        text note
        bigint reviewed_by FK
        text review_note
        timestamp reviewed_at
    }

    adjustment_requests {
        bigint id PK
        bigint organization_id FK
        bigint record_id FK
        bigint member_id FK
        enum requested_status
        enum final_status
        varchar current_status
        text reason
        enum status
        bigint reviewer_id
        text review_note
        timestamp reviewed_at
    }
```

## 5. Miền Billing (C-03)

```mermaid
erDiagram
    plans ||--o{ subscriptions : "FK plan_id"
    organizations ||--o{ subscriptions : "FK organization_id"
    subscriptions ||--o{ subscription_usages : "FK subscription_id"
    subscriptions ||--o{ subscription_quota_overrides : "FK subscription_id"
    subscriptions ||--o{ invoices : "FK subscription_id SET NULL"
    invoices ||--o{ invoice_items : "FK invoice_id CASCADE"
    invoices ||--o{ invoice_evidence : "FK invoice_id CASCADE"
    invoices ||--o{ payments : "FK invoice_id SET NULL"
    plans ||--o{ payments : "FK plan_id"
    users ||--o{ invoices : "FK created_by"

    invoices {
        bigint id PK
        bigint organization_id FK
        bigint subscription_id FK
        varchar invoice_no UK
        date period_start
        date period_end
        decimal amount "D-06 bat bien tai phat hanh"
        decimal discount
        decimal tax_amount
        char currency
        enum status "C-03 doi ten tu payment_status"
        timestamp issued_at
        date due_at
        varchar reference_code
        text note
        bigint created_by FK
    }

    payments {
        bigint id PK
        bigint organization_id FK
        bigint subscription_id FK
        bigint invoice_id FK
        bigint plan_id FK
        enum gateway "momo zalopay manual"
        enum method "MOI C-03 bank_transfer cash other momo zalopay"
        varchar order_id UK
        varchar gateway_transaction_id UK
        decimal amount
        char currency
        enum status
        longtext gateway_response
        timestamp paid_at
        timestamp expires_at
        text redirect_url
        varchar failure_reason
        longtext metadata_json
    }

    invoice_items {
        bigint id PK
        bigint invoice_id FK
        varchar description
        int quantity
        decimal unit_price
        decimal amount
    }

    subscription_usages {
        bigint id PK
        bigint organization_id FK
        bigint subscription_id FK
        smallint period_year
        tinyint period_month
        int members_count
        int sessions_count
        bigint attempts_count
        bigint ai_recognitions_count
        int face_enrollments_count
    }
```

## 6. Miền Biometric, Audit & CMS (giữ nguyên)

```mermaid
erDiagram
    organization_members ||--o{ face_templates : "FK member_id"
    face_templates ||--o{ face_enrollments : "FK face_template_id"
    face_templates ||--o{ face_approvals : "FK face_template_id"
    organization_members ||--o{ face_enrollments : "FK member_id"
    organization_members ||--o{ face_approvals : "FK member_id"
    organization_members ||--o{ biometric_access_logs : "FK member_id"
    organization_members ||--o{ ai_inference_logs : "FK member_id"
    users ||--o{ landing_banners : "FK created_by_user_id"
    users ||--o{ landing_posts : "FK created_by_user_id"
    users ||--o{ member_invitations : "FK created_by"
    organization_members ||--o{ member_invitations : "FK member_id"

    face_templates {
        bigint id PK
        bigint organization_id FK
        bigint member_id FK
        varchar model_name
        blob embedding
        smallint embedding_size
        varchar image_ref
        varchar preview_path
        decimal quality_score
        decimal match_threshold
        tinyint liveness_passed
        varchar version
    }

    face_enrollments {
        bigint id PK
        bigint organization_id FK
        bigint member_id FK
        bigint face_template_id FK
        enum status "pending processing success failed rejected"
        varchar image_hash
        decimal quality_score
        text error_message
        timestamp processed_at
    }

    face_approvals {
        bigint id PK
        bigint organization_id FK
        bigint member_id FK
        bigint face_template_id FK
        enum status
        bigint reviewed_by
        text review_note
        timestamp reviewed_at
    }

    landing_banners {
        bigint id PK
        varchar title
        varchar subtitle
        varchar link_url
        varchar image_path
        varchar media_type "image animated video"
        varchar fallback_image
        int sort_order
        tinyint is_active
        bigint created_by_user_id FK
    }

    landing_posts {
        bigint id PK
        varchar title
        varchar slug UK
        varchar excerpt
        longtext body
        varchar cover_image
        varchar category
        varchar status
        timestamp published_at
        tinyint is_featured
        bigint views
        bigint created_by_user_id FK
    }
```

## 7. Chú giải thay đổi

| Ký hiệu | Ý nghĩa |
|---|---|
| `MOI` | Bảng/cột được tạo mới trong đợt refactor |
| `C-0x` | Mã thay đổi, tra cứu `docs/database-3nf-design.md` §5 |
| `D-0x` | Denormalization được giữ có chủ đích, tra cứu §6 |
| `UK` | Unique constraint |

### Bảng bị loại bỏ

| Bảng | Lý do | Mã |
|---|---|---|
| `organization_member_roles` | 5 dòng, 5/5 khớp `organization_members.role_id` → merge | C-02 |

### Cột bị loại bỏ

| Bảng | Cột | Lý do | Mã |
|---|---|---|---|
| `organization_members` | `full_name` | Trùng `users.name` (4465/4465) | C-01 |
| `organization_members` | `email` | Trùng `users.email` (4465/4465) | C-01 |
| `organization_members` | `phone` | Trùng `users.phone` — đã drift 0/4465 | C-01 |
| `organization_members` | `avatar_path` | Trùng `users.avatar_path` (4465/4465) | C-01 |
| `organization_members` | `role_id` | Nguồn vai trò thứ 2 (pivot) | C-02 |
| `invoices` | `total` | Derived = amount + discount + tax_amount | C-03 |
| `invoices` | `payment_method` | Trùng `payments.method` | C-03 |
| `invoices` | `payment_status` | Trùng `payments.status` | C-03 |
| `invoices` | `paid_at` | Trùng `payments.paid_at` | C-03 |
| `invoices` | `evidence_path` | Trùng `invoice_evidence` | C-03 |
| `attendance_sessions` | `allowed_methods` | CSV vi phạm 1NF | C-04 |
| `attendance_records` | `methods` | Cột chết (100% NULL) | C-05 |
| `organizations` | `logo_path` | Trùng `organization_profiles.logo_path` | C-07 |
| `organizations` | `settings_json` | Trùng `organization_settings` | C-06 |
| `organization_profiles` | `settings_json` | Trùng `organization_settings` | C-06 |