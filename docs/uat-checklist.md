# UAT Checklist — Smart Attendance

> **Giai đoạn 9 (GĐ9-9.3)** · Kịch bản kiểm thử nghiệm thu cho 2 tổ chức pilot.

Tài liệu dùng cho **2 tổ chức pilot** đại diện cho 2 mô hình khác nhau:

| Pilot | Mô hình | Quy mô | Tổ chức mẫu (seeder) |
|---|---|---|---|
| **P1** | Trường đại học | 5.000 sinh viên, 200 lớp, nhiều khoa | `dai-hoc-bach-khoa` |
| **P2** | Doanh nghiệp / trung tâm đào tạo | 1.000 nhân viên, học viên | `cong-ty-cong-nghe-fpt` |

---

## 1. Điều kiện tiên quyết

| # | Điều kiện | Trạng thái |
|---|---|---|
| 1 | Dữ liệu mẫu đã nạp (`php artisan db:seed --class=DemoDataSeeder`) | ☐ |
| 2 | AI service chạy & `/health` trả `ok` | ☐ |
| 3 | Redis chạy (nonce QR) | ☐ |
| 4 | Test suite xanh (`php artisan test`) | ☐ |
| 5 | Benchmark đạt SLO (`php artisan attendance:benchmark`) | ☐ |
| 6 | Tài khoản thử nghiệm cho 4 vai trò đã tạo | ☐ |
| 7 | Thiết bị thật để test QR + GPS + khuôn mặt | ☐ |

### 1.1 Tài khoản thử nghiệm

| Vai trò | Tạo bằng |
|---|---|
| Super Admin | `php artisan db:seed --class=SuperAdminSeeder` |
| Quản trị viên tổ chức | Tạo trong UI tổ chức → Vai trò |
| Giảng viên | Gán role `instructor` |
| Thành viên (sinh viên) | Gán role `student` + liên kết `organization_members` |

---

## 2. Kịch bản kiểm thử

### 2.1 A. Lối vào công khai & đăng ký tổ chức

| # | Bước | Kỳ vọng | P1 | P2 |
|---|---|---|---|---|
| A0 | Truy cập `/` khi chưa đăng nhập | Hiển thị trang chủ công khai (hero, tính năng, nút Đăng ký tổ chức / Cổng thành viên) | ☐ | ☐ |
| A0b | Bấm "Đăng ký tổ chức" trên trang chủ | Mở đúng `/register` | ☐ | ☐ |
| A0c | Truy cập `/member/login` | Mở trang đăng nhập riêng cho sinh viên | ☐ | ☐ |
| A1 | Truy cập `/register`, điền thông tin tổ chức | Hiển thị thông báo "chờ duyệt" | ☐ | ☐ |
| A2 | Đăng nhập Super Admin → `/platform/organizations` | Tổ chức mới ở trạng thái "Chờ duyệt" | ☐ | ☐ |
| A3 | Bấm "Duyệt" | Trạng thái → "Đang hoạt động" | ☐ | ☐ |
| A4 | Đăng nhập lại bằng tài khoản quản trị tổ chức | Vào được dashboard | ☐ | ☐ |
| A4b | Đăng nhập bằng tài khoản sinh viên (role `student`) | Tự chuyển thẳng tới `/member`, không vào dashboard quản trị | ☐ | ☐ |
| A4c | Sinh viên gõ thẳng `/dashboard` | Bị chuyển hướng về `/member` | ☐ | ☐ |
| A5 | Thử truy cập `/platform/organizations` bằng tài khoản tổ chức | Bị từ chối (403/404) | ☐ | ☐ |

### 2.2 B. Cơ cấu tổ chức & RBAC

