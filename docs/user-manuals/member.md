# Sổ tay Thành viên — Smart Attendance

> Vai trò điểm danh, xem lịch sử điểm danh cá nhân và gửi yêu cầu điều chỉnh.

Cổng thành viên: **`/member`**

Trang đăng nhập riêng cho sinh viên / học viên: **`/member/login`**

---

## 0. Bắt đầu từ đâu?

| Bạn là | Trang chủ | Đăng nhập tại |
|---|---|---|
| Khách (chưa có tài khoản) | **`/`** | `/login` hoặc `/member/login` |
| Sinh viên / học viên / học sinh / nhân viên | **`/member`** | **`/member/login`** |
| Nhân viên / quản trị tổ chức | **`/dashboard`** | `/login` |
| Super Admin nền tảng | **`/platform`** | `/login` |

> ⚠️ **Đăng ký chỉ dành cho TỔ CHỨC.** Tài khoản cá nhân (học sinh / sinh viên /
> nhân viên) do tổ chức cấp — bạn không tự đăng ký được.

> 💡 Sau khi đăng nhập, hệ thống tự chuyển bạn tới đúng khu vực theo vai trò:
> sinh viên → cổng thành viên, quản trị tổ chức → dashboard tổ chức,
> Super Admin → khu vực nền tảng.

---

## 1. Đăng nhập lần đầu

> ⚠️ **Tài khoản của bạn do tổ chức cấp** — bạn **không tự đăng ký** được.
> Chỉ **Tổ chức** (trường phổ thông / trường đại học / tổ chức chung) mới được
> đăng ký trên hệ thống; từ đó tổ chức tạo tài khoản cho bạn.

### 1.0 Vào trang đăng nhập

Mở **`/member/login`** (trang đăng nhập riêng cho sinh viên / học viên / nhân viên) —
hoặc từ trang chủ **`/`** bấm nút **"Cổng thành viên"**.

Nhập email + mật khẩu → bạn được chuyển thẳng tới cổng thành viên `/member`.

### 1.1 Mật khẩu tạm = ngày sinh

Khi tổ chức tạo tài khoản cho bạn (tự động qua danh sách hoặc thủ công), mật khẩu
tạm được sinh từ **ngày sinh** của bạn ở định dạng **`ddmmyyyy`**:

| Ngày sinh | Mật khẩu tạm |
|---|---|
| `12/05/2003` | `12052003` |
| `03/11/1988` | `03111988` |

**Lần đăng nhập đầu tiên**, hệ thống **bắt buộc bạn đổi mật khẩu** trước khi dùng
được. Hãy chọn một mật khẩu riêng (tối thiểu 8 ký tự) và không chia sẻ.

> 💡 Nếu không nhớ mật khẩu tạm, liên hệ quản trị tổ chức để đặt lại — họ có thể
> đặt lại theo ngày sinh của bạn.

### 1.2 Tài khoản của bạn đã sẵn sàng

Tài khoản do tổ chức cấp **đã kích hoạt sẵn** — bạn chỉ cần đăng nhập bằng
email + mật khẩu tạm (ngày sinh `ddmmyyyy`) rồi đổi mật khẩu ở lần đầu.

> ❌ Không còn "mã mời" — nếu bạn nhận được email mời cũ, hãy bỏ qua và liên hệ
> quản trị tổ chức để được cấp lại tài khoản.

### 1.3 Quên mật khẩu

1. Vào trang đăng nhập (`/login` hoặc `/member/login`) → **"Quên mật khẩu?"**.
2. Nhập email đã đăng ký.
3. Kiểm tra hộp thư để lấy link đặt lại mật khẩu.

### 1.4 Xác thực 2 lớp (2FA)

Nếu tổ chức bật bắt buộc 2FA, sau khi nhập mật khẩu bạn sẽ được yêu cầu nhập mã
6 chữ số từ ứng dụng xác thực (Google Authenticator, Authy, …).

> 💡 Đăng ký QR ứng dụng xác thực chỉ cần làm **một lần** duy nhất.

---

