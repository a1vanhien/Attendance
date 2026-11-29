# Sổ tay Quản trị viên tổ chức — Smart Attendance

> Vai trò quản lý nội bộ một tổ chức: cơ cấu, nhân sự, lớp học, cấu hình bảo mật, thương hiệu và báo cáo.

Đường dẫn quản trị: **`/organization`**

---

## 0.0 Menu tổ chức (4 nhóm phẳng)

Menu của quản trị tổ chức được chia thành **4 nhóm phẳng** — **không có accordion**,
mỗi mục bấm **1 lần** là tới trang:

| Nhóm | Mục |
|---|---|
| **Nhân sự** | **Tài khoản** (gộp Giáo viên · Học sinh · Tài khoản quản trị) · Lớp học · Môn học |
| **Điểm danh** | Phiên điểm danh · Vị trí điểm danh · Yêu cầu điều chỉnh |
| **Báo cáo** | **Báo cáo** (tab: Tổng quan · Xuất Excel · Ảnh chụp) |
| **Cấu hình** | **Cài đặt tổ chức** · Gói dịch vụ |

> 💡 Nhóm **"Cấu hình"** gộp toàn bộ cấu hình cũ (hồ sơ, thương hiệu, bảo mật, phương
> thức điểm danh, cơ cấu) vào **một trang hub** — xem mục 1.1.

---

## 0. Bạn đang quản trị loại tổ chức nào?

Hệ thống có **3 loại tổ chức**, mỗi loại điều chỉnh nhãn & tính năng:

| Loại tổ chức | Dành cho | Nhãn thành viên | Nhãn giáo viên | Đơn vị | Lớp | Khóa học |
|---|---|---|---|---|---|---|
| **Tổ chức chung** | Doanh nghiệp, trung tâm đào tạo, tổ chức phi lợi nhuận | Nhân viên | Nhân sự / Quản lý | Phòng ban | *(ẩn)* | *(ẩn)* |
| **Trường Đại học** | Đại học, cao đẳng | Sinh viên / Học viên | Giảng viên | Khoa / Viện | Lớp | Học phần |
| **Trường phổ thông** | Trường THPT / THCS | Học sinh | Giáo viên | Khối | Lớp | Môn học |

> 💡 Loại tổ chức được chọn khi **đăng ký** và do Super Admin duyệt — không tự đổi
> sau khi đã có dữ liệu. Toàn bộ menu, tiêu đề form, danh sách loại thành viên và
> module được bật/ẩn đều **tự động theo loại tổ chức**.

### 0.1 Ai cấp tài khoản cho ai?

| Tầng | Ai | Cách cấp tài khoản |
|---|---|---|
| 2 | Bạn (chủ tổ chức / quản trị) | Đăng ký tổ chức → chờ Super Admin duyệt |
| 3 | Giáo viên / Giảng viên / Quản lý | Import danh sách (cột `role` + `classes`) **hoặc** tạo thủ công |
| 4 | Học sinh / Sinh viên / Nhân viên | Import danh sách (email + ngày sinh) **hoặc** tạo thủ công |

> 🔑 Tài khoản tầng 3 & 4 được tạo **tự động** với mật khẩu = **ngày sinh** (`ddmmyyyy`)
> và bắt buộc đổi mật khẩu ở lần đăng nhập đầu tiên.

---

## 1. Cài đặt tổ chức (hub)

Đường dẫn: **`/organization/settings`** — menu **Cấu hình → Cài đặt tổ chức**.

Trang này gom **toàn bộ** cấu hình tổ chức vào **5 tab**. Các URL cũ
(`/organization/profile`, `/organization/branding`, `/organization/security`,
`/organization/attendance-methods`, `/organization/departments`) **vẫn hoạt động** —
mỗi tab có link **"Mở trang đầy đủ"** trỏ về URL cũ.

| Tab | Nội dung | URL đầy đủ |
|---|---|---|
| **Hồ sơ** | Tên, mã số thuế, email, điện thoại, địa chỉ, múi giờ | `/organization/profile` |
| **Thương hiệu** | Logo, màu chính/phụ, mẫu thông báo | `/organization/branding` |
| **Bảo mật** | 2FA bắt buộc, danh sách IP, số phiên, số lần sai | `/organization/security` |
| **Điểm danh** | Bật/tắt QR · Khuôn mặt · GPS · Thủ công | `/organization/attendance-methods` |
| **Cấu trúc** | Cây đơn vị (khoa/phòng ban/khối) — thêm / sửa / xoá ngay trong tab | `/organization/departments` |

> 💡 Mỗi tab **submit về đúng route cũ** — dữ liệu không bị tách rời, chỉ là giao diện
> gom lại cho gọn.

> ✅ **Sau khi bấm "Lưu", bạn quay lại đúng tab đang làm việc** (URL giữ nguyên
> `?tab=...`) kèm thông báo xanh "Đã lưu …". Không bị đẩy sang trang cũ.

### 1.0.1 Quản lý đơn vị ngay trong tab "Cấu trúc"

Tab **Cấu trúc** không chỉ là danh sách xem — bạn có thể làm mọi thứ ngay tại đó:

| Thao tác | Cách làm |
|---|---|
| **Thêm đơn vị** | Bấm **"Thêm đơn vị"** → điền Mã · Tên · Loại · Đơn vị cha · Thứ tự → **Lưu** |
| **Sửa đơn vị** | Bấm nút ✏️ trên dòng tương ứng → sửa → **Lưu thay đổi** |
| **Xoá đơn vị** | Bấm nút 🗑️ → xác nhận |

