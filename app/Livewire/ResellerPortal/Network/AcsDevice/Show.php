<?php

namespace App\Livewire\ResellerPortal\Network\AcsDevice;

use App\Livewire\AdminComponent;
use App\Models\ACS\ACSDevice;
use App\Services\ACS\AcsTelemetryParser;
use App\Services\Adapters\Monitoring\GenieACSDriver;

class Show extends AdminComponent
{
    public $deviceId;
    public $device;

    public $wifiEnabled = true;
    public $wifiSsid = '';
    public $wifiPassword = '';
    public $wifiSecurity = 'WPA2PSK';
    public $showWifiModal = false;
    public $wlanTarget = '1';
    public $availableWlans = [];
    public $wifiSaving = false;
    public $cachedDeviceParams = null;

    public $connectedDevices = [];
    public $deviceStatus = [];

    public function mount($id = null)
    {
        parent::mount();
        $this->activeModule = 'reseller';
        $this->activePage = 'network-acs';

        $relations = [
            'customerService.pppoeUser',
            'customerService.serviceProfile',
            'asset',
            'onu.customerService.pppoeUser',
            'onu.customerService.serviceProfile',
            'olt',
            'pop',
            'odp',
            'vendor',
            'tasks' => function ($query) {
                $query->latest()->take(10);
            },
            'alarms' => function ($query) {
                $query->latest()->take(10);
            },
            'logs' => function ($query) {
                $query->latest()->take(10);
            }
        ];

        $device = null;
        if (is_numeric($id)) {
            $device = ACSDevice::forReseller()->with($relations)->find($id);
        }

        if (!$device) {
            $device = ACSDevice::forReseller()->with($relations)
                ->where(function($q) use ($id) {
                    $q->where('serial_number', $id)->orWhere('uuid', $id);
                })
                ->first();
        }

        if (!$device) {
            $onu = \App\Models\ISP\Onu::forReseller()->where('serial_number', $id)->orWhere('id', $id)->first();
            if ($onu && !empty($onu->serial_number)) {
                $device = ACSDevice::forReseller()->with($relations)->where('serial_number', $onu->serial_number)->first();
            }
        }

        if (!$device) {
            abort(404, 'Perangkat GenieACS tidak ditemukan.');
        }

        $this->device = $device;
        $this->deviceId = $device->id;
        
        $this->loadConnectedDevices();
        $this->loadDeviceStatus();
        
        $this->breadcrumbs = [
            ['label' => 'Reseller Portal', 'url' => route('reseller-portal.dashboard')],
            ['label' => 'Network & GIS', 'url' => route('reseller-portal.network.map')],
            ['label' => 'Devices GenieACS', 'url' => route('reseller-portal.network.acs-devices.index')],
            ['label' => $this->device->serial_number],
        ];
    }

