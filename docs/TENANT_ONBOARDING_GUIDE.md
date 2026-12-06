# Panduan Penambahan Pelanggan / Tenant ISP Baru (Multi-Tenant dsBilling)

Dokumen ini menjelaskan alur resmi dan langkah teknis saat ada **ISP baru yang ingin berlangganan server dsBilling (SaaS Tenant)**.

---

## 1. Arsitektur Multi-Tenant dsBilling

dsBilling mendukung arsitektur **Dynamic Multi-Tenant Database Isolation** (SQLite per file atau MariaDB/MySQL per database):
1. **Database Terisolasi Fisik:**
   * Jika `DB_CONNECTION=sqlite`: setiap ISP memiliki file tersendiri di `database/tenants/{nama_isp}.sqlite`.
   * Jika `DB_CONNECTION=mysql`: setiap ISP memiliki database tersendiri dengan nama `dsbilling_{nama_isp}` (user DB di `.env` memerlukan hak `CREATE DATABASE`, atau database dibuat terlebih dahulu).
2. **Storage Terisolasi:** Logo, foto KTP pelanggan, bukti bayar, dan lampiran tiket disimpan di `storage/app/public/tenants/{nama_isp}/`.
3. **Resolusi Domain Dinamis:** Sistem mengenali tenant secara otomatis berdasarkan subdomain yang diakses (contoh: `nusantara.domainanda.com` -> tenant `nusantara`).

---

## 2. Langkah Demi Langkah: Onboarding Tenant ISP Baru

### Langkah 1: Jalankan Perintah Pembuatan Tenant Otomatis
Buka terminal server VPS dsBilling Anda, masuk ke direktori proyek, lalu jalankan Artisan command:

```bash
cd /var/www/dsbilling
php artisan tenant:create {nama_subdomain} --admin-email={email_isp} --admin-pass={password_admin}
```

**Contoh Riil:**
```bash
php artisan tenant:create nusantara --admin-email=admin@nusantara.net.id --admin-pass=AdminNusantara2026!
```

> **Apa yang otomatis dilakukan oleh perintah ini?**
> 1. Membuat file database baru: `database/tenants/nusantara.sqlite`
> 2. Menjalankan seluruh migrasi skema tabel (`migrate --force`)
> 3. Membuat folder media: `storage/app/public/tenants/nusantara/`
> 4. Mengisi data master bawaan (Role Administrator, tipe profil, bagan akun keuangan, voucher template)
> 5. Mendaftarkan user administrator pertama dengan username: `admin`, email: `admin@nusantara.net.id`, dan password yang ditentukan.

---

### Langkah 2: Perbarui Hak Akses File (Wajib di Linux / VPS)
Agar Nginx dan PHP-FPM (`www-data`) dapat membaca dan menulis database serta mengunggah gambar/logo untuk tenant baru:

```bash
sudo chown -R www-data:www-data database/tenants storage bootstrap/cache
sudo chmod -R 775 database/tenants storage bootstrap/cache
```

---

### Langkah 3: Konfigurasi DNS & Web Server (Nginx)

#### A. Pengaturan DNS (Cloudflare / Penyedia Domain)
Arahkan subdomain ISP baru ke IP Public VPS server Anda:
- **Tipe:** `A`
- **Name:** `nusantara` (atau subdomain yang dipilih)
- **Target IP:** `IP_SERVER_VPS_ANDA`

*(Tips Efisien: Anda juga bisa membuat wildcard DNS `*.domainanda.com` mengarah ke IP VPS. Dengan wildcard DNS, Anda tidak perlu menambah DNS baru setiap kali ada ISP yang mendaftar).*

#### B. Pengaturan Nginx
Jika Nginx Anda belum menggunakan wildcard domain, tambahkan subdomain baru pada baris `server_name` di file Nginx dsBilling (`/etc/nginx/sites-available/dsbilling`):