## 2. Dashboard cá nhân

Đường dẫn: **`/member`**

| Thẻ | Ý nghĩa |
|---|---|
| **Tỷ lệ chuyên cần** | (Có mặt + Đi muộn) / (Có mặt + Đi muộn + Vắng) của bạn |
| **Số phiên đã tham gia** | Tổng số phiên trong kỳ |
| **Số buổi vắng** | Số buổi bạn bị đánh dấu vắng |
| **Số buổi đi muộn** | Số buổi đến sau giờ quy định |

Bên dưới là **danh sách phiên đang mở** — để bạn điểm danh ngay khi có buổi học.

---

## 3. Điểm danh

### 3.1 Bằng mã QR

Đường dẫn: **`/organization/attendance/check-in`**

1. Bấm **"Quét mã QR"**.
2. Cho phép truy cập camera (chỉ hỏi một lần).
3. Đưa mã QR của giảng viên vào khung → hệ thống tự nhận diện.
4. Thấy thông báo **"Điểm danh thành công"** kèm thời gian.

> ⚠️ **QR làm mới mỗi 30 giây.** Nếu quét báo lỗi, hãy quét mã mới trên màn hình
> giảng viên.

### 3.2 Bằng mã phiên (dự phòng)

Nếu camera lỗi, giảng viên có thể nhập giúp bạn bằng mã 6 ký tự. Mã này do giảng
viên cung cấp.

### 3.3 Bằng GPS

Đường dẫn: **`/organization/attendance/gps`**

1. Bấm **"Kiểm tra vị trí"**.
2. Cho phép truy cập vị trí.
3. Hệ thống hiển thị khoảng cách tới khuôn viên lớp.
4. Nếu trong bán kính cho phép → bấm **"Điểm danh"**.

> 💡 Bật GPS và chờ tín hiệu ổn định trước khi điểm danh. Đứng gần cửa sổ giúp
> bắt GPS nhanh hơn.

### 3.4 Bằng khuôn mặt

Đường dẫn: **`/organization/attendance/face-check-in`**

#### Đăng ký khuôn mặt (chỉ làm 1 lần)

Đường dẫn: **`/organization/biometric/face`**

1. Bấm **"Đăng ký khuôn mặt"**.
2. Cho phép truy cập camera trước.
3. Chụp **3–5 mẫu** theo hướng dẫn (chụp chính diện, hơi nghiêng trái, phải).
4. Hệ thống đánh giá chất lượng từng mẫu & trung bình.

#### Điểm danh

1. Mở trang điểm danh khuôn mặt.
2. Nhìn vào camera → chớm mắt theo yêu cầu.
3. Hệ thống so khớp & ghi nhận.

---

## 4. Lịch sử điểm danh

Đường dẫn: **`/member/history`**

| Bộ lọc | Ý nghĩa |
|---|---|
| Từ ngày / Đến ngày | Khoảng thời gian (mặc định 30 ngày) |
| Lớp | Lọc theo lớp học |
| Trạng thái | Có mặt / Đi muộn / Vắng / Có phép |

Bảng hiển thị: ngày, lớp, trạng thái, thời gian điểm danh, phương thức, ghi chú.

> 💡 Tỷ lệ chuyên cần của bạn được tính tự động từ dữ liệu này — không cần
> tự tính tay.

---

## 5. Gửi yêu cầu điều chỉnh

Đường dẫn: **`/member/adjustments`**

Khi bị đánh dấu nhầm (Vắng mặt / Đi muộn / Có mặt sai thời điểm), bạn có quyền
yêu cầu sửa.

> ⚡ **Gửi ngay tại cổng thành viên**: trên Dashboard (trang chủ) có thẻ
> **"Gửi yêu cầu điều chỉnh"** liệt kê các buổi học bạn đã **vắng mặt** hoặc
> **đi muộn**. Bấm **Gửi yêu cầu** ngay trên thẻ → hộp thoại mở ra → điền lý do
> và bằng chứng → gửi. Không cần vào menu *Yêu cầu điều chỉnh*.

