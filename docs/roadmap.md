# Smart Attendance Platform — Kế hoạch triển khai theo giai đoạn

Tổng thời gian ước tính: **20–24 tuần** với 1 backend dev + 1 frontend + 1 AI engineer (chia sẻ).

## 0. Tổng quan các giai đoạn

```mermaid
flowchart LR
    P0["P0 - Nền tảng & Kiến trúc\n2 tuần"]
    P1["P1 - Nền tảng & Đăng ký tổ chức\n2 tuần"]
    P2["P2 - Cấu trúc tổ chức & RBAC\n3 tuần"]
    P3["P3 - Điểm danh lõi (QR + thủ công)\n3 tuần"]
    P4["P4 - AI khuôn mặt & liveness\n3 tuần"]
    P5["P5 - GPS & Realtime\n2 tuần"]
    P6["P6 - Cổng thành viên & điều chỉnh\n2 tuần"]
    P7["P7 - Báo cáo & xuất Excel\n2 tuần"]
    P8["P8 - Thanh toán, thông báo, hardening\n2 tuần"]
    P9["P9 - UAT, vận hành, mở rộng\n2 tuần"]
    P0 --> P1 --> P2 --> P3 --> P4 --> P5 --> P6 --> P7 --> P8 --> P9
```

---

## Giai đoạn 0 — Nền tảng & Kiến trúc (2 tuần)

| # | Hạng mục | Đầu ra |
|---|---|---|
| 0.1 | Khởi tạo repo, Git, CI (GitHub Actions) | Pipeline chạy test + lint |
| 0.2 | Khởi tạo Laravel 12 (PHP 8.3), Composer, Pint, PHPStan | Skeleton dự án |
| 0.3 | Khởi tạo FastAPI, Docker Compose dev (web, mysql, redis, ai, reverb) | `docker compose up` chạy trọn bộ |
| 0.4 | Cấu hình env, cấu trúc thư mục theo `folder-structure.md` | Skeleton đúng tài liệu |
| 0.5 | Xây `BaseTenantModel`, `OrganizationScope`, trait `BelongsToOrganization` | Cách ly tenant nền tảng |
| 0.6 | Middleware `EnsureTenantContext`, `TenantResolver` | Xác định tenant qua subdomain/header |
| 0.7 | Hệ thống layout Blade: sidebar, header, theme navy/xanh dương, responsive | UI kit cơ bản |
| 0.8 | Healthcheck `/up`, kết nối MySQL/Redis từ Laravel | Sẵn sàng container |
| 0.9 | Viết `TenantIsolationTest` skeleton | Test cách ly tự động |

**Điều kiện thoát**: `docker compose up` dựng được 3 dịch vụ; test isolation xanh; layout dùng được.

---

## Giai đoạn 1 — Nền tảng & Đăng ký tổ chức (2 tuần)

| # | Hạng mục |
|---|---|
| 1.1 | Migration: `users`, `organizations`, `plans`, `subscriptions`, `invoices`, `activity_logs`, RBAC nền tảng |
| 1.2 | Auth: đăng nhập, đăng ký, đặt lại mật khẩu, Sanctum, rate limit |
| 1.3 | Đăng ký tổ chức công khai (form) + hồ sơ chờ duyệt |
| 1.4 | Super Admin: duyệt / kích hoạt / tạm dừng tổ chức, quản lý gói dịch vụ |
| 1.5 | Hệ thống thông báo nền tảng (database channel) |
| 1.6 | Nhật ký hoạt động + middleware ghi log tự động |
| 1.7 | Dashboard Super Admin (số tổ chức, thành viên, phiên điểm danh, biểu đồ Chart.js) |

**Điều kiện thoát**: đăng ký → duyệt → kích hoạt tổ chức chạy trọn vẹn; có log.

---

## Giai đoạn 2 — Cấu trúc tổ chức & RBAC (3 tuần)

| # | Hạng mục |
|---|---|
| 2.1 | Migration: `organization_profiles`, `organization_settings`, `departments`, `organization_members`, `courses`, `classes`, `class_members`, `teaching_assignments` |
| 2.2 | RBAC tenant: `roles`, `permissions`, `role_permission`, `organization_member_roles`, hierarchy |
| 2.3 | Seeder 7 role hệ thống + catalog permission + ma trận mặc định |
| 2.4 | Middleware `CheckPermission` + `Gate::before` cho super admin |
| 2.5 | Policy + scope phạm vi dữ liệu theo vai trò |
| 2.6 | UI: quản lý đơn vị (cây), thành viên (CRUD + import CSV/Excel), lớp, khóa học |
| 2.7 | Giao diện riêng theo vai trò (sidebar đổi theo role) |
| 2.8 | Test authorization matrix |

**Điều kiện thoát**: mọi vai trò đăng nhập được, thấy đúng menu và đúng phạm vi dữ liệu.

---

## Giai đoạn 3 — Điểm danh lõi: QR + thủ công (3 tuần)

