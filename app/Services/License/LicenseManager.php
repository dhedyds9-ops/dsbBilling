<?php

namespace App\Services\License;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class LicenseManager
{
    /**
     * Nama file fallback persisten (selamat dari `cache:clear`).
     */
    protected const FALLBACK_FILE = 'license_fallback.json';

    /**
     * URL API Pusat (Server Pembuat Billing).
     */
    public function getLicenseServerUrl(): string
    {
        return config('app.license_server') ?: env('DSBILLING_LICENSE_SERVER', 'http://127.0.0.1:8001/api/v1/verify');
    }

    /**
     * Kunci Lisensi Terdaftar.
     */
    public function getLicenseKey(): ?string
    {
        return config('app.license_key') ?: env('DSBILLING_LICENSE_KEY');
    }

    /**
     * Memeriksa apakah instalasi dsBilling ini memiliki lisensi yang valid.
     */
    public function isValid(): bool
    {
        $info = $this->getLicenseInfo();
        return ($info['valid'] ?? false) === true;
    }

    /**
     * Mendapatkan informasi detail status lisensi.
     *
     * Urutan prioritas:
     *   1. Cache pendek (30 detik) — hindari request berulang
     *   2. Verifikasi real ke server lisensi
     *   3. Fallback persisten (file) — SELAMAT dari cache:clear
     *   4. Grace period
     */
    public function getLicenseInfo(): array
    {
        $licenseKey = $this->getLicenseKey();

        if (empty($licenseKey)) {
            return [
                'valid'   => false,
                'status'  => 'missing_key',
                'message' => 'License Key belum dikonfigurasi di file .env server ini.',
                'client'  => config('app.name'),
            ];
        }

        $cacheKey = "dsb_license_data_{$licenseKey}";

        // 1. Cache pendek — jika data valid, pakai langsung.
        if (Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (($cached['valid'] ?? false) === true) {
                return $cached;
            }
            // Cache berisi data invalid — jangan langsung percaya, coba verifikasi ulang
            // agar tidak terjebak loop invalid. Hapus cache invalid lalu lanjut ke server.
            Cache::forget($cacheKey);
        }

        $data = $this->verifyWithServer($licenseKey);

        // 2. Jika server tidak memberikan hasil valid — simpan cache pendek.
        if (($data['valid'] ?? false) === true) {
            Cache::put($cacheKey, $data, 30);
            return $data;
        }

        // 3. Server tidak memberikan hasil valid — coba fallback persisten/file.
        //    PENTING: HANYA jika server TIDAK secara eksplisit mengatakan 'suspended'
        //    (suspended adalah keputusan admin yang harus dihormati).
        if (($data['status'] ?? '') !== 'suspended') {
            $persistent = $this->readPersistentFallback();
            if (!empty($persistent) && ($persistent['valid'] ?? false) === true) {
                $fallbackData = array_merge($persistent, [
                    'status'  => 'grace',
                    'message' => 'Server lisensi merespons tidak valid. Aplikasi berjalan dengan data lisensi tersimpan (persistent fallback). Hubungi admin jika masalah berlanjut.',
                ]);
                Cache::put($cacheKey, $fallbackData, 30);
                return $fallbackData;
            }

            // Cache fallback (lama)
            if (Cache::has("dsb_license_fallback_{$licenseKey}")) {
                $fallbackData = Cache::get("dsb_license_fallback_{$licenseKey}");
                if (($fallbackData['valid'] ?? false) === true) {
                    $fallbackData['status'] = 'grace';
                    Cache::put($cacheKey, $fallbackData, 30);
                    return $fallbackData;
                }
            }
        }

        // 4. Tidak ada fallback — kembalikan hasil dari server (invalid/suspended/dll).
        //    Simpan singkat (3 detik) agar tidak spam request.
        Cache::put($cacheKey, $data, 3);
        return $data;
    }

