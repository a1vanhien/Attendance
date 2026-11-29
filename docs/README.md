# Smart Attendance Platform — Tài liệu dự án

Nền tảng SaaS quản lý điểm danh thông minh đa tổ chức.

## 1. Danh mục tài liệu

| Tài liệu | Nội dung | Đọc khi nào |
|---|---|---|
| [requirements.md](requirements.md) | Yêu cầu nghiệp vụ, 6 phân hệ, yêu cầu phi chức năng, rủi ro sản phẩm | Trước khi thiết kế tính năng |
| [architecture.md](architecture.md) | Kiến trúc tổng thể, quyết định kỹ thuật, module, mô hình multi-tenant, triển khai | Trước khi code |
| [database.md](database.md) | Schema chi tiết, ERD, index, quy tắc toàn vẹn dữ liệu | Trước khi viết migration |
| [authorization.md](authorization.md) | RBAC, vai trò, catalog permission, ma trận quyền, phạm vi dữ liệu | Trước khi xây phân quyền |
| [api.md](api.md) | Hợp đồng API, error code, rate limit, realtime event | Trước khi viết controller |
| [folder-structure.md](folder-structure.md) | Cấu trúc thư mục backend, ai-service, docker | Khi bắt đầu dự án |
| [roadmap.md](roadmap.md) | Kế hoạch triển khai 10 giai đoạn, ước lượng, cổng chất lượng | Khi lên kế hoạch sprint |
| [threat-model.md](threat-model.md) | Mô hình đe doạ STRIDE, 13 đe doạ, checklist review PR | Khi review code |
| [ai-service.md](ai-service.md) | Thiết kế FastAPI, InsightFace, liveness, ngưỡng, API | Khi làm phân hệ AI |
| [data-retention.md](data-retention.md) | Chính sách lưu giữ, quyền chủ thể dữ liệu, mã hóa, xóa dữ liệu | Khi thiết kế bảo mật dữ liệu |
| [attendance-core.md](attendance-core.md) | GĐ3 — điểm danh lõi: token QR động, vòng đời phiên, điểm danh thủ công, kiểm thử | Khi làm phân hệ điểm danh |
| [face-biometrics.md](face-biometrics.md) | GĐ4 — sinh trắc học: mã hóa embedding, đăng ký multi-sample, liveness, hiệu năng | Khi làm phân hệ AI khuôn mặt |
| [gps-realtime.md](gps-realtime.md) | GĐ5 — GPS geofencing: Haversine, phát hiện GPS giả lập, Reverb realtime, quota counter | Khi làm phân hệ định vị & realtime |
| [unified-checkin.md](unified-checkin.md) | GĐ5 — **luồng điểm danh hợp nhất theo phiên**: 1 nút điểm danh, QR dẫn tới link phiên, GPS+mặt+QR kết hợp | Khi làm luồng điểm danh của thành viên |
| [member-portal.md](member-portal.md) | GĐ6 — cổng thành viên: mã mời, yêu cầu điều chỉnh, duyệt, thông báo, PWA | Khi làm cổng thành viên & luồng điều chỉnh |
| [reporting-and-export.md](reporting-and-export.md) | GĐ7 — báo cáo: tổng hợp, phạm vi quyền, xuất Excel nền, snapshot, composite index | Khi làm phân hệ báo cáo & xuất Excel |
| [billing-and-security.md](billing-and-security.md) | GĐ8 — thanh toán: gói/thuê bao, hóa đơn, hạn mức, MFA/IP whitelist, branding, broadcast, hardening | Khi làm phân hệ thanh toán & bảo mật |
| [runbook.md](runbook.md) | GĐ9 — vận hành: triển khai, rollback, sao lưu tự động, khôi phục, ứng cứu sự cố | Khi triển khai lên production |
| [production-readiness.md](production-readiness.md) | GĐ9 — production: Nginx, TLS, PHP-FPM, Redis, Supervisor, Prometheus, checklist go-live | Khi chuẩn bị hạ tầng production |
| [uat-checklist.md](uat-checklist.md) | GĐ9 — UAT: 12 nhóm kịch bản cho 2 tổ chức pilot, biểu mẫu ghi nhận lỗi | Khi nghiệm thu với khách hàng thật |
| [user-manuals/](user-manuals/) | GĐ9 — sổ tay người dùng: Super Admin, Org Admin, Giảng viên, Thành viên | Khi đào tạo & hỗ trợ người dùng |
| [use-case-face-enrollment.md](use-case-face-enrollment.md) | **Đặc tả ca sử dụng UC-BIO-02 — đăng ký khuôn mặt** (luồng, quy tắc, AC, sơ đồ) | Khi triển khai/sửa đổi quy trình đăng ký sinh trắc học |
| [use-case-unified-checkin.md](use-case-unified-checkin.md) | **Đặc tả ca sử dụng UC-AT-07 — điểm danh hợp nhất theo phiên** | Khi triển khai/sửa đổi luồng điểm danh của thành viên |
| [diagrams/](diagrams/) | Sơ đồ Draw.io (`.drawio`): lưu đồ, sequence, ERD cho các ca sử dụng | Khi trình bày luồng nghiệp vụ |

## 2. Quyết định kiến trúc cốt lõi (tóm tắt)

