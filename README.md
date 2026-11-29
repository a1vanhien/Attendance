# Smart Attendance Platform

Nền tảng quản lý điểm danh thông minh đa tổ chức (multi-tenant SaaS), được định hướng cho **tổ chức = trường học**.

> 🏫 **Mô hình nghiệp vụ 3 tầng**
>
> ```
> Quản trị tổ chức  ──quản lý──▶  GIÁO VIÊN  ──quản lý──▶  HỌC SINH
> ```
>
> - **Quản trị tổ chức** (chủ trường) tạo giáo viên, gán giáo viên phụ trách lớp.
> - **Giáo viên** quản lý học sinh, mở phiên điểm danh, duyệt yêu cầu điều chỉnh
>   **của các lớp mình phụ trách** (có thể duyệt đúng đề xuất hoặc **điều chỉnh** sang
>   trạng thái khác).
> - **Học sinh** tự điểm danh (QR / khuôn mặt / GPS) và gửi **yêu cầu điều chỉnh**
>   ngay tại cổng thành viên.
>
> Doanh nghiệp & trung tâm đào tạo sẽ được mở ở giai đoạn sau.

## Công nghệ

| Thành phần | Công nghệ |
|---|---|
| Backend | PHP 8.3 · Laravel 12 |
| Frontend | Blade · Bootstrap 5 · Chart.js · Vite |
| Cơ sở dữ liệu | MySQL 8 (dev nhanh dùng SQLite) |
| AI Service | Python 3.11 · FastAPI · InsightFace (`buffalo_l`) |
| Realtime | Laravel Reverb (WebSocket) |
| Hạ tầng | Redis · Docker · Nginx |

## Cấu trúc thư mục

```
Attendance/
├── backend/          # Ứng dụng Laravel (API + Web UI)
├── ai-service/       # Microservice FastAPI nhận diện khuôn mặt
├── docker/           # Dockerfile & docker-compose cho môi trường dev
├── scripts/          # Script vận hành (backup.sh)
├── docs/             # 26 tài liệu kiến trúc & đặc tả (gồm user-manuals/)
└── .github/workflows/ci.yml
```

## Chạy nhanh (không Docker)

### 1. Backend

```bash
cd backend
composer install
npm install
cp .env.example .env
php artisan key:generate

# Dev nhanh dùng SQLite
php artisan migrate --seed
npm run build
php artisan serve
```

Mở <http://127.0.0.1:8000>.

Tài khoản mẫu (mật khẩu đều là `password`):

| Vai trò | Email |
|---|---|
| Super Admin nền tảng | `admin@smart-attendance.local` |
| Chủ tổ chức demo | `owner@demo.local` |

### 1b. Chạy trên Apache của XAMPP (MySQL)

Nếu bạn muốn chạy bằng Apache thay vì `artisan serve`, xem hướng dẫn đầy đủ tại
[`docs/xampp-apache-setup.md`](docs/xampp-apache-setup.md).

Tóm tắt nhanh:

1. **Cấu hình MySQL** — MariaDB của XAMPP cần `explicit_defaults_for_timestamp=1` trong
   `C:\xampp\mysql\bin\my.ini` (mục `[mysqld]`), nếu không migration sẽ lỗi
   `Invalid default value for 'expires_at'`.
2. **`.env`** — đổi sang MySQL và trỏ `APP_URL` về địa chỉ Apache:

   ```dotenv
   APP_URL=http://127.0.0.1:8080
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=smart_attendance
   DB_USERNAME=root
   DB_PASSWORD=
   BIOMETRIC_ENC_KEY=<chuỗi 32 byte>
   ```
3. **VirtualHost** — thêm vào `C:\xampp\apache\conf\extra\httpd-vhosts.conf`:

   ```apache
   <VirtualHost *:8080>
       ServerName attendance.local
       DocumentRoot "C:/xampp/htdocs/Attendance/backend/public"
       <Directory "C:/xampp/htdocs/Attendance/backend/public">
           Options -Indexes +FollowSymLinks
           AllowOverride All
           Require all granted
       </Directory>
   </VirtualHost>
   ```
   Kèm `Listen 8080` trong `C:\xampp\apache\conf\httpd.conf`.
4. **Khởi tạo & chạy**:

   ```bash
   php artisan migrate:fresh --seed --force
   php artisan storage:link
   php artisan config:clear
   php artisan queue:work --tries=3
   php artisan schedule:work
   ```

Mở <http://127.0.0.1:8080>.

> **Lưu ý**: `php artisan db:show` lỗi trên MariaDB 10.4 (thiếu bảng
> `performance_schema.session_status`) — đây là hạn chế của lệnh, không ảnh hưởng ứng dụng.

