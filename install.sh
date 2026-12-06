#!/bin/bash
# =========================================================================
# dsBilling + GenieACS Auto Installer (Fresh VPS Ubuntu 22.04 / 24.04 LTS)
# =========================================================================
# Jalankan hanya pada server Ubuntu baru/kosong dari dalam direktori proyek.

set -e

if [ "$EUID" -ne 0 ]; then
  echo "[-] Gagal: Silakan jalankan script ini sebagai root (Gunakan: sudo bash install.sh)"
  exit 1
fi

if [ ! -f "artisan" ]; then
  echo "[-] Gagal: Jalankan skrip ini dari dalam folder root dsBilling (yang berisi file artisan)."
  exit 1
fi

PROJECT_DIR="$PWD"
CODENAME=$(. /etc/os-release && echo "${VERSION_CODENAME:-jammy}")

echo "[1/7] Memperbarui Sistem & Menyiapkan Repositori (Ubuntu: $CODENAME)..."
export DEBIAN_FRONTEND=noninteractive
apt-get update -y && apt-get upgrade -y
apt-get install -y software-properties-common curl zip unzip git ca-certificates gnupg openssl

# Repositori multiverse (untuk snmp-mibs-downloader) & PHP 8.2
add-apt-repository multiverse -y || true
add-apt-repository ppa:ondrej/php -y

# Repositori Node.js 20 LTS (untuk Frontend Vite & GenieACS)
curl -fsSL https://deb.nodesource.com/setup_20.x | bash -

# Repositori MongoDB sesuai versi Ubuntu (8.0 untuk noble/24.04, 7.0 untuk jammy/22.04)
if [ "$CODENAME" = "noble" ]; then
  MONGO_VER="8.0"
  MONGO_CODENAME="noble"
else
  MONGO_VER="7.0"
  MONGO_CODENAME="jammy"
fi

curl -fsSL "https://www.mongodb.org/static/pgp/server-${MONGO_VER}.asc" | gpg --yes -o "/usr/share/keyrings/mongodb-server-${MONGO_VER}.gpg" --dearmor
echo "deb [ arch=amd64,arm64 signed-by=/usr/share/keyrings/mongodb-server-${MONGO_VER}.gpg ] https://repo.mongodb.org/apt/ubuntu ${MONGO_CODENAME}/mongodb-org/${MONGO_VER} multiverse" | tee "/etc/apt/sources.list.d/mongodb-org-${MONGO_VER}.list"

apt-get update -y

echo "[2/7] Menginstal Nginx, PHP 8.2, MariaDB, Redis, Supervisor, Node.js 20, & MongoDB ${MONGO_VER}..."
apt-get install -y \
  nginx supervisor sqlite3 redis-server mariadb-server \
  php8.2-fpm php8.2-cli php8.2-common \
  php8.2-mysql php8.2-sqlite3 php8.2-redis \
  php8.2-xml php8.2-mbstring php8.2-curl php8.2-zip php8.2-bcmath php8.2-gd php8.2-snmp \
  snmp snmp-mibs-downloader nodejs mongodb-org

# Tuning upload & memory limit PHP-FPM
sed -i 's/^upload_max_filesize = .*/upload_max_filesize = 25M/' /etc/php/8.2/fpm/php.ini
sed -i 's/^post_max_size = .*/post_max_size = 30M/' /etc/php/8.2/fpm/php.ini
sed -i 's/^memory_limit = .*/memory_limit = 512M/' /etc/php/8.2/fpm/php.ini

systemctl enable --now mariadb redis-server nginx php8.2-fpm mongod supervisor

echo "[3/7] Menginstal dan Mengonfigurasi GenieACS..."
npm install -g genieacs@1.2.13

useradd --system --no-create-home --user-group genieacs || true
mkdir -p /opt/genieacs/ext /var/log/genieacs
chown -R genieacs:genieacs /opt/genieacs /var/log/genieacs

for srv in cwmp nbi fs ui; do
cat <<SYS > "/etc/systemd/system/genieacs-${srv}.service"
[Unit]
Description=GenieACS ${srv}
After=network.target mongod.service

[Service]
User=genieacs
EnvironmentFile=/opt/genieacs/genieacs.env
ExecStart=/usr/bin/env genieacs-${srv}
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
SYS
done

