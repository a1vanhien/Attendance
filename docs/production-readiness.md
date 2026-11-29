# Đọc sẵn cho Production — Smart Attendance

> **Giai đoạn 9 (GĐ9-9.8)** · Nginx, TLS, sao lưu tự động, giám sát tập trung & checklist go-live.

Tài liệu này mô tả cấu hình hạ tầng để đưa hệ thống lên production thật.
Quy trình triển khai & ứng cứu sự cố nằm ở [`runbook.md`](runbook.md).

---

## 1. Nginx — reverse proxy

### 1.1 Cấu hình chính

```nginx
# /etc/nginx/sites-available/smart-attendance

# --- Rate limiting zones -----------------------------------------------
limit_req_zone $binary_remote_addr zone=sap_login:10m   rate=10r/m;
limit_req_zone $binary_remote_addr zone=sap_api:10m     rate=120r/m;
limit_req_zone $binary_remote_addr zone=sap_reports:10m rate=60r/m;
limit_req_zone $binary_remote_addr zone=sap_export:10m  rate=10r/m;

# --- WebSocket (Laravel Reverb) ----------------------------------------
map $http_upgrade $connection_upgrade {
    default upgrade;
    ''      close;
}

# --- Redirect HTTP -> HTTPS --------------------------------------------
server {
    listen 80;
    listen [::]:80;
    server_name attendance.example.vn;

    # ACME challenge cho Let's Encrypt
    location ^~ /.well-known/acme-challenge/ {
        root /var/www/html;
    }

    location / {
        return 301 https://$host$request_uri;
    }
}

# --- HTTPS -------------------------------------------------------------
server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name attendance.example.vn;

    root /var/www/attendance/backend/public;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/attendance.example.vn/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/attendance.example.vn/privkey.pem;

    # --- TLS 1.2 + 1.3 only --------------------------------------------
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_prefer_server_ciphers off;
    ssl_ciphers ECDHE-ECDSA-AES128-GCM-SHA256:ECDHE-RSA-AES128-GCM-SHA256:ECDHE-ECDSA-AES256-GCM-SHA384:ECDHE-RSA-AES256-GCM-SHA384:ECDHE-ECDSA-CHACHA20-POLY1305:ECDHE-RSA-CHACHA20-POLY1305;
    ssl_session_cache shared:SSL:10m;
    ssl_session_timeout 1d;
    ssl_session_tickets off;

    # --- Security headers (bổ sung cho CSP của Laravel) ---------------
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Permissions-Policy "geolocation=(self), camera=(self), microphone=()" always;

    client_max_body_size 12M;          # bằng chứng điều chỉnh tối đa 5MB
    client_body_timeout 60s;

    # --- Compression ----------------------------------------------------
    gzip on;
    gzip_vary on;
    gzip_min_length 1024;
    gzip_proxied any;
    gzip_types text/plain text/css application/json application/javascript
               application/xml+rss image/svg+xml;

    # --- Access log ------------------------------------------------------
    access_log /var/log/nginx/sap-access.log combined;
    error_log  /var/log/nginx/sap-error.log warn;

    # --- Health check (không ghi log) -----------------------------------
    location = /ops/livez {
        access_log off;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        include fastcgi_params;
        SCRIPT_FILENAME $document_root/index.php;
    }

    # --- Laravel (public) ------------------------------------------------
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # --- Rate limited endpoints ------------------------------------------
    location = /login {
        limit_req zone=sap_login burst=5 nodelay;
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
    }

    # Trang đăng nhập cổng thành viên — cùng bộ rate limit với /login.
    location = /member/login {
        limit_req zone=sap_login burst=5 nodelay;
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
    }

    location /api/ {
        limit_req zone=sap_api burst=30 nodelay;
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
    }

    location /reports/ {
        limit_req zone=sap_reports burst=15 nodelay;
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
    }

    location /organization/reports/exports {
        limit_req zone=sap_export burst=3 nodelay;
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
    }

    # --- PHP-FPM ----------------------------------------------------------
    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param HTTP_PROXY "";
        fastcgi_read_timeout 300;      # export Excel có thể mất thời gian
        fastcgi_buffers 16 16k;
        fastcgi_buffer_size 32k;
    }

    # --- Chặn file nhạy cảm ---------------------------------------------
    location ~ /\.(?!well-known).* { deny all; }
    location ~* ^/(app|bootstrap|config|database|resources|routes|storage|tests|vendor)/ {
        deny all;
    }

    # --- WebSocket --------------------------------------------------------
    location /app {
        proxy_pass http://127.0.0.1:8080;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection $connection_upgrade;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_read_timeout 60s;
    }

    # --- Static assets ----------------------------------------------------
    location ~* \.(css|js|jpg|jpeg|png|gif|webp|svg|woff2?)$ {
        expires 30d;
        add_header Cache-Control "public, immutable";
        access_log off;
        try_files $uri /index.php?$query_string;
    }
}
```

