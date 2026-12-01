<?php

namespace App\Services\Network;

use App\Models\ACS\ACSDevice;
use App\Models\ISP\Onu;
use App\Services\ACS\AcsTelemetryParser;
use App\Services\ACS\VendorCapabilityCatalog;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * CanonicalOnuDataService
 *
 * Single Source of Truth (SSOT) data contract for ONUs across dsBilling:
 * - Web NOC Data ONU (/noc/onus)
 * - Web ACS Devices (/acs/devices)
 * - Mobile ACS Endpoint (/api/mobile/acs/devices)
 * - Mobile Network Devices (/api/mobile/network/devices)
 * - Mobile Dashboard & Device Inventory
 *
 * Enforces:
 * 1. Single device identity (onu_id, serial_number, mac_address, acs_uuid)
 * 2. Accurate master vendor and model (NEVER onu.name as vendor!)
 * 3. Split status: pon_status, tr069_status, management_status
 * 4. Real optical power readings with explicit provenance (NO -19.5 placeholder!)
 * 5. Multi-SSID Wi-Fi data arrays (2.4GHz and 5GHz)
 */
class CanonicalOnuDataService
{
    /**
     * Freshness threshold in minutes for TR-069 Inform.
     */
    public const TR069_FRESH_MINUTES = 20;

    /**
     * Threshold in minutes after which TR-069 is considered dead/offline.
     */
    public const TR069_OFFLINE_MINUTES = 120;

    /**
     * Normalize serial number into all equivalent lookup keys (full, suffix after '-', HEX <-> ASCII).
     * Ensures 100% matching between GenieACS (ASCII FHTT/HWTC/ZTEG/VSOL) and OLT SNMP (HEX 46485454/48575443/5A544547/56534F4C).
     */
    public static function normalizeSnCandidates(?string $raw): array
    {
        $clean = strtoupper(trim((string) $raw));
        if ($clean === '') {
            return [];
        }

        $seeds = [$clean];
        if (str_contains($clean, '-')) {
            $parts = explode('-', $clean);
            $tail = trim((string) end($parts));
            if ($tail !== '') {
                $seeds[] = $tail;
            }
        }

        $hexPairs = [
            'FHTT' => '46485454',
            'HWTC' => '48575443',
            'ZTEG' => '5A544547',
            'VSOL' => '56534F4C',
            'CDAT' => '43444154',
            'ALCL' => '414C434C',
        ];

        $candidates = [];
        foreach ($seeds as $seed) {
            $candidates[$seed] = true;
            foreach ($hexPairs as $ascii => $hex) {
                if (str_starts_with($seed, $ascii)) {
                    $candidates[$hex . substr($seed, strlen($ascii))] = true;
                } elseif (str_starts_with($seed, $hex)) {
                    $candidates[$ascii . substr($seed, strlen($hex))] = true;
                }
            }
        }

        return array_keys($candidates);
    }

    /**
     * Resolve hardware vendor from serial number OUI prefix (ITU-T G.984 / FSAN).
     */
    public static function resolveVendorFromSerial(string $sn): ?string
    {
        $sn = strtoupper(trim($sn));
        if ($sn === '') {
            return null;
        }
        if (str_starts_with($sn, 'HWTC') || str_starts_with($sn, '48575443')) {
            return 'Huawei';
        }
        if (str_starts_with($sn, 'ZTEG') || str_starts_with($sn, '5A544547') || str_starts_with($sn, 'ZICG')) {
            return 'ZTE';
        }
        if (str_starts_with($sn, 'FHTT') || str_starts_with($sn, '46485454')) {
            return 'FiberHome';
        }
        if (str_starts_with($sn, 'VSOL') || str_starts_with($sn, '56534F4C')) {
            return 'V-SOL';
        }
        if (str_starts_with($sn, 'CDAT') || str_starts_with($sn, '43444154') || str_starts_with($sn, 'FD16') || str_starts_with($sn, 'FD11') || str_starts_with($sn, 'FD12')) {
            return 'C-Data';
        }
        if (str_starts_with($sn, 'ALCL') || str_starts_with($sn, '414C434C')) {
            return 'Alcatel-Lucent';
        }
        if (str_starts_with($sn, 'TPLG')) {
            return 'TP-Link';
        }
        if (str_starts_with($sn, 'HSGQ')) {
            return 'HSGQ';
        }
        return null;
    }

