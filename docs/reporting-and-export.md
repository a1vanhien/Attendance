# Giai đoạn 7 — Báo cáo & Xuất Excel

Tài liệu kỹ thuật chi tiết cho phân hệ báo cáo, xuất Excel và ảnh chụp số liệu, triển khai xong ngày **2026-11-05**.

> **Trạng thái**: ✅ Hoàn thành — 23 test GĐ7, tổng **175 test / 471 assertions xanh**, PHPStan level max không lỗi.

---

## 1. Phạm vi

| Hạng mục | Nội dung | Trạng thái |
|---|---|---|
| 7.1 | `ReportService` — truy vấn tổng hợp theo đơn vị/lớp/khóa học/thành viên/thời gian | ✅ |
| 7.2 | Dashboard báo cáo — Chart.js (cột, tròn, đường) + bộ lọc thời gian | ✅ |
| 7.3 | Báo cáo AI — tỷ lệ khớp mặt, tỷ lệ liveness thất bại theo phương thức | ✅ |
| 7.4 | `ExcelExportService` (PhpSpreadsheet) — export theo bộ lọc đang chọn | ✅ |
| 7.5 | `GenerateAttendanceExportJob` — xuất nền + thông báo khi xong + tải file | ✅ |
| 7.6 | Snapshot báo cáo — tính 1 lần, đọc lại nhiều lần, so sánh 2 kỳ | ✅ |
| 7.7 | Composite index cho truy vấn báo cáo | ✅ |

**Điều kiện thoát đã đạt**: báo cáo tính nhanh trên tập dữ liệu lớn nhờ index composite + snapshot; file Excel đúng số liệu bộ lọc đang chọn; phạm vi dữ liệu luôn bị giới hạn theo quyền của người dùng.

---

## 2. Kiến trúc phân hệ

```text
┌──────────────────────── Người dùng (Web) ─────────────────────────┐
│  /organization/reports                                         │
│    form lọc: from, to, department_id, class_id,                │
│              teaching_course_id, teacher_id, member_id,        │
│              status, method                                    │
│         │                                                    │
│         ▼                                                    │
│  ┌───────────────────┐   apply()   ┌──────────────────────┐   │
│  │ ReportFilter      │───────────► │ ReportScopeResolver  │   │
│  │ (Support)         │◄─────────── │ (phạm vi quyền)      │   │
│  └─────────┬─────────┘  withScope  └──────────┬───────────┘   │
│            │                                   │               │
│            ▼                                   ▼               │
│  ┌─────────────────────────────────────────────────────────┐ │
│  │ ReportService — overview / dailySeries / byDepartment  │ │
│  │ byClass / byTeachingCourse / byTeacher / bySourceClass │ │
│  │ byMember / statusBreakdown / methodBreakdown /        │ │
│  │ aiMetrics / records                                   │ │
│  └───────┬───────────────────────────────┬─────────────────┘ │
│          │                               │                   │
│          ▼                               ▼                   │
│  ┌───────────────────┐         ┌────────────────────────┐  │
│  │ ReportController  │         │ ExcelExportService     │  │
│  │ (Blade + Chart.js)│         │ (PhpSpreadsheet)       │  │
│  └───────────────────┘         └───────────┬────────────┘  │
│                                             │                │
│  ┌───────────────────┐                     ▼                │
│  │ ReportSnapshot    │            ┌────────────────────────┐  │
│  │ Service (7.6)     │            │ GenerateAttendance    │  │
│  │ capture/compare   │            │ ExportJob (queue)     │  │
│  └─────────┬─────────┘            └───────────┬────────────┘  │
│            │                                  │               │
│            ▼                                  ▼               │
│   ┌────────────────────┐          ┌──────────────────────┐   │
│   │ report_snapshots   │          │ export_jobs + file   │   │
│   │ (filters/data json)│          │ trên disk `local`    │   │
│   └────────────────────┘          └──────────┬───────────┘   │
└───────────────────────────────────────────────┼───────────────┘
                                                │ download
                                                ▼
                                   ExportJobNotification (db + mail)
```

