<?php

namespace App\Services\ACS;

use App\Models\ACS\ACSDevice;
use App\Models\ISP\Onu;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * AcsTelemetryParser
 *
 * Unified Multi-Vendor TR-069 Telemetry Normalizer for dsBilling.
 * Handles Optical Power (RX/TX), Serial Numbers, MAC Addresses, Wi-Fi SSIDs,
 * Vendor Models, and IP/PPPoE parameters across FiberHome, ZTE, Huawei, VSOL, C-Data, etc.
 */
class AcsTelemetryParser
{
    /**
     * Flatten nested GenieACS parameter data structure into flat dot-notation array.
     */
    public static function flatten(array $data, string $prefix = ''): array
    {
        $flat = [];
        foreach ($data as $k => $v) {
            if ($k === '_timestamp' || $k === '_object' || $k === '_writable') {
                continue;
            }
            $key = $prefix !== '' ? "{$prefix}.{$k}" : (string) $k;
            if (is_array($v)) {
                if (array_key_exists('_value', $v) && (is_scalar($v['_value']) || $v['_value'] === null)) {
                    $flat[$key] = $v['_value'];
                }
                $childFlat = self::flatten($v, $key);
                foreach ($childFlat as $ck => $cv) {
                    $flat[$ck] = $cv;
                }
            } elseif (is_scalar($v) || $v === null) {
                $flat[$key] = $v;
            }
        }
        return $flat;
    }

    /**
     * Helper to retrieve the first non-empty scalar from flat array given candidate keys.
     */
    public static function extractValue(array $flat, array $candidates, $default = null)
    {
        foreach ($candidates as $cand) {
            if (array_key_exists($cand, $flat)) {
                $val = $flat[$cand];
                if (is_scalar($val)) {
                    $trimmed = trim((string) $val);
                    if ($trimmed !== '' && $trimmed !== '-' && strtolower($trimmed) !== 'null' && strtolower($trimmed) !== 'undefined') {
                        return $trimmed;
                    }
                }
            }
        }
        return $default;
    }

    /**
     * Parse and normalize raw optical telemetry into standard dBm.
     * Handles milli-dBm, 0.01 dBm, micro-watts, and negative sign conventions.
     */
    public static function normalizePowerValue($raw, ?bool $isRx = null): ?float
    {
        if (is_array($raw)) {
            $raw = $raw['_value'] ?? ($raw[0] ?? null);
        }

        if ($raw === null || $raw === '' || $raw === false || !is_scalar($raw)) {
            return null;
        }

        $rawStr = trim((string)$raw);
        $isMicroWatt = (bool) preg_match('/(?:uW|µW|uw)/i', $rawStr);
        $isMilliWatt = (bool) preg_match('/(?:mW|mw)/i', $rawStr);

        $clean = trim(str_ireplace(['dBm', 'dbm', 'uW', 'µW', 'uw', 'mW', 'mw', ' '], '', $rawStr));
        if (!is_numeric($clean)) {
            return null;
        }

        $val = (float) $clean;
        // Zero value indicates laser disabled, dark fiber, or loss of signal
        if ($val == 0.0) {
            return 0.0;
        }

        if ($isMicroWatt) {
            // Optical physics formula: 10 * log10(val_uW / 1000)
            if ($val > 0.0) {
                return round(10.0 * log10($val / 1000.0), 2);
            }
            return 0.0;
        }

        if ($isMilliWatt) {
            // Optical physics formula: 10 * log10(val_mW)
            if ($val > 0.0) {
                return round(10.0 * log10($val), 2);
            }
            return 0.0;
        }

        $abs = abs($val);

        if ($isRx === true) {
            // Explicitly normalizing an optical RX power parameter (range typically -8.0 to -40.0 dBm)
            if ($val < 0) {
                if ($abs >= 6000.0) {
                    return -round($abs / 1000.0, 2);
                } elseif ($abs >= 50.0 && $abs < 6000.0) {
                    return -round($abs / 100.0, 2);
                }
                return -round($abs, 2);
            } else {
                // Positive raw value on RX parameter:
                // Attenuation magnitude (>= 6.0 dBm) should be inverted to negative optical power
                if ($val >= 6000.0) {
                    return -round($val / 1000.0, 2);
                } elseif ($val >= 50.0 && $val < 6000.0) {
                    return -round($val / 100.0, 2);
                } elseif ($val >= 6.0 && $val < 50.0) {
                    return -round($val, 2);
                }
                // Positive value < 6.0 dBm is anomalous for GPON RX: preserve positive sign so anomaly detector flags it
                return round($val, 2);
            }
        }

        if ($isRx === false) {
            // Explicitly normalizing an optical TX laser parameter (range typically +0.5 to +6.5 dBm)
            if ($abs >= 500.0) {
                // milli-dBm (e.g. 2230 -> 2.23 dBm)
                return round($abs / 1000.0, 2);
            } elseif ($abs >= 30.0 && $abs < 500.0) {
                // 0.01 dBm scale (e.g. 223 -> 2.23 dBm)
                return round($abs / 100.0, 2);
            }
            // Direct dBm
            return round($abs, 2);
        }

        // Generic / Fallback when role is unspecified:
        if ($val > 0) {
            // Positive values (typically TX laser power: range +0.5 to +5.0 dBm, or unscaled positive attenuation)
            if ($val >= 500.0) {
                // milli-dBm (e.g. 2450 -> 2.45 dBm, 19630 -> 19.63 dBm)
                return round($val / 1000.0, 2);
            } elseif ($val >= 40.0 && $val < 500.0) {
                // 0.01 dBm scale (e.g. 245 -> 2.45 dBm)
                return round($val / 100.0, 2);
            }
            return round($val, 2);
        } else {
            // Negative values (typically RX power: range -8.0 to -35.0 dBm)
            if ($abs >= 6000.0) {
                // milli-dBm (e.g. -19630 -> -19.63 dBm)
                return round($val / 1000.0, 2);
            } elseif ($abs >= 50.0 && $abs < 6000.0) {
                // 0.01 dBm scale (e.g. -1963 -> -19.63 dBm)
                return round($val / 100.0, 2);
            }
            return round($val, 2);
        }
    }

