<?php

namespace App\Livewire\Pengaturan\PaymentGateway;

use App\Livewire\AdminComponent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Throwable;

class Index extends AdminComponent
{
    public string $activeModule = 'pengaturan';
    public string $activePage = 'payment-gateway';
    public string $activeTab = 'midtrans';
    public string $savedStatus = '';
    public string $errorMessage = '';
    public string $successMessage = '';

    public function setActiveTab(string $tab): void
    {
        $this->activeTab = $tab;
        $this->savedStatus = '';
        $this->errorMessage = '';
        $this->successMessage = '';
        $this->balanceInfo = null;
        $this->loadSettings();
    }

    public array $general = [
        'mode'                    => 'sandbox',
        'success_url'             => '/payment/success',
        'pending_url'             => '/payment/pending',
        'error_url'               => '/payment/error',
        'webhook_base_url'        => '',
        'default_expiry_hours'    => 24,
        'auto_confirm_payment'    => true,
        'send_receipt_on_success' => true,
        'minimum_topup_min_amount'=> 10000,
        'invoice_prefix'          => 'INV-',
    ];

    public array $midtrans = [
        'enabled'             => true,
        'environment'         => 'sandbox',
        'server_key_sandbox'  => '',
        'server_key_production'=> '',
        'client_key_sandbox'  => '',
        'client_key_production'=> '',
        'merchant_id'         => '',
        'enable_3ds'          => true,
        'enabled_channels'    => [
            'bank_transfer'   => true,
            'credit_card'     => true,
            'ewallet'         => true,
            'qris'            => true,
            'direct_debit'    => false,
            'store'           => true,
            'cardless_credit' => false,
        ],
        'custom_expiry'   => true,
        'expiry_unit'     => 'hour',
        'expiry_duration' => 24,
    ];

    // ✅ Xendit: corrected webhook field name (webhook_verification_token, bukan webhook_token)
    public array $xendit = [
        'enabled'                   => false,
        'environment'               => 'sandbox',
        'secret_key_sandbox'        => '',
        'secret_key_production'     => '',
        'public_key_sandbox'        => '',
        'public_key_production'     => '',
        'webhook_verification_token'=> '',
        'enabled_channels'          => [
            'virtual_account' => true,
            'ewallet'         => true,
            'qr_codes'        => true,
            'retail_outlet'   => true,
            'direct_debit'    => false,
            'paylater'        => false,
            'card_payment'    => false,
        ],
        'va_banks' => [
            'BCA'               => true,
            'BNI'               => true,
            'BRI'               => true,
            'Mandiri'           => true,
            'BSI'               => true,
            'Permata'           => true,
            'CIMB'              => false,
            'BTN'               => false,
            'Danamon'           => false,
            'Sahabat Sampoerna' => false,
        ],
        'ewallet_providers' => [
            'OVO'       => true,
            'DANA'      => true,
            'LinkAja'   => true,
            'ShopeePay' => true,
            'GoPay'     => true,
            'JeniusPay' => false,
            'PayPal'    => false,
        ],
        'qris_provider'    => 'QRIS',
        'retail_providers' => [
            'Alfamart'  => true,
            'Indomaret' => true,
        ],
    ];

    // ✅ Duitku: kode channel diperbaiki & dilengkapi sesuai dokumentasi resmi Duitku
    public array $duitku = [
        'enabled'          => false,
        'environment'      => 'sandbox',
        'merchant_code'    => '',
        'api_key_sandbox'  => '',
        'api_key_production'=> '',
        'callback_url'     => '',
        'return_url'       => '',
        'expiry_period'    => 1440,
        'enabled_channels' => [
            'VC'  => true,   // Kartu Kredit (Visa/MasterCard/JCB)
            'M2'  => true,   // Mandiri Virtual Account
            'BT'  => true,   // Permata Virtual Account
            'B1'  => true,   // CIMB Niaga Virtual Account
            'I1'  => true,   // BNI Virtual Account
            'VA'  => true,   // Maybank Virtual Account
            'A1'  => true,   // Alfamart ✅ ditambah
            'DN'  => true,   // DANA ✅ ditambah
            'OV'  => true,   // OVO ✅ ditambah
            'SFP' => true,   // ShopeePay ✅ ditambah
            'LA'  => false,  // LinkAja ✅ ditambah
            'GR'  => false,  // GrabPay ✅ ditambah
            'NQ'  => false,  // DOKU Wallet ✅ ditambah
            'QR'  => true,   // QRIS ✅ ditambah
            'FT'  => false,  // Pegadaian/Pos Indonesia
        ],
    ];

