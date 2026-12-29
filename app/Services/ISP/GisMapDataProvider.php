<?php

namespace App\Services\ISP;

use App\Enums\UserRole;
use App\Models\CRM\Customer;
use App\Models\ISP\DistributionBox;
use App\Models\ISP\JointClosure;
use App\Models\ISP\Odc;
use App\Models\ISP\Odp;
use App\Models\ISP\Olt;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * GisMapDataProvider — Single Source of Truth (SSOT) data layer untuk SEMUA peta
 * (NOC/GIS, Portal Reseller, Portal Teknisi).
 *
 * Tujuan: menghilangkan drift antar portal. Semua portal WAJIB mengambil data peta
 * melalui provider ini agar aturan berikut selalu identik:
 *   1. Tenant scoping (global scope `branch_isolation` + territory reseller via `forReseller`).
 *   2. Definisi status ONLINE pelanggan (optik-first, bukan status sesi PPPoE/Hotspot).
 *   3. Normalisasi foto node.
 *
 * Provider ini TIDAK memiliki cache sendiri; cache tetap dimiliki tiap komponen
 * (sesuai pola lama) sehingga invalidasi cache yang sudah ada tetap berlaku.
 */
class GisMapDataProvider
{
    /**
     * Cache key legacy yang harus dibersihkan saat node/jaringan berubah.
     * Dipertahankan agar pemanggil lama (model, controller) tetap sinkron.
     */
    public const LEGACY_CACHE_KEYS = [
        'gis_map_data',
        'gis_map_data_all',
        'gis_map_nodes',
        'gis_nodes_all',
        'gis_regions',
        'gis_coordinators',
    ];

    // =========================================================================
    // CACHE
    // =========================================================================

    public static function flushCache(): void
    {
        foreach (self::LEGACY_CACHE_KEYS as $key) {
            Cache::forget($key);
        }
    }

    // =========================================================================
    // NORMALISASI FOTO (SSOT)
    // =========================================================================

    /**
     * Normalisasi array foto node menjadi URL yang aman untuk peta.
     * Mendukung data-URI (inline) maupun file di /storage.
     *
     * @param  mixed  $photos
     * @return array<int, string>
     */
    public static function formatPhotos($photos): array
    {
        return array_values(array_filter(array_map(function ($p) {
            if (empty($p)) {
                return null;
            }
            if (str_starts_with($p, '/storage/data:image')) {
                return substr($p, 9);
            }
            if (str_starts_with($p, 'storage/data:image')) {
                return substr($p, 8);
            }
            if (str_starts_with($p, 'data:image')) {
                return $p;
            }
            $clean = preg_replace('/^https?:\/\/[^\/]+(\/storage\/.*)$/', '$1', (string) $p);
            if (str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://') || str_starts_with($clean, '/storage/')) {
                return $clean;
            }

            return '/storage/' . ltrim($clean, '/');
        }, (array) ($photos ?? []))));
    }

    // =========================================================================
    // STATUS ONLINE PELANGGAN (SSOT)
    // =========================================================================

    /**
     * Evaluasi status online pelanggan berbasis hardware (OLT + DDM optik + TR-069).
     * SSOT: JANGAN memakai status sesi PPPoE/Hotspot (rawan stale).
     *
     * @param  object|null  $service  CustomerService
     * @param  object|null  $onu
     * @return array{is_online: bool, reason: string}
     */
    public static function evaluateCustomerOnline($service, $onu): array
    {
        $rx = ($onu && $onu->rx_power_dbm !== null && $onu->rx_power_dbm !== '') ? (float) $onu->rx_power_dbm : null;
        $hasOpticalSignal = ($rx !== null && $rx !== 0.0 && $rx > -35.0);
        $onuLastSeen = ($onu && $onu->last_seen_at) ? Carbon::parse($onu->last_seen_at) : null;

        $isOltActive = $onu && (
            in_array(strtolower((string) $onu->operational_status), ['online', 'active', 'up', 'working'], true)
            || in_array(strtolower((string) $onu->status), ['online', 'active', 'up', 'working'], true)
            || ($onuLastSeen && $onuLastSeen->diffInMinutes(now()) <= 15)
        );

        if ($hasOpticalSignal && $isOltActive) {
            return ['is_online' => true, 'reason' => 'Online di OLT & Optik Normal'];
        }
        if ($isOltActive) {
            return ['is_online' => true, 'reason' => 'ONU Terdaftar Aktif di OLT'];
        }
        if ($hasOpticalSignal) {
            return ['is_online' => true, 'reason' => 'Sinyal Optik DDM Terdeteksi'];
        }
        if ($rx !== null && $rx <= -35.0) {
            return ['is_online' => false, 'reason' => 'Kabel Optik Putus (LOS Alarm)'];
        }
        if ($onu && $onu->last_seen_at) {
            return ['is_online' => false, 'reason' => 'Modem Mati / Terputus dari OLT'];
        }

        return ['is_online' => false, 'reason' => 'Perangkat Tidak Terhubung OLT'];
    }

