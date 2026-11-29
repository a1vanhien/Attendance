# Chạy trên Apache của XAMPP (MySQL)

Hướng dẫn đầy đủ để chạy Smart Attendance Platform bằng **Apache + MySQL của XAMPP**
(thay cho `php artisan serve` + SQLite).

> Đã kiểm chứng trên: Windows 11, XAMPP 8.2, Apache 2.4, MariaDB 10.4.32,
> PHP 8.2.12, Laravel 12.

---

## 1. Yêu cầu trước khi bắt đầu

| Thành phần | Phiên bản | Ghi chú |
|---|---|---|
| Apache | 2.4+ | Bắt buộc bật `mod_rewrite` (XAMPP mặc định đã bật) |
| MySQL/MariaDB | 8.0+ / 10.4+ | Cần `explicit_defaults_for_timestamp=1` |
| PHP | 8.2+ | Cần `pdo_mysql`, `mbstring`, `openssl`, `curl` |
| Node.js | 18+ | Chỉ cần khi build lại assets |

Kiểm tra nhanh:

```cmd
c:\xampp\apache\bin\httpd.exe -t
c:\xampp\mysql\bin\mysql.exe -u root --skip-password -e "SELECT VERSION();"
```

---

## 2. Cấu hình MySQL (quan trọng)

MariaDB của XAMPP mặc định đặt `explicit_defaults_for_timestamp=0`, khiến migration
Laravel fail với lỗi:

```
SQLSTATE[42000]: Syntax error or access violation: 1067 Invalid default value for 'expires_at'
```

### Cách sửa

Mở `C:\xampp\mysql\bin\my.ini`, tìm mục `[mysqld]` và thêm:

```ini
explicit_defaults_for_timestamp=1
```

Restart MySQL (XAMPP Control Panel → Stop → Start MySQL).

Kiểm tra:

```cmd
c:\xampp\mysql\bin\mysql.exe -u root --skip-password -e "SELECT @@global.explicit_defaults_for_timestamp;"
-- Kết quả: 1
```

> Nếu `root` có mật khẩu, dùng `-p<password>` thay cho `--skip-password`.

---

## 3. Cấu hình `.env`

Mở `backend/.env` và sửa:

```dotenv
APP_URL=http://127.0.0.1:8080

# --- Database ---
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=smart_attendance
DB_USERNAME=root
DB_PASSWORD=

# --- Mã hoá dữ liệu sinh trắc học (bắt buộc, 32 byte) ---
BIOMETRIC_ENC_KEY=d13fb0eb914ab4ed5769824e4add5d5c40a1a29d7e45fa3c7e39d3dfd168b11b

# --- Tenant ---
TENANT_ROOT_DOMAIN=attendance.local
TENANT_USE_SUBDOMAIN=false
TENANT_PATH_PREFIX=org

# --- Platform ---
PLATFORM_PATH_PREFIX=platform
```

Giữ nguyên:

```dotenv
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
BROADCAST_CONNECTION=log
```

### Sinh `BIOMETRIC_ENC_KEY`

```powershell
$bytes = New-Object byte[] 32
$rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
$rng.GetBytes($bytes)
$rng.Dispose()
-join ($bytes | ForEach-Object { $_.ToString("x2") })
```

Kết quả là chuỗi hex 64 ký tự (tương đương 32 byte).
`EmbeddingCipher` (`app/Services/Biometric/EmbeddingCipher.php:33`) sẽ ném exception
nếu khoá không đúng 32 byte.

---

## 4. Tạo database & migrate

```bash
cd c:\xampp\htdocs\Attendance\backend

# Tạo DB nếu chưa có
c:\xampp\mysql\bin\mysql.exe -u root --skip-password -e "CREATE DATABASE IF NOT EXISTS smart_attendance CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

php artisan migrate:fresh --seed --force
php artisan storage:link
php artisan config:clear
php artisan route:clear
php artisan view:clear
```

> ⚠️ `migrate:fresh` **drop toàn bộ** bảng trong database. Sao lưu trước nếu cần:
> ```cmd
> c:\xampp\mysql\bin\mysqldump.exe -u root --skip-password --single-transaction --databases smart_attendance > backup.sql
> ```

### Về `php artisan storage:link`

Tạo junction `public/storage` → `storage/app/public`. Cần cho:
- Upload logo tổ chức (trang Branding)
- Biên nhận thanh toán (trang Hóa đơn)
- File export Excel / ảnh chụp báo cáo

