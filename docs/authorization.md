# Smart Attendance Platform — Sơ đồ phân quyền (RBAC)

## 1. Mô hình

Hệ thống dùng **RBAC cố định 5 vai trò** (không còn vai trò tùy chỉnh, không còn
"loại thành viên", không còn quyền riêng cho tài khoản).

```mermaid
flowchart TB
    subgraph platform [Tầng nền tảng]
        SA[Super Admin]
    end
    subgraph tenant [Tầng tổ chức — 5 vai trò cố định]
        OA[Chủ tổ chức<br/>org-owner]
        ADM[Quản trị viên<br/>org-admin]
        HOD[Trưởng đơn vị<br/>dept-head]
        INSTR[Giảng viên<br/>instructor]
        STU[Sinh viên / Học sinh<br/>student]
    end
    SA -->|"toàn quyền nền tảng"| OA
    OA -->|"cấp tài khoản quản trị"| ADM
    OA --> HOD
    OA --> INSTR
    ADM --> HOD
    ADM --> INSTR
    HOD --> INSTR
    INSTR --> STU
```

### 1.1. Năm vai trò cố định

| Vai trò | slug | `hierarchy_level` | `scope_level` (phạm vi dữ liệu) | `member_kind` (nhóm người) | `is_owner` |
|---|---|---|---|---|---|
| **Chủ tổ chức** | `org-owner` | 50 | `organization` | `staff` | ✅ |
| **Quản trị viên** | `org-admin` | 40 | `organization` | `staff` | ❌ |
| **Trưởng đơn vị** | `dept-head` | 30 | `department` | `teacher` | ❌ |
| **Giảng viên** | `instructor` | 20 | `class` | `teacher` | ❌ |
| **Sinh viên / Học sinh** | `student` | 10 | `self` | `student` | ❌ |

Nguồn sự thật: `App\Support\PermissionCatalog::ORGANIZATION_ROLES`.

- **Vai trò là hằng số trong code** — không tạo / sửa / xoá được từ giao diện.
  Route `/organization/roles/*` và màn hình "Vai trò & Quyền" **đã bị gỡ hoàn toàn**.
- **Mỗi tổ chức luôn có đủ 5 vai trò**, bất kể vertical (`school` / `university` /
  `organization`). Tổ chức chung dùng `instructor` cho nhân viên và `student` cho
  "học viên".
- **Nhãn hiển thị đổi theo vertical** (`PermissionCatalog::roleNameFor()`):
  `instructor` → "Giáo viên" / "Giảng viên"; `student` → "Học sinh" / "Sinh viên";
  `dept-head` → "Trưởng khối" / "Trưởng khoa" / "Quản lý phòng ban";
  `org-admin` → "Quản trị viên" (không đổi).

### 1.2. Bất biến của mô hình

| Bất biến | Thực thi |
|---|---|
| **1 tài khoản = 1 vai trò** | `organization_members.role_id` (khóa chính) + `organization_member_roles` + `user_roles`. Đổi vai trò = **thay thế**, không cộng dồn (`MemberService::assignRole()`). |
| **Không còn "loại thành viên"** | Cột `organization_members.member_type` đã bị gỡ (migration `2026_11_14_000006`). Nhóm người lấy từ `roles.member_kind`. |
| **Không có quyền riêng cho tài khoản** | Bảng `permission_user` đã bị gỡ (migration `2026_11_14_000007`). Quyền chỉ đến từ vai trò. |
| **Phân quyền theo vai trò, không theo slug cứng** | Phạm vi nằm trong `roles.scope_level`; nhóm người nằm trong `roles.member_kind`. |
| **Permission `platform.*` không bao giờ thuộc tổ chức** | `PermissionCatalog::expand()` loại wildcard nền tảng. |

## 2. Ma trận quyền theo vai trò

Ký hiệu: ● = có, ○ = có nhưng giới hạn phạm vi dữ liệu, ❌ = không.