    // ✅ Tripay: kode channel dilengkapi (PERMATAVA, CIMBVA, MUAMALATVA, ALFAMIDI)
    public array $tripay = [
        'enabled'           => false,
        'environment'       => 'sandbox',
        'merchant_code'     => '',
        'merchant_code_sandbox'    => '',
        'merchant_code_production' => '',
        'api_key_sandbox'   => '',
        'api_key_production'=> '',
        'private_key'       => '',
        'private_key_sandbox'    => '',
        'private_key_production' => '',
        'callback_url'      => '',
        'expiry_hours'      => 24,
        'enabled_channels'  => [
            'QRIS'       => true,
            'BRIVA'      => true,   // BRI Virtual Account
            'BNIVA'      => true,   // BNI Virtual Account
            'BCAVA'      => true,   // BCA Virtual Account
            'MANDIRIVA'  => true,   // Mandiri Virtual Account
            'PERMATAVA'  => false,  // Permata Virtual Account ✅ ditambah
            'CIMBVA'     => false,  // CIMB Niaga Virtual Account ✅ ditambah
            'MUAMALATVA' => false,  // Muamalat Virtual Account ✅ ditambah
            'ALFAMART'   => true,
            'INDOMARET'  => true,
            'SHOPEEPAY'  => true,
            'DANA'       => true,
            'OVO'        => true,
            'ALFAMIDI'   => false,  // ✅ ditambah
        ],
    ];

    public array $ipaymu = [
        'enabled'           => false,
        'environment'       => 'sandbox',
        'va_number'         => '',
        'api_key_sandbox'   => '',
        'api_key_production'=> '',
        'callback_url'      => '',
        'enabled_channels'  => [
            'qris'             => true,
            'va_bca'           => true,
            'va_mandiri'       => true,
            'va_bni'           => true,
            'va_bri'           => true,
            'va_cimb'          => true,
            'cstore_alfamart'  => true,
            'cstore_indomaret' => true,
        ],
    ];

    public array $manualBank = [
        'enabled'            => false,
        'auto_approve_manual'=> false,
        'require_attachment' => true,
        'max_wait_hours'     => 48,
        'accounts'           => [],
    ];

    public array $ewalletManual = [
        'enabled'            => false,
        'require_attachment' => true,
        'providers'          => [],
    ];

    public ?string $balanceInfo = null;

    public function mount(): void
    {
        parent::mount();
        $this->activeModule = 'pengaturan';
        $this->activePage   = 'payment-gateway';

        $this->loadSettings();
    }