### 2. AI Service

```bash
cd ai-service
python -m venv .venv
# Windows: .venv\Scripts\activate
pip install -r requirements.txt
cp .env.example .env
uvicorn app.main:app --reload --port 8001
```

Kiểm tra: <http://127.0.0.1:8001/health>.

## Chạy bằng Docker Compose

```bash
cd docker
cp .env.example .env
docker compose up -d --build
```

| Dịch vụ | Địa chỉ |
|---|---|
| Web (Nginx) | <http://localhost:8080> |
| Vite dev server | <http://localhost:5173> |
| MySQL | `localhost:3307` |
| Redis | `localhost:6380` |
| Reverb | `localhost:8081` |
| AI Service | <http://localhost:8000> |

## Lối vào hệ thống

Mở <http://127.0.0.1:8080> → trang chủ công khai.

| Đường dẫn | Dùng cho |
|---|---|
| `/` | Trang chủ công khai (giới thiệu nền tảng, tính năng, lối vào) |
| `/login` | Đăng nhập dành cho nhân viên / quản trị tổ chức / Super Admin |
| `/member/login` | Đăng nhập riêng cho **sinh viên / học viên** → vào thẳng cổng thành viên |
| `/register` | **Đăng ký tổ chức mới** (hồ sơ chờ Super Admin duyệt) |
| `/dashboard` | Tổng quan tổ chức (quản trị tổ chức) |
| `/member` | Cổng thành viên: điểm danh, lịch sử, yêu cầu điều chỉnh |
| `/platform` | Quản trị nền tảng (Super Admin) |

Sau khi đăng nhập, hệ thống tự chuyển bạn tới đúng khu vực theo vai trò.

## Kiểm thử

```bash
cd backend
php artisan test          # 264 test: cách ly tenant, phân quyền, điểm danh, AI, GPS, báo cáo, thanh toán, bảo mật, lối vào công khai

cd ../ai-service
pytest -q                 # test matcher & liveness
```

### Đo hiệu năng (GĐ9)

```bash
cd backend
# Nạp dữ liệu mẫu quy mô lớn (5 tổ chức, 5.000 thành viên, 1.000 phiên)
php artisan db:seed --class=DemoDataSeeder --force

# Đo p50/p90/p95/p99 của các truy vấn báo cáo
php artisan attendance:benchmark --organization=dai-hoc-bach-khoa --iterations=10 --days=90
```

### Kiểm tra sức khoẻ hệ thống (GĐ9)

```bash
curl http://127.0.0.1:8080/ops/livez    # tiến trình còn sống
curl http://127.0.0.1:8080/ops/readyz   # sẵn sàng nhận traffic
curl http://127.0.0.1:8080/ops/healthz  # kiểm tra đầy đủ
curl http://127.0.0.1:8080/ops/metrics  # chỉ số vận hành
```

## Cách ly tenant (4 lớp)

1. **Global scope** — `BaseTenantModel` + `OrganizationScope` tự động thêm `where organization_id = ?`.
2. **Middleware** — `EnsureTenantContext` xác thực tổ chức qua path prefix `/org/{slug}`, header `X-Organization`, subdomain hoặc session.
3. **Từ chối 404** — truy cập chéo tenant trả `404` (không phải `403`) để không rò rỉ sự tồn tại dữ liệu.
4. **Test tự động** — `tests/Feature/TenantIsolationTest.php`.

Truy vấn nền tảng (Super Admin) dùng tường minh `->acrossOrganizations()`.

## Phân quyền

2 tầng, xem `docs/authorization.md`:

- **Nền tảng**: `is_platform_admin` — bypass mọi quyền, **trừ** dữ liệu sinh trắc học.
- **Tổ chức**: `org-owner`, `org-admin`, `dept-head`, `instructor`, `hr-staff`, `staff`, `student`.

Quyền riêng cho mô hình trường học:

| Permission | Ý nghĩa | Ai có |
|---|---|---|
| `organization.teachers.manage` | Quản lý giáo viên | owner, admin |
| `organization.students.manage` | Quản lý học sinh | owner, admin, dept-head, instructor |
| `organization.teachers.assign` | Phân công giáo viên phụ trách lớp | owner, admin, dept-head |
| `adjustment.request.view-all` | Duyệt mọi yêu cầu điều chỉnh | owner, admin |

Giáo viên (`instructor`) chỉ duyệt được yêu cầu của **lớp mình phụ trách**
(`teaching_assignments`); yêu cầu ngoài phạm vi trả về **404**.