| # | Quyết định | Lý do |
|---|---|---|
| 1 | Multi-tenant dùng **shared DB + `organization_id`** + global scope + middleware + test tự động | Mở rộng hàng nghìn tổ chức, vận hành đơn giản, cách ly vẫn bảo đảm bằng kỹ thuật |
| 2 | **FastAPI tách riêng**, không truy cập DB, giao tiếp qua REST + service token | InsightFace nặng; scale độc lập; Laravel không bị block |
| 3 | **QR động** ký HMAC-SHA256, TTL ngắn, nonce 1-lần trong Redis | Chống chụp màn hình và phát lại |
| 4 | **RBAC** 2 tầng (nền tảng / tổ chức) + phạm vi dữ liệu theo vai trò | Đáp ứng yêu cầu RBAC, linh hoạt cho từng tổ chức |
| 5 | **Thanh toán thủ công** ở giai đoạn đầu, không cổng thanh toán tự động | Giảm rủi ro tích hợp, đủ cho vận hành nội bộ |
| 6 | **Embedding mã hóa AES-256-GCM**, ảnh tham chiếu tự xóa sau 30 ngày | Bảo vệ dữ liệu sinh trắc học |
| 7 | **Redis** cho cache, queue, rate limit, nonce QR, Reverb broadcast | Hiệu năng và độ trễ realtime |
| 8 | **Laravel Reverb** cho realtime, fallback polling | Đáp ứng yêu cầu, không phụ thuộc dịch vụ trả phí |

## 3. Công nghệ (giữ nguyên theo yêu cầu)

| Thành phần | Công nghệ |
|---|---|
| Backend | PHP 8.3 + Laravel 12 (RESTful API, Sanctum) |
| Frontend | Blade + Bootstrap 5 + JavaScript + Chart.js |
| Database | MySQL 8 |
| AI | Python + FastAPI + InsightFace + Liveness Detection |
| QR | Token ký số HMAC-SHA256 + nonce chống phát lại |
| GPS | HTML5 Geolocation API |
| Realtime | Laravel Reverb (WebSocket) |
| Cache/Queue | Redis |
| Triển khai | Linux + Nginx + Docker |

## 4. Cấu trúc dự án

```text
smart-attendance/
├── backend/        # Laravel
├── ai-service/     # Python FastAPI
├── docs/           # tài liệu (thư mục này)
├── docker/         # Nginx, Dockerfiles
└── README.md
```

Chi tiết: [folder-structure.md](folder-structure.md)

## 5. Lộ trình

```mermaid
flowchart LR
    P0["P0 Kiến trúc"] --> P1["P1 Nền tảng"] --> P2["P2 RBAC"] --> P3["P3 Điểm danh lõi"] --> P4["P4 AI mặt"] --> P5["P5 GPS+Realtime"] --> P6["P6 Cổng TV"] --> P7["P7 Báo cáo"] --> P8["P8 Thanh toán+Hardening"] --> P9["P9 UAT+Vận hành"]
```

Chi tiết, ước lượng và cổng chất lượng: [roadmap.md](roadmap.md)

## 6. Trạng thái tài liệu

| Phiên bản | Ngày | Nội dung |
|---|---|---|
| 1.0 | 2026-11-02 | Bộ tài liệu kiến trúc đầy đủ cho giai đoạn thiết kế (GĐ0) |
| 1.1 | 2026-11-05 | Bổ sung `attendance-core.md` — tài liệu kỹ thuật GĐ3 (điểm danh QR + thủ công) |
| 1.2 | 2026-11-05 | Bổ sung `face-biometrics.md` (GĐ4) và `gps-realtime.md` (GĐ5) |
| 1.3 | 2026-11-05 | Bổ sung `member-portal.md` — tài liệu kỹ thuật GĐ6 (cổng thành viên, yêu cầu điều chỉnh, PWA) |
| 1.4 | 2026-11-05 | Bổ sung `reporting-and-export.md` — tài liệu kỹ thuật GĐ7 (báo cáo, xuất Excel, snapshot, index) |
| 1.5 | 2026-11-05 | Bổ sung `billing-and-security.md` — tài liệu kỹ thuật GĐ8 (thuê bao, hóa đơn, hạn mức, MFA, branding, broadcast, hardening) |
| 1.6 | 2026-11-06 | Bổ sung tài liệu GĐ9: `runbook.md`, `production-readiness.md`, `uat-checklist.md` và thư mục `user-manuals/` (4 sổ tay vai trò) |
| 1.7 | 2026-11-06 | Bổ sung lối vào công khai: trang chủ `/`, trang đăng nhập cổng thành viên `/member/login`, định tuyến sau đăng nhập theo vai trò |
| 1.8 | 2026-11-16 | Bổ sung đặc tả ca sử dụng: `use-case-face-enrollment.md` (UC-BIO-02) & `use-case-unified-checkin.md` (UC-AT-07) kèm sơ đồ Draw.io trong `diagrams/` |

## 7. Lối vào chính của hệ thống

| Đường dẫn | Route name | Ai dùng | Mô tả |
|---|---|---|---|
| `/` | `home` | Khách | Trang chủ công khai: giới thiệu nền tảng, tính năng, lối vào |
| `/login` | `login` | Nhân viên / quản trị / Super Admin | Trang đăng nhập chung |
| `/member/login` | `login.member` | Sinh viên / học viên | Trang đăng nhập riêng, sau đó vào thẳng cổng thành viên |
| `/register` | `register` | Khách | Đăng ký tổ chức mới (hồ sơ chờ Super Admin duyệt) |
| `/dashboard` | `dashboard` | Quản trị tổ chức | Tổng quan tổ chức |
| `/org`, `/org/{slug}` | `tenant.dashboard`, `tenant.dashboard.slug` | Quản trị tổ chức | Dashboard theo tiền tố / slug tổ chức |
| `/member` | `member.portal.index` | Sinh viên / thành viên | Cổng thành viên |
| `/platform` | `platform.organizations.index` | Super Admin | Quản trị nền tảng |

> Sau khi đăng nhập, hệ thống chuyển hướng theo vai trò (xem
> `app/Support/PostLoginRedirect.php`): Super Admin → `/platform`,
> sinh viên (chỉ có quyền cổng thành viên) → `/member`,
> còn lại → `/dashboard`.