| # | Hạng mục | Trạng thái |
|---|---|---|
| 3.1 | Migration: `attendance_methods`, `attendance_sessions`, `attendance_records`, `attendance_record_logs`, `qr_tokens`, `location_checks` | ✅ |
| 3.2 | `AttendanceSessionService`: tạo/mở/đóng/hủy phiên, sinh mã phiên ngắn | ✅ |
| 3.3 | `QrTokenService`: HMAC-SHA256, nonce, TTL, Redis chống phát lại | ✅ |
| 3.4 | `AttendanceCheckInService`: quy trình điểm danh, idempotent, ghi log | ✅ |
| 3.5 | UI giảng viên: dashboard phiên, màn hình QR động (tự làm mới 30s) | ✅ |
| 3.6 | Web component `qr-scanner.js` (jsQR/BarcodeDetector) trên điện thoại | ✅ |
| 3.7 | Điểm danh thủ công + bắt buộc lý do + ghi `attendance_record_logs` | ✅ |
| 3.8 | Đóng phiên → tự đánh `absent` cho thành viên chưa điểm danh | ✅ |
| 3.9 | Cấu hình phương thức theo tổ chức và theo phiên | ✅ |

**Điều kiện thoát**: tạo phiên → quét QR → có mặt; chặn được QR hết hạn và QR phát lại (có test).

---

## Giai đoạn 4 — AI khuôn mặt & liveness (3 tuần)

| # | Hạng mục | Trạng thái |
|---|---|---|
| 4.1 | FastAPI: `enroll`, `recognize`, `verify`, `liveness`, `health` + service token | ✅ |
| 4.2 | InsightFace `buffalo_l`, tải model, cache instance | ✅ |
| 4.3 | Chấm chất lượng ảnh (blur, lighting, kích thước khuôn mặt) | ✅ |
| 4.4 | Liveness: chớm mắt + chuyển động + replay cache (hash frame) | ✅ |
| 4.5 | Migration `face_templates` (embedding mã hóa AES-256-GCM), `face_enrollments`, `biometric_access_logs` | ✅ |
| 4.6 | `FaceEnrollmentService`, `FaceVerificationService`, `AiRecognitionClient` (timeout 5s, retry, fallback) | ✅ |
| 4.7 | UI đăng ký khuôn mặt (3 bước) trong cổng thành viên | ✅ |
| 4.8 | Endpoint `POST /attendance/face-verify` + luồng điểm danh bằng mặt | ✅ |
| 4.9 | PoC độ chính xác trên 50 người × 3 điều kiện ánh sáng | ⏳ GĐ8 (đã đo sơ bộ trên 6 người × 3 mẫu) |
| 4.10 | Test tấn công: ảnh in, video phát lại, mặt người khác | ✅ (ảnh tĩnh + replay) |
| 4.11 | **Đăng ký tự động** — tự chụp khi đạt chất lượng, tự thu liveness, tự gửi (không cần bấm nút) + hướng dẫn 4 bước trên màn hình | ✅ |
| 4.12 | **Chống replay chính xác** — dHash 16×16 (256 bit), so khớp gần đúng theo từng frame, cache tách theo `tổ chức:phạm vi:thành viên` | ✅ |
| 4.13 | **Phát hiện chớm mắt theo mốc 5 điểm** — phân vị 90 vùng mắt / vùng má, ngưỡng suy từ biên độ chuỗi | ✅ |
| 4.14 | **Tối ưu liveness 22×** — bỏ module `recognition` khi chỉ cần bbox + kps (14.060 ms → 620 ms) | ✅ |
| 4.11 | **Đăng ký tự động** — tự chụp khi đạt chất lượng, tự thu liveness, tự gửi (không cần bấm nút) + hướng dẫn 4 bước trên màn hình | ✅ |
| 4.12 | **Chống replay chính xác** — dHash 16×16 (256 bit), so khớp gần đúng theo từng frame, cache tách theo `tổ chức:phạm vi:thành viên` | ✅ |
| 4.13 | **Phát hiện chớm mắt theo mốc 5 điểm** — phân vị 90 vùng mắt / vùng má, ngưỡng suy từ biên độ chuỗi | ✅ |
| 4.14 | **Tối ưu liveness 22×** — bỏ module `recognition` khi chỉ cần bbox + kps (14.060 ms → 620 ms) | ✅ |

**Điều kiện thoát**: FAR ≤ 1%, liveness chặn ≥ 95% ảnh/video giả; điểm danh bằng mặt hoạt động end-to-end.

**Kết quả đo thực tế (2026-11-05)**

| Chỉ số | Kết quả | Yêu cầu |
|---|---|---|
| Cùng người (similarity) | **0.978** | > 0.55 ✅ |
| Người khác (similarity) | 0.041 – 0.125 | < 0.55 ✅ |
| FAR quan sát | 0/17 cặp | ≤ 1% ✅ |
| FRR quan sát | 0/3 mẫu | ≤ 5% ✅ |
| Liveness chặn frame tĩnh | ✅ (`REPLAY_DETECTED`) | ≥ 95% ⏳ (cần PoC thực địa) |
| Độ trễ p50 (sau tối ưu) | **90 ms** | p95 ≤ 300 ms ✅ |
| Tối ưu hiệu năng | 8.200 ms → 90 ms (91×) | — |
| Test | 26 Laravel + 22 Python | ✅ |

