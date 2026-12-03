<?php

namespace App\Console\Commands;

use App\Events\ISP\Tr069StatusChanged;
use App\Models\ACS\ACSDevice;
use App\Models\Customer\CustomerService;
use App\Models\ISP\Onu;
use App\Services\ISP\UnifiedDeviceStateEngine;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AcsEvaluateStaleDevices extends Command
{
    protected $signature = 'acs:evaluate-stale-devices {--interval= : Override default inform interval in seconds} {--tenant= : Jalankan hanya untuk tenant tertentu}';
    protected $description = 'Evaluate database-driven online/stale/offline state of ACS devices and ONUs without NBI polling';

    public function handle(UnifiedDeviceStateEngine $stateEngine): int
    {
        $this->info('Starting database-driven stale device evaluation...');

        $specificTenant = $this->option('tenant') ? (string) $this->option('tenant') : null;
        \App\Services\ACS\MonitoringService::runAcrossTenants(function (?string $tenantName) use ($stateEngine) {
            return $this->evaluateCurrentDatabase($stateEngine, $tenantName);
        }, $specificTenant);

        return Command::SUCCESS;
    }

    protected function evaluateCurrentDatabase(UnifiedDeviceStateEngine $stateEngine, ?string $tenantName = null): array
    {
        $deviceIntervals = [];

        // 1. Auto-refresh last_inform & ConnectionRequestURL directly from GenieACS NBI (lightweight projection)
        try {
            $acsDriver = app(\App\Services\Adapters\Monitoring\GenieACSDriver::class);
            $projection = '_id,_lastInform,_ip,_deviceId._SerialNumber,InternetGatewayDevice.ManagementServer.PeriodicInformInterval,Device.ManagementServer.PeriodicInformInterval,InternetGatewayDevice.ManagementServer.ConnectionRequestURL,Device.ManagementServer.ConnectionRequestURL';
            $gDevices = $acsDriver->listDevices(['projection' => $projection], 5000);
            if (!empty($gDevices)) {
                foreach ($gDevices as $gd) {
                    $gId = $gd['_id'] ?? null;
                    if (!$gId) {
                        continue;
                    }

                    $snClean = strtoupper(\App\Services\ACS\MonitoringService::extractSerialFromGeniePayload($gd));
                    $interval = \App\Services\ACS\MonitoringService::extractInformInterval($gd);

                    $connReqUrl = $gd['InternetGatewayDevice']['ManagementServer']['ConnectionRequestURL']['_value']
                        ?? $gd['Device']['ManagementServer']['ConnectionRequestURL']['_value']
                        ?? null;
                    $tr069Ip = null;
                    if (is_string($connReqUrl) && trim($connReqUrl) !== '') {
                        $host = parse_url(trim($connReqUrl), PHP_URL_HOST);
                        if ($host && $host !== '0.0.0.0' && filter_var($host, FILTER_VALIDATE_IP)) {
                            $tr069Ip = $host;
                        }
                    }
                    if (!$tr069Ip && !empty($gd['_ip']) && $gd['_ip'] !== '0.0.0.0' && filter_var((string) $gd['_ip'], FILTER_VALIDATE_IP)) {
                        $tr069Ip = trim((string) $gd['_ip']);
                    }

                    $matchedDevices = ACSDevice::withoutGlobalScopes()
                        ->where(function ($q) use ($gId, $snClean) {
                            $q->where('uuid', $gId);
                            if ($snClean !== '') {
                                $q->orWhereRaw('UPPER(serial_number) = ?', [$snClean]);
                            }
                        })
                        ->get(['id', 'ip_address', 'connection_request_url']);

                    if ($matchedDevices->isNotEmpty()) {
                        $lastInformDt = null;
                        if (!empty($gd['_lastInform'])) {
                            try {
                                $lastInformDt = Carbon::parse($gd['_lastInform']);
                            } catch (\Throwable) {}
                        }

                        foreach ($matchedDevices as $matchedDev) {
                            $devUpdate = [];
                            if ($lastInformDt !== null) {
                                $devUpdate['last_inform'] = $lastInformDt;
                                $devUpdate['last_contact'] = $lastInformDt;
                            }
                            if (is_string($connReqUrl) && trim($connReqUrl) !== '' && !str_contains($connReqUrl, '0.0.0.0')) {
                                $devUpdate['connection_request_url'] = trim($connReqUrl);
                            }
                            if ($tr069Ip !== null && (empty($matchedDev->ip_address) || $matchedDev->ip_address === '0.0.0.0')) {
                                $devUpdate['ip_address'] = $tr069Ip;
                            }

                            if (!empty($devUpdate)) {
                                ACSDevice::withoutGlobalScopes()
                                    ->where('id', $matchedDev->id)
                                    ->update($devUpdate);
                            }

                            $deviceIntervals[$matchedDev->id] = $interval;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::info("AcsEvaluateStaleDevices: NBI sync skipped ({$e->getMessage()}), evaluating local records.");
        }

        $overrideInterval = $this->option('interval') ? (int) $this->option('interval') : null;
        $defaultInterval = (int) ($overrideInterval
            ?: config('genieacs.cpe_defaults.periodic_inform_interval_seconds', 300));

        $now = now();
        $transitionedOnline = 0;
        $transitionedOffline = 0;
        $transitionedStale = 0;
        $evaluatedCount = 0;

        // Query all devices to evaluate and auto-recover online state
        ACSDevice::withoutGlobalScopes()
            ->with(['customerService.pppoeUser', 'customerService.hotspotUser', 'onu'])
            ->chunkById(250, function ($devices) use ($now, $defaultInterval, $overrideInterval, $deviceIntervals, $stateEngine, &$transitionedOnline, &$transitionedOffline, &$transitionedStale, &$evaluatedCount) {
                foreach ($devices as $device) {
                    $evaluatedCount++;

                    $lastInform = $device->last_inform ?: $device->last_contact;

                    if (!$lastInform) {
                        if ($device->status !== 'offline') {
                            $oldStatus = $device->status;
                            $device->update(['status' => 'offline']);
                            $transitionedOffline++;
                            $this->notifyStatusChange($device, 'offline', $now, $stateEngine, $oldStatus);
                        }
                        continue;
                    }

                    $informTime = Carbon::parse($lastInform);
                    $elapsedSeconds = $now->timestamp - $informTime->timestamp;

                    // Clock skew protection: if timestamp is wildly in the future (e.g. > 120s), do not treat as recent inform
                    if ($elapsedSeconds < -120) {
                        Log::warning("AcsEvaluateStaleDevices: Device {$device->uuid} has last_inform in future ({$informTime->toIso8601String()}). Skipping.");
                        continue;
                    }

                    $devInterval = $overrideInterval ?: ($deviceIntervals[$device->id] ?? $defaultInterval);
                    $effectiveOnlineThreshold = \App\Services\ACS\MonitoringService::computeOnlineThresholdSeconds($devInterval);
                    $effectiveOfflineThreshold = max($effectiveOnlineThreshold + 180, ($devInterval * 2) + 300);

                    if ($elapsedSeconds <= $effectiveOnlineThreshold) {
                        // Recent Inform -> Automatically recover to ONLINE!
                        if ($device->status !== 'online') {
                            $oldStatus = $device->status;
                            $device->update(['status' => 'online']);
                            $transitionedOnline++;

                            if ($device->onu_id) {
                                Onu::withoutGlobalScopes(['branch_isolation'])
                                    ->where('id', $device->onu_id)
                                    ->update(['status' => 'active', 'last_seen_at' => $informTime]);
                            }

                            $this->notifyStatusChange($device, 'online', $now, $stateEngine, $oldStatus);
                        } else {
                            if ($device->onu_id) {
                                Onu::withoutGlobalScopes(['branch_isolation'])
                                    ->where('id', $device->onu_id)
                                    ->update(['last_seen_at' => $informTime]);
                            }
                            app(\App\Services\Monitoring\HotspotTr069MonitorService::class)->seedBaselineIfUnset($device, 'UP');
                        }
                    } elseif ($elapsedSeconds > $effectiveOfflineThreshold) {
                        // Passed offline threshold -> Mark offline
                        if ($device->status !== 'offline') {
                            $oldStatus = $device->status;
                            $device->update(['status' => 'offline']);
                            $transitionedOffline++;

                            // Hanya tandai ONU inactive jika ONU tidak memiliki redaman optik valid dari OLT
                            if ($device->onu_id) {
                                Onu::withoutGlobalScopes(['branch_isolation'])
                                    ->where('id', $device->onu_id)
                                    ->where('status', 'active')
                                    ->where(function ($oq) {
                                        $oq->whereNull('rx_power_dbm')
                                           ->orWhere('rx_power_dbm', '<', -35.0);
                                    })
                                    ->update(['status' => 'inactive']);
                            }

                            $this->notifyStatusChange($device, 'offline', $now, $stateEngine, $oldStatus);
                        }
                    } elseif ($elapsedSeconds > $effectiveOnlineThreshold && $device->status !== 'stale') {
                        // Passed online threshold but within offline tolerance -> Mark stale
                        $oldStatus = $device->status;
                        $device->update(['status' => 'stale']);
                        $transitionedStale++;

                        $this->notifyStatusChange($device, 'stale', $now, $stateEngine, $oldStatus);
                    }
                }
            });

        $scopeLabel = $tenantName ? "[tenant:{$tenantName}]" : '[central]';
        $this->info("{$scopeLabel} Evaluation finished. Evaluated: {$evaluatedCount}, Online: {$transitionedOnline}, Stale: {$transitionedStale}, Offline: {$transitionedOffline}.");
        Log::info("AcsEvaluateStaleDevices {$scopeLabel}: Evaluated {$evaluatedCount} devices. {$transitionedOnline} ONLINE, {$transitionedStale} STALE, {$transitionedOffline} OFFLINE.");

        return [
            'evaluated' => $evaluatedCount,
            'online' => $transitionedOnline,
            'stale' => $transitionedStale,
            'offline' => $transitionedOffline,
        ];
    }

    protected function notifyStatusChange(ACSDevice $device, string $newStatus, Carbon $time, UnifiedDeviceStateEngine $stateEngine, string $oldStatus = 'unknown'): void
    {
        // 1. Dispatch TR-069 Status Changed Event
        event(new Tr069StatusChanged($device->uuid, $oldStatus, $newStatus, $time));

        // 2. Kirim notifikasi Telegram IP TR-069 jika perangkat milik pelanggan Hotspot
        try {
            $hotspotMonitor = app(\App\Services\Monitoring\HotspotTr069MonitorService::class);
            if ($newStatus === 'offline' && in_array($oldStatus, ['online', 'stale'], true)) {
                $hotspotMonitor->notifyStateTransition($device, 'DOWN', 'acs_inform', 'Modem TR-069 pelanggan Hotspot tidak menghubungi GenieACS melebihi batas toleransi.');
            } elseif ($newStatus === 'online' && $oldStatus === 'offline') {
                $hotspotMonitor->notifyStateTransition($device, 'UP', 'acs_inform', 'Modem TR-069 pelanggan Hotspot kembali terhubung (Inform) ke GenieACS.');
            }
        } catch (\Throwable $e) {
            Log::warning("AcsEvaluateStaleDevices: Hotspot TR-069 alert failed for device {$device->id}: {$e->getMessage()}");
        }

        // 3. Trigger UnifiedDeviceStateEngine if linked to CustomerService
        $cs = $device->customerService
            ?? ($device->onu_id ? CustomerService::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])->where('onu_id', $device->onu_id)->first() : null);

        if ($cs) {
            try {
                $stateEngine->evaluateAndSave($cs);
            } catch (\Throwable $e) {
                Log::warning("AcsEvaluateStaleDevices: Error evaluating CustomerService {$cs->id}", [
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
