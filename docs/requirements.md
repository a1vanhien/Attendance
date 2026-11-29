# Smart Attendance Platform — Yêu cầu nghiệp vụ

> Tài liệu nguồn cho toàn bộ kiến trúc. Mọi quyết định kỹ thuật ở `architecture.md`, `database.md`, `api.md` phải truy ngược được về nhu cầu tại đây.

## 1. Bối cảnh và mục tiêu

Smart Attendance Platform (SAP) là nền tảng **SaaS đa tổ chức** cung cấp dịch vụ điểm danh thông minh cho:

### 1.1. Mô hình 4 tầng

```
Super Admin (nền tảng)  →  quản lý thuê bao & duyệt tổ chức
        │
Tổ chức / Trường học   →  quản lý GIÁO VIÊN / GIẢNG VIÊN / QUẢN LÝ + LỚP HỌC
        │
Giáo viên / Giảng viên  →  quản lý KHÓA HỌC (gom SV từ nhiều lớp) & SINH VIÊN
        │
Học sinh / Sinh viên    →  cổng thành viên (điểm danh, xem lịch sử, gửi yêu cầu)
```

Ba khái niệm phân biệt: **Môn học** (`courses`, danh mục của tổ chức) ·
**Lớp học** (`classes`, do tổ chức tạo & chứa sinh viên) ·
**Khóa học** (`teaching_courses`, do giảng viên tạo gom SV từ nhiều lớp).

- **Đăng ký chỉ dành cho tổ chức.** Tài khoản cá nhân (học sinh, sinh viên, nhân viên)
  **không tự đăng ký** — do quản trị tổ chức cấp tự động từ danh sách.
- **Tài khoản giáo viên / quản lý** do tổ chức tạo **tự động** (import danh sách) hoặc
  **thủ công** (form thành viên).
- **Tài khoản học sinh / sinh viên / nhân viên** được tạo **tự động** qua import danh sách
  email + ngày sinh. Mật khẩu ban đầu = **ngày sinh dạng `ddmmyyyy`**, bắt buộc đổi ở
  lần đăng nhập đầu tiên.

### 1.2. Ba vertical (nhóm nghiệp vụ)

Loại tổ chức quyết định **nhãn giao diện**, **cấu trúc tổ chức** và **tính năng được bật**:

| Vertical | Loại tổ chức (`organizations.type`) | Học sinh | Giáo viên | Cấu trúc | Tính năng |
|---|---|---|---|---|---|
| `organization` | `other`, `company`, `training_center` | Nhân viên | Quản lý / Nhân sự | Phòng ban → Nhóm | Ẩn Khóa học / Lớp học; điểm danh theo phòng ban + ca |
| `university` | `university`, `college` | Sinh viên / Học viên | Giảng viên | Khoa / Viện → Lớp (gắn Học phần, Học kỳ, Năm học) | Đầy đủ khóa học / lớp / học kỳ |
| `school` | `school` | Học sinh | Giáo viên | Khối → Lớp (môn học, học kỳ) | Ẩn "Chương trình đào tạo", chỉ "Môn học" |

Ba loại **đăng ký công khai**: `other` (Tổ chức chung), `university` (Trường Đại học),
`school` (Trường phổ thông). Các loại còn lại chỉ tạo được từ Super Admin.

### 1.3. Đặc thù từng nhóm

| Nhóm tổ chức | Đặc thù |
|---|---|
| Trường đại học / cao đẳng | Nhiều khoa, học phần, lớp học phần, chuyên cần theo buổi |
| Trường phổ thông | Lớp theo khối, tiết học, điểm danh đầu buổi |
| Trung tâm đào tạo | Lớp học viên, khóa học ngắn hạn, điểm danh linh hoạt |
| Doanh nghiệp | Nhân viên theo phòng ban, ca làm việc, chấm công ra vào |

**Mục tiêu sản phẩm**

