# dsBilling — Panduan Instalasi VPS Baru (Cepat & Resmi)

dsBilling adalah sistem manajemen ISP (Billing, CRM, FreeRADIUS, MikroTik, OLT, GenieACS TR-069, dan Aplikasi Android Staff/Customer).

> **Bingung karena sebelumnya banyak opsi?** Panduan di bawah ini sudah diringkas menjadi **1 jalur standar paling cepat** untuk **VPS Baru Ubuntu 22.04 / 24.04 LTS** menggunakan `install.sh`.
> Untuk jalur Manual step-by-step atau Docker Compose, lihat [`docs/INSTALL_ALTERNATIVES.md`](docs/INSTALL_ALTERNATIVES.md).

---

## Syarat VPS Baru
* **OS:** Ubuntu **24.04 LTS** atau **22.04 LTS** polos (*jangan pilih template PostgreSQL* — dsBilling memakai MariaDB/SQLite).
* **Spek Disarankan:** **4 vCPU / 8 GB RAM / 80–100 GB NVMe** (+ IP Dedicated untuk FreeRADIUS & TR-069). *(Minimum untuk skala kecil < 300 user: 2 vCPU / 4 GB RAM.)*
* **Domain/Subdomain:** Arahkan A Record domain Anda (misal `billing.ispanda.com`) ke IP Public VPS.

---

## 6 Langkah Install di VPS Baru

### Langkah 1: Clone & Jalankan Auto Installer (`install.sh`)
Login ke VPS via SSH sebagai `root` (atau `sudo -i`), lalu jalankan:
```bash
cd /var/www
git clone https://github.com/dhedyds9-ops/dsbBilling.git dsbilling
cd /var/www/dsbilling
bash install.sh
```
*(Skrip ini otomatis memasang Nginx, PHP 8.2 + ekstensi lengkap, MariaDB, SQLite, Redis, Node.js 20, MongoDB, GenieACS, build Vite/Tailwind, Supervisor Worker, dan Cronjob.)*

---

### Langkah 2: Buat Database MariaDB & Isi `.env`
1. Buat database dan user database (ganti `PASSWORD_DB_KUAT`):
   ```bash
   mysql -e "CREATE DATABASE dsbilling_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   mysql -e "CREATE USER 'dsbilling_user'@'localhost' IDENTIFIED BY 'PASSWORD_DB_KUAT';"
   mysql -e "GRANT ALL PRIVILEGES ON dsbilling_db.* TO 'dsbilling_user'@'localhost';"
   mysql -e "FLUSH PRIVILEGES;"
   ```