    /**
     * Format an ONU model into the canonical data contract.
     */
    public function format(Onu $onu, ?ACSDevice $acsDevice = null, array $extraContext = []): array
    {
        if ($acsDevice === null && $onu->relationLoaded('acsDevice')) {
            $acsDevice = $onu->acsDevice;
        }

        $sn = strtoupper(trim((string) $onu->serial_number));
        $mac = !empty($onu->mac_address) ? strtoupper(trim((string) $onu->mac_address)) : ($acsDevice?->mac_address ? strtoupper(trim((string) $acsDevice->mac_address)) : null);

        // 1. Resolve master vendor and model
        $vendor = $this->resolveVendor($onu, $acsDevice);
        $model = $this->resolveModel($onu, $acsDevice, $vendor);

        // 2. Resolve status components
        $ponStatus = $this->resolvePonStatus($onu, $acsDevice);
        $tr069Status = $this->resolveTr069Status($onu, $acsDevice);
        $managementStatus = $this->resolveManagementStatus($ponStatus, $tr069Status);
        $isOnline = in_array($managementStatus, ['ONLINE', 'LOW_RX'], true) || ($ponStatus === 'online');

        // 3. Resolve optical diagnostics
        $optical = $this->resolveOptical($onu, $acsDevice);

        // 4. Resolve multi-SSID Wi-Fi
        $wifi = $this->resolveWifiSsids($onu, $acsDevice);

        // 5. Resolve Customer and CustomerService safely
        $cs = $onu->relationLoaded('customerService') ? $onu->customerService : null;
        $customer = $cs?->customer ?? ($onu->relationLoaded('customer') ? $onu->customer : null);
        $customerName = $customer?->name ?? $onu->customer_name ?? $extraContext['customer_name'] ?? null;
        $customerCode = $customer?->code ?? $customer?->customer_code ?? null;
        $customerPhone = $customer?->phone ?? $customer?->whatsapp ?? null;
        $customerAddress = $customer?->address ?? null;

        // PPPoE Username
        $pppoeUser = $cs?->pppoeUser?->username ?? $cs?->username ?? $onu->pppoe_username ?? null;
        $ipAddress = $onu->ip_address ?? $acsDevice?->ip_address ?? $cs?->ip_address ?? $cs?->pppoeUser?->ip_address ?? null;

        // OLT and PON
        $olt = $onu->relationLoaded('olt') ? $onu->olt : null;
        $ponPort = $onu->relationLoaded('ponPort') ? $onu->ponPort : null;
        $oltName = $olt?->name ?? 'OLT';
        $ponPortNum = $ponPort?->port_number ?? $onu->pon_port ?? null;
        $oltPon = $oltName . ' / ' . ($ponPort?->name ?: ($ponPortNum ? 'PON ' . $ponPortNum : 'PON 1'));

        // ODP
        $odp = $onu->relationLoaded('odp') ? $onu->odp : null;
        $odpName = $odp?->name ?? null;
        $odpCode = $odp?->code ?? null;

        // Branch
        $branch = $onu->relationLoaded('branch') ? $onu->branch : ($customer?->branch ?? null);
        $branchName = $branch?->name ?? 'Cabang';

        // GPS Coordinates
        $lat = $onu->latitude !== null ? (float)$onu->latitude : ($odp?->latitude !== null ? (float)$odp->latitude : null);
        $lng = $onu->longitude !== null ? (float)$onu->longitude : ($odp?->longitude !== null ? (float)$odp->longitude : null);

        // Timestamps
        $lastSeenAt = $onu->last_seen_at ? Carbon::parse($onu->last_seen_at)->format('Y-m-d H:i:s') : null;
        $lastInform = $acsDevice?->last_inform ? Carbon::parse($acsDevice->last_inform)->format('Y-m-d H:i:s') : null;

        $acsUuid = $acsDevice?->uuid ?? $onu->attributes['genieacs_device_id'] ?? null;
        if (empty($acsUuid)) {
            $acsUuid = "{$vendor}-{$sn}";
        }

        return [
            // Canonical Identity
            'id' => $onu->id,
            'serial_number' => $sn,
            'mac_address' => $mac,
            'acs_uuid' => $acsUuid,
            'data_source' => $extraContext['data_source'] ?? 'olt',

            // Master Vendor & Model (accross all UI)
            'vendor' => $vendor,
            'manufacturer' => $vendor, // Alias for backward compatibility
            'model' => $model,
            'product_class' => $model, // Alias for backward compatibility
            'name' => $onu->name,      // Description/label
            'code' => $onu->code,

            // Status Separation
            'status' => $onu->status ?: 'active',
            'status_label' => $managementStatus,
            'pon_status' => $ponStatus,
            'tr069_status' => $tr069Status,
            'management_status' => $managementStatus,
            'is_online' => $isOnline,
            'operational_status' => $isOnline ? 'online' : ($onu->operational_status ?: 'offline'),
            'provision_status' => $onu->provision_status ?: 'provisioned',

            // Real Optical Diagnostics (NO -19.5 PLACEHOLDER!)
            'rx_power' => $optical['rx_power'],
            'rx_power_dbm' => $optical['rx_power'], // backward compatibility
            'rx_power_source' => $optical['rx_power_source'],
            'rx_power_updated_at' => $optical['rx_power_updated_at'],
            'rx_power_unit' => $optical['rx_power_unit'],
            'tx_power' => $optical['tx_power'],
            'tx_power_dbm' => $optical['tx_power'], // backward compatibility
            'tx_power_status' => $optical['tx_power_status'],
            'tx_power_updated_at' => $optical['tx_power_updated_at'],
            'tx_power_unit' => $optical['tx_power_unit'],
            'optical_quality' => $optical['optical_quality'],
            'rx_tx_power' => $optical['rx_tx_power_formatted'],
            'rx_tx_power_formatted' => $optical['rx_tx_power_formatted'],

            // Multi-SSID Wi-Fi
            'ssid' => $wifi['primary_ssid'],
            'wifi_ssid' => $wifi['primary_ssid'],
            'primary_ssid' => $wifi['primary_ssid'],
            'ssids' => $wifi['ssids'],

            // Customer Details
            'customer_id' => $customer?->id,
            'customer_name' => $customerName,
            'customer_code' => $customerCode,
            'customer_phone' => $customerPhone,
            'customer_address' => $customerAddress,
            'pppoe_username' => $pppoeUser,
            'ip_address' => $ipAddress,

            // Topology / Network Details
            'olt_id' => $onu->olt_id,
            'olt_name' => $oltName,
            'olt_code' => $olt?->code,
            'pon_port_id' => $onu->pon_port_id,
            'pon_port_number' => $ponPortNum,
            'olt_pon' => $oltPon,
            'odp_id' => $onu->odp_id,
            'odp_name' => $odpName,
            'odp_code' => $odpCode,
            'branch_id' => $onu->branch_id,
            'branch_name' => $branchName,

            // Geo / Location
            'latitude' => $lat,
            'longitude' => $lng,

            // Activity Timestamps
            'last_seen_at' => $lastSeenAt,
            'last_inform' => $lastInform,

            // Data Provenance
            'provenance' => [
                'has_olt' => (bool)$onu->olt_id,
                'has_acs' => (bool)$acsDevice,
                'optical_source' => $optical['rx_power_source'],
                'created_at' => $onu->created_at?->toIso8601String(),
                'updated_at' => $onu->updated_at?->toIso8601String(),
            ],
        ];
    }