1. Một nền tảng duy nhất phục vụ nhiều tổ chức, **dữ liệu tách biệt tuyệt đối** giữa các tổ chức.
2. Hỗ trợ **nhiều mô hình điểm danh**: QR động, nhận diện khuôn mặt, GPS, thủ công — bật/tắt linh hoạt theo tổ chức và theo từng phiên.
3. Cho phép cấu hình mô hình điểm danh khác nhau theo từng tổ chức (trường học dùng QR + mặt; doanh nghiệp dùng GPS + ca).
4. Quản lý vòng đời thuê bao: đăng ký → **yêu cầu gói** → Super Admin duyệt → kích hoạt → theo dõi hạn dùng → gia hạn.
5. Bảo vệ dữ liệu sinh trắc học (khuôn mặt) ở mức tương đương dữ liệu nhạy cảm.
6. Giao diện & chức năng **tự động thích nghi** theo loại tổ chức (3 vertical) — không phải sửa mã nguồn khi phục vụ nhóm khách hàng mới.

**Nguyên tắc bất di bất dịch**

- Không tự ý đổi công nghệ đã chốt: PHP 8.3 / Laravel, Blade + Bootstrap 5 + JS + Chart.js, MySQL, Python + FastAPI + InsightFace, Redis, Laravel Reverb, Docker + Nginx.
- Không để lộ dữ liệu tổ chức A sang tổ chức B bất kể tầng ứng dụng (rò rỉ qua API cũng bị chặn).
- Không đưa ảnh khuôn mặt gốc lên trình duyệt nếu đã lưu được embedding.
- Mọi thao tác quản trị và thao tác nhạy cảm (điểm danh thủ công, xuất báo cáo, đổi quyền) đều phải có nhật ký.

## 2. Thuật ngữ

| Thuật ngữ | Định nghĩa |
|---|---|
| Tổ chức (Organization / Tenant) | Đơn vị khách hàng, có dữ liệu và không gian quản trị riêng |
| Vertical | Nhóm nghiệp vụ quyết định nhãn giao diện & tính năng: `organization`, `university`, `school` |
| Cấp tổ chức (Tenant Scope) | Ranh giới dữ liệu; mọi truy vấn nghiệp vụ đều bị giới hạn trong tenant hiện tại |
| Thành viên (Member) | Người dùng thuộc tổ chức: học sinh, giảng viên, giáo viên, nhân viên |
| Giáo viên (Teacher / Lecturer) | Thành viên loại `lecturer`/`manager` được phân công phụ trách lớp; quản lý học sinh, duyệt yêu cầu điều chỉnh của lớp mình |
| Phân công giụ trách lớp (Teaching Assignment) | Bản ghi gắn giáo viên với một lớp, có khoảng thời gian (`starts_on`/`ends_on`) — nguồn sự thật cho phạm vi duyệt yêu cầu |
| Môn học / Học phần (Course) | Danh mục môn học của **tổ chức** (bảng `courses`) — dùng để gắn lớp học vào một môn |
| Lớp học (Class Room) | Lớp do **tổ chức** tạo, chứa danh sách sinh viên (bảng `classes` + `class_members`) — nguồn sự thật danh sách sinh viên; có `homeroom_teacher_id` (giáo viên chủ nhiệm) |
| Khóa học (Teaching Course) | Lớp học *ảo* do **giảng viên** quản lý (bảng `teaching_courses`), gom sinh viên từ **nhiều lớp khác nhau**; phiên điểm danh mở từ khóa học |
| Phiên điểm danh (Attendance Session) | Một sự kiện điểm danh cho một lớp/khóa tại một thời điểm |
| Phương thức (Method) | QR, Face, GPS, Manual — cấu hình bật/tắt |
| Kết quả (Record) | Một dòng điểm danh của một thành viên trong một phiên |
| Face Template | Vector embedding + ảnh tham chiếu + metadata liveness của một thành viên |
| Face Event | Kết quả nhận diện (ảnh gửi lên AI service), tách khỏi dữ liệu nghiệp vụ |
| Điều chỉnh (Adjustment Request) | Yêu cầu sửa kết quả điểm danh do thành viên gửi, cần duyệt; có thể được duyệt kèm điều chỉnh sang trạng thái khác (`final_status`) |
| Gói dịch vụ (Plan) | Định nghĩa giới hạn + tính năng + thời hạn |
| Subscription | Một lần thuê bao của một tổ chức theo một gói |
| Yêu cầu thuê bao | Subscription ở trạng thái `pending` do tổ chức gửi (`source = organization`), chờ Super Admin duyệt |
| Hạn dùng (Expiry) | Mốc thời gian hết hạn của subscription gắn với tổ chức |