### 5.1 Các bước

1. Vào trang **Yêu cầu điều chỉnh** → bấm **"+ Gửi yêu cầu mới"**.
2. Chọn **bản ghi điểm danh** cần sửa (chỉ hiện các bản ghi chưa có yêu cầu).
   - Nếu buổi học đã đóng mà bạn **chưa có bản ghi** (vì không quét QR), chọn
     **"Hoặc chọn buổi học đã đóng mà bạn chưa có bản ghi"** — hệ thống sẽ ghi
     nhận vắng mặt và gửi yêu cầu giáo viên phụ trách.
3. Chọn **trạng thái đề xuất**.
4. Nhập **lý do** (tối thiểu 10 ký tự).
5. Đính kèm **bằng chứng** (tối đa 5 file).
6. Gửi.

### 5.2 Yêu cầu bằng chứng

| Loại file | Dung lượng tối đa |
|---|---|
| JPG, PNG, WEBP | 5 MB mỗi file |
| PDF | 5 MB mỗi file |

> ⛔ Các định dạng khác (`.doc`, `.exe`, `.zip`…) **không được chấp nhận**.

Bằng chứng nên là: ảnh chụp màn hình giờ điểm danh, tin nhắn xác nhận từ giảng
viên, giấy xác nhận của đơn vị.

### 5.3 Theo dõi trạng thái

| Trạng thái | Ý nghĩa |
|---|---|
| **Chờ duyệt** | Đang chờ giáo viên phụ trách lớp / quản trị xử lý |
| **Đã duyệt** | Kết quả đã được cập nhật. Nếu giáo viên **điều chỉnh khác** đề xuất của bạn, bạn sẽ thấy badge **"Đã điều chỉnh"** kèm trạng thái cuối cùng và nhận được thông báo giải thích |
| **Đã từ chối** | Xem lý do từ chối ở phần ghi chú |
| **Đã huỷ** | Bạn đã tự huỷ yêu cầu |

> 💡 Mỗi bản ghi điểm danh chỉ có **1 yêu cầu đang chờ** tại một thời điểm. Muốn
> gửi yêu cầu mới, hãy huỷ hoặc chờ yêu cầu cũ được xử lý.

### 5.4 Huỷ yêu cầu

Vào chi tiết yêu cầu → bấm **"Huỷ yêu cầu"**. Yêu cầu chuyển sang trạng thái
"Đã huỷ", dữ liệu điểm danh giữ nguyên.

---

## 6. Thông báo

Đường dẫn: **`/notifications`** (Hộp thư) — menu tài khoản góc trên phải → **Hộp thư**,
hoặc bấm **chuông thông báo** trên thanh đầu.

| Loại | Nội dung |
|---|---|
| Kết quả yêu cầu điều chỉnh | Được duyệt / bị từ chối |
| Thông báo từ tổ chức | Thông báo chung |
| Cảnh báo hết hạn dịch vụ | Thông báo hệ thống |

Đánh dấu đã đọc: bấm vào từng thông báo, hoặc **"Đánh dấu đã đọc tất cả"**.

---

## 6.5 Hồ sơ của tôi

Đường dẫn: **`/account/settings`** — menu tài khoản góc trên phải (avatar) →
**Hồ sơ của tôi**.

| Khu vực | Bạn làm được |
|---|---|
| **Ảnh đại diện** | Chọn ảnh → hệ thống **tự cắt thành ô vuông** ngay trên trình duyệt → xoá ảnh |
| **Thông tin cá nhân** | Sửa họ tên & số điện thoại |
| **Bảo mật** | Đổi mật khẩu (tự do) · Bật/tắt 2FA · Xem lần đăng nhập gần nhất |

> 💡 Nếu tổ chức bật chính sách "dùng ảnh khuôn mặt làm ảnh đại diện", ảnh chụp khi
> bạn đăng ký khuôn mặt sẽ tự động thành avatar của bạn. Bạn luôn có thể thay hoặc
> xoá.

---

## 7. Ứng dụng cài đặt (PWA)

