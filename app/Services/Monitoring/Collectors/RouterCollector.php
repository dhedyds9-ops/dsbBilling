<?php

namespace App\Services\Monitoring\Collectors;

use App\Models\ISP\Router;
use App\Services\Monitoring\BaseCollector;
use App\Services\Adapters\Monitoring\MikroTikDriver;
use App\Models\ISP\RouterMonitoringLog;
use App\Models\ISP\PppActiveSession;
use App\Models\ISP\HotspotActiveSession;
use App\Models\ISP\QueueMonitoringLog;
use App\Services\ISP\Session\OnlineSessionStore;
use App\Services\Monitoring\AlertEngine;
use App\Support\UptimeParser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RouterCollector extends BaseCollector
{
    /** Cooldown (detik) untuk mencegah spam transisi PPPoE UP/DOWN yang berulang cepat. */
    private const PPPOE_TRANSITION_COOLDOWN_SECONDS = 300;

    /** Cooldown (detik) untuk mencegah spam transisi sesi Hotspot UP/DOWN yang berulang cepat. */
    private const HOTSPOT_TRANSITION_COOLDOWN_SECONDS = 300;

    public function __construct(
        private MikroTikDriver $driver,
        private AlertEngine $alertEngine,
        private OnlineSessionStore $onlineSessionStore,
        private ?\App\Services\Telegram\TelegramService $telegram = null,
    ) {
        $this->telegram = $telegram ?? app(\App\Services\Telegram\TelegramService::class);
    }
    
    public function collect(): void
    {
        $activeRouters = Router::active()->get();
        
        foreach ($activeRouters as $router) {
            $this->collectSingleRouter($router);
        }
    }
    
    public function getName(): string
    {
        return 'router';
    }
    
    private function collectSingleRouter(Router $router): void
    {
        try {
            $isOnline = $this->driver->ping($router);
            
            // Retry once with a brief 500ms delay to prevent false alarms during transient CPU spike
            if (!$isOnline) {
                usleep(500000);
                $isOnline = $this->driver->ping($router);
            }
            
            if (!$isOnline) {
                $this->saveMonitoringLog($router, [
                    'is_online' => false,
                    'error_message' => 'Router is offline',
                ]);
                
                $this->updateCache($router, false, 'Router is offline');
                
                // Cek apakah alarm OFFLINE sudah aktif sebelumnya (untuk mencegah spam alert tiap menit)
                $existingOpenAlarm = \App\Models\Alarm::where('source_type', Router::class)
                    ->where('source_id', $router->id)
                    ->where('title', 'Router is offline')
                    ->where('status', 'open')
                    ->first();

                $this->alertEngine->createAlert(
                    'critical',
                    $router,
                    'Router is offline',
                    "Router {$router->name} is not responding to pings",
                    ['ip' => $router->ip_address]
                );

                // Kirim notifikasi Telegram saat transisi pertama kali menjadi offline
                if (!$existingOpenAlarm) {
                    try {
                        $this->telegram?->sendNetworkDeviceAlert(
                            $router->name ?? 'MikroTik ' . $router->code,
                            $router->ip_address ?? '-',
                            'OFFLINE',
                            "Router MikroTik tidak merespons ping / API connection timeout. Mohon periksa fisik perangkat atau uplink transmisi.",
                            'Router MikroTik'
                        );
                    } catch (\Throwable $te) {
                        \Illuminate\Support\Facades\Log::warning('[RouterCollector] Telegram alert offline failed: ' . $te->getMessage());
                    }
                }
                
                return;
            }

            // Auto-resolve any previous offline/monitoring error alerts when router is confirmed online
            $prevOfflineAlarms = \App\Models\Alarm::where('source_type', Router::class)
                ->where('source_id', $router->id)
                ->whereIn('title', ['Router is offline', 'Router monitoring error'])
                ->where('status', 'open')
                ->get();

            if ($prevOfflineAlarms->isNotEmpty()) {
                \App\Models\Alarm::where('source_type', Router::class)
                    ->where('source_id', $router->id)
                    ->whereIn('title', ['Router is offline', 'Router monitoring error'])
                    ->where('status', 'open')
                    ->update(['status' => 'resolved', 'resolved_at' => now()]);

                // Kirim notifikasi Telegram pemulihan (transisi DOWN -> UP)
                try {
                    $this->telegram?->sendNetworkDeviceAlert(
                        $router->name ?? 'MikroTik ' . $router->code,
                        $router->ip_address ?? '-',
                        'ONLINE',
                        "Koneksi ke Router telah pulih dan kembali merespons dengan normal.",
                        'Router MikroTik'
                    );
                } catch (\Throwable $te) {
                    \Illuminate\Support\Facades\Log::warning('[RouterCollector] Telegram alert recovery failed: ' . $te->getMessage());
                }
            }
            
            $baselineCacheKey = "pppoe_baseline_ready_{$router->id}";
            $hasPppBaseline = Cache::has($baselineCacheKey)
                || PppActiveSession::query()->where('router_id', $router->id)->exists()
                || RouterMonitoringLog::query()->where('router_id', $router->id)->where('is_online', true)->exists();

            $systemInfo = $this->driver->getSystemInfo($router);
            $pppSessions = $this->driver->getPPPActive($router);
            $hotspotSessions = $this->driver->getHotspotActive($router);
            $queueStats = $this->driver->getQueueStats($router);
            
            // Fetch traffic from interfaces to populate rx_bps and tx_bps
            $interfaceStats = $this->driver->getInterfaceStats($router);
            $totalRxBps = 0;
            $totalTxBps = 0;
            foreach ($interfaceStats as $iface) {
                // Sum all interface traffic. Since a router routes between interfaces, 
                // total traffic / 2 is a good proxy for throughput if WAN isn't specified.
                $totalRxBps += (int)($iface['rx-bps'] ?? 0);
                $totalTxBps += (int)($iface['tx-bps'] ?? 0);
            }
            
            // If interface traffic returned 0, fallback to active queues or sessions rates
            if ($totalRxBps === 0 && $totalTxBps === 0) {
                foreach ($queueStats as $q) {
                    $totalRxBps += (int)($q['rate_down'] ?? 0);
                    $totalTxBps += (int)($q['rate_up'] ?? 0);
                }
                if ($totalRxBps === 0 && $totalTxBps === 0) {
                    foreach ($pppSessions as $s) {
                        $totalRxBps += (int)($s['rate_down'] ?? 0);
                        $totalTxBps += (int)($s['rate_up'] ?? 0);
                    }
                }
                $finalRx = $totalRxBps;
                $finalTx = $totalTxBps;
            } else {
                $finalRx = (int)($totalRxBps / 2);
                $finalTx = (int)($totalTxBps / 2);
            }
            
            $healthScore = $this->calculateHealthScore($systemInfo);
            
            // Save monitoring log
            $this->saveMonitoringLog($router, [
                'is_online' => true,
                'identity' => $systemInfo['identity'] ?? null,
                'version' => $systemInfo['version'] ?? null,
                'cpu' => $systemInfo['cpu'] ?? null,
                'cpu_load' => $systemInfo['cpu_load'] ?? 0,
                'free_memory' => $systemInfo['free_memory'] ?? 0,
                'total_memory' => $systemInfo['total_memory'] ?? 0,
                'uptime' => $systemInfo['uptime'] ?? null,
                'error_message' => $systemInfo['error'] ?? null,
                'rx_bps' => $finalRx,
                'tx_bps' => $finalTx,
            ]);
            
            $updateData = [
                'last_seen_at' => now(),
                'routeros_version' => $systemInfo['version'] ?? null,
            ];
            if ($router->status !== 'inactive' && $router->status !== Router::STATUS_DISABLED) {
                $updateData['status'] = 'active';
            }
            $router->update($updateData);
            
            $this->updatePppSessions($router, $pppSessions, $hasPppBaseline);
            Cache::put($baselineCacheKey, true, now()->addDays(7));

            // Sesi Hotspot pelanggan juga bersumber dari MikroTik (/ip/hotspot/active),
            // bukan dari ping/Inform TR-069. Baseline mencegah spam UP saat deploy awal.
            $hotspotBaselineKey = "hotspot_baseline_ready_{$router->id}";
            $hasHotspotBaseline = Cache::has($hotspotBaselineKey)
                || HotspotActiveSession::query()->where('router_id', $router->id)->exists();
            $this->updateHotspotSessions($router, $hotspotSessions, $hasHotspotBaseline);
            Cache::put($hotspotBaselineKey, true, now()->addDays(7));

            $this->updateQueueStats($router, $queueStats);
            
            // Update cache with standardized key
            $this->updateCache($router, true, null, [
                'system_info' => $systemInfo,
                'ppp_sessions' => $pppSessions,
                'hotspot_sessions' => $hotspotSessions,
                'queue_stats' => $queueStats,
                'health_score' => $healthScore,
                'last_updated' => now()->timestamp,
            ]);
            
            // Check for alerts
            $this->checkAlerts($router, $systemInfo, $healthScore);
            
        } catch (\Throwable $e) {
            $this->saveMonitoringLog($router, [
                'is_online' => false,
                'error_message' => $e->getMessage(),
            ]);
            
            $this->updateCache($router, false, $e->getMessage());

            $existingOpenAlarm = \App\Models\Alarm::where('source_type', Router::class)
                ->where('source_id', $router->id)
                ->whereIn('title', ['Router is offline', 'Router monitoring error'])
                ->where('status', 'open')
                ->first();
            
            $this->alertEngine->createAlert(
                'warning',
                $router,
                'Router monitoring error',
                "Monitoring for router {$router->name} failed: {$e->getMessage()}",
                ['exception' => $e->getMessage()]
            );

            if (!$existingOpenAlarm) {
                try {
                    $this->telegram?->sendNetworkDeviceAlert(
                        $router->name ?? 'MikroTik ' . $router->code,
                        $router->ip_address ?? '-',
                        'OFFLINE',
                        "Gagal mengambil data API Router MikroTik: {$e->getMessage()}",
                        'Router MikroTik'
                    );
                } catch (\Throwable $te) {
                    \Illuminate\Support\Facades\Log::warning('[RouterCollector] Telegram alert error failed: ' . $te->getMessage());
                }
            }
        }
    }
    
    private function saveMonitoringLog(Router $router, array $data): void
    {
        RouterMonitoringLog::create([
            'router_id' => $router->id,
            ...$data
        ]);
    }
    
    private function updatePppSessions(Router $router, array $sessions, bool $emitAlerts = false): void
    {
        $compositeKeys = [];
        $now = now();
        $previousSessions = collect();

        DB::transaction(function () use ($router, $sessions, &$compositeKeys, $now, &$previousSessions) {
            $previousSessions = PppActiveSession::query()
                ->where('router_id', $router->id)
                ->get(['id', 'router_id', 'name', 'caller_id', 'address']);

            foreach ($sessions as $session) {
                $name = (string)($session['name'] ?? '');
                $callerId = (string)($session['caller_id'] ?? '');
                $address = (string)($session['address'] ?? '');
                $uptime = (string)($session['uptime'] ?? '');
                $startedAt = UptimeParser::toDateTime($uptime);

                $key = "{$router->id}|{$name}|{$callerId}|{$address}";
                $compositeKeys[] = $key;

                PppActiveSession::query()->updateOrCreate(
                    [
                        'router_id' => $router->id,
                        'name' => $name,
                        'caller_id' => $callerId,
                        'address' => $address,
                    ],
                    [
                        'service' => $session['service'] ?? null,
                        'uptime' => $uptime,
                        'bytes_in' => (int)($session['bytes_in'] ?? 0),
                        'bytes_out' => (int)($session['bytes_out'] ?? 0),
                        'packets_in' => (int)($session['packets_in'] ?? 0),
                        'packets_out' => (int)($session['packets_out'] ?? 0),
                        'rate_up' => $session['rate_up'] ?? null,
                        'rate_down' => $session['rate_down'] ?? null,
                        'session_started_at' => $startedAt,
                        'updated_at' => $now,
                    ]
                );
            }

            if (count($compositeKeys) > 0) {
                $existing = PppActiveSession::query()
                    ->where('router_id', $router->id)
                    ->get(['id', 'router_id', 'name', 'caller_id', 'address']);

                $toDeleteIds = $existing->filter(function ($row) use ($compositeKeys) {
                    $k = "{$row->router_id}|{$row->name}|{$row->caller_id}|{$row->address}";
                    return !in_array($k, $compositeKeys, true);
                })->pluck('id')->all();

                if (count($toDeleteIds) > 0) {
                    PppActiveSession::query()->whereIn('id', $toDeleteIds)->delete();
                }
            } else {
                PppActiveSession::query()->where('router_id', $router->id)->delete();
            }
        });

        try {
            $this->onlineSessionStore->upsertPppoeFromRouter($router, $sessions);
        } catch (\Throwable $e) {
            Cache::driver('array');
            \Illuminate\Support\Facades\Log::warning('OnlineSession PPPoE sync non-fatal', ['router' => $router->name, 'err' => $e->getMessage()]);
        }

        if ($emitAlerts && (bool) \App\Models\Setting::getValue('telegram.notify_pppoe_sessions', true)) {
            $this->notifyPppoeSessionTransitions($router, $previousSessions, $sessions);
        }
    }

    private function notifyPppoeSessionTransitions(Router $router, $previousSessions, array $currentSessions): void
    {
        $prevByKey = [];
        foreach ($previousSessions as $row) {
            $name = trim((string) ($row->name ?? ''));
            if ($name === '') {
                continue;
            }
            $address = trim((string) ($row->address ?? ''));
            $prevByKey["{$name}|{$address}"] = [
                'name' => $name,
                'address' => $address,
                'caller_id' => trim((string) ($row->caller_id ?? '')),
            ];
        }

        $currByKey = [];
        foreach ($currentSessions as $session) {
            $name = trim((string) ($session['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $address = trim((string) ($session['address'] ?? ''));
            $currByKey["{$name}|{$address}"] = [
                'name' => $name,
                'address' => $address,
                'caller_id' => trim((string) ($session['caller_id'] ?? '')),
            ];
        }

        $downSessions = array_diff_key($prevByKey, $currByKey);
        $upSessions = array_diff_key($currByKey, $prevByKey);

        if (empty($downSessions) && empty($upSessions)) {
            return;
        }

        $usernames = collect($downSessions)
            ->merge($upSessions)
            ->pluck('name')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $customerNames = [];
        if (!empty($usernames)) {
            try {
                $customerNames = \App\Models\ISP\PPPoEUser::query()
                    ->withoutGlobalScopes()
                    ->with('customerService.customer')
                    ->whereIn('username', $usernames)
                    ->get()
                    ->mapWithKeys(fn ($u) => [$u->username => $u->customerService?->customer?->name])
                    ->all();
            } catch (\Throwable) {
                $customerNames = [];
            }
        }

        $routerLabel = $router->name ?? 'MikroTik ' . $router->code;

        foreach ($downSessions as $item) {
            if (!$this->shouldPublishPppoeTransition($item['name'], 'DOWN')) {
                continue;
            }
            try {
                $this->telegram?->sendPppoeSessionAlert(
                    $item['name'],
                    $item['address'] !== '' ? $item['address'] : '-',
                    'DOWN',
                    $routerLabel,
                    $customerNames[$item['name']] ?? null,
                    $item['caller_id'] !== '' ? $item['caller_id'] : null
                );
            } catch (\Throwable $te) {
                \Illuminate\Support\Facades\Log::warning('[RouterCollector] Telegram PPPoE DOWN alert failed: ' . $te->getMessage());
            }
        }

        foreach ($upSessions as $item) {
            if (!$this->shouldPublishPppoeTransition($item['name'], 'UP')) {
                continue;
            }
            try {
                $this->telegram?->sendPppoeSessionAlert(
                    $item['name'],
                    $item['address'] !== '' ? $item['address'] : '-',
                    'UP',
                    $routerLabel,
                    $customerNames[$item['name']] ?? null,
                    $item['caller_id'] !== '' ? $item['caller_id'] : null
                );
            } catch (\Throwable $te) {
                \Illuminate\Support\Facades\Log::warning('[RouterCollector] Telegram PPPoE UP alert failed: ' . $te->getMessage());
            }
        }
    }

    /**
     * Dedup + cooldown transisi sesi PPPoE per-tenant/per-username.
     * Mencegah spam saat sesi flapping (UP/DOWN berulang) dalam jendela cooldown.
     */
    private function shouldPublishPppoeTransition(string $username, string $status): bool
    {
        $tenant = (string) ($_SERVER['TENANT_NAME'] ?? $_SERVER['TENANT_MODE'] ?? 'central');
        $key = 'telegram:pppoe:last:' . $tenant . ':' . md5($username);

        $published = Cache::get($key);
        if (is_array($published)
            && ($published['status'] ?? null) === $status
            && (now()->timestamp - (int) ($published['at'] ?? 0)) < self::PPPOE_TRANSITION_COOLDOWN_SECONDS
        ) {
            return false;
        }

        Cache::put($key, ['status' => $status, 'at' => now()->timestamp], now()->addHour());

        return true;
    }
    
    private function updateHotspotSessions(Router $router, array $sessions, bool $emitAlerts = false): void
    {
        $compositeKeys = [];
        $now = now();
        $previousSessions = collect();

        DB::transaction(function () use ($router, $sessions, &$compositeKeys, $now, &$previousSessions) {
            $previousSessions = HotspotActiveSession::query()
                ->where('router_id', $router->id)
                ->get(['id', 'router_id', 'user', 'mac_address', 'address', 'server']);

            foreach ($sessions as $session) {
                $user = (string)($session['user'] ?? '');
                $mac = (string)($session['mac_address'] ?? '');
                $address = (string)($session['address'] ?? '');
                $server = (string)($session['server'] ?? '');
                $uptime = (string)($session['uptime'] ?? '');
                $startedAt = UptimeParser::toDateTime($uptime);

                $key = "{$router->id}|{$user}|{$mac}|{$address}|{$server}";
                $compositeKeys[] = $key;

                HotspotActiveSession::query()->updateOrCreate(
                    [
                        'router_id' => $router->id,
                        'user' => $user,
                        'mac_address' => $mac,
                        'address' => $address,
                        'server' => $server,
                    ],
                    [
                        'login_by' => $session['login_by'] ?? null,
                        'uptime' => $uptime,
                        'bytes_in' => (int)($session['bytes_in'] ?? 0),
                        'bytes_out' => (int)($session['bytes_out'] ?? 0),
                        'session_started_at' => $startedAt,
                        'updated_at' => $now,
                    ]
                );
            }

            if (count($compositeKeys) > 0) {
                $existing = HotspotActiveSession::query()
                    ->where('router_id', $router->id)
                    ->get(['id', 'router_id', 'user', 'mac_address', 'address', 'server']);

                $toDeleteIds = $existing->filter(function ($row) use ($compositeKeys) {
                    $k = "{$row->router_id}|{$row->user}|{$row->mac_address}|{$row->address}|{$row->server}";
                    return !in_array($k, $compositeKeys, true);
                })->pluck('id')->all();

                if (count($toDeleteIds) > 0) {
                    HotspotActiveSession::query()->whereIn('id', $toDeleteIds)->delete();
                }
            } else {
                HotspotActiveSession::query()->where('router_id', $router->id)->delete();
            }
        });

        try {
            $this->onlineSessionStore->upsertHotspotFromRouter($router, $sessions);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('OnlineSession Hotspot sync non-fatal', ['router' => $router->name, 'err' => $e->getMessage()]);
        }

        if ($emitAlerts && (bool) \App\Models\Setting::getValue('telegram.notify_hotspot_sessions', true)) {
            $this->notifyHotspotSessionTransitions($router, $previousSessions, $sessions);
        }
    }

    private function notifyHotspotSessionTransitions(Router $router, $previousSessions, array $currentSessions): void
    {
        $prevByKey = [];
        foreach ($previousSessions as $row) {
            $user = trim((string) ($row->user ?? ''));
            if ($user === '') {
                continue;
            }
            $mac = trim((string) ($row->mac_address ?? ''));
            $address = trim((string) ($row->address ?? ''));
            $prevByKey["{$user}|{$mac}|{$address}"] = [
                'user' => $user,
                'mac' => $mac,
                'address' => $address,
            ];
        }

        $currByKey = [];
        foreach ($currentSessions as $session) {
            $user = trim((string) ($session['user'] ?? ''));
            if ($user === '') {
                continue;
            }
            $mac = trim((string) ($session['mac_address'] ?? ''));
            $address = trim((string) ($session['address'] ?? ''));
            $currByKey["{$user}|{$mac}|{$address}"] = [
                'user' => $user,
                'mac' => $mac,
                'address' => $address,
            ];
        }

        $downSessions = array_diff_key($prevByKey, $currByKey);
        $upSessions = array_diff_key($currByKey, $prevByKey);

        if (empty($downSessions) && empty($upSessions)) {
            return;
        }

        $usernames = collect($downSessions)
            ->merge($upSessions)
            ->pluck('user')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $customerNames = [];
        if (!empty($usernames)) {
            try {
                $customerNames = \App\Models\ISP\HotspotUser::query()
                    ->withoutGlobalScopes()
                    ->with('customerService.customer')
                    ->whereIn('username', $usernames)
                    ->get()
                    ->mapWithKeys(fn ($u) => [$u->username => $u->customerService?->customer?->name])
                    ->all();
            } catch (\Throwable) {
                $customerNames = [];
            }
        }

        $routerLabel = $router->name ?? 'MikroTik ' . $router->code;

        foreach ($downSessions as $item) {
            if (!$this->shouldPublishHotspotTransition($item['user'], 'DOWN')) {
                continue;
            }
            try {
                $this->telegram?->sendHotspotSessionAlert(
                    $item['user'],
                    $item['address'] !== '' ? $item['address'] : '-',
                    'DOWN',
                    $routerLabel,
                    $customerNames[$item['user']] ?? null,
                    $item['mac'] !== '' ? $item['mac'] : null
                );
            } catch (\Throwable $te) {
                \Illuminate\Support\Facades\Log::warning('[RouterCollector] Telegram Hotspot DOWN alert failed: ' . $te->getMessage());
            }
        }

        foreach ($upSessions as $item) {
            if (!$this->shouldPublishHotspotTransition($item['user'], 'UP')) {
                continue;
            }
            try {
                $this->telegram?->sendHotspotSessionAlert(
                    $item['user'],
                    $item['address'] !== '' ? $item['address'] : '-',
                    'UP',
                    $routerLabel,
                    $customerNames[$item['user']] ?? null,
                    $item['mac'] !== '' ? $item['mac'] : null
                );
            } catch (\Throwable $te) {
                \Illuminate\Support\Facades\Log::warning('[RouterCollector] Telegram Hotspot UP alert failed: ' . $te->getMessage());
            }
        }
    }

    /**
     * Dedup + cooldown transisi sesi Hotspot per-tenant/per-username.
     * Mencegah spam saat sesi flapping (UP/DOWN berulang) dalam jendela cooldown.
     */
    private function shouldPublishHotspotTransition(string $username, string $status): bool
    {
        $tenant = (string) ($_SERVER['TENANT_NAME'] ?? $_SERVER['TENANT_MODE'] ?? 'central');
        $key = 'telegram:hotspot:last:' . $tenant . ':' . md5($username);

        $published = Cache::get($key);
        if (is_array($published)
            && ($published['status'] ?? null) === $status
            && (now()->timestamp - (int) ($published['at'] ?? 0)) < self::HOTSPOT_TRANSITION_COOLDOWN_SECONDS
        ) {
            return false;
        }

        Cache::put($key, ['status' => $status, 'at' => now()->timestamp], now()->addHour());

        return true;
    }
    
    private function updateQueueStats(Router $router, array $queues): void
    {
        QueueMonitoringLog::where('router_id', $router->id)->delete();
        
        foreach ($queues as $queue) {
            QueueMonitoringLog::create([
                'router_id' => $router->id,
                'queue_name' => $queue['queue_name'] ?? null,
                'target' => $queue['target'] ?? null,
                'max_limit' => $queue['max_limit'] ?? null,
                'burst_limit' => $queue['burst_limit'] ?? null,
                'limit_at' => $queue['limit_at'] ?? null,
                'bytes_in' => $queue['bytes_in'] ?? 0,
                'bytes_out' => $queue['bytes_out'] ?? 0,
                'packets_in' => $queue['packets_in'] ?? 0,
                'packets_out' => $queue['packets_out'] ?? 0,
                'rate_up' => $queue['rate_up'] ?? null,
                'rate_down' => $queue['rate_down'] ?? null,
            ]);
        }
    }
    
    private function updateCache(Router $router, bool $isOnline, ?string $error = null, array $data = []): void
    {
        try {
            $cacheKey = $this->getCacheKey('router', (string)$router->id);
            $cacheData = [
                'is_online' => $isOnline,
                'error_message' => $error,
                ...$data,
            ];
            
            $this->putToCache($cacheKey, $cacheData);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("RouterCollector: Cache update failed non-fatal for router {$router->name}: " . $e->getMessage());
        }
    }
    
    private function calculateHealthScore(array $systemInfo): int
    {
        $score = 100;
        
        // CPU load penalty
        $cpuLoad = $systemInfo['cpu_load'] ?? 0;
        if ($cpuLoad > 90) {
            $score -= 30;
        } elseif ($cpuLoad > 70) {
            $score -= 15;
        } elseif ($cpuLoad > 50) {
            $score -= 5;
        }
        
        // Memory usage penalty
        $freeMemory = $systemInfo['free_memory'] ?? 0;
        $totalMemory = $systemInfo['total_memory'] ?? 1;
        if ($totalMemory > 0) {
            $memoryUsagePercent = (($totalMemory - $freeMemory) / $totalMemory) * 100;
            
            if ($memoryUsagePercent > 90) {
                $score -= 20;
            } elseif ($memoryUsagePercent > 70) {
                $score -= 10;
            } elseif ($memoryUsagePercent > 50) {
                $score -= 5;
            }
        }
        
        return max(0, $score);
    }
    
    private function checkAlerts(Router $router, array $systemInfo, int $healthScore): void
    {
        // CPU load alert
        $cpuLoad = (int)($systemInfo['cpu_load'] ?? 0);
        if ($cpuLoad > 90) {
            $this->alertEngine->createAlert(
                'critical',
                $router,
                'High CPU usage',
                "Router {$router->name} has CPU load at {$cpuLoad}%",
                ['cpu_load' => $cpuLoad]
            );
        } elseif ($cpuLoad > 70) {
            $this->alertEngine->createAlert(
                'warning',
                $router,
                'Elevated CPU usage',
                "Router {$router->name} has CPU load at {$cpuLoad}%",
                ['cpu_load' => $cpuLoad]
            );
        } else {
            // Auto-resolve when CPU load returns to normal
            \App\Models\Alarm::where('source_type', Router::class)
                ->where('source_id', $router->id)
                ->whereIn('title', ['High CPU usage', 'Elevated CPU usage'])
                ->where('status', 'open')
                ->update(['status' => 'resolved', 'resolved_at' => now()]);
        }
        
        // Memory usage alert
        $freeMemory = $systemInfo['free_memory'] ?? 0;
        $totalMemory = $systemInfo['total_memory'] ?? 1;
        if ($totalMemory > 0) {
            $memoryUsagePercent = round((($totalMemory - $freeMemory) / $totalMemory) * 100);
            
            if ($memoryUsagePercent > 90) {
                $this->alertEngine->createAlert(
                    'critical',
                    $router,
                    'High memory usage',
                    "Router {$router->name} has memory usage at {$memoryUsagePercent}%",
                    ['memory_usage' => $memoryUsagePercent]
                );
            } elseif ($memoryUsagePercent > 70) {
                $this->alertEngine->createAlert(
                    'warning',
                    $router,
                    'Elevated memory usage',
                    "Router {$router->name} has memory usage at {$memoryUsagePercent}%",
                    ['memory_usage' => $memoryUsagePercent]
                );
            } else {
                // Auto-resolve when memory usage returns to normal
                \App\Models\Alarm::where('source_type', Router::class)
                    ->where('source_id', $router->id)
                    ->whereIn('title', ['High memory usage', 'Elevated memory usage'])
                    ->where('status', 'open')
                    ->update(['status' => 'resolved', 'resolved_at' => now()]);
            }
        }
        
        // Health score alerts
        if ($healthScore < 70) {
            $this->alertEngine->createAlert(
                'critical',
                $router,
                'Low health score',
                "Router {$router->name} has health score at {$healthScore}",
                ['health_score' => $healthScore]
            );
        } elseif ($healthScore < 85) {
            $this->alertEngine->createAlert(
                'warning',
                $router,
                'Reduced health score',
                "Router {$router->name} has health score at {$healthScore}",
                ['health_score' => $healthScore]
            );
        } else {
            // Auto-resolve when health score returns to normal
            \App\Models\Alarm::where('source_type', Router::class)
                ->where('source_id', $router->id)
                ->whereIn('title', ['Low health score', 'Reduced health score'])
                ->where('status', 'open')
                ->update(['status' => 'resolved', 'resolved_at' => now()]);
        }
    }
}