## 3. Yêu cầu chức năng theo phân hệ

### 3.1. Phân hệ A — Super Admin (nền tảng)

| Mã | Hạng mục | Yêu cầu |
|---|---|---|
| SA-01 | Quản lý tổ chức | Xem/tạo/sửa; duyệt đăng ký; kích hoạt/tạm dừng; xóa mềm (soft delete) |
| SA-02 | Quản lý tài khoản quản trị | Tạo super admin, admin hỗ trợ, phân quyền, đặt lại mật khẩu, khóa 2FA |
| SA-03 | Quản lý gói dịch vụ | CRUD gói: giá, thời hạn, hạn mức (thành viên, phiên, lần điểm danh), tính năng bật/tắt |
| SA-04 | Quản lý thời hạn | Gia hạn, đặt ngày hết hạn, cảnh báo trước 7/3/1 ngày, tự khoá khi quá hạn |
| SA-04b | Duyệt yêu cầu thuê bao | Danh sách yêu cầu `pending` (lọc theo nguồn `organization`/`platform`); duyệt → `active` + kích hoạt tổ chức + sinh hóa đơn; từ chối kèm lý do + thông báo chủ tổ chức |
| SA-05 | Quản lý thanh toán | Ghi nhận hóa đơn thủ công (chuyển khoản/tiền mặt), đối chiếu, trạng thái thanh toán, xuất biên bản |
| SA-06 | Theo dõi chỉ số nền tảng | Tổng tổ chức, tổng thành viên, tổng lượt điểm danh, doanh thu theo tháng |
| SA-07 | Thông báo toàn hệ thống | Gửi thông báo tới toàn bộ tổ chức hoặc nhóm tổ chức (theo gói, theo trạng thái) |
| SA-08 | Nhật ký hoạt động | Xem log toàn hệ thống, lọc theo actor/target/thời gian, export |
| SA-09 | Giới hạn sử dụng | Cảnh báo khi tổ chức vượt hạn mức gói; công cụ kiểm tra sức chứa hệ thống |

### 3.2. Phân hệ B — Organization Admin

| Mã | Hạng mục | Yêu cầu |
|---|---|---|
| OA-01 | Hồ sơ tổ chức | Tên, logo, mô tả, địa chỉ, mã số thuế, tên miền phụ (subdomain) |
| OA-01b | Yêu cầu thuê bao | Chọn gói dịch vụ + ghi chú → gửi yêu cầu (`pending`); xem trạng thái yêu cầu & thời hạn gói đang dùng; hạn mức sử dụng |
| OA-02 | Cơ cấu tổ chức | Cây phòng ban/khoa/bộ môn (phân cấp vô hạn), mã đơn vị, trưởng đơn vị; **nhãn đơn vị đổi theo vertical** (Phòng ban / Khoa / Khối) |
| OA-03 | Thành viên | **Cấp tài khoản tự động** bằng import CSV/XLSX (email + ngày sinh, mật khẩu = `ddmmyyyy`); tạo tài khoản giáo viên/quản lý thủ công; CRUD, phân vai trò, trạng thái nhân sự |
| OA-04 | Lớp / khóa / nhóm | CRUD lớp (thuộc khoa), khóa học/môn học, gán giảng viên, gán thành viên; **module ẩn/hiện theo vertical** |
| OA-05 | Tài khoản & phân quyền | Tạo tài khoản, gán role, phân quyền chi tiết (override), khóa/mở khóa, đặt lại mật khẩu |
| OA-06 | Cấu hình phương thức điểm danh | Bật/tắt QR, Face, GPS, Manual; tham số mặc định (bán kính, ngưỡng, số giây QR) |
| OA-07 | Cấu hình bảo mật riêng | MFA bắt buộc, IP whitelist, số phiên đăng nhập, thời hạn phiên, khóa tài khoản sau N lần sai |
| OA-08 | Branding & thông báo | Logo, màu chủ đạo, mẫu thông báo tự động (có mặt / vắng / muộn / duyệt điều chỉnh) |

### 3.3. Phân hệ C — Điểm danh

