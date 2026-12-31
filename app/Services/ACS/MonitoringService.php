<?php

namespace App\Services\ACS;

use App\Models\ACS\ACSDevice;
use App\Models\ACS\ACSAlarm;
use App\Models\ACS\DeviceTask;
use App\Models\ACS\ProvisionQueue;
use App\Models\ISP\Onu;
use App\Repositories\MonitoringRepository;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class MonitoringService
{
    protected $monitoringRepository;

    public function __construct(MonitoringRepository $monitoringRepository)
    {
        $this->monitoringRepository = $monitoringRepository;
    }

    public function getDashboardStats()
    {
        return [
            'online_devices' => ACSDevice::online()->count(),
            'offline_devices' => ACSDevice::offline()->count(),
            'pending_tasks' => DeviceTask::where('status', 'pending')->count(),
            'running_tasks' => DeviceTask::where('status', 'running')->count(),
            'failed_tasks' => DeviceTask::where('status', 'failed')->count(),
            'completed_tasks' => DeviceTask::where('status', 'completed')->count(),
            'active_alarms' => ACSAlarm::where('status', 'active')->count(),
            'provision_success' => ProvisionQueue::where('status', 'completed')->count(),
            'provision_failed' => ProvisionQueue::where('status', 'failed')->count(),
        ];
    }

    public function getRecentDevices()
    {
        return ACSDevice::latest()->take(10)->get();
    }

    public function getRecentTasks()
    {
        return DeviceTask::latest()->take(10)->get();
    }

    public function getRecentAlarms()
    {
        return ACSAlarm::latest()->take(10)->get();
    }

    /**
     * Hitung batas toleransi online TR-069 berbasis PeriodicInformInterval perangkat (minimal 15 menit / 900 detik).
     */
    public static function computeOnlineThresholdSeconds(?int $informIntervalSeconds = null): int
    {
        $defaultInterval = (int) config('genieacs.cpe_defaults.periodic_inform_interval_seconds', 300);
        $interval = ($informIntervalSeconds !== null && $informIntervalSeconds > 0)
            ? max(60, $informIntervalSeconds)
            : max(60, $defaultInterval);

        return max(900, ($interval * 2) + 120);
    }

    /**
     * Ekstrak Serial Number bersih dari payload GenieACS (_deviceId._SerialNumber atau suffix _id).
     */
    public static function extractSerialFromGeniePayload(array $deviceData): string
    {
        $sn = trim((string) ($deviceData['_deviceId']['_SerialNumber'] ?? ''));
        if ($sn !== '') {
            return $sn;
        }

        $uuid = trim((string) ($deviceData['_id'] ?? ''));
        if ($uuid !== '' && str_contains($uuid, '-')) {
            $parts = explode('-', $uuid);
            $last = trim((string) end($parts));
            if ($last !== '') {
                return $last;
            }
        }

        return '';
    }

    /**
     * Ekstrak PeriodicInformInterval (detik) dari payload GenieACS.
     */
    public static function extractInformInterval(array $deviceData): int
    {
        $raw = $deviceData['InternetGatewayDevice']['ManagementServer']['PeriodicInformInterval']['_value']
            ?? $deviceData['Device']['ManagementServer']['PeriodicInformInterval']['_value']
            ?? config('genieacs.cpe_defaults.periodic_inform_interval_seconds', 300);

        $val = is_numeric($raw) ? (int) $raw : 300;
        return $val > 0 ? $val : 300;
    }

    /**
     * Sinkronisasi status online/offline ringan langsung dari GenieACS NBI (_lastInform).
     * Mengatasi false-offline akibat cache DB basi, mismatch uuid vs serial_number, atau status ONU OLT stale.
     */
    public function syncLiveDeviceStatuses(bool $force = false, int $cacheSeconds = 30): array
    {
        $now = now();
        $defaultConn = (string) config('database.default', 'sqlite');
        $dbId = (string) config("database.connections.{$defaultConn}.database", 'default');
        $cacheKey = 'acs_live_sync_' . md5($defaultConn . ':' . $dbId);

        if (!$force && $cacheSeconds > 0 && Cache::has($cacheKey)) {
            return ['cached' => true, 'synced' => 0, 'online' => 0, 'offline' => 0];
        }

        // GenieACS NBI dapat mengembalikan hingga 5000 perangkat dalam satu tarikan.
        // Beri ruang memori agar worker PHP-FPM tidak mati di tengah respons
        // (gejala di Cloudflare: origin mengembalikan respons tidak valid -> error 520).
        @ini_set('memory_limit', '512M');

        // Cegah tumpang tindih (thundering herd) ketika banyak tab menjalankan wire:poll
        // pada saat cache kedaluwarsa — hanya satu worker yang boleh menyentuh NBI.
        $inflightKey = $cacheKey . '_inflight';
        if (!$force && !Cache::add($inflightKey, 1, 120)) {
            return ['cached' => true, 'synced' => 0, 'online' => 0, 'offline' => 0, 'skipped' => 'concurrent'];
        }

        $synced = 0;
        $onlineCount = 0;
        $offlineCount = 0;
        $fallbackCutoff = $now->copy()->subSeconds(self::computeOnlineThresholdSeconds());

        try {
            $acsService = app(GenieACSDriver::class);
            $projection = '_id,_lastInform,_ip,_deviceId._SerialNumber,InternetGatewayDevice.ManagementServer.PeriodicInformInterval,Device.ManagementServer.PeriodicInformInterval,InternetGatewayDevice.ManagementServer.ConnectionRequestURL,Device.ManagementServer.ConnectionRequestURL';
            $devices = $acsService->listDevices(['projection' => $projection], 5000);

            if (is_array($devices)) {
                if (!$force && $cacheSeconds > 0) {
                    Cache::put($cacheKey, true, now()->addSeconds($cacheSeconds));
                }

                $seenUuids = [];
                $seenSerials = [];

                // Preload perangkat lokal sekali agar tidak ada SELECT per device NBI (hindari N+1).
                $localByUuid = [];
                $localBySerial = [];
                foreach (ACSDevice::withoutGlobalScopes()->get(['id', 'uuid', 'serial_number', 'onu_id', 'status', 'last_inform', 'last_contact', 'ip_address', 'connection_request_url']) as $localRow) {
                    if (!empty($localRow->uuid)) {
                        $localByUuid[$localRow->uuid] = $localRow;
                    }
                    if (!empty($localRow->serial_number)) {
                        $localBySerial[strtoupper(trim((string) $localRow->serial_number))] = $localRow;
                    }
                }

                foreach ($devices as $d) {
                    $uuid = $d['_id'] ?? null;
                    if (!$uuid) {
                        continue;
                    }
                    $seenUuids[] = $uuid;

                    $snClean = strtoupper(self::extractSerialFromGeniePayload($d));
                    if ($snClean !== '') {
                        $seenSerials[] = $snClean;
                    }

                    $connReqUrl = $d['InternetGatewayDevice']['ManagementServer']['ConnectionRequestURL']['_value']
                        ?? $d['Device']['ManagementServer']['ConnectionRequestURL']['_value']
                        ?? null;
                    $tr069Ip = null;
                    if (is_string($connReqUrl) && trim($connReqUrl) !== '') {
                        $host = parse_url(trim($connReqUrl), PHP_URL_HOST);
                        if ($host && $host !== '0.0.0.0' && filter_var($host, FILTER_VALIDATE_IP)) {
                            $tr069Ip = $host;
                        }
                    }
                    if (!$tr069Ip && !empty($d['_ip']) && $d['_ip'] !== '0.0.0.0' && filter_var((string) $d['_ip'], FILTER_VALIDATE_IP)) {
                        $tr069Ip = trim((string) $d['_ip']);
                    }

                    $lastInform = !empty($d['_lastInform']) ? Carbon::parse($d['_lastInform']) : null;
                    $informInterval = self::extractInformInterval($d);
                    $onlineThreshold = self::computeOnlineThresholdSeconds($informInterval);

                    $elapsedSeconds = $lastInform ? ($now->timestamp - $lastInform->timestamp) : null;
                    $isOfflineConfirmed = Cache::has("acs_offline_confirmed_{$uuid}")
                        || ($snClean !== '' && Cache::has("acs_offline_confirmed_{$snClean}"));

                    // Kebenaran TR-069 berasal dari _lastInform aktual, jangan dibatalkan oleh status ONU OLT yang stale
                    $isOnline = !$isOfflineConfirmed
                        && $lastInform !== null
                        && $elapsedSeconds >= -120
                        && $elapsedSeconds <= $onlineThreshold;

                    try {
                        $matches = [];
                        if (isset($localByUuid[$uuid])) {
                            $matches[$localByUuid[$uuid]->id] = $localByUuid[$uuid];
                        }
                        if ($snClean !== '' && isset($localBySerial[$snClean])) {
                            $matches[$localBySerial[$snClean]->id] = $localBySerial[$snClean];
                        }

                        foreach ($matches as $rec) {
                            $updateData = [];
                            if ($lastInform !== null) {
                                $updateData['last_inform'] = $lastInform;
                            }
                            if (is_string($connReqUrl) && trim($connReqUrl) !== '' && !str_contains($connReqUrl, '0.0.0.0')) {
                                $updateData['connection_request_url'] = trim($connReqUrl);
                            }
                            if ($tr069Ip !== null && (empty($rec->ip_address) || $rec->ip_address === '0.0.0.0')) {
                                $updateData['ip_address'] = $tr069Ip;
                            }

                            if ($isOnline) {
                                $updateData['status'] = 'online';
                                $updateData['last_contact'] = $lastInform;
                                $onlineCount++;

                                if ($rec->onu_id) {
                                    Onu::withoutGlobalScopes(['branch_isolation'])
                                        ->where('id', $rec->onu_id)
                                        ->where(function ($oq) {
                                            $oq->whereNull('rx_power_dbm')->orWhere('rx_power_dbm', '>', -35.0);
                                        })
                                        ->update([
                                            'status' => 'active',
                                            'last_seen_at' => $lastInform,
                                        ]);
                                }
                            } else {
                                $updateData['status'] = 'offline';
                                $offlineCount++;
                            }

                            ACSDevice::withoutGlobalScopes()
                                ->where('id', $rec->id)
                                ->update($updateData);

                            $synced++;
                        }
                    } catch (\Throwable) {
                    }
                }

                // Turunkan record lokal berstatus non-offline yang tidak muncul di NBI dan Inform-nya benar-benar kadaluarsa
                ACSDevice::withoutGlobalScopes()
                    ->whereIn('status', ['online', 'stale'])
                    ->when(!empty($seenUuids), fn ($q) => $q->whereNotIn('uuid', $seenUuids))
                    ->when(!empty($seenSerials), function ($q) use ($seenSerials) {
                        $placeholders = implode(',', array_fill(0, count($seenSerials), '?'));
                        $q->where(function ($sub) use ($seenSerials, $placeholders) {
                            $sub->whereNull('serial_number')
                                ->orWhereRaw("UPPER(serial_number) NOT IN ({$placeholders})", $seenSerials);
                        });
                    })
                    ->where(function ($q) use ($fallbackCutoff) {
                        $q->whereNull('last_inform')
                            ->orWhere('last_inform', '<', $fallbackCutoff);
                    })
                    ->update(['status' => 'offline']);

                return ['cached' => false, 'synced' => $synced, 'online' => $onlineCount, 'offline' => $offlineCount];
            }
        } catch (\Throwable $e) {
            Log::debug("MonitoringService::syncLiveDeviceStatuses NBI skipped: {$e->getMessage()}");
        } finally {
            if (!$force) {
                Cache::forget($inflightKey);
            }
        }

        // Fallback offline cleanup jika NBI unreachable agar device benar-benar stale tetap turun
        try {
            ACSDevice::withoutGlobalScopes()
                ->where('status', 'online')
                ->where(function ($q) use ($fallbackCutoff) {
                    $q->whereNull('last_inform')
                        ->orWhere('last_inform', '<', $fallbackCutoff);
                })
                ->update(['status' => 'offline']);
        } catch (\Throwable) {
        }

        return ['cached' => false, 'synced' => $synced, 'online' => $onlineCount, 'offline' => $offlineCount];
    }

    /**
     * Sinkronisasi status online tunggal saat halaman detail perangkat berhasil memuat parameter live GenieACS.
     */
    public function syncSingleDeviceStatusFromParams(ACSDevice $device, array $params): void
    {
        if (empty($params['_lastInform'])) {
            return;
        }

        try {
            $lastInform = Carbon::parse($params['_lastInform']);
            $interval = self::extractInformInterval($params);
            $threshold = self::computeOnlineThresholdSeconds($interval);
            $elapsed = now()->timestamp - $lastInform->timestamp;

            $isOnline = $elapsed >= -120 && $elapsed <= $threshold;
            $updateData = ['last_inform' => $lastInform];

            if ($isOnline) {
                $updateData['status'] = 'online';
                $updateData['last_contact'] = $lastInform;
            } else {
                $updateData['status'] = 'offline';
            }

            $device->update($updateData);

            if ($isOnline && $device->onu_id) {
                Onu::withoutGlobalScopes(['branch_isolation'])
                    ->where('id', $device->onu_id)
                    ->where(function ($oq) {
                        $oq->whereNull('rx_power_dbm')->orWhere('rx_power_dbm', '>', -35.0);
                    })
                    ->update(['status' => 'active', 'last_seen_at' => $lastInform]);
            }
        } catch (\Throwable) {
        }
    }

    /**
     * Jalankan callback sinkronisasi di DB pusat dan seluruh DB tenant (SQLite/MySQL) untuk CLI cron multi-tenant.
     */
    public static function runAcrossTenants(callable $callback, ?string $specificTenant = null): array
    {
        if (app()->runningUnitTests() && $specificTenant === null) {
            return ['central' => $callback(null)];
        }

        $results = [];
        $defaultConn = (string) config('database.default', 'sqlite');
        $origDb = config("database.connections.{$defaultConn}.database");
        $origTenantMode = $_SERVER['TENANT_MODE'] ?? null;
        $origTenantName = $_SERVER['TENANT_NAME'] ?? null;

        try {
            if ($specificTenant === null && Schema::hasTable('acs_devices')) {
                $results['central'] = $callback(null);
            }

            $targets = [];
            if ($defaultConn === 'sqlite') {
                $tenantsDir = database_path('tenants');
                if (File::exists($tenantsDir)) {
                    foreach (File::files($tenantsDir) as $file) {
                        if ($file->getExtension() === 'sqlite') {
                            $name = $file->getFilenameWithoutExtension();
                            if ($specificTenant === null || $specificTenant === $name) {
                                $targets[$name] = $file->getPathname();
                            }
                        }
                    }
                }
            } elseif ($defaultConn === 'mysql') {
                $prefix = (string) env('DB_TENANT_PREFIX', 'dsbilling_');
                if ($specificTenant !== null) {
                    $targets[$specificTenant] = $prefix . $specificTenant;
                } else {
                    foreach (DB::select("SHOW DATABASES LIKE '{$prefix}%'") as $dbObj) {
                        $arr = (array) $dbObj;
                        $dbName = (string) reset($arr);
                        $targets[str_replace($prefix, '', $dbName)] = $dbName;
                    }
                }
            }

            foreach ($targets as $tenantName => $dbTarget) {
                if ($dbTarget === $origDb) {
                    continue;
                }

                $_SERVER['TENANT_MODE'] = true;
                $_SERVER['TENANT_NAME'] = $tenantName;
                config(["database.connections.{$defaultConn}.database" => $dbTarget]);
                DB::purge($defaultConn);
                DB::reconnect($defaultConn);

                if (Schema::hasTable('acs_devices')) {
                    $results[$tenantName] = $callback($tenantName);
                }
            }
        } finally {
            if ($origTenantMode === null) {
                unset($_SERVER['TENANT_MODE']);
            } else {
                $_SERVER['TENANT_MODE'] = $origTenantMode;
            }
            if ($origTenantName === null) {
                unset($_SERVER['TENANT_NAME']);
            } else {
                $_SERVER['TENANT_NAME'] = $origTenantName;
            }
            config(["database.connections.{$defaultConn}.database" => $origDb]);
            DB::purge($defaultConn);
            DB::reconnect($defaultConn);
        }

        return $results;
    }

    /**
     * Jalankan callback di konteks DB satu tenant secara eksplisit (tanpa iterasi).
     *
     * Berbeda dengan runAcrossTenants() yang melewati tenant bila DB-nya sama dengan
     * koneksi aktif, helper ini SELALU berpindah ke tenant yang diminta — sehingga aman
     * dipanggil dari queue job yang berjalan di worker (konteks DB pusat) maupun inline
     * di dalam konteks tenant yang sudah aktif (QUEUE_CONNECTION=sync).
     */
    public static function useTenant(?string $tenantName, callable $callback): mixed
    {
        if ($tenantName === null || $tenantName === '') {
            return $callback(null);
        }

        $defaultConn = (string) config('database.default', 'sqlite');
        $origDb = config("database.connections.{$defaultConn}.database");
        $origTenantMode = $_SERVER['TENANT_MODE'] ?? null;
        $origTenantName = $_SERVER['TENANT_NAME'] ?? null;

        if ($defaultConn === 'sqlite') {
            $target = database_path("tenants/{$tenantName}.sqlite");
            if (! File::exists($target)) {
                Log::warning('useTenant: database tenant tidak ditemukan', ['tenant' => $tenantName]);

                return null;
            }
        } else {
            $target = (string) env('DB_TENANT_PREFIX', 'dsbilling_') . $tenantName;
        }

        try {
            $_SERVER['TENANT_MODE'] = true;
            $_SERVER['TENANT_NAME'] = $tenantName;
            config(["database.connections.{$defaultConn}.database" => $target]);
            DB::purge($defaultConn);
            DB::reconnect($defaultConn);

            return $callback($tenantName);
        } finally {
            if ($origTenantMode === null) {
                unset($_SERVER['TENANT_MODE']);
            } else {
                $_SERVER['TENANT_MODE'] = $origTenantMode;
            }
            if ($origTenantName === null) {
                unset($_SERVER['TENANT_NAME']);
            } else {
                $_SERVER['TENANT_NAME'] = $origTenantName;
            }
            config(["database.connections.{$defaultConn}.database" => $origDb]);
            DB::purge($defaultConn);
            DB::reconnect($defaultConn);
        }
    }
}

