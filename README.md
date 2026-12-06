# dsBilling - Enterprise ISP Management System

dsBilling adalah sistem penagihan, CRM, dan *provisioning* komprehensif untuk *Internet Service Provider* (ISP) berskala menengah hingga besar. Sistem ini mengintegrasikan FreeRADIUS (REST API), MikroTik RouterOS API, Auto-Configuration Server (TR-069 via GenieACS), OLT SNMP/Telnet/SSH, serta aplikasi mobile Android (Staff & Customer).

---

## Daftar Isi
1. [Spesifikasi VPS & Jalur Instalasi](#1-spesifikasi-vps--jalur-instalasi)
2. [Instalasi Utama (Manual Ubuntu 22.04 / 24.04 LTS)](#2-instalasi-utama-manual-ubuntu-2204--2404-lts)
3. [Jalur Alternatif: Docker Compose Produksi](#3-jalur-alternatif-docker-compose-produksi)
4. [Panduan Instalasi FreeRADIUS (REST API Mode)](#4-panduan-instalasi-freeradius-rest-api-mode)
5. [Panduan Instalasi GenieACS (TR-069)](#5-panduan-instalasi-genieacs-tr-069)
6. [Panduan Integrasi MikroTik (PPP AAA, Hotspot, & Accounting)](#6-panduan-integrasi-mikrotik-ppp-aaa-hotspot--accounting)
7. [Panduan Akses & Portal Pelanggan](#7-panduan-akses--portal-pelanggan)
8. [Backup, Restore, & Update Aplikasi](#8-backup-restore--update-aplikasi)
9. [Perintah Perawatan & Sinkronisasi Sistem](#9-perintah-perawatan--sinkronisasi-sistem)

---

## 1. Spesifikasi VPS & Jalur Instalasi

### 1.1 Rekomendasi Spesifikasi VPS (Wajib SSD/NVMe)
| Skala ISP | Beban Perkiraan | vCPU | RAM | Storage | Keterangan |
| :--- | :--- | :---: | :---: | :---: | :--- |
| **Minimal** | < 300 pelanggan, 1 tenant | 2 vCPU | 4 GB | 40–50 GB | Wajib swap 2–4 GB bila GenieACS & MongoDB satu VPS. |
| **Direkomendasikan** | 300 – 1.500 pelanggan/ONT | **4 vCPU** | **8 GB** | **80–100 GB** | Ideal untuk Web + MariaDB + Redis + FreeRADIUS + GenieACS + Queue Worker. |
| **Menengah–Besar** | 1.500 – 5.000+ pelanggan/ONT | 8 vCPU | 16 GB | 160+ GB | Atau pisahkan VPS Web/DB/RADIUS dan VPS GenieACS/MongoDB. |

> **Penting:** Pilih **OS polos Ubuntu 22.04 LTS atau Ubuntu 24.04 LTS** (jangan memilih template aplikasi PostgreSQL dari panel VPS karena dsBilling memakai **MariaDB/MySQL** atau **SQLite**).

### 1.2 Memilih Jalur Instalasi
* **Instalasi Manual (Bagian 2 — Direkomendasikan untuk VPS 1 server):** Mendukung mode **MariaDB** maupun **Multi-Tenant SQLite**, termasuk FreeRADIUS & GenieACS di host yang sama.
* **Instalasi Otomatis (`install.sh`):** Hanya untuk **VPS baru/kosong** (fresh server). Menyiapkan Nginx, PHP 8.2, MariaDB, Redis, Node.js 20, MongoDB, GenieACS, aset Vite, Supervisor, dan Cron.
* **Docker Compose (`docker-compose.production.yml` — Bagian 3):** Cocok jika Anda ingin kontainer terisolasi penuh dengan **MySQL/MariaDB + Redis + Nginx TLS** (lihat catatan khusus untuk FreeRADIUS & mode non-SQLite).

---

## 2. Instalasi Utama (Manual Ubuntu 22.04 / 24.04 LTS)

### 2.1 Persiapan Server & Paket Sistem

Login ke VPS via SSH sebagai user dengan akses `sudo`, lalu instal Nginx, PHP **8.2**, Composer, Node.js **20.x**, MariaDB, Redis, Supervisor, dan ekstensi SNMP/SQLite:

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y nginx git unzip curl supervisor sqlite3 redis-server snmp snmp-mibs-downloader ufw

# Instalasi Node.js 20 LTS (Wajib untuk kompilasi Frontend & GenieACS)
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -
sudo apt install -y nodejs

# Instalasi PHP 8.2 dan seluruh ekstensi yang dibutuhkan dsBilling
sudo apt install -y software-properties-common
sudo add-apt-repository ppa:ondrej/php -y
sudo apt update
sudo apt install -y \
  php8.2-fpm php8.2-cli php8.2-common \
  php8.2-mysql php8.2-sqlite3 php8.2-redis \
  php8.2-zip php8.2-gd php8.2-mbstring php8.2-curl php8.2-xml php8.2-bcmath php8.2-snmp

# Instalasi Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

### 2.2 Tuning PHP-FPM & Limit Upload Lapangan
Sesuaikan limit upload untuk foto KTP, bukti bayar, dan foto ODP/ODC di `/etc/php/8.2/fpm/php.ini`:
```bash
sudo sed -i 's/^upload_max_filesize = .*/upload_max_filesize = 25M/' /etc/php/8.2/fpm/php.ini
sudo sed -i 's/^post_max_size = .*/post_max_size = 30M/' /etc/php/8.2/fpm/php.ini
sudo sed -i 's/^memory_limit = .*/memory_limit = 512M/' /etc/php/8.2/fpm/php.ini
```
*(Opsional untuk VPS RAM 8 GB)* Di `/etc/php/8.2/fpm/pool.d/www.conf`, naikkan `pm.max_children` dari default `5` menjadi `20`–`30` agar antrean API Android dan web tetap responsif, lalu `sudo systemctl restart php8.2-fpm`.

### 2.3 Kloning Repositori, Dependensi & Build Aset

```bash
cd /var/www
sudo git clone https://github.com/dhedyds9-ops/dsbBilling.git dsbilling
cd /var/www/dsbilling

# Siapkan direktori Laravel
sudo mkdir -p storage/framework/{sessions,views,cache/data} storage/logs bootstrap/cache database/tenants
sudo chown -R www-data:www-data storage bootstrap/cache database/tenants
sudo chmod -R 775 storage bootstrap/cache database/tenants

# Install library PHP & buat key aplikasi
sudo -u www-data composer install --optimize-autoloader --no-dev --no-interaction
sudo cp .env.example .env
sudo -u www-data php artisan key:generate
sudo -u www-data php artisan storage:link

# Kompilasi aset frontend (Tailwind & Vite)
sudo npm install
sudo npm run build
```

> **Wajib:** `php artisan storage:link` membuat symlink `public/storage` agar logo ISP, foto KTP, bukti pembayaran, dan lampiran tiket dapat diakses melalui web & aplikasi Android.

### 2.4 Penyiapan Database (MariaDB) & Redis

```bash
sudo apt install -y mariadb-server
sudo systemctl enable --now mariadb redis-server

# Buat database & user non-root (ganti PASSWORD_KUAT)
sudo mysql -e "CREATE DATABASE dsbilling_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
sudo mysql -e "CREATE USER 'dsbilling_user'@'localhost' IDENTIFIED BY 'PASSWORD_KUAT';"
sudo mysql -e "GRANT ALL PRIVILEGES ON dsbilling_db.* TO 'dsbilling_user'@'localhost';"
sudo mysql -e "FLUSH PRIVILEGES;"
```

Jika Anda mengaktifkan password di Redis (`/etc/redis/redis.conf` → `requirepass REDIS_PASSWORD_KUAT`), restart Redis (`sudo systemctl restart redis-server`) dan isi `REDIS_PASSWORD` yang sama di `.env`. Jika Redis hanya berjalan lokal di `127.0.0.1` tanpa password, set `REDIS_PASSWORD=null` di `.env`.

### 2.5 Checklist Konfigurasi `.env` Produksi

Edit `/var/www/dsbilling/.env` dan pastikan seluruh variabel wajib berikut sudah terisi benar:

| Variabel `.env` | Nilai Produksi yang Disarankan | Keterangan |
| :--- | :--- | :--- |
| `APP_ENV` | `production` | Wajib `production` agar HTTPS scheme & optimasi aktif. |
| `APP_DEBUG` | `false` | Jangan aktifkan `true` di produksi. |
| `APP_URL` | `https://domain-anda.com` | Gunakan `https://` sesuai domain aktif. |
| `APP_TIMEZONE` | `Asia/Jakarta` | Zona waktu tagihan, log, dan absensi (default di `config/app.php`: `Asia/Jakarta`). |
| `TRUSTED_PROXIES` | `127.0.0.1,::1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16` | Tambahkan rentang IP proxy/CDN (mis. Cloudflare/NPM) jika berada di belakang reverse proxy eksternal agar `X-Forwarded-Proto` & IP klien tepercaya. |
| `DSBILLING_LICENSE_SERVER` / `DSBILLING_LICENSE_KEY` | URL & key lisensi Anda | Diperlukan jika server mengaktifkan validasi lisensi pusat. |
| `DB_CONNECTION` | `mysql` *(atau `sqlite` untuk isolasi file per-tenant)* | Untuk produksi tinggi disarankan `mysql` (MariaDB). |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `dsbilling_db`, `dsbilling_user`, `PASSWORD_KUAT` | Kredensial database utama. |
| `CACHE_STORE`, `SESSION_DRIVER`, `QUEUE_CONNECTION` | `redis` | Sangat disarankan `redis` agar tidak terjadi lock disk/SQLite. |
| `REDIS_PASSWORD` | Password Redis atau `null` | Harus sinkron dengan `/etc/redis/redis.conf`. |
| `SESSION_SECURE_COOKIE` | `true` *(set `false` hanya sebelum pasang SSL)* | Wajib `true` setelah HTTPS aktif. |
| `RADIUS_SECRET` | Secret acak kuat | Dibaca oleh `config/radius.php` untuk komunikasi FreeRADIUS/NAS. |
| `GENIEACS_BASE_URL` | `http://127.0.0.1:7557` | NBI internal GenieACS (jangan ekspos port 7557 ke publik). |
| `GENIEACS_USERNAME` / `GENIEACS_PASSWORD` | Kredensial NBI GenieACS | Harus cocok jika NBI auth diaktifkan. |
| `GENIEACS_WEBHOOK_SECRET` | Token acak kuat | Mengamankan endpoint webhook inform GenieACS. |
| `GENIEACS_CPE_USER` / `GENIEACS_CPE_PASS` | Kredensial Connection Request CWMP | Kredensial default TR-069 untuk ONT/modem. |
| `MSTORE_SYNC_TOKEN` | Token acak kuat *(wajib jika pakai integrasi MStore)* | Endpoint sync karyawan & tarik absensi menolak request bila kosong. |
| `SANCTUM_EXPIRATION` | `43200` *(menit = 30 hari)* | Masa berlaku token aplikasi Android. |

### 2.6 Eksekusi Migrasi, Seed & Optimasi Cache

```bash
cd /var/www/dsbilling

# 1. Migrasi database utama
sudo -u www-data php artisan migrate --force

# 2. Jika sudah memiliki tenant di database/tenants/ atau MySQL tenant:
sudo -u www-data php artisan tenant:migrate

# 3. Seeder awal (role, master data, akun admin) — catat email & password yang muncul
sudo -u www-data php artisan db:seed --force

# 4. Kompilasi cache konfigurasi, route, dan view
sudo -u www-data php artisan optimize:clear
sudo -u www-data php artisan optimize

# 5. Pastikan hak akses tetap milik www-data
sudo chown -R www-data:www-data storage bootstrap/cache database/tenants
sudo chmod -R 775 storage bootstrap/cache database/tenants
```

### 2.7 Konfigurasi Nginx (Web Server) & Reverse Proxy

Konfigurasi Nginx membutuhkan timeout 300 detik untuk sinkronisasi OLT/GenieACS dan limit upload minimal 100 MB. Lihat panduan lengkap untuk 1 server maupun 2 server reverse proxy di:
👉 **[Panduan Lengkap Konfigurasi Nginx & Proxy](docs/NGINX_PROXY_GUIDE.md)**

### 2.8 Setup Queue Worker (Supervisor) & Cron Scheduler

```bash
sudo nano /etc/supervisor/conf.d/dsbilling-worker.conf
```
Isi dengan:
```ini
[program:dsbilling-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/dsbilling/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/dsbilling/storage/logs/worker.log
```
Aktifkan worker & cronjob scheduler (untuk tagihan otomatis, auto-suspend, reaper voucher, dan monitoring):
```bash
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl start dsbilling-worker:*

sudo crontab -u www-data -e
# Tambahkan baris berikut:
* * * * * cd /var/www/dsbilling && php artisan schedule:run >> /dev/null 2>&1
```

### 2.9 Firewall Dasar (UFW) & Smoke Test Pasca-Instalasi

Buka hanya port yang benar-benar diperlukan publik:
```bash
sudo ufw allow 22/tcp       # SSH
sudo ufw allow 80/tcp       # HTTP (Let's Encrypt / Redirect HTTPS)
sudo ufw allow 443/tcp      # HTTPS Web & Mobile API
sudo ufw allow 1812/udp     # FreeRADIUS Auth
sudo ufw allow 1813/udp     # FreeRADIUS Accounting
sudo ufw allow 3799/udp     # FreeRADIUS CoA / Disconnect
sudo ufw allow 7547/tcp     # GenieACS CWMP (TR-069 dari modem/ONT)
sudo ufw enable
```
> **Keamanan:** **Jangan** membuka port `3306` (MariaDB), `6379` (Redis), atau `7557` (GenieACS NBI) ke publik.

**Smoke Test Pasca-Instalasi:**
```bash
# 1. Health check aplikasi & API mobile
curl -i https://domain-anda.com/up
curl -i https://domain-anda.com/api/mobile/version/check

# 2. Pastikan seluruh service aktif
sudo supervisorctl status
sudo systemctl status nginx php8.2-fpm mariadb redis-server --no-pager
```

---

## 3. Jalur Alternatif: Docker Compose Produksi

File [`docker-compose.production.yml`](file:///D:/dsBilling/docker-compose.production.yml) menyiapkan 7 container (`dsb_app`, `dsb_web`, `dsb_queue`, `dsb_scheduler`, `dsb_redis`, `dsb_db`, `dsb_radius`) dengan Nginx terminasi TLS di port `80`/`443`.

**Catatan penting sebelum memilih Docker:**
1. [`docker/Dockerfile`](file:///D:/dsBilling/docker/Dockerfile) hanya menginstal `pdo_mysql` (tanpa ekstensi SQLite), sehingga jalur Docker ditujukan untuk mode **`DB_CONNECTION=mysql`** (bukan SQLite multi-tenant).
2. `dsb_queue` dan `dsb_scheduler` memakai image hasil build `dsb_app` (`dsbilling/app:latest`), jadi jalankan build terlebih dahulu:
   ```bash
   docker compose -f docker-compose.production.yml build dsb_app
   ```
3. Sediakan sertifikat TLS di `./docker/certs/fullchain.pem` dan `./docker/certs/privkey.pem`, serta isi seluruh variabel wajib di `.env` (`DB_*`, `DB_ROOT_PASSWORD`, `REDIS_PASSWORD`, `RADIUS_DB_*`, `RADIUS_SECRET`, `APP_URL`, `TRUSTED_PROXIES`).
4. Service `dsb_radius` merujuk image eksternal `dsbilling/freeradius:latest` (Dockerfile FreeRADIUS tidak disertakan di repo ini). Jika image tersebut belum tersedia di registry lokal Anda, jalankan FreeRADIUS di host menggunakan `scripts/setup-freeradius.sh` (Bagian 4) dengan mengecualikan/menghapus blok `dsb_radius` atau membangun image FreeRADIUS tersendiri.

---

## 4. Panduan Instalasi FreeRADIUS (REST API Mode)

Aplikasi **dsBilling** menggunakan **RADIUS REST API** (`/api/v1/radius/...`) sehingga tidak perlu menanyakan tabel database secara lambat dari FreeRADIUS.

### Metode 1: Instalasi Otomatis (`scripts/setup-freeradius.sh`)
```bash
cd /var/www/dsbilling
sudo bash scripts/setup-freeradius.sh
# Atau tentukan shared secret secara eksplisit:
sudo bash scripts/setup-freeradius.sh "SECRET_RADIUS_KUAT"
```

### Metode 2: Konfigurasi Manual
1. Instal modul:
   ```bash
   sudo apt update && sudo apt install -y freeradius freeradius-rest freeradius-utils
   sudo ln -sf /etc/freeradius/3.0/mods-available/rest /etc/freeradius/3.0/mods-enabled/rest
   ```
2. Konfigurasi `/etc/freeradius/3.0/mods-available/rest`:
   ```text
   rest {
       connect_uri = "http://127.0.0.1/api/v1/radius"

       authenticate {
           uri = "${..connect_uri}/preauth"
           method = 'post'
           body = 'json'
           data = '{"username": "%{User-Name}", "password": "%{User-Password}", "nas_ip_address": "%{NAS-IP-Address}", "nas_name": "%{NAS-Identifier}"}'
       }

       authorize {
           uri = "${..connect_uri}/authorize"
           method = 'post'
           body = 'json'
           data = '{"username": "%{User-Name}", "nas_ip_address": "%{NAS-IP-Address}", "nas_name": "%{NAS-Identifier}"}'
       }

       accounting {
           uri = "${..connect_uri}/accounting"
           method = 'post'
           body = 'json'
           data = '{"username": "%{User-Name}", "status_type": "%{Acct-Status-Type}", "session_id": "%{Acct-Session-Id}", "input_octets": "%{Acct-Input-Octets}", "output_octets": "%{Acct-Output-Octets}", "nas_ip_address": "%{NAS-IP-Address}", "nas_name": "%{NAS-Identifier}"}'
       }
   }
   ```
   > **Penting (Anti-Redirect 301):** Karena `connect_uri` memakai `http://127.0.0.1/...`, pastikan Nginx Anda memiliki server block HTTP lokal (`listen 127.0.0.1:80;`) yang meneruskan `/index.php` langsung **tanpa redirect `301` ke `https://`**. Lihat contohnya di [`docs/NGINX_PROXY_GUIDE.md`](docs/NGINX_PROXY_GUIDE.md).
3. Pada `/etc/freeradius/3.0/sites-available/default`:
   * Masukkan `rest` di dalam blok `authorize { ... }`.
   * Masukkan `Auth-Type rest { rest }` di dalam `authenticate { ... }`.
   * Masukkan `rest` di dalam `accounting { ... }`.
   * Nonaktifkan `filter_username` agar realm seperti `@dsbilling` tidak ditolak:
     ```bash
     sudo sed -i 's/^\s*filter_username/# &/' /etc/freeradius/3.0/sites-available/default
     ```
4. Daftarkan NAS di `/etc/freeradius/3.0/clients.conf` (ganti `SECRET_RADIUS_KUAT` dan persempit `ipaddr` ke IP/subnet VPN router jika memungkinkan), lalu restart `freeradius`:
   ```bash
   sudo freeradius -C -l stdout && sudo systemctl restart freeradius
   ```

---

## 5. Panduan Instalasi GenieACS (TR-069)

> **Catatan Arsitektur Jaringan:** Panduan reverse proxy domain terpisah (`acs.` dan `cwmp.`) tersedia di [`docs/GENIEACS_GUIDE.md`](docs/GENIEACS_GUIDE.md).

### 5.1 Instalasi MongoDB (Sesuai Versi Ubuntu)
* **Untuk Ubuntu 24.04 (`noble`) — MongoDB 8.0:**
  ```bash
  curl -fsSL https://www.mongodb.org/static/pgp/server-8.0.asc | sudo gpg -o /usr/share/keyrings/mongodb-server-8.0.gpg --dearmor
  echo "deb [ arch=amd64,arm64 signed-by=/usr/share/keyrings/mongodb-server-8.0.gpg ] https://repo.mongodb.org/apt/ubuntu noble/mongodb-org/8.0 multiverse" | sudo tee /etc/apt/sources.list.d/mongodb-org-8.0.list
  sudo apt update && sudo apt install -y mongodb-org
  sudo systemctl enable --now mongod
  ```
* **Untuk Ubuntu 22.04 (`jammy`) — MongoDB 7.0:**
  ```bash
  curl -fsSL https://pgp.mongodb.com/server-7.0.asc | sudo gpg -o /usr/share/keyrings/mongodb-server-7.0.gpg --dearmor
  echo "deb [ arch=amd64,arm64 signed-by=/usr/share/keyrings/mongodb-server-7.0.gpg ] https://repo.mongodb.org/apt/ubuntu jammy/mongodb-org/7.0 multiverse" | sudo tee /etc/apt/sources.list.d/mongodb-org-7.0.list
  sudo apt update && sudo apt install -y mongodb-org
  sudo systemctl enable --now mongod
  ```

### 5.2 Instalasi GenieACS & Systemd Services
```bash
sudo npm install -g genieacs@1.2.13
sudo useradd --system --no-create-home --user-group genieacs || true
sudo mkdir -p /opt/genieacs /var/log/genieacs /opt/genieacs/ext
sudo chown -R genieacs:genieacs /opt/genieacs /var/log/genieacs

JWT_SECRET=$(openssl rand -hex 32)
sudo bash -c "cat <<EOF > /opt/genieacs/genieacs.env
GENIEACS_CWMP_ACCESS_LOG_FILE=/var/log/genieacs/genieacs-cwmp-access.log
GENIEACS_NBI_ACCESS_LOG_FILE=/var/log/genieacs/genieacs-nbi-access.log
GENIEACS_FS_ACCESS_LOG_FILE=/var/log/genieacs/genieacs-fs-access.log
GENIEACS_UI_ACCESS_LOG_FILE=/var/log/genieacs/genieacs-ui-access.log
GENIEACS_DEBUG_FILE=/var/log/genieacs/genieacs-debug.yaml
GENIEACS_EXT_DIR=/opt/genieacs/ext
GENIEACS_UI_JWT_SECRET=${JWT_SECRET}
EOF"

for service in cwmp nbi fs ui; do
sudo bash -c "cat <<EOF > /etc/systemd/system/genieacs-\${service}.service
[Unit]
Description=GenieACS \${service}
After=network.target mongod.service

[Service]
User=genieacs
EnvironmentFile=/opt/genieacs/genieacs.env
ExecStart=/usr/bin/env genieacs-\${service}
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
EOF"
done

sudo systemctl daemon-reload
sudo systemctl enable --now genieacs-cwmp genieacs-nbi genieacs-fs genieacs-ui
```

---

## 6. Panduan Integrasi MikroTik (PPP AAA, Hotspot, & Accounting)

Jalankan perintah berikut di Terminal MikroTik (Winbox):
```routeros
# 1. Daftarkan RADIUS server (ganti IP VPS dan secret)
/radius add address=<IP_VPS_DSBILLING> secret="<RADIUS_SECRET>" service=ppp,hotspot authentication-port=1812 accounting-port=1813 timeout=3000ms comment="dsBilling RADIUS"

# 2. Aktifkan CoA / Disconnect Requests (Port 3799)
/radius incoming set accept=yes port=3799

# 3. Aktifkan PPP AAA & Accounting (wajib agar status online/offline realtime)
/ppp aaa set use-radius=yes accounting=yes interim-update=00:05:00

# 4. Jika menggunakan Hotspot:
/ip hotspot profile set [find] use-radius=yes radius-accounting=yes radius-interim-update=00:05:00
```

---

## 7. Panduan Akses & Portal Pelanggan

* **URL Login:** `https://domain-anda.com/login` atau `https://domain-anda.com/login/customer`
* **Identitas yang Didukung:** Kode Pelanggan (`2026101408`), Nomor HP/WA (`08123...` / `628123...`), Username PPPoE/Hotspot (`2026101408@dsbilling`), atau Email terdaftar.
* **Keamanan Password Pelanggan:** Pada versi produksi terbaru, autentikasi memakai validasi hash ketat (tanpa fallback password layanan/plaintext). Selalu tetapkan password portal yang kuat saat registrasi/onboarding atau minta pelanggan segera mengganti password melalui menu **Profil Pelanggan** (`/customer-portal/profile`).

---

## 8. Backup, Restore, & Update Aplikasi

### 8.1 Prosedur Backup Rutin (Wajib Sebelum Update/Migrasi)
```bash
BACKUP_DIR="/var/backups/dsbilling/$(date +%F_%H%M)"
sudo mkdir -p "$BACKUP_DIR"

# 1. Backup Database Utama MySQL/MariaDB (jika pakai mysql)
mysqldump -u dsbilling_user -p'PASSWORD_KUAT' --single-transaction dsbilling_db | gzip > "$BACKUP_DIR/dsbilling_db.sql.gz"

# 2. Backup Database Tenant SQLite (jika ada tenant SQLite)
if ls /var/www/dsbilling/database/tenants/*.sqlite >/dev/null 2>&1; then
  sqlite3_backup_dir="$BACKUP_DIR/tenants"
  sudo mkdir -p "$sqlite3_backup_dir"
  for db in /var/www/dsbilling/database/tenants/*.sqlite; do
    sqlite3 "$db" ".backup '$sqlite3_backup_dir/$(basename "$db")'"
  done
fi

# 3. Backup file .env dan upload media
sudo cp /var/www/dsbilling/.env "$BACKUP_DIR/.env"
sudo tar -czf "$BACKUP_DIR/storage_public.tar.gz" -C /var/www/dsbilling/storage/app public
```

### 8.2 Prosedur Restore Cepat
```bash
# Restore MySQL/MariaDB
gunzip -c /var/backups/dsbilling/<TANGGAL>/dsbilling_db.sql.gz | mysql -u dsbilling_user -p'PASSWORD_KUAT' dsbilling_db

# Restore Tenant SQLite
sudo cp /var/backups/dsbilling/<TANGGAL>/tenants/*.sqlite /var/www/dsbilling/database/tenants/
sudo chown -R www-data:www-data /var/www/dsbilling/database/tenants
sudo chmod -R 775 /var/www/dsbilling/database/tenants
```

### 8.3 Prosedur Update / Upgrade Aplikasi (Zero-Downtime Aman)
1. **Jalankan Backup** (Bagian 8.1).
2. **Aktifkan mode maintenance & tarik kode terbaru:**
   ```bash
   cd /var/www/dsbilling
   sudo -u www-data php artisan down --secret="dsbilling-deploy-secret"
   git pull origin main
   sudo -u www-data composer install --no-dev --optimize-autoloader --no-interaction
   sudo npm install && sudo npm run build
   ```
3. **Jalankan migrasi utama & seluruh tenant:**
   ```bash
   sudo -u www-data php artisan migrate --force
   sudo -u www-data php artisan tenant:migrate
   sudo chown -R www-data:www-data storage bootstrap/cache database/tenants
   sudo chmod -R 775 storage bootstrap/cache database/tenants
   ```
4. **Refresh cache, restart worker, dan hidupkan kembali:**
   ```bash
   sudo -u www-data php artisan optimize:clear
   sudo -u www-data php artisan optimize
   sudo -u www-data php artisan queue:restart
   sudo supervisorctl restart dsbilling-worker:*
   sudo nginx -t && sudo systemctl reload nginx && sudo systemctl reload php8.2-fpm
   sudo -u www-data php artisan up
   ```
5. **Smoke test:** `curl -s -o /dev/null -w "%{http_code}\n" https://domain-anda.com/api/mobile/version/check` (harus `200`).

---

## 9. Perintah Perawatan & Sinkronisasi Sistem

```bash
# Sinkronkan kepemilikan reseller ke PPPoE/Hotspot/Voucher
php artisan isp:sync-reseller-ownership --all-tenants
php artisan isp:sync-reseller-ownership <tenant_domain>

# Bersihkan voucher kedaluwarsa (juga berjalan otomatis via scheduler)
php artisan isp:reap-expired-vouchers --all-tenants

# Tarik sesi aktif MikroTik secara manual bila accounting RADIUS sempat terputus
php artisan mikrotik:sync-sessions
```
