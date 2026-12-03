<?php

namespace App\Livewire\Isp\Onu;

use App\Livewire\AdminComponent;
use App\Models\ACS\ACSDevice;
use App\Models\Customer\CustomerService;
use App\Models\ISP\Onu as OnuModel;
use App\Services\ACS\AcsTelemetryParser;
use App\Services\ACS\MonitoringService;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use App\Services\Provisioning\OnuConfigurationJobEngine;
use App\Services\Provisioning\WanConfigurationService;
use App\Services\Provisioning\WifiConfigurationService;

class Show extends AdminComponent
{
    public $onuId;
    public $onu;
    // UI State
    public $showWifiModal = false;
    public $showWanModal = false;
    public $showRebootModal = false;

    // Live GenieACS Telemetry State
    public ?string $liveWifiSsid = null;
    public ?string $liveWifiSsid5g = null;
    public bool $liveWifiEnabled = true;

    // WiFi Form
    public $wifiSsid = '';
    public $wifiPassword = '';
    public $wifiEnabled = true;

    // WAN Form
    public $wanMode = 'pppoe';
    public $wanUsername = '';
    public $wanPassword = '';
    public $wanVlan = '';
    public $customerServiceId = null;
    public $customerServices = [];

    public function mount($id = null)
    {
        parent::mount();
        $this->activeModule = 'isp';
        $this->activePage = 'onus';
        $this->onuId = $id;
        $this->onu = OnuModel::with(['olt', 'vendor', 'onuPorts', 'acsDevice', 'customerService.customer', 'customerService.service', 'customerService.serviceProfile', 'odp', 'branch'])->findOrFail($id);
        $this->customerServices = CustomerService::with(['customer', 'service', 'serviceProfile', 'networkProfile'])->where('onu_id', $id)->get();
        if ($this->customerServices->count() > 0) {
            $cs = $this->customerServices->first();
            $this->customerServiceId = $cs->id;
            $this->wanUsername = $cs->username;
            $this->wanVlan = $cs->networkProfile?->vlan_id;
        }

        $this->syncLiveGenieAcsTelemetry(updateOptical: false);
    }

    protected function resolveLinkedAcsDevice(): ?ACSDevice
    {
        if ($this->onu?->acsDevice) {
            return $this->onu->acsDevice;
        }

        $sn = trim((string) ($this->onu?->serial_number ?? ''));
        return ACSDevice::withoutGlobalScopes()
            ->where(function ($q) use ($sn) {
                $q->where('onu_id', $this->onu->id);
                if ($sn !== '') {
                    $q->orWhereRaw('UPPER(serial_number) = ?', [strtoupper($sn)]);
                }
            })
            ->first();
    }

