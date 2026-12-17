# Panduan Instalasi Alternatif (Manual & Docker)

Dokumen ini berisi jalur instalasi alternatif bagi admin yang **tidak** memakai skrip otomatis [`install.sh`](../install.sh) atau ingin menjalankan dsBilling via **Docker Compose**.

> Jika Anda memasang di VPS baru Ubuntu 22.04 / 24.04 dengan cara paling cepat, ikuti jalur utama di [`README.md`](../README.md).

---

## Opsi A: Instalasi Manual Step-by-Step (Tanpa `install.sh`)

### 1. Paket Sistem (Nginx, PHP 8.2, Node.js 20, MariaDB, Redis, Supervisor)
```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y software-properties-common nginx git unzip curl supervisor sqlite3 redis-server mariadb-server snmp ufw

# Aktifkan multiverse untuk snmp-mibs-downloader
sudo add-apt-repository multiverse -y || true
sudo add-apt-repository ppa:ondrej/php -y

# Node.js 20 LTS
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -
sudo apt update
sudo apt install -y nodejs snmp-mibs-downloader \
  php8.2-fpm php8.2-cli php8.2-common \
  php8.2-mysql php8.2-sqlite3 php8.2-redis \
  php8.2-zip php8.2-gd php8.2-mbstring php8.2-curl php8.2-xml php8.2-bcmath php8.2-snmp

# Tuning PHP-FPM
sudo sed -i 's/^upload_max_filesize = .*/upload_max_filesize = 25M/' /etc/php/8.2/fpm/php.ini
sudo sed -i 's/^post_max_size = .*/post_max_size = 30M/' /etc/php/8.2/fpm/php.ini
sudo sed -i 's/^memory_limit = .*/memory_limit = 512M/' /etc/php/8.2/fpm/php.ini
sudo systemctl enable --now mariadb redis-server nginx php8.2-fpm supervisor

# Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

### 2. MongoDB & GenieACS (TR-069)
* **Ubuntu 24.04 (`noble`) — MongoDB 8.0:**
  ```bash
  curl -fsSL https://www.mongodb.org/static/pgp/server-8.0.asc | sudo gpg -o /usr/share/keyrings/mongodb-server-8.0.gpg --dearmor
  echo "deb [ arch=amd64,arm64 signed-by=/usr/share/keyrings/mongodb-server-8.0.gpg ] https://repo.mongodb.org/apt/ubuntu noble/mongodb-org/8.0 multiverse" | sudo tee /etc/apt/sources.list.d/mongodb-org-8.0.list
  ```
* **Ubuntu 22.04 (`jammy`) — MongoDB 7.0:**
  ```bash
  curl -fsSL https://pgp.mongodb.com/server-7.0.asc | sudo gpg -o /usr/share/keyrings/mongodb-server-7.0.gpg --dearmor
  echo "deb [ arch=amd64,arm64 signed-by=/usr/share/keyrings/mongodb-server-7.0.gpg ] https://repo.mongodb.org/apt/ubuntu jammy/mongodb-org/7.0 multiverse" | sudo tee /etc/apt/sources.list.d/mongodb-org-7.0.list
  ```

Instal MongoDB & GenieACS:
```bash
sudo apt-get update && sudo apt-get install -y mongodb-org
sudo systemctl enable --now mongod

sudo npm install -g genieacs@1.2.13
sudo useradd --system --no-create-home --user-group genieacs || true
sudo mkdir -p /opt/genieacs/ext /var/log/genieacs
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

### 3. Clone dsBilling, Build Aset, Database, Supervisor & Cron
```bash
cd /var/www
sudo git clone https://github.com/dhedyds9-ops/dsbBilling.git dsbilling
cd /var/www/dsbilling

sudo mkdir -p storage/framework/{sessions,views,cache/data} storage/logs bootstrap/cache database/tenants
sudo chown -R www-data:www-data storage bootstrap/cache database/tenants
sudo chmod -R 775 storage bootstrap/cache database/tenants

sudo -u www-data composer install --optimize-autoloader --no-dev --no-interaction
sudo cp .env.example .env
sudo -u www-data php artisan key:generate
sudo -u www-data php artisan storage:link
sudo npm install && sudo npm run build
```
Lalu buat database MariaDB, isi `.env`, pasang Nginx ([`NGINX_PROXY_GUIDE.md`](NGINX_PROXY_GUIDE.md)), serta jalankan Supervisor & Cron sebagaimana dijelaskan di [`README.md`](../README.md).

---

## Opsi B: Docker Compose Produksi ([`docker-compose.production.yml`](../docker-compose.production.yml))

1. [`docker/Dockerfile`](../docker/Dockerfile) hanya menginstal `pdo_mysql`, jadi jalur Docker khusus untuk **`DB_CONNECTION=mysql`** (bukan SQLite multi-tenant).
2. Sediakan sertifikat TLS di `./docker/certs/fullchain.pem` dan `./docker/certs/privkey.pem`, lalu lengkapi `.env`.
3. Build image aplikasi sebelum menjalankan compose:
   ```bash
   docker compose -f docker-compose.production.yml build dsb_app
   docker compose -f docker-compose.production.yml up -d
   ```