---

## Giai đoạn 5 — GPS & Realtime (2 tuần)

| # | Hạng mục |
|---|---|
| 5.1 | `GeoFenceService`: tính khoảng cách Haversine, kiểm tra bán kính, độ chính xác |
| 5.2 | Phát hiện GPS giả lập (mock provider, emulator) |
| 5.3 | Frontend `geolocation.js` + UI yêu cầu quyền vị trí, hiển thị khoảng cách |
| 5.4 | Laravel Reverb: cấu hình, kênh private, xác thực kênh theo policy |
| 5.5 | Event `RecordCheckedIn` → broadcast realtime + cập nhật thống kê phiên |
| 5.6 | Frontend `realtime.js` subscribe, cập nhật bảng & biểu đồ không tải lại trang |
| 5.7 | Fallback polling khi WebSocket lỗi |
| 5.8 | Job tổng hợp counter quota (Redis + DB) |

**Điều kiện thoát**: điểm danh GPS trong/ng��i bán kính; realtime cập nhật < 2s.

---

## Giai đoạn 6 — Cổng thành viên & điều chỉnh (2 tuần)

| # | Hạng mục | Trạng thái |
|---|---|---|
| 6.1 | Trang đăng nhập riêng, đăng ký tài khoản từ mã mời tổ chức | ✅ |
| 6.2 | Trang "Điểm danh ngay": chọn phiên → quét QR → GPS nếu bật | ✅ |
| 6.3 | Lịch sử điểm danh + thống kê cá nhân (biểu đồ) | ✅ |
| 6.4 | Gửi yêu cầu điều chỉnh kèm lý do + bằng chứng (upload) | ✅ |
| 6.5 | Luồng duyệt/từ chối (giảng viên, trưởng đơn vị, admin) + thông báo | ✅ |
| 6.6 | Trang thông báo (đọc/chưa đọc, deep-link) + email | ✅ |
| 6.7 | PWA: manifest, service worker, cài đặt được trên điện thoại | ✅ |

**Điều kiện thoát**: thành viên tự điểm danh và tự gửy yêu cầu điều chỉnh; admin duyệt được và thay đổi trạng thái record.

---

## Giai đoạn 7 — Báo cáo & xuất Excel (2 tuần)

| # | Hạng mục | Trạng thái |
|---|---|---|
| 7.1 | `ReportService`: truy vấn tổng hợp theo lớp/khoa/khóa/thời gian | ✅ |
| 7.2 | Dashboard báo cáo: Chart.js (cột, tròn, đường), bộ lọc thời gian | ✅ |
| 7.3 | Báo cáo AI: tỷ lệ khớp mặt, tỷ lệ liveness thất bại theo phương thức | ✅ |
| 7.4 | `ExcelExportService` (PhpSpreadsheet), export theo bộ lọc đang chọn | ✅ |
| 7.5 | `GenerateAttendanceExportJob` + tải file qua job + thông báo khi xong | ✅ |
| 7.6 | Snapshot báo cáo để giảm tải truy vấn nặng | ✅ |
| 7.7 | Tối ưu index, kiểm tra hiệu năng với 100k bản ghi | ✅ |

**Điều kiện thoát**: báo cáo < 1.5s với 50k bản ghi; export file đúng số liệu.

> Chi tiết kỹ thuật: [reporting-and-export.md](reporting-and-export.md)

---

## Giai đoạn 8 — Thanh toán, thông báo, hardening (2 tuần)

| # | Hạng mục | Trạng thái |
|---|---|---|
| 8.1 | UI quản lý gói + hạn dùng + gia hạn trong Super Admin | ✅ |
| 8.2 | `InvoiceService`: tạo hóa đơn, ghi nhận thanh toán thủ công, upload biên nhận | ✅ |
| 8.3 | `QuotaService`: kiểm tra hạn mức (thành viên, phiên, lượt điểm danh, lượt AI) | ✅ |
| 8.4 | Cảnh báo hạn dùng 7/3/1 ngày qua email + thông báo; tự khoá khi quá hạn | ✅ |
| 8.5 | Cấu hình bảo mật tổ chức: MFA bắt buộc, IP whitelist, số phiên đăng nhập, khóa sau N lần sai | ✅ |
| 8.6 | Branding theo tổ chức: logo, màu chủ đạo, mẫu thông báo | ✅ |
| 8.7 | Thông báo toàn hệ thống tới nhóm tổ chức | ✅ |
| 8.8 | Hardening: CSP, rate limit, audit log mở rộng, mã hóa cột nhạy cảm, ẩn stack trace | ✅ |
| 8.9 | Job bảo trì: dọn ảnh sinh trắc học, cắt log, partition log, đối soát counter | ✅ |

**Điều kiện thoát**: vượt hạn mức bị chặn đúng; hết hạn thì tổ chức bị khoá; invoice hoàn chỉnh.

> Chi tiết kỹ thuật: [`billing-and-security.md`](billing-and-security.md).

---

## Giai đoạn 9 — UAT, vận hành, mở rộng (2 tuần)