    /**
     * Ambil parameter live dari GenieACS (Wi-Fi SSID 2.4GHz/5GHz dan opsi update redaman optik).
     */
    protected function syncLiveGenieAcsTelemetry(bool $updateOptical = false): bool
    {
        $acsDevice = $this->resolveLinkedAcsDevice();
        $targetId = $acsDevice?->uuid ?: trim((string) ($this->onu?->serial_number ?? ''));
        if ($targetId === '') {
            return false;
        }

        try {
            $driver = app(GenieACSDriver::class);
            $params = $driver->getDeviceParameters((string) $targetId);
            if (empty($params) || !is_array($params)) {
                return false;
            }

            if ($acsDevice) {
                app(MonitoringService::class)->syncSingleDeviceStatusFromParams($acsDevice, $params);
            }

            $flat = AcsTelemetryParser::flatten($params);
            $wifiDetails = AcsTelemetryParser::parseWifiDetailed($params, $flat);
            $allSsids = collect($wifiDetails['all_ssids'] ?? []);

            // Prioritaskan SSID live TR-069 / TR-181 di atas VirtualParameters yang dapat stale
            $primary24g = $allSsids->first(fn ($item) => (int) ($item['instance'] ?? 0) === 1 && trim((string) ($item['ssid'] ?? '')) !== '')
                ?? $allSsids->first(fn ($item) => ($item['band'] ?? '') === '2.4GHz' && !empty($item['enabled']) && trim((string) ($item['ssid'] ?? '')) !== '')
                ?? $allSsids->first(fn ($item) => ($item['band'] ?? '') === '2.4GHz' && trim((string) ($item['ssid'] ?? '')) !== '')
                ?? $allSsids->first(fn ($item) => trim((string) ($item['ssid'] ?? '')) !== '');

            $ssid24 = trim((string) ($primary24g['ssid'] ?? ''));
            if ($ssid24 === '') {
                $fallbackSsid = $flat['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID']
                    ?? $flat['Device.WiFi.SSID.1.SSID']
                    ?? $flat['VirtualParameters.WlanSSID']
                    ?? $flat['VirtualParameters.SSID']
                    ?? '';
                $ssid24 = is_scalar($fallbackSsid) ? trim((string) $fallbackSsid) : '';
            }

            $primary5g = $allSsids->first(fn ($item) => ($item['band'] ?? '') === '5GHz' && trim((string) ($item['ssid'] ?? '')) !== '')
                ?? $allSsids->first(fn ($item) => (int) ($item['instance'] ?? 0) === 5 && trim((string) ($item['ssid'] ?? '')) !== '');
            $ssid5g = trim((string) ($primary5g['ssid'] ?? ''));

            if ($ssid24 !== '') {
                $this->liveWifiSsid = $ssid24;
                $this->liveWifiEnabled = (bool) ($primary24g['enabled'] ?? true);
                if ($this->onu->wifi_ssid !== $ssid24) {
                    $this->onu->wifi_ssid = $ssid24;
                    $this->onu->save();
                }
            }

            if ($ssid5g !== '') {
                $this->liveWifiSsid5g = $ssid5g;
            }

            if ($updateOptical) {
                $optical = AcsTelemetryParser::parseOptical($flat, $this->onu, $acsDevice);
                $hw = AcsTelemetryParser::parseHardwareMetrics($flat, $acsDevice);
                $dirty = false;

                if ($optical['rx_power'] !== null && (float) $optical['rx_power'] < 0) {
                    $this->onu->rx_power_dbm = (float) $optical['rx_power'];
                    $dirty = true;
                }
                if ($optical['tx_power'] !== null && (float) $optical['tx_power'] > 0) {
                    $this->onu->tx_power_dbm = (float) $optical['tx_power'];
                    $dirty = true;
                }
                if (!empty($hw['temperature']) && is_numeric($hw['temperature'])) {
                    $this->onu->temperature = (float) $hw['temperature'];
                    $dirty = true;
                }
                if ($dirty) {
                    $this->onu->last_seen_at = now();
                    $this->onu->save();
                }
            }

            return true;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::debug("Isp\Onu\Show GenieACS live sync skipped for ONU {$this->onu->serial_number}: {$e->getMessage()}");
            return false;
        }
    }

    public function openWifiModal()
    {
        if ($this->liveWifiSsid === null) {
            $this->syncLiveGenieAcsTelemetry(updateOptical: false);
        }
        $this->wifiSsid = $this->liveWifiSsid ?: ($this->onu->wifi_ssid ?: '');
        $this->wifiPassword = '';
        $this->wifiEnabled = $this->liveWifiEnabled;
        $this->showWifiModal = true;
    }

    public function closeWifiModal()
    {
        $this->showWifiModal = false;
    }