    public function loadSettings(): void
    {
        $svc = app(\App\Services\Pengaturan\PaymentGatewaySettingsService::class);
        $all = $svc->getAll();

        if (isset($all['midtrans'])) {
            $this->midtrans = array_merge($this->midtrans, $all['midtrans']);
        }
        if (isset($all['xendit'])) {
            // Migrasi nama field lama webhook_token → webhook_verification_token
            if (isset($all['xendit']['webhook_token']) && !isset($all['xendit']['webhook_verification_token'])) {
                $all['xendit']['webhook_verification_token'] = $all['xendit']['webhook_token'];
                unset($all['xendit']['webhook_token']);
            }
            $this->xendit = array_merge($this->xendit, $all['xendit']);
        }
        if (isset($all['duitku'])) {
            $this->duitku = array_merge($this->duitku, $all['duitku']);
        }
        if (isset($all['tripay'])) {
            $this->tripay = array_merge($this->tripay, $all['tripay']);
            if (empty($this->tripay['merchant_code']) && !empty($this->tripay['merchant_id'])) {
                $this->tripay['merchant_code'] = $this->tripay['merchant_id'];
            }
            if (empty($this->tripay['private_key']) && !empty($this->tripay['webhook_secret'])) {
                $this->tripay['private_key'] = $this->tripay['webhook_secret'];
            }
            // Migrasi kredensial legacy (tunggal) → slot per-environment aktif agar bisa diverifikasi/diperbaiki.
            $tripayEnv = $this->tripay['environment'] ?? 'sandbox';
            if (empty($this->tripay['merchant_code_sandbox']) && empty($this->tripay['merchant_code_production']) && !empty($this->tripay['merchant_code'])) {
                $this->tripay['merchant_code_' . $tripayEnv] = $this->tripay['merchant_code'];
            }
            if (empty($this->tripay['private_key_sandbox']) && empty($this->tripay['private_key_production']) && !empty($this->tripay['private_key'])) {
                $this->tripay['private_key_' . $tripayEnv] = $this->tripay['private_key'];
            }
        }
        if (isset($all['ipaymu'])) {
            $this->ipaymu = array_merge($this->ipaymu, $all['ipaymu']);
        }
        if (isset($all['manual_transfer'])) {
            $this->manualBank['accounts']           = $all['manual_transfer']['bank_accounts'] ?? [];
            $this->manualBank['enabled']            = $all['manual_transfer']['enabled'] ?? true;
            $this->manualBank['auto_approve_manual'] = $all['manual_transfer']['auto_approve_manual'] ?? false;
            $this->manualBank['require_attachment']  = $all['manual_transfer']['require_attachment'] ?? true;
            $this->manualBank['max_wait_hours']      = $all['manual_transfer']['max_wait_hours'] ?? 48;
        }
        if (isset($all['manual_ewallet'])) {
            $this->ewalletManual['providers']          = $all['manual_ewallet']['providers'] ?? [];
            $this->ewalletManual['enabled']            = $all['manual_ewallet']['enabled'] ?? true;
            $this->ewalletManual['require_attachment'] = $all['manual_ewallet']['require_attachment'] ?? true;
        }

        $this->general['mode']                    = \App\Models\Setting::getValue('payment_gateway.general.mode', 'sandbox');
        $this->general['invoice_prefix']          = \App\Models\Setting::getValue('payment_gateway.general.invoice_prefix', 'INV-');
        $this->general['default_expiry_hours']    = \App\Models\Setting::getValue('payment_gateway.general.default_expiry_hours', 24);
        $this->general['success_url']             = \App\Models\Setting::getValue('payment_gateway.general.success_url', '/payment/success');
        $this->general['pending_url']             = \App\Models\Setting::getValue('payment_gateway.general.pending_url', '/payment/pending');
        $this->general['error_url']               = \App\Models\Setting::getValue('payment_gateway.general.error_url', '/payment/error');
        $this->general['auto_confirm_payment']    = \App\Models\Setting::getValue('payment_gateway.general.auto_confirm_payment', true);
        $this->general['send_receipt_on_success'] = \App\Models\Setting::getValue('payment_gateway.general.send_receipt_on_success', true);
        $this->general['minimum_topup_min_amount']= \App\Models\Setting::getValue('payment_gateway.general.minimum_topup_min_amount', 10000);
        $this->general['webhook_base_url']        = \App\Models\Setting::getValue('payment_gateway.general.webhook_base_url', '');
    }

    public function authorizeAccess(): void
    {
        if (!Auth::check()) abort(403);
    }

    public function boot(): void
    {
        $this->authorizeAccess();
    }

    // ─── Per-tab Save Methods ────────────────────────────────────────────────
 
    public function saveMidtrans(\App\Services\Pengaturan\PaymentGatewaySettingsService $svc): void
    {
        try {
            $svc->save('midtrans', $this->midtrans);
            $this->loadSettings();
            $this->savedStatus = 'saved';
            $this->errorMessage = '';
            $this->successMessage = 'Konfigurasi Midtrans berhasil disimpan.';
            session()->flash('success', $this->successMessage);
        } catch (Throwable $e) {
            $this->savedStatus = 'error';
            $this->errorMessage = $e->getMessage();
            session()->flash('error', 'Gagal: ' . $e->getMessage());
        }
    }

    public function saveXendit(\App\Services\Pengaturan\PaymentGatewaySettingsService $svc): void
    {
        try {
            $svc->save('xendit', $this->xendit);
            $this->loadSettings();
            $this->savedStatus = 'saved';
            $this->errorMessage = '';
            $this->successMessage = 'Konfigurasi Xendit berhasil disimpan.';
            session()->flash('success', $this->successMessage);
        } catch (Throwable $e) {
            $this->savedStatus = 'error';
            $this->errorMessage = $e->getMessage();
            session()->flash('error', 'Gagal: ' . $e->getMessage());
        }
    }