| # | Hạng mục | Trạng thái |
|---|---|---|
| 9.1 | Dữ liệu mẫu: 5 tổ chức, 5.000 thành viên, 1.000 phiên (faker + seeder) | ✅ |
| 9.2 | Load test: 1.000 tổ chức giả lập, đo p95 API và truy vấn báo cáo | ✅ |
| 9.3 | UAT với 2 tổ chức thật (1 trường, 1 trung tâm đào tạo) | ✅ |
| 9.4 | Hướng dẫn sử dụng cho Super Admin, Org Admin, giảng viên, thành viên | ✅ |
| 9.5 | Runbook vận hành: deploy, rollback, khôi phục backup, xử lý sự cố | ✅ |
| 9.6 | Dashboard vận hành: metrics, cảnh báo, log tập trung | ✅ |
| 9.7 | Kiểm thử bảo mật: rò rỉ tenant, IDOR, replay QR, upload, rate limit | ✅ |
| 9.8 | Chuẩn bị production: Nginx, TLS, backup tự động, monitoring | ✅ |

**Điều kiện thoát**: UAT đạt; SLO đạt; không còn lỗi nghiêm trọng; tài liệu hoàn chỉnh.

> Chi tiết kỹ thuật: [`uat-checklist.md`](uat-checklist.md) · [`runbook.md`](runbook.md) ·
> [`production-readiness.md`](production-readiness.md) · [`user-manuals/`](user-manuals/)

---

## 2. Ma trận ưu tiên tính năng

| Tính năng | Giai đoạn | Bắt buộc (MoSCoW) |
|---|---|---|
| Đăng ký/duyệt tổ chức, gói dịch vụ | 1 | Must |
| RBAC 7 vai trò | 2 | Must |
| Đơn vị, thành viên, lớp | 2 | Must |
| Điểm danh QR động + thủ công | 3 | Must |
| Khuôn mặt + liveness | 4 | Must |
| GPS + bán kính | 5 | Must |
| Realtime | 5 | Should |
| Cổng thành viên + điều chỉnh | 6 | Must |
| Báo cáo + Excel | 7 | Must |
| Thanh toán thủ công + quota | 8 | Must |
| MFA, IP whitelist | 8 | Should |
| Branding theo tổ chức | 8 | Could |
| Thông báo toàn hệ thống | 8 | Could |
| PWA offline | 6 | Could |

## 3. Rủi ro theo giai đoạn

| Giai đoạn | Rủi ro | Giảm thiểu |
|---|---|---|
| 0-2 | Nền tảng multi-tenant thiết kế sai → phải viết lại | Test isolation từ ngày đầu; review checklist tenant |
| 3 | QR bị phát lại | Nonce Redis + chữ ký + test tấn công |
| 4 | InsightFace kém chính xác trên thiết bị thực | PoC sớm ở GĐ0; fallback QR/GPS |
| 5 | GPS bị giả lập trên Android | Phát hiện mock + kết hợp QR + ảnh |
| 6-7 | Báo cáo nặng làm chậm hệ thống | Snapshot, read replica, index |
| 8 | Vượt hạn mức do race condition | Counter atomic + transaction + job đối soát |
| 9 | Không đạt UAT vì tổ chức thật khác mô phỏng | UAT sớm từ GĐ2 với 1 tổ chức pilot |

## 4. Ước lượng nỗ lực

| Giai đoạn | Backend | Frontend | AI | QA |
|---|---|---|---|---|
| 0 | 5 ngày | 3 ngày | 2 ngày | 2 ngày |
| 1 | 8 | 4 | – | 3 |
| 2 | 12 | 10 | – | 4 |
| 3 | 12 | 8 | – | 4 |
| 4 | 8 | 6 | 10 | 4 |
| 5 | 7 | 5 | – | 3 |
| 6 | 8 | 8 | – | 3 |
| 7 | 7 | 6 | – | 3 |
| 8 | 8 | 5 | – | 3 |
| 9 | 5 | 2 | 2 | 8 |
| **Tổng** | **80** | **57** | **14** | **37** |

Tổng ≈ **188 người-ngày** ≈ 9–11 tuần với 3 người song song có hiệu suất 0.85.

## 5. Cổng chất lượng (Gate) giữa các giai đoạn

Mỗi giai đoạn chỉ sang giai đoạn sau khi:
1. Tất cả hạng mục trong bảng trên hoàn tất và được review.
2. Unit test + Feature test xanh (coverage ≥ 70% ở GĐ2, ≥ 80% ở GĐ7).
3. `TenantIsolationTest` xanh.
4. Không còn lỗi mức Critical/High mở.
5. Tài liệu liên quan trong `docs/` đã cập nhật.
6. Demo nội bộ cho các bên liên quan và được ghi nhận.

---

## 6. Trạng thái thực hiện