if [ ! -f /opt/genieacs/genieacs.env ]; then
  JWT_SECRET=$(openssl rand -hex 32)
  cat <<ENV > /opt/genieacs/genieacs.env
GENIEACS_CWMP_ACCESS_LOG_FILE=/var/log/genieacs/genieacs-cwmp-access.log
GENIEACS_NBI_ACCESS_LOG_FILE=/var/log/genieacs/genieacs-nbi-access.log
GENIEACS_FS_ACCESS_LOG_FILE=/var/log/genieacs/genieacs-fs-access.log
GENIEACS_UI_ACCESS_LOG_FILE=/var/log/genieacs/genieacs-ui-access.log
GENIEACS_DEBUG_FILE=/var/log/genieacs/genieacs-debug.yaml
GENIEACS_EXT_DIR=/opt/genieacs/ext
GENIEACS_UI_JWT_SECRET=${JWT_SECRET}
ENV
fi

systemctl daemon-reload
systemctl enable --now genieacs-cwmp genieacs-nbi genieacs-fs genieacs-ui

echo "[4/7] Menginstal Dependensi dsBilling & Kompilasi Aset..."
if ! command -v composer >/dev/null 2>&1; then
  curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
fi

mkdir -p storage/framework/{sessions,views,cache/data} storage/logs bootstrap/cache database/tenants

if [ ! -f .env ]; then
  cp .env.example .env
fi

export COMPOSER_ALLOW_SUPERUSER=1
composer install --optimize-autoloader --no-dev --no-interaction
if grep -q "^APP_KEY=$" .env; then
  php artisan key:generate --force
fi
php artisan storage:link || true

# Seed Virtual Parameters & Preset default GenieACS bila NBI port 7557 siap
for _i in 1 2 3 4 5; do
  if curl -fsS http://127.0.0.1:7557/ >/dev/null 2>&1; then
    php artisan genieacs:setup-default || true
    break
  fi
  sleep 2
done

npm install
npm run build

chown -R www-data:www-data "$PROJECT_DIR"
chmod -R 775 storage bootstrap/cache database/tenants

echo "[5/7] Mengonfigurasi Nginx (timeout 300s & upload 100M)..."
cat <<NGX > /etc/nginx/sites-available/dsbilling
server {
    listen 80;
    server_name _;
    root ${PROJECT_DIR}/public;

    client_max_body_size 100M;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;

    index index.php index.html;
    charset utf-8;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location ~ \.php$ {
        try_files \$uri =404;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_read_timeout 300;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
NGX

ln -sf /etc/nginx/sites-available/dsbilling /etc/nginx/sites-enabled/dsbilling
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl restart nginx

echo "[6/7] Menyiapkan Supervisor Queue Worker & Cron Scheduler..."
cat <<SUP > /etc/supervisor/conf.d/dsbilling-worker.conf
[program:dsbilling-worker]
process_name=%(program_name)s_%(process_num)02d
command=php ${PROJECT_DIR}/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=${PROJECT_DIR}/storage/logs/worker.log
SUP

supervisorctl reread && supervisorctl update && supervisorctl start dsbilling-worker:* || true

CRON_LINE="* * * * * cd ${PROJECT_DIR} && php artisan schedule:run >> /dev/null 2>&1"
(crontab -u www-data -l 2>/dev/null | grep -v -F "artisan schedule:run" ; echo "$CRON_LINE") | crontab -u www-data -

echo "[7/7] Selesai!"
echo "====================================================================="
echo " Instalasi dasar dsBilling + GenieACS selesai!                       "
echo "                                                                     "
echo " Langkah lanjutan wajib:                                             "
echo " 1. Buat database MariaDB & lengkapi kredensial di ${PROJECT_DIR}/.env"
echo "    (APP_URL, DB_*, REDIS_PASSWORD, RADIUS_SECRET, TRUSTED_PROXIES)  "
echo " 2. Jalankan migrasi, seed & restart worker:                          "
echo "    php artisan migrate --force && php artisan db:seed --force       "
echo "    php artisan optimize:clear && php artisan optimize               "
echo "    supervisorctl restart dsbilling-worker:*                         "
echo " 3. Atur domain di /etc/nginx/sites-available/dsbilling lalu         "
echo "    pasang SSL dengan: sudo certbot --nginx -d domain-anda.com       "
echo " 4. Opsional pasang FreeRADIUS: sudo bash scripts/setup-freeradius.sh"
echo "====================================================================="