| # | Bước | Kỳ vọng | P1 | P2 |
|---|---|---|---|---|
| B1 | Tạo khoa → bộ môn → nhóm (cây 3 cấp) | Hiển thị đúng cấu trúc | ☐ | ☐ |
| B2 | Thử tạo vòng lặp (chọn chính nó làm cha) | Bị từ chối, thông báo rõ ràng | ☐ | ☐ |
| B3 | Tạo lớp, thêm 5 thành viên | Thành viên xuất hiện trong danh sách lớp | ☐ | ☐ |
| B4 | Tạo role mới "Trưởng khoa" chỉ có `reports.view.department` | Lưu thành công | ☐ | ☐ |
| B5 | Gán role cho giảng viên, đăng nhập lại | Giảng viên chỉ thấy đơn vị của mình | ☐ | ☐ |
| B6 | Thử xóa role hệ thống | Bị từ chối | ☐ | ☐ |
| B7 | Thử gán quyền `platform.*` cho role tổ chức | Bị từ chối | ☐ | ☐ |

### 2.3 C. Quản lý thành viên

| # | Bước | Kỳ vọng | P1 | P2 |
|---|---|---|---|---|
| C1 | Thêm thành viên thủ công | Thành công, hiện trong danh sách | ☐ | ☐ |
| C2 | Import CSV 1.000 dòng | Xử lý trong < 60s, báo cáo số thành công/thất bại | ☐ | ☐ |
| C3 | Import file sai định dạng | Báo lỗi rõ ràng từng dòng, không làm hỏng dữ liệu | ☐ | ☐ |
| C4 | Gán/thu hồi vai trò | Quyền cập nhật ngay ở lần đăng nhập kế tiếp | ☐ | ☐ |
| C5 | "Nghỉ việc" thành viên | Không còn đăng nhập được, dữ liệu lịch sử giữ nguyên | ☐ | ☐ |

### 2.4 D. Điểm danh QR (hạng mục 3.5–3.6)

| # | Bước | Kỳ vọng | P1 | P2 |
|---|---|---|---|---|
| D1 | Giảng viên tạo phiên, chọn lớp | Tạo thành công, có mã phiên 6 ký tự | ☐ | ☐ |
| D2 | Mở màn hình QR động | QR làm mới mỗi 30s, không trùng lặp | ☐ | ☐ |
| D3 | Thành viên quét QR | Ghi nhận điểm danh, thời gian hiển thị chính xác | ☐ | ☐ |
| D4 | Thành viên quét lại **cùng mã QR** | Bị từ chối: "Mã QR đã được sử dụng" | ☐ | ☐ |
| D5 | Sửa payload QR (đổi session id) | Bị từ chối: chữ ký không hợp lệ | ☐ | ☐ |
| D6 | Dùng QR của phiên khác | Bị từ chối | ☐ | ☐ |
| D7 | Điểm danh trễ > 10 phút | Trạng thái = "Đi muộn" | ☐ | ☐ |
| D8 | Đóng phiên | Thành viên chưa điểm danh bị đánh dấu "Vắng mặt" | ☐ | ☐ |
| D9 | Hủy phiên | Không đánh dấu vắng mặt, giữ nguyên dữ liệu đã có | ☐ | ☐ |

### 2.5 E. Điểm danh GPS (GĐ5)

| # | Bước | Kỳ vọng | P1 | P2 |
|---|---|---|---|---|
| E1 | Tạo geo fence (bán kính 150m) cho khuôn viên | Lưu thành công | ☐ | ☐ |
| E2 | Thành viên ở trong fence điểm danh | Thành công, hiển thị khoảng cách | ☐ | ☐ |
| E3 | Thành viên ở ngoài fence | Từ chối, báo khoảng cách | ☐ | ☐ |
| E4 | Dùng Developer Console giả lập GPS (mock) | Phát hiện mock → từ chối | ☐ | ☐ |
| E5 | Gửi toạ độ Null Island (0,0) | Phát hiện vị trí mô phỏng → từ chối | ☐ | ☐ |
| E6 | Dữ liệu GPS cũ > 60s | Từ chối | ☐ | ☐ |

### 2.6 F. Điểm danh khuôn mặt (GĐ4)

| # | Bước | Kỳ vọng | P1 | P2 |
|---|---|---|---|---|
| F1 | Đăng ký khuôn mặt (3–5 mẫu) | Hoàn tất, điểm chất lượng hiển thị | ☐ | ☐ |
| F2 | Mẫu quá tối / mờ | Bị từ chối kèm hướng dẫn | ☐ | ☐ |
| F3 | Điểm danh bằng khuôn mặt đúng người | Thành công, similarity ≥ 0.75 | ☐ | ☐ |
| F4 | Điểm danh bằng khuôn mặt người khác | Từ chối | ☐ | ☐ |
| F5 | Dùng ảnh chụp màn hình (replay) | Liveness thất bại → từ chối | ☐ | ☐ |
| F6 | Điểm danh lại bằng cùng ảnh | Idempotent, không tạo bản ghi trùng | ☐ | ☐ |