> ⚠️ Không thể xoá đơn vị còn **đơn vị con** hoặc còn **thành viên** — hãy chuyển
> hoặc xoá những thứ đó trước.

> 💡 Thay đổi ở đây và ở trang `/organization/departments` là **cùng một dữ liệu**.

### 1.1 Chính sách ảnh đại diện từ khuôn mặt

Trong tab **Bảo mật** (hoặc tab **Hồ sơ**) có mục **"Dùng ảnh khuôn mặt làm ảnh đại diện"**:

| Trạng thái | Hành vi |
|---|---|
| **Bật** (mặc định) | Khi thành viên đăng ký khuôn mặt thành công, **ảnh chụp đầu tiên** được lưu làm ảnh đại diện |
| **Tắt** | Không lưu ảnh mặt gốc làm avatar — chỉ lưu vector đặc trưng đã mã hoá |

- Mỗi lần dùng ảnh mặt làm avatar đều được ghi vào `biometric_access_logs`
  với action `avatar_from_face` → có dấu vết kiểm toán.
- Khi thu hồi sinh trắc học, avatar lấy từ khuôn mặt sẽ **bị xoá tự động**.
- Thành viên luôn có thể **tự xoá** ảnh đại diện tại **Hồ sơ của tôi**.

> ⚠️ **Rủi ro pháp lý**: ảnh khuôn mặt là **dữ liệu sinh trắc học nhạy cảm**. Nếu tổ
> chức không có nhu cầu dùng ảnh làm avatar, hãy **TẮT** cờ này. Ảnh avatar lưu ở
> đường dẫn riêng (`avatars/…`) và **tách hoàn toàn** khỏi bảng `face_templates`
> (chỉ chứa embedding AES-256-GCM).

### 1.2 Hồ sơ tổ chức

Đường dẫn đầy đủ: **`/organization/profile`**

| Trường | Ghi chú |
|---|---|
| Tên hiển thị | Xuất hiện trên header mọi trang |
| Mã số thuế | Được **mã hóa** khi lưu |
| Email liên hệ | Dùng cho thông báo hệ thống |
| Điện thoại | Được mã hóa khi lưu |
| Địa chỉ | Được mã hóa khi lưu |
| Múi giờ | Ảnh hưởng tới giờ mở/đóng phiên |
| Phương thức điểm danh | QR / Khuôn mặt / GPS / Thủ công |

> 🔒 Các trường đánh dấu "mã hóa" không thể đọc trực tiếp trong database — đây là
> biện pháp bảo vệ dữ liệu nhạy cảm theo yêu cầu bảo mật.

### 1.3 Phương thức điểm danh

Đường dẫn: **`/organization/attendance-methods`**

Bật/tắt từng phương thức. Thành viên chỉ thấy các phương thức được bật.

> 💡 Khuyến nghị: **QR** là phương thức phổ biến nhất (đơn giản, nhanh, không cần
> thiết bị đặc biệt). **GPS** nên dùng kèm QR để chống giả lập vị trí.

---

## 2. Cơ cấu tổ chức

Đường dẫn: **`/organization/departments`**

### 2.1 Tạo cây đơn vị

Cấu trúc phổ biến:

```
Trường / Công ty
├── Khoa Cơ khí
│   ├── Bộ môn Cơ sở
│   └── Bộ môn Điện tử
├── Khoa Công nghệ thông tin
└── Phòng Hành chính
```

1. Bấm **"+ Thêm đơn vị"**.
2. Nhập mã (duy nhất trong tổ chức), tên, loại.
3. Chọn đơn vị cha (để tạo cấp con).
4. Lưu.

| Loại đơn vị | Dùng cho |
|---|---|
| `faculty` | Khoa / Viện / Phòng ban / Khối |
| `department` | Bộ môn / Bộ phận |
| `division` | Ban / Chi nhánh / Tổ chuyên môn |
| `team` | Nhóm / Đội / Nhóm lớp |
| `other` | Khác |

Tên gọi & nhãn loại đơn vị đổi theo loại tổ chức:

| Loại tổ chức | Nhãn đơn vị | `faculty` | `department` | `division` | `team` |
|---|---|---|---|---|---|
| Trường Đại học | Khoa / Viện | Khoa / Viện | Bộ môn / Khoa | Ban / Trung tâm | Nhóm nghiên cứu |
| Trường phổ thông | Khối | Khối | Bộ môn | Tổ chuyên môn | Nhóm lớp |
| Tổ chức chung | Phòng ban | Phòng ban / Khối | Bộ phận | Ban / Chi nhánh | Nhóm / Đội |

> ⛔ Hệ thống **chặn tự tham chiếu** — không thể chọn chính đơn vị đang sửa làm đơn vị cha.

### 2.2 Thứ tự hiển thị

Nhập **số thứ tự** để sắp xếp đơn vị (số nhỏ = lên trước).

---

## 3. Tài khoản

Đường dẫn: **`/organization/members`** — menu **Nhân sự → Tài khoản**.

