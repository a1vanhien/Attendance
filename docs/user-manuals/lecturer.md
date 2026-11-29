# Sổ tay Giảng viên / Giáo viên — Smart Attendance

> Vai trò quản lý **khóa học** (gom sinh viên từ nhiều lớp), tổ chức phiên điểm danh,
> theo dõi kết quả và duyệt yêu cầu điều chỉnh.

Trong mô hình **trường học**, giáo viên là người quản lý **khóa học** của mình —
mỗi khóa học gom sinh viên từ **nhiều lớp khác nhau** — và là người duyệt yêu cầu
điều chỉnh cho **các lớp mình phụ trách**.

Đường dẫn quản lý giảng viên: **`/organization/attendance`**
Màn hình lớp của tôi: **`/organization/teaching`**
Khóa học của tôi: **`/organization/teaching-courses`**
Sinh viên của tôi: **`/organization/members?group=students`** (trang "Tài khoản", tab Học sinh)

> 📱 **Trên điện thoại**: bấm nút mở nhóm (ví dụ "Giảng dạy") để xem các mục bên
> trong — menu **không** tự thu lại khi bạn mở nhóm. Chỉ khi bấm vào một mục điều
> hướng thì menu mới đóng lại.

---

## 0. Bạn là giáo viên ở loại tổ chức nào?

| Loại tổ chức | Bạn được gọi là | Lớp học của bạn | Học kỳ / Năm học |
|---|---|---|---|
| **Trường phổ thông** | Giáo viên | Lớp (theo Khối) | Học kỳ / Năm học |
| **Trường Đại học** | Giảng viên | Lớp (theo Khoa / Viện) | Học kỳ / Năm học |
| **Tổ chức chung** | Nhân sự / Quản lý | *(Tổ nhóm)* | Kỳ làm việc / Năm làm việc |

> 💡 Nhãn hiển thị trên menu & biểu mẫu **tự động đổi theo loại tổ chức** —
> bạn không cần làm gì thêm.

---

## 0.1. Ba khái niệm cần phân biệt

| Khái niệm | Ai quản lý | Ý nghĩa |
|---|---|---|
| **Môn học** | Tổ chức | Danh mục môn học của trường |
| **Lớp học** | Tổ chức | Lớp vật lý, chứa danh sách sinh viên |
| **Khóa học** | **Bạn (giảng viên)** | Lớp học do bạn tạo, gom sinh viên từ **nhiều lớp** — phiên điểm danh mở từ đây |

## 1. Tổng quan

Dashboard giảng viên hiển thị:

| Thẻ | Ý nghĩa |
|---|---|
| **Phiên đang mở** | Số phiên đang chạy — cần theo dõi để đóng đúng giờ |
| **Tỷ lệ chuyên cần** | Tỷ lệ có mặt của lớp bạn phụ trách |
| **Bản ghi hôm nay** | Số lượt điểm danh trong ngày |
| **Yêu cầu chờ xử lý** | Số yêu cầu điều chỉnh cần duyệt |

### 1.2. Menu của bạn (4 nhóm)

| Nhóm | Mục |
|---|---|
| **Giảng dạy** | Khóa học của tôi · Lớp của tôi · Sinh viên của tôi |
| **Điểm danh** | Phiên điểm danh · Yêu cầu điều chỉnh |
| **Báo cáo** | Báo cáo |
| **Cá nhân** | Cổng thành viên |

> 🔒 Bạn **không** thấy menu quản trị tổ chức (Khoa/Phòng ban, Vai trò & Quyền,
> Giáo viên, Thành viên toàn trường) — đó là phần của quản trị tổ chức.

> 💡 **Hồ sơ của tôi** (`/account/settings`) — đổi ảnh đại diện, sửa họ tên &
> điện thoại, đổi mật khẩu, bật/tắt 2FA. Mở được từ menu tài khoản góc trên
> phải → **Hồ sơ của tôi** (không lặp lại trong menu bên trái).
>
> 💡 **Hộp thư** (`/notifications`) — mở từ menu tài khoản góc trên phải, hoặc
> bấm **chuông thông báo** trên thanh đầu.

