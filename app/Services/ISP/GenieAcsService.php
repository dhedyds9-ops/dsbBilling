<?php

namespace App\Services\ISP;

use App\Models\Customer\CustomerService;
use App\Models\ISP\Onu;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use App\Services\Adapters\Provisioning\OltRegistry;
use Exception;
use Illuminate\Support\Facades\Log;

class GenieAcsService
{
    public function __construct(
        protected GenieACSDriver $genieACSDriver,
        protected GenieAcsProvisioningService $provisioningService,
        protected OltRegistry $oltRegistry,
    ) {
    }

    public function getDeviceParameters(int $customerId, int $onuId): array
    {
        $onu = $this->resolveCustomerOnu($customerId, $onuId);
        return $this->genieACSDriver->getDeviceParameters($onu->genieacs_device_id);
    }

    public function getDeviceStatus(int $customerId, int $onuId): array
    {
        $onu = $this->resolveCustomerOnu($customerId, $onuId);
        $isOnline = $this->genieACSDriver->isDeviceOnline($onu->genieacs_device_id);
        return ['online' => $isOnline];
    }

    public function getDeviceSignal(int $customerId, int $onuId): array
    {
        $onu = $this->resolveCustomerOnu($customerId, $onuId);
        return $this->genieACSDriver->getDeviceSignal($onu->genieacs_device_id);
    }

    public function resolveGenieAcsDeviceId(Onu $onu, ?int $customerId = null): ?string
    {
        // 1. Direct device correlation
        try {
            $deviceId = \App\Models\ISP\DeviceCorrelation::where('onu_id', $onu->id)->value('genieacs_device_id');
            if (!empty($deviceId)) {
                return $deviceId;
            }
        } catch (\Throwable) {}

        // 2. Direct genieacs_device_id on ONU or CustomerService
        if (!empty($onu->genieacs_device_id)) {
            return $onu->genieacs_device_id;
        }
        $csDeviceId = $onu->customerService?->attributes['genieacs_device_id'] ?? null;
        if (!empty($csDeviceId)) {
            return $csDeviceId;
        }

        // 3. Search ACSDevice model
        try {
            // A. Direct link via onu_id
            $acsDevice = \App\Models\ACS\ACSDevice::withoutGlobalScopes()->where('onu_id', $onu->id)->first();

            // B. Direct link via exact serial number
            if (!$acsDevice && !empty($onu->serial_number)) {
                $acsDevice = \App\Models\ACS\ACSDevice::withoutGlobalScopes()->where('serial_number', $onu->serial_number)->first();
            }

            // C. Direct link via customer_services
            $cs = null;
            if ($customerId) {
                $cs = CustomerService::withoutGlobalScopes()
                    ->where('customer_id', $customerId)
                    ->where('onu_id', $onu->id)
                    ->first();
            }
            if (!$cs) {
                $cs = CustomerService::withoutGlobalScopes()->where('onu_id', $onu->id)->first();
            }

            if (!$acsDevice && $cs) {
                $acsDevice = \App\Models\ACS\ACSDevice::withoutGlobalScopes()->where('customer_service_id', $cs->id)->first();
            }

            // D. Search by MAC address
            if (!$acsDevice && !empty($onu->mac_address)) {
                $cleanMac = strtoupper(str_replace([':', '-', '.'], '', $onu->mac_address));
                $acsDevice = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                    ->where(function ($q) use ($onu, $cleanMac) {
                        $q->where('mac_address', $onu->mac_address)
                          ->orWhere('mac_address', $cleanMac)
                          ->orWhereRaw("REPLACE(REPLACE(REPLACE(mac_address, ':', ''), '-', ''), '.', '') = ?", [$cleanMac]);
                    })->first();
            }

            // E. Suffix matching of serial number (e.g. VSOL0033EDA0 vs 12345B4641533EDA0, both ending with 33EDA0)
            if (!$acsDevice && !empty($onu->serial_number) && strlen($onu->serial_number) >= 4) {
                $suffix = substr($onu->serial_number, -6);
                $acsDevice = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                    ->where('serial_number', 'LIKE', "%{$suffix}%")
                    ->first();
            }

            // F. Hex / clean suffix matching
            if (!$acsDevice && !empty($onu->serial_number)) {
                $cleanHex = preg_replace('/[^0-9A-Fa-f]/', '', $onu->serial_number);
                if (strlen($cleanHex) >= 6) {
                    $hexSuffix = substr($cleanHex, -6);
                    $acsDevice = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                        ->where(function($q) use ($hexSuffix) {
                            $q->where('serial_number', 'LIKE', "%{$hexSuffix}%")
                              ->orWhere('mac_address', 'LIKE', "%{$hexSuffix}%");
                        })->first();
                }
            }

            // G. Search via all customer services belonging to this customer
            if (!$acsDevice && !empty($customerId)) {
                $csIds = CustomerService::withoutGlobalScopes()
                    ->where('customer_id', $customerId)
                    ->pluck('id');
                if ($csIds->isNotEmpty()) {
                    $acsDevice = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                        ->whereIn('customer_service_id', $csIds)
                        ->first();
                }
            }

            if ($acsDevice) {
                // Auto-link to ONU for instant future lookups
                if (!$acsDevice->onu_id) {
                    try {
                        $acsDevice->update(['onu_id' => $onu->id]);
                    } catch (\Throwable) {}
                }
                if (empty($onu->genieacs_device_id)) {
                    try {
                        $onu->update(['genieacs_device_id' => $acsDevice->uuid]);
                    } catch (\Throwable) {}
                }
                // Save correlation
                try {
                    \App\Models\ISP\DeviceCorrelation::updateOrCreate(
                        ['onu_id' => $onu->id],
                        ['genieacs_device_id' => $acsDevice->uuid, 'matched_by' => 'auto', 'status' => 'auto_bind']
                    );
                } catch (\Throwable) {}

                return $acsDevice->uuid;
            }
        } catch (\Throwable $e) {
            Log::warning('resolveGenieAcsDeviceId ACSDevice lookup error: ' . $e->getMessage());
        }

        // 4. Fallback to using ONU serial number
        return $onu->serial_number ?: null;
    }