4. Service `dsb_radius` merujuk image eksternal `dsbilling/freeradius:latest` yang Dockerfile-nya tidak disertakan di repo ini — jika belum tersedia di registry lokal Anda, instal FreeRADIUS di host menggunakan `scripts/setup-freeradius.sh`.

---

## Opsi C: Konfigurasi Manual FreeRADIUS REST (Tanpa `scripts/setup-freeradius.sh`)

1. Instal paket & aktifkan modul REST:
   ```bash
   sudo apt update && sudo apt install -y freeradius freeradius-rest freeradius-utils
   sudo ln -sf /etc/freeradius/3.0/mods-available/rest /etc/freeradius/3.0/mods-enabled/rest
   ```
2. Isi `/etc/freeradius/3.0/mods-available/rest`:
   ```text
   rest {
       connect_uri = "http://127.0.0.1/api/v1/radius"

       authenticate {
           uri = "${..connect_uri}/preauth"
           method = 'post'
           body = 'json'
           data = '{"username": "%{User-Name}", "password": "%{User-Password}", "nas_ip_address": "%{NAS-IP-Address}", "nas_name": "%{NAS-Identifier}", "service_type": "%{Service-Type}", "framed_protocol": "%{Framed-Protocol}", "nas_port_type": "%{NAS-Port-Type}"}'
       }

       authorize {
           uri = "${..connect_uri}/authorize"
           method = 'post'
           body = 'json'
           data = '{"username": "%{User-Name}", "nas_ip_address": "%{NAS-IP-Address}", "nas_name": "%{NAS-Identifier}", "service_type": "%{Service-Type}", "framed_protocol": "%{Framed-Protocol}", "nas_port_type": "%{NAS-Port-Type}"}'
       }

       accounting {
           uri = "${..connect_uri}/accounting"
           method = 'post'
           body = 'json'
           data = '{"username": "%{User-Name}", "status_type": "%{Acct-Status-Type}", "session_id": "%{Acct-Session-Id}", "framed_protocol": "%{Framed-Protocol}", "input_octets": "%{Acct-Input-Octets}", "output_octets": "%{Acct-Output-Octets}", "nas_ip_address": "%{NAS-IP-Address}", "nas_name": "%{NAS-Identifier}"}'
       }
   }
   ```
   *(Pastikan blok Nginx `listen 127.0.0.1:80;` di [`NGINX_PROXY_GUIDE.md`](NGINX_PROXY_GUIDE.md) aktif agar tidak kena redirect 301 HTTPS.)*
3. Di `/etc/freeradius/3.0/sites-available/default`: tambahkan `rest` ke `authorize` & `accounting`, `Auth-Type rest { rest }` ke `authenticate`, serta nonaktifkan `filter_username` (`sudo sed -i 's/^\s*filter_username/# &/' /etc/freeradius/3.0/sites-available/default`).
4. Daftarkan client NAS di `/etc/freeradius/3.0/clients.conf` dengan secret yang sama seperti `RADIUS_SECRET`, lalu jalankan `sudo freeradius -C -l stdout && sudo systemctl restart freeradius`.

---

## Referensi Lengkap Variabel `.env` Produksi

| Variabel `.env` | Nilai Disarankan | Keterangan |
| :--- | :--- | :--- |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` | Wajib untuk produksi. |
| `APP_URL` | `https://domain-anda.com` | Wajib `https://` setelah SSL aktif. |
| `APP_TIMEZONE` | `Asia/Jakarta` | Zona waktu tagihan, log, dan absensi. |
| `TRUSTED_PROXIES` | `127.0.0.1,::1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16` | Tambahkan IP proxy eksternal (NPM/Cloudflare) bila memakai reverse proxy. |
| `DSBILLING_LICENSE_SERVER` / `DSBILLING_LICENSE_KEY` | URL & key lisensi | Diperlukan jika server lisensi diaktifkan. |
| `DB_CONNECTION` | `mysql` *(atau `sqlite`)* | MariaDB disarankan untuk produksi ramai. |
| `CACHE_STORE`, `SESSION_DRIVER`, `QUEUE_CONNECTION` | `redis` | Mencegah lock disk/SQLite. |
| `REDIS_PASSWORD` | `null` atau password Redis | Sinkron dengan `/etc/redis/redis.conf`. |
| `SESSION_SECURE_COOKIE` | `true` | Wajib `true` setelah HTTPS aktif. |
| `RADIUS_SECRET` | Secret acak kuat | Secret bersama FreeRADIUS & MikroTik. |
| `GENIEACS_BASE_URL` | `http://127.0.0.1:7557` | NBI internal GenieACS (jangan ekspos ke publik). |
| `GENIEACS_WEBHOOK_SECRET`, `GENIEACS_CPE_USER`, `GENIEACS_CPE_PASS` | Secret & kredensial acak | Keamanan webhook & Connection Request CWMP. |
| `MSTORE_SYNC_TOKEN` | Token acak | Wajib jika memakai sinkronisasi karyawan/absensi MStore. |
| `SANCTUM_EXPIRATION` | `43200` | Masa berlaku token mobile Android (menit = 30 hari). |
