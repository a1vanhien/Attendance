# Smart Attendance Platform — Kiến trúc tổng thể

## 1. Nguyên tắc kiến trúc

| Nguyên tắc | Áp dụng cụ thể |
|---|---|
| Multi-tenant từ đầu | `organization_id` trên mọi bảng nghiệp vụ + global scope + middleware |
| Tách biệt AI | FastAPI là service độc lập, giao tiếp qua REST nội bộ, không truy cập DB trực tiếp |
| Stateless web tier | Laravel không giữ state phiên; state nằm ở MySQL/Redis/Reverb |
| Cấu hình theo tenant | Mọi tham số nghiệp vụ đọc từ `organization_settings`/`settings`, không hardcode |
| Audit-first | Mọi thay đổi trạng thái nghiệp vụ đều ghi `activity_logs` |
| Bảo mật sinh trắc học | Dữ liệu khuôn mặt nằm ở bảng riêng, mã hóa cột, tách quyền truy cập |

## 2. Sơ đồ tổng thể

```mermaid
flowchart TB
    subgraph clients [Lớp Client]
        SA_UI[Super Admin UI]
        OA_UI[Org Admin UI]
        INSTR_UI[Giảng viên UI]
        MEM_UI[Member Portal PWA]
        SUPER_ADMIN[Super Admin]
    end

    subgraph edge [Edge - Nginx]
        NGX[Nginx TLS + Static + Rate limit]
    end

    subgraph app [Laravel 12 / PHP 8.3]
        WEB[Web Blade + Bootstrap 5]
        API[REST API /api/v1]
        MID[Middleware: Tenant, RBAC, Quota, Signature]
        SVC[Domain Services]
        EVT[Events + Listeners]
        JOB[Queues: Redis]
        EVB[Laravel Reverb WebSocket]
    end

    subgraph ai [AI Service - Python FastAPI]
        FACE[Face Recognition - InsightFace]
        LIVE[Liveness Detection]
        FEAT[Feature Store - Redis / Postgres]
    end

    subgraph data [Data]
        MYSQL[(MySQL 8)]
        REDIS[(Redis: Cache, Queue, Limiter)]
        FS[(Object Storage: ảnh tạm, export)]
    end

    clients --> NGX
    NGX --> WEB
    NGX --> API
    WEB --> MID
    API --> MID
    MID --> SVC
    SVC --> MYSQL
    SVC --> REDIS
    SVC --> EVT
    EVT --> JOB
    JOB --> SVC
    SVC --> EVB
    EVB --> INSTR_UI
    SVC -->|"HTTPS + service token"| FACE
    FACE --> LIVE
    FACE --> FEAT
    FACE --> FS
```

## 3. Quyết định kiến trúc chi tiết

### 3.1. Multi-tenant: Shared database + `organization_id`

**Quyết định**: Một MySQL duy nhất, mọi bảng nghiệp vụ có `organization_id` (FK → `organizations.id`).

**Lý do**
- Mở rộng tới hàng nghìn tổ chức dễ: thêm tenant = thêm row, không cần cấp phát DB, backup, migrate.
- Chi phí vận hành thấp hơn nhiều so với DB-per-tenant.
- Bảo mật đạt được bằng kỹ thuật chứ không chỉ bằng convention.

**Cơ chế đảm bảo cách ly (4 lớp)**
1. `BelongsToOrganization` trait + `OrganizationScope` global scope tự động thêm `where organization_id = ?`.
2. `EnsureTenantContext` middleware: xác thực tenant từ subdomain → session/host cache → resolve `currentOrganization`; chặn nếu user không thuộc tenant.
3. `TenantAware` repository layer: các truy vấn nhạy cảm đi qua service có `organization_id` bắt buộc, không cho gọi model trực tiếp từ controller.
4. Kiểm thử tự động (`tests/Feature/TenantIsolationTest.php`): tạo 2 tổ chức, tự động assert mọi endpoint trả 404 khi đổi tenant.

**Quy ước bắt buộc**
- Mọi model nghiệp vụ kế thừa `BaseTenantModel`.
- Bảng nền tảng (users, organizations, plans, subscriptions, notifications_global) **không** có tenant scope, được truy cập qua service riêng (`Platform\...`).
- Index bắt buộc: mọi index đều bắt đầu bằng `organization_id`.