| Mã | Hạng mục | Yêu cầu |
|---|---|---|
| AT-01 | Tạo phiên | Chọn lớp/khóa, tiêu đề, thời gian, giờ muộn, phương thức được phép, mã phiên ngắn |
| AT-02 | QR động | Token ký số, hạn 15–60s, nonce chống phát lại, vòng xoay, tự làm mới |
| AT-03 | Quét QR bằng điện thoại | Web camera qua `getUserMedia` + `BarcodeDetector`/jsQR; kiểm tra thành viên đúng lớp; chống chụp màn hình |
| AT-04 | Nhận diện khuôn mặt | Chụp/ghi video, gửi AI service, hiển thị kết quả; điểm danh qua thiết bị giảng viên |
| AT-05 | GPS | HTML5 Geolocation, kiểm tra bán kính, cảnh báo giả định vị (accuracy thấp / mock) |
| AT-06 | Realtime | Theo dõi kết quả trực tiếp qua WebSocket (Laravel Reverb), đếm người có mặt |
| AT-07 | Điểm danh thủ công | Giảng viên chỉ định trạng thái cho thành viên với lý do bắt buộc, có log |
| AT-08 | Xuất Excel | Xuất kết quả phiên và báo cáo tổng hợp (.xlsx) |

### 3.4. Phân hệ D — AI nhận diện khuôn mặt

| Mã | Hạng mục | Yêu cầu |
|---|---|---|
| AI-01 | Đăng ký khuôn mặt | Nhiều ảnh/mẫu, chuẩn hóa khuôn mặt, sinh embedding, lưu template |
| AI-02 | Liveness Detection | Chống ảnh tĩnh, video phát lại (replay), ảnh in; kiểm tra chớm mắt / cử động đầu |
| AI-03 | Đối chiếu | Cosine similarity so với template, ngưỡng theo cấu hình |
| AI-04 | API độc lập | FastAPI, xác thực bằng service token, không truy cập DB trực tiếp |
| AI-05 | Bảo vệ sinh trắc học | Ảnh gốc không lưu lâu dài, embedding mã hóa, log truy cập, xóa theo chính sách |

### 3.5. Phân hệ E — Member Portal

| Mã | Hạng mục | Yêu cầu |
|---|---|---|
| MP-01 | Đăng nhập | Email/SDT + mật khẩu; đăng nhập SSO theo tên miền tổ chức; trạng thái MFA |
| MP-02 | Đăng ký khuôn mặt | Quy trình 3 bước (chụp → liveness → xác nhận), xử lý lại khi chưa đạt |
| MP-03 | Quét QR | Mở mã QR phiên → hiển thị QR → quét → xác nhựn GPS nếu bật → ghi nhận |
| MP-04 | Xác thực GPS | Yêu cầu quyền vị trí, hiển thị khoảng cách tới vùng được phép |
| MP-05 | Lịch sử điểm danh | Danh sách theo thời gian, bộ lọc theo lớp/khoa/trạng thái, thống kê cá nhân |
| MP-06 | Yêu cầu điều chỉnh | Gửi yêu cầu kèm lý do + bằng chứng; theo dõi trạng thái chờ/duyệt/từ chối |
| MP-07 | Thông báo | Trong ứng dụng + email, đọc/chưa đọc, deep-link tới phiên liên quan |
| MP-08 | Gửi yêu cầu điều chỉnh tại chỗ | Học sinh vắng mặt / đi muộn gửi yêu cầu ngay tại cổng (modal), kèm lý do + bằng chứng; cho phép gửi cho phiên đã đóng mà chưa có bản ghi (hệ thống tự tạo bản ghi `absent`) |

### 3.6. Phân hệ F — Báo cáo & thống kê

| Mã | Hạng mục | Yêu cầu |
|---|---|---|
| RP-01 | Tổng quan | Tổng số tham gia, tỷ lệ chuyên cần, muộn, vắng mặt, miễn/cơ sở |
| RP-02 | Theo đơn vị | Lớp, khoa, khóa học, giảng viên, phòng ban |
| RP-03 | Theo thời gian | Biểu đồ ngày/tuần/tháng, xu hướng chuyên cần |
| RP-04 | Báo cáo AI | Tỷ lệ khớp khuôn mặt theo phương thức, số lần thất bại liveness |
| RP-05 | Xuất báo cáo | Excel theo bộ lọc đang chọn; định dạng cột theo yêu cầu từng loại tổ chức |

