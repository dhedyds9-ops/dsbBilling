# Panduan Manajemen SaaS dsBilling (Multi-Tenant)

dsBilling mendukung isolasi multi-tenant per subdomain (`nama_isp.domainanda.com`) baik pada mode **SQLite (`database/tenants/{nama_isp}.sqlite`)** maupun **MariaDB/MySQL (`dsbilling_{nama_isp}`)**, lengkap dengan isolasi storage media di `storage/app/public/tenants/{nama_isp}/`.

Panduan lengkap pembuatan tenant baru, pengaturan DNS & Nginx wildcard, izin file `www-data`, backup sebelum migrasi, dan troubleshooting kini dikelola terpusat di:
👉 **[Panduan Onboarding & Manajemen Tenant ISP (`docs/TENANT_ONBOARDING_GUIDE.md`)](docs/TENANT_ONBOARDING_GUIDE.md)**

### Ringkasan Perintah Cepat
```bash
# Buat tenant baru
php artisan tenant:create majujaya --admin-email=admin@majujaya.com --admin-pass=PasswordKuat2026!

# Pastikan hak akses file (mode SQLite & storage upload)
sudo chown -R www-data:www-data database/tenants storage/app/public/tenants bootstrap/cache
sudo chmod -R 775 database/tenants storage/app/public/tenants bootstrap/cache

# Migrasi skema seluruh tenant saat update aplikasi
php artisan tenant:migrate
```