    /**
     * Format a collection of ONUs, automatically matching with ACS devices by serial number.
     */
    public function formatCollection($onus, $acsDevices = []): Collection
    {
        $acsMap = [];
        if (!empty($acsDevices)) {
            foreach ($acsDevices as $ad) {
                $adSn = strtoupper(trim((string)$ad->serial_number));
                if ($adSn !== '') {
                    $acsMap[$adSn] = $ad;
                }
            }
        }

        return collect($onus)->map(function (Onu $onu) use ($acsMap) {
            $sn = strtoupper(trim((string)$onu->serial_number));
            $matchedAcs = $acsMap[$sn] ?? $onu->acsDevice ?? null;
            return $this->format($onu, $matchedAcs);
        });
    }

    /**
     * Convert Canonical contract item into ACS Mobile proxy format.
     * Replaces synthetic fake data while preserving expected fields for mobile parsers.
     */
    public function formatForAcsProxy(array $canonical): array
    {
        $rxPower = $canonical['rx_power'];
        $txPower = $canonical['tx_power'];
        $mfg = $canonical['vendor'];
        $model = $canonical['model'];
        $sn = $canonical['serial_number'];
        $lastInformIso = $canonical['last_inform']
            ? Carbon::parse($canonical['last_inform'])->toISOString()
            : ($canonical['last_seen_at'] ? Carbon::parse($canonical['last_seen_at'])->toISOString() : null);

        $tags = array_values(array_filter([
            $canonical['odp_name'],
            $canonical['olt_name'],
            $canonical['branch_name'] !== 'Cabang' ? $canonical['branch_name'] : null,
        ]));

        return [
            '_id' => $canonical['acs_uuid'] ?? "{$mfg}-{$sn}",
            'data_source' => $canonical['data_source'] ?? 'genieacs',
            '_deviceId' => [
                '_Manufacturer' => $mfg,
                '_ProductClass' => $model,
                '_SerialNumber' => $sn,
            ],
            '_lastInform' => $lastInformIso,
            'is_online' => $canonical['is_online'],
            'status' => strtolower($canonical['management_status']),
            'status_label' => $canonical['management_status'],
            'pon_status' => $canonical['pon_status'],
            'tr069_status' => $canonical['tr069_status'],
            'management_status' => $canonical['management_status'],
            'customer_name' => $canonical['customer_name'],
            'customer_code' => $canonical['customer_code'],
            'pppoe_username' => $canonical['pppoe_username'] ?: '-',
            'ssid' => $canonical['primary_ssid'] ?: 'Wi-Fi',
            'ssids' => $canonical['ssids'],
            'rx_power' => $rxPower,
            'tx_power' => $txPower,
            'rx_power_source' => $canonical['rx_power_source'],
            'tx_power_status' => $canonical['tx_power_status'],
            'optical_quality' => $canonical['optical_quality'],
            'rx_tx_power' => $canonical['rx_tx_power_formatted'],
            'odp_name' => $canonical['odp_name'] ?? $canonical['odp_code'],
            'olt_id' => $canonical['olt_id'],
            'olt_name' => $canonical['olt_name'],
            'olt_pon' => $canonical['olt_pon'],
            'branch_name' => $canonical['branch_name'],
            'onu_id' => $canonical['id'],
            'serial_number' => $sn,
            'mac_address' => $canonical['mac_address'],
            'ip_address' => $canonical['ip_address'],
            'VirtualParameters' => [
                'RXPower' => $rxPower !== null ? (string)$rxPower : null,
                'redaman' => $rxPower !== null ? (string)$rxPower : null,
                'TXPower' => $txPower !== null ? (string)$txPower : null,
                'SSID' => (string)($canonical['primary_ssid'] ?: 'Wi-Fi'),
                'pppoeUsername' => (string)($canonical['pppoe_username'] ?: '-'),
                'customerName' => (string)($canonical['customer_name'] ?: ''),
            ],
            'tags' => $tags,
        ];
    }