---

## 1.3. Lớp của tôi (màn hình giáo viên)

Đường dẫn: **`/organization/teaching`** — mục **Giảng dạy → Lớp của tôi** trên menu.

Màn hình này gom những gì bạn cần hằng ngày:

| Khối | Nội dung |
|---|---|
| **Phiên đang mở / sắp diễn ra** | Danh sách phiên điểm danh của các lớp bạn phụ trách, kèm nút **Vào điểm danh** |
| **Thẻ lớp** | Mỗi lớp một thẻ: số học sinh, số lượt điểm danh, thanh tỉ lệ chuyên cần / đi muộn / vắng mặt, nút **Danh sách lớp** & **Kết quả** |
| **Badge chờ duyệt** | Trên thẻ lớp, hiển thị số yêu cầu điều chỉnh đang chờ của lớp đó (màu vàng) |

> 💡 Chỉ các lớp bạn được **phân công phụ trách** mới xuất hiện. Nếu trống, hãy liên hệ
> quản trị tổ chức để gán bạn vào lớp (xem *Lớp / Khóa học → Thành viên lớp*).

---

## 2. Tạo phiên điểm danh

Đường dẫn: **`/organization/attendance/sessions/create`**

### 2.1 Các trường

| Trường | Bắt buộc | Ghi chú |
|---|---|---|
| Lớp | ✅ | Chọn từ các lớp bạn phụ trách |
| Tiêu đề | ✅ | VD: "Buổi 1 — Chương 3" |
| Ngày | ✅ | Ngày diễn ra buổi học |
| Giờ bắt đầu | ✅ | Dùng để tính trạng thái "Đi muộn" |
| Giờ kết thúc | ✅ | |
| Phương thức | ✅ | QR / Khuôn mặt / GPS / Thủ công (theo cấu hình tổ chức) |
| Ngưỡng đi muộn | | Số phút sau giờ bắt đầu (mặc định 10) |
| Geo fence | | Bắt buộc nếu dùng GPS |
| Bán kính GPS | | Mặc định 150m |

### 2.2 Mã phiên

Khi lưu, hệ thống sinh **mã phiên 6 ký tự** (ví dụ `A7K9M2`) — duy nhất trong tổ chức.
Thành viên có thể nhập mã này thay vì quét QR (dự phòng khi camera lỗi).

### 2.3 Vòng đời phiên

```
Tạo ──▶ Mở ──▶ Đóng ──▶ (Kết quả chốt vắng mặt)
  │        │
  │        └──▶ Hủy (giữ nguyên dữ liệu đã có)
  │
  └──▶ Xóa (chỉ khi chưa mở)
```

| Hành động | Điều gì xảy ra |
|---|---|
| **Mở** | Thành viên bắt đầu điểm danh được |
| **Đóng** | Thành viên chưa điểm danh bị đánh dấu **Vắng mặt** |
| **Hủy** | Buổi học bị hủy — **không** đánh dấu vắng mặt, giữ nguyên dữ liệu đã có |
| **Xóa** | Chỉ khi phiên chưa mở |

> 💡 **Luôn đóng phiên** sau buổi học — nếu không, thành viên vắng mặt sẽ không
> được đánh dấu và báo cáo sẽ thiếu.

---

## 3. Màn hình QR động

Đường dẫn: **`/organization/attendance/live/{phiên}`**

### 3.1 Cách hoạt động

1. Bấm **"Mở phiên"** (nếu chưa mở).
2. Màn hình hiển thị mã QR **tự làm mới mỗi 30 giây**.
3. Thành viên quét bằng camera → ghi nhận điểm danh tức thì.

### 3.2 Tại sao QR phải làm mới?