### 3.2. Xác định tenant hiện tại

Cơ chế theo thứ tự ưu tiên:
1. Subdomain: `{slug}.smart-attendance.vn` → tra `organizations.slug` (cache Redis TTL 300s).
2. API: header `X-Organization` hoặc token của user (token gắn sẵn `organization_id`).
3. Session đã đăng nhập.
4. Không xác định được → 404.

### 3.3. Phân tách AI Service

**Quyết định**: FastAPI chạy container riêng, stateless về nghiệp vụ, giao tiếp `POST /api/v1/recognize` và `POST /api/v1/enroll` với header `X-Service-Token`.

**Lý do**
- InsightFace cần `onnxruntime` + model Caffe/PyTorch nặng; đóng gói riêng giữ image Laravel nhỏ gọn, deploy độc lập, scale riêng theo tải.
- Laravel không bao giờ chạy inference → không bị block event loop khi nhận diện hàng loạt.
- Có thể thay model (ArcFace → Facenet) mà không ảnh hưởng nghiệp vụ.

**Hợp đồng dữ liệu**
- Laravel gửi: `member_id`, `organization_id`, ảnh base64 hoặc upload multipart, `nonce`.
- AI trả: `matched`, `member_id`, `similarity`, `liveness_passed`, `reason`, `quality_score`.
- AI **không** quyết định trạng thái điểm danh — Laravel áp dụng luật (đã điểm danh? quá hạn? vượt quota?).

**Bảo mật**: service token đọc từ secret manager, rotate được, mọi request AI ghi vào `ai_inference_logs` (không lưu ảnh chỉ lưu hash + metadata).

### 3.4. Realtime

**Quyết định**: Laravel Reverb (WebSocket) cho realtime; Redis làm broadcast backend.

**Kênh**: `attendance.session.{session_id}` — chỉ thành viên phiên điểm danh + giảng viên được subscribe; payload chỉ chứa dữ liệu tối thiểu (tên đã mask tùy quyền).

**Fallback**: nếu WebSocket lỗi, UI polling mỗi 10s qua REST `/sessions/{id}/records`.

### 3.5. QR động

```mermaid
sequenceDiagram
    participant I as Giảng viên
    participant L as Laravel
    participant Q as QR Provider
    participant M as Member App
    L->>L>Sinh session_token, nonce, issued_at, exp = now+30s
    L->>L>Tạo chữ ký HMAC-SHA256(payload, APP_KEY) + payload base64url
    L-->>I:Trả QR (URL + chữ ký)
    I-->>M:Hiển thị QR
    M->>L:POST /attendance/scan (payload, chữ ký, ảnh chụp nếu cần)
    L->>L:Verify chữ ký, kiểm tra exp, kiểm tra nonce chưa dùng
    L->>L:Ghi nonce vào Redis (TTL = exp) → chặn phát lại
    L-->>M:Kết quả điểm danh
```

**Quyết định**: Token ngắn hạn (mặc định 30s, cấu hình 15–60s), ký HMAC-SHA256 bằng `APP_KEY`, nonce 1-lần lưu Redis TTL = hạn token, cấu hình được theo tổ chức và theo phiên.

### 3.6. GPS

- HTML5 `navigator.geolocation` với `enableHighAccuracy: true`.
- Kiểm tra `accuracy <= 50m` và `timestamp` trong 60s gần nhất (chống cache vị trí).
- Phát hiện mock provider (Android emulator / devtools) qua `position.coords` bất thường + kiểm tra `navigator.permissions` và dấu hiệu phần mềm giả lập → từ chối ghi "có mặt".
- Bán kính mặc định 150m, cấu hình theo tổ chức/phiên.
- Cơ chế quyền riêng tư: tọa độ chính xác chỉ gửi khi cần xác thực; lưu `distance_meters` + bo xung tròn thô để giảm rủi ro truy vết.

### 3.7. Queue & tác vụ nền