> 🏫 **Mô hình trường học**: menu **Nhân sự** của bạn gồm 3 mục — **Tài khoản** ·
> **Lớp học** · **Môn học**. Trang "Tài khoản" gộp **Giáo viên · Học sinh ·
> **Tài khoản quản trị** vào **4 tab**; giáo viên dùng trang
> **"Sinh viên của tôi"** (chỉ lớp mình phụ trách — xem sổ tay Giảng viên).

### 3.0.1 Bốn tab của trang "Tài khoản"

| Tab | Đường dẫn | Nội dung |
|---|---|---|
| **Tất cả** | `/organization/members?group=all` | Toàn bộ thành viên của tổ chức |
| **Giáo viên** | `/organization/members?group=teachers` | Giáo viên / nhân sự / lãnh đạo — có cột **Lớp phụ trách** |
| **Học sinh** | `/organization/members?group=students` | Học sinh / sinh viên / học viên |
| **Tài khoản quản trị** | `/organization/members?group=accounts` | Tài khoản quản trị (chủ tổ chức, quản trị viên, trưởng đơn vị, giảng viên, nhân sự) — kèm nút **+ Thêm tài khoản quản trị** & 2 modal **Gửi link đặt lại** & **Đặt lại mật khẩu** |

> 💡 Mỗi tab có **nút thêm riêng** mở popup (modal) — xem mục 3.1 & 3.1.1.

> 🔒 Tab **Tài khoản quản trị** chỉ hiện với vai trò có quyền
> `organization.accounts.reset-password` (chủ tổ chức & quản trị viên).

### 3.0 Ba loại tổ chức quyết định giao diện

| Loại tổ chức | Nhãn thành viên | Nhãn giáo viên | Nhãn đơn vị | Nhãn lớp | Module ẩn |
|---|---|---|---|---|---|
| **Tổ chức chung** | Nhân viên | Nhân sự / Quản lý | Phòng ban / Khối | Tổ nhóm | Ẩn Khóa học & Lớp học |
| **Trường Đại học** | Sinh viên / Học viên | Giảng viên | Khoa / Viện | Lớp | — |
| **Trường phổ thông** | Học sinh | Giáo viên | Khối | Lớp | Ẩn "Khóa học" (chỉ "Môn học") |

> 💡 Menu, tiêu đề form và danh sách loại thành viên **tự động đổi theo loại tổ chức**
> của bạn — không cần cấu hình thủ công.

### 3.1 Thêm thủ công (popup theo từng tab)

Nút thêm nằm ngay trên **tab đang mở** và mở **popup (modal)** — không sang trang khác.
Nhãn nút & nội dung form **tự đổi theo tab**:

| Tab | Nút | Loại thành viên | Trường mã |
|---|---|---|---|
| **Tất cả** | **+ Thêm thành viên** | Có dropdown (chọn loại) | **Mã thành viên** |
| **Giáo viên** | **+ Thêm Giảng viên** | Tự nhận diện (`lecturer`) | **Mã Giảng viên** |
| **Học sinh** | **+ Thêm Học sinh** | Tự nhận diện (`student`) | **Mã Học sinh** |
| **Tài khoản quản trị** | **+ Thêm tài khoản quản trị** | Không có hồ sơ thành viên | Không có |

1. Bấm nút **"+ Thêm …"** ở góc trên bên phải → popup mở ra.
2. Nhập: **họ tên** · **email** · **ngày sinh** · mã (nếu muốn tự nhập) · đơn vị · trạng thái.
3. Với giáo viên: chọn **vai trò** và **lớp phụ trách** (có thể chọn nhiều).
4. Bấm **"Thêm"** → hệ thống quay lại đúng tab vừa làm việc.

> 🔑 **Mã tự sinh** — bỏ trống ô mã và hệ thống tự sinh mã duy nhất theo loại:
> `GV-YYMMDD` (giáo viên) · `SV-YYMMDD` (học sinh) · `HV-YYMMDD` (học viên) ·
> `NV-YYMMDD` (nhân viên) · `TV-YYMMDD` (khác). Trùng thì tự thêm hậu tố `-01`, `-02`…
>
> 📧 **Email là bắt buộc** khi tạo mới — đây là tài khoản đăng nhập, phải là duy nhất
> trên toàn hệ thống. (Khi *sửa*, để trống email nghĩa là giữ nguyên email hiện tại.)
>
> 🔑 **Mật khẩu tạm sinh = ngày sinh** ở định dạng `ddmmyyyy`
> (VD: ngày sinh `12/05/2003` → mật khẩu `12052003`). Mật khẩu này hiển thị **một lần**
> ngay sau khi tạo — hãy gửi cho thành viên. Thành viên **bắt buộc đổi mật khẩu**
> ở lần đăng nhập đầu tiên.

> 💡 Loại thành viên quyết định ai được quản lý bạn:
> `lecturer` / `manager` → giáo viên (cần `organization.teachers.manage`);
> `student` / `trainee` → học sinh (cần `organization.students.manage`).

### 3.1.1 Thêm tài khoản quản trị (tab "Tài khoản quản trị")

Ở tab **Tài khoản quản trị**, nút **"+ Thêm tài khoản quản trị"** mở popup tạo
**tài khoản đăng nhập** (không tạo hồ sơ thành viên — không cần mã / ngày sinh):