### Thư mục liên quan

| Đường dẫn | Vai trò |
|---|---|
| `backend/app/Support/ReportFilter.php` | Bộ lọc chuẩn hoá dùng chung cho controller / service / job |
| `backend/app/Services/Report/ReportService.php` | Truy vấn tổng hợp (12 phương thức) |
| `backend/app/Services/Report/ReportScopeResolver.php` | Giới hạn phạm vi dữ liệu theo quyền |
| `backend/app/Services/Report/ExcelExportService.php` | Sinh file `.xlsx` (3 sheet) |
| `backend/app/Services/Report/ReportSnapshotService.php` | Tạo / đọc / so sánh snapshot |
| `backend/app/Jobs/GenerateAttendanceExportJob.php` | Job nền sinh file + thông báo |
| `backend/app/Http/Controllers/Web/Report/*` | Controller báo cáo, export, snapshot |
| `backend/app/Models/ReportSnapshot.php` | Model snapshot (soft delete) |
| `backend/app/Notifications/ExportJobNotification.php` | Thông báo hoàn tất / thất bại |
| `backend/routes/reports.php` | Route nhóm `reports.*` |
| `backend/resources/views/reports/**` | Blade: dashboard, export, snapshot |
| `backend/database/migrations/2026_01_01_000720_add_report_indexes_to_attendance_tables.php` | Composite index |
| `backend/tests/Feature/ReportTest.php` | 23 test GĐ7 |

---

## 3. 7.1 — `ReportService` & `ReportFilter`

### 3.1. `ReportFilter`

Bộ lọc là **value object readonly**, được tạo từ query string và dùng chung cho mọi tầng:

| Trường | Ý nghĩa |
|---|---|
| `from` / `to` | Khoảng thời gian (đã chuẩn hoá về đầu/ngày cuối ngày) |
| `departmentId` / `classId` | Bộ lọc đơn vị / lớp học |
| `teachingCourseId` | Bộ lọc **khóa học của giảng viên** (`teaching_courses`) |
| `teacherId` | Bộ lọc **giảng viên** — gộp mọi khóa học giảng viên đó phụ trách |
| `memberId` | Bộ lọc thành viên |
| `status` | `present` / `late` / `absent` / `excused` / `pending` |
| `method` | `qr` / `face` / `gps` / `manual` |
| `departmentIds` / `memberIds` | Phạm vi do `ReportScopeResolver` áp (null = không giới hạn) |

Quy tắc chuẩn hoá:
- `from > to` → tự động hoán đổi.
- Giá trị rỗng → `null` (không áp điều kiện thừa).
- `withScope()` trả về bản sao đã gắn phạm vi quyền.

Ba cách chuyển đổi: `fromRequest()`, `toArray()` (lưu JSON vào job), `fromArray()` (dựng lại trong job).

### 3.2. Các phương thức tổng hợp

| Phương thức | Kết quả |
|---|---|
| `overview()` | `total_sessions`, `total_records`, `present`, `late`, `absent`, `excused`, `pending`, `attendance_rate`, `total_members`, `avg_similarity`, `liveness_failure_rate` |
| `dailySeries()` | Chuỗi `labels` + `present/late/absent/rate` theo ngày (tối đa 365 ngày) |
| `byDepartment()` | Tổng hợp theo đơn vị (kèm `attendance_rate`) |
| `byClass()` | Tổng hợp theo lớp học (phiên mở từ lớp) |
| `byTeachingCourse()` | Tổng hợp theo **khóa học của giảng viên** (gom sinh viên từ nhiều lớp), kèm tên giảng viên |
| `byTeacher()` | Tổng hợp theo **giảng viên** — kèm số khóa học giảng viên đó dạy |
| `bySourceClass()` | Tổng hợp theo **lớp gốc** của sinh viên trong khóa học (`source_class_id`), kèm số sinh viên |
| `byMember()` | Bảng xếp hạng thành viên (limit mặc định 100) |
| `statusBreakdown()` | Cơ cấu trạng thái |
| `methodBreakdown()` | Cơ cấu phương thức điểm danh |
| `aiMetrics()` | Tỷ lệ khớp mặt & liveness (hạng mục 7.3) |
| `records()` | Danh sách bản ghi chi tiết (dùng cho export) |