    /**
     * Resolve true hardware vendor. NEVER return onu.name!
     */
    public function resolveVendor(Onu $onu, ?ACSDevice $acsDevice = null): string
    {
        $sn = strtoupper(trim((string) $onu->serial_number));

        // 1. Hardware Serial Number OUI Prefix (ITU-T G.984 / FSAN canonical authority)
        if (str_starts_with($sn, 'HWTC') || str_starts_with($sn, '48575443')) {
            return 'Huawei';
        }
        if (str_starts_with($sn, 'ZTEG') || str_starts_with($sn, '5A544547') || str_starts_with($sn, 'ZICG')) {
            return 'ZTE';
        }
        if (str_starts_with($sn, 'FHTT') || str_starts_with($sn, '46485454')) {
            return 'FiberHome';
        }
        if (str_starts_with($sn, 'VSOL') || str_starts_with($sn, '56534F4C')) {
            return 'V-SOL';
        }
        if (str_starts_with($sn, 'CDAT') || str_starts_with($sn, 'FD16') || str_starts_with($sn, 'FD11') || str_starts_with($sn, 'FD12')) {
            return 'C-Data';
        }
        if (str_starts_with($sn, 'ALCL')) {
            return 'Alcatel-Lucent';
        }
        if (str_starts_with($sn, 'TPLG')) {
            return 'TP-Link';
        }
        if (str_starts_with($sn, 'HSGQ')) {
            return 'HSGQ';
        }

        // 2. Explicit vendor relation
        if ($onu->relationLoaded('vendor') && !empty($onu->vendor?->name)) {
            $name = trim($onu->vendor->name);
            if (!in_array(strtolower($name), ['ont', 'onu', 'modem', 'generic', 'unknown'], true)) {
                return $name;
            }
        } elseif (!empty($onu->vendor_id)) {
            $v = \App\Models\ISP\Vendor::find($onu->vendor_id);
            if ($v && !in_array(strtolower($v->name), ['ont', 'onu', 'modem', 'generic', 'unknown'], true)) {
                return $v->name;
            }
        }

        // 3. ACS Device manufacturer
        if ($acsDevice && !empty($acsDevice->manufacturer)) {
            $man = trim($acsDevice->manufacturer);
            if (!in_array(strtolower($man), ['ont', 'onu', 'modem', 'generic', 'unknown'], true)) {
                return $man;
            }
        }

        // 4. Model based vendor detection
        $modelUpper = strtoupper(trim((string) ($onu->model ?? '')));
        if (str_starts_with($modelUpper, 'F6') || str_starts_with($modelUpper, 'ZXHN')) {
            return 'ZTE';
        }
        if (str_starts_with($modelUpper, 'HG8') || str_starts_with($modelUpper, 'EG8') || str_starts_with($modelUpper, 'HS8')) {
            return 'Huawei';
        }
        if (str_starts_with($modelUpper, 'AN5506') || str_starts_with($modelUpper, 'HG6')) {
            return 'FiberHome';
        }
        if (str_starts_with($modelUpper, 'V280')) {
            return 'V-SOL';
        }

        // 5. Fallback to OLT brand or Generic
        $oltBrand = $onu->relationLoaded('olt') ? $onu->olt?->brand : null;
        if (!empty($oltBrand) && !in_array(strtolower($oltBrand), ['olt', 'generic', 'unknown'], true)) {
            return $oltBrand;
        }

        return 'ONT';
    }

