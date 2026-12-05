<?php

namespace App\Services\Monitoring;

use App\Models\ACS\ACSDevice;
use App\Models\Customer\CustomerService;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\Router;
use App\Models\Setting;
use App\Services\Adapters\Monitoring\MikroTikDriver;
use App\Services\Telegram\TelegramService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class HotspotTr069MonitorService
{
    public function __construct(
        private ?TelegramService $telegram = null,
    ) {
        $this->telegram = $telegram ?? app(TelegramService::class);
    }

    /**
     * Ekstrak IP TR-069 valid dari ConnectionRequestURL atau ip_address ACSDevice.
     */
    public function extractTr069Ip(ACSDevice $device): ?string
    {
        $connUrl = trim((string) ($device->connection_request_url ?? ''));
        if ($connUrl !== '') {
            $host = parse_url($connUrl, PHP_URL_HOST);
            if ($host && $this->isValidMonitorIp((string) $host)) {
                return trim((string) $host);
            }
        }

        $ip = trim((string) ($device->ip_address ?? ''));
        if ($ip !== '' && $this->isValidMonitorIp($ip)) {
            return $ip;
        }

        return null;
    }

    /**
     * Pastikan ACSDevice ini milik pelanggan Hotspot (bukan PPPoE) dan kembalikan konteks lengkapnya.
     */
    public function resolveHotspotTr069Context(ACSDevice $device): ?array
    {
        $cs = $this->resolveCustomerService($device);
        if (!$cs) {
            return null;
        }

        $cs->loadMissing(['pppoeUser', 'hotspotUser.router', 'serviceProfile', 'service', 'customer']);

        $serviceType = strtolower((string) ($cs->serviceProfile?->service_type ?? $cs->service?->type ?? ''));

        // Pelanggan PPPoE dimonitor menggunakan IP PPPoE oleh RouterCollector, bukan di jalur Hotspot TR-069.
        if ($cs->pppoeUser !== null && $cs->hotspotUser === null) {
            return null;
        }
        if ($serviceType === 'pppoe' && $cs->hotspotUser === null) {
            return null;
        }

        $isHotspot = ($cs->hotspotUser !== null) || ($serviceType === 'hotspot');
        if (!$isHotspot) {
            return null;
        }

        $hotspotUser = $cs->hotspotUser;
        $router = $hotspotUser?->router;
        if (!$router && !empty($hotspotUser?->router_id)) {
            $router = Router::withoutGlobalScopes()->find($hotspotUser->router_id);
        }

        $username = trim((string) ($hotspotUser?->username ?? $cs->username ?? $device->serial_number ?? '-'));

        return [
            'device' => $device,
            'customer_service' => $cs,
            'hotspot_user' => $hotspotUser,
            'customer' => $cs->customer,
            'username' => $username !== '' ? $username : '-',
            'customer_name' => $cs->customer?->name,
            'tr069_ip' => $this->extractTr069Ip($device),
            'router' => $router,
            'router_name' => $router?->name,
        ];
    }

    public function isHotspotDevice(ACSDevice $device): bool
    {
        return $this->resolveHotspotTr069Context($device) !== null;
    }

    /**
     * Inisialisasi baseline status IP TR-069 tanpa memicu spam saat deploy awal.
     */
    public function seedBaselineIfUnset(ACSDevice $device, string $status = 'UP'): void
    {
        $stateKey = $this->stateCacheKey((int) $device->id, (string) $device->uuid);
        if (Cache::has($stateKey)) {
            return;
        }

        $context = $this->resolveHotspotTr069Context($device);
        if (!$context) {
            return;
        }

        $targetState = $this->normalizeState($status);
        Cache::put($stateKey, [
            'status' => $targetState,
            'ip' => $context['tr069_ip'] ?? '-',
            'updated_at' => now()->timestamp,
        ], now()->addDays(7));
    }

    /**
     * Kirim notifikasi UP/DOWN ke Telegram untuk pelanggan Hotspot berdasarkan IP TR-069
     * dengan deduplikasi transisi state agar tidak spam berulang.
     */
    public function notifyStateTransition(
        ACSDevice $device,
        string $newStatus,
        string $source = 'tr069',
        ?string $details = null,
        ?string $routerNameOverride = null
    ): bool {
        if (!(bool) Setting::getValue('telegram.notify_hotspot_tr069', true)) {
            return false;
        }

        $context = $this->resolveHotspotTr069Context($device);
        if (!$context) {
            return false;
        }

        $targetState = $this->normalizeState($newStatus);
        $ipDisplay = $context['tr069_ip'] ?: '-';

        $stateKey = $this->stateCacheKey((int) $device->id, (string) $device->uuid);
        $prev = Cache::get($stateKey);

        if (is_array($prev) && ($prev['status'] ?? null) === $targetState) {
            $ipChangedWhileUp = ($targetState === 'UP' && $ipDisplay !== '-' && ($prev['ip'] ?? null) !== $ipDisplay);
            if (!$ipChangedWhileUp) {
                return false;
            }
        }

        Cache::put($stateKey, [
            'status' => $targetState,
            'ip' => $ipDisplay,
            'source' => $source,
            'updated_at' => now()->timestamp,
        ], now()->addDays(7));

        $deviceSerial = trim((string) ($device->serial_number ?: $device->mac_address ?: $device->uuid ?: '-'));

        $this->telegram?->sendHotspotTr069Alert(
            $context['username'],
            $ipDisplay,
            $targetState,
            $deviceSerial,
            $context['customer_name'],
            $routerNameOverride ?: $context['router_name'],
            $details
        );

        return true;
    }

    /**
     * Cek aktif IP TR-069 pelanggan Hotspot milik router tertentu via /tool/ping MikroTik.
     * Hanya menandai DOWN via ping jika IP TR-069 sebelumnya terbukti merespons ICMP ping
     * (menghindari false-offline pada ONT yang memblokir WAN ICMP firewall).
     */
    public function probeRouterHotspotDevices(Router $router, MikroTikDriver $driver): void
    {
        if (!(bool) Setting::getValue('telegram.notify_hotspot_tr069', true)) {
            return;
        }

        $hotspotUsers = HotspotUser::query()
            ->withoutGlobalScopes()
            ->where('router_id', $router->id)
            ->where('status', 'active')
            ->with([
                'customerService.pppoeUser',
                'customerService.hotspotUser',
                'customerService.serviceProfile',
                'customerService.service',
                'customerService.customer',
                'customerService.acsDevice',
                'customerService.onu.acsDevice',
            ])
            ->get();

        if ($hotspotUsers->isEmpty()) {
            return;
        }

        $targets = [];
        foreach ($hotspotUsers as $hotspotUser) {
            $cs = $hotspotUser->customerService;
            if (!$cs) {
                continue;
            }

            $device = $this->findAcsDeviceForService($cs);
            if (!$device || isset($targets[$device->id])) {
                continue;
            }

            $tr069Ip = $this->extractTr069Ip($device);
            if (!$tr069Ip) {
                continue;
            }

            $targets[$device->id] = [
                'device' => $device,
                'ip' => $tr069Ip,
            ];
        }

        if (empty($targets)) {
            return;
        }

        $startedAt = microtime(true);

        foreach ($targets as $target) {
            // Batasi total waktu probing per router agar siklus polling 1 menit tidak menumpuk
            if ((microtime(true) - $startedAt) > 20.0) {
                Log::info("[HotspotTr069Monitor] Time budget reached for router {$router->name}, deferring remaining probes.");
                break;
            }

            /** @var ACSDevice $device */
            $device = $target['device'];
            $tr069Ip = $target['ip'];
            $pingSupportedKey = $this->pingCacheKey((int) $device->id, (string) $device->uuid);
            $stateKey = $this->stateCacheKey((int) $device->id, (string) $device->uuid);

            $reachable = $driver->pingHost($router, $tr069Ip, 2);
            if ($reachable === null) {
                continue;
            }

            if ($reachable === true) {
                Cache::put($pingSupportedKey, true, now()->addDays(7));

                $hasPrevState = Cache::has($stateKey);
                $wasOnline = in_array($device->status, ['online', 'active'], true);

                // Observer murni: JANGAN menulis status/last_contact ACSDevice di jalur ping.
                // SSOT status & kesegaran perangkat tetap Inform GenieACS (AcsMonitorAlarms/MonitoringService);
                // menulisnya di sini menyebabkan konflik dua-penulis (flapping) dan memasking deteksi stale.
                // Hanya lengkapi ip_address bila masih kosong (enrichment tanpa menimpa data Inform).
                if (empty($device->ip_address) || $device->ip_address === '0.0.0.0') {
                    $device->update(['ip_address' => $tr069Ip]);
                }

                if (!$hasPrevState && $wasOnline) {
                    $this->seedBaselineIfUnset($device, 'UP');
                    continue;
                }

                $this->notifyStateTransition(
                    $device,
                    'UP',
                    'ping',
                    'IP TR-069 kembali merespons ping dari router MikroTik.',
                    $router->name ?? null
                );
            } else {
                // Jangan nyatakan DOWN lewat ping bila ONT belum pernah terbukti mengizinkan ICMP
                if (!Cache::has($pingSupportedKey)) {
                    continue;
                }

                // Konfirmasi cepat 1 paket tambahan untuk mencegah false alarm jitter 1 detik
                if ($driver->pingHost($router, $tr069Ip, 1) === true) {
                    continue;
                }

                // Jangan timpa status via ping bila perangkat masih aktif melapor via Inform
                // (kemungkinan besar hanya ICMP yang diblokir, bukan perangkat benar-benar down).
                if (!$this->isInformStale($device)) {
                    continue;
                }

                $this->notifyStateTransition(
                    $device,
                    'DOWN',
                    'ping',
                    'IP TR-069 tidak merespons ping dari router MikroTik.',
                    $router->name ?? null
                );
            }
        }
    }

    private function resolveCustomerService(ACSDevice $device): ?CustomerService
    {
        if ($device->customer_service_id) {
            $cs = $device->relationLoaded('customerService') && $device->customerService
                ? $device->customerService
                : CustomerService::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])->find($device->customer_service_id);
            if ($cs) {
                return $cs;
            }
        }

        if ($device->onu_id) {
            $cs = CustomerService::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
                ->where('onu_id', $device->onu_id)
                ->first();
            if ($cs) {
                return $cs;
            }
        }

        $onu = $device->resolved_onu;
        if ($onu) {
            return $onu->customerService
                ?? CustomerService::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])->where('onu_id', $onu->id)->first();
        }

        return null;
    }

    private function findAcsDeviceForService(CustomerService $cs): ?ACSDevice
    {
        if ($cs->relationLoaded('acsDevice') && $cs->acsDevice) {
            return $cs->acsDevice;
        }

        $direct = ACSDevice::withoutGlobalScopes()
            ->where('customer_service_id', $cs->id)
            ->first();
        if ($direct) {
            return $direct;
        }

        if ($cs->onu_id) {
            $byOnu = ACSDevice::withoutGlobalScopes()
                ->where('onu_id', $cs->onu_id)
                ->first();
            if ($byOnu) {
                return $byOnu;
            }

            if ($cs->onu && $cs->onu->acsDevice) {
                return $cs->onu->acsDevice;
            }
        }

        $genieId = $cs->attributes['genieacs_device_id'] ?? null;
        if (is_string($genieId) && trim($genieId) !== '') {
            return ACSDevice::withoutGlobalScopes()
                ->where('uuid', trim($genieId))
                ->orWhere('serial_number', trim($genieId))
                ->first();
        }

        return null;
    }

    private function normalizeState(string $status): string
    {
        $upper = strtoupper(trim($status));
        return in_array($upper, ['UP', 'ONLINE', 'ACTIVE', 'RECOVERED', 'CONNECTED'], true) ? 'UP' : 'DOWN';
    }

    /**
     * Ambang batas online TR-069 (SSOT sama dengan MonitoringService) untuk menilai
     * apakah perangkat masih aktif melapor via Inform. Jika belum stale, jalur ping
     * tidak boleh menurunkan status (hanya ICMP yang kemungkinan diblokir).
     */
    private function isInformStale(ACSDevice $device): bool
    {
        $lastInform = $device->last_inform;
        if (!$lastInform) {
            return true;
        }

        $threshold = \App\Services\ACS\MonitoringService::computeOnlineThresholdSeconds();

        return $lastInform->lt(now()->subSeconds($threshold));
    }

    /**
     * Cache key untuk state UP/DOWN terakhir pelanggan Hotspot (deduplikasi transisi).
     */
    private function stateCacheKey(int $deviceId, string $uuid): string
    {
        $ref = trim($uuid) !== '' ? trim($uuid) : (string) $deviceId;

        return "hotspot_tr069_state_{$ref}";
    }

    /**
     * Cache key penanda bahwa IP TR-069 perangkat terbukti pernah merespons ICMP ping.
     * Hanya perangkat yang lulus penanda ini yang boleh ditandai DOWN via jalur ping.
     */
    private function pingCacheKey(int $deviceId, string $uuid): string
    {
        $ref = trim($uuid) !== '' ? trim($uuid) : (string) $deviceId;

        return "hotspot_tr069_ping_supported_{$ref}";
    }

    private function isValidMonitorIp(string $ip): bool
    {
        return !in_array($ip, ['0.0.0.0', '127.0.0.1', '::1'], true)
            && filter_var($ip, FILTER_VALIDATE_IP) !== false;
    }

    private function stateCacheKey(int $deviceId, string $uuid = ''): string
    {
        return 'hotspot_tr069.state.' . Setting::getCacheKey() . '.' . $deviceId . '.' . md5($uuid);
    }

    private function pingCacheKey(int $deviceId, string $uuid = ''): string
    {
        return 'hotspot_tr069.ping.' . Setting::getCacheKey() . '.' . $deviceId . '.' . md5($uuid);
    }
}