| Queue | Việc | Ưu tiên |
|---|---|---|
| `default` | Job thông thường (gửi email, sinh báo cáo) | thấp |
| `attendance` | Ghi kết quả điểm danh khi AI bị timeout, tính lại trạng thái | cao |
| `exports` | Xuất Excel báo cáo lớn | thấp |
| `ai` | Đẩy ảnh vào hàng đợi AI khi tải cao | cao |
| `notifications` | Gửi email/broadcast thông báo | trung bình |
| `maintenance` | Dọn ảnh tạm, cắt log, cập nhật hạn dùng | thấp |

Cron (`schedule`): cập nhật trạng thái subscription theo ngày, cảnh báo hạn dùng, xóa ảnh sinh trắc học quá hạn, tổng hợp số liệu báo cáo.

### 3.8. Cache

| Dữ liệu | Nơi lưu | TTL |
|---|---|---|
| Tenant theo slug | Redis | 300s |
| Cấu hình/methods của tổ chức | Redis | 300s, invalidate khi sửa |
| Số liệu dashboard | Redis | 60s |
| Nonce QR | Redis | = hạn token |
| Rate limit | Redis | theo window |
| Hàng đợi | Redis | — |
| Cache query số liệu báo cáo | Redis | 300s |

### 3.9. Triển khai

```mermaid
flowchart LR
    CDN[DNS + CDN tĩnh] --> LB[Nginx LB]
    LB --> APP1[Laravel php-fpm x2]
    LB --> APP2[Laravel php-fpm x2]
    APP1 --> MYSQL[(MySQL primary)]
    APP2 --> MYSQL
    MYSQL --> REPL[(MySQL replica - đọc báo cáo)]
    APP1 --> REDIS[(Redis sentinel)]
    APP2 --> REDIS
    APP1 --> REV[Reverb node]
    APP2 --> REV
    APP1 --> AI[FastAPI x2 - CPU/GPU]
    APP2 --> AI
    AI --> REDIS
```

- Docker Compose cho môi trường dev/staging; môi trường production dùng Nginx + systemd hoặc Docker với `restart: unless-stopped`.
- CI/CD: GitHub Actions → test suite → build image → deploy theo nhánh.

## 4. Module hệ thống

### 4.1. Module nền tảng (không thuộc tenant)

| Module | Trách nhiệm | Bảng chính |
|---|---|---|
| `Platform` | Tổ chức, gói dịch vụ, subscription, thanh toán, thông báo toàn hệ thống, nhật ký | `organizations`, `plans`, `subscriptions`, `invoices`, `platform_notifications` |
| `Identity` | User, tài khoản, phiên đăng nhập, MFA, quyền nền tảng | `users`, `roles`, `permissions`, `sessions` |

### 4.2. Module nghiệp vụ (thuộc tenant)

| Module | Trách nhiệm | Bảng chính |
|---|---|---|
| `Organization` | Hồ sơ, cấu trúc đơn vị, cấu hình, branding | `organization_profiles`, `departments`, `organization_settings` |
| `Directory` | Thành viên, lớp, khóa học, môn học, phân công giảng viên | `members`, `courses`, `classes`, `class_members`, `teaching_assignments` |
| `Access` | RBAC trong tenant, phân quyền thành viên, override | `roles`, `permissions`, `role_permission`, `member_roles` |
| `Attendance` | Phiên điểm danh, kết quả, QR, xác thực đa phương thức, realtime | `attendance_sessions`, `attendance_records`, `qr_tokens`, `location_checks` |
| `Biometric` | Template khuôn mặt, lịch sử đăng ký, log truy cập | `face_templates`, `face_enrollments`, `biometric_access_logs` |
| `Adjustment` | Yêu cầu sửa điểm danh, duyệt/từ chối | `adjustment_requests`, `adjustment_attachments` |
| `Reporting` | Truy vấn tổng hợp, xuất Excel, lưu báo cáo | `report_snapshots`, `export_jobs` |
| `Notification` | Thông báo trong ứng dụng, email, template | `notifications`, `notification_templates` |

### 4.3. Ma trận tương tác module

```mermaid
flowchart LR
    Org[Organization] --> Dir[Directory]
    Org --> Access[Access]
    Org --> Att[Attendance]
    Access --> Dir
    Dir --> Att
    Att --> Bio[Biometric]
    Att --> Adj[Adjustment]
    Att --> Rep[Reporting]
    Dir --> Rep
    Adj --> Rep
    Org --> Notif[Notification]
    Att --> Notif
    Adj --> Notif
    Plat[Platform] --> Org
    Plat --> Plan[Subscription/Quota]
    Plan --> Org
```