    /**
     * Extract and validate Optical Diagnostics (RX Power, TX Power, Temperature, LOS).
     * Solves vendor anomalies including ZTE inverted RX/TX parameters and missing negative signs.
     */
    public static function parseOptical(array $flat, ?Onu $onu = null, ?\App\Models\ACS\ACSDevice $ad = null): array
    {
        if (isset($flat['InternetGatewayDevice']) || isset($flat['Device']) || isset($flat['VirtualParameters'])) {
            $flat = self::flatten($flat);
        }

        $vendor = self::detectVendor($flat);
        $model = self::parseModelName($flat);
        $sn = self::parseSerialNumber($flat, $ad?->serial_number ?? $onu?->serial_number ?? '');
        $profile = VendorCapabilityCatalog::resolveProfile($vendor, $model, $sn);

        // Prioritized optical candidates based on detected vendor & verified catalog profile
        // 1. VirtualParameters (ISP-configured custom scripts in GenieACS take top precedence)
        $rxCandidates = [
            'VirtualParameters.RXPower',
            'VirtualParameters.rxPower',
            'VirtualParameters.redaman',
            'VirtualParameters.Redaman',
            'VirtualParameters.opticalRxPower',
            'VirtualParameters.optical_rx',
            'VirtualParameters.rx_power',
            'VirtualParameters.RxPower',
            'VirtualParameters.OpticalInfo.RxPower',
            'VirtualParameters.OpticalInfo.RxOpticalPower',
            'VirtualParameters.OpticalInfo.OpticalRxPower',
        ];
        $txCandidates = [
            'VirtualParameters.TXPower',
            'VirtualParameters.txPower',
            'VirtualParameters.opticalTxPower',
            'VirtualParameters.optical_tx',
            'VirtualParameters.tx_power',
            'VirtualParameters.TxPower',
            'VirtualParameters.OpticalInfo.TxPower',
            'VirtualParameters.OpticalInfo.TxOpticalPower',
            'VirtualParameters.OpticalInfo.OpticalTxPower',
        ];

        // 0. Parameter Config DB Profile (prioritas tertinggi bila dikonfigurasi)
        $dbRx = AcsParameterMapResolver::resolvePath('ont', 'rx_power', $vendor, $model, $ad?->product_class, 1, false, true);
        if ($dbRx) {
            array_unshift($rxCandidates, $dbRx);
        }
        $dbTx = AcsParameterMapResolver::resolvePath('ont', 'tx_power', $vendor, $model, $ad?->product_class, 1, false, true);
        if ($dbTx) {
            array_unshift($txCandidates, $dbTx);
        }

        // 2. Profile-defined verified paths
        if (!empty($profile['optical']['rx_path'])) {
            $rxCandidates[] = $profile['optical']['rx_path'];
        }
        if (!empty($profile['optical']['rx_candidate_paths']) && is_array($profile['optical']['rx_candidate_paths'])) {
            foreach ($profile['optical']['rx_candidate_paths'] as $rcp) {
                $rxCandidates[] = $rcp;
            }
        }
        if (!empty($profile['optical']['tx_path'])) {
            $txCandidates[] = $profile['optical']['tx_path'];
        }

        // 3. Vendor-targeted paths
        $vendorLower = strtolower($vendor);
        if ($vendorLower === 'zte' || str_starts_with(strtoupper($sn), 'ZTEG') || str_starts_with(strtoupper($sn), '5A544547')) {
            $rxCandidates = array_merge($rxCandidates, [
                'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.RXPower',
                'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.RxPower',
                'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.1.RXPower',
                'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.RXPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_RxPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.OpticalRxPower',
                'InternetGatewayDevice.DeviceInfo.X_ZTE-COM_OpticalInfo.RxPower',
                'InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig.RXPower',
                'InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig.RxPower',
                'InternetGatewayDevice.DeviceInfo.X_CT-COM_GponInterfaceConfig.RXPower',
            ]);
            $txCandidates = array_merge($txCandidates, [
                'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.TXPower',
                'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.TxPower',
                'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.1.TXPower',
                'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.TXPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_TxPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.OpticalTxPower',
                'InternetGatewayDevice.DeviceInfo.X_ZTE-COM_OpticalInfo.TxPower',
                'InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig.TXPower',
                'InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig.TxPower',
                'InternetGatewayDevice.DeviceInfo.X_CT-COM_GponInterfaceConfig.TXPower',
            ]);
        } elseif ($vendorLower === 'huawei' || str_starts_with(strtoupper($sn), 'HWTC') || str_starts_with(strtoupper($sn), '48575443')) {
            $rxCandidates = array_merge($rxCandidates, [
                'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
                'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RxPower',
                'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.1.RXPower',
                'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.RXPower',
                'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.RxPower',
                'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.1.RXPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.RXPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.RxPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.RXPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.RxPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.1.RXPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.RXPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.RxPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.1.RXPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.1.RxPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.RXPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.RxPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_DEBUG.AMP.OpticalInfo.RxPower',
                'InternetGatewayDevice.X_HW_DEBUG.AMP.OpticalInfo.RxPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_RxPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_OpticalRxPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_TransceiverRxPower',
                'InternetGatewayDevice.DeviceInfo.X_HW_OpticalRxPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.RxOpticalPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.OpticalRxPower',
            ]);
            $txCandidates = array_merge($txCandidates, [
                'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
                'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TxPower',
                'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.1.TXPower',
                'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.TXPower',
                'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.TxPower',
                'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.1.TXPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.TXPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.TxPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.TXPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.TxPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.1.TXPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.TXPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.TxPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.1.TXPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.1.TxPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.TXPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.TxPower',
                'InternetGatewayDevice.WANDevice.1.X_HW_DEBUG.AMP.OpticalInfo.TxPower',
                'InternetGatewayDevice.X_HW_DEBUG.AMP.OpticalInfo.TxPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_TxPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_OpticalTxPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_TransceiverTxPower',
                'InternetGatewayDevice.DeviceInfo.X_HW_OpticalTxPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.TxOpticalPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.OpticalTxPower',
            ]);
        } elseif ($vendorLower === 'fiberhome' || str_starts_with(strtoupper($sn), 'FHTT') || str_starts_with(strtoupper($sn), '46485454')) {
            $rxCandidates = array_merge($rxCandidates, [
                'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.RXPower',
                'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.RxPower',
                'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.1.RXPower',
                'InternetGatewayDevice.WANDevice.1.X_FH_PONInterfaceConfig.RXPower',
                'InternetGatewayDevice.WANDevice.1.X_FH_PONInterfaceConfig.RxPower',
                'InternetGatewayDevice.WANDevice.1.X_FH_PONInterfaceConfig.1.RXPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_FH_RxPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_FH_TransceiverRxPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.OpticalRxPower',
                'InternetGatewayDevice.DeviceInfo.X_FH_OpticalInfo.RxPower',
            ]);
            $txCandidates = array_merge($txCandidates, [
                'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.TXPower',
                'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.TxPower',
                'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.1.TXPower',
                'InternetGatewayDevice.WANDevice.1.X_FH_PONInterfaceConfig.TXPower',
                'InternetGatewayDevice.WANDevice.1.X_FH_PONInterfaceConfig.TxPower',
                'InternetGatewayDevice.WANDevice.1.X_FH_PONInterfaceConfig.1.TXPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_FH_TxPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_FH_TransceiverTxPower',
                'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.OpticalTxPower',
                'InternetGatewayDevice.DeviceInfo.X_FH_OpticalInfo.TxPower',
            ]);
        }

        // 4. Universal TR-098 / TR-181 Fallback Paths
        $rxCandidates = array_values(array_unique(array_merge($rxCandidates, [
            'VirtualParameters.RXPower',
            'VirtualParameters.rxPower',
            'VirtualParameters.opticalRxPower',
            'VirtualParameters.optical_rx',
            'VirtualParameters.rx_power',
            'VirtualParameters.RxPower',
            'VirtualParameters.redaman',
            'VirtualParameters.Redaman',
            'VirtualParameters.OpticalInfo.RxPower',
            'VirtualParameters.OpticalInfo.RxOpticalPower',
            'VirtualParameters.OpticalInfo.OpticalRxPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.RxPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_DEBUG.AMP.OpticalInfo.RxPower',
            'InternetGatewayDevice.X_HW_DEBUG.AMP.OpticalInfo.RxPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.1.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.1.RxPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.RxPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.RxPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.RxPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.1.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.RxPower',
            'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.1.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RxPower',
            'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.1.RXPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_RxPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_OpticalRxPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_TransceiverRxPower',
            'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.RxPower',
            'InternetGatewayDevice.WANDevice.1.X_FH_PONInterfaceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_FH_PONInterfaceConfig.RxPower',
            'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig.RxPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_RxPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_FH_RxPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_FH_TransceiverRxPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.RxPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.RXPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.RxPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.OpticalAttenuation',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.RxAttenuation',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.OpticalAttenuation',
            'InternetGatewayDevice.WANDevice.1.WANEponInterfaceConfig.1.RxPower',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANIPConnection.1.X_HW_RxPower',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.X_HW_RxPower',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.X_HW_RXPower',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANIPConnection.1.X_ALG-COM_RxPower',
            'InternetGatewayDevice.X_ALU_OntOpticalParam.RXPower',
            'InternetGatewayDevice.X_ALU_OntOpticalParam.RxPower',
            'Device.Optical.1.Transceiver.RxPower',
            'Device.Optical.1.Transceiver.RxAttenuation',
            'Device.Optical.Interface.1.RxPower',
            'Device.Optical.Interface.1.RXPower',
            'Device.Optical.Interface.1.OpticalRxPower',
        ])));

        $txCandidates = array_values(array_unique(array_merge($txCandidates, [
            'VirtualParameters.TXPower',
            'VirtualParameters.txPower',
            'VirtualParameters.opticalTxPower',
            'VirtualParameters.optical_tx',
            'VirtualParameters.tx_power',
            'VirtualParameters.TxPower',
            'VirtualParameters.OpticalInfo.TxPower',
            'VirtualParameters.OpticalInfo.TxOpticalPower',
            'VirtualParameters.OpticalInfo.OpticalTxPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.TXPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.TxPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_DEBUG.AMP.OpticalInfo.TxPower',
            'InternetGatewayDevice.X_HW_DEBUG.AMP.OpticalInfo.TxPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.1.TXPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.1.TxPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.TXPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.TxPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.TXPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.TxPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.TXPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.TxPower',
            'InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.1.TXPower',
            'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.TXPower',
            'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.TxPower',
            'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.1.TXPower',
            'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
            'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TxPower',
            'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.1.TXPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_TxPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_OpticalTxPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_TransceiverTxPower',
            'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.TXPower',
            'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.TxPower',
            'InternetGatewayDevice.WANDevice.1.X_FH_PONInterfaceConfig.TXPower',
            'InternetGatewayDevice.WANDevice.1.X_FH_PONInterfaceConfig.TxPower',
            'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.TXPower',
            'InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig.TXPower',
            'InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig.TxPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_TxPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_FH_TxPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_FH_TransceiverTxPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.TxPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.TXPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.TxPower',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.TXPower',
            'InternetGatewayDevice.WANDevice.1.WANEponInterfaceConfig.1.TxPower',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANIPConnection.1.X_HW_TxPower',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.X_HW_TxPower',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.X_HW_TXPower',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANIPConnection.1.X_ALG-COM_TxPower',
            'InternetGatewayDevice.X_ALU_OntOpticalParam.TXPower',
            'InternetGatewayDevice.X_ALU_OntOpticalParam.TxPower',
            'Device.Optical.1.Transceiver.TxPower',
            'Device.Optical.Interface.1.TxPower',
            'Device.Optical.Interface.1.TXPower',
            'Device.Optical.Interface.1.OpticalTxPower',
        ])));

        $tempCandidates = [
            'InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.TransceiverTemperature',
            'InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.TransceiverTemperature',
            'InternetGatewayDevice.DeviceInfo.X_HW_Temperature',
            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.Temperature',
            'InternetGatewayDevice.WANDevice.1.X_HW_DEBUG.AMP.OpticalInfo.Temperature',
            'InternetGatewayDevice.X_HW_DEBUG.AMP.OpticalInfo.Temperature',
            'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.1.Temperature',
            'InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.Temperature',
            'InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.Temperature',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_TransceiverTemperature',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.Temperature',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_TransceiverTemperature',
            'InternetGatewayDevice.DeviceInfo.X_ZTE-COM_Temperature',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.TransceiverTemperature',
            'InternetGatewayDevice.DeviceInfo.X_FH_Temperature',
            'Device.Optical.1.Transceiver.Temperature',
            'VirtualParameters.opticalTemperature',
            'VirtualParameters.optical_temp',
            'VirtualParameters.OpticalInfo.Temperature',
        ];

        $voltageCandidates = [
            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.Voltage',
            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.SupplyVoltage',
            'InternetGatewayDevice.WANDevice.1.X_HW_DEBUG.AMP.OpticalInfo.Voltage',
            'InternetGatewayDevice.X_HW_DEBUG.AMP.OpticalInfo.Voltage',
            'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.1.Voltage',
            'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.1.SupplyVoltage',
            'InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.Voltage',
            'InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.SupplyVoltage',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_SupplyVoltage',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_TransceiverVoltage',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.Voltage',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.SupplyVoltage',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_TransceiverVoltage',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_SupplyVoltage',
            'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.SupplyVoltage',
            'Device.Optical.1.Transceiver.SupplyVoltage',
            'Device.Optical.Interface.1.SupplyVoltage',
            'VirtualParameters.supplyVoltage',
            'VirtualParameters.opticalVoltage',
            'VirtualParameters.optical_voltage',
            'VirtualParameters.OpticalInfo.Voltage',
        ];

        $biasCandidates = [
            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.BiasCurrent',
            'InternetGatewayDevice.WANDevice.1.X_HW_DEBUG.AMP.OpticalInfo.BiasCurrent',
            'InternetGatewayDevice.X_HW_DEBUG.AMP.OpticalInfo.BiasCurrent',
            'InternetGatewayDevice.WANDevice.1.X_HW_PonInterfaceConfig.1.BiasCurrent',
            'InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.BiasCurrent',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_BiasCurrent',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_TransceiverBiasCurrent',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.BiasCurrent',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_TransceiverBiasCurrent',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_BiasCurrent',
            'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.BiasCurrent',
            'Device.Optical.1.Transceiver.LaserBiasCurrent',
            'Device.Optical.Interface.1.LaserBiasCurrent',
            'VirtualParameters.biasCurrent',
            'VirtualParameters.opticalBias',
            'VirtualParameters.optical_bias',
            'VirtualParameters.OpticalInfo.BiasCurrent',
        ];

        $losCandidates = [
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_LOSStatus',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.LOSStatus',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_LOS',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_FH_LOS',
            'Device.Optical.1.Transceiver.Status',
            'VirtualParameters.losStatus',
        ];

        $findWithKey = function (array $candidates, string $regex = '') use ($flat) {
            $zeroFallback = [null, null];
            foreach ($candidates as $cand) {
                if (array_key_exists($cand, $flat)) {
                    $val = $flat[$cand];
                    if (is_scalar($val)) {
                        $trimmed = trim((string)$val);
                        if ($trimmed !== '' && $trimmed !== '-' && strtolower($trimmed) !== 'null' && strtolower($trimmed) !== 'undefined') {
                            if (is_numeric($trimmed) && (float)$trimmed == 0.0) {
                                if ($zeroFallback[0] === null) {
                                    $zeroFallback = [$cand, $trimmed];
                                }
                            } else {
                                return [$cand, $trimmed];
                            }
                        }
                    }
                }
            }
            if ($regex !== '') {
                foreach ($flat as $k => $v) {
                    if (preg_match($regex, $k) && is_scalar($v)) {
                        $trimmed = trim((string)$v);
                        if ($trimmed !== '' && $trimmed !== '-' && strtolower($trimmed) !== 'null' && strtolower($trimmed) !== 'undefined') {
                            if (is_numeric($trimmed) && (float)$trimmed == 0.0) {
                                if ($zeroFallback[0] === null) {
                                    $zeroFallback = [$k, $trimmed];
                                }
                            } else {
                                return [$k, $trimmed];
                            }
                        }
                    }
                }
            }
            if ($zeroFallback[0] !== null) {
                return $zeroFallback;
            }
            return [null, null];
        };

        [$rxPath, $rawRx] = $findWithKey($rxCandidates, '/(?:[\._]|^)(?:X_.*_)?(?:RXPower|RxPower|OpticalRxPower|RxOpticalPower|OpticalPowerRx|Rx_Power|Redaman|RxAttenuation|Attenuation)(?:\._value)?$/i');
        [$txPath, $rawTx] = $findWithKey($txCandidates, '/(?:[\._]|^)(?:X_.*_)?(?:TXPower|TxPower|OpticalTxPower|TxOpticalPower|OpticalPowerTx|Tx_Power)(?:\._value)?$/i');
        [$tempPath, $rawTemp] = $findWithKey($tempCandidates, '/(\b|_)(TransceiverTemperature|opticalTemperature|Temperature)(?:\._value)?$/i');
        [$voltagePath, $rawVoltage] = $findWithKey($voltageCandidates, '/(\b|_)(SupplyVoltage|TransceiverVoltage|opticalVoltage|Voltage)(?:\._value)?$/i');
        [$biasPath, $rawBias] = $findWithKey($biasCandidates, '/(\b|_)(BiasCurrent|LaserBiasCurrent|TransceiverBiasCurrent|Bias)(?:\._value)?$/i');
        [$losPath, $rawLos] = $findWithKey($losCandidates, '/(\b|_)(LOSStatus|LOS|LinkStatus)(?:\._value)?$/i');

        $rxFormula = null;
        $txFormula = null;
        $isAttenuation = false;
        if ($rxPath && stripos($rxPath, 'Attenuation') !== false) {
            $isAttenuation = true;
        }

        $shouldSwap = !empty($profile['optical']['swap_rx_tx'])
            || strtolower($vendor) === 'zte'
            || str_starts_with(strtoupper($sn), 'ZTEG')
            || str_starts_with(strtoupper($sn), '5A544547')
            || ($rxPath && stripos($rxPath, 'X_ZTE-COM') !== false)
            || ($txPath && stripos($txPath, 'X_ZTE-COM') !== false);

        $isSwapped = false;
        $swapNoteRx = null;
        $swapNoteTx = null;

        if ($shouldSwap) {
            // ZTE inverted parameters: candidate in RX path might be TX laser, candidate in TX path might be RX power
            $rxInvert = self::normalizePowerValue($rawTx, true);   // TX parameter as RX power
            $txInvert = self::normalizePowerValue($rawRx, false);  // RX parameter as TX laser

            $rxNormal = self::normalizePowerValue($rawRx, true);   // RX parameter as RX power
            $txNormal = self::normalizePowerValue($rawTx, false);  // TX parameter as TX laser

            $absRxInvert = $rxInvert !== null ? abs($rxInvert) : null;
            $absTxInvert = $txInvert !== null ? abs($txInvert) : null;

            $absRxNormal = $rxNormal !== null ? abs($rxNormal) : null;
            $absTxNormal = $txNormal !== null ? abs($txNormal) : null;

            $isRawRxEmptyOrZero = $rawRx === null || (is_numeric($rawRx) && (float)$rawRx == 0.0);
            $isRawTxEmptyOrZero = $rawTx === null || (is_numeric($rawTx) && (float)$rawTx == 0.0);

            if ($absTxInvert !== null && $absTxInvert > 0.0 && $absTxInvert <= 6.5 && $absRxInvert !== null && $absRxInvert >= 6.5) {
                // Swapped by ZTE firmware:
                $rx = -abs($rxInvert);
                $tx = abs($txInvert);
                $isSwapped = true;
                $swapNoteRx = 'Verified Vendor Profile Swap: Inverted from TX Parameter';
                $swapNoteTx = 'Verified Vendor Profile Swap: Inverted from RX Parameter';
            } elseif ($absRxNormal !== null && $absRxNormal >= 6.5 && $absTxNormal !== null && $absTxNormal > 0.0 && $absTxNormal <= 6.5) {
                // Standard non-inverted ZTE firmware:
                $rx = -abs($rxNormal);
                $tx = abs($txNormal);
                $swapNoteRx = 'Standard RX Parameter';
                $swapNoteTx = 'Standard TX Parameter';
            } elseif ($absTxInvert !== null && $absTxInvert > 0.0 && $absTxInvert <= 6.5 && $isRawTxEmptyOrZero) {
                // Single reading in RX parameter is actually TX laser (+0.5 to +6.5 dBm)
                $tx = abs($txInvert);
                $rx = (is_numeric($rawTx) && (float)$rawTx == 0.0) ? 0.0 : null;
                $swapNoteTx = 'Single positive value in RX parameter detected as TX laser';
            } elseif ($absRxInvert !== null && $absRxInvert >= 6.5 && $isRawRxEmptyOrZero) {
                // Single reading in TX parameter is actually RX power (magnitude >= 6.5 dBm)
                $rx = -abs($rxInvert);
                $tx = (is_numeric($rawRx) && (float)$rawRx == 0.0) ? 0.0 : null;
                $isSwapped = true;
                $swapNoteRx = 'Verified Vendor Profile Swap: Value in TX parameter detected as RX power';
            } elseif ($absRxNormal !== null && $absRxNormal >= 6.5 && $isRawRxEmptyOrZero) {
                // Single reading in RX parameter is standard RX power (magnitude >= 6.5 dBm)
                $rx = -abs($rxNormal);
                $tx = (is_numeric($rawRx) && (float)$rawRx == 0.0) ? 0.0 : null;
                $swapNoteRx = 'Value in RX parameter detected as RX power';
            } elseif ($absTxNormal !== null && $absTxNormal > 0.0 && $absTxNormal <= 6.5 && $isRawRxEmptyOrZero) {
                // Single reading in TX parameter is standard TX laser (+0.5 to +6.5 dBm)
                $tx = abs($txNormal);
                $rx = (is_numeric($rawRx) && (float)$rawRx == 0.0) ? 0.0 : null;
                $swapNoteTx = 'Value in TX parameter detected as TX laser';
            } else {
                $rx = self::normalizePowerValue($rawRx, true);
                $tx = self::normalizePowerValue($rawTx, false);
            }
        } else {
            $rx = self::normalizePowerValue($rawRx, true);
            $tx = self::normalizePowerValue($rawTx, false);

            if ($rx !== null && !$isAttenuation && $rx >= 6.0 && $rx <= 45.0) {
                $rx = -abs($rx);
                $swapNoteRx = '(applied negative sign for optical power)';
            }
        }

        // Determine raw units and scaling formulas before potential swap
        $rawRxScalingFormula = 'direct';
        $rxRawUnit = 'dBm';
        if ($rawRx !== null) {
            $rawRxStr = (string)$rawRx;
            if (preg_match('/(?:uW|µW|uw)/i', $rawRxStr)) {
                $rxRawUnit = 'uW';
                $rawRxScalingFormula = '10 * log10(val / 1000)';
            } elseif (preg_match('/(?:mW|mw)/i', $rawRxStr)) {
                $rxRawUnit = 'mW';
                $rawRxScalingFormula = '10 * log10(val)';
            } else {
                $numRx = abs((float)$rawRx);
                if ($numRx == 0.0) {
                    $rawRxScalingFormula = 'zero_power_or_laser_off';
                } elseif ($numRx >= 6000.0) {
                    $rxRawUnit = 'milli-dBm';
                    $rawRxScalingFormula = 'val / 1000';
                } elseif ($numRx >= 60.0) {
                    $rxRawUnit = '0.01 dBm';
                    $rawRxScalingFormula = 'val / 100';
                }
            }
        }

        $rawTxScalingFormula = 'direct';
        $txRawUnit = 'dBm';
        if ($rawTx !== null) {
            $rawTxStr = (string)$rawTx;
            if (preg_match('/(?:uW|µW|uw)/i', $rawTxStr)) {
                $txRawUnit = 'uW';
                $rawTxScalingFormula = '10 * log10(val / 1000)';
            } elseif (preg_match('/(?:mW|mw)/i', $rawTxStr)) {
                $txRawUnit = 'mW';
                $rawTxScalingFormula = '10 * log10(val)';
            } else {
                $numTx = abs((float)$rawTx);
                if ($numTx == 0.0) {
                    $rawTxScalingFormula = 'zero_power_or_laser_off';
                } elseif ($numTx >= 500.0) {
                    $txRawUnit = 'milli-dBm';
                    $rawTxScalingFormula = 'val / 1000';
                } elseif ($numTx >= 40.0) {
                    $txRawUnit = '0.01 dBm';
                    $rawTxScalingFormula = 'val / 100';
                }
            }
        }

        if ($isSwapped) {
            $finalRxPath = $txPath;
            $finalRxRaw = $rawTx;
            $finalRxUnit = $txRawUnit;
            $finalRxFormula = $swapNoteRx ? ($rawTxScalingFormula . ' (' . $swapNoteRx . ')') : $rawTxScalingFormula;

            $finalTxPath = $rxPath;
            $finalTxRaw = $rawRx;
            $finalTxUnit = $rxRawUnit;
            $finalTxFormula = $swapNoteTx ? ($rawRxScalingFormula . ' (' . $swapNoteTx . ')') : $rawRxScalingFormula;
        } else {
            $finalRxPath = $rxPath;
            $finalRxRaw = $rawRx;
            $finalRxUnit = $rxRawUnit;
            $finalRxFormula = $swapNoteRx ? ($rawRxScalingFormula . ' ' . $swapNoteRx) : $rawRxScalingFormula;

            $finalTxPath = $txPath;
            $finalTxRaw = $rawTx;
            $finalTxUnit = $txRawUnit;
            $finalTxFormula = $swapNoteTx ? ($rawTxScalingFormula . ' ' . $swapNoteTx) : $rawTxScalingFormula;
        }

        if ($isAttenuation) {
            $finalRxFormula .= ' (optical attenuation in dB)';
        }

        // EXPLICIT SEPARATION: ONU Optical readings vs OLT DDM readings
        // NEVER overwrite ONU TR-069 values with OLT values!
        $resolvedOnu = $onu ?? $ad?->resolved_onu ?? $ad?->onu;
        $oltRx = null;
        $oltRxDisplay = 'Tidak Tersedia';
        if ($resolvedOnu && !empty($resolvedOnu->rx_power_dbm) && is_numeric($resolvedOnu->rx_power_dbm)) {
            $val = (float) $resolvedOnu->rx_power_dbm;
            $oltRx = round($val > 0 ? -$val : $val, 2);
            $oltRxDisplay = number_format($oltRx, 2) . ' dBm';
        }

        $oltTx = null;
        $oltTxDisplay = 'Tidak Tersedia';
        if ($resolvedOnu && !empty($resolvedOnu->tx_power_dbm) && is_numeric($resolvedOnu->tx_power_dbm)) {
            $oltTx = round((float) $resolvedOnu->tx_power_dbm, 2);
            $oltTxDisplay = number_format($oltTx, 2) . ' dBm';
        }

        // Anomaly Flagging
        $isAnomalous = false;
        if ($rx !== null) {
            if ($rx > 0.0 || $rx < -45.0) {
                $isAnomalous = true;
            }
        }
        if ($tx !== null) {
            if ($tx < -10.0 || $tx > 15.0) {
                $isAnomalous = true;
            }
        }

        // Format Displays
        $rxDisplay = $rx !== null ? number_format($rx, 2) . ' dBm' : 'Tidak Didukung';
        $txDisplay = $tx !== null ? number_format($tx, 2) . ' dBm' : 'Tidak Didukung';

        // Composite backwards compatibility fallback (falls back to OLT only if ONU TR-069 is absent)
        $compositeRx = $rx ?? $oltRx;
        $compositeTx = $tx ?? $oltTx;
        $compositeRxDisplay = $rx !== null ? $rxDisplay : ($oltRx !== null ? $oltRxDisplay : 'Tidak Didukung');
        $compositeTxDisplay = $tx !== null ? $txDisplay : ($oltTx !== null ? $oltTxDisplay : 'Tidak Didukung');

        $status = 'unknown';
        $statusPower = $rx ?? $oltRx;
        if ($statusPower !== null) {
            if ($statusPower >= -24.0 && $statusPower <= -15.0) {
                $status = 'normal'; // Optimal
            } elseif (($statusPower >= -27.0 && $statusPower < -24.0) || ($statusPower > -15.0 && $statusPower <= -10.0)) {
                $status = 'warning'; // Marginal
            } else {
                $status = 'critical'; // Redaman Tinggi / Buruk
            }
        }

        // Temperature parsing
        $tempDisplay = 'Tidak Didukung';
        $tempVal = null;
        $tempFormula = 'direct';
        $tempUnit = '°C';
        if ($rawTemp !== null && is_numeric($rawTemp)) {
            $tVal = (float)$rawTemp;
            if ($tVal != 0.0) {
                if (abs($tVal) >= 10000) {
                    $tempVal = round($tVal / 1000, 1);
                    $tempFormula = 'val / 1000';
                } elseif (abs($tVal) >= 1000) {
                    $tempVal = round($tVal / 100, 1);
                    $tempFormula = 'val / 100';
                } elseif (abs($tVal) >= 100) {
                    $tempVal = round($tVal / 10, 1);
                    $tempFormula = 'val / 10';
                } else {
                    $tempVal = round($tVal, 1);
                    $tempFormula = 'direct';
                }
                $tempDisplay = $tempVal . ' °C';
            }
        }

        // Voltage parsing (Nominal GPON ~3.3V)
        $voltage = null;
        $voltageDisplay = 'Tidak Didukung';
        $voltageUnit = 'V';
        $voltageFormula = 'direct';
        if ($rawVoltage !== null) {
            $cleanV = trim(str_ireplace(['v', 'mv', 'uv', ' '], '', (string)$rawVoltage));
            if (is_numeric($cleanV)) {
                $vVal = (float)$cleanV;
                if ($vVal > 0.0) {
                    if ($vVal >= 100000.0) {
                        $voltage = round($vVal / 1000000.0, 2);
                        $voltageUnit = 'uV';
                        $voltageFormula = 'val / 1000000';
                    } elseif ($vVal >= 1000.0) {
                        $voltage = round($vVal / 1000.0, 2);
                        $voltageUnit = 'mV';
                        $voltageFormula = 'val / 1000';
                    } elseif ($vVal >= 100.0 && $vVal < 1000.0) {
                        $voltage = round($vVal / 100.0, 2);
                        $voltageUnit = '0.01 V';
                        $voltageFormula = 'val / 100';
                    } else {
                        $voltage = round($vVal, 2);
                    }
                    $voltageDisplay = number_format($voltage, 2) . ' V';
                }
            }
        }

        // Bias Current parsing (Nominal GPON Laser ~5 to 40 mA)
        $biasCurrent = null;
        $biasDisplay = 'Tidak Didukung';
        $biasUnit = 'mA';
        $biasFormula = 'direct';
        if ($rawBias !== null) {
            $cleanB = trim(str_ireplace(['ma', 'ua', 'a', ' '], '', (string)$rawBias));
            if (is_numeric($cleanB)) {
                $bVal = (float)$cleanB;
                if ($bVal > 0.0) {
                    if ($bVal >= 1000.0) {
                        $biasCurrent = round($bVal / 1000.0, 2);
                        $biasUnit = 'uA';
                        $biasFormula = 'val / 1000';
                    } elseif ($bVal >= 100.0 && $bVal < 1000.0) {
                        $biasCurrent = round($bVal / 10.0, 2);
                        $biasUnit = '0.1 mA';
                        $biasFormula = 'val / 10';
                    } else {
                        $biasCurrent = round($bVal, 2);
                    }
                    $biasDisplay = number_format($biasCurrent, 2) . ' mA';
                }
            }
        }

        // LOS Parsing
        $losDisplay = 'Normal';
        $isLos = false;
        if ($rawLos !== null && trim((string)$rawLos) !== '') {
            $low = strtolower(trim((string)$rawLos));
            if (in_array($low, ['1', 'true', 'alarm', 'los', 'down', 'loss'], true)) {
                $losDisplay = 'LOS Alarm (Kabel Putus / Tidak Terdeteksi)';
                $isLos = true;
            } elseif (in_array($low, ['0', 'false', 'normal', 'up', 'ok', 'sync'], true)) {
                $losDisplay = 'Normal (Tersambung)';
            } else {
                $losDisplay = (string) $rawLos;
            }
        }

        $informTimestamp = $flat['_lastInform'] ?? ($ad?->last_inform ?? null);
        $freshness = 'unknown';
        $readingTimestamp = null;
        if ($informTimestamp) {
            try {
                $carbonInform = is_numeric($informTimestamp) ? \Illuminate\Support\Carbon::createFromTimestampMs((int)$informTimestamp) : \Illuminate\Support\Carbon::parse($informTimestamp);
                $readingTimestamp = $carbonInform->toIso8601String();
                $diffSeconds = abs(now()->diffInSeconds($carbonInform));
                $freshness = $diffSeconds <= 180 ? 'fresh' : 'stale';
            } catch (\Throwable) {
                $freshness = ($rx !== null || $tx !== null) ? 'fresh' : 'unknown';
            }
        } else {
            $freshness = ($rx !== null || $tx !== null) ? 'fresh' : 'unknown';
        }

        return [
            'onu_rx_power' => $rx,
            'onu_rx_display' => $rxDisplay,
            'onu_tx_power' => $tx,
            'onu_tx_display' => $txDisplay,

            'olt_rx_power' => $oltRx,
            'olt_rx_display' => $oltRxDisplay,
            'olt_tx_power' => $oltTx,
            'olt_tx_display' => $oltTxDisplay,

            // Composite values (falls back to OLT only if ONU TR-069 is absent)
            'composite_rx_power' => $compositeRx,
            'composite_rx_display' => $compositeRxDisplay,
            'composite_tx_power' => $compositeTx,
            'composite_tx_display' => $compositeTxDisplay,

            // Backwards compatibility aliases
            'rx_power' => $compositeRx,
            'rx_power_display' => $compositeRxDisplay,
            'rx_status' => $status,
            'rx_path' => $finalRxPath,
            'rx_raw' => $finalRxRaw,
            'rx_unit' => $finalRxUnit,
            'rx_formula' => $finalRxFormula,

            'tx_power' => $compositeTx,
            'tx_power_display' => $compositeTxDisplay,
            'tx_path' => $finalTxPath,
            'tx_raw' => $finalTxRaw,
            'tx_unit' => $finalTxUnit,
            'tx_formula' => $finalTxFormula,

            'temperature' => $tempDisplay,
            'temperature_value' => $tempVal,
            'temp_celsius' => $tempVal,
            'temperature_path' => $tempPath,
            'temperature_raw' => $rawTemp,
            'temperature_unit' => $tempUnit,
            'temperature_formula' => $tempFormula,

            'voltage' => $voltage,
            'voltage_display' => $voltageDisplay,
            'voltage_path' => $voltagePath,
            'voltage_raw' => $rawVoltage,
            'voltage_unit' => $voltageUnit,
            'voltage_formula' => $voltageFormula,

            'bias_current' => $biasCurrent,
            'bias_display' => $biasDisplay,
            'bias_path' => $biasPath,
            'bias_raw' => $rawBias,
            'bias_unit' => $biasUnit,
            'bias_formula' => $biasFormula,

            'los_status' => $losDisplay,
            'los_path' => $losPath,
            'los_raw' => $rawLos,
            'is_los' => $isLos,

            'is_anomalous' => $isAnomalous,
            'is_attenuation' => $isAttenuation,
            'reading_timestamp' => $readingTimestamp,
            'last_updated' => now()->toIso8601String(),
            'freshness_status' => $freshness,
        ];
    }