Nội bộ, mọi truy vấn đều đi qua 3 query builder có ràng buộc phạm vi:
`recordQuery()`, `sessionQuery()`, `memberQuery()` — mỗi builder luôn có điều kiện
`organization_id = ?` **và** phạm vi `departmentIds` / `memberIds` nếu có.

### 3.3. Phạm vi dữ liệu theo quyền (`ReportScopeResolver`)

| Quyền | Phạm vi |
|---|---|
| `reports.view.all` | Toàn bộ tổ chức |
| `reports.view.department` | Trưởng đơn vị → đơn vị của mình + các đơn vị con; giảng viên/HR → toàn bộ đơn vị |
| `reports.view.own` | Chỉ hồ sơ thành viên của chính mình |

Người có nhiều quyền được hợp nhất theo phạm vi rộng nhất. Người không có hồ sơ thành viên
và chỉ có `reports.view.own` sẽ nhận phạm vi `memberIds = [0]` → không thấy dữ liệu nào.

> **Bắt buộc**: mọi controller báo cáo **phải** gọi `$this->scope->apply($user, $org, $filter)`
> trước khi truy vấn. Bỏ qua bước này sẽ làm rò rỉ dữ liệu chéo đơn vị.

---

## 4. 7.2 — Dashboard báo cáo

Route: `GET /organization/reports` (`reports.overview`) và `GET /organization/reports/data` (`reports.data`).

- Form lọc: khoảng thời gian, đơn vị, lớp, **khóa học**, **giảng viên**, thành viên, trạng thái, phương thức.
- Biểu đồ Chart.js: cột (chuỗi ngày), tròn (cơ cấu trạng thái / phương thức), đường (tỷ lệ chuyên cần).
- Bảng tổng hợp theo đơn vị / lớp / **khóa học** / **giảng viên** / **lớp gốc trong khóa học** / thành viên.
- Card chỉ số AI: tỷ lệ khớp mặt trung bình, tỷ lệ liveness thất bại.
- Endpoint `data` trả JSON để đổi bộ lọc không cần tải lại trang.

Quyền truy cập: `permission.any:reports.view.all,reports.view.department,reports.view.own`.

---

## 5. 7.3 — Báo cáo AI

`ReportService::aiMetrics()` tổng hợp từ bảng `attendance_record_logs`
(cột `matched`, `similarity`, `liveness_passed`):

| Chỉ số | Công thức |
|---|---|
| `attempts` | Số lần thử điểm danh bằng khuôn mặt |
| `matched` | Số lần khớp thành công |
| `match_rate` | `matched / attempts × 100` |
| `avg_similarity` | Trung bình `similarity` (làm tròn 4 chữ số) |
| `liveness_passed` / `liveness_failed` | Số lượt qua / bị chặn bởi liveness |
| `liveness_failure_rate` | `failed / (passed + failed) × 100` |

Các chỉ số này cũng được nhúng vào `overview()` (`avg_similarity`, `liveness_failure_rate`)
và vào sheet "Tổng quan" của file Excel.

---

## 6. 7.4 — `ExcelExportService`

Dùng **PhpSpreadsheet** (không dùng `maatwebsite/excel`) để kiểm soát luồng dữ liệu và tránh phụ thuộc trung gian.

### 6.1. Cấu trúc file