| Trường | Bắt buộc | Ghi chú |
|---|---|---|
| Họ và tên | ✅ | Tên hiển thị trên đầu trang |
| Email | ✅ | Tài khoản đăng nhập — duy nhất toàn hệ thống |
| Vai trò | ✅ | Chọn trong các vai trò quản trị của tổ chức (mặc định **Quản trị viên**) |
| Mật khẩu | ❌ | Bỏ trống → hệ thống tự sinh, hiển thị **một lần** sau khi tạo |

Tài khoản mới luôn có `must_change_password = true` — người dùng **bắt buộc đổi mật khẩu**
khi đăng nhập lần đầu.

> ⚠️ Không gán được vai trò **sinh viên / học viên** ở đây — nhóm đó thuộc tab **Học sinh**.

### 3.2 Import hàng loạt (CSV / XLSX) — cấp tài khoản tự động

Đường dẫn: **`/organization/members/import`**

Đây là cách nhanh nhất để **cấp tài khoản hàng loạt** cho học sinh / sinh viên /
nhân viên và giáo viên:

1. Bấm **"Tải mẫu"** — file mẫu được sinh **theo loại tổ chức của bạn** (mã thành
   viên & loại thành viên mặc định đúng vertical).
2. Điền dữ liệu vào file, tải lên (**`.csv` hoặc `.xlsx`**).

| Cột | Bắt buộc | Ghi chú |
|---|---|---|
| `full_name` | ✅ | Họ và tên |
| `dob` | ✅ | **Ngày sinh** — dùng làm mật khẩu `ddmmyyyy`. Hỗ trợ `dd/mm/yyyy`, `dd-mm-yyyy`, `yyyy-mm-dd` |
| `member_code` | | Mã thành viên, duy nhất. Bỏ trống → hệ thống tự sinh |
| `email` | | Email đăng nhập. Bỏ trống → hệ thống tự sinh email nội bộ |
| `phone` | | Số điện thoại |
| `member_type` | | `student` / `lecturer` / `manager` / `employee`… Bỏ trống → mặc định theo loại tổ chức |
| `department_code` | | Mã đơn vị (khối / khoa / phòng ban) |
| `role` | | Slug vai trò (`instructor`, `dept-head`, `staff`…). Bỏ trống → gán theo loại thành viên |
| `classes` | | Mã lớp phụ trách, phân cách bằng `\|` — VD: `LOP01\|LOP02`. Chỉ dùng cho **giáo viên** |
| `class_code` | | Mã lớp **của sinh viên** — hệ thống **tự tạo lớp nếu chưa có** rồi gắn sinh viên vào lớp với vai trò `student`. VD: `LOP01` |

**Cột `class_code` — tự sinh lớp & tài khoản sinh viên:**

Đây là cách nhanh nhất để **tạo lớp học kèm sinh viên**: bạn chỉ cần một file CSV
duy nhất.

1. Trong CSV, điền `class_code` cho mỗi sinh viên (VD: `LOP01`).
2. Hệ thống:
   - **tự tạo lớp** với mã đó nếu lớp chưa tồn tại (mượn `department_code` làm đơn vị nếu có);
   - **tự tạo tài khoản** cho sinh viên (mật khẩu = ngày sinh `ddmmyyyy`);
   - **gắn sinh viên vào lớp** với `role = student` → sinh viên xuất hiện ở
     **Lớp học → Thành viên** và trong danh sách sinh viên của lớp.
3. Giáo viên được gán lớp đó sẽ **tự động thấy sinh viên** trong "Sinh viên của tôi".

> 💡 Nhiều sinh viên cùng `class_code` → cùng một lớp. Nhiều lớp khác nhau chỉ cần
> nhiều mã khác nhau.
>
> ⚠️ Cột này chỉ áp dụng cho dòng **sinh viên** (`member_type = student`).
> Với giáo viên, hãy dùng cột `classes` để **phân công phụ trách**.

**Kết quả:**

- Mỗi dòng hợp lệ → tạo 1 tài khoản, mật khẩu = `ddmmyyyy`, `must_change_password = true`.
- Dòng giáo viên có cột `classes` → hệ thống tự tạo **phân công phụ trách lớp**
  (đồng bộ bảng thành viên lớp) → giáo viên thấy lớp ở màn hình *"Lớp của tôi"*.
- Kết quả hiển thị **số thành công / số bỏ qua / số lỗi** kèm lý do cho từng dòng lỗi.
  Các dòng hợp lệ vẫn được import — lỗi ở một dòng không làm hỏng toàn bộ.

> ⚠️ Thiếu `dob` → dòng đó **báo lỗi** và không được tạo. Ngày sinh là bắt buộc vì
> mật khẩu được sinh từ ngày sinh.
>
> ⚠️ Trùng `member_code` → dòng bị **bỏ qua**. Trùng `email` với tài khoản khác →
> dòng báo lỗi.

> 💡 **Mẹo:** Import 5.000 thành viên mất khoảng 30–60 giây. Nếu có giới hạn hạn
> mức thành viên, hãy nâng hạn mức trước khi import.

### 3.3 Gán & thu hồi vai trò

1. Bấm vào thành viên → **"Vai trò"**.
2. Chọn vai trò cần gán → lưu.

Các vai trò hệ thống (được cấp phát **theo loại tổ chức**):