    // =========================================================================
    // TENANT SCOPING (SSOT)
    // =========================================================================

    /**
     * Terapkan aturan visibilitas node secara seragam untuk semua portal.
     *
     * - Reseller  : visibilitas berbasis territory (`forReseller`), menggantikan
     *               global scope `branch_isolation` (rule bisnis reseller).
     * - Selain itu: mengandalkan global scope `branch_isolation` (branch isolation).
     *
     * SoftDeletes TETAP dihormati (hanya `branch_isolation` yang di-bypass).
     */
    public function applyResellerScope(Builder $query, ?User $user = null): Builder
    {
        $user = $user ?? auth()->user();

        if (! $user || ! $user->hasRole(UserRole::Reseller->value)) {
            return $query;
        }

        $query->withoutGlobalScope('branch_isolation');

        if ($query->getModel()->hasNamedScope('forReseller')) {
            $query->forReseller($user);
        }

        return $query;
    }

    // =========================================================================
    // QUERY BUILDER (scoped)
    // =========================================================================

    public function oltsQuery(?User $user = null): Builder
    {
        return $this->applyResellerScope(Olt::query(), $user);
    }

    public function odcsQuery(?User $user = null): Builder
    {
        return $this->applyResellerScope(Odc::query(), $user);
    }

    public function odpsQuery(?User $user = null): Builder
    {
        return $this->applyResellerScope(Odp::query(), $user);
    }

    public function closuresQuery(?User $user = null): Builder
    {
        return $this->applyResellerScope(JointClosure::query(), $user);
    }

    public function htbsQuery(?User $user = null): Builder
    {
        return $this->applyResellerScope(DistributionBox::query(), $user);
    }

    /**
     * Query pelanggan. Reseller isolation ditangani global scope `reseller_isolation`
     * (menggunakan getEffectiveResellerId) pada model Customer — bukan filter manual.
     */
    public function customersQuery(?User $user = null): Builder
    {
        return Customer::query();
    }

    // =========================================================================
    // FORMATTER NODE (SSOT — union key untuk semua portal)
    // =========================================================================

    public function formatOltArray($o): array
    {
        return [
            'id' => $o->id,
            'name' => $o->name,
            'code' => $o->code,
            'ip_address' => $o->ip_address ?: ($o->host ?: '-'),
            'model' => $o->model ?: '-',
            'pon_port_count' => (int) ($o->pon_port_count ?: ($o->port_count ?: 8)),
            'address' => $o->address ?: '-',
            'latitude' => $o->latitude ? (float) $o->latitude : null,
            'longitude' => $o->longitude ? (float) $o->longitude : null,
            'photos' => self::formatPhotos($o->photos),
        ];
    }

    public function formatOdcArray($o): array
    {
        return [
            'id' => $o->id,
            'name' => $o->name,
            'code' => $o->code,
            'capacity' => (int) ($o->port_count ?: ($o->capacity ?: 48)),
            'olt_id' => $o->olt_id,
            'olt_name' => $o->olt?->name ?? 'OLT Default',
            'pon_port' => $o->pon_port ?? '-',
            'address' => $o->address ?: ($o->description ?: '-'),
            'latitude' => $o->latitude ? (float) $o->latitude : null,
            'longitude' => $o->longitude ? (float) $o->longitude : null,
            'photos' => self::formatPhotos($o->photos),
        ];
    }