### 2.7 G. Cổng thành viên & điều chỉnh (GĐ6)

| # | Bước | Kỳ vọng | P1 | P2 |
|---|---|---|---|---|
| G1 | Thành viên xem dashboard cá nhân | Biểu đồ + tỷ lệ chuyên cần đúng | ☐ | ☐ |
| G2 | Xem lịch sử điểm danh + lọc theo ngày/lớp | Lọc chính xác | ☐ | ☐ |
| G3 | Gửi yêu cầu điều chỉnh kèm bằng chứng ảnh | Tạo yêu cầu, trạng thái "Chờ duyệt" | ☐ | ☐ |
| G4 | Gửi yêu cầu thiếu lý do (< 10 ký tự) | Bị từ chối kèm thông báo | ☐ | ☐ |
| G5 | Upload file .exe / .doc làm bằng chứng | Bị từ chối (chỉ nhận jpg/png/webp/pdf) | ☐ | ☐ |
| G6 | Giảng viên duyệt yêu cầu | Bản ghi cập nhật trạng thái, ghi log | ☐ | ☐ |
| G7 | Thành viên xem yêu cầu của người khác | Bị từ chối (404) | ☐ | ☐ |

### 2.8 H. Báo cáo & xuất Excel (GĐ7)

| # | Bước | Kỳ vọng | P1 | P2 |
|---|---|---|---|---|
| H1 | Báo cáo tổng quan với bộ lọc 90 ngày | Số liệu khớp với dữ liệu thô | ☐ | ☐ |
| H2 | Lọc theo đơn vị / lớp / khóa học | Kết quả lọc đúng | ☐ | ☐ |
| H3 | Biểu đồ theo ngày | Số cột = số ngày trong khoảng | ☐ | ☐ |
| H4 | Xuất Excel | File tải về đúng bộ lọc, 3 sheet | ☐ | ☐ |
| H5 | Trưởng khoa xem báo cáo | Chỉ thấy đơn vị con, không thấy khoa khác | ☐ | ☐ |
| H6 | Chụp ảnh số liệu & so sánh 2 kỳ | Hiển thị chênh lệch | ☐ | ☐ |
| H7 | Thời gian tải báo cáo 90 ngày | p95 ≤ 2.5s (theo benchmark) | ☐ | ☐ |

### 2.9 I. Thanh toán & hạn mức (GĐ8)

| # | Bước | Kỳ vọng | P1 | P2 |
|---|---|---|---|---|
| I1 | Tạo gói dịch vụ & gán cho tổ chức | Tổ chức thấy gói hiện tại | ☐ | ☐ |
| I2 | Thêm thành viên vượt hạn mức | Bị chặn kèm thông báo | ☐ | ☐ |
| I3 | Tạo hóa đơn & ghi nhận thanh toán | Hóa đơn chuyển sang "Đã thanh toán" | ☐ | ☐ |
| I4 | Upload biên nhận | Lưu vào disk private, tải lại được | ☐ | ☐ |
| I5 | Cảnh báo hết hạn 7/3/1 ngày | Thành viên & quản trị đều nhận thông báo | ☐ | ☐ |
| I6 | Đặt hạn gia hạn → sau ngày hết hạn | Tổ chức bị tự khóa, hiện thông báo | ☐ | ☐ |

### 2.10 J. Bảo mật (GĐ9-9.7)

