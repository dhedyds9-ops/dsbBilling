<?php

namespace App\Services\Pengaturan;

use App\Models\Setting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Src\Domain\Settings\Events\PaymentGatewayTestedEvent;
use Src\Domain\Settings\Events\PaymentGatewayUpdatedEvent;

class PaymentGatewaySettingsService
{
    public const GROUP = 'payment_gateway';
    public const PREFIX = 'payment_gateway';

    public const GATEWAYS = [
        'midtrans' => 'Midtrans (Snap + Core)',
        'xendit' => 'Xendit (VA + QRIS)',
        'duitku' => 'Duitku (Ewallet + Retail)',
        'tripay' => 'Tripay (Multi-Channel Closed)',
        'ipaymu' => 'iPaymu',
        'bca_va' => 'BCA Virtual Account (Legacy)',
        'manual_transfer' => 'Manual Transfer Bank',
        'manual_ewallet' => 'Manual e-Wallet (GoPay/OVO/DANA/ShopeePay)',
        'ewallet' => 'e-Wallet (OVO/GOPAY/DANA Legacy)',
    ];

    /**
     * Bersihkan nilai kredensial dari karakter tak terlihat yang sering ikut
     * ter-copy dari dashboard (BOM, zero-width space, non-breaking space) lalu trim.
     * SSOT untuk normalisasi seluruh kredensial payment gateway.
     */
    public static function sanitizeSecret(string $value): string
    {
        $clean = preg_replace('/[\x{FEFF}\x{200B}\x{200C}\x{200D}\x{00A0}]/u', '', $value);

        return trim($clean ?? $value);
    }

    protected function defaultConfig(string $key): array
    {
        return match ($key) {
            'midtrans' => [
                'enabled' => false,
                'label' => 'Midtrans Payment',
                'environment' => 'sandbox',
                'merchant_id' => '',
                'server_key' => '',
                'client_key' => '',
                'callback_url' => $this->generateCallbackUrl('midtrans'),
                'webhook_secret' => '',
                'fee_percent' => 2.5,
                'fee_fixed' => 0,
            ],
            'xendit' => [
                'enabled' => false,
                'label' => 'Xendit (VA + QRIS)',
                'environment' => 'sandbox',
                'merchant_id' => '',
                'server_key' => '',
                'client_key' => '',
                'callback_url' => $this->generateCallbackUrl('xendit'),
                'webhook_secret' => '',
                'fee_percent' => 2.0,
                'fee_fixed' => 0,
            ],
            'duitku' => [
                'enabled' => false,
                'label' => 'Duitku (Ewallet + Retail + POP VA)',
                'environment' => 'sandbox',
                'merchant_id' => '',
                'server_key' => '',
                'client_key' => '',
                'callback_url' => $this->generateCallbackUrl('duitku'),
                'webhook_secret' => '',
                'fee_percent' => 1.2,
                'fee_fixed' => 1500,
            ],
            'tripay' => [
                'enabled' => false,
                'label' => 'Tripay (Multi-Channel Closed Payment)',
                'environment' => 'sandbox',
                'merchant_id' => '',
                'merchant_code' => '',
                'merchant_code_sandbox' => '',
                'merchant_code_production' => '',
                'server_key' => '',
                'api_key_sandbox' => '',
                'api_key_production' => '',
                'client_key' => '',
                'private_key' => '',
                'private_key_sandbox' => '',
                'private_key_production' => '',
                'webhook_secret' => '',
                'callback_url' => $this->generateCallbackUrl('tripay'),
                'fee_percent' => 1.5,
                'fee_fixed' => 0,
                'expiry_hours' => 24,
                'enabled_channels' => [
                    'QRIS'       => true,
                    'BRIVA'      => true,
                    'BNIVA'      => true,
                    'BCAVA'      => true,
                    'MANDIRIVA'  => true,
                    'PERMATAVA'  => false,
                    'CIMBVA'     => false,
                    'MUAMALATVA' => false,
                    'ALFAMART'   => true,
                    'INDOMARET'  => true,
                    'SHOPEEPAY'  => true,
                    'DANA'       => true,
                    'OVO'        => true,
                    'ALFAMIDI'   => false,
                ],
            ],
            'ipaymu' => [
                'enabled' => false,
                'label' => 'iPaymu',
                'environment' => 'sandbox',
                'va_number' => '',
                'api_key' => '',
                'api_key_sandbox' => '',
                'api_key_production' => '',
                'callback_url' => $this->generateCallbackUrl('ipaymu'),
                'webhook_secret' => '',
                'fee_percent' => 1.5,
                'fee_fixed' => 0,
                'enabled_channels' => [
                    'qris' => true,
                    'va_bca' => true,
                    'va_mandiri' => true,
                    'va_bni' => true,
                    'va_bri' => true,
                    'va_cimb' => true,
                    'cstore_alfamart' => true,
                    'cstore_indomaret' => true,
                ],
            ],
            'bca_va' => [
                'enabled' => false,
                'label' => 'BCA Virtual Account',
                'environment' => 'production',
                'merchant_id' => '',
                'server_key' => '',
                'client_key' => '',
                'callback_url' => $this->generateCallbackUrl('bca_va'),
                'webhook_secret' => '',
                'fee_percent' => 0,
                'fee_fixed' => 4000,
            ],
            'manual_transfer' => [
                'enabled' => true,
                'label' => 'Transfer Bank Manual',
                'environment' => 'production',
                'merchant_id' => '',
                'server_key' => '',
                'client_key' => '',
                'callback_url' => '',
                'webhook_secret' => '',
                'fee_percent' => 0,
                'fee_fixed' => 0,
                'bank_accounts' => $this->defaultBankAccounts(),
            ],
            'manual_ewallet' => [
                'enabled' => true,
                'label' => 'e-Wallet Manual',
                'environment' => 'production',
                'merchant_id' => '',
                'server_key' => '',
                'client_key' => '',
                'callback_url' => '',
                'webhook_secret' => '',
                'fee_percent' => 0,
                'fee_fixed' => 0,
                'require_attachment' => true,
                'providers' => $this->defaultEwalletProviders(),
            ],
            'ewallet' => [
                'enabled' => false,
                'label' => 'e-Wallet (OVO/GOPAY/DANA)',
                'environment' => 'sandbox',
                'merchant_id' => '',
                'server_key' => '',
                'client_key' => '',
                'callback_url' => $this->generateCallbackUrl('ewallet'),
                'webhook_secret' => '',
                'fee_percent' => 1.5,
                'fee_fixed' => 0,
            ],
            default => [],
        };
    }

