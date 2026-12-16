#!/usr/bin/env bash
# ==============================================================================
# PMI HUMAS AI OFFICE — Ubuntu 24.04 + aaPanel Server Setup Script
# Usage: sudo bash deploy/setup_ubuntu_aapanel.sh
# ==============================================================================
set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
echo "=== PMI HUMAS AI OFFICE — SERVER SETUP (${APP_DIR}) ==="

# 1. Check PHP 8.2+
if ! command -v php >/dev/null 2>&1; then
  echo "[ERROR] PHP CLI tidak ditemukan. Pastikan PHP 8.2+ sudah terpasang di aaPanel."
  exit 1
fi
php -v | head -n 1

# 2. Check required PHP extensions
REQUIRED_EXTS=(pdo_mysql curl gd mbstring fileinfo openssl zip xml)
MISSING=()
for ext in "${REQUIRED_EXTS[@]}"; do
  if ! php -m | grep -iq "^${ext}$"; then
    MISSING+=("${ext}")
  fi
done
if [ ${#MISSING[@]} -gt 0 ]; then
  echo "[WARNING] Ekstensi PHP berikut belum aktif: ${MISSING[*]}"
  echo "          Aktifkan melalui aaPanel -> App Store -> PHP -> Install Extensions."
else
  echo "[OK] Seluruh ekstensi PHP wajib sudah aktif."
fi

# 3. Install optional PDF & OCR utilities (Ubuntu)
if command -v apt-get >/dev/null 2>&1; then
  echo "[INFO] Memasang poppler-utils & tesseract-ocr (Bahasa Indonesia + Inggris)..."
  apt-get update -qq
  apt-get install -y -qq poppler-utils tesseract-ocr tesseract-ocr-ind || true
fi

# 4. Prepare .env if missing
if [ ! -f "${APP_DIR}/.env" ]; then
  cp "${APP_DIR}/.env.example" "${APP_DIR}/.env"
  APP_KEY="$(openssl rand -hex 32)"
  AI_KEY="$(openssl rand -hex 16)"
  WEBHOOK_SECRET="$(openssl rand -hex 20)"
  sed -i "s|^APP_URL=.*|APP_URL=https://virtualoffice.pmi-jateng.or.id|" "${APP_DIR}/.env"
  sed -i "s|^APP_ENV=.*|APP_ENV=production|" "${APP_DIR}/.env"
  sed -i "s|^APP_DEBUG=.*|APP_DEBUG=false|" "${APP_DIR}/.env"
  sed -i "s|^SESSION_SECURE=.*|SESSION_SECURE=true|" "${APP_DIR}/.env"
  sed -i "s|^APP_KEY=.*|APP_KEY=${APP_KEY}|" "${APP_DIR}/.env"
  sed -i "s|^AI_ENCRYPTION_KEY=.*|AI_ENCRYPTION_KEY=${AI_KEY}|" "${APP_DIR}/.env"
  sed -i "s|^N8N_WEBHOOK_SECRET=.*|N8N_WEBHOOK_SECRET=${WEBHOOK_SECRET}|" "${APP_DIR}/.env"
  echo "[OK] File .env produksi berhasil dibuat dengan kunci acak aman."
  echo "[ACTION] Edit ${APP_DIR}/.env untuk mengisi DB_DATABASE, DB_USERNAME, DB_PASSWORD, dan APP_URL."
else
  echo "[OK] File .env sudah ada."
fi

# 5. Set folder ownership & permissions for aaPanel (www:www)
mkdir -p "${APP_DIR}/storage"/{documents,media,logs,cache,backups} "${APP_DIR}/public/uploads"
if id "www" >/dev/null 2>&1; then
  chown -R www:www "${APP_DIR}/storage" "${APP_DIR}/public/uploads"
fi
chmod -R 755 "${APP_DIR}/storage" "${APP_DIR}/public/uploads"
chmod 600 "${APP_DIR}/.env"
echo "[OK] Permission direktori storage, uploads, dan .env sudah diamankan."

echo ""
echo "=== LANGKAH SELANJUTNYA DI AAPANEL ==="
echo "1. Edit ${APP_DIR}/.env sesuai kredensial MariaDB aaPanel Anda."
echo "2. Jalankan migrasi database: php ${APP_DIR}/scripts/install.php"
echo "3. Di aaPanel Website -> Site Directory -> set Running Directory ke: /public"
echo "4. Salin isi deploy/nginx-aapanel.conf ke Website -> URL Rewrite, lalu aktifkan SSL."
echo "5. Tambahkan 2 Cron Job di aaPanel:"
echo "   - Tiap Jam : php ${APP_DIR}/cron/deadline_reminder.php"
echo "   - Tiap 2 Jam: php ${APP_DIR}/cron/media_monitor_fetch.php"