| Permission | `org-owner` | `org-admin` | `dept-head` | `instructor` | `student` |
| --- | --- | --- | --- | --- | --- |
| organization.profile.view | ● | ● | ● | ● | ❌ |
| organization.profile.update | ● | ❌ | ❌ | ❌ | ❌ |
| organization.subscription.view | ● | ❌ | ❌ | ❌ | ❌ |
| organization.subscription.request | ● | ❌ | ❌ | ❌ | ❌ |
| organization.branding.manage | ● | ❌ | ❌ | ❌ | ❌ |
| organization.domains.manage | ● | ❌ | ❌ | ❌ | ❌ |
| organization.departments.view | ● | ● | ● | ❌ | ❌ |
| organization.departments.manage | ● | ● | ● | ❌ | ❌ |
| organization.members.view | ● | ● | ● | ● | ❌ |
| organization.members.manage | ● | ● | ○ | ❌ | ❌ |
| organization.members.import | ● | ● | ● | ❌ | ❌ |
| organization.teachers.manage | ● | ● | ● | ❌ | ❌ |
| organization.students.manage | ● | ● | ● | ● | ❌ |
| organization.teachers.assign | ● | ● | ● | ❌ | ❌ |
| organization.teaching_courses.view | ● | ● | ● | ● | ❌ |
| organization.teaching_courses.manage | ● | ● | ● | ● | ❌ |
| organization.accounts.reset-password | ● | ❌ | ❌ | ❌ | ❌ |
| organization.accounts.manage | ● | ❌ | ❌ | ❌ | ❌ |
| organization.notifications.broadcast | ● | ❌ | ❌ | ❌ | ❌ |
| organization.classes.view | ● | ● | ● | ● | ❌ |
| organization.classes.manage | ● | ● | ● | ❌ | ❌ |
| organization.courses.manage | ● | ● | ● | ❌ | ❌ |
| organization.settings.manage | ● | ● | ● | ❌ | ❌ |
| organization.security.manage | ● | ❌ | ❌ | ❌ | ❌ |
| attendance.sessions.view | ● | ● | ● | ● | ❌ |
| attendance.sessions.create | ● | ● | ● | ● | ❌ |
| attendance.sessions.update | ● | ● | ● | ● | ❌ |
| attendance.sessions.close | ● | ● | ● | ● | ❌ |
| attendance.sessions.cancel | ● | ● | ● | ❌ | ❌ |
| attendance.records.view | ● | ● | ● | ● | ❌ |
| attendance.manual.mark | ● | ● | ● | ● | ❌ |
| attendance.records.override | ● | ● | ● | ● | ❌ |
| attendance.records.export | ● | ● | ● | ● | ❌ |
| attendance.qr.issue | ● | ● | ● | ● | ❌ |
| attendance.face.checkin | ● | ● | ● | ● | ● |
| attendance.gps.verify | ● | ● | ● | ● | ● |
| attendance.gps.manage | ● | ● | ● | ❌ | ❌ |
| biometric.face.enroll | ● | ● | ● | ● | ● |
| biometric.face.manage | ● | ● | ● | ❌ | ❌ |
| biometric.face.view-logs | ● | ❌ | ❌ | ❌ | ❌ |
| biometric.data.export | ● | ❌ | ❌ | ❌ | ❌ |
| adjustment.request.create | ● | ● | ● | ● | ● |
| adjustment.request.review | ● | ● | ● | ● | ❌ |
| adjustment.request.view-all | ● | ● | ● | ❌ | ❌ |
| reports.view.own | ● | ● | ● | ● | ● |
| reports.view.department | ● | ● | ● | ○ | ❌ |
| reports.view.all | ● | ● | ❌ | ❌ | ❌ |
| reports.export | ● | ● | ● | ● | ❌ |
| reports.snapshot.manage | ● | ❌ | ❌ | ❌ | ❌ |
| member.portal.access | ● | ● | ● | ● | ● |
| member.history.view | ● | ● | ● | ● | ● |
| member.notification.view | ● | ● | ● | ● | ● |

> Chủ tổ chức dùng wildcard `*` → `PermissionCatalog::expand()` giải mã thành toàn bộ
> permission trừ `platform.*`.

## 3. Catalog permission

Tổng cộng **66** permission, chia theo module:

- **platform** (chỉ Super Admin): `platform.organizations.*`, `platform.plans.manage`,
  `platform.subscriptions.manage`, `platform.invoices.manage`, `platform.admins.manage`,
  `platform.notifications.broadcast`, `platform.logs.view`, `platform.metrics.view`.
- **organization**: hồ sơ, thương hiệu, tên miền, đơn vị, thành viên, giáo viên, học sinh,
  phân công lớp, khóa học giảng dạy, lớp học, môn học, tài khoản quản trị, thông báo,
  cài đặt, bảo mật, gói dịch vụ.