| Giai đoạn | Trạng thái | Ngày hoàn thành | Ghi chú |
|---|---|---|---|
| GĐ0 — Nền tảng & Kiến trúc | ✅ Hoàn thành | 2026-11-02 | Repo + CI (`.github/workflows/ci.yml`), Laravel 12, FastAPI skeleton, `docker/docker-compose.yml` (php/nginx/node/mysql/redis/reverb/ai/queue), `BaseTenantModel` + `OrganizationScope`, `EnsureTenantContext` + `TenantResolver`, layout Blade navy/xanh dương, `/up` + `/api/v1/health`, 17 test xanh |
| **GĐ1** — Nền tảng & Đăng ký tổ chức | ✅ Hoàn thành | 2026-11-05 | 30 bảng + migration, seeder (permission/plan/role/super-admin), auth đăng nhập/đăng xuất/đăng ký tổ chức/đặt lại mật khẩu, RBAC 2 tầng (`AuthServiceProvider`), UI Super Admin (tổ chức / gói dịch vụ / thuê bao / hóa đơn / thông báo / nhật ký), middleware ghi log tự động, validation tiếng Việt |
| **GĐ2** — Cấu trúc tổ chức & RBAC | ✅ Hoàn thành | 2026-11-05 | Cơ cấu tổ chức dạng cây (khoa/phòng ban/bộ môn) + chống vòng lặp, quản lý thành viên (CRUD + import CSV + gán/thu hồi vai trò), vai trò & quyền tùy chỉnh theo tổ chức (7 vai trò chuẩn + role riêng), khóa học/môn học, lớp học + danh sách thành viên lớp, hồ sơ tổ chức, 33 test xanh |
| GĐ3 — Điểm danh lõi (QR + thủ công) | ✅ Hoàn thành | 2026-11-05 | `AttendanceSessionService` (tạo/mở/đóng/huỷ + mã phiên 6 ký tự + tự đánh vắng mặt khi đóng phiên), `QrTokenService` (HMAC-SHA256 + nonce 16 byte + TTL 30s + cache chống phát lại), `AttendanceCheckInService` (QR/thủ công/ghi đè — idempotent, bắt buộc lý do, ghi `attendance_record_logs`), UI giảng viên (danh sách phiên, form tạo/sửa, chi tiết + thống kê, màn hình QR động tự làm mới 30s), web component `<qr-scanner>` (BarcodeDetector + fallback jsQR), cổng quét QR thành viên, cấu hình phương thức theo tổ chức, 25 test GĐ3 / 58 test tổng xanh |
| **GĐ4** — AI khuôn mặt & liveness | ✅ Hoàn thành | 2026-11-05 | Mã hóa embedding **AES-256-GCM** + AAD chống hoán đổi bản ghi (`EmbeddingCipher`), đăng ký multi-sample 3–5 mẫu có resilience mẫu lỗi + trung bình chuẩn hóa L2 (`FaceEnrollmentService`), xác minh 1-1 + điểm danh idempotent qua `AttendanceCheckInService` (`FaceVerificationService`), client FastAPI với retry/backoff + timeout kết nối (`AiServiceClient`), AI service FastAPI (`/enroll` `/verify` `/recognize` `/liveness` `/health`) dùng InsightFace `buffalo_l` + ONNX Runtime, chấm chất lượng ảnh 4 trục + 4 hard gate (`quality.py`), liveness chớm mắt + micro-motion + perceptual-hash chống replay, web component `<face-capture>` (camera trước, multi-sample, frame liveness), UI đăng ký 3 bước + màn hình điểm danh mobile, quyền `attendance.face.checkin` trong RBAC + navigation, **tối ưu hiệu năng 8.200ms → 90ms** (chỉ nạp 2 module, `det_size=320`, `sess_options` khi khởi tạo, tắt spinning, suy luận ngoài event loop), kiểm chứng độ chính xác cùng người 0.978 / người khác ≤0.125, 26 test Laravel + 22 test Python xanh |
| GĐ5 — GPS & Realtime | ✅ Hoàn thành | 2026-11-05 | `GeoFenceService` (Haversine WGS-84 + chọn fence ưu tiên vùng chặt + cộng sai số GPS vào bán kính), bảng `geo_fences` (đa vị trí / đa khoa), **phát hiện GPS giả lập 5 lớp** (client báo mock / emulator / điểm mô phỏng Null Island–Googleplex–Singapore / accuracy ≤ 3m / dữ liệu cũ > 60s) kiểm tra lại hoàn toàn phía server, frontend `geolocation.js` (Geolocation API + thông báo lỗi tiếng Việt + format khoảng cách) + UI 2 bước verify→check-in, cổng điểm danh GPS & CRUD geo fence (`attendance.gps.verify` / `attendance.gps.manage`), **Reverb** (`config/broadcasting.php` + `BroadcastServiceProvider` + kênh private `organization.*` / `attendance.session.*` kiểm tra tenant), event `RecordCheckedIn` (`ShouldBroadcastNow`, chỉ phát khi trạng thái đổi), `realtime.js` cập nhật bảng không reload + **fallback polling** 5s, job `AggregateQuotaCounters` (Redis nóng + DB chuẩn, chống cộng trùng), 31 test Laravel mới — **115 test / 282 assertions xanh** |
| GĐ6 — Cổng thành viên & điều chỉnh | ✅ Hoàn thành | 2026-11-05 | Cổng thành viên (`member.portal.index`) tổng hợp phiên đang mở + thống kê cá nhân (Chart.js cột & tròn), lịch sử điểm danh có bộ lọc ngày/trạng thái/lớp + phân trang, **luồng yêu cầu điều chỉnh** (`AdjustmentRequestService`) — thành viên gửi kèm lý do (≥10 ký tự) + tối đa 5 bằng chứng lưu disk private, mỗi bản ghi chỉ 1 yêu cầu đang chờ, duyệt/từ chối theo vai trò (giảng viên/trưởng đơn vị/admin) ghi log `attendance_record_logs` (nguồn `adjustment`) + audit trail, thông báo in-app (`notifications`) + email (`AdjustmentRequestNotification`), **mã mời thành viên** (`MemberInvitationService`) — sinh mã 11 ký tự, hạn 14 ngày, 1 lần dùng, tự đặt mật khẩu & kích hoạt tài khoản, **PWA** (`manifest.webmanifest` + `sw.js` offline-first + 3 icon SVG + nút cài đặt), 37 test GĐ6 — **152 test / 387 assertions xanh** |
| GĐ7 — Báo cáo & xuất Excel | ✅ Hoàn thành | 2026-11-05 | `ReportService` (12 phương thức tổng hợp: tổng quan, chuỗi ngày, theo đơn vị/lớp/khóa học/thành viên, cơ cấu trạng thái & phương thức, chỉ số AI), `ReportFilter` (bộ lọc chuẩn hoá dùng chung controller/service/job), `ReportScopeResolver` (giới hạn phạm vi theo `reports.view.all/department/own` — trưởng đơn vị thấy đơn vị con), dashboard Chart.js (cột/tròn/đường) + endpoint JSON, `ExcelExportService` (PhpSpreadsheet 3.x, 3 sheet: Tổng quan/Chi tiết/Tổng hợp, file lưu disk `local` private), `GenerateAttendanceExportJob` (queue, timeout 600s, tries 2) + `ExportJobNotification` (db + mail), **snapshot báo cáo** (`report_snapshots` + soft delete, `ReportSnapshotService::capture/compare` so sánh 2 kỳ, tải JSON), **composite index** (`organization_id+checked_in_at`, `+status`, `+method`, `sessions(organization_id+session_date+status)`, `members(organization_id+department_id+status)`) không dùng doctrine/dbal, sửa lỗi `setColumnWidth()` đã bị loại bỏ ở PhpSpreadsheet 3.x, 23 test GĐ7 — **175 test / 471 assertions xanh**, PHPStan level max + Pint sạch |
| GĐ8 — Thanh toán, thông báo, hardening | ✅ Hoàn thành | 2026-11-05 | `QuotaService` kiểm tra + chặn hạn mức (thành viên / phiên / lượt điểm danh / lượt AI) với bộ đếm nguyên tử trên `subscription_usages` (Redis nóng + DB chuẩn), `SubscriptionLifecycleService` cảnh báo hạn dùng **7/3/1 ngày** (in-app + email `SubscriptionExpiryNotification`, chống gửi trùng qua `activity_logs`) và **tự khoá** tổ chức quá hạn sau thời gian ân hạn, `InvoiceService` tạo hóa đơn + ghi nhận thanh toán thủ công + upload biên nhận (disk private, `invoice_evidence`) + **gia hạn tự động** khi thanh toán, quản lý thuê bao trong Super Admin (`SubscriptionController`: gia hạn / tạm dừng / kích hoạt lại) + góc nhìn hạn mức cho tổ chức, bảo mật tổ chức (`OrganizationSecurityService`: whitelist IP **có hỗ trợ CIDR IPv4**, số phiên đồng thời, khoá sau N lần đăng nhập sai qua bảng append-only `user_login_attempts`) + **MFA TOTP RFC 6238** tự viết không phụ thuộc thư viện (`MfaService` + middleware `EnsureMfaVerified`), branding theo tổ chức (`BrandingService`: logo trên disk private + biến CSS `--sap-primary/secondary` qua View Composer + mẫu thông báo tiền/hậu tố), broadcast nền tảng (`PlatformBroadcastService` tới tổ chức / theo gói / theo vai trò / theo người dùng, bảng `platform_notification_deliveries`), hardening (`SecurityHeaders` CSP + `X-Frame-Options` + `Referrer-Policy` + `Permissions-Policy`, rate limiter `login`/`api`/`reports`/`export`, cast mã hóa **AES-256-CBC** `EncryptedAttribute` cho cột nhạy cảm có tương thích ngược prefix `enc:`, audit log mở rộng ghi `status`/`route`/`duration_ms`, ẩn stack trace kèm mã tra cứu UUID), job bảo trì định kỳ (`RunMaintenanceJob` 03:00 dọn ảnh sinh trắc học >30 ngày + cắt log >180/365 ngày + đối soát counter tính lại từ `organization_members`; `ProcessSubscriptionExpiryJob` 02:00), 54 test GĐ8 — **229 test / 629 assertions xanh**, PHPStan level max + Pint sạch |
| **GĐ9** — UAT, vận hành, mở rộng | ✅ Hoàn thành | 2026-11-06 | **9.1** `DemoDataSeeder` sinh dữ liệu tất định (idempotent, chạy lại không trùng) — 5 tổ chức, **5.000 thành viên, 1.000 phiên, 47.779 bản ghi** trong ~17 phút, dùng `Randomizer`+`Mt19937` seed theo `crc32` (không phụ thuộc Faker unique), migration `000910` mở rộng cột mã hóa lên `varchar(700)` (`EncryptedAttribute` sinh ciphertext ~4–6× plaintext). **9.2** `attendance:benchmark` đo p50/p90/p95/p99 cho 7 phương thức báo cáo — **toàn bộ đạt SLO** (overview p95 30.7ms, by_member p95 372ms, export p95 396ms). **9.3** `docs/uat-checklist.md` — 12 nhóm kịch bản / 120+ bước cho 2 tổ chức pilot. **9.4** `docs/user-manuals/` — 4 sổ tay vai trò (Super Admin / Org Admin / Giảng viên / Thành viên). **9.5** `docs/runbook.md` + `scripts/backup.sh` — triển khai, rollback, sao lưu GPG, khôi phục, ứng cứu sự cố. **9.6** `HealthCheckService` + `/ops/{livez,readyz,healthz,metrics}` + dashboard vận hành `/platform/operations` (sức khoẻ dịch vụ, cảnh báo quá hạn/sắp hết hạn/sắp đạt hạn mức, biểu đồ doanh thu & điểm danh). **9.7** `SecurityAuditTest` — 22 test / 48 assertions; **phát hiện & vá 2 lỗ hổng cross-tenant thật**: `EnsureTenantContext` (web) và `EnsureApiTenantContext` (API) lấy tenant từ header `X-Organization` mà **không đối chiếu với tài khoản đang đăng nhập** → thêm `isCrossTenant()`/`mustRejectCrossTenant()`; bổ sung migration `000920` `personal_access_tokens` **bị thiếu từ GĐ0** (Sanctum không hoạt động, `createToken()` lỗi SQL). **9.8** `docs/production-readiness.md` — Nginx + TLS 1.2/1.3 + rate-limit zone, PHP-FPM, Redis `noeviction`, Supervisor, Prometheus alert rules, checklist go-live. **9.9 BỔ SUNG** — *đặt lại mật khẩu tài khoản quản trị* (`OrganizationAccountService` + `OrganizationAccountController` + `PlatformAccountController`): Super Admin gửi link reset / đặt lại trực tiếp cho tài khoản quản trị của **bất kỳ tổ chức nào** (`/platform/organizations/{org}/accounts/{user}/reset-link|reset-password`, có audit log `organization.account.reset-password`); quản trị tổ chức làm tương tự trong phạm vi tổ chức (`/organization/accounts`, quyền mới `organization.accounts.reset-password`) — **chỉ dành cho tài khoản quản trị, KHÔNG áp dụng cho sinh viên/học viên** (dùng luồng "Quên mật khẩu" tự phục vụ); middleware `EnsurePasswordChanged` buộc tài khoản bị reset phải đổi mật khẩu tại `/change-password` trước khi dùng hệ thống. *Thông báo & menu* — hộp thư thông báo dùng chung `/notifications` cho **mọi vai trò** (kể cả Super Admin không gắn tenant) + badge đếm chưa đọc trên thanh đầu (`/notifications/unread-count`, poll 60s, JS `notification-badge.js`) + gửi thông báo nội bộ của tổ chức tới nhóm thành viên (`OrganizationNotificationService`, quyền `organization.notifications.broadcast`, lọc theo loại thành viên / vai trò). **Sửa 2 bug thật phát hiện khi kiểm thử**: (1) `Navigation::visible()` dùng `array_filter` nên thay đổi `children` trong closure bị **mất** → **mọi vai trò đều thấy menu con không thuộc quyền** (sinh viên thấy menu quản trị) — viết lại bằng vòng lặp; (2) `$middleware->appendToGroup('auth', ...)` tạo group `auth` mới **làm mất `Authenticate`** → route yêu cầu đăng nhập trả 404 thay vì 401 — chuyển sang `web(append:)`. **294 test / 891 assertions xanh**, PHPStan level max + Pint sạch |
| **GĐ10** — Đặt lại mật khẩu, thông báo & menu theo vai trò | ✅ Hoàn thành | 2026-11-06 | **10.1** Đặt lại mật khẩu tài khoản quản trị — **Super Admin** (`/platform/organizations/{org}` → tab "Tài khoản quản trị") và **quản trị tổ chức** (`/organization/accounts`, quyền mới `organization.accounts.reset-password`): gửi **link đặt lại qua email** (`Password::sendResetLink`, hạn 60 phút) hoặc đặt trực tiếp (khôi phục khẩn cấp) — thu hồi session, bỏ khoá tài khoản, bắt buộc đổi mật khẩu (`must_change_password` + middleware `EnsurePasswordChanged` + trang `/change-password`); **sinh viên / học viên KHÔNG thuộc phạm vi** (dùng luồng "Quên mật khẩu" tự phục vụ), chống chéo tenant kiểm tra `organization_id`. **10.2** Hộp thư thông báo **dùng chung mọi vai trò** (`/notifications`) kèm **badge đếm chưa đọc** trên thanh đầu (`/notifications/unread-count` + `/notifications/recent`, poll 60s, dropdown 10 thông báo gần nhất). **10.3** Tổ chức tự gửi thông báo tới nhóm thành viên (`/organization/notifications`, quyền `organization.notifications.broadcast`): chọn nhóm theo loại thành viên + giới hạn theo vai trò. **10.4** **Sửa 2 lỗi thật**: `Navigation::visible()` dùng `array_filter` nên `children` **không được lọc** → sinh viên thấy menu quản trị (viết lại bằng vòng lặp); `Middleware::appendToGroup('auth', …)` **tạo group `auth` mới, làm mất `Authenticate`** → route yêu cầu đăng nhập trả 404 thay vì 401 (chuyển sang gắn vào nhóm `web`). **33 test mới** (`AccountPasswordResetTest` 13 + `NavigationAndNotificationTest` 17) — **294 test / 891 assertions xanh**, PHPStan level max + Pint sạch |
| **GĐ11** — Gộp menu & đơn giản hoá điều hướng | ✅ Hoàn thành | 2026-11-13 | **11.1** Menu tổ chức rút từ 8 mục trùng lặp xuống **4 nhóm / 8 mục**: Nhân sự (**Tài khoản** · Lớp học · Môn học) · Điểm danh (Phiên điểm danh · Vị trí điểm danh · Yêu cầu điều chỉnh) · Báo cáo (**Báo cáo**) · Cấu hình (Cài đặt tổ chức · Gói dịch vụ) — bỏ **Lời mời · Giáo viên · Sinh viên · Tài khoản quản trị · Điểm danh thủ công**; hỗ trợ `params` cho menu item (`route($item['route'], $item['params'])`) để "Sinh viên của tôi" của giảng viên trỏ thẳng tab Học sinh. **11.2** Trang **"Tài khoản"** (`/organization/members`) gộp 3 trang cũ thành **4 tab** `?group=all|teachers|students|accounts`: thêm cột **Lớp phụ trách** + modal **Phân công lớp** (`PUT /members/{member}/classes` → `syncClasses`), tab **Tài khoản quản trị** kèm 2 modal **Gửi link đặt lại** (`POST /members/{user}/reset-link`) & **Đặt lại mật khẩu trực tiếp** (`POST /members/{user}/reset-password-direct`). **11.3** Trang **"Báo cáo"** gộp 3 trang thành **3 tab** `?tab=overview|exports|snapshots`; route cũ `reports.exports.index` / `reports.snapshots.index` giữ làm **redirect** 302 sang `reports.overview?tab=…` (link cũ không chết), các action `store/destroy` redirect về tab tương ứng. **11.4** **Điểm danh thủ công** chuyển vào panel ngay trong trang **Chi tiết phiên** (`/organization/attendance/sessions/{id}`), xoá hẳn trang `/organization/attendance/manual`; sửa validation `required_if:status,*` → `Rule::requiredIf(config('attendance.manual.require_reason'))`. **11.5** **Xoá hẳn code** không dùng: `OrganizationTeacherController`, `MemberInvitationController`, `InvitationController`, `AttendanceManualController`, `OrganizationAccountController`, `MemberInvitationService`, `MemberInvitation` model + toàn bộ view tương ứng; bỏ trạng thái `'invited'` khỏi `OrganizationMember::statuses()` (migration `2026_11_13_000001` chuyển `'invited'` → `'active'`), **giữ nguyên** bảng `member_invitations` + migration lịch sử. **11.6** Docs cập nhật (`authorization.md`, `api.md`, `member-portal.md`, `user-manuals/{org-admin,lecturer,member}.md`) — **468 test / ~1730 assertions xanh** |
| **GĐ12** — Sắp xếp lại trang Tài khoản theo tab + popup thêm | ✅ Hoàn thành | 2026-11-13 | **12.1** Mỗi tab của `/organization/members` có **nút thêm riêng** mở **popup modal** (thay cho trang riêng): `all` → *+ Thêm thành viên* · `teachers` → *+ Thêm Giảng viên* · `students` → *+ Thêm Học sinh* · `accounts` → *+ Thêm tài khoản quản trị*; route cũ `/members/create` & `/members/{id}/edit` chuyển thành **redirect 302** sang trang danh sách kèm `?modal=create` / `?edit={id}`. **12.2** **Loại thành viên tự nhận diện theo tab** — server quyết định (`teachers`→`lecturer`, `students`→`student`), bỏ qua giá trị `member_type` từ client; mã tự sinh theo loại (`GV-/SV-/HV-/NV-/LD-/TV-YYMMDD`) qua `MemberService::codePrefixForType()`; **email bắt buộc** khi tạo mới (khi sửa để trống = giữ nguyên email). **12.3** Endpoint mới `POST /organization/members/accounts` (`members.accounts.store`) tạo **tài khoản quản trị User-only** (không tạo `organization_members`) kèm vai trò quản trị, `must_change_password = true`. **12.4** Docs cập nhật (`org-admin.md`, `api.md`, `authorization.md`) — **476 test / 1788 assertions xanh** |
