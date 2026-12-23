<?php

namespace App\Services\ACS;

/**
 * VendorDetector
 *
 * Single Source of Truth untuk mengenali vendor & model ONT lintas jalur
 * (Livewire WanManager, AcsWanManagerService, AcsTelemetryParser, VendorCapabilityCatalog).
 *
 * Sebelumnya setiap jalur memiliki heuristik sendiri-sendiri (daftar prefix SN/OUI/model
 * yang berbeda), sehingga device yang sama bisa diklasifikasi berbeda -> config WAN salah
 * tulis. Detector ini menyatukan sinyal menjadi satu skor berbobot:
 *
 *   - Manufacturer string (bobot tertinggi)
 *   - Prefix Serial Number
 *   - Prefix Product Class / Model
 *   - OUI TR-069
 *   - Keberadaan leaf vendor-spesifik (X_ZTE-COM_*, X_HW_*, X_FH_*)
 *
 * Kelas ini murni statis tanpa dependency Laravel/DB agar dapat dipakai di unit test
 * maupun di dalam service manapun.
 */
class VendorDetector
{
    public const WEIGHT_MANUFACTURER = 100;
    public const WEIGHT_SERIAL = 80;
    public const WEIGHT_OUI = 60;
    public const WEIGHT_PRODUCT_CLASS = 50;
    public const WEIGHT_LEAF = 40;
    public const WEIGHT_FALLBACK = 30;

    /**
     * Definisi sinyal per vendor. Semua nilai lowercase; matching dilakukan pada string uppercase.
     */
    protected static array $signatures = [
        'zte' => [
            'manufacturer' => ['zte', 'zicg', 'zxhn', 'zhongxing'],
            'serial_prefix' => ['ZTEG', 'ZICG', '5A544547', '28C01B'],
            'oui' => ['00259E', '0019C6', '002293', '28C01B', 'ZTEG', 'ZICG', '5A544547'],
            'product_prefix' => ['F6', 'F4', 'ZXHN'],
            'leaf' => ['X_ZTE-COM_'],
        ],
        'huawei' => [
            'manufacturer' => ['huawei', 'echolife', 'ecomtech'],
            'serial_prefix' => ['HWTC', '48575443'],
            'oui' => ['001E10', '000FB5', 'HWTC', '48575443'],
            'product_prefix' => ['HG8', 'EG8', 'HS8', 'WS70'],
            'leaf' => ['X_HW_'],
        ],
        'fiberhome' => [
            'manufacturer' => ['fiberhome', 'fhtt'],
            'serial_prefix' => ['FHTT', '46485454'],
            'oui' => ['000A17', 'FHTT', '46485454'],
            'product_prefix' => ['HG6', 'AN5506'],
            'leaf' => ['X_FH_'],
        ],
        'vsol' => [
            'manufacturer' => ['vsol'],
            'serial_prefix' => ['VSOL'],
            'oui' => ['VSOL'],
            'product_prefix' => ['V280'],
            'leaf' => [],
        ],
        'nokia' => [
            'manufacturer' => ['nokia', 'alcatel', 'alcl'],
            'serial_prefix' => ['ALCL'],
            'oui' => ['ALCL'],
            'product_prefix' => [],
            'leaf' => [],
        ],
    ];

    /** Prioritas tie-break (vendor dengan sinyal terbanyak menang). */
    protected const PRIORITY = ['zte', 'huawei', 'fiberhome', 'vsol', 'nokia'];