Mỗi mã QR có:
- **Chữ ký HMAC-SHA256** — chống chế tác.
- **Nonce 16 byte dùng 1 lần** — chống phát lại (chụp màn hình rồi quét lại).
- **Hạn 30 giây** — mã cũ không dùng được.

> ⚠️ Nếu thành viên báo "Mã QR đã được sử dụng", hãy yêu cầu họ **quét lại mã mới**
> (mã trên màn hình đã tự làm mới).

### 3.3 Theo dõi trực tiếp

Bảng kết quả cập nhật **tự động** (realtime qua WebSocket). Nếu realtime bị lỗi,
hệ thống tự chuyển sang polling mỗi 5 giây — bạn không cần tải lại trang.

### 3.4 Các cột trong bảng kết quả

| Cột | Ý nghĩa |
|---|---|
| Thành viên | Họ tên & mã |
| Trạng thái | Chờ / Có mặt / Đi muộn / Vắng mặt |
| Thời gian | Thời điểm điểm danh |
| Phương thức | QR / Khuôn mặt / GPS / Thủ công |
| Độ trễ | Số phút trễ so với giờ bắt đầu |

---

## 4. Điểm danh thủ công

Dùng khi: thành viên quét lỗi, quên mật khẩu điểm danh, hoặc cần hỗ trợ tại chỗ.

Đường dẫn: **`/organization/attendance/sessions/{phiên}`** — mở trang **Chi tiết phiên**.

### 4.1 Ghi điểm cho thành viên

Trang chi tiết phiên có panel **"Ghi điểm danh thủ công"** ngay trên đầu trang:

1. Chọn **thành viên** trong danh sách.
2. Chọn **trạng thái** (Chuyên cần · Đi muộn · Vắng mặt · Được miễn).
3. **Bắt buộc nhập lý do**.
4. Bấm **Ghi điểm danh**.

### 4.2 Sửa trạng thái đã ghi

Bảng **Kết quả điểm danh** ở cuối trang chi tiết phiên: bấm nút sửa → chọn
trạng thái → **bắt buộc nhập lý do** → lưu.

Mọi thao tác thủ công đều được **ghi vào nhật ký** (`attendance_record_logs`) với
người thực hiện — không thể xóa dấu vết.

> ⚠️ Không lạm dụng điểm danh thủ công. Đây là dữ liệu chấm điểm — mọi sai sót đều
> bị đối chiếu.

### 4.3 Điểm danh bằng mã phiên

Nút **"Điểm danh bằng mã"** ở trang phiên: thành viên đọc mã 6 ký tự, bạn nhập
mã thay họ. Vẫn yêu cầu lý do.

---

## 5. Điểm danh GPS

### 5.1 Thiết lập

1. Tạo **geo fence** (quản trị tổ chức làm): khu vực + bán kính.
2. Khi tạo phiên, chọn geo fence & bán kính.

### 5.2 Khi thành viên điểm danh GPS

| Tình huống | Kết quả |
|---|---|
| Trong fence, GPS thật | ✅ Thành công |
| Ngoài fence | ❌ Từ chối, hiển thị khoảng cách |
| GPS bị giả lập (mock/emulator) | ❌ Từ chối — hệ thống kiểm tra lại phía server |
| Toạ độ mô phỏng (Null Island, Googleplex…) | ❌ Từ chối |
| Độ chính xác ≤ 3m (quá tốt) | ❌ Từ chối — nghi vấn giả lập |
| Dữ liệu cũ > 60s | ❌ Từ chối |

> 💡 Phát hiện giả lập GPS được thực hiện **hoàn toàn phía server** — người dùng
> không thể bỏ qua bằng cách sửa mã nguồn client.

### 5.3 Nếu thành viên không điểm danh được do GPS

Hướng dẫn họ:
1. Bật định vị (GPS) trên thiết bị.
2. Tắt chế độ tiết kiệm năng lượng (ảnh hưởng tần suất cập nhật vị trí).
3. Ra ngoài vùng kín để GPS bắt được tín hiệu.
4. Nếu vẫn lỗi → cho điểm danh thủ công.