### 1.2 PHP-FPM

```ini
; /etc/php/8.3/fpm/conf.d/99-smart-attendance.ini
memory_limit = 512M
upload_max_filesize = 12M
post_max_size = 16M
max_execution_time = 300
opcache.enable = 1
opcache.memory_consumption = 256
opcache.max_accelerated_files = 20000
opcache.validate_timestamps = 0      ; production: không reload khi code đổi
```

```ini
; /etc/php/8.3/fpm/pool.d/sap.conf
[sap]
user = www-data
group = www-data
listen = /run/php/php8.3-fpm.sock
listen.owner = www-data
listen.group = www-data
pm = dynamic
pm.max_children = 40
pm.start_servers = 8
pm.min_spare_servers = 4
pm.max_spare_servers = 12
pm.max_requests = 500
```

> `opcache.validate_timestamps = 0` bắt buộc **phải** restart PHP-FPM sau mỗi deploy.

---

## 2. TLS / Let's Encrypt

```bash
# Cài đặt certbot
sudo apt install certbot python3-certbot-nginx

# Cấp chứng thư
sudo certbot --nginx -d attendance.example.vn -d www.attendance.example.vn

# Gia hạn tự động (certbot tự thêm cron, nhưng kiểm tra lại)
sudo systemctl list-timers | grep certbot
sudo certbot renew --dry-run
```

### 2.1 Điểm cần kiểm tra

| Kiểm tra | Kỳ vọng |
|---|---|
| `curl -I https://domain` | `301` từ HTTP, `200` từ HTTPS |
| `openssl s_client -connect domain:443 -tls1_1` | thất bại (TLS 1.1 đã tắt) |
| `openssl s_client -connect domain:443 -tls1_3` | thành công |
| `testssl.sh --full` | không có mức F trở xuống |
| HSTS | `Strict-Transport-Security` có trong header |

---

## 3. Redis — bền vững

```conf
# /etc/redis/redis.conf
appendonly yes
appendfsync everysec
save 900 1
save 300 10
save 60 10000
maxmemory 512mb
maxmemory-policy noeviction     # KHÔNG dùng allkeys-lru: nonce QR & counter phải sống
```

> ⚠️ `maxmemory-policy` **không được** là `allkeys-lru`. Redis đang giữ nonce chống
> phát lại QR và bộ đếm hạn mức — evict chúng sẽ mở lại lỗ hổng.

---

## 4. Supervisor — tiến trình nền