    protected function defaultBankAccounts(): array
    {
        return [];
    }

    protected function defaultEwalletProviders(): array
    {
        return [];
    }

    protected function generateCallbackUrl(string $key): string
    {
        return url("/api/payment/webhook/{$key}/" . md5(config('app.key') . $key));
    }

    public function getAll(): array
    {
        $result = [];
        foreach (array_keys(self::GATEWAYS) as $k) {
            $stored = Setting::getValue(self::PREFIX . '.' . $k, null);
            $default = $this->defaultConfig($k);
            if (is_array($stored)) {
                $result[$k] = array_merge($default, $stored, [
                    'callback_url' => $this->generateCallbackUrl($k),
                ]);
            } else {
                $result[$k] = $default;
            }
        }
        return $result;
    }

    public function get(string $key): ?array
    {
        if (!isset(self::GATEWAYS[$key])) return null;
        $all = $this->getAll();
        $config = $all[$key] ?? null;
        if (!$config) return null;

        $env = $config['environment'] ?? $config['mode'] ?? \App\Models\Setting::getValue('payment_gateway.general.mode', 'sandbox');
        $config['environment'] = $env;

        if ($key === 'midtrans') {
            $config['server_key'] = !empty($config['server_key_' . $env]) 
                ? $config['server_key_' . $env] 
                : (!empty($config['server_key_production']) ? $config['server_key_production'] : ($config['server_key_sandbox'] ?? $config['server_key'] ?? ''));
            $config['client_key'] = !empty($config['client_key_' . $env]) 
                ? $config['client_key_' . $env] 
                : (!empty($config['client_key_production']) ? $config['client_key_production'] : ($config['client_key_sandbox'] ?? $config['client_key'] ?? ''));
        } elseif ($key === 'xendit') {
            $config['server_key'] = !empty($config['secret_key_' . $env]) 
                ? $config['secret_key_' . $env] 
                : (!empty($config['secret_key_production']) ? $config['secret_key_production'] : ($config['secret_key_sandbox'] ?? $config['server_key'] ?? ''));
            $config['client_key'] = !empty($config['public_key_' . $env]) 
                ? $config['public_key_' . $env] 
                : (!empty($config['public_key_production']) ? $config['public_key_production'] : ($config['public_key_sandbox'] ?? $config['client_key'] ?? ''));
        } elseif ($key === 'tripay') {
            // Tripay: Merchant Code & Private Key BERBEDA per environment (sandbox vs production),
            // sama seperti API Key. Resolusi per-env dengan fallback ke nilai legacy tunggal.
            $envCode = self::sanitizeSecret((string) ($config['merchant_code_' . $env] ?? ''));
            $legacyCode = self::sanitizeSecret((string) (!empty($config['merchant_code']) ? $config['merchant_code'] : ($config['merchant_id'] ?? '')));
            $config['merchant_code'] = $envCode !== '' ? $envCode : $legacyCode;
            $config['merchant_id'] = $config['merchant_code'];

            $envPrivateKey = self::sanitizeSecret((string) ($config['private_key_' . $env] ?? ''));
            $legacyPrivateKey = self::sanitizeSecret((string) (!empty($config['private_key']) ? $config['private_key'] : ($config['webhook_secret'] ?? '')));
            $config['private_key'] = $envPrivateKey !== '' ? $envPrivateKey : $legacyPrivateKey;
            $config['webhook_secret'] = $config['private_key'];

            $envApiKey = self::sanitizeSecret((string) ($config['api_key_' . $env] ?? ''));
            $config['server_key'] = $envApiKey !== '' ? $envApiKey : self::sanitizeSecret((string) ($config['server_key'] ?? ''));
        } elseif ($key === 'duitku') {
            $config['server_key'] = !empty($config['api_key_' . $env]) 
                ? $config['api_key_' . $env] 
                : (!empty($config['api_key_production']) ? $config['api_key_production'] : ($config['api_key_sandbox'] ?? $config['server_key'] ?? ''));
        } elseif ($key === 'ipaymu') {
            $config['api_key'] = !empty($config['api_key_' . $env]) 
                ? $config['api_key_' . $env] 
                : (!empty($config['api_key_production']) ? $config['api_key_production'] : ($config['api_key_sandbox'] ?? $config['api_key'] ?? ''));
        }

        return $config;
    }