| # | Bước | Kỳ vọng | P1 | P2 |
|---|---|---|---|---|
| J1 | Gửi header `X-Organization` trỏ sang tổ chức khác | Bị từ chối (403/404) | ☐ | ☐ |
| J2 | Sửa URL để xem phiên của tổ chức khác | 404 | ☐ | ☐ |
| J3 | Tải file export của tổ chức khác | 403/404 | ☐ | ☐ |
| J4 | Đăng nhập sai 5 lần | Tài khoản bị khóa tạm thời | ☐ | ☐ |
| J5 | Bật IP whitelist | IP ngoài danh sách bị chặn | ☐ | ☐ |
| J6 | Bật MFA cho quản trị | Bắt buộc nhập OTP sau khi đăng nhập | ☐ | ☐ |
| J7 | Kiểm tra header CSP / HSTS trên response | Có đủ header | ☐ | ☐ |
| J8 | Thử gọi `/reports/data` 100 lần nhanh | Bị giới hạn (429) | ☐ | ☐ |
| J9 | Response lỗi không chứa stack trace | Không lộ đường dẫn nội bộ | ☐ | ☐ |

### 2.11 K. Hiệu năng & ổn định (GĐ9-9.2)

| # | Bước | Kỳ vọng | P1 | P2 |
|---|---|---|---|---|
| K1 | Chạy `php artisan attendance:benchmark` | Tất cả đạt SLO p95 | ☐ | ☐ |
| K2 | 50 người dùng đăng nhập đồng thời | Không lỗi 5xx | ☐ | ☐ |
| K3 | 20 phiên mở đồng thời, cập nhật realtime | Bảng cập nhật không cần reload | ☐ | ☐ |
| K4 | Điểm danh QR 100 lần/phút | Không mất bản ghi | ☐ | ☐ |
| K5 | Xem dashboard vận hành `/platform/operations` | Số liệu khớp DB | ☐ | ☐ |

### 2.12 L. Khả dụng & giám sát (GĐ9-9.6 / 9.8)

| # | Bước | Kỳ vọng | P1 | P2 |
|---|---|---|---|---|
| L1 | `GET /ops/livez` | `{"status":"ok"}` | ☐ | ☐ |
| L2 | `GET /ops/readyz` | `status: ok`, DB + cache ok | ☐ | ☐ |
| L3 | `GET /ops/healthz` | Đủ 5 thành phần | ☐ | ☐ |
| L4 | `GET /ops/metrics` | Trả số liệu JSON | ☐ | ☐ |
| L5 | Tắt Redis → `readyz` | `degraded` hoặc `down` đúng kỳ vọng | ☐ | ☐ |
| L6 | Xem `/platform/operations` | Có cảnh báo quá hạn / sắp hết hạn | ☐ | ☐ |

---

## 3. Tiêu chí nghiệm thu

| Hạng mục | Điều kiện |
|---|---|
| **Chức năng** | ≥ 95% bước đạt (không có mục nào ở mức "chặn") |
| **Bảo mật** | 100% mục mục J đạt — không ngoại lệ |
| **Hiệu năng** | 100% mục K đạt SLO |
| **Dữ liệu** | Không mất dữ liệu trong toàn bộ UAT |
| **Tài liệu** | Đã cập nhật hướng dẫn sử dụng theo phản hồi UAT |

### 3.1 Phân loại lỗi

| Mức | Định nghĩa | Hạn xử lý |
|---|---|---|
| **Blocker** | Chặn luồng chính, không có workaround | Trước go-live |
| **Critical** | Rò rỉ dữ liệu / mất dữ liệu / bảo mật | Trước go-live |
| **Major** | Chức năng phụ sai, có workaround | 2 tuần |
| **Minor** | Lỗi hiển thị / văn bản | 1 tháng |

---

## 4. Biểu mẫu ghi nhận

```markdown
### UAT — [Tên tổ chức pilot] — [Ngày]

**Người kiểm thử**: ............
**Phiên bản**: ............
**Môi trường**: ............

#### Vấn đề phát hiện

| # | Mục | Mức | Mô tả | Bước tái hiện | Ảnh | Trạng thái |
|---|---|---|---|---|---|---|
| 1 | | | | | | |

#### Kết luận
- [ ] Đạt — có thể go-live
- [ ] Đạt có điều kiện — cần xử lý: ............
- [ ] Không đạt — cần xử lý: ............
```

---

## 5. Liên hệ

Xem thêm: [`runbook.md`](runbook.md) · [`production-readiness.md`](production-readiness.md) ·
[`user-manuals/`](user-manuals/)