    public function getWifiCredentials(int $customerId, int $onuId, int $wlanIndex = 1, ?string $pppoeUsername = null): array
    {
        $onu = $this->resolveCustomerOnu($customerId, $onuId);
        $deviceId = $this->resolveGenieAcsDeviceId($onu, $customerId);

        if (empty($pppoeUsername)) {
            $pppoeUsername = $onu->customerService?->username
                ?? $onu->customerService?->pppoeUser?->username
                ?? null;
        }

        $vendor = $onu->vendor?->name ?? 'default';

        $ssid = null;
        $password = null;
        $securityMode = 'WPA_WPA2';
        $isEnabled = true;
        $live = [];
        $isOnline = false;

        if (!empty($deviceId)) {
            try {
                $isOnline = $this->genieACSDriver->isDeviceOnline($deviceId);
                $live = $this->genieACSDriver->getWifiCredentials($deviceId, $vendor, $wlanIndex, $pppoeUsername);
                if (isset($live['wlan_index'])) {
                    $wlanIndex = (int)$live['wlan_index'];
                }
                if (!empty($live['ssid'])) {
                    $ssid = $live['ssid'];
                }
                if (!empty($live['password']) && $live['password'] !== '******') {
                    $password = $live['password'];
                }
                if (!empty($live['security_mode'])) {
                    $securityMode = $live['security_mode'];
                }
                if (isset($live['is_enabled'])) {
                    $isEnabled = (bool) $live['is_enabled'];
                }

                if (!empty($live['real_device_id'])) {
                    try {
                        \App\Models\ISP\DeviceCorrelation::updateOrCreate(
                            ['onu_id' => $onu->id],
                            ['genieacs_device_id' => $live['real_device_id'], 'matched_by' => 'auto', 'status' => 'auto_bind']
                        );
                    } catch (\Throwable) {}
                }
            } catch (\Throwable $e) {
                Log::warning("GenieACS getWifiCredentials fallback to DB for ONU {$onuId}: " . $e->getMessage());
            }
        }

        // Secondary check for online status if GenieACS reported false or didn't respond
        if (!$isOnline && $onu) {
            if ($onu->operational_status === 'online') {
                $isOnline = true;
            } elseif ($onu->last_seen_at && abs(now()->diffInMinutes($onu->last_seen_at)) < 30) {
                $isOnline = true;
            } elseif ($onu->status === 'active') {
                $isOnline = true;
            }
        }

        // Fallback to database values stored in onus or customer_services
        if (empty($ssid)) {
            $ssid = ($wlanIndex === 1 ? $onu->wifi_ssid : null) 
                ?: ($onu->customerService?->attributes["wifi_ssid_{$wlanIndex}"] ?? ($wlanIndex === 1 ? $onu->wifi_ssid : null) ?? null);
        }
        if (empty($password) && $securityMode !== 'OPEN') {
            $password = ($wlanIndex === 1 ? $onu->wifi_password : null) 
                ?: ($onu->customerService?->attributes["wifi_password_{$wlanIndex}"] ?? ($wlanIndex === 1 ? $onu->wifi_password : null) ?? null);
        }

        // If live credentials successfully read from device, update DB to keep fresh
        if ($wlanIndex === 1 && (!empty($live['ssid']) || (!empty($live['password']) && $live['password'] !== '******'))) {
            try {
                $updateData = [];
                if (!empty($live['ssid']) && $live['ssid'] !== $onu->wifi_ssid) {
                    $updateData['wifi_ssid'] = $live['ssid'];
                }
                if (!empty($live['password']) && $live['password'] !== '******' && $live['password'] !== $onu->wifi_password) {
                    $updateData['wifi_password'] = $live['password'];
                }
                if ($isOnline) {
                    $updateData['operational_status'] = 'online';
                    $updateData['last_seen_at'] = now();
                }
                if (!empty($updateData)) {
                    $onu->update($updateData);
                }
            } catch (\Throwable) {}
        }

        return [
            'ssid' => $ssid,
            'password' => $password,
            'security_mode' => $securityMode,
            'is_enabled' => $isEnabled,
            'is_online' => $isOnline,
            'wlan_index' => $wlanIndex,
            'all_ssids' => $live['all_ssids'] ?? null,
            'allowed_wlan_indices' => $live['allowed_wlan_indices'] ?? [],
            'bridge_wlan_indices' => $live['bridge_wlan_indices'] ?? [],
        ];
    }

