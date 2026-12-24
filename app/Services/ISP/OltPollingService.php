<?php

namespace App\Services\ISP;

use App\Jobs\ISP\PollOltJob;
use App\Models\ISP\Olt;
use App\Models\ISP\OltMetric;
use App\Models\ISP\Onu;
use App\Models\ISP\OnuSignal;
use App\Models\ISP\PonPort;
use App\Services\ACS\MonitoringService;
use App\Services\Adapters\Provisioning\OltRegistry;
use App\Services\ISP\RootCauseAnalysisEngine;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class OltPollingService
{
    public function __construct(protected OltRegistry $registry)
    {
    }

    /**
     * Poll semua OLT yang reachable secara paralel (satu PollOltJob per OLT).
     *
     * Orkestrasi multi-tenant dilakukan di konteks DB pusat: daftar OLT dikumpulkan
     * dari DB pusat + seluruh DB tenant, lalu satu Bus::batch di-dispatch sehingga
     * metadata batch tersimpan di DB pusat (bukan DB tenant). TENANT_NAME tiap OLT
     * dipropagasikan ke PollOltJob agar worker mem-poll DB tenant yang benar.
     *
     * Root Cause Analysis dijalankan sekali setelah seluruh job selesai.
     * Bila QUEUE_CONNECTION=sync, batch dieksekusi inline (perilaku sinkron).
     */
    public function pollAll(?string $tenantScope = null): array
    {
        $tenantScope ??= (($_SERVER['TENANT_NAME'] ?? '') !== '' ? $_SERVER['TENANT_NAME'] : null);

        $refs = $this->collectPollTargets($tenantScope);

        $results = [
            'total' => count($refs),
            'success' => 0,
            'failed' => 0,
            'onus_online' => 0,
            'onus_offline' => 0,
            'alerts' => [],
            'dispatched' => 0,
        ];

        if ($refs === []) {
            return $results;
        }

        $jobs = array_map(
            fn (array $ref) => new PollOltJob($ref['id'], $ref['tenant']),
            $refs
        );

        Bus::batch($jobs)
            ->allowFailures()
            ->name('olt-poll')
            ->onConnection(config('queue.default', 'sync'))
            ->onQueue('monitoring-olt')
            ->then(static function () use ($tenantScope) {
                app(OltPollingService::class)->runRootCauseAnalysis($tenantScope);
            })
            ->dispatch();

        $results['dispatched'] = count($jobs);

        return $results;
    }

    /**
     * Kumpulkan daftar OLT (beserta tenant-nya) yang akan di-poll.
     *
     * @return list<array{tenant:?string,id:int}>
     */
    protected function collectPollTargets(?string $tenantScope): array
    {
        $refs = [];

        $collect = function (?string $tenantName) use (&$refs): void {
            foreach (Olt::reachable()->pluck('id') as $id) {
                $refs[] = ['tenant' => $tenantName, 'id' => (int) $id];
            }
        };

        if ($tenantScope !== null) {
            MonitoringService::useTenant($tenantScope, fn () => $collect($tenantScope));

            return $refs;
        }

        MonitoringService::runAcrossTenants(function (?string $tenantName) use ($collect) {
            $collect($tenantName);

            return null;
        });

        return $refs;
    }

    /**
     * Jalankan Root Cause Analysis pada konteks tenant yang sama dengan polling.
     */
    public function runRootCauseAnalysis(?string $tenantScope = null): void
    {
        $run = function (): void {
            try {
                app(RootCauseAnalysisEngine::class)->runAnalysis();
            } catch (Throwable $e) {
                Log::error('RootCauseAnalysisEngine failed', ['msg' => $e->getMessage()]);
            }
        };

        if ($tenantScope !== null) {
            MonitoringService::useTenant($tenantScope, $run);

            return;
        }

        MonitoringService::runAcrossTenants(fn () => $run());
    }

    public function pollOlt(Olt $olt): array
    {
        if (!app()->runningInConsole()) {
            @set_time_limit(120);
            @ini_set('max_execution_time', '120');
        }
        $wasActive = in_array($olt->status, ['active', 'online'], true);
        $wasInactive = in_array($olt->status, ['inactive', 'offline'], true);
        $becameOnline = false;
        $oltReachable = false;

        try {
            $driver = $this->registry->forOlt($olt);
            $systemInfo = $driver->getSystemInfo();
            if (($systemInfo['status'] ?? 'offline') === 'offline') {
                throw new \Exception("SNMP Timeout atau koneksi ditolak (Uptime: N/A).");
            }
            $oltReachable = true;
            $ponPorts = $driver->getPonPortsStatus();
            if (empty($ponPorts) && method_exists($driver, 'getStandardIfMibPonPorts')) {
                $ponPorts = $driver->getStandardIfMibPonPorts();
            }
            if (empty($ponPorts)) { 
                throw new \Exception("0 Port PON terdeteksi. Kemungkinan SNMP Community tidak memiliki hak akses (View) ke Enterprise MIB OLT ini, atau tipe OLT tidak cocok."); 
            }

            // Batasi ponPorts jika pon_port_count di database sudah ditentukan user (misal 2 port)
            $configuredCount = (int)($olt->pon_port_count ?? 0);
            if ($configuredCount > 0 && count($ponPorts) > $configuredCount) {
                $ponPorts = array_slice($ponPorts, 0, $configuredCount);
            }

            DB::transaction(function () use ($olt, $systemInfo, $ponPorts, $driver, $configuredCount, $wasInactive, &$becameOnline) {
                $updateData = [
                    'status' => 'active',
                    'last_polled_at' => now(),
                    'uptime_text' => $systemInfo['uptime'] ?? null,
                    'temperature' => $systemInfo['temperature'] ?? null,
                    'firmware_version' => $systemInfo['firmware'] ?? $olt->firmware_version,
                    'active_port_count' => collect($ponPorts)->where('status', 'up')->count(),
                    'pon_port_count' => $configuredCount > 0 ? $configuredCount : count($ponPorts),
                    'port_count' => $configuredCount > 0 ? $configuredCount : count($ponPorts),
                    'status' => ($systemInfo['status'] ?? 'offline') === 'online' ? 'active' : 'inactive',
                    'last_polled_at' => now(),
                ];

                if (\Illuminate\Support\Facades\Schema::hasColumn('olts', 'last_error')) {
                    $updateData['last_error'] = null;
                }
                
                if (!empty($systemInfo['model']) && $systemInfo['model'] !== '-') {
                    $updateData['model'] = $systemInfo['model'];
                }
                if (!empty($systemInfo['serial_number']) && $systemInfo['serial_number'] !== '-') {
                    $updateData['serial_number'] = $systemInfo['serial_number'];
                } elseif (preg_match('/^\d{1,4}$/', (string)($olt->serial_number ?? ''))) {
                    // Bersihkan serial number dummy numerik lama (seperti flash size 128)
                    $updateData['serial_number'] = null;
                }
                if (!empty($systemInfo['pon_type']) && (\Illuminate\Support\Facades\Schema::hasColumn('olts', 'pon_type'))) {
                    if (empty($olt->pon_type) || $olt->pon_type === 'auto') {
                        $updateData['pon_type'] = $systemInfo['pon_type'];
                    } elseif ($olt->pon_type === 'epon' && $systemInfo['pon_type'] === 'gpon') {
                        // Pulihkan OLT yang sebelumnya keliru tersimpan epon menjadi gpon
                        $updateData['pon_type'] = 'gpon';
                    }
                }
                
                $olt->update($updateData);

                if ($wasInactive && ($updateData['status'] ?? '') === 'active') {
                    $becameOnline = true;
                }

                $this->recordMetric($olt, 'temperature', (float)($systemInfo['temperature'] ?? 0), 'C');

                $isConfirmedGpon = ($olt->pon_type === 'gpon') 
                    || str_contains(strtolower($olt->model ?? ''), 'gpon') 
                    || str_contains(strtolower($olt->model ?? ''), 'fd16') 
                    || str_contains(strtolower($olt->model ?? ''), 'cd16');

                $isConfirmedEpon = !$isConfirmedGpon && (
                    ($olt->pon_type === 'epon') 
                    || str_contains(strtolower($olt->model ?? ''), 'epon') 
                    || str_contains(strtolower($olt->model ?? ''), 'fd11') 
                    || str_contains(strtolower($olt->model ?? ''), 'fd12') 
                    || str_contains(strtolower($olt->model ?? ''), 'fd10')
                );

                // Self-healing: sanitasi port di database yang salah teknologi
                if ($isConfirmedGpon) {
                    PonPort::where('olt_id', $olt->id)
                        ->where(function ($q) {
                            $q->where('type', 'epon')
                              ->orWhere('name', 'like', 'EPON%');
                        })
                        ->get()
                        ->each(function ($p) {
                            $p->update([
                                'type' => 'gpon',
                                'name' => preg_replace('/^EPON/i', 'GPON', $p->name),
                            ]);
                        });
                } elseif ($isConfirmedEpon) {
                    PonPort::where('olt_id', $olt->id)
                        ->where(function ($q) {
                            $q->where('type', 'gpon')
                              ->orWhere('name', 'like', 'GPON%');
                        })
                        ->get()
                        ->each(function ($p) {
                            $p->update([
                                'type' => 'epon',
                                'name' => preg_replace('/^GPON/i', 'EPON', $p->name),
                            ]);
                        });
                }

                $syncedPortIds = [];
                $portCount = count($ponPorts);

                foreach ($ponPorts as $port) {
                    $idx = (int)($port['port_index'] ?? 0);
                    $portName = $port['port_name'];

                    if ($isConfirmedGpon && preg_match('/^epon\b/i', $portName)) {
                        $portName = preg_replace('/^epon\b/i', 'GPON', $portName);
                    } elseif ($isConfirmedEpon && preg_match('/^gpon\b/i', $portName)) {
                        $portName = preg_replace('/^gpon\b/i', 'EPON', $portName);
                    }

                    $expectedPortType = $isConfirmedGpon ? 'gpon' : ($isConfirmedEpon ? 'epon' : (str_contains(strtolower($portName), 'gpon') ? 'gpon' : (str_contains(strtolower($portName), 'epon') ? 'epon' : 'gpon')));

                    if (preg_match('/\/(\d+)\/(\d+)$/', $portName, $sp)) {
                        $slotNum = (int)$sp[1];
                        $rawPortNum = (int)$sp[2];
                        // Untuk pizza-box / compact OLT (<= 8 PON, GP210, HisFocus, V1600, FD1604), gunakan nomor port fisik langsung ($rawPortNum)
                        $isPizzaBox = $portCount <= 8 
                            || ($olt->pon_port_count > 0 && $olt->pon_port_count <= 8)
                            || str_contains(strtolower(($olt->model ?? '') . ' ' . ($olt->name ?? '')), 'gp210')
                            || str_contains(strtolower(($olt->model ?? '') . ' ' . ($olt->name ?? '')), 'hisfocus')
                            || str_contains(strtolower($olt->hardware_type ?? ''), 'hisfocus')
                            || preg_match('/^(?:gpon|epon)\s*0\/[12]\/(\d+)$/i', $portName);

                        if ($isPizzaBox) {
                            $portNumber = $rawPortNum;
                        } else {
                            $portNumber = ($slotNum > 0) ? (($slotNum - 1) * 16 + $rawPortNum) : $rawPortNum;
                        }
                    } elseif (preg_match_all('/\d+/', $portName, $m)) {
                        $portNumber = (int)end($m[0]);
                    } else {
                        $portNumber = $idx;
                    }
                    $portStatus = $port['status'] === 'up' ? 'active' : 'inactive';

                    $dbPort = PonPort::withTrashed()
                        ->where('olt_id', $olt->id)
                        ->where(function ($q) use ($portName, $portNumber, $idx) {
                            $q->where('name', $portName)
                              ->orWhere('port_number', $portNumber)
                              ->orWhere('port_index', $idx);
                        })
                        ->first();

                    if (!$dbPort) {
                        $dbPort = PonPort::withTrashed()
                            ->where('olt_id', $olt->id)
                            ->where('code', $olt->code . '-PON-' . $portNumber)
                            ->first();
                    }

                    if ($dbPort && $dbPort->trashed()) {
                        $dbPort->restore();
                    }

                    $portCode = $olt->code . '-PON-' . $portNumber;
                    if (!$dbPort) {
                        if (PonPort::withTrashed()->where('code', $portCode)->exists()) {
                            $portCode = $olt->code . '-PON-' . $olt->id . '-' . $portNumber;
                        }
                        if (PonPort::withTrashed()->where('code', $portCode)->exists()) {
                            $portCode = $olt->code . '-PON-' . $olt->id . '-' . $portNumber . '-' . Str::lower(Str::random(4));
                        }
                        $dbPort = PonPort::create([
                            'olt_id' => $olt->id,
                            'code' => $portCode,
                            'name' => $portName,
                            'port_number' => $portNumber,
                            'port_index' => $idx,
                            'type' => $expectedPortType,
                            'status' => $portStatus,
                        ]);
                    } else {
                        $dbPort->update([
                            'status' => $portStatus,
                            'name' => $portName,
                            'port_number' => $portNumber,
                            'port_index' => $idx,
                            'type' => $expectedPortType,
                        ]);
                    }

                    $syncedPortIds[] = $dbPort->id;

                    // Optional DDM Optical Tx Power on SFP
                    try {
                        $sfpTx = $port['tx_power_dbm'] ?? $driver->getPonPortTxPower($idx);
                        if ($sfpTx !== null && $sfpTx > 0) {
                            $dbPort->update(['tx_power_dbm' => $sfpTx]);
                        }
                    } catch (\Throwable) {}

                    $this->recordMetric(
                        $olt,
                        'pon_port_status',
                        (int)($port['status'] === 'up'),
                        null,
                        $idx
                    );
                }

                // Bersihkan port usang / dummy (seperti port dummy GPON 0/0/1 atau port 17/18 yang salah hitung)
                if (!empty($syncedPortIds)) {
                    $stalePorts = PonPort::where('olt_id', $olt->id)
                        ->whereNotIn('id', $syncedPortIds)
                        ->get();

                    foreach ($stalePorts as $stale) {
                        $matchingActive = PonPort::where('olt_id', $olt->id)
                            ->whereIn('id', $syncedPortIds)
                            ->where(function ($q) use ($stale) {
                                $q->where('port_number', $stale->port_number)
                                  ->orWhere('port_number', $stale->port_number > 16 ? ($stale->port_number - 16) : $stale->port_number);
                            })
                            ->first();

                        if ($matchingActive) {
                            Onu::withoutGlobalScopes()->where('pon_port_id', $stale->id)
                                ->update([
                                    'pon_port_id' => $matchingActive->id,
                                    'pon_port' => $matchingActive->port_number,
                                ]);
                        }

                        // Ubah code stale port agar tidak bentrok dengan unique constraint MySQL jika di-soft delete
                        try {
                            $stale->update(['code' => $stale->code . '-old-' . time() . '-' . Str::lower(Str::random(4))]);
                        } catch (\Throwable) {}

                        $stale->delete();
                    }
                }
            });

            $alerts = [];
            $thresholds = config('olt-drivers.thresholds');
            if (($systemInfo['temperature'] ?? 0) >= $thresholds['olt_temperature_critical']) {
                $alerts[] = ['level' => 'critical', 'scope' => 'olt', 'olt' => $olt->name, 'msg' => "OLT temperature terlalu tinggi: {$systemInfo['temperature']}C"];
            }

            $onuOnline = 0;
            $onuOffline = 0;
            $updatedOnu = 0;
            $portErrors = [];
            $activePortCount = 0;

            // Hapus ONU dummy akibat respon error SNMP.
            // Dilindungi retry deadlock (MySQL 1213 / SQLSTATE 40001): DELETE dengan predikat
            // serial_number non-sargable (LIKE '%..%' + LENGTH()) memicu next-key lock yang
            // luas, sehingga rentan bentrok dengan transaksi upsert ONU yang berjalan paralel
            // (Bus::batch satu job per OLT). Kegagalan pembersihan ini bersifat non-fatal —
            // tidak boleh menggagalkan keseluruhan sinkronisasi OLT.
            try {
                DB::transaction(function () use ($olt) {
                    Onu::where('olt_id', $olt->id)
                        ->where(function ($q) {
                            $q->where('serial_number', 'like', '%NOSUCH%')
                              ->orWhere('serial_number', 'like', '%ERROR%')
                              ->orWhereRaw('LENGTH(serial_number) > 25');
                        })
                        ->delete();
                }, 5);
            } catch (Throwable $e) {
                Log::warning("OLT Polling {$olt->name}: gagal membersihkan ONU dummy (non-fatal)", [
                    'error' => $e->getMessage(),
                ]);
            }

            foreach ($ponPorts as $port) {
                if (($port['status'] ?? '') === 'up') {
                    $activePortCount++;
                }
                $idx = (int)($port['port_index'] ?? 0);
                if ($idx <= 0) {
                    continue;
                }

                $portName = $port['port_name'];
                if (preg_match('/\/(\d+)\/(\d+)$/', $portName, $sp)) {
                    $slotNum = (int)$sp[1];
                    $rawPortNum = (int)$sp[2];
                    if (count($ponPorts) <= 8 || ($olt->pon_port_count > 0 && $olt->pon_port_count <= 8)) {
                        $portNumber = $rawPortNum;
                    } else {
                        $portNumber = ($slotNum > 0) ? (($slotNum - 1) * 16 + $rawPortNum) : $rawPortNum;
                    }
                } elseif (preg_match_all('/\d+/', $portName, $m)) {
                    $portNumber = (int)end($m[0]);
                } else {
                    $portNumber = $idx;
                }

                $dbPort = PonPort::withTrashed()
                    ->where('olt_id', $olt->id)
                    ->where('name', $portName)
                    ->first();

                if (!$dbPort) {
                    $dbPort = PonPort::withTrashed()
                        ->where('olt_id', $olt->id)
                        ->where('port_number', $portNumber)
                        ->first();
                }

                try {
                    $onus = $driver->getOnuRxPower($idx);
                    \Illuminate\Support\Facades\Log::info("OLT Polling {$olt->name} Port {$port['port_name']} (idx {$idx}): found " . count($onus) . " ONUs");
                } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::error("ONU RxPower Failed for Port $idx", ["error" => $e->getMessage()]); $portErrors[] = $e->getMessage(); continue; }

                $baseOnuOnline = $onuOnline;
                $baseOnuOffline = $onuOffline;
                $baseUpdatedOnu = $updatedOnu;
                $baseAlerts = $alerts;

                DB::transaction(function () use ($olt, $idx, $port, $portNumber, $dbPort, $onus, &$onuOnline, &$onuOffline, &$updatedOnu, $thresholds, &$alerts, $baseOnuOnline, $baseOnuOffline, $baseUpdatedOnu, $baseAlerts) {
                    $onuOnline = $baseOnuOnline;
                    $onuOffline = $baseOnuOffline;
                    $updatedOnu = $baseUpdatedOnu;
                    $alerts = $baseAlerts;

                    $rxWarn = $thresholds['onu_rx_power_warning_low'] ?? -25.0;
                    $rxCrit = $thresholds['onu_rx_power_critical_low'] ?? -28.0;
                    $polledSns = [];
                    // True bila ada ONU pada port ini yang statusnya tidak dapat dipastikan
                    // (data status absen/parsial dari driver). Dipakai sebagai guard sweep.
                    $hasUnverified = false;

                    foreach ($onus as $item) {
                        $sn = $item['serial_number'] ?? null;
                        if (!$sn) {
                            continue;
                        }
                        $snNormalized = strtoupper(trim($sn));
                        $polledSns[] = $snNormalized;
                        $macAddress = null;
                        if (!empty($item['mac_address'])) {
                            $macCleaned = strtoupper(preg_replace('/[^A-F0-9]/i', '', trim($item['mac_address'])));
                            $macAddress = strlen($macCleaned) === 12 ? implode(':', str_split($macCleaned, 2)) : null;
                        }
                        // Candidate serial numbers (mendukung format ASCII dan Hex Vendor seperti ZTEG <-> 5A544547, HWTC, FHTT, CIOT, CDAT, VSOL)
                        $candidates = [$snNormalized];
                        if (str_starts_with($snNormalized, 'ZTEG')) {
                            $candidates[] = '5A544547' . substr($snNormalized, 4);
                        } elseif (str_starts_with($snNormalized, '5A544547')) {
                            $candidates[] = 'ZTEG' . substr($snNormalized, 8);
                        } elseif (str_starts_with($snNormalized, 'HWTC')) {
                            $candidates[] = '48575443' . substr($snNormalized, 4);
                        } elseif (str_starts_with($snNormalized, '48575443')) {
                            $candidates[] = 'HWTC' . substr($snNormalized, 8);
                        } elseif (str_starts_with($snNormalized, 'FHTT')) {
                            $candidates[] = '46485454' . substr($snNormalized, 4);
                        } elseif (str_starts_with($snNormalized, '46485454')) {
                            $candidates[] = 'FHTT' . substr($snNormalized, 8);
                        } elseif (str_starts_with($snNormalized, 'CIOT')) {
                            $candidates[] = '43494F54' . substr($snNormalized, 4);
                        } elseif (str_starts_with($snNormalized, '43494F54')) {
                            $candidates[] = 'CIOT' . substr($snNormalized, 8);
                        } elseif (str_starts_with($snNormalized, 'CDAT')) {
                            $candidates[] = '43444154' . substr($snNormalized, 4);
                        } elseif (str_starts_with($snNormalized, '43444154')) {
                            $candidates[] = 'CDAT' . substr($snNormalized, 8);
                        } elseif (str_starts_with($snNormalized, 'VSOL')) {
                            $candidates[] = '56534F4C' . substr($snNormalized, 4);
                        } elseif (str_starts_with($snNormalized, '56534F4C')) {
                            $candidates[] = 'VSOL' . substr($snNormalized, 8);
                        } elseif (str_starts_with($snNormalized, 'ALCL')) {
                            $candidates[] = '414C434C' . substr($snNormalized, 4);
                        } elseif (str_starts_with($snNormalized, '414C434C')) {
                            $candidates[] = 'ALCL' . substr($snNormalized, 8);
                        }
                        $candidates = array_values(array_unique(array_filter($candidates)));

                        foreach ($candidates as $cand) {
                            $polledSns[] = $cand;
                        }
                        if ($macAddress) {
                            $polledSns[] = $macAddress;
                            $polledSns[] = str_replace(':', '', $macAddress);
                            $polledSns[] = str_replace(':', '-', $macAddress);
                        }

                        // 1. Prioritas Utama: Cari secara global tanpa batasan branch/reseller scope
                        // (karena serial_number adalah identitas fisik unik pada database)
                        $onu = Onu::withoutGlobalScopes()->withTrashed()
                            ->whereIn('serial_number', $candidates)
                            ->first();

                        // 2. Prioritas Kedua: Cari secara global berdasarkan mac_address jika ada
                        if (!$onu && $macAddress) {
                            $onu = Onu::withoutGlobalScopes()->withTrashed()
                                ->where('mac_address', $macAddress)
                                ->first();
                        }

                        // 3. Prioritas Ketiga: Fallback cari berdasarkan port & index pada OLT ini
                        if (!$onu) {
                            $onu = Onu::withoutGlobalScopes()->withTrashed()
                                ->where('olt_id', $olt->id)
                                ->where(function ($q) use ($idx, $portNumber, $dbPort) {
                                    $q->where('pon_port', $idx);
                                    if (isset($portNumber) && $portNumber) {
                                        $q->orWhere('pon_port', $portNumber);
                                    }
                                    if ($dbPort) {
                                        $q->orWhere('pon_port_id', $dbPort->id);
                                    }
                                })
                                ->where('onu_id_on_olt', (int)($item['onu_index'] ?? 0))
                                ->first();
                        }

                        $status = $item['status'] ?? 'unknown';

                        // Golden rule 1: jika redaman optik RX valid (-38 s.d -6 dBm), laser modem aktif -> PASTI ONLINE!
                        if (!empty($item['rx_power_dbm']) && (float)$item['rx_power_dbm'] >= -38.0 && (float)$item['rx_power_dbm'] <= -6.0) {
                            $status = 'online';
                        }

                        // Golden rule 2: Korelasi live dengan GenieACS TR-069.
                        // HANYA dipakai bila OLT TIDAK mengekspos status pasti ('unknown').
                        // Jika OLT secara eksplisit menyatakan 'offline' (ada bukti status dari
                        // CLI/SNMP), keputusan OLT bersifat final (PON precedence): status offline
                        // TIDAK boleh ditimpa menjadi online hanya karena ada Inform ACS yang masih
                        // tersimpan (last_inform) — penyebab ONU yang sudah dicabut tetap terbaca Online.
                        if ($status === 'unknown') {
                            $acsActive = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                                ->where(function($q) use ($candidates, $macAddress) {
                                    $q->whereIn('serial_number', $candidates);
                                    if ($macAddress) {
                                        $q->orWhere('mac_address', $macAddress);
                                    }
                                })
                                ->where(function($q) {
                                    $q->where('status', 'online')
                                      ->orWhere('last_inform', '>=', now()->subHours(2));
                                })
                                ->exists();

                            if ($acsActive) {
                                $status = 'online';
                            }
                        }

                        // Tandai bila status ONU tidak dapat dipastikan (driver OLT tidak
                        // mengekspos data status). 'unknown' TIDAK boleh dipaksa offline.
                        $hasUnverified = ($status === 'unknown');

                        if ($onu && $onu->trashed()) {
                            // Pulihkan ONU jika terdeteksi online atau masih terdaftar secara sah pada perangkat OLT
                            $onu->restore();
                        }

                        if (!$onu) {
                            // Cek sekali lagi sebelum create untuk mencegah race condition duplicate serial_number
                            $existingWithSn = Onu::withoutGlobalScopes()->withTrashed()
                                ->whereIn('serial_number', $candidates)
                                ->first();
                            if ($existingWithSn) {
                                $onu = $existingWithSn;
                                if ($onu->trashed()) {
                                    $onu->restore();
                                }
                            } else {
                                try {
                                    $resolvedPortNum = ($dbPort && $dbPort->port_number) ? $dbPort->port_number : ($idx > 1000000 ? ($idx & 0xFF ?: (($idx >> 8) & 0xFF)) : $idx);
                                    $newStatusEnum = $status === 'online' ? 'active' : 'inactive';
                                    $onu = Onu::create([
                                        'olt_id' => $olt->id,
                                        'pon_port' => $resolvedPortNum,
                                        'pon_port_id' => $dbPort ? $dbPort->id : null,
                                        'onu_id_on_olt' => (int)($item['onu_index'] ?? 0),
                                        'serial_number' => $snNormalized,
                                        'mac_address' => $macAddress,
                                        'vendor_id' => $olt->vendor_id,
                                        'name' => !empty($item['name']) ? $item['name'] : ($snNormalized ?: ("ONU-{$idx}-" . ($item['onu_index'] ?? 0))),
                                        'model' => $item['model'] ?? null,
                                        'firmware_version' => $item['firmware_version'] ?? null,
                                        'status' => $newStatusEnum,
                                        'provision_status' => 'provisioned',
                                        'branch_id' => $olt->branch_id,
                                        'last_seen_at' => $status === 'online' ? now() : null,
                                    ]);
                                    
                                    try {
                                        app(\App\Services\ISP\CorrelationService::class)->evaluateOnu($onu);
                                    } catch (\Throwable $e) {
                                        Log::error('CorrelationService evaluateOnu error', ['msg' => $e->getMessage()]);
                                    }
                                } catch (\Illuminate\Database\QueryException $qe) {
                                    // Self-healing jika terjadi race condition duplicate serial number (Error 1062 / 23000)
                                    if ($qe->getCode() == 23000 || str_contains($qe->getMessage(), '1062')) {
                                        $onu = Onu::withoutGlobalScopes()->withTrashed()
                                            ->where(function ($q) use ($candidates, $macAddress) {
                                                $q->whereIn('serial_number', $candidates);
                                                if ($macAddress) {
                                                    $q->orWhere('mac_address', $macAddress);
                                                }
                                            })->first();

                                        if ($onu) {
                                            if ($onu->trashed() && $status === 'online') {
                                                $onu->restore();
                                            }
                                        } else {
                                            throw $qe;
                                        }
                                    } else {
                                        throw $qe;
                                    }
                                }
                            }
                        }

                        if ($status === 'online') {
                            $onuOnline++;
                        } else {
                            $onuOffline++;
                        }
                        $rxDbm = $item['rx_power_dbm'] ?? null;
                        $txDbm = $item['tx_power_dbm'] ?? null;
                        $snrDb = $item['snr_db'] ?? null;
                        $temperature = $item['temperature'] ?? null;
                        $firmware = $item['firmware_version'] ?? null;
                        $hardware = $item['hardware_version'] ?? null;
                        $model = $item['model'] ?? null;

                        if ($rxDbm !== null && $rxDbm <= $rxCrit) {
                            $alerts[] = ['level' => 'critical', 'scope' => 'onu', 'onu' => $onu->name, 'msg' => "RX terlalu rendah: {$rxDbm}dBm"];
                        } elseif ($rxDbm !== null && $rxDbm <= $rxWarn) {
                            $alerts[] = ['level' => 'warning', 'scope' => 'onu', 'onu' => $onu->name, 'msg' => "RX rendah: {$rxDbm}dBm"];
                        }

                        $oldStatusEnum = $onu->status;
                        if ($status === 'online') {
                            $newStatusEnum = 'active';
                        } elseif ($status === 'unknown') {
                            // Data status tidak tersedia dari OLT: JANGAN paksa offline.
                            // Pertahankan status terakhir agar tidak terjadi false mass outage.
                            $newStatusEnum = $oldStatusEnum;
                        } else {
                            $newStatusEnum = 'inactive';
                        }
                        
                        $resolvedPortNum = ($dbPort && $dbPort->port_number) ? $dbPort->port_number : ($idx > 1000000 ? ($idx & 0xFF ?: (($idx >> 8) & 0xFF)) : $idx);

                        $onuUpdate = [
                            'olt_id' => $olt->id,
                            'pon_port' => $resolvedPortNum,
                            'pon_port_id' => $dbPort ? $dbPort->id : null,
                            'onu_id_on_olt' => (int)($item['onu_index'] ?? $onu->onu_id_on_olt),
                            'rx_power_dbm' => ($status === 'unknown' && $rxDbm === null) ? $onu->rx_power_dbm : $rxDbm,
                            'tx_power_dbm' => ($status === 'unknown' && $txDbm === null) ? $onu->tx_power_dbm : $txDbm,
                            'snr_db' => ($status === 'unknown' && $snrDb === null) ? $onu->snr_db : $snrDb,
                            'temperature' => $temperature,
                            'distance_meters' => !empty($item['distance_meters']) ? (int)$item['distance_meters'] : $onu->distance_meters,
                            'last_seen_at' => $status === 'online' ? now() : $onu->last_seen_at,
                            'status' => $newStatusEnum,
                        ];
                        if (!empty($olt->branch_id) && $onu->branch_id !== $olt->branch_id) {
                            $onuUpdate['branch_id'] = $olt->branch_id;
                        }
                        if (!empty($macAddress)) {
                            $onuUpdate['mac_address'] = $macAddress;
                        }
                        if (!empty($firmware)) {
                            $onuUpdate['firmware_version'] = $firmware;
                        }
                        if (!empty($hardware)) {
                            $onuUpdate['hardware_version'] = $hardware;
                        }
                        if (!empty($model) && empty($onu->model)) {
                            $onuUpdate['model'] = $model;
                        }
                        if (!empty($item['name']) && trim((string) $item['name']) !== $snNormalized) {
                            $currentName = trim((string) ($onu->name ?? ''));
                            if ($currentName === '' || strtoupper($currentName) === $snNormalized || str_starts_with($currentName, 'ONU-')) {
                                $onuUpdate['name'] = trim((string) $item['name']);
                            }
                        }

                        // Cegah benturan duplicate unique serial_number
                        if (!empty($snNormalized) && $onu->serial_number !== $snNormalized) {
                            $conflict = Onu::withoutGlobalScopes()->withTrashed()
                                ->whereIn('serial_number', $candidates)
                                ->where('id', '!=', $onu->id)
                                ->first();
                            if ($conflict) {
                                // Record lain sudah memiliki serial_number ini.
                                // Alihkan pembaruan ke record $conflict tersebut sebagai representasi fisik modem yang sebenarnya.
                                $staleOnu = $onu;
                                $onu = $conflict;
                                if ($onu->trashed()) {
                                    $onu->restore();
                                }
                                $onuUpdate['serial_number'] = $snNormalized;
                                if ($staleOnu->id !== $onu->id && empty($staleOnu->customer_service_id)) {
                                    $staleOnu->update(['status' => 'inactive', 'onu_id_on_olt' => null]);
                                }
                            } else {
                                $onuUpdate['serial_number'] = $snNormalized;
                            }
                        }

                        try {
                            $onu->update($onuUpdate);
                        } catch (\Illuminate\Database\QueryException $qe) {
                            // Self-healing jika terjadi benturan 1062 duplicate key serial number
                            if ($qe->getCode() == 23000 || str_contains($qe->getMessage(), '1062')) {
                                $dup = Onu::withoutGlobalScopes()->withTrashed()
                                    ->whereIn('serial_number', $candidates)
                                    ->where('id', '!=', $onu->id)
                                    ->first();
                                if ($dup) {
                                    unset($onuUpdate['serial_number']);
                                    $onu->update($onuUpdate);
                                    if ($dup->trashed()) {
                                        $dup->restore();
                                    }
                                    $dup->update([
                                        'olt_id' => $olt->id,
                                        'pon_port' => $idx,
                                        'pon_port_id' => $dbPort ? $dbPort->id : null,
                                        'onu_id_on_olt' => (int)($item['onu_index'] ?? $dup->onu_id_on_olt),
                                        'status' => $newStatusEnum,
                                        'rx_power_dbm' => $rxDbm,
                                        'tx_power_dbm' => $txDbm,
                                        'last_seen_at' => $status === 'online' ? now() : $dup->last_seen_at,
                                    ]);
                                    $onu = $dup;
                                } else {
                                    throw $qe;
                                }
                            } else {
                                throw $qe;
                            }
                        }

                        if ($oldStatusEnum !== $newStatusEnum) {
                            $oldSt = $oldStatusEnum === 'active' ? 'online' : 'offline';
                            $newSt = $newStatusEnum === 'active' ? 'online' : 'offline';
                            
                            if ($newSt === 'offline' && $rxDbm !== null && $rxDbm <= $rxCrit) {
                                $newSt = 'los';
                            }
                            event(new \App\Events\ISP\OnuStatusChanged($onu->id, $oldSt, $newSt, $rxDbm));
                        }

                        try {
                            OnuSignal::create([
                                'onu_id' => $onu->id,
                                'olt_id' => $olt->id,
                                'pon_port' => $idx,
                                'rx_power_dbm' => $rxDbm,
                                'tx_power_dbm' => $txDbm,
                                'snr_db' => $snrDb,
                                'temperature' => $temperature,
                                'status' => $status,
                                'measured_at' => now(),
                            ]);
                        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::error("Swallowed exception caught: " . $e->getMessage());
        }
                        $updatedOnu++;
                    }
                    
                    // Mark ONUs as offline if they exist in DB for this port but were missing from OLT output
                    // SAFETY PROTOCOL: Jika OLT polling mengembalikan 0 ONU (misal CLI/SNMP timeout atau adapter parse mismatch),
                    // DILARANG KERAS menyapu offline massal (mencegah false mass outage seperti 326 ONU offline di CDATA-KANTOR)!
                    if (!empty($polledSns) && !$hasUnverified && ($dbPort || $idx || !empty($portNumber))) {
                        $missingOnus = \App\Models\ISP\Onu::withoutGlobalScopes()->where('olt_id', $olt->id)
                            ->where(function ($q) use ($dbPort, $idx, $portNumber) {
                                if ($dbPort) {
                                    $q->where('pon_port_id', $dbPort->id);
                                }
                                if ($idx) {
                                    $q->orWhere('pon_port', $idx);
                                }
                                if (!empty($portNumber)) {
                                    $q->orWhere('pon_port', $portNumber);
                                }
                            })
                            ->whereNotIn('serial_number', $polledSns)
                            ->get();
                            
                        foreach ($missingOnus as $mOnu) {
                            if (!empty($mOnu->mac_address) && in_array(strtoupper($mOnu->mac_address), $polledSns, true)) {
                                continue;
                            }

                            // Cek guard TR-069: Jika modem baru Inform dalam 15 menit terakhir, jangan matikan
                            $isRecentlyInforming = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                                ->where('serial_number', $mOnu->serial_number)
                                ->where('last_inform', '>=', now()->subMinutes(15))
                                ->exists();

                            if ($isRecentlyInforming) {
                                continue;
                            }

                            $onuOffline++;
                            if ($mOnu->status !== 'inactive') { // 'inactive' is Eloquent enum for offline
                                $oldSt = 'online';
                                $mOnu->update(['status' => 'inactive', 'rx_power_dbm' => null, 'tx_power_dbm' => null]);
                                event(new \App\Events\ISP\OnuStatusChanged($mOnu->id, $oldSt, 'offline', null));
                            }
                        }
                    } elseif (empty($polledSns)) {
                        \Illuminate\Support\Facades\Log::warning("OLT Polling {$olt->name} Port {$port['port_name']} (idx {$idx}): 0 ONU parsed. Skipping offline sweep to protect legitimate active ONUs.");
                    } elseif ($hasUnverified) {
                        \Illuminate\Support\Facades\Log::warning("OLT Polling {$olt->name} Port {$port['port_name']} (idx {$idx}): status ONU tidak lengkap (unknown). Skipping offline sweep untuk melindungi ONU aktif.");
                    }
                    
                }, 5);
            }

            if (count($portErrors) > 0) {
                if (count($portErrors) >= count($ponPorts)) {
                    throw new \Exception("Gagal membaca seluruh (" . count($portErrors) . ") port PON. Kemungkinan Telnet/SNMP timeout. Detail: " . implode(', ', array_unique($portErrors)));
                } else {
                    \Illuminate\Support\Facades\Log::warning("OLT Polling {$olt->name}: " . count($portErrors) . " dari " . count($ponPorts) . " port PON gagal di-poll: " . implode(', ', array_unique($portErrors)));
                    $alerts[] = ['level' => 'warning', 'scope' => 'olt', 'olt' => $olt->name, 'msg' => "Sebagian port PON (" . count($portErrors) . "/" . count($ponPorts) . ") timeout"];
                }
            }

            // Hitung jumlah riil ONU aktif & offline yang terdaftar pada OLT di database (single source of truth)
            $actualOnline = $olt->onus()->withoutGlobalScopes()->where('status', 'active')->count();
            $actualOffline = $olt->onus()->withoutGlobalScopes()->where('status', '!=', 'active')->count();

            $olt->update([
                'onu_active_count' => $actualOnline,
            ]);

            // Invalidasi cache daftar/topologi jaringan mobile karena status & redaman ONU berubah.
            $this->bumpMobileNetworkCache('devices', 'topology');

            if ($becameOnline) {
                $this->notifyOltStatus($olt, 'ONLINE', 'Koneksi SNMP ke OLT telah kembali normal dan port PON aktif.');
            }

            return [
                'success' => true,
                'olt_id' => $olt->id,
                'onu_online' => $actualOnline,
                'onu_offline' => $actualOffline,
                'alerts' => $alerts,
            ];
        } catch (Throwable $e) {
            $errorMsg = $e->getMessage();
            $isDbError = $e instanceof \Illuminate\Database\QueryException
                || $e instanceof \PDOException
                || str_contains($errorMsg, 'SQLSTATE')
                || str_contains($errorMsg, '1213')
                || str_contains($errorMsg, 'Deadlock')
                || str_contains($errorMsg, '40001');

            // Jika getSystemInfo gagal/timeout, cek apakah port manajemen OLT masih bisa dijangkau.
            // Jika masih bisa dijangkau, OLT sebenarnya ONLINE dan kendalanya hanya di akses SNMP.
            if (!$isDbError && !$oltReachable) {
                $oltReachable = $this->isHostPortReachable($olt);
            }

            $isSnmpAccessIssue = !$isDbError && $oltReachable;
            $previousError = \Illuminate\Support\Facades\Schema::hasColumn('olts', 'last_error')
                ? (string) ($olt->last_error ?? '')
                : '';

            Log::warning('OLT Poll failed', [
                'olt_id' => $olt->id,
                'category' => $isDbError ? 'db_error' : ($isSnmpAccessIssue ? 'snmp_access_error' : 'olt_offline'),
                'olt_reachable' => $oltReachable,
                'msg' => $errorMsg,
            ]);

            try {
                $payload = [
                    'last_polled_at' => now(),
                ];

                if ($isDbError) {
                    if ($oltReachable) {
                        $payload['status'] = 'active';
                    }
                } elseif ($isSnmpAccessIssue) {
                    $payload['status'] = 'active';
                } else {
                    $payload['status'] = 'inactive';
                }

                if (\Illuminate\Support\Facades\Schema::hasColumn('olts', 'last_error')) {
                    $payload['last_error'] = $errorMsg;
                }
                $olt->update($payload);

                if ($isSnmpAccessIssue) {
                    if ($previousError !== $errorMsg) {
                        $this->notifyOltStatus($olt, 'WARNING', "Perangkat OLT ONLINE/terjangkau, namun akses SNMP gagal: {$errorMsg}. Periksa SNMP Community / View OID atau tipe vendor OLT.");
                    }
                } elseif (!$isDbError && $wasActive) {
                    $this->notifyOltStatus($olt, 'OFFLINE', "Perangkat OLT tidak dapat dihubungi (SNMP & koneksi perangkat timeout): {$errorMsg}. Mohon periksa catu daya, router/uplink, atau jalur optik ke OLT.");
                }
            } catch (Throwable $dbErr) {
                Log::error("Failed updating OLT status on poll failure: " . $dbErr->getMessage());
            }

            return [
                'success' => false,
                'olt_id' => $olt->id,
                'error_type' => $isDbError ? 'db_error' : ($isSnmpAccessIssue ? 'snmp_access_error' : 'olt_offline'),
                'olt_reachable' => $oltReachable,
                'error' => $errorMsg,
                'message' => $errorMsg,
            ];
        }
    }

    /**
     * Cek cepat apakah host OLT masih merespon pada port manajemen TCP (Telnet/SSH/HTTP)
     * agar gangguan SNMP tidak salah diklasifikasikan sebagai OLT mati total (OFFLINE).
     */
    protected function isHostPortReachable(Olt $olt): bool
    {
        $host = trim((string) ($olt->ip_address ?: $olt->host ?: ''));
        if ($host === '') {
            return false;
        }

        $ports = array_values(array_unique(array_filter([
            (int) ($olt->port ?: 0),
            23,
            80,
            22,
        ], fn (int $p) => $p > 0)));

        foreach ($ports as $port) {
            $errno = 0;
            $errstr = '';
            $fp = @fsockopen($host, $port, $errno, $errstr, 0.8);
            if (is_resource($fp)) {
                fclose($fp);
                return true;
            }
        }

        return false;
    }

    /**
     * Kirim notifikasi status OLT (Online/Offline/Warning) ke Telegram.
     * SSOT pemanggilan alert OLT — di-gate oleh setting `telegram.notify_olt`.
     */
    protected function notifyOltStatus(Olt $olt, string $status, string $details): void
    {
        if (!(bool) \App\Models\Setting::getValue('telegram.notify_olt', true)) {
            return;
        }

        try {
            app(\App\Services\Telegram\TelegramService::class)->sendNetworkDeviceAlert(
                $olt->name ?? 'OLT ' . $olt->code,
                $olt->ip_address ?? '-',
                $status,
                $details,
                'OLT Fiber Optic'
            );
        } catch (Throwable $e) {
            Log::warning('OLT Telegram alert failed: ' . $e->getMessage());
        }
    }

    protected function recordMetric(Olt $olt, string $key, float $value, ?string $unit = null, ?int $ponPort = null): void
    {
        try {
            OltMetric::create([
                'olt_id' => $olt->id,
                'pon_port' => $ponPort,
                'metric_key' => $key,
                'metric_value' => $value,
                'unit' => $unit,
                'measured_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::debug('metric insert failed', ['msg' => $e->getMessage()]);
        }
    }

    /**
     * Naikkan versi cache jaringan mobile agar key lama (MobileNetworkApiController)
     * otomatis tidak terpakai tanpa perlu enumerasi key satu per satu.
     */
    protected function bumpMobileNetworkCache(string ...$buckets): void
    {
        foreach ($buckets as $bucket) {
            try {
                $key = "mobile.network.cache_version.{$bucket}";
                \Illuminate\Support\Facades\Cache::put(
                    $key,
                    (int) \Illuminate\Support\Facades\Cache::get($key, 1) + 1,
                    now()->addDays(30)
                );
            } catch (Throwable $e) {
                Log::debug('mobile network cache bump failed', ['bucket' => $bucket, 'msg' => $e->getMessage()]);
            }
        }
    }
}