Hệ thống hỗ trợ **PWA** — cài như ứng dụng trên điện thoại:

1. Mở trang bằng Chrome/Safari.
2. Chọn **"Cài đặt ứng dụng"** trên thanh trình duyệt (hoặc menu ⋮ → "Cài đặt").
3. Ứng dụng hoạt động như app thật, có icon trên màn hình chính.

**Lợi ích:**
- Mở nhanh hơn (offline-first).
- Camera quét QR ổn định hơn.
- Có thể dùng khi mạng yếu (màn hình offline).

---

## 8. Xử lý tình huống thường gặp

| Tình huống | Cách xử lý |
|---|---|
| Mã QR báo "đã được sử dụng" | Bạn (hoặc người khác) đã quét mã này rồi — hãy quét mã mới (QR làm mới 30s) |
| Mã QR báo "không hợp lệ" / "hết hạn" | Đồng hồ thiết bị lệch — bật tự động cập nhật thời gian |
| Camera không mở được | Cấp quyền camera cho trình duyệt; đóng các app khác đang dùng camera |
| Điểm danh GPS thất bại | Ra ngoài vùng kín; tắt tiết kiệm năng lượng; thử lại sau 30 giây |
| Bị báo "vị trí không hợp lệ" | Trình duyệt đang mô phỏng vị trí — tắt chế độ đó trong Developer Options |
| Đăng ký khuôn mặt thất bại | Ảnh quá tối/mờ hoặc thiếu sáng — chụp ở nơi sáng, mặt chính diện |
| Không thấy lớp trong danh sách | Bạn chưa được thêm vào lớp — liên hệ quản trị tổ chức |
| Yêu cầu điều chỉnh bị từ chối | Xem lý do trong phần ghi chú; nếu có bằng chứng mới, gửi lại |
| Không đăng nhập được | Tài khoản có thể đã "nghỉ việc" hoặc bị khóa — liên hệ quản trị |
| Bị yêu cầu đổi mật khẩu lần đầu | Đây là yêu cầu bắt buộc — mật khẩu tạm là **ngày sinh** `ddmmyyyy`, hãy đổi sang mật khẩu riêng |
| Không nhớ mật khẩu tạm | Liên hệ quản trị tổ chức để đặt lại theo ngày sinh của bạn |
| Muốn đổi ảnh đại diện / mật khẩu | Vào **Hồ sơ của tôi** (`/account/settings`) — mục 6.5 |

---

## 9. Câu hỏi thường gặp

**Tỷ lệ chuyên cần của tôi được tính thế nào?**

`(Số buổi có mặt + số buổi đi muộn) ÷ (Có mặt + Đi muộn + Vắng) × 100`.
Buổi "Có phép" (được duyệt nghỉ) không tính vào mẫu số.

**Tôi điểm danh nhưng vẫn bị ghi là vắng?**

Thành viên chỉ ghi nhận được khi phiên đang **mở** và đúng lớp. Kiểm tra với giảng
viên, rồi gửi yêu cầu điều chỉnh kèm bằng chứng nếu cần.

**Mã mời hết hạn thì sao?**

Liên hệ quản trị tổ chức để được cấp lại tài khoản (không còn mã mời).

**Tôi có thể tự đăng ký tài khoản không?**

Không. Chỉ **tổ chức** được đăng ký (kèm chọn gói dịch vụ, sau đó Super Admin duyệt).
Tài khoản của bạn do tổ chức cấp qua danh sách hoặc tạo thủ công.

**Mật khẩu của tôi được tạo thế nào?**

Khi tổ chức cấp tài khoản, mật khẩu tạm = **ngày sinh** của bạn ở định dạng
`ddmmyyyy` (VD: `12/05/2003` → `12052003`). Lần đăng nhập đầu tiên bạn **bắt buộc**
đổi mật khẩu.

**Tôi có thể điểm danh hộ bạn bè không?**

Không. Hệ thống ghi log ai đã điểm danh và bằng phương thức nào — điểm danh hộ có
thể gây rắc rối cho cả hai bên.
