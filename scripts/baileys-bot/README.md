# dsBilling WhatsApp Gateway (Baileys)

Gateway WhatsApp **self-hosted** milik dsBilling. Proses Node.js ini hanya menjadi
"kaki" koneksi WhatsApp — **semua logika bisnis** (bot perintah, template, anti-spam,
riwayat pesan, broadcast) tetap berada di backend Laravel dsBilling.

Kontraknya identik dengan driver Laravel
`App\Services\Notifications\WhatsApp\Drivers\BaileysRestWaDriver`, sehingga tidak ada
duplikasi logika.

## Arsitektur

```
Laravel dsBilling (SSOT)                         Node.js (folder ini)
  Bot router / template / anti-spam   --POST-->   /client/{session}/send-*
  WebhookController                   <--POST--   {key, pushName, message}
```

- **Keluar**: Laravel menembak `POST /client/{session}/send-*` (Bearer `API_TOKEN`).
- **Masuk**: bot mem-`POST` pesan ke `/api/whatsapp/webhook/baileys/{sigToken}`.

## Prasyarat

- Node.js >= 20 (Baileys 7.x bersifat ESM)
- Nomor WhatsApp (disarankan nomor khusus bot)

## Instalasi

```bash
cd scripts/baileys-bot
cp .env.example .env     # Windows: copy .env.example .env
npm install
npm start                # tampil QR, scan via HP: Perangkat Tertaut -> Tautkan Perangkat
```

## Menghubungkan ke dsBilling

1. Di Laravel, hitung sigToken dan isi `.env` bot:

```bash
php artisan tinker --execute="echo substr(md5(config('app.key').':baileys'),0,24);"
```

2. Buka **Pengaturan -> WhatsApp** di dsBilling:
   - Provider: **Baileys REST (Free Self-Hosted - Node.js)**
   - Base URL: `http://127.0.0.1:3000`
   - API Token: samakan dengan `API_TOKEN` di `.env` bot
   - Device ID / Session: samakan dengan `SESSION_NAME` (default `dsbilling`)
   - Webhook URL: gunakan tombol reset untuk memakai domain aktif aplikasi.
3. Klik **Cek Koneksi** lalu **Test Kirim Pesan**.

## Menjalankan sebagai Service (Produksi)

### Opsi A — PM2

```bash
npm install -g pm2
npm run start:pm2                 # pm2 start index.js --name dsbilling-wa-bot
pm2 save
pm2 startup                       # ikuti perintah yang tampil agar auto-start saat boot
pm2 logs dsbilling-wa-bot
```

### Opsi B — systemd

Buat `/etc/systemd/system/dsbilling-wa-bot.service`:

```ini
[Unit]
Description=dsBilling WhatsApp Gateway (Baileys)
After=network.target

[Service]
Type=simple
WorkingDirectory=/var/www/dsBilling/scripts/baileys-bot
ExecStart=/usr/bin/node index.js
Restart=always
RestartSec=5
User=www-data
EnvironmentFile=/var/www/dsBilling/scripts/baileys-bot/.env

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now dsbilling-wa-bot
sudo systemctl status dsbilling-wa-bot
journalctl -u dsbilling-wa-bot -f
```

> Jika bot dan web berada di mesin berbeda, set `HTTP_HOST=0.0.0.0` dan batasi akses
> port-nya (firewall / IP allowlist) karena endpoint `/client/*` menerima perintah kirim.

## HTTP API

| Method | Path | Body | Fungsi |
|--------|------|------|--------|
| POST | `/client/{session}/send-text` | `{to, text}` | Kirim teks |
| POST | `/client/{session}/send-image` | `{to, imageUrl, caption}` | Kirim gambar |
| POST | `/client/{session}/send-document` | `{to, documentUrl, fileName, caption}` | Kirim dokumen |
| GET | `/client/{session}/status` | — | Status koneksi |
| GET | `/health` | — | Healthcheck ringan |

Autentikasi: header `Authorization: Bearer <API_TOKEN>` (aktif bila `API_TOKEN` di-set).

## Catatan

- Grup WhatsApp untuk saat ini diabaikan (fokus percakapan 1:1).
- Rate limit anti-ban dipersist ke `auth_sessions/ratelimit-{SESSION_NAME}.json`
  agar tidak reset saat restart.
- Bila backend dsBilling sedang offline, bot membalas menu bantuan ringan sebagai fallback.