    public function loadDeviceStatus(): void
    {
        $resolvedOnu = $this->device->resolved_onu ?? $this->device->onu;
        $firstNonEmpty = static function (...$candidates): ?string {
            foreach ($candidates as $cand) {
                if (is_scalar($cand)) {
                    $cand = trim((string) $cand);
                    if ($cand !== '' && $cand !== '-' && strtolower($cand) !== 'null' && strtolower($cand) !== 'undefined') {
                        return $cand;
                    }
                }
            }

            return null;
        };

        $this->deviceStatus = [
            'rx_power' => '-',
            'tx_power' => '-',
            'pppoe_username' => '-',
            'pppoe_password' => '-',
            'ssid_1' => '-',
            'ssid_2' => '-',
            'wan_ip' => '-',
            'wan_mac' => '-',
        ];

        $pppoeUser = null;
        $pppoePass = null;
        $wanIp = null;
        $wanMac = null;

        try {
            $driver = app(GenieACSDriver::class);
            $targetId = $this->device->uuid ?: $this->device->serial_number;
            $params = $driver->getDeviceParameters((string) $targetId);

            if (!empty($params)) {
                app(\App\Services\ACS\MonitoringService::class)->syncSingleDeviceStatusFromParams($this->device, $params);
            }

            // PON RX/TX Power using unified AcsTelemetryParser (ZTE swap anomaly detection & OLT fallback)
            $flat = AcsTelemetryParser::flatten($params);
            $optical = AcsTelemetryParser::parseOptical($flat, $resolvedOnu, $this->device);
            $rxPower = $optical['rx_power'];
            $txPower = $optical['tx_power'];

            if ($rxPower !== null && (float)$rxPower < 0) {
                try {
                    $this->device->update(['signal' => $rxPower]);
                    if ($resolvedOnu) {
                        $resolvedOnu->update(['rx_power_dbm' => $rxPower]);
                    }
                } catch (\Throwable) {}
            }
            if ($txPower !== null && (float)$txPower > 0 && $resolvedOnu) {
                try {
                    $resolvedOnu->update(['tx_power_dbm' => $txPower]);
                } catch (\Throwable) {}
            }

            // Parse WAN tree using unified parser (same primary PPPoE selection as Admin portal)
            $hardwareMetrics = AcsTelemetryParser::parseHardwareMetrics($flat, $this->device);
            $detectedVendor = $hardwareMetrics['vendor'] ?? ($this->device->manufacturer ?? 'generic');
            $csForDesired = $this->device->customerService ?? $resolvedOnu?->customerService;
            $desiredState = $csForDesired ? [
                'username' => $csForDesired->username ?? $csForDesired->pppoeUser?->username,
                'vlan_id' => $csForDesired->serviceProfile?->vlan_id,
            ] : null;
            $wanConnections = AcsTelemetryParser::parseWanTree($params, $detectedVendor, $desiredState);
            $activePppWan = $this->resolvePrimaryPppoeWan($wanConnections);
            $activePppPath = $activePppWan['fullPath'] ?? null;
            $routedPppoeUsername = collect($wanConnections)
                ->filter(fn ($wan) => ($wan['type'] ?? '') === 'PPPoE'
                    && !str_contains(strtoupper((string) ($wan['connection_type'] ?? '')), 'BRIDGED'))
                ->pluck('username')
                ->first(fn ($username) => is_scalar($username)
                    && trim((string) $username) !== ''
                    && trim((string) $username) !== '-');

            // Find WAN IP, MAC, PPPoE stats dynamically
            $wanDevices = $params['InternetGatewayDevice']['WANDevice'] ?? $params['Device']['WANDevice'] ?? [];
            $bestPppScore = -1;
            if (is_array($wanDevices)) {
                foreach ($wanDevices as $wdIndex => $wdNode) {
                    if (!is_numeric($wdIndex) || !is_array($wdNode)) continue;

                    $connDevices = $wdNode['WANConnectionDevice'] ?? [];
                    if (!is_array($connDevices)) continue;
                    foreach ($connDevices as $cdIndex => $cdNode) {
                        if (!is_numeric($cdIndex) || !is_array($cdNode)) continue;

                        // Check PPPoE (prioritaskan WAN PPP yang aktif & connected agar username lama tidak menimpa yang baru)
                        $ppp = $cdNode['WANPPPConnection'] ?? [];
                        if (is_array($ppp)) {
                            foreach ($ppp as $pIndex => $pNode) {
                                if (!is_numeric($pIndex) || !is_array($pNode)) continue;
                                if (isset($pNode['ExternalIPAddress']['_value']) && $pNode['ExternalIPAddress']['_value'] && $pNode['ExternalIPAddress']['_value'] !== '0.0.0.0') {
                                    $wanIp = $pNode['ExternalIPAddress']['_value'];
                                }
                                if (isset($pNode['MACAddress']['_value']) && $pNode['MACAddress']['_value']) {
                                    $wanMac = $pNode['MACAddress']['_value'];
                                }
                                $u = $pNode['Username']['_value'] ?? null;
                                if ($u) {
                                    $rawEn = $pNode['Enable']['_value'] ?? true;
                                    $isEn = filter_var($rawEn, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? (bool) $rawEn;
                                    $statusStr = strtolower((string) ($pNode['ConnectionStatus']['_value'] ?? ''));
                                    $score = ($isEn ? 100 : 0)
                                        + (str_contains($statusStr, 'connected') && !str_contains($statusStr, 'disconnected') ? 50 : 0)
                                        + 10;
                                    if ($score > $bestPppScore) {
                                        $bestPppScore = $score;
                                        $pppoeUser = $u;
                                        if (isset($pNode['Password']['_value']) && $pNode['Password']['_value']) {
                                            $pppoePass = $pNode['Password']['_value'];
                                        }
                                    }
                                }
                            }
                        }

                        // Check IPoE
                        $ip = $cdNode['WANIPConnection'] ?? [];
                        if (is_array($ip)) {
                            foreach ($ip as $iIndex => $iNode) {
                                if (!is_numeric($iIndex) || !is_array($iNode)) continue;
                                if (isset($iNode['ExternalIPAddress']['_value']) && $iNode['ExternalIPAddress']['_value'] && $iNode['ExternalIPAddress']['_value'] !== '0.0.0.0') {
                                    $wanIp = $iNode['ExternalIPAddress']['_value'];
                                }
                                if (isset($iNode['MACAddress']['_value']) && $iNode['MACAddress']['_value']) {
                                    $wanMac = $iNode['MACAddress']['_value'];
                                }
                            }
                        }
                    }
                }
            }

            $scanPppoeUser = collect($flat)->first(function ($v, $k) {
                return (str_contains($k, 'WANPPPConnection') || str_contains($k, 'PPP.Interface'))
                    && str_ends_with($k, 'Username')
                    && is_scalar($v)
                    && trim((string) $v) !== '';
            });

            $pppoeUser = $firstNonEmpty(
                $activePppWan['username'] ?? null,
                $routedPppoeUsername,
                $activePppPath ? ($flat[$activePppPath . '.Username'] ?? null) : null,
                $pppoeUser,
                $flat['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Username'] ?? null,
                $flat['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1.Username'] ?? null,
                $flat['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.3.WANPPPConnection.1.Username'] ?? null,
                $flat['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.4.WANPPPConnection.1.Username'] ?? null,
                $flat['Device.PPP.Interface.1.Username'] ?? null,
                $flat['Device.PPP.Interface.2.Username'] ?? null,
                $scanPppoeUser,
                $flat['VirtualParameters.pppoeUsername'] ?? null,
                $flat['VirtualParameters.pppoeUsername2'] ?? null,
                $flat['VirtualParameters.pppUsername'] ?? null,
                $flat['VirtualParameters.pppoe_username'] ?? null,
                $flat['VirtualParameters.Username'] ?? null,
                $flat['VirtualParameters.getpppoeuser'] ?? null,
            );

            $scanPppoePass = collect($flat)->first(function ($v, $k) {
                return (str_contains($k, 'WANPPPConnection') || str_contains($k, 'PPP.Interface'))
                    && str_ends_with($k, 'Password')
                    && is_scalar($v)
                    && trim((string) $v) !== '';
            });

            $pppoePass = $firstNonEmpty(
                $activePppPath ? ($flat[$activePppPath . '.Password'] ?? null) : null,
                $pppoePass,
                $flat['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Password'] ?? null,
                $flat['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1.Password'] ?? null,
                $flat['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.3.WANPPPConnection.1.Password'] ?? null,
                $flat['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.4.WANPPPConnection.1.Password'] ?? null,
                $flat['Device.PPP.Interface.1.Password'] ?? null,
                $flat['Device.PPP.Interface.2.Password'] ?? null,
                $scanPppoePass,
                $flat['VirtualParameters.pppoePassword'] ?? null,
                $flat['VirtualParameters.pppoePassword2'] ?? null,
                $flat['VirtualParameters.pppPassword'] ?? null,
                $flat['VirtualParameters.pppoe_password'] ?? null,
            );

            $activeRoutedIpWan = collect($wanConnections)->first(function ($wan) {
                return empty($wan['is_tr069'])
                    && !empty($wan['ip_address'])
                    && !str_contains(strtoupper((string) ($wan['connection_type'] ?? '')), 'BRIDGED');
            });

            $wanIp = $firstNonEmpty(
                $activePppWan['ip_address'] ?? null,
                $activeRoutedIpWan['ip_address'] ?? null,
                $flat['VirtualParameters.pppoeIP'] ?? null,
                $wanIp,
                $this->device->ip_address,
            );

            // SSIDs (Dynamic search)
            $ssid1 = null;
            $ssid2 = null;
            $wlanNode = $params['InternetGatewayDevice']['LANDevice']['1']['WLANConfiguration'] ?? $params['Device']['WiFi']['SSID'] ?? [];
            if (is_array($wlanNode)) {
                foreach ($wlanNode as $key => $node) {
                    if (is_numeric($key) && is_array($node)) {
                        if (isset($node['SSID']['_value']) && $node['SSID']['_value']) {
                            if ($ssid1 === null) {
                                $ssid1 = $node['SSID']['_value'];
                            } elseif ($ssid2 === null && $node['SSID']['_value'] !== $ssid1) {
                                $ssid2 = $node['SSID']['_value'];
                            }
                        }
                    }
                }
            }

            $this->deviceStatus = [
                'rx_power' => $rxPower !== null ? round((float) $rxPower, 2) . ' dBm' : '-',
                'tx_power' => $txPower !== null ? round((float) $txPower, 2) . ' dBm' : '-',
                'pppoe_username' => $pppoeUser ?? '-',
                'pppoe_password' => $pppoePass ?? '-',
                'ssid_1' => is_scalar($ssid1) && $ssid1 ? (string) $ssid1 : '-',
                'ssid_2' => is_scalar($ssid2) && $ssid2 ? (string) $ssid2 : '-',
                'wan_ip' => $wanIp ?? '-',
                'wan_mac' => is_scalar($wanMac) && $wanMac ? (string) $wanMac : '-',
            ];
        } catch (\Throwable $e) {
            // Preserve defaults and fall back to dsBilling database credentials below.
        }

        // Database fallback guarantees PPPoE credentials still show even when GenieACS TR-069 params are sparse or unreachable.
        if ($this->deviceStatus['pppoe_username'] === '-' || $this->deviceStatus['pppoe_password'] === '-') {
            $dbCreds = $this->resolveDatabasePppoeCredentials($resolvedOnu);
            if ($this->deviceStatus['pppoe_username'] === '-') {
                $this->deviceStatus['pppoe_username'] = $firstNonEmpty($dbCreds['username'] ?? null) ?? '-';
            }
            if ($this->deviceStatus['pppoe_password'] === '-') {
                $this->deviceStatus['pppoe_password'] = $firstNonEmpty($dbCreds['password'] ?? null) ?? '-';
            }
        }
    }

    private function resolvePrimaryPppoeWan(array $wanConnections): ?array
    {
        $bestWan = null;
        $bestScore = -1;

        foreach ($wanConnections as $wan) {
            if (($wan['type'] ?? '') !== 'PPPoE' || empty($wan['fullPath'])) {
                continue;
            }

            $statusStr = strtolower((string) ($wan['status'] ?? ''));
            $isConnected = str_contains($statusStr, 'connected') && !str_contains($statusStr, 'disconnected');
            $hasUsername = !empty($wan['username']) && $wan['username'] !== '-';
            $isBridged = str_contains(strtoupper((string) ($wan['connection_type'] ?? '')), 'BRIDGED');

            $score = (!empty($wan['enable']) ? 100 : 0)
                + ($isConnected ? 50 : 0)
                + ($hasUsername ? 20 : 0)
                + (!$isBridged ? 10 : 0);

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestWan = $wan;
            }
        }

        return $bestWan;
    }