| Vai trò | Slug | Phạm vi |
|---|---|---|
| Chủ tổ chức | `org-owner` | Toàn bộ quyền của tổ chức |
| Quản trị viên | `org-admin` | Quản trị đầy đủ |
| Trưởng đơn vị | `dept-head` | *Trưởng khối* / *Trưởng khoa* / *Quản lý phòng ban* (tùy loại tổ chức) |
| Giáo viên / Giảng viên | `instructor` | Tạo phiên, quản lý học sinh, duyệt điều chỉnh **của lớp mình phụ trách** |
| Nhân sự | `hr-staff` | Nhân sự — import & quản lý hồ sơ, không xem sinh trắc học |
| Nhân viên / Cán bộ | `staff` | Thành viên — cổng cá nhân |
| Học sinh / Sinh viên | `student` | Thành viên — cổng cá nhân (chỉ ở trường học / đại học) |

> 💡 Ở **Tổ chức chung**, các vai trò `student` và `instructor` **không được cấp phát** —
> tổ chức này dùng `staff` / `dept-head` thay thế.

> ⚠️ Quyền thay đổi có hiệu lực **ngay lần truy cập kế tiếp** của người dùng.

### 3.3.1 Quyền quản lý theo mô hình trường học

| Quyền | Ý nghĩa | Ai có |
|---|---|---|
| `organization.teachers.manage` | Thêm / sửa / xoá **giáo viên** | owner, org-admin |
| `organization.students.manage` | Thêm / sửa / xoá / import **học sinh** | owner, org-admin, dept-head, instructor |
| `organization.teachers.assign` | Phân công giáo viên phụ trách lớp | owner, org-admin, dept-head |
| `adjustment.request.view-all` | Duyệt **mọi** yêu cầu điều chỉnh của trường | owner, org-admin |

Giáo viên (`instructor`) **không** có `organization.teachers.manage` → không thể
thêm/sửa/xoá giáo viên khác, và không thể gán vai trò cho thành viên.

### 3.4 Nghỉ việc

Bấm **"Nghỉ việc"** → thành viên chuyển `status = resigned`.

- ❌ Không còn đăng nhập được vào cổng thành viên.
- ✅ **Toàn bộ lịch sử điểm danh được giữ nguyên** (yêu cầu báo cáo lịch sử).

### 3.5 Quản lý giáo viên & phân công lớp phụ trách

Đường dẫn: **`/organization/members?group=teachers`** — menu **Nhân sự → Tài khoản** (tab **Giáo viên**).

Bảng giáo viên có thêm cột **Lớp phụ trách**:

| Thao tác | Cách làm |
|---|---|
| Xem danh sách giáo viên | Bảng: họ tên, mã, email, lớp phụ trách, trạng thái |
| **Thêm giáo viên** | Bấm **"+ Thêm Giảng viên"** (popup) → nhập họ tên, email, ngày sinh, mã (bỏ trống để tự sinh `GV-*`), đơn vị → **chọn lớp phụ trách** (chọn nhiều) → lưu |
| **Gán / bỏ lớp phụ trách** | Bấm nút **Phân công lớp** ở từng dòng → tick các lớp → lưu |
| Sửa / xoá giáo viên | Từ trang danh sách giáo viên (cần `organization.teachers.manage`) |

> 🔑 Tài khoản giáo viên mới tạo có mật khẩu tạm = **ngày sinh** (`ddmmyyyy`) và
> `must_change_password = true` — giáo viên bắt buộc đổi mật khẩu ở lần đăng nhập đầu tiên.
>
> 🔒 Giáo viên không tự mở được tab **Giáo viên** (họ dùng trang "Sinh viên của tôi" của mình).

> 💡 Gán lớp phụ trách ở đây tạo bản ghi `teaching_assignments` — nguồn sự thật quyết định
> giáo viên thấy lớp nào, duyệt yêu cầu điều chỉnh của lớp nào, và **sinh viên nào**
> xuất hiện trong "Sinh viên của tôi" của giáo viên đó.

---

## 4. Vai trò & quyền

Đường dẫn: **`/organization/roles`**

### 4.1 Tạo vai trò riêng

1. Bấm **"+ Tạo vai trò"**.
2. Đặt tên & mô tả.
3. Chọn các quyền cần dùng.
4. Lưu → gán vai trò cho thành viên.

### 4.2 Nhóm quyền thường dùng

| Nhu cầu | Quyền tối thiểu |
|---|---|
| Xem báo cáo toàn tổ chức | `reports.view.all` |
| Xem báo cáo đơn vị | `reports.view.department` |
| Xuất Excel | `reports.export` |
| Chụp ảnh số liệu | `reports.snapshot.manage` |
| Quản lý phiên | `attendance.sessions.create/update/close` |
| Phát hành QR | `attendance.qr.issue` |
| Điểm danh thủ công | `attendance.manual.mark` |
| Sửa kết quả | `attendance.records.override` |
| Duyệt điều chỉnh | `adjustment.request.review` |
| Quản lý geo fence | `attendance.gps.manage` |

> ⛔ Vai trò hệ thống **không xóa được**. Không thể gán quyền `platform.*` cho vai
> trò của tổ chức.

---

## 5. Khóa học & lớp học

> 💡 Module này **tự động ẩn/hiện** theo loại tổ chức:
> - **Tổ chức chung** → ẩn hoàn toàn *Khóa học* và *Lớp học* (điểm danh theo phòng ban + ca).
> - **Trường phổ thông** → chỉ có *Môn học* (ẩn "Chương trình đào tạo").
> - **Trường Đại học** → đầy đủ *Học phần* / *Chương trình đào tạo*.

### 5.1 Khóa học / môn học