```ini
; /etc/supervisor/conf.d/smart-attendance.conf

[program:attendance-worker]
command=php /var/www/attendance/backend/artisan queue:work redis --sleep=3 --tries=3 --max-time=3600 --timeout=700
directory=/var/www/attendance/backend
autostart=true
autorestart=true
user=www-data
numprocs=3
stopwaitsecs=7200
redirect_stderr=true
stdout_logfile=/var/log/sap-worker.log

[program:attendance-scheduler]
command=php /var/www/attendance/backend/artisan schedule:work
directory=/var/www/attendance/backend
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/log/sap-scheduler.log

[program:attendance-reverb]
command=php /var/www/attendance/backend/artisan reverb:start --host=127.0.0.1 --port=8080
directory=/var/www/attendance/backend
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/log/sap-reverb.log
```

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status
```

---

## 5. Giám sát tập trung

### 5.1 Prometheus + node_exporter

```yaml
# /etc/prometheus/prometheus.yml
scrape_configs:
  - job_name: 'smart-attendance'
    metrics_path: /ops/metrics
    scrape_interval: 30s
    static_configs:
      - targets: ['attendance.example.vn']
    metrics_path: /ops/metrics
    scheme: https
    tls_config:
      insecure_skip_verify: true   # nếu dùng Let's Encrypt, bỏ dòng này

  - job_name: 'node'
    static_configs:
      - targets: ['localhost:9100']
```

### 5.2 Cảnh báo (alert rules)

```yaml
# /etc/prometheus/rules/sap-alerts.yml
groups:
  - name: smart-attendance
    rules:
      - alert: SapServiceDown
        expr: up{job="smart-attendance"} == 0
        for: 2m
        labels: { severity: critical }
        annotations:
          summary: "Smart Attendance không phản hồi"

      - alert: SapHealthDegraded
        expr: sap_status{check="database"} != "ok"
        for: 5m
        labels: { severity: critical }
        annotations:
          summary: "Cơ sở dữ liệu không ổn định"

      - alert: SapDiskFillingUp
        expr: sap_disk_used_percent > 85
        for: 10m
        labels: { severity: warning }
        annotations:
          summary: "Ổ đĩa sắp đầy ({{ $value }}%)"

      - alert: SapQueueBacklog
        expr: sap_queue_pending_jobs > 500
        for: 10m
        labels: { severity: warning }
        annotations:
          summary: "Hàng đợi job tích tụ ({{ $value }} job)"

      - alert: SapFailedLoginsSpike
        expr: increase(sap_security_failed_logins_24h[1h]) > 50
        for: 5m
        labels: { severity: warning }
        annotations:
          summary: "Có thể đang bị tấn công dò mật khẩu"

      - alert: SapBackupMissing
        expr: time() - sap_last_backup_timestamp > 90000
        for: 1h
        labels: { severity: critical }
        annotations:
          summary: "Chưa có bản sao lưu trong 25 giờ"
```

### 5.3 Giám sát tối thiểu (không dùng Prometheus)

Nếu hạ tầng đơn giản, dùng cron + Uptime Kuma/Grafana Cloud:

```bash
# /etc/cron.d/sap-monitor
*/5 * * * * root curl -fsS https://attendance.example.vn/ops/readyz > /dev/null || \
  curl -fsS -X POST https://hooks.slack.com/services/XXX -d '{"text":"Smart Attendance DOWN"}'