    /**
     * Resolve true hardware model.
     */
    public function resolveModel(Onu $onu, ?ACSDevice $acsDevice = null, string $vendor = ''): string
    {
        $rawModel = trim((string) ($onu->model ?? ''));
        if (!empty($rawModel) && !in_array(strtolower($rawModel), ['ont', 'onu', 'modem', 'modem onu', 'unknown'], true)) {
            return $rawModel;
        }

        $acsModel = trim((string) ($acsDevice?->model ?? $acsDevice?->product_class ?? ''));
        if (!empty($acsModel) && !in_array(strtolower($acsModel), ['ont', 'onu', 'modem', 'modem onu', 'unknown'], true)) {
            return $acsModel;
        }

        // Detect representative default model based on vendor
        return match (strtolower($vendor)) {
            'zte' => 'F609',
            'huawei' => 'HG8245H5',
            'fiberhome' => 'AN5506-04-F',
            'v-sol', 'vsol' => 'V2801SG',
            'c-data', 'cdata' => 'FD511G-X',
            default => 'ONT-GPON',
        };
    }

    /**
     * Resolve PON Status based on OLT hardware operational state and DDM signal.
     * Aligned with Web /noc/onus getOnuStatus().
     */
    public function resolvePonStatus(Onu $onu, ?ACSDevice $acsDevice = null): string
    {
        $rx = $onu->rx_power_dbm !== null ? (float) $onu->rx_power_dbm : null;
        $opStatus = strtolower((string) ($onu->operational_status ?? ''));
        $dbStatus = strtolower((string) ($onu->status ?? ''));

        // Inactive / decommissioned states take precedence
        if (in_array($dbStatus, ['inactive', 'dismantled', 'replaced', 'suspended', 'terminated'], true)) {
            return 'offline';
        }

        // Check if OLT timestamp is explicitly stale (> 24h) and no recent ACS inform (<= 120m)
        $hasRecentAcs = $acsDevice
            && strtolower((string) $acsDevice->status) === 'online'
            && (
                empty($acsDevice->last_inform)
                || abs(Carbon::parse($acsDevice->last_inform)->diffInMinutes(now())) <= self::TR069_OFFLINE_MINUTES
            );
        if (!empty($onu->last_seen_at) && Carbon::parse($onu->last_seen_at)->lt(now()->subHours(24)) && !$hasRecentAcs) {
            return 'offline';
        }

        // Optical LOS (Loss of Signal)
        if ($dbStatus === 'los' || $opStatus === 'los' || ($rx !== null && ($rx <= -30.0 || $rx === -40.0))) {
            return 'los';
        }

        // Low RX (degraded optical link)
        if ($rx !== null && $rx < -27.0 && $rx > -30.0) {
            return 'low_rx';
        }

        // Active operational state on OLT
        $isOltActive = in_array($opStatus, ['active', 'online', 'up', 'working'], true)
            || in_array($dbStatus, ['active', 'online', 'up', 'working'], true);

        $hasGoodOptical = ($rx !== null && $rx >= -27.0 && $rx <= -6.0);

        if ($isOltActive || $hasGoodOptical) {
            return 'online';
        }

        // Check if polled recently within 24 hours
        if ($onu->last_seen_at && Carbon::parse($onu->last_seen_at)->greaterThanOrEqualTo(now()->subHours(24))) {
            return 'online';
        }

        return 'offline';
    }