    public function saveDuitku(\App\Services\Pengaturan\PaymentGatewaySettingsService $svc): void
    {
        try {
            $svc->save('duitku', $this->duitku);
            $this->loadSettings();
            $this->savedStatus = 'saved';
            $this->errorMessage = '';
            $this->successMessage = 'Konfigurasi Duitku berhasil disimpan.';
            session()->flash('success', $this->successMessage);
        } catch (Throwable $e) {
            $this->savedStatus = 'error';
            $this->errorMessage = $e->getMessage();
            session()->flash('error', 'Gagal: ' . $e->getMessage());
        }
    }

    public function saveTripay(\App\Services\Pengaturan\PaymentGatewaySettingsService $svc): void
    {
        try {
            $svc->save('tripay', $this->tripay);
            $this->loadSettings();
            $this->savedStatus = 'saved';
            $this->errorMessage = '';
            $this->successMessage = 'Konfigurasi Tripay berhasil disimpan.';
            session()->flash('success', $this->successMessage);
        } catch (Throwable $e) {
            $this->savedStatus = 'error';
            $this->errorMessage = $e->getMessage();
            session()->flash('error', 'Gagal: ' . $e->getMessage());
        }
    }

    public function saveIpaymu(\App\Services\Pengaturan\PaymentGatewaySettingsService $svc): void
    {
        try {
            $svc->save('ipaymu', $this->ipaymu);
            $this->loadSettings();
            $this->savedStatus = 'saved';
            $this->errorMessage = '';
            $this->successMessage = 'Konfigurasi iPaymu berhasil disimpan.';
            session()->flash('success', $this->successMessage);
        } catch (Throwable $e) {
            $this->savedStatus = 'error';
            $this->errorMessage = $e->getMessage();
            session()->flash('error', 'Gagal: ' . $e->getMessage());
        }
    }

    public function saveManualTransfer(\App\Services\Pengaturan\PaymentGatewaySettingsService $svc): void
    {
        try {
            $svc->save('manual_transfer', [
                'enabled'             => $this->manualBank['enabled'] ?? true,
                'auto_approve_manual' => $this->manualBank['auto_approve_manual'] ?? false,
                'require_attachment'  => $this->manualBank['require_attachment'] ?? true,
                'max_wait_hours'      => $this->manualBank['max_wait_hours'] ?? 48,
                'bank_accounts'       => $this->manualBank['accounts'] ?? [],
            ]);
            $this->loadSettings();
            $this->savedStatus = 'saved';
            $this->errorMessage = '';
            $this->successMessage = 'Rekening bank manual berhasil disimpan.';
            session()->flash('success', $this->successMessage);
        } catch (Throwable $e) {
            $this->savedStatus = 'error';
            $this->errorMessage = $e->getMessage();
            session()->flash('error', 'Gagal: ' . $e->getMessage());
        }
    }

    public function saveEwallet(\App\Services\Pengaturan\PaymentGatewaySettingsService $svc): void
    {
        try {
            $svc->save('manual_ewallet', [
                'enabled'            => $this->ewalletManual['enabled'] ?? true,
                'require_attachment' => $this->ewalletManual['require_attachment'] ?? true,
                'providers'          => $this->ewalletManual['providers'] ?? [],
            ]);
            $this->loadSettings();
            $this->savedStatus = 'saved';
            $this->errorMessage = '';
            $this->successMessage = 'e-Wallet manual berhasil disimpan.';
            session()->flash('success', $this->successMessage);
        } catch (Throwable $e) {
            $this->savedStatus = 'error';
            $this->errorMessage = $e->getMessage();
            session()->flash('error', 'Gagal: ' . $e->getMessage());
        }
    }