- **attendance**: `attendance.sessions.*`, `attendance.records.*`,
  `attendance.manual.mark`, `attendance.qr.issue`, `attendance.face.checkin`,
  `attendance.gps.verify`, `attendance.gps.manage`.
- **biometric**: `biometric.face.enroll`, `biometric.face.manage`,
  `biometric.face.view-logs`, `biometric.data.export`.
- **adjustment**: `adjustment.request.create`, `.review`, `.view-all`.
- **reports**: `reports.view.own`, `.department`, `.all`, `reports.export`,
  `reports.snapshot.manage`.
- **member**: `member.portal.access`, `member.history.view`, `member.notification.view`.

> ⚠️ Hai quyền `organization.roles.view` / `organization.roles.manage` **đã bị gỡ**
> (không còn màn hình phân quyền).

## 4. Phạm vi dữ liệu (Scope)

Permission trả lời "được làm gì"; Scope trả lời "được làm với dữ liệu nào".
Mỗi policy kiểm tra cả hai.

### 4.1. Bốn mức phạm vi (`roles.scope_level`)

| Mức | Ý nghĩa | Vai trò mặc định |
|---|---|---|
| `organization` | Toàn bộ tổ chức | `org-owner` |
| `department` | Đơn vị của thành viên **+ các đơn vị con** (`DepartmentService::descendantIds`) | `dept-head` |
| `class` | Các lớp được phân công phụ trách (`teaching_assignments`) hoặc lớp chủ nhiệm | `instructor` |
| `self` | Chỉ bản thân | `student` |

**Nguồn sự thật:** `App\Services\Rbac\RoleScopeResolver::scopeLevel($user, $org)` trả về mức
**rộng nhất** trong các vai trò người dùng đang có (từ cả `user_roles` lẫn
`organization_member_roles`). Mặc định `self`.

### 4.2. Phạm vi thành viên

`App\Services\Organization\MemberScope` lọc truy vấn thành viên:

| Điều kiện | Phạm vi |
|---|---|
| scope `organization` **và** có `organization.members.manage` hoặc `organization.teachers.manage` | Toàn bộ thành viên của tổ chức |
| scope `department` | Thành viên trong đơn vị của mình + các đơn vị con |
| scope `class` | **Chỉ sinh viên** thuộc lớp được phân công (`teaching_assignments`) |

### 4.3. Quy tắc phản hồi

- Yêu cầu nằm **ngoài phạm vi** → **404** (không rò rỉ sự tồn tại của bản ghi).
- Thao tác quản lý vượt quyền → **403** kèm thông báo tiếng Việt.
  Kiểm tra quyền **trước** kiểm tra phạm vi trong `OrganizationMemberController::update()`,
  nên "đổi vai trò sang giảng viên" trả về 403 (không đủ quyền) thay vì 404.
- Phiên điểm danh **không thuộc lớp nào** (điểm danh chung) → mọi người có
  `adjustment.request.review` đều xử lý được.

### 4.4. Phạm vi theo lớp của giảng viên

Nguồn sự thật cho "giảng viên này phụ trách lớp này" là bảng `teaching_assignments`
(`organization_id`, `class_id`, `member_id`, `starts_on`, `ends_on`), được đồng bộ tự động
khi quản trị gán/huỷ giảng viên khỏi lớp (`ClassRoomController::addMember()` /
`removeMember()`).

| Service | Trách nhiệm |
|---|---|
| `MemberManagementService` | Chặn thao tác quản lý thành viên theo **nhóm người** (`roles.member_kind`): `assertCanManage()` / `assertCanManageType()`. Quản trị (`organization.members.manage`) quản lý được tất cả; `organization.teachers.manage` chỉ giáo viên; `organization.students.manage` chỉ học sinh. |
| `MemberScope` | Lọc **phạm vi thành viên** theo lớp phụ trách: `isUnrestricted()`, `classIds()`, `scopedStudentIds()`, `canView()`, `apply()`. |
| `TeachingCourseService` | Lọc **phạm vi khóa học**: `scope()` — giảng viên chỉ thấy khóa học của mình, quản trị thấy toàn bộ. `enrollFromClasses()` gom sinh viên từ nhiều lớp (dedupe theo `member_id`). |
| `AdjustmentReviewScope` | Lọc phạm vi duyệt yêu cầu điều chỉnh theo **lớp phụ trách**: `canReviewClass()`, `canReview()`, `apply()`. `isUnrestricted()` = có `adjustment.request.view-all`. |