Đường dẫn: **`/organization/courses`**

Dùng để phân loại lớp theo chương trình đào tạo — hữu ích khi báo cáo theo khóa học.

Tên gọi & các loại khóa học đổi theo loại tổ chức:

| Loại tổ chức | Nhãn module | Các loại |
|---|---|---|
| Trường Đại học | **Học phần** | Học phần / Chương trình đào tạo / Ngành - Chuyên ngành |
| Trường phổ thông | **Môn học** | Môn học |
| Tổ chức chung | *(ẩn)* | — |

### 5.2 Lớp học

Đường dẫn: **`/organization/classes`**

1. Bấm **"+ Thêm lớp"**.
2. Điền **Tên lớp** (bắt buộc), **Đơn vị** (khối / khoa / phòng ban) và
   **Giáo viên chủ nhiệm** (tuỳ chọn).
3. **Mã lớp** là *tuỳ chọn* — nếu để trống, hệ thống tự sinh mã duy nhất
   (dạng `LOP-<ngày>` cho lớp, `KH-<ngày>` cho khóa học).
4. **Thêm thành viên vào lớp** (nút "Thành viên" trên danh sách lớp).

> 💡 Thành viên có thể thuộc nhiều lớp (ví dụ học 2 môn song song).

> 💡 Chọn **giáo viên chủ nhiệm** khi tạo/sửa lớp sẽ tự động gán giáo viên đó làm
> **giáo viên phụ trách lớp** (bản ghi `teaching_assignments`) → giáo viên thấy lớp
> trong *"Lớp của tôi"* và được phép duyệt yêu cầu điều chỉnh.

> ℹ️ Form lớp **không còn** các trường *học phần*, *năm học*, *kỳ học*, *sức chứa*.
> Lớp là đơn vị hành chính của tổ chức; **khóa học** (gom sinh viên từ nhiều lớp)
> là khái niệm riêng do **giảng viên** quản lý.

### 5.3 Phân công giáo viên phụ trách lớp (mô hình trường học)

Đường dẫn: **`/organization/classes/{id}/members`**

Khi thêm thành viên vào lớp với vai trò **"Giáo viên"**, hệ thống tự động tạo bản ghi
**phân công phụ trách lớp** (`teaching_assignments`). Đây là nguồn sự thật quyết định:

- giáo viên nào thấy lớp nào trong màn hình **"Lớp của tôi"**;
- giáo viên nào được quyền **duyệt yêu cầu điều chỉnh** của lớp đó;
- ai nhận được **thông báo** khi học sinh gửi yêu cầu.

Trang danh sách thành viên lớp hiển thị khối **"Giáo viên phụ trách"** ở đầu trang.

> ⚠️ Gỡ giáo viên khỏi lớp sẽ **xoá luôn** bản ghi phân công → giáo viên mất quyền
> duyệt yêu cầu của lớp đó.

> 💡 Gán lớp cho giáo viên cũng có thể làm **ngay lúc import** bằng cột `classes`
> (mục 3.2) hoặc tại trang **Tài khoản → tab Giáo viên** (mục 3.5).

### 5.4 Môn học / Học phần (danh mục của tổ chức)

Đường dẫn: **`/organization/courses`** — menu **Nhân sự → Môn học**.

Đây là **danh mục môn học** do tổ chức quản lý (khác với **khóa học** do giảng viên
quản lý ở `/organization/teaching-courses`).

| Khái niệm | Ai quản lý | Đường dẫn |
|---|---|---|
| **Môn học / Học phần** (danh mục) | Tổ chức | `/organization/courses` |
| **Lớp học** (vật lý, chứa sinh viên) | Tổ chức | `/organization/classes` |
| **Khóa học** (gom SV từ nhiều lớp) | **Giáo viên** | `/organization/teaching-courses` |

---

## 6. Báo cáo

Đường dẫn: **`/reports`**

Trang báo cáo là **1 hub với 3 tab**:

| Tab | Đường dẫn | Nội dung |
|---|---|---|
| **Tổng quan** | `/reports?tab=overview` (mặc định) | Toàn bộ số liệu tổng hợp |
| **Xuất Excel** | `/reports?tab=exports` | Danh sách lần xuất & nút xuất file |
| **Ảnh chụp** | `/reports?tab=snapshots` | Ảnh chụp số liệu báo cáo |

> 💡 Link cũ `/reports/exports` & `/reports/snapshots` vẫn chạy — hệ thống tự
> chuyển hướng sang tab tương ứng.

### 6.1 Bộ lọc

| Bộ lọc | Ý nghĩa |
|---|---|
| Từ ngày / Đến ngày | Khoảng thời gian (mặc định 30 ngày) |
| Đơn vị | Lọc theo khoa/phòng ban |
| Lớp | Lọc theo lớp học |
| Khóa học | Lọc theo khóa học |
| Thành viên | Lọc theo cá nhân |
| Trạng thái | Có mặt / Đi muộn / Vắng / Có phép / Chờ |
| Phương thức | QR / Khuôn mặt / GPS / Thủ công |

### 6.2 Các chế độ xem