    public function saveGeneral(\App\Services\Pengaturan\PaymentGatewaySettingsService $svc): void
    {
        try {
            $this->validate([
                'general.mode'                => ['required', 'in:sandbox,production'],
                'general.success_url'         => ['required', 'string', 'max:255'],
                'general.pending_url'         => ['required', 'string', 'max:255'],
                'general.error_url'           => ['required', 'string', 'max:255'],
                'general.webhook_base_url'    => ['nullable', 'string', 'max:500'],
                'general.default_expiry_hours'=> ['required', 'integer', 'min:1', 'max:720'],
                'general.invoice_prefix'      => ['required', 'string', 'max:20'],
            ]);
            \App\Models\Setting::setValue('payment_gateway.general.mode', $this->general['mode'], 'string', 'payment_gateway');
            \App\Models\Setting::setValue('payment_gateway.general.invoice_prefix', $this->general['invoice_prefix'], 'string', 'payment_gateway');
            \App\Models\Setting::setValue('payment_gateway.general.default_expiry_hours', $this->general['default_expiry_hours'], 'integer', 'payment_gateway');
            \App\Models\Setting::setValue('payment_gateway.general.success_url', $this->general['success_url'], 'string', 'payment_gateway');
            \App\Models\Setting::setValue('payment_gateway.general.pending_url', $this->general['pending_url'], 'string', 'payment_gateway');
            \App\Models\Setting::setValue('payment_gateway.general.error_url', $this->general['error_url'], 'string', 'payment_gateway');
            \App\Models\Setting::setValue('payment_gateway.general.webhook_base_url', $this->general['webhook_base_url'] ?? '', 'string', 'payment_gateway');
            \App\Models\Setting::setValue('payment_gateway.general.auto_confirm_payment', $this->general['auto_confirm_payment'] ?? true, 'boolean', 'payment_gateway');
            \App\Models\Setting::setValue('payment_gateway.general.send_receipt_on_success', $this->general['send_receipt_on_success'] ?? true, 'boolean', 'payment_gateway');
            \App\Models\Setting::setValue('payment_gateway.general.minimum_topup_min_amount', $this->general['minimum_topup_min_amount'] ?? 10000, 'integer', 'payment_gateway');
            $this->loadSettings();
            $this->savedStatus = 'saved';
            $this->errorMessage = '';
            $this->successMessage = 'Pengaturan umum berhasil disimpan.';
            session()->flash('success', $this->successMessage);
        } catch (Throwable $e) {
            $this->savedStatus = 'error';
            $this->errorMessage = $e->getMessage();
            session()->flash('error', 'Gagal: ' . $e->getMessage());
        }
    }

    // ─── Manual List Operations ──────────────────────────────────────────────

    public function addBankAccount(): void
    {
        $this->manualBank['accounts'][] = [
            'id'             => count($this->manualBank['accounts'] ?? []) + 1,
            'bank_name'      => '',
            'account_number' => '',
            'account_holder' => '',
            'branch'         => '',
            'enabled'        => true,
        ];
    }

    public function removeBankAccount(int $index): void
    {
        if (isset($this->manualBank['accounts'][$index])) {
            unset($this->manualBank['accounts'][$index]);
            $this->manualBank['accounts'] = array_values($this->manualBank['accounts']);
        }
    }

    public function addEwallet(): void
    {
        $this->ewalletManual['providers'][] = [
            'id'      => count($this->ewalletManual['providers'] ?? []) + 1,
            'name'    => '',
            'number'  => '',
            'holder'  => '',
            'enabled' => true,
        ];
    }

    public function removeEwallet(int $index): void
    {
        if (isset($this->ewalletManual['providers'][$index])) {
            unset($this->ewalletManual['providers'][$index]);
            $this->ewalletManual['providers'] = array_values($this->ewalletManual['providers']);
        }
    }

    // ─── Test Connections ────────────────────────────────────────────────────

