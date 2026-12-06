# Panduan Nginx & SSL untuk dsBilling

Panduan ini dirancang agar mudah diikuti untuk konfigurasi web server & SSL.
Pilih **salah satu skenario** di bawah ini sesuai topologi server Anda:

---

## 🟢 SKENARIO 1: 1 VPS Langsung (Direkomendasikan)
*Pilih skenario ini jika dsBilling, Nginx, PHP-FPM, dan database berada di 1 VPS yang sama, dan domain Anda (misal `demo.mstore.id`) langsung mengarah ke IP VPS tersebut.*

### Langkah 1: Memasang Konfigurasi dsBilling
Buka terminal server Anda dan buat konfigurasi Nginx:
```bash
sudo nano /etc/nginx/sites-available/dsbilling
```

Salin konfigurasi berikut (**ganti `demo.mstore.id` dengan domain asli Anda**):

```nginx
# Loopback HTTP khusus panggilan internal FreeRADIUS REST (http://127.0.0.1/api/v1/radius)
# agar tidak terkena redirect 301 ke HTTPS setelah Certbot dipasang.
server {
    listen 127.0.0.1:80;
    server_name 127.0.0.1 localhost;

    root /var/www/dsbilling/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        try_files $uri =404;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_read_timeout 300;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
}

server {
    listen 80;
    # 🔴 UBAH INI: Ganti dengan domain (atau wildcard *.domainanda.com)
    server_name demo.mstore.id;

    root /var/www/dsbilling/public;
    index index.php index.html;

    # 🔴 WAJIB: Batas upload 100M & timeout 5 menit agar sync OLT/GenieACS tidak error 504
    client_max_body_size 100M;
    fastcgi_read_timeout 300;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        try_files $uri =404;
        # Pastikan versi soket sesuai PHP terinstal (8.2 dari PPA ondrej/php)
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_read_timeout 300;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_param HTTPS $https if_not_empty;
        fastcgi_param HTTP_X_FORWARDED_PROTO $scheme;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

### Langkah 2: Mengaktifkan Konfigurasi
```bash
sudo rm -f /etc/nginx/sites-enabled/default
sudo ln -sf /etc/nginx/sites-available/dsbilling /etc/nginx/sites-enabled/dsbilling
sudo nginx -t && sudo systemctl restart nginx
```

### Langkah 3: Memasang SSL (HTTPS Let's Encrypt)
```bash
sudo apt update && sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d demo.mstore.id
```
Pilih opsi **Redirect** saat Certbot bertanya. Setelah SSL aktif:
1. Pastikan `APP_URL=https://demo.mstore.id` dan `SESSION_SECURE_COOKIE=true` di `.env`.
2. Jalankan `php artisan config:clear && php artisan config:cache`.

---

## 🟠 SKENARIO 2: 2 Server (Di Belakang Reverse Proxy / Nginx Proxy Manager / Cloudflare)
*Pilih skenario ini jika dsBilling berjalan di server lokal/container, dan di depannya ada server Proxy terpisah.*

### Langkah 1: Pengaturan di Server Aplikasi dsBilling
Gunakan konfigurasi yang sama seperti Skenario 1, dengan `server_name` menerima host yang diteruskan proxy:
```nginx
    server_name _;
```
Atau daftarkan domain/subdomain spesifik.

### Langkah 2: Pengaturan di Server Proxy (NPM / Nginx Reverse Proxy)
Pada **Nginx Proxy Manager (NPM)**:
1. Buka **Proxy Hosts** → Edit domain Anda.
2. Isi **Forward Hostname / IP** dengan IP server aplikasi dsBilling.
3. Masuk ke Tab **Advanced**, masukkan konfigurasi berikut agar header domain, HTTPS scheme, dan timeout diteruskan dengan benar:
   ```nginx
   proxy_set_header Host $host;
   proxy_set_header X-Forwarded-Host $host;
   proxy_set_header X-Real-IP $remote_addr;
   proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
   proxy_set_header X-Forwarded-Proto $scheme;

   client_max_body_size 100M;
   proxy_read_timeout 300;
   proxy_connect_timeout 300;
   proxy_send_timeout 300;
   send_timeout 300;
   ```
4. Masuk ke Tab **SSL**, aktifkan SSL dan centang **Force SSL**, lalu **Save**.

### Langkah 3: Daftarkan IP Proxy di `TRUSTED_PROXIES` (Wajib!)
Tanpa langkah ini, Laravel akan mengabaikan `X-Forwarded-Proto` dan `X-Forwarded-For`, sehingga IP rate-limit terbaca sebagai IP proxy dan respon `server_url` untuk aplikasi Android dapat turun menjadi `http://` (memicu error `401`).

Di `.env` server aplikasi dsBilling, isi `TRUSTED_PROXIES` dengan loopback + IP server proxy / rentang CDN (mis. IP NPM Anda atau subnet LAN):
```env
TRUSTED_PROXIES=127.0.0.1,::1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16,<IP_PROXY_PUBLIK_JIKA_ADA>
```
Lalu perbarui cache konfigurasi:
```bash
php artisan config:clear && php artisan config:cache
```