## Tài liệu

| File | Nội dung |
|---|---|
| `docs/requirements.md` | Yêu cầu chức năng & phi chức năng theo 7 phân hệ (G = Trường học) |
| `docs/architecture.md` | Kiến trúc tổng thể, chiến lược multi-tenant, hợp đồng AI |
| `docs/database.md` | 30 bảng, DDL MySQL, chỉ mục, ERD |
| `docs/authorization.md` | Ma trận RBAC 2 tầng, 40+ permission, phạm vi dữ liệu |
| `docs/api.md` | Hợp đồng REST `/api/v1/*`, mã lỗi, rate limit, sự kiện WebSocket |
| `docs/ai-service.md` | Kiến trúc FastAPI, InsightFace, pipeline liveness |
| `docs/xampp-apache-setup.md` | **Chạy trên Apache + MySQL của XAMPP** |
| `docs/threat-model.md` | Ma trận STRIDE, 13 vector tấn công |
| `docs/data-retention.md` | Thời hạn lưu trữ, DSR, chuẩn mã hóa |
| `docs/roadmap.md` | Lộ trình 10 giai đoạn (P0–P9) |
| `docs/folder-structure.md` | Quy ước cấu trúc thư mục |
| `docs/attendance-core.md` | GĐ3 — điểm danh QR + thủ công |
| `docs/face-biometrics.md` | GĐ4 — sinh trắc học khuôn mặt & liveness |
| `docs/gps-realtime.md` | GĐ5 — GPS geofencing & realtime |
| `docs/member-portal.md` | GĐ6 — cổng thành viên & yêu cầu điều chỉnh |
| `docs/reporting-and-export.md` | GĐ7 — báo cáo, xuất Excel, snapshot |
| `docs/billing-and-security.md` | GĐ8 — thuê bao, hóa đơn, hạn mức, MFA/IP whitelist, branding, broadcast, hardening |
| `docs/runbook.md` | GĐ9 — triển khai, rollback, sao lưu tự động, khôi phục, ứng cứu sự cố |
| `docs/production-readiness.md` | GĐ9 — Nginx, TLS, PHP-FPM, Redis, Supervisor, Prometheus, checklist go-live |
| `docs/uat-checklist.md` | GĐ9 — 12 nhóm kịch bản UAT cho 2 tổ chức pilot |
| `docs/user-manuals/` | GĐ9 — sổ tay 4 vai trò: Super Admin, Org Admin, Giảng viên, Thành viên |

## Lộ trình

Xem `docs/roadmap.md`. Các giai đoạn đã hoàn thành:

- **GĐ0** — Khởi tạo repo, CI, Laravel + FastAPI + Docker, lớp cách ly tenant, layout UI, test.
- **GĐ1** — Migration nền tảng (30 bảng), auth, RBAC 2 tầng, UI Super Admin (tổ chức / gói / thuê bao / hóa đơn).
- **GĐ2** — Cấu trúc tổ chức dạng cây, quản lý thành viên, vai trò & phân quyền tùy chỉnh, lớp/khóa học.
- **GĐ3** — Điểm danh QR động + thủ công, vòng đời phiên, log điểm danh, web component quét QR.
- **GĐ4** — AI khuôn mặt & liveness (InsightFace), embedding mã hóa AES-256-GCM, đăng ký multi-sample.
- **GĐ5** — GPS geofencing (Haversine) + phát hiện GPS giả lập, realtime Laravel Reverb.
- **GĐ6** — Cổng thành viên, luồng yêu cầu điều chỉnh, thông báo, PWA.
- **GĐ7** — Báo cáo & xuất Excel: tổng hợp theo đơn vị/lớp/khóa học, xuất Excel nền qua queue, snapshot báo cáo, composite index.
- **GĐ8** — Thanh toán & hardening: quản lý gói/thuê bao, hóa đơn thủ công, hạn mức quota, cảnh báo hạn dùng & tự khoá, MFA + IP whitelist, branding theo tổ chức, broadcast nền tảng, CSP/rate limit/mã hóa cột nhạy cảm, job bảo trì định kỳ.
- **GĐ9** — UAT & vận hành: dữ liệu mẫu 5.000 thành viên/1.000 phiên (tất định, idempotent), benchmark p95 đạt SLO, kiểm thử bảo mật 22 test (vá 2 lỗ hổng cross-tenant + bổ sung bảng `personal_access_tokens` bị thiếu), health check `/ops/*`, dashboard vận hành, runbook, cấu hình production Nginx/TLS/backup/Prometheus, 4 sổ tay người dùng.