    public function formatClosureArray($c): array
    {
        return [
            'id' => $c->id,
            'name' => $c->name,
            'code' => $c->code,
            'type' => $c->type ?? 'Dome',
            'port_count' => (int) ($c->port_count ?: 24),
            'odc_id' => $c->odc_id,
            'odc_name' => $c->odc?->name ?? 'N/A',
            'address' => $c->address ?: ($c->description ?: '-'),
            'latitude' => $c->latitude ? (float) $c->latitude : null,
            'longitude' => $c->longitude ? (float) $c->longitude : null,
            'photos' => self::formatPhotos($c->photos),
        ];
    }

    public function formatOdpArray($o): array
    {
        $totalP = (int) ($o->port_count ?: 8);
        $usedP = (int) ($o->used_port_count ?? 0);
        $reservedP = (int) ($o->reserved_port_count ?? 0);
        $availP = max(0, $totalP - $usedP - $reservedP);

        return [
            'id' => $o->id,
            'code' => $o->code,
            'name' => $o->name,
            'port_count' => $totalP,
            'used_port_count' => $usedP,
            'reserved_port_count' => $reservedP,
            'available_port_count' => $availP,
            'occupancy' => $totalP > 0 ? round(($usedP / $totalP) * 100, 1) : 0,
            'odc_id' => $o->odc_id,
            'odc_name' => $o->odc?->name ?? 'N/A',
            'olt_name' => $o->olt?->name ?? 'OLT Default',
            'address' => $o->address ?: ($o->description ?: '-'),
            'status' => $o->status,
            'color' => $o->color ?? 'blue',
            'cable_no' => $o->cable_no ?? '-',
            'latitude' => $o->latitude ? (float) $o->latitude : null,
            'longitude' => $o->longitude ? (float) $o->longitude : null,
            'photos' => self::formatPhotos($o->photos),
        ];
    }

    // =========================================================================
    // MARKER PELANGGAN (SSOT)
    // =========================================================================