Nếu trên Windows báo lỗi quyền, tạo junction thủ công:

```cmd
mklink /J "C:\xampp\htdocs\Attendance\backend\public\storage" "C:\xampp\htdocs\Attendance\backend\storage\app\public"
```

---

## 5. Cấu hình Apache

### 5.1 Thêm `Listen 8080`

Mở `C:\xampp\apache\conf\httpd.conf`, sửa:

```apache
Listen 80
Listen 8080
```

### 5.2 Thêm VirtualHost

Mở `C:\xampp\apache\conf\extra\httpd-vhosts.conf`, thêm vào **cuối file**:

```apache
# >>> ATTENDANCE LOCAL VHOST >>>
<VirtualHost *:80>
    ServerName attendance.local
    DocumentRoot "C:/xampp/htdocs/Attendance/backend/public"

    <Directory "C:/xampp/htdocs/Attendance/backend/public">
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog "logs/attendance-error.log"
    CustomLog "logs/attendance-access.log" common
</VirtualHost>
# <<< ATTENDANCE LOCAL VHOST <<<


# >>> ATTENDANCE LOCAL VHOST (PORT 8080 - KHONG CAN SUA HOSTS FILE) >>>
<VirtualHost *:8080>
    ServerName attendance.local
    ServerAlias 127.0.0.1 localhost
    DocumentRoot "C:/xampp/htdocs/Attendance/backend/public"

    <Directory "C:/xampp/htdocs/Attendance/backend/public">
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog "logs/attendance-error.log"
    CustomLog "logs/attendance-access.log" common
</VirtualHost>
# <<< ATTENDANCE LOCAL VHOST (PORT 8080) <<<
```

**Vì sao cần vhost riêng?**
- `ServerName localhost` thường đã bị project khác chiếm (ví dụ `hsv` trong `htdocs`)
- `DocumentRoot` gốc là `C:/xampp/htdocs`; truy cập `http://localhost/Attendance/backend/public`
  sẽ khiến `APP_URL` lệch, URL asset sai và route mất tiền tố thư mục
- `AllowOverride All` là bắt buộc để `backend/public/.htaccess` (rewrite về `index.php`) được nạp

### 5.3 Restart Apache

```cmd
net stop apache2 & net start apache2
```

Hoặc XAMPP Control Panel → Stop Apache → Start Apache.

Kiểm tra cấu hình:

```cmd
c:\xampp\apache\bin\httpd.exe -t
-- Kết quả: Syntax OK
```

---

## 6. Tuỳ chọn: dùng tên miền `attendance.local`

Nếu muốn truy cập bằng `http://attendance.local:8080` thay vì IP, sửa hosts file
(cần **Notepad chạy với quyền Administrator**):

`C:\Windows\System32\drivers\etc\hosts`:

```
127.0.0.1    attendance.local
```

Sau đó đổi `APP_URL=http://attendance.local:8080` và `php artisan config:clear`.

> Không sửa được hosts file thì cứ dùng `http://127.0.0.1:8080` — vhost đã có
> `ServerAlias 127.0.0.1 localhost` nên hoạt động bình thường.

---

## 7. Các service cần chạy song song

Mở **3 terminal riêng**:

**Terminal 1 — Queue worker** (gửi thông báo, job bảo trì, export)
```bash
cd c:\xampp\htdocs\Attendance\backend
php artisan queue:work --tries=3 --timeout=60
```

**Terminal 2 — Scheduler** (cảnh báo hết hạn 7/3/1 ngày, tự khoá, dọn log, đối soát quota)
```bash
cd c:\xampp\htdocs\Attendance\backend
php artisan schedule:work
```

**Terminal 3 — AI service** (nhận diện khuôn mặt)

> **Bắt buộc cho điểm danh bằng khuôn mặt.** Nếu AI service không chạy,
> mọi phiên yêu cầu khuôn mặt sẽ báo *"Dịch vụ nhận diện khuôn mặt đang
> không khả dụng"* (mã lỗi `AI_UNAVAILABLE`).

```bash
cd c:\xampp\htdocs\Attendance\ai-service
.\.venv\Scripts\activate
uvicorn app.main:app --host 127.0.0.1 --port 8001
```

Hoặc dùng script tự động (kiểm tra sẵn, khởi động nếu chưa có, đợi model nạp xong):