| Sheet | Nội dung |
|---|---|
| **Tổng quan** | Thông tin tổ chức, khoảng thời gian, thời điểm xuất + 9 chỉ tiêu tổng hợp |
| **Chi tiết** | Từng bản ghi: ngày, mã phiên, tiêu đề, lớp, **khóa học**, mã thành viên, họ tên, trạng thái, phương thức, nguồn, thời điểm điểm danh, ghi chú |
| **Tổng hợp** | Bảng theo đơn vị, lớp, **khóa học** và **giảng viên** (tổng / chuyên cần / muộn / vắng / tỷ lệ %) |

Tên file: `bao-cao-{type}-{slug-tổ-chức}_{YYYYMMDD}_{YYYYMMDD}.xlsx`
(ví dụ `bao-cao-attendance-uni-xanh-doi_20261001_20261031.xlsx`).

### 6.2. Lưu trữ

- Ghi vào `storage/app/exports/{organization_id}/{filename}` — disk `local` (**private**).
- Đường dẫn tương đối lưu ở `export_jobs.file_path` dạng `exports/{orgId}/{filename}`.
- Không có file nào được phục vụ trực tiếp qua `public/`; mọi lần tải đều đi qua route có kiểm tra quyền sở hữu.

### 6.3. Lưu ý kỹ thuật — PhpSpreadsheet 3.x

`Worksheet::setColumnWidth()` đã bị loại bỏ trong PhpSpreadsheet 3.x. Phải dùng:

```php
$sheet->getColumnDimension($column)->setWidth($width);
```

Service gom logic này vào helper `setColumnWidths(Worksheet $sheet, array $widths)` để tránh lặp.

---

## 7. 7.5 — Xuất nền & thông báo

### 7.1. Luồng

1. Người dùng chọn bộ lọc → `POST /organization/reports/exports` (`reports.exports.store`).
2. Controller tạo bản ghi `export_jobs` với `status = pending`, lưu `filters_json`.
3. `GenerateAttendanceExportJob` được dispatch (queue).
4. Job chuyển `status = processing` → sinh file → `status = completed`, lưu `file_path` + `completed_at`.
5. `ExportJobNotification` gửi thông báo trong ứng dụng + email cho người yêu cầu kèm link tải.
6. Người dùng tải file tại `GET /organization/reports/exports/{exportJob}/download`.

### 7.2. Job

| Thuộc tính | Giá trị |
|---|---|
| `timeout` | 600 giây |
| `tries` | 2 |
| Hỗ trợ | `Dispatchable`, `InteractsWithQueue`, `Queueable`, `SerializesModels` |

Job dựng lại bộ lọc từ `filters_json` bằng `ReportFilter::fromArray()`, nên **bộ lọc được
đóng băng tại thời điểm yêu cầu** — dữ liệu thay đổi sau đó không làm sai lệch kỳ vọng của người dùng.

Khi lỗi: ghi `status = failed` + `error_message` (cắt 500 ký tự) và gửi thông báo thất bại.

### 7.3. Kiểm soát truy cập file

| Điều kiện | Kết quả |
|---|---|
| Export thuộc tổ chức khác | `404` |
| Export của người dùng khác | `403` |
| Job chưa `completed` / file không tồn tại | `404` |
| Xoá export | Xoá file trên disk + bản ghi `export_jobs` |

---

## 8. 7.6 — Snapshot báo cáo

### 8.1. Bảng `report_snapshots`

| Cột | Kiểu | Ghi chú |
|---|---|---|
| `organization_id` | FK | Bắt buộc — `BaseTenantModel` áp global scope |
| `name` | string(190) | Tên hiển thị, mặc định `"{Loại báo cáo} (dd/mm/yyyy — dd/mm/yyyy)"` |
| `report_type` | string(80) | `attendance` / `member` / `department` |
| `filters_json` | JSON | Bộ lọc đã dùng để tính |
| `data_json` | JSON | Kết quả tổng hợp đã tính |
| `generated_at` | timestamp | Thời điểm sinh ảnh chụp |
| `deleted_at` | timestamp nullable | Soft delete (migration `000710`) |