    private function resolveDatabasePppoeCredentials($resolvedOnu = null): array
    {
        $dbUsername = $this->device->customerService?->username
            ?? $this->device->customerService?->pppoeUser?->username
            ?? $this->device->onu?->customerService?->username
            ?? $this->device->onu?->customerService?->pppoeUser?->username
            ?? $resolvedOnu?->customerService?->username
            ?? $resolvedOnu?->customerService?->pppoeUser?->username
            ?? null;

        $dbPassword = $this->device->customerService?->pppoeUser?->cleartext_password
            ?? $this->device->customerService?->pppoeUser?->password
            ?? $this->device->customerService?->password
            ?? $this->device->onu?->customerService?->pppoeUser?->cleartext_password
            ?? $this->device->onu?->customerService?->pppoeUser?->password
            ?? $resolvedOnu?->customerService?->pppoeUser?->cleartext_password
            ?? $resolvedOnu?->customerService?->pppoeUser?->password
            ?? null;

        if ((!$dbUsername || !$dbPassword) && !empty($this->device->customer_service_id)) {
            $cs = \App\Models\Customer\CustomerService::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
                ->with(['pppoeUser' => fn ($q) => $q->withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])])
                ->find($this->device->customer_service_id);
            $dbUsername = $dbUsername ?: ($cs?->username ?? $cs?->pppoeUser?->username);
            $dbPassword = $dbPassword ?: ($cs?->pppoeUser?->cleartext_password ?? $cs?->pppoeUser?->password ?? $cs?->password);
        }

        // Perangkat telah lolos otorisasi pada mount() melalui ACSDevice::forReseller() (SSOT akses).
        // Resolusi kredensial di sini murni untuk tampilan, sehingga scope reseller tidak boleh
        // memblokir (mis. username/password tetap '-' tanpa alasan) — gunakan lookups tanpa scope.
        if ((!$dbUsername || !$dbPassword) && !empty($this->device->serial_number)) {
            $onu = \App\Models\ISP\Onu::withoutGlobalScopes(['branch_isolation'])
                ->with(['customerService' => fn ($q) => $q->withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
                    ->with(['pppoeUser' => fn ($pq) => $pq->withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])])])
                ->where('serial_number', $this->device->serial_number)
                ->first();
            $dbUsername = $dbUsername ?: ($onu?->customerService?->username ?? $onu?->customerService?->pppoeUser?->username);
            $dbPassword = $dbPassword ?: ($onu?->customerService?->pppoeUser?->cleartext_password ?? $onu?->customerService?->pppoeUser?->password ?? $onu?->customerService?->password);
        }

        if ((!$dbUsername || !$dbPassword) && !empty($this->device->mac_address)) {
            $pppoeByMac = \App\Models\ISP\PPPoEUser::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
                ->where('mac_address', $this->device->mac_address)
                ->first();
            $dbUsername = $dbUsername ?: $pppoeByMac?->username;
            $dbPassword = $dbPassword ?: ($pppoeByMac?->cleartext_password ?? $pppoeByMac?->password);
        }

        return [
            'username' => $dbUsername,
            'password' => $dbPassword,
        ];
    }

    public function loadConnectedDevices(): void
    {
        try {
            $driver = app(GenieACSDriver::class);
            $targetId = $this->device->uuid ?: $this->device->serial_number;
            $driver->refreshConnectedDevicesTask((string) $targetId);
            $this->connectedDevices = $driver->getConnectedDevices((string) $targetId);
        } catch (\Throwable $e) {
            $this->connectedDevices = [];
        }
    }

    public function summonDevice(): void
    {
        try {
            $driver = app(GenieACSDriver::class);
            $targetId = $this->device->uuid ?: $this->device->serial_number;
            $res = $driver->summonDeviceResult((string) $targetId);
            $success = !empty($res['connection_request_success']) || !empty($res['is_online']);
            
            \App\Models\ACS\DeviceTask::create([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'acs_device_id' => $this->device->id,
                'type' => 'connection_request',
                'status' => $success ? 'completed' : 'failed',
                'created_by' => auth()->id()
            ]);

            if ($success) {
                $this->device->update(['status' => 'online', 'last_contact' => now()]);
                if ($this->device->onu_id) {
                    \App\Models\ISP\Onu::withoutGlobalScopes()
                        ->where('id', $this->device->onu_id)
                        ->update(['status' => 'active', 'last_seen_at' => now()]);
                }
                $this->cachedDeviceParams = null;
                $this->loadDeviceStatus();
                $this->loadConnectedDevices();
                session()->flash('success', 'Perintah Summon (Connection Request) berhasil: modem merespons online dan data terbaru telah dimuat.');
                $this->dispatch('notify', ['type' => 'success', 'message' => 'Summon berhasil, perangkat online.']);
            } elseif (!array_key_exists('nbi_reachable', $res) || !empty($res['nbi_reachable'])) {
                $this->device->update(['status' => 'offline', 'last_contact' => now()->subHours(1)]);
                if ($this->device->onu_id) {
                    \App\Models\ISP\Onu::withoutGlobalScopes()
                        ->where('id', $this->device->onu_id)
                        ->update(['status' => 'inactive', 'last_seen_at' => now()->subHours(1)]);
                }
                $this->device->refresh();
                session()->flash('error', '⚠️ Perangkat tidak merespons Connection Request dan tidak aktif di ACS (Offline / Kabel optik tercabut / Modem mati). Status diperbarui ke OFFLINE.');
                $this->dispatch('notify', ['type' => 'error', 'message' => 'Perangkat tidak merespons (Offline).']);
            } else {
                session()->flash('warning', '⚠️ Server GenieACS NBI tidak merespons tepat waktu. Status perangkat tidak diubah ke offline.');
                $this->dispatch('notify', ['type' => 'warning', 'message' => 'API GenieACS NBI timeout; status dipertahankan.']);
            }
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal mengirim perintah Summon: ' . $e->getMessage());
        }
    }

    public function rebootDevice(): void
    {
        $user = auth()->user();
        if ($user && !$user->hasPermission('onu.reboot') && !$user->hasPermission('olt.view') && !$user->hasPermission('onu.view')) {
            session()->flash('error', 'Anda tidak memiliki izin untuk melakukan reboot perangkat.');
            return;
        }

        try {
            $driver = app(GenieACSDriver::class);
            $targetId = $this->device->uuid ?: $this->device->serial_number;
            $driver->rebootDevice((string) $targetId);
            
            \App\Models\ACS\DeviceTask::create([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'acs_device_id' => $this->device->id,
                'type' => 'reboot',
                'status' => 'pending',
                'created_by' => auth()->id()
            ]);

            session()->flash('success', 'Perintah reboot telah dikirim ke perangkat via TR-069.');
            $this->device->refresh();
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal mengirim perintah reboot: ' . $e->getMessage());
        }
    }

    private function getAvailableWlans(): array
    {
        $wlans = [];
        $params = $this->cachedDeviceParams;
        if (!$params) return [];

        // Check TR-098
        $wlanNode = $params['InternetGatewayDevice']['LANDevice']['1']['WLANConfiguration'] ?? [];
        if (is_array($wlanNode)) {
            foreach ($wlanNode as $key => $node) {
                if (is_numeric($key) && is_array($node)) {
                    $ssid = $node['SSID']['_value'] ?? '';
                    $name = $ssid ? "WLAN $key ($ssid)" : "WLAN $key";
                    $wlans[$key] = $name;
                }
            }
        }

        // Check TR-181 if empty
        if (empty($wlans)) {
            $wlanNode = $params['Device']['WiFi']['SSID'] ?? [];
            if (is_array($wlanNode)) {
                foreach ($wlanNode as $key => $node) {
                    if (is_numeric($key) && is_array($node)) {
                        $ssid = $node['SSID']['_value'] ?? '';
                        $name = $ssid ? "WLAN $key ($ssid)" : "WLAN $key";
                        $wlans[$key] = $name;
                    }
                }
            }
        }

        if (empty($wlans)) {
            $wlans = [
                '1' => 'WLAN 1 (Utama - 2.4GHz)',
                '5' => 'WLAN 5 (Utama - 5GHz)'
            ];
        }

        return $wlans;
    }

    public function openWifiModal(): void
    {
        $this->showWifiModal = true;
        $this->cachedDeviceParams = null;
        $this->loadWifiCredentials();
        $this->availableWlans = $this->getAvailableWlans();
        if (!isset($this->availableWlans[$this->wlanTarget])) {
            $this->wlanTarget = array_key_first($this->availableWlans) ?? '1';
            $this->loadWifiCredentials();
        }
    }

    public function updatedWlanTarget(): void
    {
        $this->loadWifiCredentials();
    }

    private function extractParam(array $params, string $path)
    {
        $parts = explode('.', $path);
        $node = $params;
        foreach ($parts as $p) {
            if (!is_array($node) || !array_key_exists($p, $node)) return null;
            $node = $node[$p];
        }
        return isset($node['_value']) ? $node['_value'] : null;
    }

    private function pathExists(array $params, string $path): bool
    {
        $parts = explode('.', $path);
        $node = $params;
        foreach ($parts as $p) {
            if (!is_array($node) || !array_key_exists($p, $node)) return false;
            $node = $node[$p];
        }
        return true;
    }

    public function loadWifiCredentials(): void
    {
        try {
            $driver = app(GenieACSDriver::class);
            $targetId = $this->device->uuid ?: $this->device->serial_number;
            if (!$this->cachedDeviceParams) {
                $this->cachedDeviceParams = $driver->getDeviceParameters((string) $targetId);
            }
            $params = $this->cachedDeviceParams;
            $wlanIndex = $this->wlanTarget;
            
            $rawEnable = $this->extractParam($params, "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.Enable")
                ?? $this->extractParam($params, "Device.WiFi.SSID.{$wlanIndex}.Enable")
                ?? true;
            $parsedEnable = filter_var($rawEnable, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            $this->wifiEnabled = $parsedEnable !== null ? $parsedEnable : (bool) $rawEnable;
            
            $this->wifiSsid = 
                $this->extractParam($params, "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.SSID")
                ?? $this->extractParam($params, "Device.WiFi.SSID.{$wlanIndex}.SSID")
                ?? '';
            
            $this->wifiPassword = 
                $this->extractParam($params, "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.PreSharedKey.1.KeyPassphrase")
                ?? $this->extractParam($params, "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.KeyPassphrase")
                ?? $this->extractParam($params, "Device.WiFi.AccessPoint.{$wlanIndex}.Security.KeyPassphrase")
                ?? '';

            $rawSecurity = 
                $this->extractParam($params, "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.BeaconType")
                ?? $this->extractParam($params, "Device.WiFi.AccessPoint.{$wlanIndex}.Security.ModeEnabled")
                ?? '';
            
            if (in_array($rawSecurity, ['11i', 'WPA2-Personal'])) {
                $this->wifiSecurity = 'WPA2PSK';
            } elseif (in_array($rawSecurity, ['WPAand11i', 'WPA-WPA2-Personal', 'WPA-Personal', 'WPA'])) {
                $this->wifiSecurity = 'WPAPSKWPA2PSK';
            } elseif (in_array($rawSecurity, ['Basic', 'WEP-128', 'WEP-64'])) {
                $this->wifiSecurity = 'Basic';
            } elseif (in_array(strtolower((string) $rawSecurity), ['none', 'open'], true)) {
                $this->wifiSecurity = 'None';
            } else {
                $this->wifiSecurity = $rawSecurity ? 'WPA2PSK' : 'None';
            }
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal mengambil data WiFi saat ini: ' . $e->getMessage());
        }
    }

    public function saveWifi(): void
    {
        if ($this->wifiEnabled) {
            $this->validate([
                'wifiSsid' => 'required|string|min:2|max:32',
                'wifiPassword' => 'nullable|string|min:8|max:63',
                'wifiSecurity' => 'required|string',
            ]);
        } else {
            $this->validate([
                'wifiSsid' => 'nullable|string|max:32',
                'wifiPassword' => 'nullable|string|max:63',
                'wifiSecurity' => 'required|string',
            ]);
        }

        try {
            $driver = app(GenieACSDriver::class);
            $targetId = $this->device->uuid ?: $this->device->serial_number;
            $wlanIndex = $this->wlanTarget;
            
            if (!$this->cachedDeviceParams) {
                $this->cachedDeviceParams = $driver->getDeviceParameters((string) $targetId);
            }
            $params = $this->cachedDeviceParams;
            
            $paramsToSet = [];
            $enableCandidates = [
                "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.Enable",
                "Device.WiFi.SSID.{$wlanIndex}.Enable",
            ];
            $enableSet = false;
            foreach ($enableCandidates as $path) {
                if ($this->pathExists($params, $path)) {
                    $paramsToSet[$path] = (bool) $this->wifiEnabled;
                    $enableSet = true;
                    break;
                }
            }
            if (!$enableSet) {
                $paramsToSet[$enableCandidates[0]] = (bool) $this->wifiEnabled;
            }

            if ($this->wifiEnabled) {
                $ssidCandidates = [
                    "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.SSID",
                    "Device.WiFi.SSID.{$wlanIndex}.SSID",
                ];
                foreach ($ssidCandidates as $path) {
                    if ($this->pathExists($params, $path)) {
                        $paramsToSet[$path] = $this->wifiSsid;
                        break;
                    }
                }
                if (!isset($paramsToSet[$ssidCandidates[0]]) && !isset($paramsToSet[$ssidCandidates[1]])) {
                    $paramsToSet[$ssidCandidates[0]] = $this->wifiSsid;
                }
                
                if (!empty($this->wifiPassword) && !in_array($this->wifiSecurity, ['None', 'Basic', 'Open'])) {
                    $passCandidates = [
                        "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.PreSharedKey.1.KeyPassphrase",
                        "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.KeyPassphrase",
                        "Device.WiFi.AccessPoint.{$wlanIndex}.Security.KeyPassphrase",
                    ];
                    $passSet = false;
                    foreach ($passCandidates as $path) {
                        if ($this->pathExists($params, $path)) {
                            $paramsToSet[$path] = $this->wifiPassword;
                            $passSet = true;
                            break;
                        }
                    }
                    if (!$passSet && count($passCandidates) > 0) {
                        $paramsToSet[$passCandidates[0]] = $this->wifiPassword;
                    }
                }
                
                $secMode = $this->wifiSecurity;
                $openBeacon = $driver->resolveOpenBeaconValue(
                    (string) ($this->device->vendor?->name ?? 'default'),
                    (string) ($params['_id'] ?? $targetId)
                );
                $tr098Modes = [
                    'WPA2PSK' => '11i',
                    'WPAPSKWPA2PSK' => 'WPAand11i',
                    'Basic' => 'Basic',
                    'None' => $openBeacon,
                ];
                $tr181Modes = [
                    'WPA2PSK' => 'WPA2-Personal',
                    'WPAPSKWPA2PSK' => 'WPA-WPA2-Personal',
                    'Basic' => 'WEP-128',
                    'None' => 'None',
                ];

                $secCandidates = [
                    "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.BeaconType" => $tr098Modes,
                    "Device.WiFi.AccessPoint.{$wlanIndex}.Security.ModeEnabled" => $tr181Modes,
                ];

                foreach ($secCandidates as $path => $mapping) {
                    if ($this->pathExists($params, $path)) {
                        $paramsToSet[$path] = $mapping[$secMode] ?? $secMode;
                        break;
                    }
                }
                if (!isset($paramsToSet[array_keys($secCandidates)[0]]) && !isset($paramsToSet[array_keys($secCandidates)[1]])) {
                    $paramsToSet[array_keys($secCandidates)[0]] = $tr098Modes[$secMode] ?? $secMode;
                }
                if ($secMode === 'None' && $openBeacon === 'Basic' && isset($paramsToSet[array_keys($secCandidates)[0]])) {
                    // Huawei/FiberHome: Open = Basic tanpa enkripsi WEP.
                    $paramsToSet["InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.BasicEncryptionModes"] = 'None';
                }
            }
            
            $trueDeviceId = $params['_id'] ?? $targetId;
            $success = $driver->setParameterValues((string) $trueDeviceId, $paramsToSet);
            
            \App\Models\ACS\DeviceTask::create([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'acs_device_id' => $this->device->id,
                'type' => "change_wifi_{$wlanIndex}",
                'status' => $success ? 'completed' : 'failed',
                'created_by' => auth()->id()
            ]);

            if ($success) {
                $msg = $this->wifiEnabled
                    ? 'SSID dan Password WiFi berhasil dikirim dan diterapkan ke perangkat!'
                    : "WiFi SSID {$wlanIndex} berhasil dinonaktifkan pada perangkat!";
                session()->flash('success', $msg);
            } else {
                session()->flash('error', 'Task terkirim ke GenieACS tapi belum dikonfirmasi. Periksa status task.');
            }
            
            $this->showWifiModal = false;
            $this->cachedDeviceParams = null;
            $this->device->refresh();
            $this->loadDeviceStatus();
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal mengganti WiFi: ' . $e->getMessage());
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Gagal mengganti WiFi: ' . $e->getMessage()]);
            $this->showWifiModal = false;
        }
    }

    public function rendering($view, $data)
    {
        $view->layout('layouts.enterprise');
    }

    public function render()
    {
        return view('livewire.reseller-portal.network.acs-device.show');
    }
}