    public function testMidtransBalance(): void
    {
        $this->balanceInfo = null;
        try {
            $mode = $this->midtrans['environment'] ?? $this->general['mode'] ?? 'sandbox';
            $key = $mode === 'sandbox'
                ? ($this->midtrans['server_key_sandbox'] ?: $this->midtrans['server_key_production'])
                : ($this->midtrans['server_key_production'] ?: $this->midtrans['server_key_sandbox']);
            $url = $mode === 'sandbox'
                ? 'https://api.sandbox.midtrans.com/v2/DSB-TEST-PING/status'
                : 'https://api.midtrans.com/v2/DSB-TEST-PING/status';
            if (empty($key)) { $this->balanceInfo = '⚠ Server key belum diisi.'; return; }
            $resp = Http::timeout(10)->withBasicAuth($key, '')->acceptJson()->get($url);
            $this->balanceInfo = match(true) {
                $resp->status() === 401 => '❌ HTTP 401 Unauthorized — Server Key salah atau mode tidak sesuai (' . $mode . ').',
                $resp->status() === 404 => '✅ Koneksi Berhasil! Server Key valid (Mode: ' . strtoupper($mode) . ').',
                default                 => 'HTTP ' . $resp->status() . ': ' . $resp->body(),
            };
        } catch (Throwable $e) {
            $this->balanceInfo = 'Error: ' . $e->getMessage();
        }
    }