## 5. Menu theo vai trò

Menu được sinh bởi `App\Support\Navigation::forUser()`:

| Vai trò | Nhóm menu |
|---|---|
| **Super Admin** | Quản trị nền tảng: Tổ chức · Gói dịch vụ · Thuê bao · Thanh toán · Thông báo · Nhật ký |
| **Chủ tổ chức / Trưởng đơn vị** | 4 nhóm **phẳng**: Nhân sự (**Tài khoản** · Lớp học · Môn học) · Điểm danh (Phiên điểm danh · Vị trí điểm danh · Yêu cầu điều chỉnh) · Báo cáo · Cấu hình (Cài đặt tổ chức · Gói dịch vụ) |
| **Giảng viên** | Giảng dạy (Khóa học của tôi · Lớp của tôi · **Sinh viên của tôi**) · Điểm danh · Báo cáo · Cá nhân (Cổng thành viên) |
| **Sinh viên** | Cổng thành viên |

- mỗi tầng có **một** catalog menu riêng → không trùng route giữa các tầng;
- mục có route không tồn tại → bị loại khỏi menu;
- mục không đủ quyền → bị ẩn (kể cả nhóm cha nếu không còn mục con nào).

> 💡 **Hồ sơ của tôi** (`account.settings`) và **Hộp thư** (`notifications.index`) không
> nằm trong sidebar mà nằm ở **menu tài khoản góc trên phải** (avatar).

### 5.1. Trang "Tài khoản" — hub quản lý thành viên

`GET /organization/members` gộp **Giáo viên · Học sinh · Tài khoản quản trị** trong
3 tab (`?group=teachers|students|accounts`). Mặc định là tab "Giảng viên".

> ✂️ Đã **xoá tab "Tất cả"** — giao diện được tinh gọn, ưu tiên danh sách bên dưới
> (bỏ 4 thẻ thống kê ở đầu trang, gộp ô lọc về 1 hàng).

| Tab | Nút | Quyền | Vai trò tạo |
|---|---|---|---|
| `teachers` | + Thêm Giảng viên | `organization.members.manage` / `organization.teachers.manage` | Cố định `instructor` |
| `students` | + Thêm Học sinh | `organization.members.manage` / `organization.students.manage` | Cố định `student` |
| `accounts` | + Thêm tài khoản Quản trị viên | `organization.accounts.manage` | Cố định `org-admin` — User-only (không tạo `organization_members`) |

> 🔒 Khi ở tab cố định, **server quyết định vai trò** — giá trị `role` gửi lên từ
> client bị bỏ qua (`POST /organization/members` với `group=teachers` luôn tạo
> `instructor`). Endpoint tài khoản quản trị là `POST /organization/members/accounts`
> — tách riêng vì không tạo `organization_members` (chỉ tạo `users` + gán vai trò).

#### CRUD tài khoản Quản trị viên (độc quyền Chủ tổ chức)

| Hành động | Endpoint | Quyền |
|---|---|---|
| Tạo | `POST /organization/members/accounts` | `organization.accounts.manage` |
| Sửa (tên, email, mật khẩu) | `PUT /organization/members/accounts/{user}` | `organization.accounts.manage` |
| Xoá | `DELETE /organization/members/accounts/{user}` | `organization.accounts.manage` |
| Gửi link đặt lại mật khẩu | `POST /organization/members/{user}/reset-link` | `accounts.reset-password` **hoặc** `accounts.manage` |
| Đặt lại mật khẩu trực tiếp | `POST /organization/members/{user}/reset-password-direct` | `accounts.reset-password` **hoặc** `accounts.manage` |

- Tài khoản Quản trị viên là **User-only** — không có hồ sơ `organization_members`.
- Không thể xoá tài khoản **chủ tổ chức** (`roles.is_owner = 1`) hay tài khoản
  **đang đăng nhập**.
- Quản trị viên (`org-admin`) **không** có `organization.accounts.manage` →
  gọi các endpoint trên sẽ nhận **403**, và tab "Tài khoản quản trị" cũng không hiện
  với họ (vì cũng không có `organization.accounts.reset-password`).
- Mỗi tổ chức có **đúng 1** tài khoản Chủ tổ chức — không thêm / sửa / xoá được
  tài khoản chủ tổ chức khác.