```nginx
server {
    listen 80;
    server_name demo.domainanda.com nusantara.domainanda.com;
    ...
```

Atau jika menggunakan wildcard:
```nginx
server_name *.domainanda.com domainanda.com;
```

Lalu reload Nginx:
```bash
sudo nginx -t && sudo systemctl reload nginx
```

#### C. Pasang Sertifikat SSL (HTTPS)
Terbitkan sertifikat Let's Encrypt untuk subdomain baru:
```bash
sudo certbot --nginx -d nusantara.domainanda.com
```

---

### Langkah 4: Serahkan Akses Login ke Klien ISP

Berikan informasi akses kepada pihak ISP penyewa:
- **URL Web Portal:** `https://nusantara.domainanda.com/login`
- **Username:** `admin` (atau email `admin@nusantara.net.id`)
- **Password:** Password yang dibuat pada Langkah 1

---

### Langkah 5: Checklist Setup Awal untuk ISP Tenant Baru

Setelah pihak ISP berhasil login pertama kali, mereka dapat melakukan setup awal operasional:
1. **Pengaturan Identitas & Branding:**
   - Masuk ke menu **Pengaturan / Branding**.
   - Isi nama ISP, alamat kantor, nomor telepon customer service, dan upload logo ISP. Logo ini otomatis tampil di dashboard, invoice, dan kwitansi.
2. **Koneksi Router MikroTik:**
   - Masuk ke menu **Jaringan / Router**.
   - Daftarkan IP router MikroTik, port API (default 8728), username, dan password API MikroTik.
3. **Konfigurasi Paket Layanan:**
   - Masuk ke menu **Layanan / Paket Internet** untuk membuat profil paket PPPoE atau Hotspot yang dijual oleh ISP tersebut.
4. **Registrasi User Internal:**
   - Daftarkan akun untuk teknisi, kasir, atau reseller melalui menu **Manajemen Pengguna**.

---

## 3. Pemeliharaan & Update Skema Database di Masa Depan

Selalu buat **backup** seluruh file `.sqlite` (atau dump MariaDB) sebelum menjalankan migrasi:

```bash
# Contoh backup tenant SQLite
mkdir -p /var/backups/dsbilling/tenants_$(date +%F_%H%M)
for db in /var/www/dsbilling/database/tenants/*.sqlite; do
  sqlite3 "$db" ".backup '/var/backups/dsbilling/tenants_$(date +%F_%H%M)/$(basename "$db")'"
done
```

Setelah backup aman, jalankan migrasi untuk seluruh tenant sekaligus:

```bash
# Memigrasi seluruh database ISP tenant
php artisan tenant:migrate

# Atau jika ingin memigrasi satu tenant tertentu saja:
php artisan tenant:migrate nusantara
```

---

## 4. Troubleshooting Cepat

| Kendala | Penyebab | Solusi |
| :--- | :--- | :--- |
| **Error `attempt to write a readonly database`** | Izin file SQLite belum diizinkan untuk `www-data` | Jalankan `sudo chown -R www-data:www-data database/tenants` dan `sudo chmod -R 775 database/tenants` |
| **Muncul halaman tenant default / mstore** | Subdomain tidak terdeteksi oleh Laravel | Pastikan proxy Nginx meneruskan header `Host $host;` dan `X-Forwarded-Host $host;`, serta IP proxy masuk ke `TRUSTED_PROXIES` di `.env` |
| **Aplikasi Android kena 401 saat di balik proxy** | Header `X-Forwarded-Proto` diabaikan Laravel | Pastikan proxy mengirim `X-Forwarded-Proto $scheme;`, IP proxy ada di `TRUSTED_PROXIES`, lalu jalankan `php artisan config:cache` |
| **Database tenant sudah ada** | Subdomain dengan nama tersebut sudah pernah dibuat | Gunakan nama subdomain lain, atau hapus file `.sqlite` lama jika memang ingin mereset ulang |