    public function configureWifi(WifiConfigurationService $wifiService)
    {
        $this->authorize('update', $this->onu);

        $this->validate([
            'wifiSsid' => 'required|string',
            'wifiPassword' => 'nullable|string',
        ]);

        try {
            $wifiService->configureWifi($this->onu, [
                '1' => [
                    'ssid' => $this->wifiSsid,
                    'password' => $this->wifiPassword,
                    'enable' => $this->wifiEnabled
                ]
            ], $this->customerServiceId, auth()->id());

            $this->liveWifiSsid = $this->wifiSsid;
            $this->liveWifiEnabled = (bool) $this->wifiEnabled;
            $this->onu->update(['wifi_ssid' => $this->wifiSsid]);

            session()->flash('success', 'WiFi Configuration Job Dispatched!');
            $this->closeWifiModal();
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function openWanModal()
    {
        $this->showWanModal = true;
    }

    public function closeWanModal()
    {
        $this->showWanModal = false;
    }

    public function configureWan(WanConfigurationService $wanService)
    {
        $this->authorize('update', $this->onu);

        $this->validate([
            'wanMode' => 'required|string',
            'wanVlan' => 'nullable|integer'
        ]);

        try {
            $wanService->configureWan($this->onu, 1, $this->wanMode, [
                'vlan' => $this->wanVlan,
                'username' => $this->wanUsername,
                'password' => $this->wanPassword ?: null
            ], $this->customerServiceId, auth()->id());

            session()->flash('success', 'WAN Configuration Job Dispatched!');
            $this->closeWanModal();
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function rebootOnu(OnuConfigurationJobEngine $jobEngine)
    {
        $this->authorize('update', $this->onu);

        try {
            $jobEngine->dispatchProvisioningJob($this->onu, ['action' => 'reboot'], 'REBOOT', null, auth()->id());
            session()->flash('success', 'Reboot Job Dispatched!');
            $this->showRebootModal = false;
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function verifyConfiguration(OnuConfigurationJobEngine $jobEngine)
    {
        $this->authorize('update', $this->onu);

        try {
            $jobEngine->dispatchProvisioningJob($this->onu, $this->onu->onuState?->desired_state ?? [], 'VERIFY', null, auth()->id());
            session()->flash('success', 'Verify Job Dispatched!');
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function reconcileConfiguration(OnuConfigurationJobEngine $jobEngine)
    {
        $this->authorize('update', $this->onu);

        try {
            $desiredState = $this->onu->onuState?->desired_state;
            if (!$desiredState) {
                throw new \Exception("No desired state exists to reconcile.");
            }
            $jobEngine->dispatchProvisioningJob($this->onu, $desiredState, 'RECONCILE', null, auth()->id());
            session()->flash('success', 'Reconcile Job Dispatched!');
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function refreshLiveOpticalPower()
    {
        try {
            $olt = $this->onu->olt;

            // 1. Tarik data live terbaru (optik & Wi-Fi SSID) dari server GenieACS
            $acsSynced = $this->syncLiveGenieAcsTelemetry(updateOptical: true);
            $acsDevice = $this->resolveLinkedAcsDevice();
            if (!$acsSynced && $acsDevice && !empty($acsDevice->signal)) {
                $this->onu->rx_power_dbm = (float) $acsDevice->signal;
                $this->onu->last_seen_at = now();
                $this->onu->save();
            }

            if (!$olt && !$acsSynced && (!$acsDevice || empty($acsDevice->signal))) {
                throw new \Exception("OLT untuk ONU ini tidak terdaftar dan perangkat tidak ditemukan di GenieACS.");
            }

            // 2. Coba jalankan sinkronisasi port dari OLT driver jika OLT terdaftar
            if ($olt) {
                try {
                    $driver = app(\App\Services\Adapters\Provisioning\OltRegistry::class)->forOlt($olt);
                    $ponPortIdx = (int) ($this->onu->pon_port ?: 1);
                    $onusOnPort = $driver->getOnuRxPower($ponPortIdx);
                    foreach ($onusOnPort as $item) {
                        if (strtoupper($item['serial_number'] ?? '') === strtoupper($this->onu->serial_number)) {
                            if (isset($item['rx_power_dbm']) && $item['rx_power_dbm'] !== null) {
                                $this->onu->rx_power_dbm = (float) $item['rx_power_dbm'];
                            }
                            if (isset($item['tx_power_dbm']) && $item['tx_power_dbm'] !== null) {
                                $this->onu->tx_power_dbm = (float) $item['tx_power_dbm'];
                            }
                            if (isset($item['temperature']) && $item['temperature'] !== null) {
                                $this->onu->temperature = (float) $item['temperature'];
                            }
                            $this->onu->status = ($item['status'] ?? 'offline') === 'online' ? 'active' : $this->onu->status;
                            $this->onu->last_seen_at = now();
                            $this->onu->save();
                            break;
                        }
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("Live OLT poll error for ONU {$this->onu->serial_number}: " . $e->getMessage());
                }
            }

            $this->onu->refresh();
            $this->dispatch('toast', type: 'success', message: 'Data redaman, status optik & Wi-Fi SSID berhasil diperbarui!');
        } catch (\Throwable $th) {
            $this->dispatch('toast', type: 'error', message: 'Gagal memperbarui: ' . $th->getMessage());
        }
    }

    public function getRealVendorNameProperty(): string
    {
        $sn = strtoupper(trim((string) $this->onu->serial_number));
        if (str_starts_with($sn, 'ZTEG') || str_starts_with($sn, '5A544547')) return 'ZTE';
        if (str_starts_with($sn, 'HWTC') || str_starts_with($sn, '48575443')) return 'Huawei';
        if (str_starts_with($sn, 'FHTT') || str_starts_with($sn, '46485454')) return 'Fiberhome';
        if (str_starts_with($sn, 'CDTE')) return 'C-Data';
        if (str_starts_with($sn, 'VSOL')) return 'V-SOL';
        return $this->onu->vendor?->name ?? 'ZTE / Universal';
    }

    public function render()
    {
        return view('livewire.isp.onu.show');
    }
}