| Chế độ | Nội dung |
|---|---|
| **Tổng quan** | Số phiên, bản ghi, tỷ lệ chuyên cần |
| **Theo ngày** | Biểu đồ cột/đường theo chuỗi ngày |
| **Theo đơn vị** | Tỷ lệ chuyên cần từng khoa |
| **Theo lớp** | Tỷ lệ chuyên cần từng lớp |
| **Theo khóa học** | Tỷ lệ theo chương trình |
| **Theo thành viên** | Xếp hạng thành viên điểm danh thấp nhất |
| **Phương thức** | Tỷ lệ QR / khuôn mặt / GPS / thủ công |
| **Chỉ số AI** | Tỷ lệ khớp, điểm tương đồng trung bình, tỷ lệ liveness thất bại |

### 6.3 Xuất Excel (tab "Xuất Excel")

1. Áp dụng bộ lọc mong muốn.
2. Chuyển sang tab **Xuất Excel** → bấm **"Xuất Excel"**.
3. Hệ thống tạo file nền — bạn nhận thông báo khi xong (vài giây đến vài phút).
4. Tải file từ danh sách xuất.

File Excel gồm 3 sheet: **Tổng quan**, **Chi tiết**, **Tổng hợp**.

### 6.4 Ảnh chụp số liệu (tab "Ảnh chụp")

Đường dẫn: **`/reports?tab=snapshots`**

Lưu lại kết quả báo cáo tại một thời điểm để so sánh giữa các kỳ. Hữu ích khi
đánh giá tác động của một chính sách (VD: chuyển sang điểm danh QR).

---

## 7. Yêu cầu điều chỉnh

Đường dẫn: **`/organization/adjustments`**

Duyệt / từ chối yêu cầu sửa kết quả điểm danh do thành viên gửi.

| Quyết định | Tác động |
|---|---|
| **Duyệt** | Kết quả điểm danh được cập nhật, ghi log, thông báo thành viên |
| **Duyệt nhưng điều chỉnh** | Áp dụng trạng thái **khác** với đề xuất của học sinh; trạng thái cuối lưu ở `final_status`, học sinh nhận thông báo nêu rõ |
| **Từ chối** | Không đổi dữ liệu, thành viên nhận thông báo kèm lý do |

Danh sách có cột **Lớp** để biết yêu cầu thuộc lớp nào.

> 🔒 **Phạm vi duyệt**: quản trị tổ chức có `adjustment.request.view-all` nên xem & duyệt
> được **mọi** yêu cầu của trường. Giáo viên chỉ duyệt được yêu cầu của lớp mình
> phụ trách — các yêu cầu ngoài phạm vi sẽ trả về 404.

> 💡 Nên ghi rõ lý do khi từ chối — thành viên sẽ thấy lý do này.

---

## 8. Cấu hình bảo mật

Đường dẫn: **`/organization/security`**

| Cấu hình | Mô tả | Khuyến nghị |
|---|---|---|
| **Bắt buộc 2FA** | Mọi tài khoản phải xác thực 2 lớp | Bật cho tổ chức > 50 người |
| **Danh sách IP cho phép** | Chỉ cho phép truy cập từ IP cụ thể | Bật nếu có mạng nội bộ cố định |
| **Số phiên đồng thời tối đa** | Giới hạn số thiết bị đăng nhập | 3–5 |
| **Số lần đăng nhập sai tối đa** | Khóa tài khoản sau N lần sai | 5 |
| **Số phút khóa** | Thời gian khóa | 15 |

### 8.1 Danh sách IP (hỗ trợ CIDR)

```
203.0.113.10
203.0.113.0/24
2001:db8::/32
```

> ⚠️ **Cẩn thận**: nếu chỉ thêm IP của máy hiện tại mà không thêm IP dự phòng, bạn sẽ
> khóa chính mình ra khỏi hệ thống.

---

## 9. Thương hiệu

Đường dẫn: **`/organization/branding`**

| Mục | Ý nghĩa |
|---|---|
| Logo | Tải lên (PNG/JPG/SVG, tối đa 2MB) — hiển thị trên header & thông báo |
| Màu chính | Màu nhấn (nút, liên kết) |
| Màu phụ | Màu bổ trợ |
| Mẫu thông báo | Tiêu đề tiền/hậu tố — ví dụ `[{organization}] Thông báo` |

---

## 10. Gói dịch vụ & hạn mức

Đường dẫn: **`/organization/subscription`**

Xem gói hiện tại, ngày hết hạn, mức sử dụng so với hạn mức:

| Hạn mức | Ý nghĩa |
|---|---|
| Thành viên | Số thành viên tối đa |
| Phiên/tháng | Số phiên điểm danh tạo được trong tháng |
| Lượt điểm danh/tháng | Tổng số lượt check-in |
| Lượt AI/tháng | Số lượt nhận diện khuôn mặt |

Khi đạt ≥ 80%, hệ thống hiển thị cảnh báo.

### 10.1 Gửi yêu cầu thuê bao / gia hạn

Tổ chức **không tự gia hạn được** — cần gửi yêu cầu để Super Admin duyệt:

1. Ở trang `/organization/subscription`, chọn **gói** muốn dùng.
2. Ghi chú thêm nếu cần (VD: "gia hạn năm học 2026-2027").
3. Bấm **"Gửi yêu cầu"**.

| Trạng thái | Ý nghĩa |
|---|---|
| **Chờ duyệt** | Yêu cầu đã gửi, Super Admin đang xử lý |
| **Đang hoạt động** | Gói đã được duyệt & kích hoạt |
| **Từ chối** | Bị từ chối — xem ghi chú của Super Admin, sửa rồi gửi lại |

