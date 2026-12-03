<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use App\Models\ACS\ACSDevice;
use App\Models\ACS\ACSAlarm;
use App\Models\ACS\ACSLog;
use App\Services\Telegram\TelegramService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class AcsMonitorAlarms extends Command
{
    protected $signature = 'acs:monitor-alarms {--tenant= : Jalankan hanya untuk tenant tertentu}';
    protected $description = 'Monitor ACS devices for alarms (Offline, bad RX Power) and notify via Telegram';

    public function handle(TelegramService $telegram)
    {
        $this->info('Starting ACS alarm monitoring...');

        $specificTenant = $this->option('tenant') ? (string) $this->option('tenant') : null;
        \App\Services\ACS\MonitoringService::runAcrossTenants(function (?string $tenantName) use ($telegram) {
            return $this->monitorCurrentDatabase($telegram, $tenantName);
        }, $specificTenant);

        $this->info('Monitoring completed.');
        return 0;
    }

    protected function monitorCurrentDatabase(TelegramService $telegram, ?string $tenantName = null): int
    {
        $acs = app(GenieACSDriver::class);
        
        try {
            // Fetch devices from GenieACS in bulk to avoid hammering the API
            $acsDevices = $acs->listDevices([], 5000);
        } catch (\Exception $e) {
            $scopeLabel = $tenantName ? "[tenant:{$tenantName}]" : '[central]';
            $this->error("{$scopeLabel} Failed to connect to GenieACS: " . $e->getMessage());
            return 1;
        }

        $allLocal = ACSDevice::withoutGlobalScopes()->withTrashed()->get();
        $byUuid = $allLocal->keyBy('uuid');
        $bySerial = $allLocal->filter(fn ($d) => !empty($d->serial_number))
            ->keyBy(fn ($d) => strtoupper(trim((string) $d->serial_number)));

        foreach ($acsDevices as $deviceData) {
            $deviceId = $deviceData['_id'] ?? null;
            if (!$deviceId) {
                continue;
            }
            $sn = \App\Services\ACS\MonitoringService::extractSerialFromGeniePayload($deviceData);
            $snUpper = strtoupper($sn);

            $device = $byUuid->get($deviceId) ?? ($snUpper !== '' ? $bySerial->get($snUpper) : null);
            if (!$device) {
                // Auto-discover new ACS Device
                $mac = null;
                if (isset($deviceData['InternetGatewayDevice']['WANDevice']['1']['WANConnectionDevice']['1']['WANIPConnection']['1']['MACAddress']['_value'])) {
                    $mac = $deviceData['InternetGatewayDevice']['WANDevice']['1']['WANConnectionDevice']['1']['WANIPConnection']['1']['MACAddress']['_value'];
                }
                
                $ip = null;
                $connReqUrl = $deviceData['InternetGatewayDevice']['ManagementServer']['ConnectionRequestURL']['_value'] ?? 
                              $deviceData['Device']['ManagementServer']['ConnectionRequestURL']['_value'] ?? null;
                if ($connReqUrl) {
                    $parsedUrl = parse_url($connReqUrl);
                    $ip = $parsedUrl['host'] ?? null;
                }
                
                try {
                    $device = ACSDevice::withoutGlobalScopes()->withTrashed()->updateOrCreate(
                        ['uuid' => $deviceId],
                        [
                            'serial_number' => $sn !== '' ? $sn : null,
                            'mac_address' => $mac,
                            'ip_address' => $ip,
                            'manufacturer' => $deviceData['_deviceId']['_Manufacturer'] ?? null,
                            'product_class' => $deviceData['_deviceId']['_ProductClass'] ?? null,
                            'status' => 'online',
                            'deleted_at' => null,
                        ]
                    );
                    $byUuid->put($deviceId, $device);
                    if ($snUpper !== '') {
                        $bySerial->put($snUpper, $device);
                    }
                } catch (\Illuminate\Database\QueryException $e) {
                    if ($e->getCode() == 23000) {
                        $device = ACSDevice::withoutGlobalScopes()->withTrashed()->where('uuid', $deviceId)->first();
                        if ($device) {
                            $byUuid->put($deviceId, $device);
                        }
                    } else {
                        throw $e;
                    }
                }
                
                if ($device) {
                    try {
                        app(\App\Services\ISP\CorrelationService::class)->evaluateAcsDevice($device);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::error('CorrelationService evaluateAcsDevice error', ['msg' => $e->getMessage()]);
                    }
                }
            }

            if (!$device) {
                continue;
            }

            $lastInform = $deviceData['_lastInform'] ?? null;
            $informInterval = \App\Services\ACS\MonitoringService::extractInformInterval($deviceData);

            $newStatus = 'offline';

            if ($lastInform) {
                $diffInSeconds = abs(now()->diffInSeconds(Carbon::parse($lastInform)));
                $onlineThreshold = \App\Services\ACS\MonitoringService::computeOnlineThresholdSeconds($informInterval);
                $offlineThreshold = max($onlineThreshold + 180, ($informInterval * 2) + 300);
                
                if ($diffInSeconds <= $onlineThreshold) {
                    $newStatus = 'online';
                } elseif ($diffInSeconds <= $offlineThreshold) {
                    $newStatus = 'stale';
                }
            }

            // Fallback: jika link optik ONU aktif di OLT dalam 10 menit terakhir dan inform masih wajar (<= 30 menit)
            if ($newStatus !== 'online') {
                $hasActiveOnu = false;
                if ($device->onu && $device->onu->status === 'active' && $device->onu->last_seen_at && abs(now()->diffInMinutes($device->onu->last_seen_at)) <= 10) {
                    $hasActiveOnu = true;
                } elseif (!empty($device->serial_number)) {
                    $hasActiveOnu = \App\Models\ISP\Onu::withoutGlobalScopes()
                        ->where('serial_number', $device->serial_number)
                        ->where('status', 'active')
                        ->whereNotNull('last_seen_at')
                        ->where('last_seen_at', '>=', now()->subMinutes(10))
                        ->exists();
                }

                if ($hasActiveOnu && $lastInform && abs(now()->diffInMinutes(Carbon::parse($lastInform))) <= 30) {
                    $newStatus = 'online';
                }
            }

            // Extract RX Power from bulk device data
            $rxPower = null;
            $rxPaths = [
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_RxPower._value',
                'Device.Optical.1.Transceiver.RxPower._value',
                'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANIPConnection.1.X_ALG-COM_RxPower._value'
            ];

            foreach ($rxPaths as $path) {
                $parts = explode('.', $path);
                $node = $deviceData;
                $found = true;
                foreach ($parts as $p) {
                    if (!isset($node[$p])) {
                        $found = false;
                        break;
                    }
                    $node = $node[$p];
                }
                if ($found && $node !== '') {
                    // Convert to dBm if needed
                    $val = is_numeric($node) ? (float)$node / (($node > 1000 || $node < -1000) ? 1000 : 1) : null;
                    if ($val !== null && $val != 0) {
                        $rxPower = $val;
                        break;
                    }
                }
            }

            $deviceChanged = false;

            // Check Offline Alarm (with Mass Outage Suppression)
            $notifyAcsAlarms = (bool) \App\Models\Setting::getValue('telegram.notify_acs_alarms', true);
            $notifyAcsOnline = (bool) \App\Models\Setting::getValue('telegram.notify_acs_online', false);
            $hotspotMonitor = app(\App\Services\Monitoring\HotspotTr069MonitorService::class);
            $isHotspotDev = $hotspotMonitor->isHotspotDevice($device);

            if (in_array($device->status, ['online', 'stale']) && $newStatus === 'offline') {
                if ($isHotspotDev) {
                    $this->triggerAlarm($device, 'critical', 'Perangkat Offline', "Modem tidak menghubungi server ACS melampaui batas toleransi (Inform Interval).", $telegram, suppressIfIncident: true, sendTelegram: false);
                    try {
                        $hotspotMonitor->notifyStateTransition($device, 'DOWN', 'acs_alarm', 'Modem TR-069 pelanggan Hotspot tidak menghubungi server GenieACS.');
                    } catch (\Throwable) {}
                } elseif ($notifyAcsAlarms) {
                    $this->triggerAlarm($device, 'critical', 'Perangkat Offline', "Modem tidak menghubungi server ACS melampaui batas toleransi (Inform Interval).", $telegram, suppressIfIncident: true);
                } else {
                    $this->triggerLog($device, 'critical', 'Perangkat Offline', "Modem tidak menghubungi server ACS.");
                }
                $deviceChanged = true;
            } elseif ($device->status === 'offline' && in_array($newStatus, ['online', 'stale'])) {
                $this->triggerLog($device, 'info', 'Perangkat Online Kembali', 'Modem kembali terhubung ke server ACS.');
                
                if ($isHotspotDev) {
                    try {
                        $hotspotMonitor->notifyStateTransition($device, 'UP', 'acs_alarm', 'Modem TR-069 pelanggan Hotspot kembali terhubung ke server GenieACS.');
                    } catch (\Throwable) {}
                } elseif ($device->onu) {
                    // SSOT notifikasi ONU online kembali (jalur ACS/TR-069).
                    // Pengaturan telegram.notify_onu & dedup lintas-jalur ditangani di service.
                    $telegram->sendOnuStatusAlert($device->onu, 'ONLINE', $device->onu->rx_power_dbm, 'ACS / TR-069');
                } elseif ($notifyAcsAlarms && $notifyAcsOnline) {
                    // Hanya kirim notifikasi Telegram ONLINE jika diaktifkan eksplisit di pengaturan
                    $telegram->sendAlarmNotification($device->serial_number, 'ONLINE', 'Perangkat kembali terhubung.');
                }
                
                // Automatically acknowledge existing offline alarms
                ACSAlarm::where('acs_device_id', $device->id)
                    ->where('status', 'active')
                    ->where('message', 'Perangkat Offline')
                    ->update(['status' => 'resolved', 'acknowledged_at' => now(), 'updated_at' => now()]);
                
                $deviceChanged = true;
            } elseif ($isHotspotDev && $device->status === 'online' && $newStatus === 'online') {
                $hotspotMonitor->seedBaselineIfUnset($device, 'UP');
            }

            // Check RX Power Alarm (Only if online to avoid false alarms)
            if ($newStatus === 'online' && $rxPower !== null) {
                if ($rxPower < -27) {
                    // Check if we already have an active alarm for this
                    $existingAlarm = clone ACSAlarm::where('acs_device_id', $device->id)
                        ->where('status', 'active')
                        ->where('message', 'LIKE', '%Redaman Buruk%')
                        ->first();
                        
                    if (!$existingAlarm) {
                        $this->triggerAlarm($device, 'warning', 'Redaman Buruk (LOS Risk)', "Sinyal RX Power terdeteksi: {$rxPower} dBm", $telegram);
                    }
                } else {
                    // Resolve bad rx power alarms if rx is good again
                    ACSAlarm::where('acs_device_id', $device->id)
                        ->where('status', 'active')
                        ->where('message', 'LIKE', '%Redaman Buruk%')
                        ->update(['status' => 'resolved', 'acknowledged_at' => now(), 'updated_at' => now()]);
                }
            }

            // Update local DB
            if ($deviceChanged || $device->status !== $newStatus) {
                $oldStatus = $device->status;
                $device->status = $newStatus;
                $device->last_contact = now();
                if ($lastInform) $device->last_inform = Carbon::parse($lastInform);
                $device->save();
                
                if ($oldStatus !== $newStatus) {
                    $ident = $device->serial_number ?: $device->mac_address ?: $device->uuid;
                    event(new \App\Events\ISP\Tr069StatusChanged($ident, $oldStatus, $newStatus));
                }
            }
        }
        
        $this->info('Monitoring completed.');
        return 0;
    }

    protected function triggerAlarm(ACSDevice $device, string $severity, string $message, string $details, TelegramService $telegram, bool $suppressIfIncident = false, bool $sendTelegram = true)
    {
        ACSAlarm::create([
            'uuid' => (string) Str::uuid(),
            'acs_device_id' => $device->id,
            'severity' => $severity,
            'message' => $message,
            'details' => ['description' => $details],
            'status' => 'active',
            'triggered_at' => now(),
        ]);

        // Suppress individual Telegram notifications if a Mass Outage incident is active
        if ($suppressIfIncident) {
            $hasActiveIncident = \App\Models\ISP\NetworkIncident::where('status', 'active')->exists();
            if ($hasActiveIncident) {
                return; // Alarm recorded in DB, but Telegram is suppressed
            }
        }
        
        if ($sendTelegram) {
            $statusText = $severity === 'critical' ? 'OFFLINE' : 'WARNING';
            $onu = $device->onu;
            if ($onu && $statusText === 'OFFLINE') {
                // SSOT notifikasi ONU offline (jalur ACS/TR-069). Dedup lintas-jalur ada di service.
                $telegram->sendOnuStatusAlert($onu, 'OFFLINE', $onu->rx_power_dbm, 'ACS / TR-069');
            } else {
                $telegram->sendAlarmNotification($device->serial_number, $statusText, $message . ' - ' . $details);
            }
        }

        try {
            app(\App\Services\Notifications\FieldServiceNotificationService::class)
                ->notifyAcsOutageAlarm($device, $severity, $message, $details);
        } catch (\Throwable $ne) {
            \Illuminate\Support\Facades\Log::warning('[AcsMonitorAlarms] Gagal kirim notif outage ke Android: ' . $ne->getMessage());
        }
    }
    
    protected function triggerLog(ACSDevice $device, string $type, string $message, string $details)
    {
        ACSLog::create([
            'uuid' => (string) Str::uuid(),
            'acs_device_id' => $device->id,
            'type' => $type,
            'message' => $message,
            'details' => ['description' => $details],
        ]);
    }
}