2. Edit `/var/www/dsbilling/.env` (`nano /var/www/dsbilling/.env`) dan sesuaikan baris-baris utama berikut:
   ```env
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://billing.ispanda.com
   APP_TIMEZONE=Asia/Jakarta

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=dsbilling_db
   DB_USERNAME=dsbilling_user
   DB_PASSWORD=PASSWORD_DB_KUAT

   CACHE_STORE=redis
   SESSION_DRIVER=redis
   QUEUE_CONNECTION=redis
   REDIS_PASSWORD=null

   SESSION_SECURE_COOKIE=true
   RADIUS_SECRET=GantiDenganSecretAcakKuat
   ```
   *(Daftar lengkap variabel `.env` opsional seperti `DSBILLING_LICENSE_*`, `MSTORE_SYNC_TOKEN`, `TRUSTED_PROXIES`, dan `GENIEACS_*` ada di [`docs/INSTALL_ALTERNATIVES.md`](docs/INSTALL_ALTERNATIVES.md#referensi-lengkap-variabel-env-produksi).)*

---

### Langkah 3: Migrasi Database, Buat Akun Admin & Aktifkan Worker
```bash
cd /var/www/dsbilling
php artisan migrate --force
php artisan db:seed --force
php artisan optimize:clear && php artisan optimize
php artisan genieacs:setup-default || true
chown -R www-data:www-data storage bootstrap/cache database/tenants
chmod -R 775 storage bootstrap/cache database/tenants
supervisorctl restart dsbilling-worker:*
```
*(Catat email & password Admin yang tampil setelah `db:seed`.)*

---

### Langkah 4: Pasang Domain & SSL HTTPS (Let's Encrypt)
1. Buka `/etc/nginx/sites-available/dsbilling` dan ganti `server_name _;` menjadi domain Anda (misal `server_name billing.ispanda.com;`).
   *Jika memakai FreeRADIUS, tambahkan juga server block loopback `127.0.0.1:80` sesuai [`docs/NGINX_PROXY_GUIDE.md`](docs/NGINX_PROXY_GUIDE.md) agar panggilan lokal RADIUS tidak terkena redirect HTTPS.*
2. Pasang SSL Certbot:
   ```bash
   apt install -y certbot python3-certbot-nginx
   nginx -t && systemctl reload nginx
   certbot --nginx -d billing.ispanda.com
   ```

---

### Langkah 5: Pasang FreeRADIUS & Hubungkan MikroTik
1. Jalankan 1 perintah otomatis FreeRADIUS REST:
   ```bash
   cd /var/www/dsbilling
   bash scripts/setup-freeradius.sh
   ```
2. Untuk menghubungkan **MikroTik**: login ke web dsBilling (`https://billing.ispanda.com`), buka menu **MikroTik → Router → Tambah Baru**, lalu klik **"Skrip Auto Config"** dan tempelkan ke **WinBox → New Terminal**.

---

### Langkah 6: Buka Firewall & Cek Aplikasi Berjalan
```bash
ufw allow 22/tcp
ufw allow 80/tcp
ufw allow 443/tcp
ufw allow 7547/tcp
ufw allow 1812/udp
ufw allow 1813/udp
ufw allow 3799/udp
ufw enable
```
*(Jangan pernah membuka port `3306`, `6379`, atau `7557` ke publik.)*

Cek status akhir (ganti `billing.ispanda.com` dengan domain Anda):
```bash
curl -i https://billing.ispanda.com/api/mobile/version/check
supervisorctl status
```

---

## Backup & Update Aplikasi (Sehari-hari)

### Backup Sebelum Update
```bash
BACKUP_DIR="/var/backups/dsbilling/$(date +%F_%H%M)"
mkdir -p "$BACKUP_DIR"
mysqldump -u dsbilling_user -p'PASSWORD_DB_KUAT' --single-transaction dsbilling_db | gzip > "$BACKUP_DIR/db.sql.gz"
cp /var/www/dsbilling/.env "$BACKUP_DIR/.env"
tar -czf "$BACKUP_DIR/storage_public.tar.gz" -C /var/www/dsbilling/storage/app public
```

### Update ke Versi Terbaru
```bash
cd /var/www/dsbilling
php artisan down --secret="dsbilling-deploy-secret"
git pull origin main
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction
npm install && npm run build
php artisan migrate --force
php artisan tenant:migrate
chown -R www-data:www-data storage bootstrap/cache database/tenants
php artisan optimize:clear && php artisan optimize
supervisorctl restart dsbilling-worker:*
php artisan up
```

---

## Panduan Lanjutan
* **Nginx & Reverse Proxy / NPM:** [`docs/NGINX_PROXY_GUIDE.md`](docs/NGINX_PROXY_GUIDE.md)
* **Domain GenieACS (`acs.` & `cwmp.`):** [`docs/GENIEACS_GUIDE.md`](docs/GENIEACS_GUIDE.md)
* **Tambah Tenant ISP Baru (Multi-Tenant):** [`docs/TENANT_ONBOARDING_GUIDE.md`](docs/TENANT_ONBOARDING_GUIDE.md)
* **Instalasi Manual (tanpa `install.sh`) & Docker:** [`docs/INSTALL_ALTERNATIVES.md`](docs/INSTALL_ALTERNATIVES.md)
* **VPN Router & OLT di Balik NAT (ROS v6 & v7):** jalankan `bash scripts/setup-openvpn.sh`, lalu daftarkan router dengan `dsb-vpn-add <user> <pass> [cidr_olt]`
