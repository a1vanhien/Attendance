# Runbook vận hành — Smart Attendance

> **Giai đoạn 9 (GĐ9-9.5)** · Runbook triển khai, rollback, sao lưu tự động và ứng cứu sự cố.

Tài liệu này dành cho **kỹ thuật viên vận hành (DevOps/SRE)** và **quản trị viên hệ thống**.
Người dùng cuối tham khảo [`user-manuals/`](user-manuals/).

---

## 0. Mục lục

1. [Kiến trúc triển khai](#1-kiến-trúc-triển-khai)
2. [Triển khai phiên bản mới](#2-triển-khai-phiên-bản-mới)
3. [Rollback](#3-rollback)
4. [Sao lưu tự động](#4-sao-lưu-tự-động)
5. [Khôi phục từ sao lưu](#5-khôi-phục-từ-sao-lưu)
6. [Ứng cứu sự cố](#6-ứng-cứu-sự-cố)
7. [Bảo trì định kỳ](#7-bảo-trì-định-kỳ)
8. [Cấu hình môi trường](#8-cấu-hình-môi-trường)

---

## 1. Kiến trúc triển khai

### 1.1 Thành phần

| Thành phần | Công nghệ | Cổng | Ghi chú |
|---|---|---|---|
| Web server | Nginx (Apache ở dev) | 80 / 443 | Reverse proxy tới PHP-FPM |
| Ứng dụng | Laravel 12 (PHP 8.3+) | — | `backend/` |
| AI service | FastAPI + InsightFace | 8001 | `ai-service/` |
| WebSocket | Laravel Reverb | 8080 | Realtime điểm danh |
| Cơ sở dữ liệu | MySQL 8 / MariaDB 10.6+ | 3306 | `smart_attendance` |
| Cache + hàng đợi | Redis 7 | 6379 | Nonce QR, counter hạn mức |
| Worker nền | `queue:work` + `schedule:work` | — | Job export, cảnh báo, đối soát |

### 1.2 Sơ đồ luồng

```
                    ┌──────────────┐
   Người dùng ────▶│    Nginx     │
   (Web / PWA)     │  (TLS 1.3)  │
                    └──────┬───────┘
                           │
              ┌────────────┼────────────┐
              ▼            ▼            ▼
        ┌──────────┐  ┌──────────┐  ┌─────────────┐
        │ PHP-FPM  │  │  Reverb  │  │ FastAPI (AI)│
        │  (app)   │  │  :8080   │  │   :8001     │
        └────┬─────┘  └────┬─────┘  └──────┬──────┘
             │             │               │
             ├─────────────┴───────────────┤
             ▼                           ▼
        ┌─────────┐   ┌──────────┐   ┌──────────┐
        │  MySQL  │   │  Redis   │   │  Storage │
        │  :3306  │   │  :6379   │   │  (S3/disk)│
        └─────────┘   └──────────┘   └──────────┘
```

### 1.3 Kiểm tra sức khoẻ trước khi triển khai

```bash
# Liveness (tiến trình còn sống)
curl -fsS https://<domain>/ops/livez

# Readiness (sẵn sàng nhận traffic)
curl -fsS https://<domain>/ops/readyz

# Health check đầy đủ
curl -fsS https://<domain>/ops/healthz | jq

# Chỉ số vận hành (Prometheus)
curl -fsS -H 'Accept: text/plain' https://<domain>/ops/metrics
```

| Endpoint | Ý nghĩa | HTTP khi lỗi |
|---|---|---|
| `/ops/livez` | Tiến trình còn sống — **không** gọi DB/Redis | luôn 200 |
| `/ops/readyz` | DB + cache sẵn sàng | 503 |
| `/ops/healthz` | DB, cache, queue, disk, AI service | 503 |
| `/ops/metrics` | Số liệu vận hành | luôn 200 |

> ⚠️ **Không** dùng `/ops/livez` làm readiness probe. Nếu DB chậm, orchestrator sẽ
> restart toàn bộ pod — làm sự cố lan rộng hơn.

---

## 2. Triển khai phiên bản mới

### 2.1 Quy trình chuẩn (zero-downtime)

```bash
cd /var/www/attendance

# 1. Kích hoạt chế độ bảo trì (chỉ hiện thông báo, không chặn traffic)
php artisan down --render="errors::503" --retry=60

# 2. Sao lưu trước khi thay đổi schema
bash scripts/backup.sh --label=pre-deploy

# 3. Kéo mã nguồn mới
git pull origin main
composer install --no-dev --optimize-autoloader
npm ci && npm run build   # nếu có thay đổi frontend

# 4. Áp dụng migration
php artisan migrate --force

# 5. Xóa cache
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 6. Khởi động lại worker & scheduler
php artisan queue:restart
sudo supervisorctl restart attendance-scheduler

# 7. Kiểm tra sức khoẻ
curl -fsS https://<domain>/ops/readyz || exit 1

# 8. Bật lại
php artisan up
```

### 2.2 Triển khai không gián đoạn (rolling)

Khi không thể gián đoạn (giờ cao điểm), dùng rolling deploy với load balancer:

1. Dựng instance mới (image/tag mới) ở port khác.
2. Chờ `/ops/readyz` trả `status: ok`.
3. Chuyển 10% traffic → theo dõi `/ops/metrics` 5 phút → tăng dần 25% → 50% → 100%.
4. Giữ instance cũ trong 30 phút để rollback nhanh.

### 2.3 Migration không tương thích ngược

Migration phải theo nguyên tắc **mở rộng–thu hẹp (expand–contract)**:

| Bước | Hành động | An toàn với code cũ? |
|---|---|---|
| 1 | Thêm cột mới (nullable) | ✅ |
| 2 | Viết code ghi cả cột cũ & cột mới | ✅ |
| 3 | Backfill dữ liệu cũ | ✅ |
| 4 | Chuyển code chỉ đọc cột mới | ✅ |
| 5 | Xóa cột cũ (ở đợt deploy sau) | ✅ |

> ❌ **Không bao giờ** `dropColumn` hoặc `renameColumn` trong cùng đợt deploy với
> thay đổi code — sẽ gây lỗi "column not found" trên các instance cũ.

---

## 3. Rollback

### 3.1 Rollback code (không đổi schema)

```bash
cd /var/www/attendance

git checkout <tag-or-sha-trước>
composer install --no-dev --optimize-autoloader
php artisan optimize:clear
php artisan queue:restart
sudo supervisorctl restart attendance-scheduler
php artisan up
```

### 3.2 Rollback có migration

```bash
# 1. Kiểm tra migration nào đã chạy
php artisan migrate:status

# 2. Rollback từng bước (mỗi bước là 1 migration)
php artisan migrate:rollback --step=1

# 3. Nếu migration đã xóa dữ liệu → KHÔNG rollback schema
#    mà phục hồi dữ liệu từ backup (xem mục 5)
```

### 3.3 Bảng quyết định rollback

| Tình huống | Hành động |
|---|---|
| Lỗi 5xx tăng > 1% sau deploy | Rollback ngay |
| `readyz` trả 503 | Rollback ngay |
| Migration lỗi giữa chừng | Rollback code + `migrate:rollback` |
| Migration đã xóa dữ liệu | Phục hồi từ backup, **không** rollback schema |
| Chỉ lỗi frontend (asset) | `npm ci && npm run build` lại, không rollback |

### 3.4 Nguồn dự phòng

| Thành phần | Dự phòng | Cấu hình |
|---|---|---|
| MySQL | Replica đọc + backup định kỳ | `scripts/backup.sh` |
| Redis | Persistence AOF (`appendonly yes`) | `redis.conf` |
| Storage (file) | Đồng bộ S3 / rsync sang máy thứ hai | `scripts/backup.sh --include-storage` |
| AI service | Chạy 2 instance, health check tự chuyển | `docker-compose.yml` |

---

## 4. Sao lưu tự động

### 4.1 Chiến lược

| Dữ liệu | Tần suất | Giữ lại | Ghi chú |
|---|---|---|---|
| MySQL (toàn bộ) | Hằng ngày 02:30 | 30 ngày | `mysqldump --single-transaction` |
| MySQL (toàn bộ) | Hằng tuần (Chủ nhật 03:00) | 12 tuần | Bản full để khôi phục sâu |
| Storage (bằng chứng, logo, export) | Hằng ngày 03:30 | 90 ngày | `rsync`/S3 sync |
| Cấu hình `.env` | Mỗi lần deploy | 12 bản | Kho lưu trữ riêng, mã hóa |
| Redis | Không cần backup | — | Chỉ chứa cache & counter, dựng lại được |

> 🔐 **Bắt buộc**: file backup phải được **mã hóa** (GPG) và lưu ở **nơi khác**
> với máy chủ ứng dụng. RPO mục tiêu: **24h**; RTO mục tiêu: **2 giờ**.

### 4.2 Script sao lưu

Tạo file `scripts/backup.sh`:

```bash
#!/usr/bin/env bash
# Sao lưu Smart Attendance.
# Dùng: bash scripts/backup.sh [--label=manual] [--include-storage]
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/attendance}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/smart-attendance}"
LABEL="${1#--label=}"
INCLUDE_STORAGE="${2#--include-storage=}"
STAMP="$(date +%Y%m%d-%H%M%S)"
WORK_DIR="${BACKUP_DIR}/work-${STAMP}"

mkdir -p "${BACKUP_DIR}" "${WORK_DIR}"
cd "${APP_DIR}"

# --- 1. Dump cơ sở dữ liệu -----------------------------------------------
DB_NAME="${DB_DATABASE:-smart_attendance}"
DB_USER="${DB_USERNAME:-root}"
DB_PASS="${DB_PASSWORD:-}"
DB_HOST="${DB_HOST:-127.0.0.1}"

echo "[$(date)] Đang dump MySQL '${DB_NAME}'..."
mysqldump \
  --host="${DB_HOST}" \
  --user="${DB_USER}" \
  --password="${DB_PASS}" \
  --single-transaction \
  --quick \
  --routines \
  --triggers \
  --events \
  --default-character-set=utf8mb4 \
  "${DB_NAME}" | gzip -9 > "${WORK_DIR}/database.sql.gz"

# Ghi lại checksum để kiểm tra toàn vẹn khi khôi phục.
sha256sum "${WORK_DIR}/database.sql.gz" > "${WORK_DIR}/database.sql.gz.sha256"

# --- 2. File lưu trữ ----------------------------------------------------
if [[ "${INCLUDE_STORAGE}" == "true" ]]; then
  echo "[$(date)] Đang sao lưu storage..."
  tar -czf "${WORK_DIR}/storage.tar.gz" \
    --exclude='framework/cache/*' \
    --exclude='logs/*' \
    storage/app storage/app/private 2>/dev/null || true
fi

# --- 3. Cấu hình môi trường (mã hóa) ------------------------------------
if [[ -f .env ]]; then
  cp .env "${WORK_DIR}/env.backup"
fi

# --- 4. Nén & mã hóa ------------------------------------------------------
ARCHIVE="${BACKUP_DIR}/backup-${STAMP}-${LABEL:-auto}.tar.gz"
tar -czf "${ARCHIVE}" -C "${WORK_DIR}" .
rm -rf "${WORK_DIR}"

if [[ -n "${BACKUP_GPG_RECIPIENT:-}" ]]; then
  echo "[$(date)] Đang mã hóa bằng GPG..."
  gpg --batch --yes --encrypt \
      --recipient "${BACKUP_GPG_RECIPIENT}" \
      --output "${ARCHIVE}.gpg" "${ARCHIVE}"
  rm -f "${ARCHIVE}"
  ARCHIVE="${ARCHIVE}.gpg"
fi

echo "[$(date)] Sao lưu hoàn tất: ${ARCHIVE}"
echo "${ARCHIVE}"
```

### 4.3 Cài đặt cron

```cron
# /etc/cron.d/smart-attendance
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/sbin:/bin:/usr/sbin:/usr/bin

# Sao lưu DB hằng ngày 02:30
30 2 * * *  root  /var/www/attendance/scripts/backup.sh --label=daily >> /var/log/sap-backup.log 2>&1

# Sao lưu DB + storage hằng tuần (Chủ nhật 03:00)
0 3 * * 0  root  /var/www/attendance/scripts/backup.sh --label=weekly --include-storage=true >> /var/log/sap-backup.log 2>&1

# Dọn backup cũ hơn 30 ngày
0 4 * * *  root  find /var/backups/smart-attendance -name 'backup-*.tar.gz*' -mtime +30 -delete >> /var/log/sap-backup.log 2>&1
```

### 4.4 Kiểm tra sao lưu (BẮT BUỘC hằng tuần)

```bash
# 1. File backup mới nhất còn tồn tại & giải nén được
LATEST=$(ls -t /var/backups/smart-attendance/backup-*.tar.gz* | head -1)
gpg --decrypt "${LATEST}" 2>/dev/null | tar -tzf - | head -20

# 2. Checksum khớp
sha256sum -c database.sql.gz.sha256

# 3. Khôi phục thử vào DB tạm
gunzip < database.sql.gz | mysql -u root -p smart_attendance_restore_test
mysql -u root -p -e "SELECT COUNT(*) FROM smart_attendance_restore_test.attendance_records;"
```

> ⚠️ Một bản sao lưu **chưa được khôi phục thử** KHÔNG được coi là bản sao lưu hợp lệ.

---

## 5. Khôi phục từ sao lưu

> ⚠️ **Dừng dịch vụ trước khi khôi phục** để tránh ghi dữ liệu mới đè lên dữ liệu cũ.

```bash
cd /var/www/attendance

# 1. Bật chế độ bảo trì
php artisan down --render="errors::503" --retry=60

# 2. Giải mã & giải nén
BACKUP=/var/backups/smart-attendance/backup-YYYYmmdd-HHMMSS-daily.tar.gz
mkdir -p /tmp/sap-restore
gpg --decrypt "${BACKUP}" | tar -xzf - -C /tmp/sap-restore

# 3. Kiểm tra checksum
cd /tmp/sap-restore && sha256sum -c database.sql.gz.sha256

# 4. Tạo DB mới & phục hồi
mysql -u root -p -e "DROP DATABASE IF EXISTS smart_attendance; CREATE DATABASE smart_attendance CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
gunzip < database.sql.gz | mysql -u root -p smart_attendance

# 5. Phục hồi storage (nếu có)
tar -xzf storage.tar.gz -C /var/www/attendance

# 6. Xóa cache & khởi động lại
php artisan optimize:clear
php artisan queue:restart
sudo supervisorctl restart attendance-scheduler

# 7. Kiểm tra
curl -fsS https://<domain>/ops/readyz
php artisan up
```

### 5.1 Khôi phục một tổ chức cụ thể

Khi chỉ một tổ chức bị mất dữ liệu (sự cố cục bộ), **không** khôi phục toàn bộ:

```sql
-- Trên bản backup, trích dữ liệu của tổ chức bị lỗi
CREATE DATABASE sap_partial;
mysql sap_partial < database.sql.gz

-- Trong DB chính, khoanh vùng tổ chức lỗi
RENAME TABLE attendance_records TO attendance_records_broken;
```

> Cách an toàn nhất: khôi phục toàn bộ vào DB tạm, rồi chép bảng `organization_members`,
> `attendance_sessions`, `attendance_records` của tổ chức lỗi sang DB chính.

---

## 6. Ứng cứu sự cố

### 6.1 Quy trình chuẩn

```
1. PHÁT HIỆN  →  /ops/healthz, /ops/metrics, cảnh báo monitoring
2. ĐÁNH GIÁ   →  Phạm vi? Bao nhiêu tổ chức bị ảnh hưởng?
3. KHỐNG CHẾ →  Tắt nguồn lỗi / rollback / hạn chế lưu lượng
4. KHÔI PHỤC →  Sửa lỗi, xác minh bằng /ops/readyz
5. GHI NHẬN  →  Báo cáo sự cố (mục 6.7)
```

### 6.2 Sơ đồ phân loại

```
                    ┌─ Lỗi 5xx tăng vọt?
                    │
        ┌───────────┴───────────┐
        │ CÓ                    │ KHÔNG
        ▼                       ▼
  Ứng cứu sự cố          Báo cáo sự cố
  (mục 6.3-6.6)          (mục 6.7)
```

### 6.3 Triệu chứng: Ứng dụng trả 500

```bash
# 1. Xem log ứng dụng
tail -n 200 storage/logs/laravel.log

# 2. Kiểm tra PHP error log
tail -n 100 /var/log/php-fpm/error.log

# 3. Kiểm tra quota / tenant
php artisan tinker
>>> Organization::query()->where('status','suspended')->count();
>>> \App\Models\Subscription::query()->where('status','active')->where('ends_at','<',now())->count();
```

| Nguyên nhân | Xử lý |
|---|---|
| Migration chưa chạy | `php artisan migrate --force` |
| Cache cũ | `php artisan optimize:clear` |
| Hết dung lượng đĩa | `df -h` → dọn `storage/logs`, cache cũ |
| OOM | Tăng `memory_limit` PHP, giảm `max_children` FPM |

### 6.4 Triệu chứng: `/ops/readyz` trả 503

```bash
# 1. Kiểm tra MySQL
mysqladmin -u root -p ping
mysql -u root -p -e "SHOW PROCESSLIST;"     # xem query đang treo
mysql -u root -p -e "SHOW FULL PROCESSLIST;" | grep -i locked

# 2. Kiểm tra Redis
redis-cli ping
redis-cli info memory | grep used_memory_human
```

| Nguyên nhân | Xử lý |
|---|---|
| MySQL hết kết nối | Tăng `max_connections`, kiểm tra connection leak |
| Query chậm | `SHOW FULL PROCESSLIST` → `KILL <id>` query tắc |
| Redis down | `systemctl restart redis-server` (nonce QR fallback về DB) |
| Cache store lỗi | `php artisan config:clear` rồi `config:cache` lại |

### 6.5 Triệu chứng: Điểm danh QR thất bại

| Kiểm tra | Lệnh | Kỳ vọng |
|---|---|---|
| Redis có chạy | `redis-cli ping` | `PONG` |
| TTL QR | xem `config('attendance.qr.ttl_seconds')` | 30s |
| Đồng hồ server | `date` | đúng múi giờ (giờ VN = UTC+7) |
| Nonce đã dùng | `redis-cli keys 'attendance:qr:nonce:used:*'` | có token cũ |

> **Lệch múi giờ** là nguyên nhân phổ biến nhất — token QR dùng Unix timestamp
> để kiểm tra hạn, lệch vài phút là token bị coi là hết hạn.

```bash
# Đồng bộ thời gian
sudo timedatectl set-timezone Asia/Ho_Chi_Minh
sudo timedatectl set-ntp true
```

### 6.6 Triệu chứng: Realtime không hoạt động

```bash
# 1. Reverb có chạy?
php artisan reverb:start --debug   # hoặc kiểm tra process
ps aux | grep reverb

# 2. Cấu hình broadcast
php artisan tinker
>>> config('broadcasting.default');   # phải là 'reverb'
>>> config('broadcasting.connections.reverb.options.host');

# 3. Kiểm tra kết nối WebSocket từ trình duyệt (DevTools → Network → WS)
```

| Nguyên nhân | Xử lý |
|---|---|
| Reverb chết | `supervisorctl restart attendance-reverb` |
| `BROADCAST_CONNECTION` sai | Đặt `reverb` trong `.env`, `config:clear` |
| Reverse proxy chặn WebSocket | Thêm `proxy_set_header Upgrade $http_upgrade;` trong Nginx |
| CORS sai | Kiểm tra `config/reverb.php` `allowed_origins` |

### 6.7 Báo cáo sự cố

Mỗi sự cố P1/P2 cần bản báo cáo gồm:

```markdown
## Sự cố #[ID] — [Tiêu đề ngắn]

- **Mức độ**: P0 (mất toàn hệ thống) / P1 / P2 / P3
- **Phát hiện lúc**: YYYY-MM-DD HH:MM (UTC+7)
- **Khắc phục lúc**: YYYY-MM-DD HH:MM
- **Thời gian gián đoạn**: XX phút
- **Tổ chức bị ảnh hưởng**: N / tổng
- **Triệu chứng**: mô tả quan sát được
- **Nguyên nhân gốc**: phân tích nguyên nhân
- **Xử lý tạm thời**: các bước đã làm để khôi phục
- **Khắc phục vĩnh viễn**: thay đổi mã / cấu hình
- **Bài học**: điều gì cần cải thiện (monitoring, test, quy trình)
```

---

## 7. Bảo trì định kỳ

| Tần suất | Việc | Cách thực hiện |
|---|---|---|
| Hằng ngày 02:00 | Cảnh báo hết hạn + khoá tổ chức quá hạn | `ProcessSubscriptionExpiryJob` (tự động) |
| Hằng ngày 03:00 | Dọn ảnh sinh trắc học, cắt log, đối soát counter | `RunMaintenanceJob` (tự động) |
| Hằng ngày 03:00 | Dọn dữ liệu điểm danh cũ hơn 1 năm | `purge-old-attendance` (tự động) |
| Hằng ngày 02:30 | Sao lưu cơ sở dữ liệu | cron `scripts/backup.sh` |
| Mỗi 5 phút | Đồng bộ bộ đếm hạn mức về DB | `AggregateQuotaCounters` (tự động) |
| Hằng tuần | **Khôi phục thử** từ backup | xem mục 4.4 |
| Hằng tháng | `php artisan optimize:clear` + `migrate:status` | thủ công |
| Hằng quý | Rà soát quyền & tài khoản không hoạt động | thủ công |

### 7.1 Kiểm tra tự động hoá

```bash
# Scheduler có đang chạy?
ps aux | grep 'schedule:work'

# Danh sách tác vụ đã lên lịch
php artisan schedule:list

# Worker queue
ps aux | grep 'queue:work'
php artisan queue:failed
```

Nếu `schedule:work` chết, các job bảo trì sẽ không chạy → dữ liệu phình to,
bộ đếm hạn mức lệch. Luôn cấu hình `supervisor` để tự khởi động lại:

```ini
[program:attendance-scheduler]
command=php /var/www/attendance/artisan schedule:work
autostart=true
autorestart=true
user=www-data
stdout_logfile=/var/log/sap-scheduler.log
stderr_logfile=/var/log/sap-scheduler.err
```

---

## 8. Cấu hình môi trường

### 8.1 Biến bắt buộc

```dotenv
APP_NAME="Smart Attendance"
APP_ENV=production
APP_KEY=base64:<32-byte-random>
APP_DEBUG=false
APP_URL=https://attendance.example.vn

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=smart_attendance
DB_USERNAME=sap_user
DB_PASSWORD=<strong-password>

CACHE_STORE=redis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379

QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
BROADCAST_CONNECTION=reverb

REVERB_APP_ID=sap-prod
REVERB_APP_KEY=<random>
REVERB_APP_SECRET=<random>
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http

AI_SERVICE_URL=http://127.0.0.1:8001
AI_SERVICE_TOKEN=<shared-secret>

MAIL_MAILER=smtp
MAIL_HOST=smtp.example.vn
MAIL_USERNAME=<smtp-user>
MAIL_PASSWORD=<smtp-password>
MAIL_FROM_ADDRESS="no-reply@example.vn"

TENANT_HEADER=X-Organization
TENANT_CROSS_STATUS=404

# Sao lưu
BACKUP_DIR=/var/backups/smart-attendance
BACKUP_GPG_RECIPIENT=ops@example.vn
```

### 8.2 Kiểm tra sau khi đổi cấu hình

```bash
php artisan config:clear
php artisan config:cache
php artisan about          # xem lại cấu hình đã cache
php artisan ops:health     # hoặc gọi /ops/healthz
```

### 8.3 Danh sách kiểm tra bảo mật trước khi go-live

- [ ] `APP_DEBUG=false`
- [ ] `APP_KEY` đã sinh mới (không dùng key mẫu)
- [ ] Tài khoản Super Admin mẫu đã đổi mật khẩu
- [ ] Tài khoản demo / seed đã xóa (`php artisan db:seed --class=DemoDataSeeder` chỉ chạy ở môi trường dev)
- [ ] HTTPS bắt buộc (HTTP → HTTPS redirect)
- [ ] HSTS đã bật
- [ ] CSP không có `unsafe-eval` trong production
- [ ] Rate limit đang hoạt động (`php artisan tinker` → `RateLimiter::limiter('login')`)
- [ ] IP whitelist của tổ chức đã cấu hình
- [ ] MFA bắt buộc cho tài khoản quản trị
- [ ] File backup được mã hóa & lưu ngoài máy chủ ứng dụng
- [ ] Đã khôi phục thử backup thành công ít nhất 1 lần

---

## 9. Liên hệ

| Vai trò | Trách nhiệm |
|---|---|
| Kỹ thuật viên vận hành | Triển khai, backup, khôi phục, ứng cứu sự cố |
| Super Admin | Duyệt tổ chức, quản lý gói dịch vụ, theo dõi dashboard vận hành |
| Quản trị viên tổ chức | Cấu hình bảo mật, nhân sự, nhật ký hoạt động |

Xem thêm: [`production-readiness.md`](production-readiness.md) ·
[`uat-checklist.md`](uat-checklist.md) · [`threat-model.md`](threat-model.md)