> 💡 Chỉ có **1 yêu cầu đang chờ** tại một thời điểm. Bạn nhận được thông báo
> (in-app + email) ngay khi yêu cầu được duyệt hoặc bị từ chối.
>
> 🔒 Trạng thái tổ chức là **"Chờ duyệt"** cho tới khi Super Admin duyệt — bạn sẽ
> không đăng nhập được cho tới lúc đó.

---

## 10.1 Hồ sơ của tôi (của bạn)

Đường dẫn: **`/account/settings`** — menu tài khoản góc trên phải → **Hồ sơ của tôi**
(avatar → menu thả xuống).

Trang này dành cho **mọi vai trò** (quản trị, giáo viên, học sinh, Super Admin) và
gồm 3 khu vực:

| Khu vực | Nội dung |
|---|---|
| **Ảnh đại diện** | Chọn ảnh (tự crop vuông 256×256 ngay trên trình duyệt) · xoá ảnh |
| **Thông tin cá nhân** | Họ tên, số điện thoại (email không đổi được) |
| **Bảo mật** | Đổi mật khẩu **tự do** (xác nhận mật khẩu hiện tại) · trạng thái 2FA |

> 💡 Ảnh đại diện hiển thị ở **header** và trong các danh sách (thành viên, học sinh,
> giáo viên, thành viên lớp). Nếu chưa có ảnh → hiển thị chữ cái đầu của tên.
>
> 🔑 Luồng **bắt buộc** đổi mật khẩu (khi quản trị đặt lại mật khẩu) và luồng **tự do**
> ở đây là **hai luồng riêng biệt**. Sau khi đổi xong luồng bắt buộc, người dùng được
> chuyển tới Hồ sơ của tôi.

---

## 11. Xử lý tình huống thường gặp

| Tình huống | Cách xử lý |
|---|---|
| Không đăng nhập được sau khi đăng ký | Tổ chức đang ở trạng thái **"Chờ duyệt"** — chờ Super Admin duyệt tại `/platform/organizations` |
| Thành viên không đăng nhập được | Kiểm tra tài khoản còn `active`; xem lịch sử đăng nhập; kiểm tra đã bị khóa do sai mật khẩu chưa |
| Thành viên quên mật khẩu lần đầu | Mật khẩu tạm = **ngày sinh** `ddmmyyyy` (VD `12/05/2003` → `12052003`); có thể đặt lại trong form thành viên |
| Import báo "thiếu ngày sinh" | Thêm cột `dob` — cột này **bắt buộc** vì mật khẩu được sinh từ ngày sinh |
| Import CSV báo lỗi hàng loạt | Kiểm tra mã thành viên trùng; mã đơn vị/mã lớp có tồn tại không; ngày sinh đúng định dạng `dd/mm/yyyy` |
| Không thấy mục "Khóa học" / "Lớp học" | Tổ chức của bạn là **Tổ chức chung** — 2 module này bị ẩn theo thiết kế |
| Muốn tạo lớp kèm sinh viên | Import CSV với cột `class_code` (mục 3.2) — lớp & tài khoản SV được tự sinh |
| Giáo viên không thấy sinh viên | Chưa gán lớp phụ trách cho giáo viên → dùng trang **Tài khoản → tab Giáo viên** (mục 3.5) |
| Yêu cầu thuê bao báo "đã có yêu cầu đang chờ" | Chỉ 1 yêu cầu pending tại một thời điểm — chờ Super Admin xử lý hoặc huỷ yêu cầu cũ |
| Báo cáo trống | Kiểm tra khoảng ngày có phủ dữ liệu không; đúng bộ lọc đơn vị/lớp chưa |
| Quét QR báo "Mã đã được sử dụng" | Thành viên đã quét mã này — yêu cầu quét mã mới (QR làm mới mỗi 30s) |
| QR hết hạn liên tục | Kiểm tra đồng hồ máy chủ có đúng múi giờ VN (lệch vài phút là token hết hạn) |
| Bị chặn khi thêm thành viên | Đã đạt hạn mức thành viên — liên hệ Super Admin |
| Từ chối đăng nhập từ IP lạ | Kiểm tra danh sách IP cho phép |
| Muốn thành viên **không** dùng ảnh mặt làm avatar | **Cài đặt tổ chức → Bảo mật** → tắt "Dùng ảnh khuôn mặt làm ảnh đại diện" (mục 1.1) |
| Không tìm thấy mục cấu hình cũ | Tất cả nằm trong **Cấu hình → Cài đặt tổ chức** (mục 1) |
| Bấm "Lưu" xong bị nhảy sang trang khác | Đã được sửa — giờ quay lại đúng tab. Nếu vẫn lỗi, báo lại để kiểm tra |
| Không thêm được đơn vị | Mã đơn vị phải **duy nhất** trong tổ chức; đơn vị cha không được là chính nó hoặc hậu duệ của nó |
| Đổi mật khẩu mà bị bắt buộc đổi lại | Luồng tự do nằm ở **Hồ sơ của tôi → Bảo mật** (mục 10.1) |
| Ảnh đại diện hiển thị lỗi/không cập nhật | Ảnh được crop & nén **ngay trên trình duyệt** → không cần GD/Imagick trên server; thử lại với JPG/PNG |

Xem thêm [`lecturer.md`](lecturer.md) cho vai trò giảng viên.