```bash
c:\xampp\htdocs\Attendance\start-ai-service.bat
```

Kiểm tra AI service: <http://127.0.0.1:8001/health>

**Tuỳ chọn — Reverb** (WebSocket realtime; mặc định `BROADCAST_CONNECTION=log` nên chưa push thật)
```bash
php artisan reverb:start
```
Muốn bật: đổi `.env` → `BROADCAST_CONNECTION=reverb` rồi `php artisan config:clear`.

---

## 8. Build lại assets (nếu sửa SCSS/JS)

```bash
cd c:\xampp\htdocs\Attendance\backend
npm install
npm run build
php artisan view:clear
```

Không dùng `npm run dev` khi chạy trên Apache vì Vite dev server chạy ở port khác và
`APP_URL`/CSP sẽ không khớp. Hãy luôn build ra `public/build`.

---

## 9. Tài khoản test

Mật khẩu đều là `password`.

| Vai trò | Email | Ghi chú |
|---|---|---|
| Platform Super Admin | `admin@smart-attendance.local` | Truy cập `/platform/*` |
| Chủ tổ chức demo | `owner@demo.local` | Tổ chức `demo`, gói Professional |
| Chủ tổ chức Alpha | `owner@truong-dai-hoc-alpha.local` | Sắp hết hạn 13/11/2026 (cảnh báo 7 ngày) |
| Chủ tổ chức ABC | `owner@cong-ty-abc-qua-han.local` | **Đã bị tự khoá** (quá hạn) |

---

## 10. Checklist test GĐ8

| URL | Kiểm tra |
|---|---|
| `/platform` | Duyệt / khoá / kích hoạt lại tổ chức |
| `/platform/plans` | Hạn mức mới **Lượt nhận diện AI/tháng** |
| `/platform/subscriptions` | Tạo thuê bao, tạm dừng, gia hạn |
| `/platform/invoices` | Tạo hóa đơn, ghi nhận thanh toán, upload biên nhận |
| `/platform/notifications` | Broadcast toàn hệ thống / theo tổ chức + lọc vai trò |
| `/organization/subscription` | Gói hiện tại + mức sử dụng tháng (quota) |
| `/organization/security` | MFA, IP whitelist, số phiên, khóa sai, lịch sử đăng nhập |
| `/organization/branding` | Upload logo, màu chủ đạo/phụ, tiền tố thông báo |
| `/mfa/setup` | Bật 2FA — hiện secret + QR |
| `/organization/attendance/sessions` | Phiên điểm danh, màn hình QR động |

---

## 11. Xử lý sự cố

| Triệu chứng | Nguyên nhân | Cách sửa |
|---|---|---|
| `Invalid default value for 'expires_at'` | `explicit_defaults_for_timestamp=0` | Thêm `explicit_defaults_for_timestamp=1` vào `my.ini`, restart MySQL |
| `Identifier name '...' is too long` | Tên FK constraint > 64 ký tự | Đặt tên constraint rõ ràng bằng `->name('...')` |
| Trang trắng / 500 | Cache cũ | `php artisan config:clear && php artisan view:clear` |
| CSS/JS 404 | Thiếu `public/build` | `npm run build` |
| Upload logo 404 | Thiếu `public/storage` | `php artisan storage:link` |
| `php artisan db:show` lỗi | MariaDB thiếu `performance_schema.session_status` | Bỏ qua — lệnh này chỉ dùng để xem thông tin |
| Route trả 404 | `.htaccess` chưa nạp | Kiểm tra `AllowOverride All` trong vhost |
| Vhost không được ưu tiên | Còn vhost khác cùng `ServerName` | Dùng port riêng (8080) hoặc đổi `ServerName` |

---

## 12. Ghi chú kỹ thuật

- `config/app.php:69` đang hardcode `'timezone' => 'UTC'` — **không** đọc `APP_TIMEZONE`.
  Biến `APP_TIMEZONE` trong `.env` hiện không có tác dụng.
- `LogPartitioner` (`app/Services/Maintenance/LogPartitioner.php`) hỗ trợ cả MySQL lẫn
  SQLite. Trên MariaDB 10.4 nó dùng `CREATE TABLE ... LIKE`.
- Các cột `json` / `enum` hoạt động bình thường trên MariaDB 10.4.
- `php artisan config:cache` **không** nên dùng khi đang dev vì thay đổi `.env`
  sẽ không có hiệu lực cho tới khi clear cache.