```

### 5.4 Log tập trung

```bash
# Filebeat / Vector → Elasticsearch / Loki
# Laravel log tách theo ngày ở GĐ8, gom vào /var/log/sap/
tail -f /var/www/attendance/backend/storage/logs/laravel-$(date +%Y-%m-%d).log
```

---

## 6. Sao lưu tự động

Xem [`runbook.md` mục 4](runbook.md#4-sao-lưu-tự-động) cho script đầy đủ.
Tóm tắt cấu hình:

```cron
# /etc/cron.d/smart-attendance-backup
30 2 * * *   root /var/www/attendance/scripts/backup.sh --label=daily
0  3 * * 0   root /var/www/attendance/scripts/backup.sh --label=weekly --include-storage=true
0  4 * * *   root find /var/backups/smart-attendance -name 'backup-*.tar.gz*' -mtime +30 -delete
```

Đồng bộ lên nơi khác (S3 / NAS):

```bash
aws s3 sync /var/backups/smart-attendance s3://sap-backups/ --storage-class GLACIER
```

---

## 7. Checklist go-live

### 7.1 Môi trường

- [ ] `APP_ENV=production`, `APP_DEBUG=false`
- [ ] `APP_KEY` sinh mới (`php artisan key:generate --force`)
- [ ] `APP_URL` đúng HTTPS
- [ ] `.env` có quyền `600`, thuộc `www-data`, KHÔNG nằm trong git
- [ ] `config:cache` + `route:cache` + `view:cache` đã chạy
- [ ] `storage/` & `bootstrap/cache` writable bởi `www-data`

### 7.2 Cơ sở dữ liệu

- [ ] `php artisan migrate --force` chạy thành công
- [ ] `php artisan migrate:status` — không còn migration `pending`
- [ ] Tài khoản DB không dùng `root` (tạo user riêng, chỉ quyền trên `smart_attendance`)
- [ ] Index quan trọng đã có (xem [`database.md`](database.md))

### 7.3 Bảo mật

- [ ] HTTPS bắt buộc + HTTP redirect
- [ ] HSTS header có trong response
- [ ] CSP không chứa `unsafe-eval`
- [ ] Tài khoản Super Admin mẫu đã đổi mật khẩu
- [ ] Dữ liệu demo (`DemoDataSeeder`) đã xóa khỏi production
- [ ] MFA bắt buộc cho tài khoản quản trị
- [ ] Rate limit Nginx + Laravel đều hoạt động
- [ ] File backup được mã hóa GPG & lưu ngoài máy ứng dụng
- [ ] Đã khôi phục thử backup thành công ≥ 1 lần

### 7.4 Hạ tầng

- [ ] Nginx config đã test (`sudo nginx -t`)
- [ ] PHP-FPM pool đã restart sau khi bật `opcache.validate_timestamps=0`
- [ ] Redis `appendonly yes`, `maxmemory-policy noeviction`
- [ ] Supervisor: worker (3 tiến trình), scheduler, reverb — đều `RUNNING`
- [ ] `php artisan schedule:list` xác nhận các job bảo trì đã lên lịch
- [ ] Certbot renew tự động hoạt động (`--dry-run` thành công)

### 7.5 Giám sát

- [ ] `/ops/livez`, `/ops/readyz`, `/ops/healthz` trả đúng
- [ ] Prometheus scrape được `/ops/metrics`
- [ ] Alert rules đã nạp & test (`promtool check rules`)
- [ ] Kênh cảnh báo (Slack/email/PagerDuty) đã nhận thử

### 7.6 Nghiệp vụ

- [ ] Tổ chức đầu tiên đã đăng ký & được duyệt
- [ ] Gói dịch vụ & hạn mức đã cấu hình
- [ ] Tạo lớp → thêm thành viên → mở phiên → quét QR thử
- [ ] Kiểm tra điểm danh bằng khuôn mặt (AI service kết nối được)
- [ ] Xuất Excel & tải file thử
- [ ] Thông báo email thử (SMTP cấu hình đúng)

---

## 8. Docker (phương án thay thế)

Repo có sẵn `docker/docker-compose.yml` (php / nginx / node / mysql / redis / reverb / ai / queue).

```bash
cd docker
cp .env.example .env
docker compose --profile prod up -d --build

# Health check
docker compose ps
curl -fsS http://localhost:8080/ops/healthz | jq
```

> Ưu tiên triển khai trực tiếp (bare-metal + Nginx + Supervisor) cho production Việt Nam
> vì vận hành quen thuộc & không cần thêm lớp trừu tượng. Docker phù hợp cho
> môi trường staging / CI.

---

## 9. Liên hệ

Xem [`runbook.md`](runbook.md) cho quy trình triển khai, rollback và ứng cứu sự cố.