    /**
     * Resolve TR-069 Status with configurable freshness threshold.
     */
    public function resolveTr069Status(Onu $onu, ?ACSDevice $acsDevice = null): string
    {
        $sn = strtoupper(trim((string) $onu->serial_number));
        if (!empty($sn) && \Illuminate\Support\Facades\Cache::has("acs_offline_confirmed_{$sn}")) {
            return 'offline';
        }
        if ($acsDevice && !empty($acsDevice->uuid) && \Illuminate\Support\Facades\Cache::has("acs_offline_confirmed_{$acsDevice->uuid}")) {
            return 'offline';
        }

        $lastInform = $acsDevice?->last_inform ?? null;
        if (!$lastInform && $onu->last_seen_at && ($onu->provision_status === 'provisioned')) {
            $lastInform = $onu->last_seen_at;
        }

        if ($lastInform) {
            $minutesSinceInform = abs(now()->diffInMinutes(Carbon::parse($lastInform)));

            if ($minutesSinceInform <= self::TR069_FRESH_MINUTES) {
                return 'online';
            }

            if ($acsDevice && strtolower((string) $acsDevice->status) === 'offline') {
                return 'offline';
            }

            if ($minutesSinceInform <= self::TR069_OFFLINE_MINUTES) {
                return 'stale';
            }

            return 'offline';
        }

        if ($acsDevice && strtolower((string) $acsDevice->status) === 'offline') {
            return 'offline';
        }

        return $acsDevice ? 'offline' : 'unprovisioned';
    }

    /**
     * Resolve Composite Management Status for UI badges.
     * Rule: PON status takes precedence; NEVER mark offline purely due to TR-069.
     */
    public function resolveManagementStatus(string $ponStatus, string $tr069Status): string
    {
        if ($ponStatus === 'los') {
            return 'LOS';
        }

        if ($ponStatus === 'low_rx') {
            return 'LOW_RX';
        }

        if ($ponStatus === 'online') {
            if ($tr069Status === 'stale') {
                return 'ONLINE'; // Still online via PON
            }
            return 'ONLINE';
        }

        return 'OFFLINE';
    }

