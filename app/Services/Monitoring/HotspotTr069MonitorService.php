<?php

namespace App\Services\Monitoring;

use App\Models\ACS\ACSDevice;
use App\Models\Customer\CustomerService;

/**
 * Klasifikasi perangkat ACS milik pelanggan Hotspot.
 *
 * Catatan arsitektur: notifikasi status Hotspot TIDAK lagi bersumber dari jalur
 * TR-069/ACS, melainkan dari SESI aktif MikroTik (/ip/hotspot/active) di
 * RouterCollector. Service ini hanya menyediakan SSOT penentu apakah sebuah
 * ACSDevice termasuk pelanggan Hotspot (bukan PPPoE), dipakai untuk meredam
 * alarm ACS yang dobel pada pelanggan Hotspot tanpa ONU.
 */
class HotspotTr069MonitorService
{
    /**
     * Apakah ACSDevice ini milik pelanggan Hotspot (bukan PPPoE).
     */
    public function isHotspotDevice(ACSDevice $device): bool
    {
        $cs = $this->resolveCustomerService($device);

        return $cs !== null && self::isHotspotCustomerService($cs);
    }

    /**
     * SSOT penentu apakah sebuah CustomerService adalah pelanggan Hotspot (bukan PPPoE).
     */
    public static function isHotspotCustomerService(CustomerService $cs): bool
    {
        $cs->loadMissing(['pppoeUser', 'hotspotUser', 'serviceProfile', 'service']);

        $serviceType = strtolower((string) ($cs->serviceProfile?->service_type ?? $cs->service?->type ?? ''));

        // Pelanggan PPPoE dimonitor memakai sesi PPPoE MikroTik, bukan sebagai Hotspot.
        if ($cs->pppoeUser !== null && $cs->hotspotUser === null) {
            return false;
        }
        if ($serviceType === 'pppoe' && $cs->hotspotUser === null) {
            return false;
        }

        return ($cs->hotspotUser !== null) || ($serviceType === 'hotspot');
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
}