    public function getConnectedDevices(int $customerId, int $onuId): array
    {
        try {
            $onu = $this->resolveCustomerOnu($customerId, $onuId);
            $deviceId = $this->resolveGenieAcsDeviceId($onu, $customerId);
            if (empty($deviceId)) {
                return [];
            }
            return $this->genieACSDriver->getConnectedDevices($deviceId);
        } catch (\Throwable $e) {
            Log::warning("GenieACS getConnectedDevices failed for ONU {$onuId}: " . $e->getMessage());
            return [];
        }
    }

    public function updateWifiPassword(int $customerId, int $onuId, string $newPassword): array
    {
        $onu = $this->resolveCustomerOnu($customerId, $onuId);
        $deviceId = $this->resolveGenieAcsDeviceId($onu, $customerId);
        if (!empty($deviceId) && empty($onu->genieacs_device_id)) {
            try { $onu->update(['genieacs_device_id' => $deviceId]); } catch (\Throwable) {}
        }
        $ssid = $onu->wifi_ssid ?: ('ISP-' . strtoupper(substr(md5((string)$onu->id), 0, 6)));
        return $this->provisioningService->updateSsidAndPassword($onu, $ssid, $newPassword);
    }

    public function updateWifiSsidAndPassword(
        int $customerId, 
        int $onuId, 
        string $ssid, 
        ?string $password = null,
        int $wlanIndex = 1,
        string $securityMode = 'WPA_WPA2',
        ?bool $isHidden = null,
        ?bool $isEnabled = null,
        ?string $pppoeUsername = null
    ): array {
        $onu = $this->resolveCustomerOnu($customerId, $onuId);
        $deviceId = $this->resolveGenieAcsDeviceId($onu, $customerId);

        if (empty($pppoeUsername)) {
            $pppoeUsername = $onu->customerService?->username
                ?? $onu->customerService?->pppoeUser?->username
                ?? null;
        }

        if (!empty($deviceId)) {
            try {
                if (!$this->genieACSDriver->isWlanAllowedForCustomer($deviceId, $wlanIndex, $pppoeUsername)) {
                    throw new \InvalidArgumentException("Slot Wi-Fi (SSID {$wlanIndex}) dialokasikan untuk jaringan Hotspot / Bridge publik ISP dan tidak dapat diubah oleh pelanggan.");
                }
            } catch (\InvalidArgumentException $e) {
                throw $e;
            } catch (\Throwable $e) {
                Log::warning("GenieACS isWlanAllowedForCustomer check error for ONU {$onuId}: " . $e->getMessage());
            }

            if (empty($onu->genieacs_device_id)) {
                try { $onu->update(['genieacs_device_id' => $deviceId]); } catch (\Throwable) {}
            }
        }
        return $this->provisioningService->updateSsidAndPassword(
            $onu, 
            $ssid, 
            $password, 
            $wlanIndex, 
            $securityMode, 
            $isHidden, 
            $isEnabled
        );
    }