### 5.2. Mã thành viên & mật khẩu

- **Mã thành viên** tự sinh theo tiền tố vai trò nếu không nhập: `GV-*` (giảng viên),
  `SV-*` (sinh viên), `NV-*` (nhân viên) — xem `Role::codePrefix()`.
- **Mật khẩu ban đầu = ngày sinh dạng `ddmmyyyy`** (bắt buộc có ngày sinh), và bị buộc
  đổi ở lần đăng nhập đầu tiên (`users.must_change_password`).

## 6. Cơ chế phân quyền trong code

```mermaid
flowchart LR
    R[Route + middleware auth] --> T[Tenant middleware]
    T --> P{Policy can?}
    P -->|không| F[403 / 404 nếu chéo tenant]
    P -->|có| S[Service + Scope lọc query]
    S --> A[Audit log]
```

1. **Route**: middleware `auth` + `tenant` + `permission:*`.
2. **Controller**: `$this->management->assertCanManage*()` (quyền quản lý thành viên).
3. **Gate**: `Gate::before` cho super admin bypass; nếu không thì so permission theo vai trò
   (`user_roles` **hoặc** `organization_member_roles`).
4. **Query layer**: model global scope tenant + policy scope dữ liệu.
5. **View**: Blade `@can` để ẩn nút không được phép (chỉ là UX, không phải bảo mật).
6. **Audit**: hành động nhạy cảm ghi `activity_logs` với `action` cụ thể.

## 7. Cấp phát vai trò chuẩn

Bộ 5 vai trò được cấp phát tự động (`OrganizationRoleService::ensureStandardRoles()`)
khi:

- Super Admin duyệt một tổ chức đăng ký mới (`POST /platform/organizations/{id}/approve`).
- Một tổ chức tự đăng ký (`POST /register`) — tài khoản quản trị được gán `org-owner`.
- Super Admin duyệt một **yêu cầu thuê bao** (`POST /platform/subscriptions/{id}/approve`).

`ensureStandardRoles()` là idempotent — chạy lại không làm thay đổi kết quả.
Dùng `ResyncOrganizationRolesSeeder` để đồng bộ lại khi catalog permission thay đổi.

## 8. Dọn dẹp dữ liệu (migrations)

| Migration | Nội dung |
|---|---|
| `2026_11_14_000002_create_permission_user_table` | (đã bị gỡ) |
| `2026_11_14_000004_add_member_kind_and_owner_to_roles_table` | Thêm `roles.member_kind`, `roles.is_owner` |
| `2026_11_14_000005_backfill_member_roles_from_member_type` | Chuyển `member_type` cũ → vai trò mới |
| `2026_11_14_000006_drop_member_type_from_organization_members` | Xoá cột `member_type` |
| `2026_11_14_000007_cleanup_roles_and_permissions` | Xoá bảng `permission_user`, xoá vai trò `org-admin`/`hr-staff`/`staff`/tùy chỉnh, chuyển người dùng sang vai trò hệ thống còn lại, dọn dòng trùng |
| `2026_11_14_000008_add_role_id_to_organization_members` | Thêm `organization_members.role_id` (khóa chính 1 vai trò / thành viên) |

## 9. Kiểm thử

| File | Phạm vi |
|---|---|
| `tests/Feature/FourRolesTest.php` | 5 vai trò cố định, 1 tài khoản = 1 vai trò, `member_type` & `permission_user` đã gỡ, ma trận quyền |
| `tests/Feature/AuthorizationTest.php` | Ma trận quyền theo vai trò |
| `tests/Feature/OrganizationAccountManagementTest.php` | CRUD tài khoản Quản trị viên (chỉ chủ tổ chức), phạm vi toàn trường vs khoa |
| `tests/Feature/AuthorizationTest.php` | Ma trận quyền theo vai trò |
| `tests/Feature/OrganizationManagementTest.php` | Quản lý thành viên, đổi vai trò, tab tài khoản |
| `tests/Feature/SchoolOrganizationTest.php` | Mô hình trường học (quản trị → giáo viên → học sinh) |
| `tests/Feature/VerticalOrganizationTest.php` | Nhãn & vai trò theo vertical |
| `tests/Feature/PermissionSyncTest.php` | Đồng bộ catalog ↔ DB |

Chạy toàn bộ: `php artisan test`.