### 3.7. Phân hệ G — Mô hình tổ chức theo 3 vertical

Nền tảng phục vụ **3 nhóm nghiệp vụ** (vertical), mỗi nhóm có cấu trúc & nhãn riêng
nhưng dùng chung một mô hình phân quyền 4 tầng:

```
Super Admin ──duyệt thuê bao──▶ Tổ chức ──quản lý──▶ Giáo viên ──quản lý──▶ Học sinh
```

| Mã | Hạng mục | Yêu cầu |
|---|---|---|
| SH-01 | Loại tổ chức | Đăng ký công khai mở **3 loại**: `other` (Tổ chức chung), `university` (Trường Đại học), `school` (Trường phổ thông); loại khác chỉ tạo từ Super Admin |
| SH-01b | Chọn gói khi đăng ký | Bắt buộc chọn gói dịch vụ; hệ thống tạo `subscription` ở trạng thái `pending` với `source = organization` |
| SH-02 | Quản lý giáo viên | Quản trị thêm/sửa/xoá giáo viên (tự động qua import hoặc thủ công); phân công giáo viên phụ trách lớp (`teaching_assignments`) |
| SH-03 | Quản lý học sinh | Giáo viên thêm/sửa/import học sinh của trường; giáo viên KHÔNG sửa/xoá giáo viên khác |
| SH-04 | Lớp của tôi | Màn hình riêng cho giáo viên: lớp phụ trách, phiên đang mở, số yêu cầu chờ duyệt, tỉ lệ chuyên cần / muộn / vắng |
| SH-05 | Duyệt theo lớp | Giáo viên chỉ thấy & duyệt được yêu cầu của lớp mình phụ trách; quản trị có `view-all` thì xem toàn bộ |
| SH-06 | Duyệt nhưng điều chỉnh | Giáo viên có thể duyệt đúng đề xuất HOẶC chốt trạng thái khác; trạng thái cuối lưu ở `final_status` và được thông báo rõ cho học sinh |
| SH-07 | Nhãn động | Nhãn thành viên / cấu trúc / tính năng đổi theo vertical: Học sinh–Giáo viên–Khối–Môn học (school), Sinh viên–Giảng viên–Khoa–Học phần (university), Nhân viên–Quản lý–Phòng ban (organization) |
| SH-08 | Ẩn/hiện module | Vertical `organization` **ẩn** menu & chức năng Khóa học / Lớp học; vertical `school` chỉ có "Môn học" (không có "Chương trình đào tạo") |
| SH-09 | Role theo vertical | Bộ role chuẩn được provision theo vertical: `organization` không có `student`/`instructor`; nhãn role đổi ("Giáo viên"/"Giảng viên", "Trưởng khối"/"Trưởng khoa"/"Quản lý phòng ban") |
| SH-10 | Mật khẩu `ddmmyyyy` | Ngày sinh **bắt buộc** khi tạo/import thành viên; mật khẩu ban đầu = ngày sinh dạng `ddmmyyyy`; `must_change_password = true` |
| SH-11 | Khóa học của giảng viên | Giảng viên tạo **khóa học** (`teaching_courses`) gom sinh viên từ **nhiều lớp khác nhau** (`teaching_course_members`, dedupe theo `member_id`, lưu `source_class_id`); giảng viên chỉ thấy khóa học của mình |
| SH-12 | Phiên điểm danh mở từ khóa học | Phiên (`attendance_sessions.teaching_course_id`) mở ngay từ trang chi tiết khóa học; danh sách tham gia = sinh viên trong khóa học |
| SH-13 | Import kèm lớp | Cột CSV `class_code` → tạo/gắn sinh viên vào lớp (`class_members.role = 'student'`); lớp được tạo tự động nếu chưa có |
| SH-14 | Menu theo tầng | Mỗi tầng vai trò có menu riêng, không trùng route: Super Admin (nền tảng) · Tổ chức (nhân sự / cấu hình / điểm danh / báo cáo / cá nhân) · Giảng viên (giảng dạy / điểm danh / báo cáo / cá nhân) · Sinh viên (cổng thành viên / cá nhân) |
| SH-15 | Phạm vi giảng viên | Giảng viên chỉ xem/sửa **sinh viên lớp mình phụ trách** (`teaching_assignments`); không thấy giáo viên khác, không thấy menu quản trị tổ chức (`organization.roles.view`, `organization.departments.view` bị gỡ khỏi role `instructor`) |