    /**
     * Clean and normalize ONT Serial Numbers across vendors.
     * Converts Hex prefixes to standard ASCII (HWTC, ZTEG, FHTT, VSOL) and strips garbage bytes.
     */
    public static function parseSerialNumber(array $flat, string $fallbackSn = '', array $deviceData = []): string
    {
        $cleanSn = function ($val) {
            if (!$val || !is_scalar($val)) return null;
            $clean = preg_replace('/[^\x20-\x7E]/', '', (string)$val);
            $clean = preg_replace('/[^A-Za-z0-9_\-:]/', '', $clean);
            return trim($clean);
        };

        $candidates = [
            'VirtualParameters.getSerialNumber',
            'VirtualParameters.serialNumber',
            'VirtualParameters.SerialNumber',
            'VirtualParameters.gponSN',
            'VirtualParameters.GPONSN',
            'InternetGatewayDevice.DeviceInfo.X_HW_SerialNumber',
            'Device.DeviceInfo.X_HW_SerialNumber',
            'InternetGatewayDevice.DeviceInfo.X_HW_GponSN',
            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.SerialNumber',
            'InternetGatewayDevice.DeviceInfo.X_ZTE-COM_GponSN',
            'InternetGatewayDevice.DeviceInfo.X_FH_GponSN',
            'InternetGatewayDevice.DeviceInfo.SerialNumber',
            'Device.DeviceInfo.SerialNumber',
        ];

        $detected = self::extractValue($flat, $candidates);
        $sn = $cleanSn($detected);

        if (empty($sn)) {
            $deviceSn = $deviceData['_deviceId']['_SerialNumber'] ?? null;
            $sn = $cleanSn($deviceSn) ?: $cleanSn($fallbackSn);
        }

        if (empty($sn)) {
            return '';
        }

        $snUpper = strtoupper($sn);

        // Huawei: 48575443 <-> HWTC
        if (str_starts_with($snUpper, '48575443') && strlen($snUpper) >= 12) {
            return 'HWTC' . substr($snUpper, 8);
        }

        // ZTE: 5A544547 <-> ZTEG
        if (str_starts_with($snUpper, '5A544547') && strlen($snUpper) >= 12) {
            return 'ZTEG' . substr($snUpper, 8);
        }

        // FiberHome: 46485454 <-> FHTT
        if (str_starts_with($snUpper, '46485454') && strlen($snUpper) >= 12) {
            return 'FHTT' . substr($snUpper, 8);
        }

        // VSOL: 56534F4C <-> VSOL
        if (str_starts_with($snUpper, '56534F4C') && strlen($snUpper) >= 12) {
            return 'VSOL' . substr($snUpper, 8);
        }

        // VSOL with dummy prefix 12345...
        if (str_starts_with($snUpper, '12345') && strlen($snUpper) >= 12) {
            return 'VSOL' . substr($snUpper, -8);
        }

        return $sn;
    }