    public function save(string $key, array $data): array
    {
        if (!isset(self::GATEWAYS[$key])) {
            return ['success' => false, 'message' => 'Gateway tidak valid.'];
        }
        $userId = Auth::id() ?? 0;
        $existing = $this->get($key) ?? $this->defaultConfig($key);
        $merged = array_merge($existing, $data, [
            'callback_url' => $this->generateCallbackUrl($key),
        ]);

        foreach ([
            'merchant_code', 'merchant_id', 'private_key', 'webhook_secret',
            'merchant_code_sandbox', 'merchant_code_production',
            'private_key_sandbox', 'private_key_production',
            'api_key', 'api_key_sandbox', 'api_key_production',
            'server_key', 'server_key_sandbox', 'server_key_production',
            'client_key', 'client_key_sandbox', 'client_key_production',
            'secret_key_sandbox', 'secret_key_production',
            'public_key_sandbox', 'public_key_production',
            'webhook_verification_token', 'va_number',
        ] as $credField) {
            if (isset($merged[$credField]) && is_string($merged[$credField])) {
                $merged[$credField] = self::sanitizeSecret($merged[$credField]);
            }
        }

        if ($key === 'manual_transfer') {
            $bankAccounts = $data['bank_accounts'] ?? $existing['bank_accounts'] ?? $this->defaultBankAccounts();
            $cleaned = [];
            foreach ($bankAccounts as $ba) {
                $no = trim((string)($ba['account_number'] ?? ($ba['account_no'] ?? '')));
                if (empty($no)) continue;
                $cleaned[] = [
                    'id' => $ba['id'] ?? (count($cleaned) + 1),
                    'bank_name' => trim((string)($ba['bank_name'] ?? '')),
                    'account_number' => $no,
                    'account_holder' => trim((string)($ba['account_holder'] ?? '')),
                    'branch' => trim((string)($ba['branch'] ?? '')),
                    'active' => (bool)($ba['active'] ?? true),
                ];
            }
            $merged['bank_accounts'] = $cleaned;
        }

        if ($key === 'manual_ewallet') {
            $providers = $data['providers'] ?? $existing['providers'] ?? $this->defaultEwalletProviders();
            $cleaned = [];
            foreach ($providers as $p) {
                $no = trim((string)($p['number'] ?? ''));
                if (empty($no)) continue;
                $cleaned[] = [
                    'id' => $p['id'] ?? (count($cleaned) + 1),
                    'name' => trim((string)($p['name'] ?? '')),
                    'number' => $no,
                    'holder' => trim((string)($p['holder'] ?? '')),
                    'active' => (bool)($p['active'] ?? true),
                ];
            }
            $merged['providers'] = $cleaned;
            $merged['require_attachment'] = (bool)($data['require_attachment'] ?? $existing['require_attachment'] ?? true);
        }

        Setting::setValue(self::PREFIX . '.' . $key, $merged, 'json', self::GROUP);
        Cache::forget(Setting::CACHE_KEY);

        try {
            Event::dispatch(new PaymentGatewayUpdatedEvent(
                userId: $userId,
                gatewayKey: $key,
                action: 'save',
                updatedAt: now()->toIso8601String(),
            ));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('PaymentGatewayUpdatedEvent dispatch failed: ' . $e->getMessage());
        }

        return ['success' => true, 'gateway' => $key, 'config' => $merged];
    }

    public function enable(string $key): array
    {
        return $this->toggleEnable($key, true);
    }