Index sẵn có: `(organization_id, report_type)` — `snapshot_org_type_idx`.

### 8.2. Dữ liệu snapshot

Với `report_type = attendance`, `data_json` chứa:

```json
{
  "overview": { "total_sessions": 12, "attendance_rate": 87.5, "...": "..." },
  "status_breakdown": { "...": "..." },
  "method_breakdown": { "...": "..." },
  "ai_metrics": { "match_rate": 96.4, "liveness_failure_rate": 3.1 },
  "series": { "labels": ["01/11"], "present": [40], "late": [3], "absent": [2], "rate": [90.9] },
  "departments": [ { "name": "Khoa CNTT", "total": 30, "attendance_rate": 90.0 } ],
  "classes": [],
  "courses": [],
  "teachers": [],
  "generated_at": "2026-11-05T10:00:00+07:00"
}
```

### 8.3. So sánh 2 kỳ

`ReportSnapshotService::compare($current, $previous)` trả về, cho 6 chỉ số
(`total_sessions`, `total_records`, `present`, `late`, `absent`, `attendance_rate`):

```json
{
  "present": { "current": 400.0, "previous": 380.0, "delta": 20.0, "delta_percent": 5.3 }
}
```

`delta_percent` là `null` khi giá trị kỳ trước bằng 0 (tránh chia cho 0).

### 8.4. Route

| Method | Route | Quyền |
|---|---|---|
| GET | `/organization/reports/snapshots` | `reports.snapshot.manage` |
| POST | `/organization/reports/snapshots` | `reports.snapshot.manage` |
| GET | `/organization/reports/snapshots/{snapshot}` | `reports.snapshot.manage` |
| GET | `/organization/reports/snapshots/{snapshot}/download` | `reports.snapshot.manage` |
| DELETE | `/organization/reports/snapshots/{snapshot}` | `reports.snapshot.manage` |

Snapshot thuộc tổ chức khác → `404`. Tải snapshot trả **JSON** (kèm `filters` và `result`) để tích hợp BI hoặc lưu trữ lâu dài.

---

## 9. 7.7 — Tối ưu index

Migration `2026_01_01_000720_add_report_indexes_to_attendance_tables.php` thêm các index composite:

| Bảng | Index | Phục vụ truy vấn |
|---|---|---|
| `attendance_records` | `(organization_id, checked_in_at)` | Báo cáo theo ngày / xu hướng |
| `attendance_records` | `(organization_id, status, checked_in_at)` | Báo cáo theo trạng thái |
| `attendance_records` | `(organization_id, method, checked_in_at)` | Báo cáo theo phương thức |
| `attendance_sessions` | `(organization_id, session_date, status)` | Tổng số phiên theo kỳ |
| `organization_members` | `(organization_id, department_id, status)` | Lọc thành viên theo đơn vị |

Nguyên tắc: mọi truy vấn báo cáo đều lọc `organization_id` **trước**, rồi mới tới khoảng thời gian
và điều kiện phụ. Index composite giúp MySQL dùng được **một** index để lọc toàn bộ điều kiện
thay vì chọn 1 index rồi lọc phần còn lại bằng scan.

### 9.1. Ghi chú triển khai

- Laravel 12 không còn `doctrine/dbal`, nên không dùng `getDoctrineSchemaManager()` để kiểm tra index.
- Migration tự kiểm tra sự tồn tại bằng truy vấn thô:
  - SQLite → `SELECT name FROM sqlite_master WHERE type='index' ...`
  - MySQL → `SELECT index_name FROM information_schema.statistics ...`
- Migration an toàn khi chạy lại (`up()` bỏ qua index đã có, `down()` chỉ xoá index tồn tại).

### 9.2. Giảm tải bằng snapshot

Ngoài index, cơ chế snapshot (7.6) giữ nguyên số liệu đã tính để đọc lại nhiều lần —
đặc biệt hữu ích khi xuất báo cáo theo quý hoặc theo năm nhiều lần trong hội đồng quản trị.