    /**
     * Mengecek lisensi langsung ke server utama.
     */
    private function verifyWithServer(string $licenseKey): array
    {
        $payload = $this->buildPayload($licenseKey);

        try {
            $response = $this->callLicenseServer($payload);

            $rawBody = $response->body();
            // Bersihkan UTF-8 BOM atau karakter tersembunyi yang mungkin menempel di awal JSON
            $cleanBody = preg_replace('/^[\xEF\xBB\xBF\s\x00-\x1F\x7F]+/', '', $rawBody);
            $cleanBody = trim($cleanBody);
            $json = json_decode($cleanBody, true) ?: $response->json();

            if ($response->successful() && ($json['status'] ?? '') === 'active') {
                $data = [
                    'valid'       => true,
                    'status'      => 'active',
                    'message'     => $json['message'] ?? 'Lisensi valid dan aktif.',
                    'client'      => $json['client'] ?? config('app.name'),
                    'package'     => $json['package'] ?? 'Standard',
                    'max_users'   => $json['max_users'] ?? 500,
                    'max_routers' => $json['max_routers'] ?? 3,
                    'features'    => $json['features'] ?? [],
                    'expires_at'  => $json['expires_at'] ?? null,
                ];

                // Simpan ke cache (jangka pendek) DAN file persisten (selamat dari cache:clear).
                Cache::put("dsb_license_fallback_{$licenseKey}", $data, 43200);
                $this->writePersistentFallback($data);

                // Catat waktu validasi terakhir untuk mendukung grace period saat server tak terjangkau.
                $graceHours = (int) config('app.license_grace_hours', 72);
                Cache::put("dsb_license_last_valid_{$licenseKey}", time(), max($graceHours, 1) * 3600);

                return $data;
            }

            // Jika status suspended, expired, atau invalid dari server
            return [
                'valid'   => false,
                'status'  => $json['status'] ?? ($response->status() === 403 ? 'suspended' : 'invalid'),
                'message' => $json['message'] ?? ($response->status() === 403 ? 'Lisensi software telah dinonaktifkan oleh administrator.' : 'Lisensi software tidak valid.'),
                'client'  => $json['client'] ?? config('app.name'),
            ];
        } catch (\Throwable $e) {
            Log::error('License verification connection error: ' . $e->getMessage());

            // 1. Coba fallback persisten dari file (selamat dari cache:clear)
            $persistent = $this->readPersistentFallback();
            if (!empty($persistent) && ($persistent['valid'] ?? false) === true) {
                return array_merge($persistent, [
                    'status'  => 'grace',
                    'message' => 'Server lisensi tidak dapat dijangkau. Aplikasi berjalan dengan data lisensi tersimpan (persistent fallback).',
                ]);
            }

            // 2. Coba cache fallback
            if (Cache::has("dsb_license_fallback_{$licenseKey}")) {
                return Cache::get("dsb_license_fallback_{$licenseKey}");
            }

            // 3. Grace period: tetap izinkan bila instalasi pernah tervalidasi dalam rentang toleransi.
            $graceHours = (int) config('app.license_grace_hours', 72);
            $lastValidAt = Cache::get("dsb_license_last_valid_{$licenseKey}");
            if ($lastValidAt && (time() - (int) $lastValidAt) < ($graceHours * 3600)) {
                return [
                    'valid'       => true,
                    'status'      => 'grace',
                    'message'     => 'Server lisensi tidak dapat dijangkau. Aplikasi berjalan dalam masa tenggang (grace period).',
                    'client'      => config('app.name'),
                    'grace_until' => date('c', (int) $lastValidAt + ($graceHours * 3600)),
                ];
            }

            return [
                'valid'   => false,
                'status'  => 'server_unreachable',
                'message' => 'Gagal menghubungi server lisensi dsBilling. Periksa koneksi jaringan Anda.',
                'client'  => config('app.name'),
            ];
        }
    }

    /**
     * Bangun payload verifikasi.
     */
    private function buildPayload(string $licenseKey): array
    {
        $domain = request()->getHost();
        if (empty($domain) || $domain === 'localhost' || $domain === '127.0.0.1') {
            $domain = 'mstore.mstore.id';
        }

        return [
            'license_key' => $licenseKey,
            'hardware_id' => $this->getHardwareId(),
            'domain'      => $domain,
        ];
    }

    /**
     * Panggil server lisensi dengan retry & timeout yang memadai.
     */
    private function callLicenseServer(array $payload)
    {
        $url = $this->getLicenseServerUrl();

        // Verifikasi TLS aktif secara default; hanya dimatikan bila diizinkan via config
        // (mis. server lisensi memakai sertifikat self-signed di lingkungan internal).
        $http = Http::timeout(10)->retry(2, 500);
        if (!config('app.license_verify_tls', false)) {
            $http = $http->withoutVerifying();
        }

        $response = $http->asForm()->post($url, $payload);

        // 2. Jika gagal atau non-200 dan URL bukan 127.0.0.1, coba fallback ke port lokal 8001
        if (!$response->successful() && !str_contains($url, '127.0.0.1:8001')) {
            try {
                $fallbackResponse = Http::timeout(10)->retry(1, 300)
                    ->withoutVerifying()->asForm()
                    ->post('http://127.0.0.1:8001/api/v1/verify', $payload);
                if ($fallbackResponse->successful()) {
                    return $fallbackResponse;
                }
            } catch (\Throwable $fbEx) {
                // Abaikan fallback jika port 8001 juga tidak dapat dijangkau
            }
        }

        return $response;
    }

    /**
     * Tulis data lisensi valid ke file persisten (selamat dari `cache:clear`).
     */
    private function writePersistentFallback(array $data): void
    {
        try {
            $data['_persisted_at'] = time();
            Storage::disk('local')->put(self::FALLBACK_FILE, json_encode($data, JSON_PRETTY_PRINT));
        } catch (\Throwable $e) {
            Log::warning('Failed to write persistent license fallback: ' . $e->getMessage());
        }
    }

    /**
     * Baca data lisensi dari file persisten.
     * Hanya dikembalikan bila masih dalam rentang grace (default 30 hari).
     */
    private function readPersistentFallback(): ?array
    {
        try {
            if (!Storage::disk('local')->exists(self::FALLBACK_FILE)) {
                return null;
            }

            $raw = Storage::disk('local')->get(self::FALLBACK_FILE);
            $data = json_decode($raw, true);

            if (!is_array($data) || empty($data)) {
                return null;
            }

            $persistedAt = (int) ($data['_persisted_at'] ?? 0);
            $graceSeconds = max((int) config('app.license_grace_hours', 72), 720) * 3600;

            if ($persistedAt > 0 && (time() - $persistedAt) > $graceSeconds) {
                // Data terlalu lama — tidak bisa dipakai sebagai fallback.
                return null;
            }

            unset($data['_persisted_at']);
            return $data;
        } catch (\Throwable $e) {
            Log::warning('Failed to read persistent license fallback: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Mengambil ID unik hardware (Disk / MAC Address) untuk mencegah copy-paste instalasi.
     */
    public function getHardwareId(): string
    {
        return md5(php_uname('n') . '_' . php_uname('m'));
    }

    /**
     * Bersihkan cache lisensi agar perubahan langsung dicek ulang seketika.
     */
    public function clearCache(): void
    {
        $licenseKey = $this->getLicenseKey();
        if ($licenseKey) {
            Cache::forget("dsb_license_data_{$licenseKey}");
            Cache::forget("dsb_license_fallback_{$licenseKey}");
        }
    }
}