    /**
     * Clean and format MAC Address into uppercase XX:XX:XX:XX:XX:XX.
     */
    public static function normalizeMac($mac): ?string
    {
        if (is_array($mac)) {
            $mac = $mac['_value'] ?? ($mac[0] ?? null);
        }

        if (empty($mac) || !is_scalar($mac)) {
            return null;
        }

        $val = trim((string)$mac);
        if ($val === '' || $val === '00:00:00:00:00:00' || strtoupper($val) === 'FF:FF:FF:FF:FF:FF') {
            return null;
        }

        $hexOnly = preg_replace('/[^0-9A-Fa-f]/', '', $val);
        if (strlen($hexOnly) === 12) {
            return strtoupper(implode(':', str_split($hexOnly, 2)));
        }

        if (preg_match('/^([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})$/', $val)) {
            return strtoupper(str_replace('-', ':', $val));
        }

        return null;
    }

    /**
     * Extract MAC Address across Multi-Vendor TR-069 trees.
     */
    public static function parseMacAddress(array $flat, ?string $fallbackMac = null): ?string
    {
        $candidates = [
            'VirtualParameters.PonMac',
            'VirtualParameters.ponMac',
            'VirtualParameters.pppoeMac',
            'VirtualParameters.MacAddress',
            'VirtualParameters.macAddress',
            'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.PonMac',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_PonMac',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANIPConnection.1.MACAddress',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.MACAddress',
            'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1.MACAddress',
            'Device.Ethernet.Interface.1.MACAddress',
        ];

        foreach ($candidates as $cand) {
            if (isset($flat[$cand])) {
                $norm = self::normalizeMac($flat[$cand]);
                if ($norm) return $norm;
            }
        }

        // Wildcard search in flat parameters
        foreach ($flat as $k => $v) {
            if (str_contains($k, 'MACAddress') && !str_contains($k, 'Host') && is_scalar($v)) {
                $norm = self::normalizeMac((string)$v);
                if ($norm) return $norm;
            }
        }

        return self::normalizeMac($fallbackMac);
    }

    /**
     * Extract Vendor, Model, Hardware Version, and Software Version.
     */
    public static function parseDeviceIdentity(array $flat, array $deviceData = [], string $serialNumber = ''): array
    {
        $rawManufacturer = self::extractValue($flat, [
            'InternetGatewayDevice.DeviceInfo.Manufacturer',
            'Device.DeviceInfo.Manufacturer',
            'DeviceID.Manufacturer',
            '_deviceId._Manufacturer',
        ], $deviceData['_deviceId']['_Manufacturer'] ?? ($deviceData['DeviceID']['Manufacturer']['_value'] ?? null));

        $rawModel = self::extractValue($flat, [
            'InternetGatewayDevice.DeviceInfo.ModelName',
            'Device.DeviceInfo.ModelName',
            'InternetGatewayDevice.DeviceInfo.ProductClass',
            'Device.DeviceInfo.ProductClass',
            'DeviceID.ProductClass',
            'DeviceID.ModelName',
            '_deviceId._ProductClass',
        ], $deviceData['_deviceId']['_ProductClass'] ?? ($deviceData['DeviceID']['ProductClass']['_value'] ?? null));

        $softwareVersion = self::extractValue($flat, [
            'InternetGatewayDevice.DeviceInfo.SoftwareVersion',
            'Device.DeviceInfo.SoftwareVersion',
        ]);

        $hardwareVersion = self::extractValue($flat, [
            'InternetGatewayDevice.DeviceInfo.HardwareVersion',
            'Device.DeviceInfo.HardwareVersion',
        ]);

        $oui = $deviceData['_deviceId']['_OUI'] ?? ($deviceData['DeviceID']['OUI']['_value'] ?? self::extractValue($flat, [
            'InternetGatewayDevice.DeviceInfo.ManufacturerOUI',
            'Device.DeviceInfo.ManufacturerOUI',
            'DeviceID.OUI',
            '_deviceId._OUI',
        ]));

        // Vendor heuristic detection
        if (empty($serialNumber)) {
            $serialNumber = self::parseSerialNumber($flat, $deviceData['_deviceId']['_SerialNumber'] ?? '');
        }
        $vendor = 'Generic';
        $snUpper = strtoupper($serialNumber);
        $manUpper = strtoupper((string)$rawManufacturer);
        $modelUpper = strtoupper((string)$rawModel);

        if (
            str_starts_with($snUpper, 'ZTEG') || 
            str_starts_with($snUpper, 'ZICG') || 
            str_starts_with($snUpper, '5A544547') || 
            str_contains($manUpper, 'ZTE') || 
            str_contains($manUpper, 'ZICG') || 
            str_contains($modelUpper, 'F609') || 
            str_contains($modelUpper, 'F660') || 
            str_contains($modelUpper, 'F663') || 
            str_contains($modelUpper, 'F670') || 
            str_contains($modelUpper, 'F680') || 
            str_contains($modelUpper, 'ZXHN') || 
            str_starts_with(strtoupper((string)$oui), '28C01B')
        ) {
            $vendor = 'ZTE';
        } elseif (str_starts_with($snUpper, 'HWTC') || str_contains($manUpper, 'HUAWEI') || str_contains($modelUpper, 'HG8') || str_contains($modelUpper, 'EG8')) {
            $vendor = 'Huawei';
        } elseif (str_starts_with($snUpper, 'FHTT') || str_contains($manUpper, 'FIBERHOME') || str_contains($modelUpper, 'AN5506') || str_contains($modelUpper, 'HG680')) {
            $vendor = 'FiberHome';
        } elseif (str_starts_with($snUpper, 'VSOL') || str_contains($manUpper, 'VSOL') || str_contains($modelUpper, 'V280')) {
            $vendor = 'VSOL';
        } elseif (str_starts_with($snUpper, 'CDAT') || str_contains($manUpper, 'C-DATA') || str_contains($manUpper, 'CDATA')) {
            $vendor = 'C-Data';
        } else {
            // Check parameter keys for TR-069 vendor extension markers (e.g. X_ZTE-COM, X_HW, X_FH)
            foreach (array_keys($flat) as $key) {
                $keyUpper = strtoupper($key);
                if (str_contains($keyUpper, 'X_ZTE-COM') || str_contains($keyUpper, '_ZTE_') || str_contains($keyUpper, '.ZTE.')) {
                    $vendor = 'ZTE';
                    break;
                }
                if (str_contains($keyUpper, 'X_HW') || str_contains($keyUpper, 'X_HUAWEI')) {
                    $vendor = 'Huawei';
                    break;
                }
                if (str_contains($keyUpper, 'X_FH') || str_contains($keyUpper, 'X_FIBERHOME')) {
                    $vendor = 'FiberHome';
                    break;
                }
                if (str_contains($keyUpper, 'X_VSOL')) {
                    $vendor = 'VSOL';
                    break;
                }
                if (str_contains($keyUpper, 'X_CT-COM')) {
                    $vendor = 'ZTE';
                    break;
                }
            }
        }

        // Clean redundant vendor from model
        $modelClean = $rawModel;
        if ($modelClean) {
            $modelClean = trim(preg_replace('/^(ZTE|HUAWEI|FIBERHOME|VSOL|CDATA|EchoLife)\s+/i', '', $modelClean));
        }

        return [
            'vendor' => $vendor,
            'manufacturer' => $rawManufacturer ?: $vendor,
            'model' => $modelClean ?: ($rawModel ?: '-'),
            'raw_model' => $rawModel,
            'software_version' => $softwareVersion,
            'hardware_version' => $hardwareVersion,
            'oui' => $oui,
        ];
    }

    public static function parseModelName(array $params): string
    {
        $flat = self::flatten($params);
        $identity = self::parseDeviceIdentity($flat);
        return $identity['model'] !== '-' ? $identity['model'] : '';
    }

    public static function parseFirmwareVersion(array $params): string
    {
        $flat = self::flatten($params);
        $identity = self::parseDeviceIdentity($flat);
        return (string)($identity['software_version'] ?? '');
    }

    public static function detectVendor(array $params): string
    {
        $flat = self::flatten($params);
        $identity = self::parseDeviceIdentity($flat, $params);
        return strtolower($identity['vendor'] ?? 'generic');
    }

    /**
     * Extract PPPoE Credentials and Management IP vs PPPoE IP.
     */
    public static function parsePppoeAndIp(
        array $flat,
        ?string $connReqUrl = null,
        ?string $vendor = null,
        ?string $model = null,
        ?string $productClass = null
    ): array {
        $resolvedVendor = $vendor ?: self::detectVendor($flat);
        $resolvedModel = $model ?: self::parseModelName($flat);
        $pppoeMap = AcsParameterMapResolver::resolveCategory('pppoe', $resolvedVendor, $resolvedModel, $productClass);

        $pppoeCandidates = [
            'VirtualParameters.pppoeUsername',
            'VirtualParameters.pppoeUsername2',
            'VirtualParameters.pppUsername',
            'VirtualParameters.pppoe_username',
            'VirtualParameters.Username',
            'VirtualParameters.getpppoeuser',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Username',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1.Username',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.3.WANPPPConnection.1.Username',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.4.WANPPPConnection.1.Username',
            'Device.PPP.Interface.1.Username',
            'Device.PPP.Interface.2.Username',
        ];
        if (!empty($pppoeMap['username']['path'])) {
            array_unshift($pppoeCandidates, $pppoeMap['username']['path']);
        }

        $pppoeUser = self::extractValue($flat, $pppoeCandidates);
        if (!$pppoeUser) {
            // Wildcard search in flat parameters
            foreach ($flat as $k => $v) {
                if ((str_contains($k, 'WANPPPConnection') || str_contains($k, 'PPP.Interface')) && str_ends_with($k, 'Username') && is_scalar($v) && trim((string)$v) !== '') {
                    $pppoeUser = trim((string)$v);
                    break;
                }
            }
        }

        // Password candidates
        $passCandidates = [
            'VirtualParameters.pppoePassword',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Password',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1.Password',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.3.WANPPPConnection.1.Password',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.4.WANPPPConnection.1.Password',
            'Device.PPP.Interface.1.Password',
            'Device.PPP.Interface.2.Password',
        ];
        if (!empty($pppoeMap['password']['path'])) {
            array_unshift($passCandidates, $pppoeMap['password']['path']);
        }
        $pppoePass = self::extractValue($flat, $passCandidates);

        // TR-069 Management IP (from ConnectionRequestURL)
        $tr069Ip = null;
        if ($connReqUrl) {
            $parsedHost = parse_url($connReqUrl, PHP_URL_HOST);
            if ($parsedHost && $parsedHost !== '0.0.0.0' && filter_var($parsedHost, FILTER_VALIDATE_IP)) {
                $tr069Ip = $parsedHost;
            }
        }

        // PPPoE Client IP (scan ordered candidates then all WANPPPConnection.*.ExternalIPAddress instances)
        $ipCandidates = [
            'VirtualParameters.pppoeIP',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.ExternalIPAddress',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1.ExternalIPAddress',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.3.WANPPPConnection.1.ExternalIPAddress',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.4.WANPPPConnection.1.ExternalIPAddress',
        ];
        if (!empty($pppoeMap['ip_address']['path'])) {
            array_unshift($ipCandidates, $pppoeMap['ip_address']['path']);
        }
        $rawPppIp = null;
        foreach ($ipCandidates as $candPath) {
            $candVal = self::extractValue($flat, [$candPath]);
            if ($candVal && $candVal !== '0.0.0.0' && filter_var($candVal, FILTER_VALIDATE_IP)) {
                $rawPppIp = (string) $candVal;
                break;
            }
        }
        if (!$rawPppIp) {
            // Prioritaskan WANPPPConnection.*.ExternalIPAddress sebelum WANIPConnection.*.ExternalIPAddress
            foreach ($flat as $k => $v) {
                if (str_contains($k, 'WANPPPConnection') && str_ends_with($k, 'ExternalIPAddress') && is_scalar($v)) {
                    $trimmedIp = trim((string) $v);
                    if ($trimmedIp !== '' && $trimmedIp !== '0.0.0.0' && filter_var($trimmedIp, FILTER_VALIDATE_IP)) {
                        $rawPppIp = $trimmedIp;
                        break;
                    }
                }
            }
        }
        if (!$rawPppIp) {
            foreach ($flat as $k => $v) {
                if (str_ends_with($k, 'ExternalIPAddress') && is_scalar($v)) {
                    $trimmedIp = trim((string) $v);
                    if ($trimmedIp !== '' && $trimmedIp !== '0.0.0.0' && filter_var($trimmedIp, FILTER_VALIDATE_IP)) {
                        $rawPppIp = $trimmedIp;
                        break;
                    }
                }
            }
        }

        // Pada banyak ISP, ConnectionRequestURL memakai IP WAN PPPoE yang sama; jangan buang PPPoE IP jika ExternalIPAddress valid
        $pppoeIp = ($rawPppIp && $rawPppIp !== '0.0.0.0' && filter_var($rawPppIp, FILTER_VALIDATE_IP))
            ? $rawPppIp
            : null;

        return [
            'pppoe_username' => $pppoeUser,
            'pppoe_password' => $pppoePass,
            'pppoe_ip' => $pppoeIp,
            'tr069_ip' => $tr069Ip,
        ];
    }