    /**
     * Resolusi lengkap: vendor + model + data_model + sinyal yang cocok.
     *
     * @param array $hints Kunci opsional: manufacturer, product_class, model,
     *                     serial_number, oui, params (array TR-069), extra (array string bebas).
     */
    public static function resolve(array $hints = []): array
    {
        $manufacturer = strtoupper(trim((string) ($hints['manufacturer'] ?? '')));
        $productClass = strtoupper(trim((string) ($hints['product_class'] ?? ($hints['model'] ?? ''))));
        $serial = strtoupper(trim((string) ($hints['serial_number'] ?? '')));
        $oui = strtoupper(trim((string) ($hints['oui'] ?? '')));
        $extra = array_map(fn ($v) => strtoupper((string) $v), (array) ($hints['extra'] ?? []));
        $params = (array) ($hints['params'] ?? []);

        $leafScreen = self::leafSignals($params);

        $scores = [];
        $matched = [];

        foreach (self::$signatures as $vendor => $sig) {
            $score = 0;
            $hits = [];

            if ($manufacturer !== '') {
                foreach ($sig['manufacturer'] as $needle) {
                    if (str_contains(strtolower($manufacturer), $needle)) {
                        $score += self::WEIGHT_MANUFACTURER;
                        $hits[] = "manufacturer:{$needle}";
                        break;
                    }
                }
            }

            foreach ($extra as $blob) {
                if ($blob === '') {
                    continue;
                }
                foreach ($sig['manufacturer'] as $needle) {
                    if (str_contains(strtolower($blob), $needle)) {
                        $score += self::WEIGHT_FALLBACK;
                        $hits[] = "extra:{$needle}";
                        break 2;
                    }
                }
            }

            if ($serial !== '') {
                foreach (array_merge($sig['serial_prefix'], $sig['oui']) as $prefix) {
                    if ($prefix !== '' && str_starts_with($serial, $prefix)) {
                        $score += self::WEIGHT_SERIAL;
                        $hits[] = "serial:{$prefix}";
                        break;
                    }
                }
            }

            if ($oui !== '') {
                foreach ($sig['oui'] as $needle) {
                    if ($needle !== '' && str_contains($oui, $needle)) {
                        $score += self::WEIGHT_OUI;
                        $hits[] = "oui:{$needle}";
                        break;
                    }
                }
            }

            if ($productClass !== '') {
                foreach ($sig['product_prefix'] as $prefix) {
                    if ($prefix !== '' && str_starts_with($productClass, $prefix)) {
                        $score += self::WEIGHT_PRODUCT_CLASS;
                        $hits[] = "product:{$prefix}";
                        break;
                    }
                }
            }

            foreach ($sig['leaf'] as $leaf) {
                if ($leaf !== '' && in_array($leaf, $leafScreen, true)) {
                    $score += self::WEIGHT_LEAF;
                    $hits[] = "leaf:{$leaf}";
                    break;
                }
            }

            if ($score > 0) {
                $scores[$vendor] = $score;
                $matched[$vendor] = $hits;
            }
        }

        $vendor = self::pickWinner($scores);
        $maxScore = $vendor !== null ? $scores[$vendor] : 0;
        $confidence = $maxScore > 0 ? min(1.0, $maxScore / (self::WEIGHT_MANUFACTURER + self::WEIGHT_SERIAL)) : 0.0;

        return [
            'vendor' => $vendor ?? 'generic',
            'model' => (string) ($hints['model'] ?? ($hints['product_class'] ?? '')),
            'product_class' => (string) ($hints['product_class'] ?? ''),
            'serial_number' => (string) ($hints['serial_number'] ?? ''),
            'oui' => (string) ($hints['oui'] ?? ''),
            'confidence' => $confidence,
            'score' => $maxScore,
            'signals' => $vendor !== null ? ($matched[$vendor] ?? []) : [],
        ];
    }

    /** Convenience: kembalikan vendor saja (lowercase, 'generic' bila tak dikenali). */
    public static function vendor(array $hints = []): string
    {
        return self::resolve($hints)['vendor'];
    }

    /**
     * Nama tampilan kanonik untuk sebuah vendor key (mis. 'zte' -> 'ZTE').
     * Dipakai agar seluruh jalur menyimpan/menampilkan vendor dengan ejaan identik.
     */
    public static function displayName(string $vendorKey): string
    {
        return match (strtolower(trim($vendorKey))) {
            'zte' => 'ZTE',
            'huawei' => 'Huawei',
            'fiberhome' => 'FiberHome',
            'vsol' => 'VSOL',
            'nokia' => 'Nokia',
            default => 'Generic',
        };
    }

