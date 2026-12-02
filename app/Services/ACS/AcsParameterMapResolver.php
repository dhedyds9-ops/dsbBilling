<?php

namespace App\Services\ACS;

use App\Models\ACS\ConfigurationProfile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class AcsParameterMapResolver
{
    public const CACHE_PREFIX = 'acs.param_map.';
    public const TYPES = ['wifi', 'pppoe', 'ont'];

    /**
     * Definisi key standar per kategori Parameter Config.
     */
    public static function categorySchema(string $type): array
    {
        return match (strtolower($type)) {
            'wifi' => [
                'ssid' => ['label' => 'WiFi SSID', 'xsd_type' => 'xsd:string', 'wlan_indexed' => true, 'writable' => true, 'sensitive' => false],
                'password' => ['label' => 'WiFi Password / Passphrase', 'xsd_type' => 'xsd:string', 'wlan_indexed' => true, 'writable' => true, 'sensitive' => true],
                'enabled' => ['label' => 'WLAN Enable', 'xsd_type' => 'xsd:boolean', 'wlan_indexed' => true, 'writable' => true, 'sensitive' => false],
                'hidden' => ['label' => 'SSID Broadcast (Visible/Hidden)', 'xsd_type' => 'xsd:boolean', 'wlan_indexed' => true, 'writable' => true, 'sensitive' => false],
                'security_mode' => ['label' => 'Security / Beacon Mode', 'xsd_type' => 'xsd:string', 'wlan_indexed' => true, 'writable' => true, 'sensitive' => false],
            ],
            'pppoe' => [
                'username' => ['label' => 'PPPoE Username', 'xsd_type' => 'xsd:string', 'wlan_indexed' => false, 'writable' => true, 'sensitive' => false],
                'password' => ['label' => 'PPPoE Password', 'xsd_type' => 'xsd:string', 'wlan_indexed' => false, 'writable' => true, 'sensitive' => true],
                'vlan_id' => ['label' => 'WAN VLAN ID', 'xsd_type' => 'xsd:unsignedInt', 'wlan_indexed' => false, 'writable' => true, 'sensitive' => false],
                'ip_address' => ['label' => 'WAN External IP Address', 'xsd_type' => 'xsd:string', 'wlan_indexed' => false, 'writable' => false, 'sensitive' => false],
                'mac_address' => ['label' => 'WAN / PON MAC Address', 'xsd_type' => 'xsd:string', 'wlan_indexed' => false, 'writable' => false, 'sensitive' => false],
            ],
            'ont' => [
                'rx_power' => ['label' => 'Optical RX Power', 'xsd_type' => 'xsd:string', 'wlan_indexed' => false, 'writable' => false, 'sensitive' => false],
                'tx_power' => ['label' => 'Optical TX Power', 'xsd_type' => 'xsd:string', 'wlan_indexed' => false, 'writable' => false, 'sensitive' => false],
                'superadmin_user' => ['label' => 'Web SuperAdmin Username', 'xsd_type' => 'xsd:string', 'wlan_indexed' => false, 'writable' => true, 'sensitive' => false],
                'superadmin_pass' => ['label' => 'Web SuperAdmin Password', 'xsd_type' => 'xsd:string', 'wlan_indexed' => false, 'writable' => true, 'sensitive' => true],
                'periodic_inform_interval' => ['label' => 'Periodic Inform Interval (detik)', 'xsd_type' => 'xsd:unsignedInt', 'wlan_indexed' => false, 'writable' => true, 'sensitive' => false],
            ],
            default => [],
        };
    }

    /**
     * Template default per kategori & vendor untuk membantu pengisian form.
     */
    public static function defaultPresets(string $type, string $vendor = 'default'): array
    {
        $schema = self::categorySchema($type);
        $v = strtolower(trim($vendor)) ?: 'default';
        $vendorCfg = config("acs_vendors.{$v}") ?? config('acs_vendors.default', []);

        $paths = match (strtolower($type)) {
            'wifi' => [
                'ssid' => str_replace('WLANConfiguration.1.', 'WLANConfiguration.{i}.', (string) ($vendorCfg['ssid'] ?? 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.{i}.SSID')),
                'password' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.{i}.KeyPassphrase',
                'enabled' => str_replace('WLANConfiguration.1.', 'WLANConfiguration.{i}.', (string) ($vendorCfg['wlan_enable'] ?? 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.{i}.Enable')),
                'hidden' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.{i}.SSIDAdvertisementEnabled',
                'security_mode' => str_replace('WLANConfiguration.1.', 'WLANConfiguration.{i}.', (string) ($vendorCfg['security_mode'] ?? 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.{i}.BeaconType')),
            ],
            'pppoe' => [
                'username' => 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Username',
                'password' => 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Password',
                'vlan_id' => match (true) {
                    str_contains($v, 'zte') => 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.X_ZTE-COM_VLANID',
                    str_contains($v, 'huawei') => 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANEthernetLinkConfig.X_HW_VLAN',
                    str_contains($v, 'fiberhome') => 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.X_FH_WANGponLinkConfig.VLANIDMark',
                    default => 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.X_ZTE-COM_VLANID',
                },
                'ip_address' => 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.ExternalIPAddress',
                'mac_address' => 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.MACAddress',
            ],
            'ont' => [
                'rx_power' => match (true) {
                    str_contains($v, 'zte') => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.RXPower',
                    str_contains($v, 'huawei') => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
                    str_contains($v, 'fiberhome') => 'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.RXPower',
                    default => 'VirtualParameters.RXPower',
                },
                'tx_power' => match (true) {
                    str_contains($v, 'zte') => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.TXPower',
                    str_contains($v, 'huawei') => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
                    str_contains($v, 'fiberhome') => 'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.TXPower',
                    default => 'VirtualParameters.TXPower',
                },
                'superadmin_user' => match (true) {
                    str_contains($v, 'zte') => 'InternetGatewayDevice.UserInterface.X_ZTE-COM_WebUserInfo.AdminName',
                    str_contains($v, 'huawei') => 'InternetGatewayDevice.UserInterface.X_HW_WebUserInfo.2.UserName',
                    str_contains($v, 'fiberhome') => 'InternetGatewayDevice.DeviceInfo.X_FH_Account.X_FH_WebUserInfo.WebSuperUsername',
                    default => 'InternetGatewayDevice.UserInterface.X_ZTE-COM_WebUserInfo.AdminName',
                },
                'superadmin_pass' => match (true) {
                    str_contains($v, 'zte') => 'InternetGatewayDevice.UserInterface.X_ZTE-COM_WebUserInfo.AdminPassword',
                    str_contains($v, 'huawei') => 'InternetGatewayDevice.UserInterface.X_HW_WebUserInfo.2.Password',
                    str_contains($v, 'fiberhome') => 'InternetGatewayDevice.DeviceInfo.X_FH_Account.X_FH_WebUserInfo.WebSuperPassword',
                    default => 'InternetGatewayDevice.UserInterface.Password',
                },
                'periodic_inform_interval' => 'InternetGatewayDevice.ManagementServer.PeriodicInformInterval',
            ],
            default => [],
        };

        $result = [];
        foreach ($schema as $key => $meta) {
            $result[$key] = [
                'path' => $paths[$key] ?? '',
                'xsd_type' => $meta['xsd_type'],
                'wlan_indexed' => $meta['wlan_indexed'],
                'writable' => $meta['writable'],
                'sensitive' => $meta['sensitive'],
            ];
        }

        return $result;
    }

    /**
     * Ambil profil aktif terbaik dari DB berdasarkan vendor, model, dan product_class.
     */
    public static function resolveProfile(
        string $type,
        ?string $vendor = null,
        ?string $model = null,
        ?string $productClass = null
    ): ?ConfigurationProfile {
        $typeKey = strtolower(trim($type));
        if (!in_array($typeKey, self::TYPES, true)) {
            return null;
        }

        $profiles = self::getActiveProfiles($typeKey);
        if ($profiles->isEmpty()) {
            return null;
        }

        $vNorm = strtolower(trim((string) $vendor));
        $mNorm = strtolower(trim((string) $model));
        $pNorm = strtolower(trim((string) $productClass));

        $bestProfile = null;
        $bestScore = 0;

        foreach ($profiles as $profile) {
            $score = self::scoreProfile($profile, $vNorm, $mNorm, $pNorm);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestProfile = $profile;
            }
        }

        return $bestProfile;
    }

    /**
     * Resolve seluruh mapping parameter untuk kategori tertentu dengan urutan fallback:
     * 1) ConfigurationProfile (DB)
     * 2) config/acs_vendors.php (khusus kategori wifi)
     */
    public static function resolveCategory(
        string $type,
        ?string $vendor = null,
        ?string $model = null,
        ?string $productClass = null
    ): array {
        $typeKey = strtolower(trim($type));
        $schema = self::categorySchema($typeKey);
        $resolved = [];

        // Layer 1: ConfigurationProfile (DB)
        $profile = self::resolveProfile($typeKey, $vendor, $model, $productClass);
        if ($profile && is_array($profile->config)) {
            foreach ($profile->config as $key => $raw) {
                if ($key === '_meta' || !is_array($raw)) {
                    continue;
                }
                $path = trim((string) ($raw['path'] ?? ''));
                if ($path === '') {
                    continue;
                }
                $defaults = $schema[$key] ?? [
                    'xsd_type' => 'xsd:string',
                    'wlan_indexed' => false,
                    'writable' => true,
                    'sensitive' => self::isSensitiveKey($key),
                ];

                $resolved[$key] = [
                    'path' => $path,
                    'xsd_type' => (string) ($raw['xsd_type'] ?? $defaults['xsd_type']),
                    'wlan_indexed' => (bool) ($raw['wlan_indexed'] ?? $defaults['wlan_indexed']),
                    'writable' => array_key_exists('writable', $raw) ? (bool) $raw['writable'] : (bool) $defaults['writable'],
                    'sensitive' => array_key_exists('sensitive', $raw) ? (bool) $raw['sensitive'] : (bool) $defaults['sensitive'],
                    'source' => 'db',
                    'profile_id' => $profile->id,
                    'profile_name' => $profile->name,
                ];
            }
        }

        // Layer 2: config/acs_vendors.php fallback (untuk WiFi key yang belum terisi dari DB)
        if ($typeKey === 'wifi') {
            $vendorMap = self::resolveVendorConfigMap((string) ($vendor ?? 'default'));
            $configKeyAliases = [
                'ssid' => 'ssid',
                'password' => 'wpa_passphrase',
                'enabled' => 'wlan_enable',
                'security_mode' => 'security_mode',
            ];

            foreach ($configKeyAliases as $logicalKey => $cfgKey) {
                if (!isset($resolved[$logicalKey]) && !empty($vendorMap[$cfgKey])) {
                    $defaults = $schema[$logicalKey] ?? ['xsd_type' => 'xsd:string', 'wlan_indexed' => true, 'writable' => true, 'sensitive' => false];
                    $resolved[$logicalKey] = [
                        'path' => (string) $vendorMap[$cfgKey],
                        'xsd_type' => $defaults['xsd_type'],
                        'wlan_indexed' => $defaults['wlan_indexed'],
                        'writable' => $defaults['writable'],
                        'sensitive' => $defaults['sensitive'],
                        'source' => 'config',
                    ];
                }
            }
        }

        return $resolved;
    }

    public static function resolveEntry(
        string $type,
        string $key,
        ?string $vendor = null,
        ?string $model = null,
        ?string $productClass = null,
        bool $requireWritable = false,
        bool $dbOnly = false
    ): ?array {
        $map = self::resolveCategory($type, $vendor, $model, $productClass);
        $entry = $map[$key] ?? null;

        if (!$entry) {
            return null;
        }
        if ($dbOnly && ($entry['source'] ?? '') !== 'db') {
            return null;
        }
        if ($requireWritable && empty($entry['writable'])) {
            return null;
        }

        return $entry;
    }

    public static function resolvePath(
        string $type,
        string $key,
        ?string $vendor = null,
        ?string $model = null,
        ?string $productClass = null,
        int $wlanIndex = 1,
        bool $requireWritable = false,
        bool $dbOnly = false
    ): ?string {
        $entry = self::resolveEntry($type, $key, $vendor, $model, $productClass, $requireWritable, $dbOnly);
        if (!$entry || empty($entry['path'])) {
            return null;
        }

        return self::formatIndexedPath($entry['path'], $wlanIndex, !empty($entry['wlan_indexed']));
    }

    public static function formatIndexedPath(string $path, int $wlanIndex = 1, bool $wlanIndexed = true): string
    {
        $formatted = str_replace(['{i}', '{wlan}', '{index}'], (string) $wlanIndex, $path);
        if ($wlanIndexed && $formatted === $path && preg_match('/\.WLANConfiguration\.\d+\./i', $formatted)) {
            $formatted = preg_replace('/\.WLANConfiguration\.\d+\./i', ".WLANConfiguration.{$wlanIndex}.", $formatted) ?? $formatted;
        }

        return $formatted;
    }

    public static function isSensitiveKey(string $key, ?array $entry = null): bool
    {
        if ($entry !== null && array_key_exists('sensitive', $entry)) {
            return (bool) $entry['sensitive'];
        }
        $k = strtolower($key);
        return str_contains($k, 'pass') || str_contains($k, 'secret') || str_contains($k, 'key');
    }

    public static function clearCache(): void
    {
        foreach (self::TYPES as $type) {
            Cache::forget(self::CACHE_PREFIX . $type);
        }
    }

    private static function getActiveProfiles(string $type)
    {
        try {
            if (!Schema::hasTable('acs_configuration_profiles')) {
                return collect();
            }

            return Cache::remember(self::CACHE_PREFIX . $type, 300, function () use ($type) {
                return ConfigurationProfile::query()
                    ->where('type', $type)
                    ->where('status', 'active')
                    ->orderByDesc('updated_at')
                    ->orderByDesc('id')
                    ->get();
            });
        } catch (\Throwable) {
            return collect();
        }
    }

    private static function scoreProfile(
        ConfigurationProfile $profile,
        string $vendor,
        string $model,
        string $productClass
    ): int {
        $score = 1;

        $pVendor = strtolower(trim((string) $profile->vendor));
        if ($pVendor !== '' && $pVendor !== 'default' && $pVendor !== '*') {
            if ($vendor === '') {
                return -1;
            }
            if ($vendor === $pVendor) {
                $score += 20;
            } elseif (str_contains($vendor, $pVendor) || str_contains($pVendor, $vendor)) {
                $score += 10;
            } else {
                return -1;
            }
        }

        $pModel = strtolower(trim((string) $profile->model));
        if ($pModel !== '' && $pModel !== '*') {
            $haystacks = array_filter([$model, $productClass]);
            if (empty($haystacks)) {
                return -1;
            }
            $matched = 0;
            foreach ($haystacks as $h) {
                if ($h === $pModel) {
                    $matched = max($matched, 40);
                } elseif (str_contains($h, $pModel) || str_contains($pModel, $h)) {
                    $matched = max($matched, 20);
                }
            }
            if ($matched === 0) {
                return -1;
            }
            $score += $matched;
        }

        $metaProductClass = strtolower(trim((string) ($profile->config['_meta']['product_class'] ?? '')));
        if ($metaProductClass !== '' && $metaProductClass !== '*') {
            $haystacks = array_filter([$productClass, $model]);
            if (empty($haystacks)) {
                return -1;
            }
            $matched = 0;
            foreach ($haystacks as $h) {
                if ($h === $metaProductClass) {
                    $matched = max($matched, 30);
                } elseif (str_contains($h, $metaProductClass) || str_contains($metaProductClass, $h)) {
                    $matched = max($matched, 15);
                }
            }
            if ($matched === 0) {
                return -1;
            }
            $score += $matched;
        }

        return $score;
    }

    private static function resolveVendorConfigMap(string $vendor): array
    {
        $hasLaravelConfig = function_exists('app') && app() instanceof \Illuminate\Container\Container && app()->bound('config');
        $vendors = $hasLaravelConfig ? config('acs_vendors', []) : [];
        if (empty($vendors) && is_file(__DIR__ . '/../../../config/acs_vendors.php')) {
            $loaded = require __DIR__ . '/../../../config/acs_vendors.php';
            $vendors = is_array($loaded) ? $loaded : [];
        }
        $vendorKey = strtolower(trim($vendor));
        if (!isset($vendors[$vendorKey])) {
            $matchedKey = null;
            foreach (array_keys($vendors) as $k) {
                if ($vendorKey !== '' && (str_contains($vendorKey, (string) $k) || str_contains((string) $k, $vendorKey))) {
                    $matchedKey = (string) $k;
                    break;
                }
            }
            $vendorKey = $matchedKey ?? 'default';
        }

        return is_array($vendors[$vendorKey] ?? null) ? $vendors[$vendorKey] : ($vendors['default'] ?? []);
    }

    /**
     * Muat profil preset default (ZTE, Huawei, FiberHome untuk wifi, pppoe, ont) secara idempoten.
     */
    public static function seedDefaultProfiles(?int $userId = null): int
    {
        if (!Schema::hasTable('acs_configuration_profiles')) {
            return 0;
        }

        $vendors = [
            'zte' => 'ZTE',
            'huawei' => 'Huawei',
            'fiberhome' => 'FiberHome',
        ];
        $typeLabels = [
            'wifi' => 'WiFi',
            'pppoe' => 'PPPoE',
            'ont' => 'Parameter ONT',
        ];

        $createdCount = 0;
        foreach ($vendors as $vendorKey => $vendorLabel) {
            foreach (self::TYPES as $type) {
                $exists = ConfigurationProfile::query()
                    ->where('type', $type)
                    ->whereRaw('LOWER(vendor) = ?', [$vendorKey])
                    ->whereNull('model')
                    ->exists();

                if ($exists) {
                    continue;
                }

                $profile = ConfigurationProfile::create([
                    'uuid' => (string) \Illuminate\Support\Str::uuid(),
                    'name' => "{$vendorLabel} Default - {$typeLabels[$type]}",
                    'type' => $type,
                    'vendor' => $vendorKey,
                    'model' => null,
                    'config' => self::defaultPresets($type, $vendorKey),
                    'description' => "Preset default TR-069 {$vendorLabel} untuk kategori {$typeLabels[$type]}.",
                    'status' => 'active',
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);

                if ($userId) {
                    \App\Models\AuditLog::record(
                        $userId,
                        'created',
                        "Memuat preset default Parameter Config '{$profile->name}'",
                        $profile->only(['name', 'type', 'vendor', 'status']),
                        $profile
                    );
                }

                $createdCount++;
            }
        }

        if ($createdCount > 0) {
            self::clearCache();
        }

        return $createdCount;
    }
}