---

## 10. Ma trận quyền

| Permission | Mô tả | Ai được cấp mặc định |
|---|---|---|
| `reports.view.own` | Xem báo cáo cá nhân | student, staff, instructor, hr-staff, dept-head, org-admin, org-owner |
| `reports.view.department` | Xem báo cáo theo đơn vị | instructor, hr-staff, dept-head, org-admin, org-owner |
| `reports.view.all` | Xem báo cáo toàn tổ chức | hr-staff, org-admin, org-owner |
| `reports.export` | Xuất báo cáo Excel | instructor, hr-staff, dept-head, org-admin, org-owner |
| `reports.snapshot.manage` | Quản lý snapshot báo cáo | org-admin, org-owner |

Nguồn: `backend/app/Support/PermissionCatalog.php`.

---

## 11. Kiểm thử

`backend/tests/Feature/ReportTest.php` — 23 test:

| Nhóm | Test |
|---|---|
| Tổng hợp | `test_tong_quan_bao_cao_dung_so_lieu`, `test_tong_hop_theo_don_vi`, `test_tong_hop_theo_lop_khoa_hoc_va_giang_vien`, `test_mot_giang_vien_day_nhieu_khoa_hoc` |
| Bộ lọc | `test_bo_loc_trang_thai_va_phuong_thuc`, `test_bo_loc_khoang_thoi_gian` |
| AI | `test_bao_cao_ai` |
| UI & phân quyền | `test_trang_bao_cao_hien_thi`, `test_thanh_vien_chi_thay_bao_cao_ca_nhan`, `test_trang_bao_bao_bao_loi_khong_co_quyen` |
| Cách ly tenant | `test_bao_cao_khong_leak_sang_to_chuc_khac` |
| Export | `test_tao_export_job_va_dispatch_job_nen`, `test_job_xuat_tao_file_va_thong_bao`, `test_tai_file_export`, `test_khong_tai_duoc_export_cua_nguoi_khac`, `test_export_job_that_bai_ghi_nhan_loi`, `test_xoa_export_job`, `test_thanh_vien_khong_co_quyen_export_bi_tu_choi` |
| JSON | `test_endpoint_json_bao_cao` |
| Snapshot | `test_tao_anh_chup_bao_cao`, `test_danh_sach_va_chi_tiet_anh_chup`, `test_anh_chup_cua_to_chuc_khac_bi_404`, `test_thanh_vien_khong_co_quyen_snapshot_bi_tu_choi`, `test_so_sanh_hai_anh_chup` |

Kết quả toàn dự án: **175 test / 471 assertions xanh**; PHPStan (level max) không lỗi.

---

## 12. Checklist review PR cho phân hệ báo cáo

- [ ] Mọi truy vấn báo cáo đều đi qua `ReportScopeResolver::apply()`.
- [ ] Không truy vấn `attendance_records` mà thiếu điều kiện `organization_id`.
- [ ] Không lộ đường dẫn file export ra ngoài (không dùng `public/`).
- [ ] Route tải file kiểm tra cả quyền sở hữu (`organization_id` + `user_id`).
- [ ] File export luôn nằm trên disk `local` (private).
- [ ] Bộ lọc mới phải được thêm vào `ReportFilter` **và** `validationRules()` **và** `toArray()`/`fromArray()`.
- [ ] Migration index phải kiểm tra tồn tại trước khi tạo (không dùng doctrine/dbal).
- [ ] Test cách ly tenant cho mọi endpoint mới (403 khi đủ quyền nhưng sai tổ chức).

---

## 13. Liên kết

- [roadmap.md](roadmap.md) — lộ trình tổng thể (GĐ7)
- [authorization.md](authorization.md) — RBAC & phạm vi dữ liệu
- [database.md](database.md) — schema `export_jobs`, `report_snapshots`
- [api.md](api.md) — hợp đồng API báo cáo
- [member-portal.md](member-portal.md) — GĐ6 (cổng thành viên)