---

## 6. Điểm danh khuôn mặt

### 6.1 Điều kiện

- Thành viên đã **đăng ký khuôn mặt** (3–5 mẫu).
- Thiết bị có camera trước.
- Ánh sáng đủ.

### 6.2 Khi thành viên điểm danh

| Bước | Mô tả |
|---|---|
| 1 | Mở trang điểm danh khuôn mặt |
| 2 | Cho phép truy cập camera |
| 3 | Chụp ảnh (có kiểm tra chớm mắt & chuyển động nhẹ) |
| 4 | Hệ thống so khớp với mẫu đã đăng ký |
| 5 | Ghi nhận điểm danh nếu khớp |

### 6.3 Ngưỡng chấp nhận

| Chỉ số | Điều kiện |
|---|---|
| Độ tương đồng | ≥ 0.75 |
| Liveness | Phải vượt qua kiểm tra chớm mắt + micro-motion |

> 💡 **Chống phát lại**: hệ thống dùng perceptual-hash để phát hiện ảnh chụp màn
> hình hoặc video đã ghi sẵn. Học viên cần quét mặt trực tiếp.

---

## 7. Xem kết quả & báo cáo

### 7.1 Thống kê nhanh trong phiên

Đường dẫn: **`/organization/attendance/sessions/{phiên}`**

Biểu đồ tròn: Có mặt / Đi muộn / Vắng mặt / Có phép.

### 7.2 Báo cáo chi tiết

Đường dẫn: **`/reports`**

Giảng viên có quyền:
- `reports.view.department` — xem báo cáo đơn vị của mình.
- `reports.view.own` — chỉ dữ liệu của chính mình.

> ⛔ Giảng viên **không** xem được dữ liệu của đơn vị khác — đây là ranh giới
> bảo mật được hệ thống kiểm tra tự động.

### 7.3 Điểm danh bằng GPS & khuôn mặt — chỉ số AI

Tab **"Chỉ số AI"** trong báo cáo cho biết:

| Chỉ số | Ý nghĩa |
|---|---|
| Số lượt thử | Tổng số lần thử nhận diện |
| Tỷ lệ khớp | % nhận diện thành công |
| Điểm tương đồng TB | Điểm trung bình (cao = tốt) |
| Tỷ lệ liveness thất bại | % bị từ chối do không sống (chất lượng ảnh kém) |

Tỷ lệ liveness thất bại cao → thành viên chưa quen chụp ảnh hoặc thiếu sáng.
Có thể tổ chức buổi hướng dẫn đăng ký khuôn mặt.

---

## 8. Duyệt yêu cầu điều chỉnh

Đường dẫn: **`/organization/adjustments`**

> 🔒 **Phạm vi duyệt**: bạn chỉ thấy và duyệt được yêu cầu của **các lớp mình phụ trách**.
> Yêu cầu thuộc lớp khác sẽ trả về **404** (không hiển thị trong danh sách).
> Quản trị tổ chức (`adjustment.request.view-all`) xem được toàn bộ trường.

| Bước | Thao tác |
|---|---|
| 1 | Mở danh sách yêu cầu đang chờ (lọc theo trạng thái) |
| 2 | Xem chi tiết: lớp, bản ghi gốc, trạng thái đề xuất, lý do, bằng chứng |
| 3 | Chọn **Duyệt đúng đề xuất** hoặc **Điều chỉnh sang trạng thái khác** |
| 4 | Bấm **Duyệt & cập nhật kết quả** (hoặc **Từ chối** kèm lý do) |

### 8.1 Duyệt đúng đề xuất hay điều chỉnh?