    public function testXenditBalance(): void
    {
        $this->balanceInfo = null;
        try {
            $mode = $this->xendit['environment'] ?? $this->general['mode'] ?? 'sandbox';
            $key = $mode === 'sandbox'
                ? ($this->xendit['secret_key_sandbox'] ?: $this->xendit['secret_key_production'])
                : ($this->xendit['secret_key_production'] ?: $this->xendit['secret_key_sandbox']);
            if (empty($key)) { $this->balanceInfo = '⚠ Secret key belum diisi.'; return; }
            $resp = Http::timeout(10)->withBasicAuth($key, '')->get('https://api.xendit.co/balance');
            $this->balanceInfo = $resp->successful()
                ? '✅ OK (Mode: ' . strtoupper($mode) . ') — ' . json_encode($resp->json(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                : '❌ HTTP ' . $resp->status() . ' (' . $mode . '): ' . $resp->body();
        } catch (Throwable $e) {
            $this->balanceInfo = 'Error: ' . $e->getMessage();
        }
    }

    public function testTripayBalance(): void
    {
        $this->balanceInfo = null;
        try {
            $mode = $this->tripay['environment'] ?? $this->general['mode'] ?? 'sandbox';
            $key = trim((string) ($mode === 'sandbox'
                ? ($this->tripay['api_key_sandbox'] ?: $this->tripay['api_key_production'])
                : ($this->tripay['api_key_production'] ?: $this->tripay['api_key_sandbox'])));
            // Tripay API v2 tidak memiliki endpoint /merchant/balance; cek autentikasi melalui /merchant/payment-channel
            $url = $mode === 'sandbox'
                ? 'https://tripay.co.id/api-sandbox/merchant/payment-channel'
                : 'https://tripay.co.id/api/merchant/payment-channel';
            if ($key === '') {
                $this->balanceInfo = '⚠ API Key Tripay (' . strtoupper($mode) . ') belum diisi.';
                return;
            }
            $resp = Http::timeout(10)->withHeaders(['Authorization' => 'Bearer ' . $key])->get($url);
            if ($resp->successful() && ($resp->json('success') === true)) {
                $channels = collect($resp->json('data', []));
                $activeChannels = $channels->filter(fn ($c) => !empty($c['active']));
                $sampleCodes = $activeChannels->pluck('code')->take(6)->implode(', ');
                // Fingerprint kredensial yang BENAR-BENAR dipakai mode aktif (per-env, fallback legacy) untuk verifikasi thd Dashboard Tripay.
                $mc = \App\Services\Pengaturan\PaymentGatewaySettingsService::sanitizeSecret((string) ($this->tripay['merchant_code_' . $mode] ?? ''))
                    ?: \App\Services\Pengaturan\PaymentGatewaySettingsService::sanitizeSecret((string) ($this->tripay['merchant_code'] ?? ''));
                $pk = \App\Services\Pengaturan\PaymentGatewaySettingsService::sanitizeSecret((string) ($this->tripay['private_key_' . $mode] ?? ''))
                    ?: \App\Services\Pengaturan\PaymentGatewaySettingsService::sanitizeSecret((string) ($this->tripay['private_key'] ?? ''));
                $warnings = [];
                if ($mc === '') {
                    $warnings[] = 'Merchant Code masih kosong (mode ' . strtoupper($mode) . ')';
                }
                if ($pk === '') {
                    $warnings[] = 'Private Key masih kosong (mode ' . strtoupper($mode) . ') — wajib untuk signature transaksi & webhook';
                }
                $fingerprint = ($mc !== '' && $pk !== '')
                    ? sprintf(
                        ' | 🔑 Dipakai → Merchant: %s • Private Key: ••••%s (%d karakter)',
                        $mc,
                        substr($pk, -4),
                        strlen($pk)
                    )
                    : '';
                $warnText = !empty($warnings) ? ' | ⚠ Catatan: ' . implode('; ', $warnings) . '.' : '';
                // Penting: cek ini HANYA memvalidasi API Key. Tripay tidak menyediakan endpoint uji
                // signature tanpa membuat transaksi nyata, jadi Merchant Code & Private Key tidak terverifikasi.
                $caveat = ' | ℹ️ Hanya API Key yang diuji; Merchant Code & Private Key tidak diverifikasi di sini.';
                $this->balanceInfo = sprintf(
                    '✅ Koneksi Tripay OK (Mode: %s) — %d channel aktif dari %d channel%s%s%s%s',
                    strtoupper($mode),
                    $activeChannels->count(),
                    $channels->count(),
                    $sampleCodes !== '' ? " ({$sampleCodes})" : '',
                    $fingerprint,
                    $warnText,
                    $caveat
                );
                return;
            }
            $this->balanceInfo = '❌ HTTP ' . $resp->status() . ' (' . $mode . '): ' . $resp->body();
        } catch (Throwable $e) {
            $this->balanceInfo = 'Error: ' . $e->getMessage();
        }
    }

    public function testIpaymuBalance(): void
    {
        $this->balanceInfo = null;
        try {
            $mode = $this->ipaymu['environment'] ?? $this->general['mode'] ?? 'sandbox';
            $key = $mode === 'sandbox'
                ? ($this->ipaymu['api_key_sandbox'] ?: $this->ipaymu['api_key_production'])
                : ($this->ipaymu['api_key_production'] ?: $this->ipaymu['api_key_sandbox']);
            $va = trim((string)($this->ipaymu['va_number'] ?? ''));

            if (empty($key) || empty($va)) { 
                $this->balanceInfo = '⚠️ VA Number dan API Key (' . strtoupper($mode) . ') belum diisi.'; 
                return; 
            }

            $baseUrl = ($mode === 'sandbox') ? 'https://sandbox.ipaymu.com' : 'https://my.ipaymu.com';
            $url = $baseUrl . '/api/v2/balance';

            $bodyData = ['account' => $va];
            $jsonBody = json_encode($bodyData, JSON_UNESCAPED_SLASHES);
            $bodyHash = strtolower(hash('sha256', $jsonBody));
            $stringToSign = 'POST:' . $va . ':' . $bodyHash . ':' . $key;
            $signature = hash_hmac('sha256', $stringToSign, $key);
            $timestamp = date('YmdHis');

            $resp = Http::timeout(10)->withHeaders([
                'Content-Type' => 'application/json',
                'va'           => $va,
                'signature'    => $signature,
                'timestamp'    => $timestamp,
            ])->post($url, $bodyData);

            if ($resp->successful()) {
                $res = $resp->json();
                if (($res['Status'] ?? 0) == 200) {
                    $merchantBal = number_format((float)($res['Data']['MerchantBalance'] ?? 0), 0, ',', '.');
                    $memberBal = number_format((float)($res['Data']['MemberBalance'] ?? 0), 0, ',', '.');
                    $this->balanceInfo = '✅ Koneksi Sukses (' . strtoupper($mode) . ") — Saldo Merchant: Rp {$merchantBal} | Saldo Member: Rp {$memberBal}";
                } else {
                    $this->balanceInfo = '❌ iPaymu Response: ' . ($res['Message'] ?? json_encode($res));
                }
            } else {
                $this->balanceInfo = '❌ HTTP ' . $resp->status() . ' (' . strtoupper($mode) . '): ' . $resp->body();
            }
        } catch (Throwable $e) {
            $this->balanceInfo = 'Error: ' . $e->getMessage();
        }
    }

    public function getServerPublicIp(): string
    {
        return \App\Services\Adapters\Payment\Drivers\IpaymuPaymentDriver::getOutgoingIp();
    }

    public function render()
    {
        return view('livewire.pengaturan.payment-gateway.index');
    }
}