    /**
     * Ekstraksi identitas standar dari parameter tree TR-069 (DeviceID / DeviceInfo / _deviceId).
     */
    public static function hintsFromParams(array $params = [], array $overrides = []): array
    {
        $get = static function (array $paths) use ($params) {
            foreach ($paths as $path) {
                $node = $path === '' ? null : self::dig($params, $path);
                if (is_array($node) && array_key_exists('_value', $node) && $node['_value'] !== '') {
                    return (string) $node['_value'];
                }
            }
            return '';
        };

        $hints = [
            'manufacturer' => $get([
                '_deviceId._Manufacturer',
                'DeviceID.Manufacturer',
                'InternetGatewayDevice.DeviceInfo.Manufacturer',
                'Device.DeviceInfo.Manufacturer',
            ]),
            'product_class' => $get([
                '_deviceId._ProductClass',
                'DeviceID.ProductClass',
                'InternetGatewayDevice.DeviceInfo.ProductClass',
                'Device.DeviceInfo.ProductClass',
            ]),
            'model' => $get([
                '_deviceId._ProductClass',
                'DeviceID.ProductClass',
                'InternetGatewayDevice.DeviceInfo.ModelName',
                'Device.DeviceInfo.ModelName',
            ]),
            'serial_number' => $get([
                '_deviceId._SerialNumber',
                'DeviceID.SerialNumber',
                'InternetGatewayDevice.DeviceInfo.SerialNumber',
                'Device.DeviceInfo.SerialNumber',
            ]),
            'oui' => $get([
                '_deviceId._OUI',
                'DeviceID.OUI',
                'InternetGatewayDevice.DeviceInfo.ManufacturerOUI',
                'Device.DeviceInfo.ManufacturerOUI',
            ]),
            'params' => $params,
        ];

        foreach ($overrides as $k => $v) {
            if ($v !== null && $v !== '') {
                $hints[$k] = $v;
            }
        }

        return $hints;
    }

    /**
     * Bangun hints dari identifier mentah (deviceId / SN) yang sering berbentuk
     * "<OUI>-<ProductClass>-<Serial>" atau berisi prefix vendor.
     */
    public static function hintsFromIdentifier(?string $identifier): array
    {
        $clean = strtoupper(trim(urldecode((string) $identifier)));
        if ($clean === '') {
            return [];
        }

        $parts = array_values(array_filter(explode('-', $clean), fn ($p) => $p !== ''));
        $serial = !empty($parts) ? end($parts) : '';
        $oui = count($parts) >= 2 ? strtoupper($parts[0]) : '';
        $product = $parts[1] ?? '';

        return [
            'serial_number' => $serial,
            'oui' => $oui,
            'product_class' => $product,
            'extra' => [$clean],
        ];
    }

    protected static function pickWinner(array $scores): ?string
    {
        if (empty($scores)) {
            return null;
        }
        $max = max($scores);
        foreach (self::PRIORITY as $vendor) {
            if (($scores[$vendor] ?? 0) === $max) {
                return $vendor;
            }
        }
        // Vendor di luar prioritas (teoritis)
        return array_search($max, $scores, true) ?: null;
    }

    /** Kumpulkan penanda leaf vendor-spesifik yang ada di dalam tree. */
    protected static function leafSignals(array $params): array
    {
        if (empty($params)) {
            return [];
        }

        $screen = [];
        foreach (array_keys(self::$signatures) as $vendor) {
            foreach (self::$signatures[$vendor]['leaf'] as $leaf) {
                if (self::treeContainsSubstring($params, $leaf)) {
                    $screen[] = $leaf;
                }
            }
        }

        return $screen;
    }

    protected static function treeContainsSubstring(array $node, string $needle): bool
    {
        foreach ($node as $key => $value) {
            if (is_string($key) && str_contains(strtoupper($key), $needle)) {
                return true;
            }
            if (is_array($value) && self::treeContainsSubstring($value, $needle)) {
                return true;
            }
        }
        return false;
    }

    protected static function dig(array $tree, string $path): mixed
    {
        $curr = $tree;
        foreach (explode('.', $path) as $key) {
            if (!is_array($curr) || !array_key_exists($key, $curr)) {
                return null;
            }
            $curr = $curr[$key];
        }
        return $curr;
    }
}
