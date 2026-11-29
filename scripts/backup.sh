#!/usr/bin/env bash
#
# Sao lưu Smart Attendance (GĐ9-9.5 / 9.8).
#
# Dùng:
#   bash scripts/backup.sh --label=daily
#   bash scripts/backup.sh --label=manual --include-storage=true
#
# Biến môi trường dùng:
#   APP_DIR            thư mục ứng dụng (mặc định /var/www/attendance)
#   BACKUP_DIR         thư mục lưu backup (mặc định /var/backups/smart-attendance)
#   BACKUP_GPG_RECIPIENT  email nhận GPG để mã hóa (nếu để trống thì không mã hóa)
#   DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD

set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/attendance}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/smart-attendance}"
LABEL="auto"
INCLUDE_STORAGE="false"

for arg in "$@"; do
  case "${arg}" in
    --label=*)       LABEL="${arg#*=}" ;;
    --include-storage=*) INCLUDE_STORAGE="${arg#*=}" ;;
    *) echo "Tham số không hợp lệ: ${arg}" >&2; exit 2 ;;
  esac
done

STAMP="$(date +%Y%m%d-%H%M%S)"
WORK_DIR="${BACKUP_DIR}/work-${STAMP}"

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_NAME="${DB_DATABASE:-smart_attendance}"
DB_USER="${DB_USERNAME:-root}"
DB_PASS="${DB_PASSWORD:-}"

log() { echo "[$(date '+%Y-%m-%d %H:%M:%S')] $*"; }

mkdir -p "${BACKUP_DIR}" "${WORK_DIR}"
cd "${APP_DIR}"

# --- 1. Cơ sở dữ liệu ------------------------------------------------------
log "Đang dump MySQL '${DB_NAME}'..."

MYSQL_ARGS=(--host="${DB_HOST}" --port="${DB_PORT}" --user="${DB_USER}")
if [[ -n "${DB_PASS}" ]]; then
  MYSQL_ARGS+=(--password="${DB_PASS}")
fi

mysqldump "${MYSQL_ARGS[@]}" \
  --single-transaction \
  --quick \
  --routines \
  --triggers \
  --events \
  --default-character-set=utf8mb4 \
  "${DB_NAME}" | gzip -9 > "${WORK_DIR}/database.sql.gz"

sha256sum "${WORK_DIR}/database.sql.gz" > "${WORK_DIR}/database.sql.gz.sha256"

log "Dump xong ($(du -h "${WORK_DIR}/database.sql.gz" | cut -f1))."

# --- 2. File lưu trữ --------------------------------------------------------
if [[ "${INCLUDE_STORAGE}" == "true" ]]; then
  log "Đang sao lưu storage..."
  tar -czf "${WORK_DIR}/storage.tar.gz" \
    --exclude='framework/cache/*' \
    --exclude='framework/sessions/*' \
    --exclude='framework/views/*' \
    --exclude='logs/*' \
    storage/app 2>/dev/null || true
fi

# --- 3. Cấu hình môi trường -------------------------------------------------
if [[ -f .env ]]; then
  cp .env "${WORK_DIR}/env.backup"
  chmod 600 "${WORK_DIR}/env.backup"
fi

# --- 4. Đóng gói & mã hóa ----------------------------------------------------
ARCHIVE="${BACKUP_DIR}/backup-${STAMP}-${LABEL}.tar.gz"

tar -czf "${ARCHIVE}" -C "${WORK_DIR}" .
rm -rf "${WORK_DIR}"

if [[ -n "${BACKUP_GPG_RECIPIENT:-}" ]]; then
  log "Đang mã hóa bằng GPG (${BACKUP_GPG_RECIPIENT})..."
  gpg --batch --yes --encrypt \
      --recipient "${BACKUP_GPG_RECIPIENT}" \
      --output "${ARCHIVE}.gpg" "${ARCHIVE}"
  rm -f "${ARCHIVE}"
  ARCHIVE="${ARCHIVE}.gpg"
fi

log "Sao lưu hoàn tất: ${ARCHIVE}"
log "Kích thước: $(du -h "${ARCHIVE}" | cut -f1)"
echo "${ARCHIVE}"