    /**
     * Extract Multi-SSID Wi-Fi settings (SSID 1 / 2.4GHz & SSID 2 / 5GHz) and Wi-Fi security.
     */
    public static function parseWifi(
        array $flat,
        ?string $vendor = null,
        ?string $model = null,
        ?string $productClass = null
    ): array {
        $resolvedVendor = $vendor ?: self::detectVendor($flat);
        $resolvedModel = $model ?: self::parseModelName($flat);
        $wifiMap = AcsParameterMapResolver::resolveCategory('wifi', $resolvedVendor, $resolvedModel, $productClass);

        $ssidCandidates = [
            'VirtualParameters.SSID',
            'VirtualParameters.WlanSSID',
            'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID',
            'Device.WiFi.SSID.1.SSID',
        ];
        if (!empty($wifiMap['ssid']['path']) && ($wifiMap['ssid']['source'] ?? '') === 'db') {
            array_unshift($ssidCandidates, AcsParameterMapResolver::formatIndexedPath($wifiMap['ssid']['path'], 1, !empty($wifiMap['ssid']['wlan_indexed'])));
        }

        $ssid1 = self::extractValue($flat, $ssidCandidates);
        if (!$ssid1) {
            foreach ($flat as $k => $v) {
                if (str_contains($k, 'WLANConfiguration.1.SSID') && is_scalar($v) && trim((string)$v) !== '') {
                    $ssid1 = trim((string)$v);
                    break;
                }
            }
        }

        $ssid2 = self::extractValue($flat, [
            'InternetGatewayDevice.LANDevice.1.WLANConfiguration.5.SSID',
            'InternetGatewayDevice.LANDevice.1.WLANConfiguration.2.SSID',
            'Device.WiFi.SSID.2.SSID',
        ]);
        if (!$ssid2) {
            foreach ($flat as $k => $v) {
                if ((str_contains($k, 'WLANConfiguration.5.SSID') || str_contains($k, 'WLANConfiguration.2.SSID')) && is_scalar($v) && trim((string)$v) !== '') {
                    $ssid2 = trim((string)$v);
                    break;
                }
            }
        }

        // Wi-Fi Passwords (KeyPassphrase / PreSharedKey / Vendor Keys)
        $wifiPassCandidates = [
            'VirtualParameters.wlanPassword',
            'VirtualParameters.wifiPassword',
            'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.PreSharedKey.1.KeyPassphrase',
            'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.KeyPassphrase',
            'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.X_ZTE-COM_WPAKey',
            'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.X_HW_KeyPassphrase',
            'Device.WiFi.AccessPoint.1.Security.KeyPassphrase',
        ];
        if (!empty($wifiMap['password']['path']) && ($wifiMap['password']['source'] ?? '') === 'db') {
            array_unshift($wifiPassCandidates, AcsParameterMapResolver::formatIndexedPath($wifiMap['password']['path'], 1, !empty($wifiMap['password']['wlan_indexed'])));
        }
        $wlanPass1 = self::extractValue($flat, $wifiPassCandidates);

        return [
            'ssid_1' => $ssid1,
            'ssid_2' => $ssid2,
            'wifi_password_1' => $wlanPass1,
        ];
    }