**Hành vi điểm danh của học sinh giữ nguyên**: học sinh tự quét QR / nhận diện mặt / GPS ghi thẳng kết quả. Yêu cầu điều chỉnh chỉ phát sinh khi cần sửa kết quả đã ghi.

## 4. Yêu cầu phi chức năng

| Mã | Hạng mục | Yêu cầu định lượng |
|---|---|---|
| NF-01 | Hiệu năng | Trang danh sách < 1.5s với 50k bản ghi (server-side pagination + index); API < 300ms p95 |
| NF-02 | Realtime | Đẩy kết quả điểm danh tới giảng viên < 2s |
| NF-03 | Khả dụng | Uptime 99.5%; có healthcheck cho Laravel, FastAPI, MySQL, Redis |
| NF-04 | Mở rộng | ≥ 1.000 tổ chức; ≥ 100.000 thành viên/tổ chức; partition bảng log theo tháng |
| NF-05 | Bảo mật | Mật khẩu băm bcrypt/argon2; RBAC ở cả route và UI; CSRF cho form Blade; rate limit API |
| NF-06 | Bảo mật dữ liệu | Mã hóa kết nối TLS; mã hóa cột nhạy cảm (embedding, tài khoản ngân hàng) |
| NF-07 | Nhật ký | Giữ log tối thiểu 12 tháng (theo `data-retention.md`) |
| NF-08 | Bản địa | Múi giờ UTC ở tầng lưu trữ, hiển thị theo múi giờ tổ chức; ngôn ngữ Việt/Anh |
| NF-09 | Responsive | Hỗ trợ ≥ 360px (điện thoại), tablet, desktop ≥ 1440px |
| NF-10 | Tương thích | Trình duyệt: Chrome/Edge/Safari bản mới nhất; iOS Safari 16+ |

## 5. Yêu cầu bảo mật (tóm tắt — chi tiết ở `threat-model.md`)

1. **Cách ly tenant**: mọi bảng nghiệp vụ có `organization_id`; global scope tự động; middleware xác thực tenant từ subdomain/header; truy cập chéo tenant trả 404 (không 403 để không rò rỉ sự tồn tại).
2. **Biometric**: embedding lưu dạng blob mã hóa (AES-256-GCM); ảnh gốc lưu tối đa 30 ngày phục vụ đào tạo lại rồi tự xóa; mọi lần truy cập template đều log.
3. **Chống giả mạo điểm danh**: QR nonce 1-lần + chữ ký HMAC + hạn ngắn; GPS chặn mock provider; Face kết hợp liveness.
4. **Bảo vệ API**: Sanctum token, scope theo vai trò, rate limit theo IP + user, audit log cho API nhạy cảm.
5. **Đặc quyền**: Super Admin không tự động đọc dữ liệu sinh trắc học của tổ chức; xóa cần xác nhận hai bước.

## 6. Ranh giới (Out of scope cho giai đoạn 1)

- Thanh toán trực tuyến tự động (đã chốt làm thủ công ở giai đoạn đầu).
- Chấm công tính lương, tích hợp HRM/school ERP.
- Ứng dụng native iOS/Android (giai đoạn 1 là web responsive PWA).
- Nhận diện ở nhóm lớn quá 200 người/nhóm cùng lúc.

## 7. Rủi ro sản phẩm cần kiểm chứng sớm

| Rủi ro | Ảnh hưởng | Cách kiểm chứng |
|---|---|---|
| InsightFace độ trùng khớp trên camera giám sát/sẵn sàng | Điểm danh sai | PoC trên 50 người, 3 điều kiện ánh sáng |
| Liveness chặn quá chặt trên điện thoại giá rẻ | Người dùng không điểm danh được | PoC 20 thiết bị Android giá rẻ |
| QR bị chụp màn hình chuyển tiếp | Gian lận | Bắt buộc nonce 1-lần + kiểm tra hành vi chuyển tab |
| Nhiều tổ chức gây query chậm do thiếu index | SLO không đạt | Benchmark với 1.000 tổ chức giả lập |