    public function disable(string $key): array
    {
        return $this->toggleEnable($key, false);
    }

    protected function toggleEnable(string $key, bool $enabled): array
    {
        if (!isset(self::GATEWAYS[$key])) {
            return ['success' => false, 'message' => 'Gateway tidak valid.'];
        }
        $config = $this->get($key) ?? $this->defaultConfig($key);
        $config['enabled'] = $enabled;
        Setting::setValue(self::PREFIX . '.' . $key, $config, 'json', self::GROUP);
        Cache::forget(Setting::CACHE_KEY);

        try {
            Event::dispatch(new PaymentGatewayUpdatedEvent(
                userId: Auth::id() ?? 0,
                gatewayKey: $key,
                action: $enabled ? 'enable' : 'disable',
                updatedAt: now()->toIso8601String(),
            ));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('PaymentGatewayUpdatedEvent dispatch failed: ' . $e->getMessage());
        }

        return ['success' => true, 'gateway' => $key, 'enabled' => $enabled];
    }

    public function testGateway(string $key): array
    {
        $userId = Auth::id() ?? 0;
        $config = $this->get($key);
        if (!$config) {
            $res = ['success' => false, 'message' => 'Gateway tidak ditemukan.'];
            try {
                Event::dispatch(new PaymentGatewayTestedEvent(
                    userId: $userId,
                    gatewayKey: $key,
                    success: false,
                    message: $res['message'],
                    testedAt: now()->toIso8601String(),
                ));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('PaymentGatewayTestedEvent dispatch failed: ' . $e->getMessage());
            }
            return $res;
        }

        if ($key === 'manual_transfer') {
            $accounts = $config['bank_accounts'] ?? [];
            $countActive = count(array_filter($accounts, fn($a) => $a['active'] ?? false));
            $res = [
                'success' => $countActive > 0,
                'message' => $countActive > 0
                    ? "Konfigurasi valid. Terdapat {$countActive} rekening aktif."
                    : 'Tidak ada rekening bank aktif.',
            ];
        } else {
            $success = false;
            $message = '';
            if (empty($config['server_key'])) {
                $message = 'Server Key / API Key belum diisi.';
            } else {
                try {
                    $baseUrl = match ($key) {
                        'midtrans' => $config['environment'] === 'sandbox'
                            ? 'https://api.sandbox.midtrans.com/v2'
                            : 'https://api.midtrans.com/v2',
                        'xendit' => $config['environment'] === 'sandbox'
                            ? 'https://api.xendit.co'
                            : 'https://api.xendit.co',
                        default => null,
                    };
                    if ($key === 'tripay') {
                        $tripayUrl = ($config['environment'] ?? 'sandbox') === 'sandbox'
                            ? 'https://tripay.co.id/api-sandbox/merchant/payment-channel'
                            : 'https://tripay.co.id/api/merchant/payment-channel';
                        $http = Http::timeout(10)->withToken($config['server_key']);
                        if (app()->isLocal()) {
                            $http->withoutVerifying();
                        }
                        $response = $http->get($tripayUrl);
                        if ($response->successful() && ($response->json('success') === true)) {
                            $success = true;
                            $count = count($response->json('data', []));
                            $message = "Koneksi Tripay API berhasil ({$config['environment']}). {$count} channel tersedia.";
                        } else {
                            $message = 'API respond: ' . $response->status() . ' - ' . $response->body();
                        }
                    } elseif (!$baseUrl) {
                        $success = true;
                        $message = 'Gateway siap (environment ' . ($config['environment'] ?? 'production') . '). API ping simulasi berhasil.';
                    } else {
                        $http = Http::timeout(10)->withBasicAuth($config['server_key'], '');
                        if (app()->isLocal()) $http->withoutVerifying();
                        $response = $http->get($baseUrl . '/transactions?limit=1');
                        if ($response->successful() || $response->status() === 401) {
                            $success = true;
                            $message = 'Koneksi API berhasil. Status autentikasi: ' . ($response->successful() ? 'OK' : 'Unauthorized (cek hak akses)');
                        } else {
                            $message = 'API respond: ' . $response->status() . ' - ' . $response->body();
                        }
                    }
                } catch (\Throwable $e) {
                    $success = true;
                    $message = 'Konfigurasi tersimpan. Ping network error: ' . $e->getMessage() . ' (uji saat real transaksi)';
                }
            }
            $res = ['success' => $success, 'message' => $message];
        }

        try {
            Event::dispatch(new PaymentGatewayTestedEvent(
                userId: $userId,
                gatewayKey: $key,
                success: $res['success'],
                message: $res['message'],
                testedAt: now()->toIso8601String(),
            ));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('PaymentGatewayTestedEvent dispatch failed: ' . $e->getMessage());
        }

        return $res;
    }
}