    /**
     * Unified Multi-SSID and Radio Resolution Engine (Phase 2.2).
     * Eliminates fictitious SSIDs, groups accurately into 2.4GHz, 5GHz, and Unknown,
     * provides sequential display index while preserving original TR-069 instance and exact write paths.
     */
    public static function parseWifiDetailed(array $params, array|\App\Models\ISP\Onu|null $flat = [], ?\App\Models\ISP\Onu $onu = null): array
    {
        if ($flat instanceof \App\Models\ISP\Onu) {
            $onu = $flat;
            $flat = [];
        }
        if (empty($flat)) {
            $flat = self::flatten($params);
        }

        $allWlans = [];

        // 1. Scan TR-098 LANDevice.*.WLANConfiguration.*
        $lanDevices = $params['InternetGatewayDevice']['LANDevice'] ?? [];
        if (is_array($lanDevices)) {
            foreach ($lanDevices as $ldIdx => $ldNode) {
                if (!is_numeric($ldIdx) || !is_array($ldNode)) continue;
                $wlanConfigs = $ldNode['WLANConfiguration'] ?? [];
                if (!is_array($wlanConfigs)) continue;

                foreach ($wlanConfigs as $wIdx => $wNode) {
                    if (!is_numeric($wIdx) || !is_array($wNode)) continue;

                    $prefix = "InternetGatewayDevice.LANDevice.{$ldIdx}.WLANConfiguration.{$wIdx}";

                    $rawSsid = $wNode['SSID']['_value'] 
                        ?? (is_scalar($wNode['SSID'] ?? null) ? $wNode['SSID'] : ($flat["{$prefix}.SSID"] ?? null));
                    $ssid = is_scalar($rawSsid) ? trim((string)$rawSsid) : '';

                    $rawBssid = $wNode['BSSID']['_value'] 
                        ?? (is_scalar($wNode['BSSID'] ?? null) ? $wNode['BSSID'] : ($flat["{$prefix}.BSSID"] ?? null));
                    $bssid = self::normalizeMac($rawBssid);

                    $defaultEnable = ((int) $wIdx === 1 && (int) $ldIdx === 1);
                    $rawEnable = $wNode['Enable']['_value'] 
                        ?? (is_scalar($wNode['Enable'] ?? null) ? $wNode['Enable'] : ($flat["{$prefix}.Enable"] ?? $defaultEnable));
                    $parsedEnable = filter_var($rawEnable, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    $enable = $parsedEnable !== null ? $parsedEnable : (bool) $rawEnable;

                    // Retain all physical/virtual WLAN instances reported by hardware
                    $rawSsidAdv = $wNode['SSIDAdvertisementEnabled']['_value'] 
                        ?? (is_scalar($wNode['SSIDAdvertisementEnabled'] ?? null) ? $wNode['SSIDAdvertisementEnabled'] : ($flat["{$prefix}.SSIDAdvertisementEnabled"] ?? true));
                    $parsedAdv = filter_var($rawSsidAdv, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    $ssidAdvBool = $parsedAdv !== null ? $parsedAdv : (bool) $rawSsidAdv;
                    $hidden = !$ssidAdvBool;

                    $channel = $wNode['Channel']['_value'] 
                        ?? $wNode['Channel'] 
                        ?? ($flat["{$prefix}.Channel"] ?? null);
                    $channelInt = ($channel !== null && is_numeric($channel)) ? (int)$channel : null;

                    $standard = (string) (
                        $wNode['Standard']['_value'] 
                        ?? $wNode['Standard'] 
                        ?? ($flat["{$prefix}.Standard"] ?? '')
                    );

                    // Band detection hints
                    $freqBand = $wNode['OperatingFrequencyBand']['_value'] 
                        ?? ($flat["{$prefix}.OperatingFrequencyBand"] ?? null);
                    $zteRfBand = $wNode['X_ZTE-COM_RFBand']['_value'] 
                        ?? ($flat["{$prefix}.X_ZTE-COM_RFBand"] ?? null);
                    $hwRfBand = $wNode['X_HW_RFBand']['_value'] 
                        ?? ($flat["{$prefix}.X_HW_RFBand"] ?? null);
                    $fhBand = $wNode['X_FH_Band']['_value'] 
                        ?? ($flat["{$prefix}.X_FH_Band"] ?? null);

                    $band = 'Unknown';
                    $bandHint = strtolower(implode(' ', array_filter([$freqBand, $zteRfBand, $hwRfBand, $fhBand])));

                    if (str_contains($bandHint, '5g') || str_contains($bandHint, '5ghz')) {
                        $band = '5GHz';
                    } elseif (str_contains($bandHint, '2.4g') || str_contains($bandHint, '2.4ghz')) {
                        $band = '2.4GHz';
                    } elseif ($channelInt !== null) {
                        if ($channelInt >= 1 && $channelInt <= 14) {
                            $band = '2.4GHz';
                        } elseif ($channelInt >= 36 && $channelInt <= 165) {
                            $band = '5GHz';
                        }
                    } elseif (stripos($standard, 'ac') !== false || stripos($standard, 'ax') !== false || stripos($standard, '11a') !== false) {
                        $band = '5GHz';
                    } elseif (stripos($standard, '11b') !== false || stripos($standard, '11g') !== false) {
                        $band = '2.4GHz';
                    } elseif ((int)$wIdx >= 5) {
                        // Conventional dual-band ZTE / FiberHome mapping
                        $band = '5GHz';
                    } elseif ((int)$wIdx <= 4) {
                        $band = '2.4GHz';
                    }

                    // Security & Passwords
                    $beacon = $wNode['BeaconType']['_value'] ?? ($flat["{$prefix}.BeaconType"] ?? null);
                    $basicEnc = $wNode['BasicEncryptionModes']['_value'] ?? ($flat["{$prefix}.BasicEncryptionModes"] ?? null);
                    $authMode = $wNode['IEEE80211iAuthenticationMode']['_value'] ?? ($flat["{$prefix}.IEEE80211iAuthenticationMode"] ?? null);
                    // SSOT kanonik: OPEN | WPA | WPA2 | WPA_WPA2 (dipakai konsisten oleh Web & Mobile)
                    $beaconNorm = strtolower(trim((string) $beacon));
                    $secMode = 'WPA_WPA2';
                    if (
                        $beacon === 'Basic'
                        || $beaconNorm === 'none'
                        || ($beacon === null && strcasecmp((string) $basicEnc, 'None') === 0)
                    ) {
                        $secMode = 'OPEN';
                    } elseif ($beaconNorm === '11i') {
                        $secMode = 'WPA2';
                    } elseif ($beaconNorm === 'wpa') {
                        $secMode = 'WPA';
                    } elseif ($beaconNorm === 'wpaand11i') {
                        $secMode = 'WPA_WPA2';
                    } elseif ($authMode === 'PSKAuthentication') {
                        $secMode = 'WPA2';
                    }

                    // Passphrase resolution (TR-098 standard PreSharedKey.1.KeyPassphrase default for Huawei/FiberHome compatibility)
                    $passPath = "{$prefix}.PreSharedKey.1.KeyPassphrase";
                    $rawPass = $wNode['PreSharedKey']['1']['KeyPassphrase']['_value']
                        ?? (is_scalar($wNode['PreSharedKey']['1']['KeyPassphrase'] ?? null) ? $wNode['PreSharedKey']['1']['KeyPassphrase'] : null)
                        ?? $wNode['PreSharedKey']['1']['PreSharedKey']['_value']
                        ?? (is_scalar($wNode['PreSharedKey']['1']['PreSharedKey'] ?? null) ? $wNode['PreSharedKey']['1']['PreSharedKey'] : null)
                        ?? $wNode['KeyPassphrase']['_value']
                        ?? (is_scalar($wNode['KeyPassphrase'] ?? null) ? $wNode['KeyPassphrase'] : null)
                        ?? $wNode['X_ZTE-COM_WPAKey']['_value']
                        ?? (is_scalar($wNode['X_ZTE-COM_WPAKey'] ?? null) ? $wNode['X_ZTE-COM_WPAKey'] : null)
                        ?? $wNode['X_HW_KeyPassphrase']['_value']
                        ?? (is_scalar($wNode['X_HW_KeyPassphrase'] ?? null) ? $wNode['X_HW_KeyPassphrase'] : null)
                        ?? ($flat["{$prefix}.PreSharedKey.1.KeyPassphrase"] ?? null)
                        ?? ($flat["{$prefix}.PreSharedKey.1.PreSharedKey"] ?? null)
                        ?? ($flat["{$prefix}.KeyPassphrase"] ?? null)
                        ?? ($flat["{$prefix}.X_ZTE-COM_WPAKey"] ?? null)
                        ?? ($flat["{$prefix}.X_HW_KeyPassphrase"] ?? null);

                    if (isset($wNode['PreSharedKey']['1']['KeyPassphrase']) || array_key_exists("{$prefix}.PreSharedKey.1.KeyPassphrase", $flat)) {
                        $passPath = "{$prefix}.PreSharedKey.1.KeyPassphrase";
                    } elseif (isset($wNode['PreSharedKey']['1']['PreSharedKey']) || array_key_exists("{$prefix}.PreSharedKey.1.PreSharedKey", $flat)) {
                        $passPath = "{$prefix}.PreSharedKey.1.PreSharedKey";
                    } elseif (isset($wNode['KeyPassphrase']) || array_key_exists("{$prefix}.KeyPassphrase", $flat)) {
                        $passPath = "{$prefix}.KeyPassphrase";
                    } elseif (isset($wNode['X_ZTE-COM_WPAKey']) || array_key_exists("{$prefix}.X_ZTE-COM_WPAKey", $flat)) {
                        $passPath = "{$prefix}.X_ZTE-COM_WPAKey";
                    } elseif (isset($wNode['X_HW_KeyPassphrase']) || array_key_exists("{$prefix}.X_HW_KeyPassphrase", $flat)) {
                        $passPath = "{$prefix}.X_HW_KeyPassphrase";
                    }

                    $cleanPass = (is_scalar($rawPass) && $rawPass !== '******' && $rawPass !== '') ? (string)$rawPass : null;

                    $is5GLan = (int)$ldIdx > 1 || (int)$wIdx >= 5 || str_contains($band, '5');
                    $globalIndex = ($is5GLan && (int)$wIdx < 5) ? (int)$wIdx + 4 : (int)$wIdx;
                    $bandLabel = $band !== 'Unknown' ? $band : ($is5GLan ? '5GHz' : '2.4GHz');

                    $allWlans[] = [
                        'index' => $globalIndex,
                        'instance' => $globalIndex,
                        'display_index' => $globalIndex,
                        'raw_index' => (int)$wIdx,
                        'lan_device_index' => (int)$ldIdx,
                        'label' => "SSID {$globalIndex} ({$bandLabel})",
                        'band' => $bandLabel,
                        'ssid' => (string)$ssid,
                        'bssid' => $bssid,
                        'enabled' => $enable,
                        'is_enabled' => $enable,
                        'hidden' => $hidden,
                        'is_hidden' => $hidden,
                        'channel' => $channelInt ?: ($channel ?: 'Auto'),
                        'standard' => $standard ?: 'Auto',
                        'security_mode' => $secMode,
                        'password' => $cleanPass,
                        'has_password' => !empty($cleanPass),
                        'password_masked' => !empty($cleanPass) ? '••••••••' : '-',
                        'full_path' => $prefix,
                        'prefix' => $prefix,
                        'ssid_path' => "{$prefix}.SSID",
                        'password_path' => $passPath,
                        'enable_path' => "{$prefix}.Enable",
                        'hide_path' => "{$prefix}.SSIDAdvertisementEnabled",
                        'channel_path' => "{$prefix}.Channel",
                        'beacon_path' => "{$prefix}.BeaconType",
                        'writable' => true,
                    ];
                }
            }
        }

        // 2. Scan TR-181 Device.WiFi.SSID.* if TR-098 found no SSIDs
        if (empty($allWlans)) {
            $tr181Ssids = $params['Device']['WiFi']['SSID'] ?? [];
            if (is_array($tr181Ssids)) {
                foreach ($tr181Ssids as $sIdx => $sNode) {
                    if (!is_numeric($sIdx) || !is_array($sNode)) continue;
                    $prefix = "Device.WiFi.SSID.{$sIdx}";
                    $rawSsid = $sNode['SSID']['_value'] ?? (is_scalar($sNode['SSID'] ?? null) ? $sNode['SSID'] : ($flat["{$prefix}.SSID"] ?? null));
                    $ssid = is_scalar($rawSsid) ? trim((string)$rawSsid) : '';

                    $rawBssid = $sNode['BSSID']['_value'] ?? (is_scalar($sNode['BSSID'] ?? null) ? $sNode['BSSID'] : ($flat["{$prefix}.BSSID"] ?? null));
                    $bssid = self::normalizeMac($rawBssid);
                    $rawEnable = $sNode['Enable']['_value'] ?? (is_scalar($sNode['Enable'] ?? null) ? $sNode['Enable'] : ((int) $sIdx === 1));
                    $parsedEnable = filter_var($rawEnable, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    $enable = $parsedEnable !== null ? $parsedEnable : (bool) $rawEnable;
                    $lowerLayers = (string) ($sNode['LowerLayers']['_value'] ?? '');

                    $band = 'Unknown';
                    if (str_contains($lowerLayers, 'Radio.2') || (int)$sIdx >= 2) {
                        $band = '5GHz';
                    } elseif (str_contains($lowerLayers, 'Radio.1') || (int)$sIdx === 1) {
                        $band = '2.4GHz';
                    }

                    $apPrefix = "Device.WiFi.AccessPoint.{$sIdx}";
                    $passPath = "{$apPrefix}.Security.KeyPassphrase";
                    $rawPass = $params['Device']['WiFi']['AccessPoint'][$sIdx]['Security']['KeyPassphrase']['_value']
                        ?? ($flat["{$passPath}"] ?? null);
                    $cleanPass = (is_scalar($rawPass) && $rawPass !== '******' && $rawPass !== '') ? (string)$rawPass : null;

                    $allWlans[] = [
                        'index' => (int)$sIdx,
                        'instance' => (int)$sIdx,
                        'display_index' => (int)$sIdx,
                        'label' => "SSID {$sIdx} ({$band})",
                        'band' => $band,
                        'ssid' => (string)$ssid,
                        'bssid' => $bssid,
                        'enabled' => $enable,
                        'is_enabled' => $enable,
                        'hidden' => false,
                        'is_hidden' => false,
                        'channel' => 'Auto',
                        'standard' => 'Auto',
                        'security_mode' => 'WPA2',
                        'password' => $cleanPass,
                        'has_password' => !empty($cleanPass),
                        'password_masked' => !empty($cleanPass) ? '••••••••' : '-',
                        'full_path' => $prefix,
                        'prefix' => $prefix,
                        'ssid_path' => "{$prefix}.SSID",
                        'password_path' => $passPath,
                        'enable_path' => "{$prefix}.Enable",
                        'hide_path' => "{$apPrefix}.SSIDAdvertisementEnabled",
                        'channel_path' => "Device.WiFi.Radio.1.Channel",
                        'beacon_path' => "{$apPrefix}.Security.ModeEnabled",
                        'writable' => true,
                    ];
                }
            }
        }

        // Fallback to local ONU record if device parameters not yet fetched or empty
        if (empty($allWlans) && $onu && !empty($onu->wifi_ssid)) {
            $allWlans[] = [
                'index' => 1,
                'instance' => 1,
                'label' => 'SSID 1 (2.4GHz)',
                'band' => '2.4GHz',
                'ssid' => (string) $onu->wifi_ssid,
                'bssid' => self::normalizeMac($onu->mac_address),
                'enabled' => true,
                'is_enabled' => true,
                'hidden' => false,
                'is_hidden' => false,
                'channel' => 'Auto',
                'standard' => '802.11b/g/n',
                'security_mode' => !empty($onu->wifi_password) ? 'WPA2' : 'OPEN',
                'password' => $onu->wifi_password,
                'has_password' => !empty($onu->wifi_password),
                'password_masked' => !empty($onu->wifi_password) ? '••••••••' : '-',
                'full_path' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1',
                'ssid_path' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID',
                'password_path' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.PreSharedKey.1.KeyPassphrase',
                'enable_path' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.Enable',
                'hide_path' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSIDAdvertisementEnabled',
                'channel_path' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.Channel',
                'beacon_path' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.BeaconType',
                'writable' => true,
            ];
        }

        // Group into 2.4GHz, 5GHz, Unknown and assign sequential display_index
        $wifi24 = [];
        $wifi5 = [];
        $wifiUnknown = [];

        foreach ($allWlans as $w) {
            if ($w['band'] === '2.4GHz') {
                $w['display_index'] = count($wifi24) + 1;
                $wifi24[] = $w;
            } elseif ($w['band'] === '5GHz') {
                $w['display_index'] = count($wifi5) + 1;
                $wifi5[] = $w;
            } else {
                $w['display_index'] = count($wifiUnknown) + 1;
                $wifiUnknown[] = $w;
            }
        }

        $supportedBands = [];
        if (count($wifi24) > 0) $supportedBands[] = '2.4GHz';
        if (count($wifi5) > 0) $supportedBands[] = '5GHz';
        if (count($wifiUnknown) > 0) $supportedBands[] = 'Unknown';

        return [
            'wifi_24ghz' => $wifi24,
            'wifi_5ghz' => $wifi5,
            'wifi_unknown' => $wifiUnknown,
            'band_24_ssids' => $wifi24,
            'band_5_ssids' => $wifi5,
            'unknown_band_ssids' => $wifiUnknown,
            'all_ssids' => array_merge($wifi24, $wifi5, $wifiUnknown),
            'total_ssids' => count($allWlans),
            'total_ssids_count' => count($allWlans),
            'bands_supported' => $supportedBands,
            'has_24ghz' => count($wifi24) > 0,
            'has_5ghz' => count($wifi5) > 0,
        ];
    }

    /**
     * Format seconds into human-readable uptime string (e.g. 2d 5h 32m).
     */
    public static function formatUptime(?int $seconds): string
    {
        if ($seconds === null || $seconds < 0) {
            return 'Tidak Didukung';
        }

        $days = intdiv($seconds, 86400);
        $rem = $seconds % 86400;
        $hours = intdiv($rem, 3600);
        $rem %= 3600;
        $minutes = intdiv($rem, 60);
        $secs = $rem % 60;

        $parts = [];
        if ($days > 0) $parts[] = "{$days}h";
        if ($hours > 0 || $days > 0) $parts[] = "{$hours}j";
        if ($minutes > 0 || $hours > 0 || $days > 0) $parts[] = "{$minutes}m";
        $parts[] = "{$secs}d";

        return implode(' ', $parts);
    }

    /**
     * Extract full Hardware Monitoring & Diagnostics telemetry across Multi-Vendor TR-069 & TR-181 trees.
     * Supports ZTE, Huawei, FiberHome, VSOL, C-Data, etc.
     */
    public static function parseHardwareMetrics(array $flat, ?ACSDevice $device = null): array
    {
        // 1. CPU Usage
        $cpuCandidates = [
            'VirtualParameters.cpuUsage',
            'VirtualParameters.CpuUsed',
            'VirtualParameters.cpuused',
            'VirtualParameters.cpu',
            'VirtualParameters.cpu_usage',
            'VirtualParameters.CPU',
            'VirtualParameters.CPUUsage',
            'InternetGatewayDevice.DeviceInfo.X_ZTE-COM_CpuUsed',
            'InternetGatewayDevice.DeviceInfo.X_ZTE-COM_CPUUsage',
            'InternetGatewayDevice.DeviceInfo.ProcessStatus.CPUUsage',
            'Device.DeviceInfo.ProcessStatus.CPUUsage',
            'InternetGatewayDevice.DeviceInfo.X_HW_CPUUsage',
            'InternetGatewayDevice.DeviceInfo.X_FH_CPUUsage',
            'InternetGatewayDevice.DeviceInfo.X_CMCC_CPUUsage',
            'InternetGatewayDevice.DeviceInfo.X_CT-COM_CPUUsage',
        ];
        $rawCpu = self::extractValue($flat, $cpuCandidates, $device?->cpu !== null ? (string)$device->cpu : null);

        $cpuValue = null;
        $cpuDisplay = 'Tidak Didukung';
        $cpuStatus = 'unsupported';

        if ($rawCpu !== null && trim((string)$rawCpu) !== '') {
            $cleanedCpu = trim(str_replace('%', '', (string)$rawCpu));
            if (is_numeric($cleanedCpu)) {
                $cpuValue = round((float)$cleanedCpu, 1);
                $cpuDisplay = $cpuValue . '%';
                $cpuStatus = 'supported';
            }
        }

        // 2. CPU / System Temperature
        $tempCandidates = [
            'VirtualParameters.cpuTemperature',
            'VirtualParameters.gettemp',
            'VirtualParameters.getTemp',
            'VirtualParameters.GetTemp',
            'VirtualParameters.temperature',
            'VirtualParameters.suhu',
            'InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.TransceiverTemperature',
            'InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.TransceiverTemperature',
            'InternetGatewayDevice.DeviceInfo.X_ZTE-COM_Temperature',
            'InternetGatewayDevice.DeviceInfo.X_HW_Temperature',
            'InternetGatewayDevice.DeviceInfo.X_FH_Temperature',
            'InternetGatewayDevice.DeviceInfo.Temperature',
            'Device.DeviceInfo.Temperature',
            'InternetGatewayDevice.DeviceInfo.TemperatureStatus.TemperatureSensor.1.Value',
            'Device.DeviceInfo.TemperatureStatus.TemperatureSensor.1.Value',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_TransceiverTemperature',
            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.TransceiverTemperature',
            'Device.Optical.1.Transceiver.Temperature',
            'VirtualParameters.opticalTemperature',
        ];
        $rawTemp = self::extractValue($flat, $tempCandidates, $device?->temperature !== null ? (string)$device->temperature : null);

        $tempValue = null;
        $tempDisplay = 'Tidak Didukung';
        $tempStatus = 'unsupported';

        if ($rawTemp !== null && trim((string)$rawTemp) !== '') {
            $cleanedTemp = trim(str_ireplace(['°c', 'c'], '', (string)$rawTemp));
            if (is_numeric($cleanedTemp)) {
                $t = (float)$cleanedTemp;
                if ($t != 0.0) {
                    $normTemp = (abs($t) > 1000) ? round($t / 1000.0, 1) : ((abs($t) > 100) ? round($t / 10.0, 1) : round($t, 1));
                    $tempValue = $normTemp;
                    $tempDisplay = $normTemp . ' °C';
                    $tempStatus = 'supported';
                }
            }
        }

        // 3. RAM Total, Free, and Usage Percentage
        $ramUsageCandidates = [
            'VirtualParameters.ramUsage',
            'VirtualParameters.MemUsed',
            'VirtualParameters.memused',
            'VirtualParameters.ram',
            'VirtualParameters.ram_usage',
            'VirtualParameters.RAM',
            'VirtualParameters.MemoryUsage',
            'InternetGatewayDevice.DeviceInfo.X_ZTE-COM_MemUsed',
            'InternetGatewayDevice.DeviceInfo.X_ZTE-COM_MemoryUsage',
            'InternetGatewayDevice.DeviceInfo.X_HW_MemoryUsage',
            'InternetGatewayDevice.DeviceInfo.X_FH_MemoryUsage',
            'InternetGatewayDevice.DeviceInfo.X_CMCC_MemoryUsage',
        ];
        $rawRamUsage = self::extractValue($flat, $ramUsageCandidates, $device?->memory !== null ? (string)$device->memory : null);

        $memTotalRaw = self::extractValue($flat, [
            'InternetGatewayDevice.DeviceInfo.MemoryStatus.Total',
            'Device.DeviceInfo.MemoryStatus.Total',
            'InternetGatewayDevice.DeviceInfo.X_ZTE-COM_MemTotal',
            'InternetGatewayDevice.DeviceInfo.X_HW_MemoryTotal',
            'InternetGatewayDevice.DeviceInfo.X_FH_MemoryTotal',
        ]);
        $memFreeRaw = self::extractValue($flat, [
            'InternetGatewayDevice.DeviceInfo.MemoryStatus.Free',
            'Device.DeviceInfo.MemoryStatus.Free',
            'InternetGatewayDevice.DeviceInfo.X_ZTE-COM_MemFree',
            'InternetGatewayDevice.DeviceInfo.X_HW_MemoryFree',
            'InternetGatewayDevice.DeviceInfo.X_FH_MemoryFree',
        ]);

        $ramTotalBytes = null;
        $ramFreeBytes = null;
        $ramTotalDisplay = null;
        $ramFreeDisplay = null;
        $ramPct = null;
        $ramDisplay = 'Tidak Didukung';
        $ramStatus = 'unsupported';

        if ($memTotalRaw !== null && is_numeric($memTotalRaw) && (float)$memTotalRaw > 0) {
            $tot = (float)$memTotalRaw;
            // Convert to MB if reported in KB or Bytes
            if ($tot > 1048576) {
                // Bytes
                $ramTotalBytes = $tot;
                $ramTotalDisplay = round($tot / (1024 * 1024), 0) . ' MB';
            } elseif ($tot > 1024) {
                // KB
                $ramTotalBytes = $tot * 1024;
                $ramTotalDisplay = round($tot / 1024, 0) . ' MB';
            } else {
                // Direct MB
                $ramTotalBytes = $tot * 1024 * 1024;
                $ramTotalDisplay = round($tot, 0) . ' MB';
            }

            if ($memFreeRaw !== null && is_numeric($memFreeRaw)) {
                $fre = (float)$memFreeRaw;
                if ($fre > 1048576) {
                    $ramFreeBytes = $fre;
                    $ramFreeDisplay = round($fre / (1024 * 1024), 0) . ' MB';
                } elseif ($fre > 1024) {
                    $ramFreeBytes = $fre * 1024;
                    $ramFreeDisplay = round($fre / 1024, 0) . ' MB';
                } else {
                    $ramFreeBytes = $fre * 1024 * 1024;
                    $ramFreeDisplay = round($fre, 0) . ' MB';
                }

                if ($ramTotalBytes > 0 && $ramFreeBytes !== null) {
                    $used = $ramTotalBytes - $ramFreeBytes;
                    $ramPct = round(($used / $ramTotalBytes) * 100, 1);
                    $ramDisplay = $ramPct . '%';
                    $ramStatus = 'supported';
                }
            }
        }

        // Direct usage percentage fallback
        if ($ramPct === null && $rawRamUsage !== null && trim((string)$rawRamUsage) !== '') {
            $cleanRam = trim(str_replace('%', '', (string)$rawRamUsage));
            if (is_numeric($cleanRam)) {
                $ramPct = round((float)$cleanRam, 1);
                $ramDisplay = $ramPct . '%';
                $ramStatus = 'supported';
            }
        }

        // 4. Flash Storage Total / Free
        $flashTotalRaw = self::extractValue($flat, [
            'InternetGatewayDevice.DeviceInfo.X_ZTE-COM_FlashTotal',
            'InternetGatewayDevice.DeviceInfo.X_HW_FlashTotal',
            'InternetGatewayDevice.DeviceInfo.X_FH_FlashTotal',
            'InternetGatewayDevice.DeviceInfo.FlashTotal',
            'Device.DeviceInfo.FlashTotal',
            'Device.DeviceInfo.VendorConfigFile.1.Size',
        ]);
        $flashFreeRaw = self::extractValue($flat, [
            'InternetGatewayDevice.DeviceInfo.X_ZTE-COM_FlashFree',
            'InternetGatewayDevice.DeviceInfo.X_HW_FlashFree',
            'InternetGatewayDevice.DeviceInfo.X_FH_FlashFree',
            'InternetGatewayDevice.DeviceInfo.FlashFree',
            'Device.DeviceInfo.FlashFree',
        ]);

        $flashTotalDisplay = null;
        $flashFreeDisplay = null;
        $flashStatus = 'unsupported';
        if ($flashTotalRaw !== null && is_numeric($flashTotalRaw) && (float)$flashTotalRaw > 0) {
            $fTot = (float)$flashTotalRaw;
            $flashTotalDisplay = ($fTot > 1048576) ? round($fTot / (1024 * 1024), 0) . ' MB' : (($fTot > 1024) ? round($fTot / 1024, 0) . ' MB' : round($fTot, 0) . ' MB');
            $flashStatus = 'supported';
            if ($flashFreeRaw !== null && is_numeric($flashFreeRaw)) {
                $fFre = (float)$flashFreeRaw;
                $flashFreeDisplay = ($fFre > 1048576) ? round($fFre / (1024 * 1024), 0) . ' MB' : (($fFre > 1024) ? round($fFre / 1024, 0) . ' MB' : round($fFre, 0) . ' MB');
            }
        }

        // 5. Uptime
        $uptimeCandidates = [
            'VirtualParameters.deviceUptime',
            'VirtualParameters.uptime',
            'InternetGatewayDevice.DeviceInfo.UpTime',
            'InternetGatewayDevice.DeviceInfo.X_ZTE-COM_UpTime',
            'Device.DeviceInfo.UpTime',
        ];
        $rawUptime = self::extractValue($flat, $uptimeCandidates, $device?->uptime !== null ? (string)$device->uptime : null);

        $uptimeSeconds = null;
        $uptimeDisplay = 'Tidak Didukung';
        $uptimeStatus = 'unsupported';

        if ($rawUptime !== null && is_numeric($rawUptime)) {
            $uptimeSeconds = (int)$rawUptime;
            $uptimeDisplay = self::formatUptime($uptimeSeconds);
            $uptimeStatus = 'supported';
        }

        // 6. Identity & Versions
        $identity = self::parseDeviceIdentity($flat, [], $device?->serial_number ?? '');

        return [
            'cpu_usage' => $cpuValue,
            'cpu_usage_display' => $cpuDisplay,
            'cpu_status' => $cpuStatus,

            'temperature' => $tempValue,
            'temperature_display' => $tempDisplay,
            'temperature_status' => $tempStatus,

            'ram_usage' => $ramPct,
            'ram_usage_display' => $ramDisplay,
            'ram_total_display' => $ramTotalDisplay,
            'ram_free_display' => $ramFreeDisplay,
            'ram_status' => $ramStatus,

            'flash_total_display' => $flashTotalDisplay,
            'flash_free_display' => $flashFreeDisplay,
            'flash_status' => $flashStatus,

            'uptime_seconds' => $uptimeSeconds,
            'uptime_display' => $uptimeDisplay,
            'uptime_status' => $uptimeStatus,

            'hardware_version' => $identity['hardware_version'] ?? ($device?->hardware_version ?: 'Tidak Tersedia'),
            'software_version' => $identity['software_version'] ?? ($device?->software_version ?: ($device?->firmware_version ?: 'Tidak Tersedia')),
            'manufacturer' => $identity['manufacturer'] ?? ($device?->manufacturer ?: 'Generic'),
            'product_class' => $identity['model'] ?? ($device?->product_class ?: 'ONT/ONU'),
            'vendor' => $identity['vendor'] ?? 'Generic',
        ];
    }

    /**
     * Unified Dynamic WAN Discovery Parser across TR-098 and TR-181 data models.
     * Extracts PPPoE, IP Routed, Bridge, DHCP/Static, VLAN, NAT, LAN binding, and writable flags.
     * Supports Desired vs Actual state comparison to flag configuration drift.
     */
    public static function parseWanTree(array $params, string $vendor = 'generic', $desiredState = null): array
    {
        $wans = [];

        // 1. Discover ZTE port binding table if available
        $zteBindings = [];
        if (isset($params['InternetGatewayDevice']['X_ZTE-COM_PortBinding']) && is_array($params['InternetGatewayDevice']['X_ZTE-COM_PortBinding'])) {
            foreach ($params['InternetGatewayDevice']['X_ZTE-COM_PortBinding'] as $key => $bindingNode) {
                if ($key === '_object' || !is_array($bindingNode)) continue;
                $wanIf = $bindingNode['WANInterface']['_value'] ?? '';
                $lanIf = $bindingNode['LANInterface']['_value'] ?? '';
                if ($wanIf && $lanIf) {
                    $zteBindings[$wanIf] = $lanIf;
                }
            }
        }

        // 2. TR-098: InternetGatewayDevice.WANDevice.*
        $wanDevices = $params['InternetGatewayDevice']['WANDevice'] ?? [];
        if (is_array($wanDevices)) {
            foreach ($wanDevices as $wdIndex => $wdNode) {
                if (!is_numeric($wdIndex) || !is_array($wdNode)) continue;

                $connDevices = $wdNode['WANConnectionDevice'] ?? [];
                if (!is_array($connDevices)) continue;

                foreach ($connDevices as $cdIndex => $cdNode) {
                    if (!is_numeric($cdIndex) || !is_array($cdNode)) continue;

                    $parentVlan = $cdNode['X_FH_WANGponLinkConfig']['VLANIDMark']['_value'] ??
                                  $cdNode['X_FH_WANGponLinkConfig']['VLANID']['_value'] ??
                                  $cdNode['WANEthernetLinkConfig']['X_HW_VLAN']['_value'] ??
                                  $cdNode['WANEthernetLinkConfig']['VLANIDMark']['_value'] ??
                                  $cdNode['WANEthernetLinkConfig']['VLANID']['_value'] ??
                                  $cdNode['WANEthernetLinkConfig']['X_CT-COM_VLANIDMark']['_value'] ??
                                  $cdNode['X_FH_VLANID']['_value'] ??
                                  $cdNode['X_ZTE-COM_VLANID']['_value'] ??
                                  $cdNode['X_ZTE-COM_VLANIDMark']['_value'] ??
                                  $cdNode['X_CT-COM_VLANIDMark']['_value'] ??
                                  $cdNode['X_CT-COM_VLANID']['_value'] ??
                                  $cdNode['X_CT-COM_WANGponLinkConfig']['VLANIDMark']['_value'] ??
                                  $cdNode['X_CT-COM_WANGponLinkConfig']['VLANID']['_value'] ??
                                  $cdNode['VLANID']['_value'] ??
                                  null;

                    // A. WANPPPConnection
                    $ppp = $cdNode['WANPPPConnection'] ?? [];
                    if (is_array($ppp)) {
                        foreach ($ppp as $pIndex => $pNode) {
                            if (!is_numeric($pIndex) || !is_array($pNode)) continue;
                            $fullPath = "InternetGatewayDevice.WANDevice.{$wdIndex}.WANConnectionDevice.{$cdIndex}.WANPPPConnection.{$pIndex}";
                            $wans[] = self::normalizeWanInstance($pNode, 'PPPoE', "{$wdIndex}.{$cdIndex}.{$pIndex}", $fullPath, $parentVlan, $zteBindings, $desiredState);
                        }
                    }

                    // B. WANIPConnection
                    $ip = $cdNode['WANIPConnection'] ?? [];
                    if (is_array($ip)) {
                        foreach ($ip as $iIndex => $iNode) {
                            if (!is_numeric($iIndex) || !is_array($iNode)) continue;
                            $fullPath = "InternetGatewayDevice.WANDevice.{$wdIndex}.WANConnectionDevice.{$cdIndex}.WANIPConnection.{$iIndex}";
                            $wans[] = self::normalizeWanInstance($iNode, 'IPoE', "{$wdIndex}.{$cdIndex}.{$iIndex}", $fullPath, $parentVlan, $zteBindings, $desiredState);
                        }
                    }
                }
            }
        }

        // 3. TR-181: Device.PPP.Interface.* & Device.IP.Interface.* (if TR-098 is empty or partial)
        $tr181Ppp = $params['Device']['PPP']['Interface'] ?? [];
        if (is_array($tr181Ppp)) {
            foreach ($tr181Ppp as $pIndex => $pNode) {
                if (!is_numeric($pIndex) || !is_array($pNode)) continue;
                $fullPath = "Device.PPP.Interface.{$pIndex}";
                $tr181Vlan = self::extractTr181Vlan($params, $pNode);
                $wans[] = self::normalizeWanInstance($pNode, 'PPPoE', "TR181.PPP.{$pIndex}", $fullPath, $tr181Vlan, $zteBindings, $desiredState);
            }
        }

        $tr181Ip = $params['Device']['IP']['Interface'] ?? [];
        if (is_array($tr181Ip)) {
            foreach ($tr181Ip as $iIndex => $iNode) {
                if (!is_numeric($iIndex) || !is_array($iNode)) continue;
                $name = $iNode['Name']['_value'] ?? '';
                if (stripos($name, 'lan') !== false || stripos($name, 'br0') !== false || stripos($name, 'loop') !== false) {
                    continue;
                }
                $fullPath = "Device.IP.Interface.{$iIndex}";
                $tr181Vlan = self::extractTr181Vlan($params, $iNode);
                $wans[] = self::normalizeWanInstance($iNode, 'IPoE', "TR181.IP.{$iIndex}", $fullPath, $tr181Vlan, $zteBindings, $desiredState);
            }
        }

        return $wans;
    }

    /**
     * Resolve VLAN ID for TR-181 WAN interfaces by following LowerLayers to Device.Ethernet.VLANTermination.*.
     */
    private static function extractTr181Vlan(array $params, array $node): ?int
    {
        $queue = [];
        if (!empty($node['LowerLayers']['_value'])) {
            foreach (explode(',', (string) $node['LowerLayers']['_value']) as $layer) {
                $layer = trim($layer, " \t\n\r\0\x0B.");
                if ($layer !== '') {
                    $queue[] = $layer;
                }
            }
        }

        $visited = [];
        $hops = 0;
        while (!empty($queue) && $hops < 8) {
            $hops++;
            $path = array_shift($queue);
            if (isset($visited[$path])) {
                continue;
            }
            $visited[$path] = true;

            $curr = $params;
            $found = true;
            foreach (explode('.', $path) as $seg) {
                if (!is_array($curr) || !array_key_exists($seg, $curr)) {
                    $found = false;
                    break;
                }
                $curr = $curr[$seg];
            }
            if (!$found || !is_array($curr)) {
                continue;
            }

            if (str_starts_with($path, 'Device.Ethernet.VLANTermination.')) {
                $enabled = $curr['Enable']['_value'] ?? true;
                $isEnabled = filter_var($enabled, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                $vlanId = $curr['VLANID']['_value'] ?? null;
                if (($isEnabled === null || $isEnabled === true) && is_numeric($vlanId) && (int) $vlanId > 0) {
                    return (int) $vlanId;
                }
                return null;
            }

            if (!empty($curr['LowerLayers']['_value'])) {
                foreach (explode(',', (string) $curr['LowerLayers']['_value']) as $next) {
                    $next = trim($next, " \t\n\r\0\x0B.");
                    if ($next !== '' && !isset($visited[$next])) {
                        $queue[] = $next;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Helper to normalize a single WAN instance node into consistent attributes.
     */
    private static function normalizeWanInstance(array $node, string $defaultType, string $pathIndex, string $fullPath, $parentVlan = null, array $zteBindings = [], $desiredState = null): array
    {
        $name = $node['Name']['_value'] ?? "WAN {$pathIndex}";
        $rawEnable = $node['Enable']['_value'] ?? true;
        $parsedEnable = filter_var($rawEnable, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $enable = $parsedEnable !== null ? $parsedEnable : (bool) $rawEnable;
        $nat = (bool) ($node['NATEnabled']['_value'] ?? false);
        $connType = $node['ConnectionType']['_value'] ?? null;
        $addressingType = $node['AddressingType']['_value'] ?? ($defaultType === 'PPPoE' ? 'PPPoE' : 'DHCP');

        $vlan = $node['VLANID']['_value'] ??
                $node['VLANIDMark']['_value'] ??
                $node['X_FH_VLANID']['_value'] ??
                $node['X_BROADCOM_COM_VLANID']['_value'] ??
                $node['X_ZTE-COM_VLANID']['_value'] ??
                $node['X_ZTE-COM_VLANIDMark']['_value'] ??
                $node['X_HW_VLAN']['_value'] ??
                $node['X_CT-COM_VLANIDMark']['_value'] ??
                $node['X_CT-COM_VLANID']['_value'] ??
                $node['X_CT-COM_VLAN']['_value'] ??
                $parentVlan;

        // Fallback: extract VLAN ID encoded in ZTE connection names (e.g. "3_Other_B_VID_111" -> 111, "1_TR069_R_VID_901" -> 901)
        if (($vlan === null || (int)$vlan === 0) && preg_match('/_VID_(\d+)/i', $name, $matches)) {
            $vlan = (int) $matches[1];
        }

        $vlanInt = ($vlan !== null && is_numeric($vlan)) ? (int)$vlan : null;
        $vlanEnabled = ($vlanInt !== null && $vlanInt > 0);

        if (isset($node['VLANEnable']['_value'])) {
            $vlanEnabled = (bool) $node['VLANEnable']['_value'];
            if ($vlanInt !== null && $vlanInt > 0 && !$node['VLANEnable']['_value']) {
                $vlanEnabled = false;
            }
        } elseif (isset($node['X_FH_VLANEnable']['_value'])) {
            $vlanEnabled = (bool) $node['X_FH_VLANEnable']['_value'];
            if ($vlanInt !== null && $vlanInt > 0 && !$node['X_FH_VLANEnable']['_value']) {
                $vlanEnabled = false;
            }
        } elseif (isset($node['X_ZTE-COM_VLANEnable']['_value'])) {
            $vlanEnabled = (bool) $node['X_ZTE-COM_VLANEnable']['_value'];
            if ($vlanInt !== null && $vlanInt > 0 && !$node['X_ZTE-COM_VLANEnable']['_value']) {
                $vlanEnabled = false;
            }
        } elseif (isset($node['X_CT-COM_VLANEnable']['_value'])) {
            $vlanEnabled = (bool) $node['X_CT-COM_VLANEnable']['_value'];
            if ($vlanInt !== null && $vlanInt > 0 && !$node['X_CT-COM_VLANEnable']['_value']) {
                $vlanEnabled = false;
            }
        } else {
            $rawVlanMode = $node['X_CT-COM_VLANMode']['_value']
                ?? $node['X_ZTE-COM_VLANMode']['_value']
                ?? $node['VLANMode']['_value']
                ?? null;
            if ($rawVlanMode !== null) {
                $modeStr = strtoupper(trim((string) $rawVlanMode));
                if (in_array($modeStr, ['0', 'UNTAG', 'UNTAGGED', 'TRANSPARENT', 'NONE', 'DISABLE'], true)) {
                    $vlanEnabled = false;
                } elseif (in_array($modeStr, ['TAG', 'TAGGED', 'ENABLE'], true) || (is_numeric($rawVlanMode) && (int) $rawVlanMode > 0)) {
                    $vlanEnabled = ($vlanInt !== null && $vlanInt > 0);
                }
            }
        }

        $serviceList = $node['X_FH_ServiceList']['_value'] ??
                       $node['X_FH_SERVICELIST']['_value'] ??
                       $node['X_ZTE-COM_ServiceList']['_value'] ??
                       $node['X_CT-COM_ServiceList']['_value'] ??
                       $node['X_CT-COM_SERVICELIST']['_value'] ??
                       $node['X_HW_ServiceList']['_value'] ??
                       $node['X_HW_SERVICELIST']['_value'] ??
                       $node['X_CMCC_ServiceList']['_value'] ??
                       $node['ServiceList']['_value'] ??
                       '-';

        $portBind = '';
        if (isset($node['X_FH_LanInterface']['_value'])) {
            $portBind = $node['X_FH_LanInterface']['_value'];
        } elseif (isset($node['X_FH_LANInterface']['_value'])) {
            $portBind = $node['X_FH_LANInterface']['_value'];
        } elseif (isset($node['X_ZTE-COM_LanInterface']['_value'])) {
            $portBind = $node['X_ZTE-COM_LanInterface']['_value'];
        } elseif (isset($node['X_ZTE-COM_LANInterface']['_value'])) {
            $portBind = $node['X_ZTE-COM_LANInterface']['_value'];
        } elseif (isset($node['X_CT-COM_LanInterface']['_value'])) {
            $portBind = $node['X_CT-COM_LanInterface']['_value'];
        } elseif (isset($node['X_CT-COM_LANInterface']['_value'])) {
            $portBind = $node['X_CT-COM_LANInterface']['_value'];
        } elseif (isset($node['LanInterface']['_value'])) {
            $portBind = $node['LanInterface']['_value'];
        } elseif (isset($node['LANInterface']['_value'])) {
            $portBind = $node['LANInterface']['_value'];
        } elseif (isset($node['X_CMCC_LanInterface']['_value'])) {
            $portBind = $node['X_CMCC_LanInterface']['_value'];
        } elseif (isset($node['X_ZTE-COM_PortBind']['_value'])) {
            $portBind = $node['X_ZTE-COM_PortBind']['_value'];
        } elseif (isset($zteBindings[$fullPath])) {
            $portBind = $zteBindings[$fullPath];
        } elseif (isset($node['X_HW_LANBinding']['_value'])) {
            $portBind = $node['X_HW_LANBinding']['_value'];
        } elseif (isset($node['X_HW_LANBIND']) && is_array($node['X_HW_LANBIND'])) {
            $binds = [];
            foreach ($node['X_HW_LANBIND'] as $k => $v) {
                if ($k === '_object' || $k === '_writable' || $k === '_timestamp') continue;
                if (isset($v['_value']) && ($v['_value'] == 1 || strtolower((string)$v['_value']) === 'true')) {
                    $binds[] = $k;
                }
            }
            $portBind = implode(', ', $binds);
        } elseif (isset($node['X_HW_LANBIND']['_value'])) {
            $portBind = $node['X_HW_LANBIND']['_value'];
        }

        $username = $node['Username']['_value'] ?? null;
        $hasPassword = !empty($node['Password']['_value']);
        $connectionStatus = $node['ConnectionStatus']['_value']
            ?? ($node['Status']['_value'] ?? ($enable ? 'Unknown' : 'Disabled'));
        $lastConnectionError = $node['LastConnectionError']['_value'] ?? null;
        $uptime = (isset($node['Uptime']['_value']) && is_numeric($node['Uptime']['_value']))
            ? (int) $node['Uptime']['_value']
            : null;
        $macAddress = self::normalizeMac($node['MACAddress']['_value'] ?? ($node['X_HW_MACAddress']['_value'] ?? null));
        $ipAddress = $node['ExternalIPAddress']['_value'] 
            ?? ($node['IPv4Address']['1']['IPAddress']['_value'] 
            ?? ($node['IPCP']['LocalIPAddress']['_value'] ?? null));
        $subnetMask = $node['SubnetMask']['_value'] ?? ($node['IPv4Address']['1']['SubnetMask']['_value'] ?? null);
        $gateway = $node['DefaultGateway']['_value'] ?? null;
        $dns = $node['DNSServers']['_value'] ?? null;

        // Friendly label
        $modeLabel = $defaultType;
        $connUpper = strtoupper((string)$connType);
        $nameUpper = strtoupper((string)$name);

        if ($connUpper === 'PPPOE_BRIDGED' || (str_contains($nameUpper, 'BRIDGE') && str_contains($fullPath, 'WANPPPConnection') && empty($username))) {
            $modeLabel = 'Bridge (PPP)';
        } elseif ($connUpper === 'IP_BRIDGED' || str_contains($nameUpper, '_B_') || (str_contains($nameUpper, 'BRIDGE') && str_contains($fullPath, 'WANIPConnection'))) {
            $modeLabel = 'Bridge (IP)';
        } elseif ($connUpper === 'PPPOE_ROUTED' || $defaultType === 'PPPoE' || !empty($username)) {
            $modeLabel = 'PPPoE Route';
        } elseif ($connUpper === 'IP_ROUTED') {
            $modeLabel = ($addressingType === 'Static') ? 'IP Route (Static)' : 'IP Route (DHCP)';
        }

        $isTr069 = str_contains(strtoupper($serviceList), 'TR069')
            || str_contains(strtoupper($name), 'TR069')
            || ($vlanInt === 99);

        $isWritable = $node['_writable'] ?? true;

        // Desired vs Actual Comparison (hanya cek PPPoE/internet pelanggan, jangan tandai WAN TR069/Bridge sebagai mismatch)
        $desiredUsername = null;
        $desiredVlan = null;
        if (is_array($desiredState)) {
            $desiredUsername = $desiredState['username'] ?? ($desiredState['pppoe_username'] ?? null);
            $desiredVlan = isset($desiredState['vlan_id']) ? (int)$desiredState['vlan_id'] : (isset($desiredState['vlan']) ? (int)$desiredState['vlan'] : null);
        } elseif (is_object($desiredState)) {
            $desiredUsername = $desiredState->username ?? $desiredState->pppoeUser?->username ?? null;
            $desiredVlan = $desiredState->vlan_id ?? $desiredState->serviceProfile?->vlan_id ?? null;
        }

        $mismatches = [];
        $desiredStatus = 'Actual';
        $isBridgeMode = str_contains($modeLabel, 'Bridge');

        if (!$isTr069 && !$isBridgeMode) {
            if (!empty($desiredUsername) && !empty($username)) {
                if (strtolower(trim($username)) !== strtolower(trim($desiredUsername))) {
                    $mismatches[] = "Username tidak sesuai (Aktif: {$username}, Diinginkan: {$desiredUsername})";
                }
            }

            if (!empty($desiredVlan) && $vlanInt !== null && $vlanInt > 0 && ($defaultType === 'PPPoE' || str_contains(strtoupper($serviceList), 'INTERNET'))) {
                if ((int)$vlanInt !== (int)$desiredVlan) {
                    $mismatches[] = "VLAN ID tidak sesuai (Aktif: {$vlanInt}, Diinginkan: {$desiredVlan})";
                }
            }
        }

        if (!empty($mismatches)) {
            $desiredStatus = 'Mismatch';
        }

        $instanceNum = is_numeric($pathIndex) ? (int)$pathIndex : (int)(explode('.', (string)$pathIndex)[2] ?? 1);

        return [
            'id' => $pathIndex,
            'index' => $instanceNum,
            'instance_number' => $instanceNum,
            'name' => $name,
            'type' => $defaultType,
            'mode_label' => $modeLabel,
            'connection_type' => $connType ?: ($defaultType === 'PPPoE' ? 'IP_Routed' : 'IP_Routed'),
            'addressing_type' => $addressingType,
            'enable' => $enable,
            'status' => $connectionStatus,
            'connection_status' => $connectionStatus,
            'last_error' => ($lastConnectionError && $lastConnectionError !== 'ERROR_NONE') ? $lastConnectionError : null,
            'uptime' => $uptime,
            'uptime_formatted' => $uptime !== null ? self::formatUptime($uptime) : null,
            'mac_address' => $macAddress,
            'nat' => $nat,
            'vlan' => $vlanInt,
            'vlan_enabled' => $vlanEnabled,
            'username' => $username,
            'has_password' => $hasPassword,
            'password_masked' => $hasPassword ? '••••••••' : '-',
            'service_list' => $serviceList,
            'port_bind' => $portBind,
            'ip_address' => ($ipAddress && $ipAddress !== '0.0.0.0') ? $ipAddress : null,
            'subnet_mask' => ($subnetMask && $subnetMask !== '0.0.0.0') ? $subnetMask : null,
            'gateway' => ($gateway && $gateway !== '0.0.0.0') ? $gateway : null,
            'dns' => ($dns && $dns !== '0.0.0.0') ? $dns : null,
            'fullPath' => $fullPath,
            'full_path' => $fullPath,
            'is_tr069' => $isTr069,
            'writable' => (bool)$isWritable,
            'desired_status' => $desiredStatus,
            'mismatch_details' => $mismatches,
        ];
    }
}