| Chế độ | Khi nào dùng | Kết quả |
|---|---|---|
| **Duyệt đúng đề xuất** | Học sinh đề xuất đúng trạng thái thực tế | Kết quả điểm danh = trạng thái học sinh đề xuất |
| **Điều chỉnh sang trạng thái khác** | Học sinh đề xuất sai (VD: đề xuất "Chuyên cần" nhưng thực tế là "Đi muộn") | Kết quả điểm danh = trạng thái bạn chọn, lưu ở `final_status` |

Khi bạn điều chỉnh, hệ thống:

- ghi log thay đổi kèm lý do `[Điều chỉnh]` (đề xuất → trạng thái chốt);
- hiển thị badge **"Đã điều chỉnh"** trên danh sách và trang chi tiết;
- gửi thông báo cho học sinh nêu rõ **trạng thái cuối cùng** và việc giáo viên đã điều chỉnh.

### 8.2 Khi nào nên duyệt

| Tình huống | Quyết định |
|---|---|
| Thành viên quét nhầm mã phiên khác | ✅ Duyệt — có bằng chứng |
| Thiết bị lỗi, không đăng nhập được | ✅ Duyệt — có bằng chứng |
| Vắng mặt nhưng có lý do hợp lý (y tế, tang) | ✅ Duyệt — trạng thái "Có phép" |
| Không có bằng chứng, lý do chung chung | ❌ Từ chối — nêu rõ lý do |
| Yêu cầu quá nhiều lần cho cùng một bản ghi | ❌ Từ chối — hệ thống cũng chặn yêu cầu chồng |

> 💡 Khi duyệt, kết quả điểm danh được cập nhật và **ghi log nguồn `adjustment`** —
> ai duyệt, khi nào, lý do gì đều truy vết được.

---

## 9. Quản lý sinh viên của mình

Đường dẫn: **`/organization/members?group=students`** — mục **Giảng dạy → Sinh viên của tôi**
(trang "Tài khoản", tab **Học sinh**).

> 🔒 **Phạm vi xem**: bạn chỉ thấy **sinh viên thuộc các lớp mình được phân công
> phụ trách**. Bạn không thấy giáo viên khác, không thấy nhân viên và không thấy
> sinh viên của lớp khác.

| Thao tác | Quyền cần có |
|---|---|
| Xem danh sách sinh viên lớp mình | `organization.students.manage` |
| Sửa thông tin sinh viên trong lớp mình | `organization.students.manage` |
| Đặt lại mật khẩu sinh viên theo ngày sinh | `organization.students.manage` |
| **Thêm / sửa / xoá GIÁO VIÊN** | ❌ Không có quyền — chỉ quản trị tổ chức |
| **Xem sinh viên lớp khác** | ❌ Không có quyền — bị giới hạn theo lớp phụ trách |
| **Gán vai trò (role) cho thành viên** | ❌ Không có quyền — chỉ quản trị tổ chức |
| **Gửi yêu cầu thuê bao** | ❌ Không có quyền — chỉ quản trị tổ chức |

> 🔑 Khi tạo sinh viên, mật khẩu tạm sinh = **ngày sinh** (`ddmmyyyy`) và sinh viên
> bắt buộc đổi mật khẩu ở lần đăng nhập đầu tiên.

---

## 10. Quản lý KHÓA HỌC của tôi

Đường dẫn: **`/organization/teaching-courses`** — mục **Giảng dạy → Khóa học của tôi**.

Khóa học là lớp học **do bạn tạo** để gom sinh viên từ **nhiều lớp khác nhau**
(ví dụ: lớp 12A + 12B + 11A vào cùng một khóa Toán cao cấp).

### Tạo khóa học

| Bước | Thao tác |
|---|---|
| 1 | Bấm **Tạo khóa học** |
| 2 | Nhập tên khóa học, học kỳ, năm học, trạng thái (mã khóa học để trống thì hệ thống tự sinh) |
| 3 | Chọn **Gom sinh viên từ lớp** — tick nhiều lớp (giữ Ctrl/Cmd) |
| 4 | Lưu — hệ thống báo số sinh viên đã thêm |