Quy tắc phụ thuộc: module `Attendance` chỉ đọc `Directory` và `Biometric`; không module nào gọi chéo hai chiều trong cùng nghiệp vụ (tránh phụ thuộc vòng).

## 5. Bối cảnh ứng dụng trong Laravel

| Context | Nội dung |
|---|---|
| `Platform` | Nền tảng: tổ chức, gói, thanh toán, nhật ký |
| `Organization` | Quản trị tổ chức: đơn vị, thành viên, cấu hình, RBAC tenant |
| `Attendance` | Điểm danh: phiên, QR, GPS, khuôn mặt, realtime |
| `Member` | Cổng thành viên: đăng ký mặt, quét QR, lịch sử, yêu cầu điều chỉnh |
| `Reporting` | Báo cáo & xuất Excel |
| `MemberPortal` | Cổng thành viên (alias tên gọi khác của `Member`) |

Mỗi context có: `Http/Controllers`, `Models`, `Services`, `Policies`, `Resources` (API Resources), `Requests`, `Events`.

## 6. Lựa chọn kỹ thuật & thay thế đã cân nhắc

| Quyết định | Lựa chọn | Phương án thay thế bị loại | Lý do loại |
|---|---|---|---|
| Cơ sở dữ liệu tenant | Shared DB + `organization_id` | DB-per-tenant, schema-per-tenant | Vận hành phức tạp, không đáp ứng mở rộng hàng nghìn tổ chức |
| Blade + Bootstrap 5 | Giữ nguyên theo yêu cầu | React/Vue SPA | Yêu cầu bắt buộc; giảm rào cản triển khai |
| AI service | FastAPI + InsightFace | Gọi trực tiếp từ Laravel | Nặng, chặn request, khó scale |
| Realtime | Laravel Reverb | Pusher (trả phí), polling | Yêu cầu bắt buộc; Reverb miễn phí, tự host |
| Queue | Redis + Horizon | Database queue, SQS | Chậm, không đáp ứng độ trễ |
| QR | HMAC + nonce tự build | Gói QR bên thứ ba có backend | Không cần server-side state phức tạp; token ngắn hạn đủ chống lạm dụng |
| Quyền | RBAC + permission | ABAC toàn phần | Rõ ràng, dễ kiểm thử, đáp ứng yêu cầu RBAC |
| Liveness | FastAPI custom (blinks + motion + replay cache) | Thư viện thương mại | Chi phí, ràng buộc vendor |

## 7. Quan sát được & vận hành

- **Metrics**: số tổ chức, tổng thành viên, số phiên điểm danh/ngày, độ trễ p95 API, tỷ lệ nhận diện thành công, tỷ lệ liveness thất bại, hàng đợi job tồn đọng.
- **Healthcheck**: `/up` (Laravel), `/health` (FastAPI), ping MySQL/Redis.
- **Alert**: hết hạn subscription chưa xử lý, job fail > 10 lần, p95 > 800ms, AI error rate > 5%, dung lượng ảnh tạm > 80%.
- **Backup**: MySQL full hằng tuần + binlog liên tục; cấu hình Lưu trữ đối tượng versioning; khôi phục thử hằng tháng.

## 8. Rủi ro kiến trúc và giảm thiểu

| Rủi ro | Mức | Giảm thiểu |
|---|---|---|
| Rò rỉ tenant do quên `organization_id` | Cao | Global scope + trait bắt buộc + test tự động + review checklist |
| AI service sập ảnh hưởng điểm danh | Trung bình | Fallback sang QR/GPS/manual; timeout 5s; circuit breaker |
| Reverb mất kết nối | Thấp | Polling fallback tự động |
| MySQL chậm khi báo cáo nặng | Trung bình | Read replica, snapshot báo cáo, index phù hợp, giới hạn phạm vi ngày |
| Chi phí GPU AI tăng vọt | Trung bình | Chạy CPU mặc định, GPU theo queue `ai`, giám sát chi phí |
| Abusability API điểm danh | Cao | Rate limit, nonce QR, audit log, monitor anomaly |