    public function rebootOnu(int $customerId, int $onuId): array
    {
        $onu = $this->resolveCustomerOnu($customerId, $onuId);
        if ($onu->olt) {
            try {
                $drv = $this->oltRegistry->forOlt($onu->olt);
                $drv->rebootOnu($onu);
            } catch (Exception $e) {
                Log::warning('OLT reboot ONU failed (fallback ke GenieACS)', ['msg' => $e->getMessage(), 'onu_id' => $onuId]);
            }
        }
        return $this->provisioningService->rebootOnu($onu);
    }

    public function factoryResetOnu(int $customerId, int $onuId): array
    {
        $onu = $this->resolveCustomerOnu($customerId, $onuId);
        return $this->provisioningService->factoryResetOnu($onu);
    }

    public function getTasks(int $customerId, int $onuId, ?string $status = null): array
    {
        $onu = $this->resolveCustomerOnu($customerId, $onuId);
        return $this->genieACSDriver->getTasks($onu->genieacs_device_id, $status);
    }

    public function getOnuTasks(Onu $onu, ?string $status = null): array
    {
        return $this->genieACSDriver->getTasks($onu->genieacs_device_id, $status);
    }

    public function listDevices(array $query = [], int $limit = 100): array
    {
        return $this->genieACSDriver->listDevices($query, $limit);
    }

    public function publishDefaultProvisions(): array
    {
        return $this->provisioningService->publishDefaultProvisions();
    }

    protected function resolveCustomerOnu(int $customerId, int $onuId): Onu
    {
        $cs = CustomerService::withoutGlobalScopes()
            ->where('customer_id', $customerId)
            ->where('onu_id', $onuId)
            ->first();

        if (!$cs) {
            // Fallback bila perangkat tertaut lewat tabel acs_devices.customer_service_id
            $customerServiceIds = CustomerService::withoutGlobalScopes()
                ->where('customer_id', $customerId)
                ->pluck('id');
            if ($customerServiceIds->isNotEmpty()) {
                $ad = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                    ->whereIn('customer_service_id', $customerServiceIds)
                    ->where('onu_id', $onuId)
                    ->first();
                if ($ad?->customer_service_id) {
                    $cs = CustomerService::withoutGlobalScopes()->find($ad->customer_service_id);
                    if ($cs && empty($cs->onu_id)) {
                        try { $cs->update(['onu_id' => $onuId]); } catch (\Throwable) {}
                    }
                }
            }
        }

        if (!$cs) {
            throw new Exception('Perangkat ONU tidak ditemukan atau bukan milik customer');
        }

        return Onu::withoutGlobalScopes()->with(['olt', 'vendor', 'customerService'])->findOrFail($onuId);
    }
}