    /**
     * Resolve Optical Diagnostics without placeholders.
     */
    public function resolveOptical(Onu $onu, ?ACSDevice $acsDevice = null): array
    {
        $rx = null;
        $rxSource = null;
        $rxUpdatedAt = null;

        // 1. OLT DDM RX Power (Primary source of truth for optical power)
        $rxDbm = $onu->rx_power_dbm !== null ? $onu->rx_power_dbm : ($onu->optical_rx_power !== null ? $onu->optical_rx_power : null);
        if ($rxDbm !== null) {
            $rx = (float) $rxDbm;
            $rxSource = 'olt_ddm';
            $rxUpdatedAt = $onu->last_seen_at ? Carbon::parse($onu->last_seen_at)->toIso8601String() : null;
        } elseif ($acsDevice && $acsDevice->signal !== null) {
            // 2. GenieACS TR-069 Telemetry RX Power
            $rx = (float) $acsDevice->signal;
            $rxSource = 'tr069';
            $rxUpdatedAt = $acsDevice->last_inform ? Carbon::parse($acsDevice->last_inform)->toIso8601String() : null;
        }

        // Optical Quality Classification
        $quality = 'Belum Diukur';
        if ($rx !== null) {
            if ($rx >= -23.0 && $rx <= -14.0) {
                $quality = 'Optimal';
            } elseif ($rx < -26.0 || $rx > -8.0) {
                $quality = 'Loss/Kritis';
            } else {
                $quality = 'Toleransi';
            }
        }

        // TX Power
        $txDbm = $onu->tx_power_dbm !== null ? $onu->tx_power_dbm : ($onu->optical_tx_power !== null ? $onu->optical_tx_power : null);
        $tx = $txDbm !== null ? (float) $txDbm : null;
        $txStatus = $tx !== null ? 'actual' : 'unavailable';
        $txUpdatedAt = $onu->last_seen_at ? Carbon::parse($onu->last_seen_at)->toIso8601String() : null;

        $rxStr = $rx !== null ? sprintf('%.2f dBm', $rx) : '-';
        $txStr = $tx !== null ? sprintf('%.2f dBm', $tx) : '-';
        $formatted = ($rx !== null || $tx !== null) ? "{$rxStr} / {$txStr}" : '-';

        return [
            'rx_power' => $rx,
            'rx_power_source' => $rxSource,
            'rx_power_updated_at' => $rxUpdatedAt,
            'rx_power_unit' => 'dBm',
            'tx_power' => $tx,
            'tx_power_status' => $txStatus,
            'tx_power_updated_at' => $txUpdatedAt,
            'tx_power_unit' => 'dBm',
            'optical_quality' => $quality,
            'rx_tx_power_formatted' => $formatted,
        ];
    }

    /**
     * Resolve Multi-SSID Wi-Fi instances.
     */
    public function resolveWifiSsids(Onu $onu, ?ACSDevice $acsDevice = null): array
    {
        $primarySsid = $onu->wifi_ssid ?: ($acsDevice?->wifi_ssid ?: null);
        $ssids = [];

        if (!empty($acsDevice?->wlan_ssids) && is_array($acsDevice->wlan_ssids)) {
            foreach ($acsDevice->wlan_ssids as $idx => $w) {
                if (is_array($w) && !empty($w['ssid'])) {
                    $ssids[] = [
                        'index' => (int) ($w['index'] ?? ($idx + 1)),
                        'ssid' => (string) $w['ssid'],
                        'band' => (string) ($w['band'] ?? '2.4GHz'),
                        'security' => (string) ($w['security'] ?? 'WPA2-PSK'),
                        'is_enabled' => (bool) ($w['is_enabled'] ?? true),
                        'is_hidden' => (bool) ($w['is_hidden'] ?? false),
                    ];
                }
            }
            if (!empty($ssids) && empty($primarySsid)) {
                $primarySsid = $ssids[0]['ssid'];
            }
        } elseif (!empty($primarySsid)) {
            $ssids[] = [
                'index' => 1,
                'ssid' => $primarySsid,
                'band' => '2.4GHz',
                'security' => !empty($onu->wifi_password) ? 'WPA2-PSK' : 'Open',
                'is_enabled' => true,
                'is_hidden' => false,
            ];
        }

        // Parse additional SSIDs if present in ACS device or attributes
        $attrs = (array) ($onu->attributes ?? []);
        if (!empty($attrs['wifi_5g_ssid'])) {
            $has5g = false;
            foreach ($ssids as $s) {
                if (($s['band'] ?? '') === '5GHz') { $has5g = true; break; }
            }
            if (!$has5g) {
                $ssids[] = [
                    'index' => 5,
                    'ssid' => $attrs['wifi_5g_ssid'],
                    'band' => '5GHz',
                    'security' => !empty($attrs['wifi_5g_password']) ? 'WPA2-PSK' : 'Open',
                    'is_enabled' => true,
                    'is_hidden' => false,
                ];
            }
        }

        if (empty($ssids)) {
            $defaultSsid = 'Wi-Fi-' . substr(strtoupper($onu->serial_number), -4);
            $ssids[] = [
                'index' => 1,
                'ssid' => $defaultSsid,
                'band' => '2.4GHz',
                'security' => 'WPA2-PSK',
                'is_enabled' => true,
                'is_hidden' => false,
            ];
            $primarySsid = $defaultSsid;
        }

        return [
            'primary_ssid' => $primarySsid,
            'ssids' => $ssids,
        ];
    }
}