### Gán thêm sinh viên

Từ trang chi tiết khóa học, bấm **Gán sinh viên từ lớp** → tick các lớp cần thêm.
Sinh viên đã có trong khóa học **không bị thêm lần nữa** (dedupe theo mã thành viên);
cột **"Lớp gốc"** cho biết sinh viên đến từ lớp nào.

### Mở phiên điểm danh từ khóa học

1. Mở trang chi tiết khóa học.
2. Bấm **Mở phiên điểm danh** (góc trên bên phải).
3. Điền tên phiên, ngày, giờ bắt đầu/kết thúc, ngưỡng đi muộn, phương thức điểm danh.
4. Tick **Mở phiên ngay** nếu muốn sinh viên điểm danh ngay.
5. Hệ thống tạo phiên với `teaching_course_id` — **danh sách tham gia lấy từ sinh viên
   trong khóa học** (không phải từ một lớp đơn lẻ).

> 💡 Muốn bỏ một sinh viên khỏi khóa học → bấm nút **✕** ở cột "Thao tác" của sinh viên đó.

> 🔒 Bạn chỉ thấy **khóa học của chính mình**. Khóa học của giảng viên khác sẽ trả
> về **403** nếu bạn cố mở trực tiếp.

---

## 11. Xử lý tình huống thường gặp

| Tình huống | Cách xử lý |
|---|---|
| Thành viên báo "Mã QR đã được sử dụng" | Yêu cầu quét lại — QR làm mới mỗi 30s |
| Thành viên báo "Mã QR không hợp lệ" | Màn hình QR có thể đã hết hạn do đồng hồ lệch — kiểm tra đồng hồ máy chủ |
| Không có ai điểm danh được | Kiểm tra phiên đã **Mở** chưa; kiểm tra đúng lớp; kiểm tra phương thức đã bật trong cấu hình tổ chức |
| Đóng phiên rồi thành viên đến muộn | Mở phiên mới hoặc điểm danh thủ công kèm lý do |
| Không thấy quyền xuất Excel | Cần quyền `reports.export` — liên hệ quản trị tổ chức |
| Không thấy lớp của mình trong danh sách | Chưa được gán vào lớp — liên hệ quản trị tổ chức |
| Không thấy sinh viên nào ở "Sinh viên của tôi" | Chưa được phân công lớp nào — liên hệ quản trị tổ chức |
| Không mở được khóa học của giảng viên khác | Đúng thiết kế — mỗi giảng viên chỉ quản lý khóa học của mình |
| Không thấy yêu cầu điều chỉnh của một lớp | Đúng thiết kế — bạn chỉ duyệt được yêu cầu của lớp mình phụ trách |
| Báo cáo trống dù có dữ liệu | Kiểm tra khoảng ngày & bộ lọc đơn vị/lớp |
| Không xem được báo cáo đơn vị khác | Đúng thiết kế — giảng viên chỉ xem đơn vị được phân công |

---

## 12. Mẹo sử dụng hiệu quả

1. **Đóng phiên đúng giờ** — quên đóng = không ai bị đánh dắng.
2. **Mở phiên sát giờ bắt đầu** — tránh thành viên điểm danh quá sớm bị ghi nhầm.
3. **Kiểm tra chất lượng ảnh khuôn mặt** — nếu tỷ lệ liveness thất bại > 20%, cần
   hướng dẫn lại thành viên.
4. **Duyệt yêu cầu điều chỉnh trong 24 giờ** — tránh thành viên phải chờ lâu.
5. **Dùng GPS kèm QR** khi cần độ tin cậy cao — GPS đơn thuần dễ bị giả lập.
6. **Chụp ảnh màn hình mã QR là vô nghĩa** — nonce chống phát lại làm mất hiệu lực
   mọi ảnh chụp màn hình.

Xem thêm [`member.md`](member.md) để hỗ trợ thành viên.