    /**
     * Kumpulkan marker pelanggan (+ ONU standalone) dengan status online & scoping seragam.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function customerMarkers(?User $user = null): Collection
    {
        $customers = $this->customersQuery($user)
            ->select(['id', 'name', 'code', 'phone', 'address', 'latitude', 'longitude', 'status'])
            ->with([
                'customerServices' => function ($q) {
                    $q->select(['id', 'customer_id', 'onu_id', 'service_profile_id', 'username', 'status', 'tr069_status', 'offline_reason', 'last_seen_at'])
                        ->with([
                            'onu' => function ($oq) {
                                $oq->select(['id', 'odp_id', 'name', 'serial_number', 'mac_address', 'wifi_ssid', 'wifi_password', 'rx_power_dbm', 'tx_power_dbm', 'latitude', 'longitude', 'last_seen_at', 'status', 'operational_status', 'code', 'description']);
                            },
                            'pppoeUser' => function ($pq) {
                                $pq->select(['id', 'customer_service_id', 'username', 'odp_id', 'status']);
                            },
                            'hotspotUser' => function ($hq) {
                                $hq->select(['id', 'customer_service_id', 'username', 'status']);
                            },
                        ]);
                },
            ])
            ->get()
            ->filter(function ($c) {
                $hasCustCoords = ! empty($c->latitude) && ! empty($c->longitude) && is_numeric($c->latitude) && is_numeric($c->longitude);
                if ($hasCustCoords) {
                    return true;
                }
                $service = $c->customerServices->first();
                $onu = $service?->onu;

                return ! empty($onu?->latitude) && ! empty($onu?->longitude) && is_numeric($onu->latitude) && is_numeric($onu->longitude);
            })
            ->map(function ($c) {
                $service = $c->customerServices->first();
                $onu = $service?->onu;
                $pppoe = $service?->pppoeUser;
                $hotspot = $service?->hotspotUser;

                $lat = $c->latitude;
                $lng = $c->longitude;
                if (empty($lat) || empty($lng) || ! is_numeric($lat) || ! is_numeric($lng)) {
                    if ($onu && ! empty($onu->latitude) && ! empty($onu->longitude)) {
                        $lat = $onu->latitude;
                        $lng = $onu->longitude;
                    }
                }

                $status = self::evaluateCustomerOnline($service, $onu);

                return [
                    'id' => $c->id,
                    'code' => $c->code,
                    'name' => $c->name,
                    'phone' => $c->phone,
                    'address' => $c->address,
                    'latitude' => (float) $lat,
                    'longitude' => (float) $lng,
                    'status' => $c->status,
                    'is_online' => $status['is_online'],
                    'last_reason' => $status['reason'],
                    'last_inform' => optional($onu?->last_seen_at ?? $service?->last_seen_at)->toIso8601String(),
                    'odp_id' => $onu?->odp_id ?? $pppoe?->odp_id ?? null,
                    'service_type' => $pppoe ? 'PPPoE' : ($hotspot ? 'Hotspot' : 'Internet'),
                    'username' => $pppoe?->username ?? $hotspot?->username ?? $service?->username ?? $c->code,
                    'ssid_name' => $onu?->wifi_ssid ?: null,
                    'ssid_password' => $onu?->wifi_password ?: null,
                    'serial_number' => $onu?->serial_number ?: '-',
                    'mac_address' => $onu?->mac_address ?: '-',
                    'tr069_ip' => $service?->tr069_status ?: ($onu?->serial_number ? 'TR069-' . $onu->serial_number : 'unknown'),
                    'rx_power' => ($onu?->rx_power_dbm !== null && $onu?->rx_power_dbm !== '') ? $onu->rx_power_dbm . ' dBm' : null,
                    'rdm_power' => ($onu?->tx_power_dbm !== null && $onu?->tx_power_dbm !== '') ? $onu->tx_power_dbm . ' dBm' : null,
                    'has_genie_status' => (bool) ($service?->tr069_status || $onu?->wifi_ssid),
                    'is_standalone_onu' => false,
                    'photos' => [],
                ];
            })
            ->values();

        // ONU mandiri (standalone) yang berkoordinat namun belum terpetakan ke pelanggan
        $standaloneOnus = \App\Models\ISP\Onu::whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereRaw("latitude != '' AND longitude != ''")
            ->get()
            ->filter(function ($onu) use ($customers) {
                if (! is_numeric($onu->latitude) || ! is_numeric($onu->longitude)) {
                    return false;
                }

                return ! $customers->contains(function ($c) use ($onu) {
                    return ($c['serial_number'] && $c['serial_number'] === $onu->serial_number) ||
                        (abs((float) $c['latitude'] - (float) $onu->latitude) < 0.00001 && abs((float) $c['longitude'] - (float) $onu->longitude) < 0.00001);
                });
            })
            ->map(function ($onu) {
                $onuLastSeen = $onu->last_seen_at ? Carbon::parse($onu->last_seen_at) : null;
                $isOnline = $onuLastSeen && $onuLastSeen->diffInMinutes(now()) <= 15;

                return [
                    'id' => 'onu-' . $onu->id,
                    'code' => $onu->code,
                    'name' => $onu->name ?: ('ONU ' . ($onu->serial_number ?: $onu->code)),
                    'phone' => '-',
                    'address' => $onu->description ?: 'Standalone ONU Device',
                    'latitude' => (float) $onu->latitude,
                    'longitude' => (float) $onu->longitude,
                    'status' => $onu->status ?? 'active',
                    'is_online' => $isOnline,
                    'last_reason' => $isOnline ? 'ONU Active on OLT' : 'ONU Offline / LOS',
                    'last_inform' => optional($onuLastSeen)->toIso8601String(),
                    'odp_id' => $onu->odp_id,
                    'service_type' => 'ONU Device',
                    'username' => $onu->serial_number ?: $onu->code,
                    'ssid_name' => $onu->wifi_ssid ?: null,
                    'ssid_password' => $onu->wifi_password ?: null,
                    'serial_number' => $onu->serial_number ?: ($onu->code ?: '-'),
                    'mac_address' => $onu->mac_address ?: '-',
                    'tr069_ip' => $onu->serial_number ? 'TR069-' . $onu->serial_number : 'unknown',
                    'rx_power' => ($onu->rx_power_dbm !== null && $onu->rx_power_dbm !== '') ? $onu->rx_power_dbm . ' dBm' : null,
                    'rdm_power' => ($onu->tx_power_dbm !== null && $onu->tx_power_dbm !== '') ? $onu->tx_power_dbm . ' dBm' : null,
                    'has_genie_status' => (bool) $onu->wifi_ssid,
                    'is_standalone_onu' => true,
                    'photos' => [],
                ];
            });

        return $customers->concat($standaloneOnus)->values();
    }
}
