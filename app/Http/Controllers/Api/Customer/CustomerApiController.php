<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\HotspotActiveSession;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\OnlineSession;
use App\Models\ISP\PppActiveSession;
use App\Models\ISP\RadiusAccounting;
use App\Models\Notification\Notification;
use App\Models\Setting;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Services\Adapters\Payment\PaymentOrchestrationService;
use App\Services\CustomerPortal\CustomerBillingService;
use App\Services\CustomerPortal\CustomerDashboardService;
use App\Services\CustomerPortal\CustomerProfileService;
use App\Services\CustomerPortal\CustomerSelfServiceService;
use App\Services\CustomerPortal\CustomerSupportService;
use App\Services\ISP\Session\SessionKickService;
use App\Services\Pengaturan\PaymentGatewaySettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class CustomerApiController extends Controller
{
    public function __construct(
        protected CustomerDashboardService $dashboardService,
        protected CustomerBillingService $billingService,
        protected CustomerSelfServiceService $selfService,
        protected CustomerSupportService $supportService,
        protected CustomerProfileService $profileService
    ) {}

    /**
     * Resolve Customer entity for the authenticated user.
     */
    protected function getAuthenticatedCustomer(User $user): ?Customer
    {
        // 1. Prioritaskan pencocokan persis berdasarkan kode pelanggan akun yang TIDAK terhapus (soft-deleted)
        $code = trim((string) ($user->customer_code ?: $user->username));
        if ($code !== '') {
            $customer = Customer::withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->whereRaw('LOWER(code) = ?', [mb_strtolower($code)])
                ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
                ->first();
            if ($customer) {
                if ($customer->user_id !== $user->id) {
                    $customer->update(['user_id' => $user->id]);
                }
                return $customer;
            }
        }

        // 2. Lookup berdasarkan relasi user_id langsung (non-trashed)
        $customer = Customer::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('user_id', $user->id)
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->first();
        if ($customer) {
            return $customer;
        }

        // 3. Fallback lookup via telepon atau email (non-trashed)
        return Customer::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where(function ($q) use ($user) {
                if (!empty($user->whatsapp)) {
                    $q->where('phone', $user->whatsapp);
                }
                if (!empty($user->email)) {
                    $q->orWhere('email', $user->email);
                }
            })
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->first();
    }

    /**
     * Customer Login API (Multi-identifier: Code, Phone, Email, PPPoE).
     */
    public function login(Request $request): JsonResponse
    {
        $identity = trim((string) ($request->input('login') ?? $request->input('identifier') ?? $request->input('username') ?? ''));

        if ($identity === '') {
            return response()->json([
                'success' => false,
                'message' => 'ID Pelanggan, nomor HP, email, atau PPPoE wajib diisi.',
                'errors' => [
                    'login' => ['Field login / identifier wajib diisi.'],
                ],
            ], 422);
        }

        $request->validate([
            'password' => 'required|string',
            'device_name' => 'nullable|string',
        ]);

        $password = (string) $request->input('password');
        $throttleKey = 'customer-login:' . Str::lower($identity) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return response()->json([
                'success' => false,
                'message' => "Terlalu banyak percobaan login. Silakan hubungi admin atau coba lagi dalam {$seconds} detik.",
            ], 429);
        }

        $user = $this->resolveCustomerIdentity($identity);

        if (!$user) {
            RateLimiter::hit($throttleKey, 60);
            return response()->json([
                'success' => false,
                'message' => 'Identitas pelanggan atau akun tidak ditemukan.',
            ], 401);
        }

        $linkedCustomer = $this->getAuthenticatedCustomer($user);

        // Auto-heal users.is_active apabila Customer CRM masih ada (belum dihapus) dan bukan terminated/inactive murni
        if (isset($user->is_active) && !$user->is_active) {
            $canAutoActivate = false;
            if ($linkedCustomer) {
                $custStatus = strtolower((string) ($linkedCustomer->status ?? 'active'));
                $hasActiveNetworkService = CustomerService::withoutGlobalScopes()
                    ->whereNull('deleted_at')
                    ->where('customer_id', $linkedCustomer->id)
                    ->whereIn('status', ['active', 'suspended', 'suspend', 'isolated'])
                    ->exists();
                if (!in_array($custStatus, ['terminated', 'inactive'], true) || $hasActiveNetworkService) {
                    $canAutoActivate = true;
                }
            }

            if ($canAutoActivate) {
                $user->update(['is_active' => true]);
                $user->refresh();
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Akun pelanggan nonaktif. Silakan hubungi admin ISP.',
                ], 403);
            }
        }

        // Validate password (with encrypted portal password & PPPoE/Hotspot service password fallback)
        $passwordValid = Hash::check($password, $user->password);

        if (!$passwordValid) {
            $storedPlain = \App\Services\CustomerPortal\CustomerCredentialService::getPlainPortalPassword($user, $linkedCustomer);
            if ($storedPlain !== null && $storedPlain !== '123456' && hash_equals($storedPlain, $password)) {
                $user->update(['password' => Hash::make($password)]);
                $passwordValid = true;
            }
        }

        if (!$passwordValid) {
            $customer = $linkedCustomer ?: $this->getAuthenticatedCustomer($user);
            if ($customer) {
                $service = CustomerService::withoutGlobalScopes()
                    ->whereNull('deleted_at')
                    ->where('customer_id', $customer->id)
                    ->first();

                $candidatePasswords = [];
                if ($service && !empty($service->password) && $service->password !== '123456') {
                    $candidatePasswords[] = (string) $service->password;
                }
                if ($service) {
                    $pppoePass = \App\Models\ISP\PPPoEUser::withoutGlobalScopes()
                        ->whereNull('deleted_at')
                        ->where('customer_service_id', $service->id)
                        ->value('password');
                    if (!empty($pppoePass) && $pppoePass !== '123456') {
                        $candidatePasswords[] = (string) $pppoePass;
                    }
                    $hotspotPass = \App\Models\ISP\HotspotUser::withoutGlobalScopes()
                        ->whereNull('deleted_at')
                        ->where('customer_service_id', $service->id)
                        ->value('password');
                    if (!empty($hotspotPass) && $hotspotPass !== '123456') {
                        $candidatePasswords[] = (string) $hotspotPass;
                    }
                }

                foreach ($candidatePasswords as $cand) {
                    if ($cand === $password) {
                        \App\Services\CustomerPortal\CustomerCredentialService::storePortalPassword($user, $customer, $password, $service);
                        $passwordValid = true;
                        break;
                    }
                }
            }
        }

        if (!$passwordValid) {
            RateLimiter::hit($throttleKey, 60);
            return response()->json([
                'success' => false,
                'message' => 'Kata sandi tidak sesuai.',
            ], 401);
        }

        RateLimiter::clear($throttleKey);

        // Ensure customer role
        if (!$user->hasRole('customer')) {
            $role = \App\Models\Role::where('name', 'customer')->first();
            if ($role) {
                $user->roles()->syncWithoutDetaching([$role->id]);
            }
        }

        $customer = $this->getAuthenticatedCustomer($user);

        // Issue Sanctum token
        $tokenName = 'dsbilling-customer-' . ($request->input('device_name') ?? 'android');
        $tokenResult = $user->createToken($tokenName, ['customer']);

        Log::info("Mobile Customer Login: User #{$user->id} ({$user->name}) Customer #{$customer?->id}");

        $customerPayload = $customer ? [
            'id' => $customer->id,
            'customer_id' => $customer->code,
            'code' => $customer->code,
            'name' => $customer->name,
            'phone' => $customer->phone,
            'address' => $customer->address,
            'status' => $customer->status,
        ] : [
            'id' => $user->id,
            'customer_id' => $user->customer_code ?? $user->username,
            'code' => $user->customer_code ?? $user->username,
            'name' => $user->name,
            'phone' => $user->whatsapp,
            'address' => null,
            'status' => 'active',
        ];

        $userPayload = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'whatsapp' => $user->whatsapp,
            'customer_code' => $customer?->code ?? $user->customer_code,
            'needs_password_change' => empty($user->password_changed_at),
        ];

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'token' => $tokenResult->plainTextToken,
            'token_type' => 'Bearer',
            'server_url' => $request->getSchemeAndHttpHost(),
            'user' => $userPayload,
            'customer' => $customerPayload,
            'data' => [
                'token' => $tokenResult->plainTextToken,
                'token_type' => 'Bearer',
                'server_url' => $request->getSchemeAndHttpHost(),
                'customer' => $customerPayload,
                'user' => $userPayload,
            ],
        ]);
    }

    /**
     * Resolve Customer User from Code, WA, Email, or PPPoE Username.
     */
    protected function resolveCustomerIdentity(string $identity): ?User
    {
        $lower = mb_strtolower(trim($identity));

        // 1. By Customer Code or display_id in customers table (non-trashed prioritized)
        $customer = Customer::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(code) = ?', [$lower])
            ->first();

        if (!$customer && is_numeric($identity)) {
            if (strlen($identity) >= 9) {
                $idSuffix = (int) substr($identity, 8);
                if ($idSuffix > 0) {
                    $customer = Customer::withoutGlobalScopes()->whereNull('deleted_at')->find($idSuffix);
                }
            } else {
                $customer = Customer::withoutGlobalScopes()->whereNull('deleted_at')->find((int) $identity);
            }
        }

        // 2. If not matched by Customer code, try CustomerService / PPPoEUser / HotspotUser username
        if (!$customer) {
            $cs = CustomerService::withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->whereRaw('LOWER(username) = ?', [$lower])
                ->first();
            if (!$cs) {
                $pppoe = \App\Models\ISP\PPPoEUser::withoutGlobalScopes()
                    ->whereNull('deleted_at')
                    ->whereRaw('LOWER(username) = ?', [$lower])
                    ->first();
                $cs = $pppoe?->customerService;
            }
            if (!$cs) {
                $hotspot = \App\Models\ISP\HotspotUser::withoutGlobalScopes()
                    ->whereNull('deleted_at')
                    ->whereRaw('LOWER(username) = ?', [$lower])
                    ->first();
                $cs = $hotspot?->customerService;
            }
            if ($cs && $cs->customer_id) {
                $customer = Customer::withoutGlobalScopes()->whereNull('deleted_at')->find($cs->customer_id);
            }
        }

        if ($customer) {
            // Prioritas 1 (SSOT): Gunakan User yang ditautkan langsung pada $customer->user_id
            if ($customer->user_id) {
                $u = User::find($customer->user_id);
                if ($u) {
                    return $u;
                }
            }

            $targetCode = trim((string) ($customer->code ?: $identity));

            // Prioritas 2: Cari User yang memiliki username atau customer_code yang cocok persis dengan customer code ini
            $u = User::where(function ($q) use ($targetCode) {
                $q->whereRaw('LOWER(username) = ?', [mb_strtolower($targetCode)])
                  ->orWhereRaw('LOWER(customer_code) = ?', [mb_strtolower($targetCode)]);
            })->first();

            if ($u) {
                if ($customer->user_id !== $u->id) {
                    $customer->update(['user_id' => $u->id]);
                }
                return $u;
            }

            // Prioritas 3: Buat User baru khusus untuk customer ini jika belum ada
            $service = CustomerService::withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->where('customer_id', $customer->id)
                ->first();
            $rawServicePass = !empty($service?->password) ? (string) $service->password : '';
            $defaultPass = ($rawServicePass !== '' && $rawServicePass !== '123456' && !str_starts_with($rawServicePass, '$2'))
                ? $rawServicePass
                : \App\Services\CustomerPortal\CustomerCredentialService::generatePassword();
            $res = app(\App\Services\CustomerPortal\CustomerCredentialService::class)
                ->syncPortalAccountForCustomer($customer, [
                    'pppoe_username' => $service?->username,
                ], $defaultPass, $service);

            return $res['user'];
        }

        // 3. Direct Users table lookup (phone / email / username / customer_code)
        $cleanPhone = preg_replace('/[^0-9]/', '', $identity);
        $phone0 = str_starts_with($cleanPhone, '62') ? '0' . substr($cleanPhone, 2) : $cleanPhone;
        $phone62 = str_starts_with($cleanPhone, '0') ? '62' . substr($cleanPhone, 1) : $cleanPhone;

        return User::whereRaw('LOWER(email) = ?', [$lower])
            ->orWhereRaw('LOWER(username) = ?', [$lower])
            ->orWhereRaw('LOWER(customer_code) = ?', [$lower])
            ->orWhere('whatsapp', $identity)
            ->when($cleanPhone !== '', fn($q) => $q->orWhere('whatsapp', $phone0)->orWhere('whatsapp', $phone62))
            ->first();
    }

    /**
     * Customer Logout API.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Sesi berhasil diakhiri.',
        ]);
    }

    /**
     * Authenticated Customer Me API.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $customer = $this->getAuthenticatedCustomer($user);

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'whatsapp' => $user->whatsapp,
                'customer_code' => $customer?->code ?? $user->customer_code,
                'needs_password_change' => empty($user->password_changed_at),
            ],
            'customer' => $customer ? [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'address' => $customer->address,
                'status' => $customer->status,
                'latitude' => $customer->latitude,
                'longitude' => $customer->longitude,
            ] : null,
        ]);
    }

    /**
     * Resolve customer ONU, linked ACSDevice, and live/cached GenieACS telemetry consistently
     * for dashboard, Wi-Fi settings, and connected devices endpoints.
     */
    protected function resolveCustomerOnuTelemetry(
        Customer $customer,
        ?CustomerService $primaryService = null,
        ?\App\Models\ISP\PPPoEUser $pppoeUser = null,
        bool $isHotspotService = false,
        bool $freshLive = false
    ): array {
        $service = ($primaryService && !empty($primaryService->onu_id))
            ? $primaryService
            : (CustomerService::withoutGlobalScopes()
                ->where('customer_id', $customer->id)
                ->whereNotNull('onu_id')
                ->with(['onu', 'acsDevice', 'pppoeUser'])
                ->first() ?? $primaryService);

        if (!$service) {
            $service = CustomerService::withoutGlobalScopes()
                ->where('customer_id', $customer->id)
                ->with(['onu', 'acsDevice', 'pppoeUser'])
                ->first();
        }

        $onu = $service?->onu;
        if (!$onu && !empty($service?->onu_id)) {
            $onu = \App\Models\ISP\Onu::withoutGlobalScopes()->find($service->onu_id);
        }

        $acsDevice = null;
        if ($service) {
            $acsDevice = $service->relationLoaded('acsDevice')
                ? $service->acsDevice
                : \App\Models\ACS\ACSDevice::withoutGlobalScopes()->where('customer_service_id', $service->id)->first();
        }

        if (!$acsDevice && $onu) {
            $snUpper = strtoupper(trim((string) $onu->serial_number));
            $acsDevice = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                ->where(function ($q) use ($onu, $snUpper) {
                    $q->where('onu_id', $onu->id);
                    if (!empty($onu->genieacs_device_id)) {
                        $q->orWhere('uuid', $onu->genieacs_device_id);
                    }
                    if ($snUpper !== '') {
                        $q->orWhereRaw('UPPER(serial_number) = ?', [$snUpper]);
                    }
                })
                ->first();
        }

        // Fallback lookup via PPPoE username inside acs_devices.notes/attrs or customer_services
        if (!$acsDevice) {
            $serviceIds = CustomerService::withoutGlobalScopes()
                ->where('customer_id', $customer->id)
                ->pluck('id');
            if ($serviceIds->isNotEmpty()) {
                $acsDevice = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                    ->whereIn('customer_service_id', $serviceIds)
                    ->first();
            }
        }

        // Auto-heal ONU <-> ACSDevice <-> CustomerService relation if discovered
        if (!$onu && $acsDevice?->onu_id) {
            $onu = \App\Models\ISP\Onu::withoutGlobalScopes()->find($acsDevice->onu_id);
        }
        if (!$onu && !empty($acsDevice?->serial_number)) {
            $snUpper = strtoupper(trim((string) $acsDevice->serial_number));
            $onu = \App\Models\ISP\Onu::withoutGlobalScopes()
                ->whereRaw('UPPER(serial_number) = ?', [$snUpper])
                ->first();
        }
        if ($onu && $service && empty($service->onu_id)) {
            try { $service->update(['onu_id' => $onu->id]); } catch (\Throwable) {}
        }
        if ($onu && $acsDevice && empty($acsDevice->onu_id)) {
            try { $acsDevice->update(['onu_id' => $onu->id]); } catch (\Throwable) {}
        }

        $parsed = [
            'model' => null,
            'serial_number' => null,
            'rx_power' => null,
            'tx_power' => null,
            'pppoe_ip' => null,
            'tr069_ip' => null,
            'wifi_ssid' => null,
            'wifi_password' => null,
            'connected_devices_count' => null,
            'raw_params' => [],
        ];

        $targetDeviceId = $acsDevice?->uuid ?: ($onu?->genieacs_device_id ?: ($onu?->serial_number ?: null));
        if (empty($targetDeviceId) && $onu) {
            try {
                $targetDeviceId = app(\App\Services\ISP\GenieAcsService::class)->resolveGenieAcsDeviceId($onu, $customer->id);
                if (!$acsDevice && !empty($targetDeviceId)) {
                    $acsDevice = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                        ->where('uuid', $targetDeviceId)
                        ->first();
                }
            } catch (\Throwable) {}
        }
        if (!$isHotspotService && !empty($targetDeviceId)) {
            $fetchFn = function () use ($targetDeviceId, $onu, $acsDevice) {
                try {
                    $params = app(\App\Services\Adapters\Monitoring\GenieACSDriver::class)
                        ->getDeviceParameters((string) $targetDeviceId);
                    if (empty($params) || !is_array($params)) {
                        return null;
                    }
                    $flat = \App\Services\ACS\AcsTelemetryParser::flatten($params);
                    $identity = \App\Services\ACS\AcsTelemetryParser::parseDeviceIdentity($flat, $params, (string) ($onu?->serial_number ?? $acsDevice?->serial_number ?? ''));
                    $optical = \App\Services\ACS\AcsTelemetryParser::parseOptical($flat, $onu, $acsDevice);
                    $wan = \App\Services\ACS\AcsTelemetryParser::parsePppoeAndIp(
                        $flat,
                        $acsDevice?->connection_request_url,
                        $identity['vendor'] ?? null,
                        $identity['model'] ?? null,
                        $acsDevice?->product_class
                    );
                    $wifi = \App\Services\ACS\AcsTelemetryParser::parseWifi(
                        $flat,
                        $identity['vendor'] ?? null,
                        $identity['model'] ?? null,
                        $acsDevice?->product_class
                    );
                    $hostCountRaw = \App\Services\ACS\AcsTelemetryParser::extractValue($flat, [
                        'InternetGatewayDevice.LANDevice.1.Hosts.HostNumberOfEntries',
                        'Device.Hosts.HostNumberOfEntries',
                    ]);
                    $hostsList = app(\App\Services\Adapters\Monitoring\GenieACSDriver::class)
                        ->extractConnectedDevicesFromParams($params);

                    return [
                        'model' => ($identity['model'] ?? '-') !== '-' ? $identity['model'] : null,
                        'serial_number' => \App\Services\ACS\AcsTelemetryParser::parseSerialNumber($flat, $acsDevice?->serial_number ?? $onu?->serial_number ?? ''),
                        'rx_power' => $optical['rx_power'],
                        'tx_power' => $optical['tx_power'],
                        'pppoe_ip' => $wan['pppoe_ip'] ?? null,
                        'tr069_ip' => $wan['tr069_ip'] ?? null,
                        'wifi_ssid' => $wifi['ssid_1'] ?? null,
                        'wifi_password' => $wifi['wifi_password_1'] ?? null,
                        'connected_devices_count' => !empty($hostsList)
                            ? count($hostsList)
                            : (is_numeric($hostCountRaw) ? (int) $hostCountRaw : null),
                        'raw_params' => $params,
                    ];
                } catch (\Throwable) {
                    return null;
                }
            };

            $cacheKey = 'customer_acs_telemetry_' . md5((string) $targetDeviceId);
            $live = $freshLive
                ? $fetchFn()
                : \Illuminate\Support\Facades\Cache::remember($cacheKey, now()->addSeconds(45), $fetchFn);

            if (is_array($live)) {
                $parsed = array_merge($parsed, $live);
                // Simpan metadata yang baru ditemukan ke Onu & ACSDevice agar tetap sinkron
                if ($onu) {
                    $onuUpdates = [];
                    if ((empty($onu->model) || $onu->model === 'ONT Terminal') && !empty($parsed['model'])) {
                        $onuUpdates['model'] = $parsed['model'];
                    }
                    if (!empty($parsed['wifi_ssid']) && $parsed['wifi_ssid'] !== $onu->wifi_ssid) {
                        $onuUpdates['wifi_ssid'] = $parsed['wifi_ssid'];
                    }
                    if ($parsed['rx_power'] !== null && (float) $parsed['rx_power'] < 0) {
                        $onuUpdates['rx_power_dbm'] = (float) $parsed['rx_power'];
                    }
                    if ($parsed['tx_power'] !== null && (float) $parsed['tx_power'] > 0) {
                        $onuUpdates['tx_power_dbm'] = (float) $parsed['tx_power'];
                    }
                    if (!empty($onuUpdates)) {
                        try { $onu->update($onuUpdates); } catch (\Throwable) {}
                    }
                }
                if ($acsDevice) {
                    $acsUpdates = [];
                    if (empty($acsDevice->model) && !empty($parsed['model'])) {
                        $acsUpdates['model'] = $parsed['model'];
                    }
                    if (!empty($parsed['pppoe_ip']) && $parsed['pppoe_ip'] !== $acsDevice->ip_address) {
                        $acsUpdates['ip_address'] = $parsed['pppoe_ip'];
                    }
                    if (!empty($acsUpdates)) {
                        try { $acsDevice->update($acsUpdates); } catch (\Throwable) {}
                    }
                }
            }
        }

        // Pilih model ONT non-placeholder terbaik
        $resolvedModel = null;
        foreach ([$parsed['model'], $onu?->model, $acsDevice?->model, $acsDevice?->product_class] as $candModel) {
            $m = trim((string) ($candModel ?? ''));
            if ($m !== '' && $m !== '-' && strcasecmp($m, 'ONT Terminal') !== 0) {
                $resolvedModel = $m;
                break;
            }
        }

        // Pilih IP Address paling akurat (Static -> Active PPPoE Session -> GenieACS PPPoE WAN IP -> ACS IP -> Service)
        $resolvedIp = null;
        $ipCandidates = [
            $pppoeUser?->static_ip,
            $pppoeUser?->ip_address,
            $parsed['pppoe_ip'],
            $acsDevice?->ip_address,
            $parsed['tr069_ip'],
            $service?->ip_address,
        ];
        foreach ($ipCandidates as $candIp) {
            $ipStr = trim((string) ($candIp ?? ''));
            if ($ipStr !== '' && $ipStr !== '-' && $ipStr !== '0.0.0.0') {
                $resolvedIp = $ipStr;
                break;
            }
        }

        $rxPowerVal = $parsed['rx_power'] ?? $onu?->rx_power_dbm ?? $acsDevice?->signal;
        $resolvedRx = ($rxPowerVal !== null && is_numeric($rxPowerVal) && (float) $rxPowerVal != 0.0)
            ? number_format((float) $rxPowerVal, 2) . ' dBm'
            : null;

        return [
            'service' => $service,
            'onu' => $onu,
            'acs_device' => $acsDevice,
            'model' => $resolvedModel ?: 'ONT Terminal',
            'serial_number' => $onu?->serial_number ?: ($acsDevice?->serial_number ?: ($parsed['serial_number'] ?: null)),
            'ip_address' => $resolvedIp,
            'optical_power' => $resolvedRx,
            'wifi_ssid' => $parsed['wifi_ssid'] ?: $onu?->wifi_ssid,
            'wifi_password' => $parsed['wifi_password'] ?: $onu?->wifi_password,
            'connected_devices_count' => $parsed['connected_devices_count'],
            'raw_params' => $parsed['raw_params'],
        ];
    }

    /**
     * Customer Dashboard Summary API.
     */
    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $customer = $this->getAuthenticatedCustomer($user);

        if (!$customer) {
            return response()->json([
                'success' => false,
                'message' => 'Profil pelanggan tidak ditemukan.',
            ], 404);
        }

        $data = $this->dashboardService->getDashboardData($customer->id);
        $primaryService = $data['primary_service'];
        $profile = $data['service_profile'];
        $pppoeUser = $data['pppoe_user'] ?? null;
        $hotspotUser = $data['hotspot_user'] ?? null;

        $rawInternetStatus = $data['internet_status'];
        $statusStr = is_array($rawInternetStatus) ? ($rawInternetStatus['status'] ?? 'online') : (string) $rawInternetStatus;
        $isOnline = is_array($rawInternetStatus) ? ($rawInternetStatus['is_online'] ?? ($statusStr === 'online')) : ($statusStr === 'online');
        $statusMsg = is_array($rawInternetStatus) ? ($rawInternetStatus['message'] ?? 'Internet Online') : 'Internet Online';

        if (!$profile && $customer) {
            $custService = CustomerService::withoutGlobalScopes()
                ->where('customer_id', $customer->id)
                ->whereNotNull('service_profile_id')
                ->first();
            if ($custService?->service_profile_id) {
                $profile = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()->find($custService->service_profile_id);
            }
            if (!$profile && $pppoeUser?->service_profile_id) {
                $profile = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()->find($pppoeUser->service_profile_id);
            }
            if (!$profile && $hotspotUser?->service_profile_id) {
                $profile = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()->find($hotspotUser->service_profile_id);
            }
        }

        $dlSpeed = $profile?->download_speed ?? null;
        $ulSpeed = $profile?->upload_speed ?? null;
        $speedLabel = $dlSpeed ? (($dlSpeed >= 1000 ? round($dlSpeed / 1000, 0) . 'Gbps' : $dlSpeed . 'Mbps') . '↓') : null;
        if ($speedLabel && $ulSpeed) {
            $speedLabel .= ' / ' . ($ulSpeed >= 1000 ? round($ulSpeed / 1000, 0) . 'Gbps' : $ulSpeed . 'Mbps') . '↑';
        }

        $rawProfileType = strtolower($profile?->service_type ?? ($primaryService?->serviceProfile?->service_type ?? ''));
        $isHotspotService = in_array($rawProfileType, ['hotspot', 'member_hotspot', 'voucher']) || ($hotspotUser && !$pppoeUser);
        $serviceBadgeLabel = $isHotspotService ? 'Hotspot' : 'PPPoE';
        $activeUsername = $pppoeUser?->username ?? $hotspotUser?->username ?? $primaryService?->username;

        $telemetry = $this->resolveCustomerOnuTelemetry($customer, $primaryService, $pppoeUser, $isHotspotService);

        $packageName = $profile?->name ?? 'Home Internet (Aktif)';
        $packagePrice = (int) ($profile?->price ?? $profile?->base_price ?? $profile?->reseller_price ?? 0);
        $currentPackagePayload = [
            'id' => $profile?->id ?? 0,
            'name' => $packageName,
            'speed_download' => (string) ($profile?->download_speed ?? '10'),
            'speed_upload' => (string) ($profile?->upload_speed ?? '10'),
            'speed_label' => $speedLabel ?: (($profile?->download_speed ?? 10) . ' Mbps'),
            'price' => $packagePrice,
            'type' => $serviceBadgeLabel,
            'service_type' => $serviceBadgeLabel,
            'username' => $activeUsername,
            'is_active' => true,
        ];

        $recentInvoices = collect($data['recent_invoices'])->map(function($inv) {
            $period = $inv->created_at ? $inv->created_at->translatedFormat('F Y') : '-';
            $dueDateStr = $inv->due_date ? (is_string($inv->due_date) ? $inv->due_date : $inv->due_date->format('d M Y')) : null;
            return [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'period' => $period,
                'total_amount' => (int) $inv->total_amount,
                'paid_amount' => (int) ($inv->paid_amount ?? 0),
                'remaining_amount' => max(0, (int) ($inv->total_amount - ($inv->paid_amount ?? 0))),
                'status' => $inv->status,
                'due_date' => $dueDateStr,
                'created_at' => $inv->created_at?->format('d M Y') ?? (string) $inv->created_at,
            ];
        });

        $nextBillingFormatted = $data['next_billing_date'] ? Carbon::parse($data['next_billing_date'])->translatedFormat('d M Y') : null;
        $unpaidInv = $recentInvoices->first(fn($i) => ($i['status'] ?? '') !== 'paid');
        $resolvedDueDate = $unpaidInv['due_date'] ?? $recentInvoices->first()['due_date'] ?? $nextBillingFormatted ?? '-';
        $isLunas = ((int) $data['total_outstanding'] <= 0) && ($data['active_invoices']->isEmpty());

        $branch = $customer?->branch;
        $host = request()->getHost();
        $subdomain = explode('.', $host)[0];
        $defaultTenantName = ($subdomain && !in_array($subdomain, ['localhost', '127', 'dsbilling', 'www'])) ? ucfirst($subdomain) : config('app.name', 'dsBilling');

        $companyName = Setting::getValue('company.name') ?: $branch?->name ?: $defaultTenantName;
        $companyPhone = Setting::getValue('company.phone') ?: Setting::getValue('company.whatsapp') ?: $branch?->phone ?: null;
        $companyWhatsapp = Setting::getValue('company.whatsapp') ?: $companyPhone;
        $companyLogo = Setting::getValue('company.logo_url') ?: Setting::getValue('company.logo') ?: asset('images/logo.png');
        $companyEmail = Setting::getValue('company.email') ?: Setting::getValue('company.support_email') ?: $branch?->email ?: ('cs@' . (str_contains($host, '.') ? $host : 'dsbilling.id'));
        $dueDays = (int) Setting::getValue('billing.invoice_due_days', 7);

        return response()->json([
            'success' => true,
            'data' => [
                'company_name' => $companyName,
                'company_logo' => $companyLogo,
                'admin_contact' => [
                    'company_name' => $companyName,
                    'company_logo' => $companyLogo,
                    'whatsapp' => $companyWhatsapp,
                    'phone' => $companyPhone,
                    'email' => $companyEmail,
                ],
                'warning_password_change' => Hash::check('123456', $user->password),
                'customer' => [
                    'id' => $customer->id,
                    'code' => $customer->code,
                    'name' => $customer->name,
                    'phone' => $customer->phone,
                    'address' => $customer->address,
                ],
                'connection' => [
                    'status' => $statusStr,
                    'is_online' => $isOnline,
                    'message' => $statusMsg,
                    'ip_address' => $telemetry['ip_address'],
                    'onu_model' => $telemetry['model'],
                    'onu_sn' => $telemetry['serial_number'],
                    'optical_power' => $telemetry['optical_power'],
                    'wifi_ssid' => $telemetry['wifi_ssid'],
                    'connected_devices_count' => $telemetry['connected_devices_count'],
                ],
                'current_package' => $currentPackagePayload,
                'billing' => [
                    'total_unpaid' => (double) $data['total_outstanding'],
                    'total_outstanding' => (int) $data['total_outstanding'],
                    'is_lunas' => $isLunas,
                    'unpaid_count' => count($data['active_invoices']),
                    'unpaid_invoices_count' => count($data['active_invoices']),
                    'next_billing_date' => $nextBillingFormatted,
                    'due_days_label' => "+{$dueDays} hari",
                    'due_date' => $resolvedDueDate,
                    'latest_invoice' => $recentInvoices->first(),
                ],
                'recent_invoices' => $recentInvoices,
                'usage_stats' => $data['usage_stats'],
                'is_hotspot' => $isHotspotService,
                'service_type' => $serviceBadgeLabel,
                'hotspot_user' => $hotspotUser ? [
                    'id' => $hotspotUser->id,
                    'username' => $hotspotUser->username,
                ] : null,
                'banner' => [
                    'title' => 'Koneksi Stabil Tanpa Batas',
                    'subtitle' => 'Nikmati pengalaman internet cepat dan andal dari ' . $companyName,
                    'image_url' => asset('images/banner_promo.jpg'),
                ],
            ],
        ]);
    }

    /**
     * Customer Invoices List API.
     */
    public function invoices(Request $request): JsonResponse
    {
        $user = $request->user();
        $customer = $this->getAuthenticatedCustomer($user);

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Profil pelanggan tidak ditemukan.'], 404);
        }

        $perPage = min(50, max(1, (int) $request->input('per_page', 15)));
        $paginator = $this->billingService->getPaginatedInvoices($customer->id, $perPage);

        $items = collect($paginator->items())->map(function ($inv) {
            $period = $inv->created_at ? $inv->created_at->translatedFormat('F Y') : '-';
            return [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'period' => $period,
                'total_amount' => (int) $inv->total_amount,
                'paid_amount' => (int) $inv->paid_amount,
                'remaining_amount' => max(0, (int) ($inv->total_amount - $inv->paid_amount)),
                'status' => $inv->status,
                'due_date' => $inv->due_date ? (string) $inv->due_date : null,
                'created_at' => $inv->created_at?->toIso8601String(),
                'paid_at' => $inv->payments->where('status', 'success')->first()?->paid_at?->toIso8601String(),
                'payment_method' => $inv->payments->where('status', 'success')->first()?->method ?? null,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $items,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Customer Invoice Detail API.
     */
    public function invoiceDetail(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $customer = $this->getAuthenticatedCustomer($user);

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Profil pelanggan tidak ditemukan.'], 404);
        }

        $inv = $this->billingService->getInvoiceDetails($customer->id, $id);

        if (!$inv) {
            return response()->json(['success' => false, 'message' => 'Tagihan tidak ditemukan atau bukan milik Anda.'], 404);
        }

        $activeGateways = [];
        try {
            $gateways = app(PaymentGatewaySettingsService::class)->getAll();
            foreach ($gateways as $k => $g) {
                if (!empty($g['enabled'])) {
                    $activeGateways[] = [
                        'key' => $k,
                        'name' => $g['name'] ?? $g['label'] ?? ucfirst($k),
                        'category' => in_array($k, ['manual_transfer', 'manual_ewallet']) ? 'manual' : 'online',
                        'bank_accounts' => $g['bank_accounts'] ?? [],
                        'providers' => $g['providers'] ?? [],
                        'channels' => $g['enabled_channels'] ?? [],
                    ];
                }
            }
        } catch (\Throwable $e) {}

        $hasManual = collect($activeGateways)->contains(fn($g) => $g['key'] === 'manual_transfer');
        if (!$hasManual) {
            $activeGateways[] = [
                'key' => 'manual_transfer',
                'name' => 'Transfer Bank (Manual)',
                'category' => 'manual',
                'bank_accounts' => [],
                'providers' => [],
                'channels' => [],
            ];
        }

        $branch = $customer?->branch;
        $companyWhatsapp = Setting::getValue('company.whatsapp') ?: Setting::getValue('company.phone') ?: $branch?->phone ?: null;
        $companyPhone = Setting::getValue('company.phone') ?: $companyWhatsapp;
        $companyName = Setting::getValue('company.name') ?: $branch?->name ?: config('app.name', 'dsBilling');

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'period' => $inv->created_at ? $inv->created_at->translatedFormat('F Y') : '-',
                'total_amount' => (int) $inv->total_amount,
                'paid_amount' => (int) ($inv->paid_amount ?? 0),
                'remaining_amount' => max(0, (int) ($inv->total_amount - ($inv->paid_amount ?? 0))),
                'status' => $inv->status,
                'due_date' => $inv->due_date ? (is_string($inv->due_date) ? $inv->due_date : $inv->due_date->format('d M Y')) : null,
                'created_at' => $inv->created_at?->format('d M Y') ?? (string) $inv->created_at,
                'items' => collect($inv->items)->map(fn($item) => [
                    'id' => $item->id,
                    'description' => $item->description,
                    'quantity' => (int) $item->quantity,
                    'unit_price' => (int) $item->unit_price,
                    'subtotal' => (int) $item->subtotal,
                ]),
                'payments' => collect($inv->payments)->map(fn($p) => [
                    'id' => $p->id,
                    'amount' => (int) $p->amount,
                    'method' => $p->method,
                    'gateway' => $p->gateway,
                    'status' => $p->status,
                    'paid_at' => $p->paid_at ? (string) $p->paid_at : null,
                ]),
                'available_gateways' => $activeGateways,
                'admin_whatsapp' => $companyWhatsapp,
                'admin_phone' => $companyPhone,
                'company_name' => $companyName,
            ],
        ]);
    }

    /**
     * Pay Invoice API (Initiates Online Payment via PaymentOrchestrationService).
     */
    public function payInvoice(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'gateway' => 'required|string',
            'payment_method_code' => 'nullable|string',
        ]);

        $user = $request->user();
        $customer = $this->getAuthenticatedCustomer($user);

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Profil pelanggan tidak ditemukan.'], 404);
        }

        $inv = $this->billingService->getInvoiceDetails($customer->id, $id);

        if (!$inv) {
            return response()->json(['success' => false, 'message' => 'Tagihan tidak ditemukan atau bukan milik Anda.'], 404);
        }

        if ($inv->status === 'paid') {
            return response()->json(['success' => false, 'message' => 'Tagihan ini sudah lunas.'], 400);
        }

        $amountIdr = (int) max(0, (float)$inv->total_amount - (float)($inv->paid_amount ?? 0));

        if ($amountIdr <= 0) {
            return response()->json(['success' => false, 'message' => 'Tagihan tidak memiliki sisa pembayaran.'], 400);
        }

        $gatewayKey = strtolower(trim((string)$request->input('gateway', 'manual_transfer')));

        $branch = $customer?->branch;
        $companyWhatsapp = Setting::getValue('company.whatsapp') ?: Setting::getValue('company.phone') ?: $branch?->phone ?: null;
        $companyName = Setting::getValue('company.name') ?: $branch?->name ?: config('app.name', 'dsBilling');
        $cleanPhone = $companyWhatsapp ? preg_replace('/[^0-9]/', '', $companyWhatsapp) : '';
        if ($cleanPhone !== '' && str_starts_with($cleanPhone, '0')) {
            $cleanPhone = '62' . substr($cleanPhone, 1);
        }

        if (in_array($gatewayKey, ['manual_transfer', 'manual', 'bank_transfer', 'manual_ewallet'])) {
            $settingsService = app(PaymentGatewaySettingsService::class);
            $manualTransferCfg = $settingsService->get('manual_transfer') ?? [];
            $manualEwalletCfg = $settingsService->get('manual_ewallet') ?? [];
            $bankAccounts = $manualTransferCfg['bank_accounts'] ?? [];
            $ewalletProviders = $manualEwalletCfg['providers'] ?? [];

            $waMessage = "Halo {$companyName}, saya ingin konfirmasi pembayaran tagihan:\n\n" .
                         "No. Tagihan: {$inv->invoice_number}\n" .
                         "Pelanggan: {$customer->name} (#{$customer->code})\n" .
                         "Total: Rp " . number_format($amountIdr, 0, ',', '.') . "\n" .
                         "Metode: " . ($gatewayKey === 'manual_ewallet' ? 'Transfer e-Wallet' : 'Transfer Bank') . "\n\n" .
                         "Mohon bantuannya untuk memverifikasi pembayaran saya. Terima kasih.";

            return response()->json([
                'success' => true,
                'message' => 'Instruksi pembayaran manual berhasil dimuat.',
                'data' => [
                    'gateway' => $gatewayKey,
                    'payment_mode' => 'manual',
                    'amount' => $amountIdr,
                    'invoice_number' => $inv->invoice_number,
                    'bank_accounts' => $bankAccounts,
                    'ewallet_providers' => $ewalletProviders,
                    'whatsapp_number' => $cleanPhone,
                    'whatsapp_message' => $waMessage,
                    'whatsapp_url' => 'https://api.whatsapp.com/send?phone=' . $cleanPhone . '&text=' . urlencode($waMessage),
                    'instructions' => [
                        'Silakan transfer tepat sejumlah Rp ' . number_format($amountIdr, 0, ',', '.') . ' ke rekening yang tertera.',
                        'Simpan bukti transfer / struk transaksi.',
                        'Klik tombol Konfirmasi WhatsApp untuk mengirim bukti pembayaran ke Admin.',
                    ],
                ],
            ]);
        }

        $orchestrator = app(PaymentOrchestrationService::class);

        try {
            $result = $orchestrator->initiatePayment(
                gatewayKey: $gatewayKey,
                customerId: $customer->id,
                userId: $user->id,
                amountIdr: $amountIdr,
                invoiceIds: [$inv->id],
                paymentMethodCode: $request->input('payment_method_code'),
                customerName: $customer->name ?? 'Pelanggan',
                customerEmail: $customer->email ?? ($user->email ?? 'customer@example.com'),
                customerPhone: $customer->phone ?? ($user->whatsapp ?? '081234567890'),
                successRedirectUrl: route('customer-portal.billing.invoice-show', ['id' => $inv->id]) . '?paid=1',
                failureRedirectUrl: route('customer-portal.billing.invoice-show', ['id' => $inv->id]) . '?paid=0'
            );

            $gatewayResp = $result['gateway_response'];

            return response()->json([
                'success' => true,
                'message' => 'Transaksi pembayaran berhasil dibuat.',
                'data' => [
                    'gateway' => $gatewayKey,
                    'payment_mode' => $gatewayResp->paymentMode ?? 'redirect',
                    'checkout_url' => $gatewayResp->checkoutUrl ?? null,
                    'qr_string' => $gatewayResp->qrString ?? null,
                    'qr_image_url' => $gatewayResp->qrImageUrl ?? null,
                    'pay_code' => $gatewayResp->payCode ?? null,
                    'amount' => $amountIdr,
                    'expired_at' => $gatewayResp->expiredAt ?? null,
                    'instructions' => $gatewayResp->instructions ?? [],
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error("[CustomerApiController::payInvoice] Gateway error: " . $e->getMessage());
            $waMessage = "Halo Admin {$companyName}, saya ingin membayar tagihan #{$inv->invoice_number} sebesar Rp " . number_format($amountIdr, 0, ',', '.') . " melalui transfer manual. Mohon info rekening pembayaran.";
            return response()->json([
                'success' => true,
                'message' => 'Layanan pembayaran online sedang offline. Silakan lakukan pembayaran melalui transfer manual dan konfirmasi ke admin via WhatsApp.',
                'data' => [
                    'gateway' => 'manual_transfer',
                    'payment_mode' => 'manual',
                    'amount' => $amountIdr,
                    'invoice_number' => $inv->invoice_number,
                    'whatsapp_number' => $cleanPhone,
                    'whatsapp_url' => 'https://api.whatsapp.com/send?phone=' . $cleanPhone . '&text=' . urlencode($waMessage),
                    'instructions' => [
                        'Gateway online sedang dalam pemeliharaan.',
                        'Silakan hubungi admin via WhatsApp untuk mendapatkan rekening tujuan transfer.',
                    ],
                ],
            ]);
        }
    }

    /**
     * Get Customer WiFi Credentials & Status API.
     */
    public function getWifi(Request $request): JsonResponse
    {
        $user = $request->user();
        $customer = $this->getAuthenticatedCustomer($user);

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Profil pelanggan tidak ditemukan.'], 404);
        }

        $telemetry = $this->resolveCustomerOnuTelemetry($customer, freshLive: true);
        $service = $telemetry['service'];
        $onu = $telemetry['onu'];
        $acsDevice = $telemetry['acs_device'];

        if (!$service || (!$service->onu_id && !$onu && !$acsDevice)) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada perangkat modem ONT aktif yang terhubung pada akun Anda.',
            ], 404);
        }

        $wlanIndex = max(1, min(5, (int) $request->input('wlan_index', 1)));
        $pppoeUsername = $service->username
            ?? $service->pppoeUser?->username
            ?? null;

        $availableModes = [
            ['code' => 'WPA_WPA2', 'name' => 'WPA/WPA2 Mixed (Rekomendasi)'],
            ['code' => 'WPA2', 'name' => 'WPA2-Personal (AES)'],
            ['code' => 'WPA', 'name' => 'WPA-Personal (TKIP)'],
            ['code' => 'OPEN', 'name' => 'Open / Tanpa Password'],
        ];
        $availableSsids = [
            ['index' => 1, 'name' => 'SSID 1 (Utama)'],
            ['index' => 2, 'name' => 'SSID 2'],
            ['index' => 3, 'name' => 'SSID 3'],
            ['index' => 4, 'name' => 'SSID 4'],
        ];

        $resolvedModel = $telemetry['model'];
        $resolvedSn = $telemetry['serial_number'];
        $onuId = $service->onu_id ?: $onu?->id;

        try {
            if ($onuId) {
                $wifi = $this->selfService->getOnuWifiCredentials($customer->id, $onuId, $wlanIndex, $pppoeUsername);
                $devices = $this->selfService->getOnuConnectedDevices($customer->id, $onuId);
            } else {
                $driver = app(\App\Services\Adapters\Monitoring\GenieACSDriver::class);
                $vendor = strtolower((string) ($acsDevice?->manufacturer ?? 'default'));
                $wifi = $driver->getWifiCredentials((string) $acsDevice->uuid, $vendor, $wlanIndex, $pppoeUsername);
                $devices = $driver->getConnectedDevices((string) $acsDevice->uuid);
            }
            $isOnline = $wifi['is_online'] ?? true;
            $resolvedWlanIndex = (int)($wifi['wlan_index'] ?? $wlanIndex);

            if (!empty($wifi['all_ssids'])) {
                $availableSsids = [];
                foreach ($wifi['all_ssids'] as $opt) {
                    $availableSsids[] = [
                        'index' => $opt['index'],
                        'name' => $opt['name'],
                        'ssid' => $opt['ssid'],
                        'is_pppoe_bound' => $opt['is_pppoe_bound'] ?? true,
                    ];
                }
            }

            $resolvedSsid = !empty($wifi['ssid']) ? $wifi['ssid'] : ($telemetry['wifi_ssid'] ?? "dsBilling_WiFi_{$resolvedWlanIndex}");
            $resolvedPass = !empty($wifi['password']) ? $wifi['password'] : ($telemetry['wifi_password'] ?? '••••••••');
            $devicesCount = !empty($devices)
                ? count($devices)
                : (int) ($telemetry['connected_devices_count'] ?? 0);

            return response()->json([
                'success' => true,
                'data' => [
                    'onu_id' => $onuId,
                    'model' => $resolvedModel,
                    'serial_number' => $resolvedSn,
                    'wlan_index' => $resolvedWlanIndex,
                    'ssid' => $resolvedSsid,
                    'password' => $resolvedPass,
                    'security_mode' => $wifi['security_mode'] ?? 'WPA_WPA2',
                    'is_enabled' => $wifi['is_enabled'] ?? true,
                    'is_active' => $isOnline,
                    'is_online' => $isOnline,
                    'status' => $isOnline ? 'online' : 'offline',
                    'connected_devices_count' => $devicesCount,
                    'available_ssids' => $availableSsids,
                    'available_security_modes' => $availableModes,
                ],
            ]);
        } catch (\Throwable $e) {
            $isOnline = ($onu?->operational_status === 'online')
                || ($onu?->status === 'active')
                || ($acsDevice?->status === 'online')
                || ($onu?->last_seen_at && abs(now()->diffInMinutes($onu?->last_seen_at)) < 30);

            // Fallback to resolved telemetry / local DB record
            return response()->json([
                'success' => true,
                'data' => [
                    'onu_id' => $onuId,
                    'model' => $resolvedModel,
                    'serial_number' => $resolvedSn,
                    'wlan_index' => $wlanIndex,
                    'ssid' => $telemetry['wifi_ssid'] ?: ($onu?->wifi_ssid ?? 'dsBilling_WiFi'),
                    'password' => $telemetry['wifi_password'] ?: ($onu?->wifi_password ?? '••••••••'),
                    'security_mode' => 'WPA_WPA2',
                    'is_enabled' => true,
                    'is_active' => $isOnline,
                    'is_online' => $isOnline,
                    'status' => $isOnline ? 'online' : 'offline',
                    'connected_devices_count' => (int) ($telemetry['connected_devices_count'] ?? 0),
                    'available_ssids' => $availableSsids,
                    'available_security_modes' => $availableModes,
                ],
            ]);
        }
    }

    /**
     * Update Customer WiFi SSID and/or Password API.
     */
    public function updateWifi(Request $request): JsonResponse
    {
        $securityMode = strtoupper(trim((string)$request->input('security_mode', 'WPA_WPA2')));
        if ($securityMode === 'OPEN' || $securityMode === 'NONE') {
            $securityMode = 'OPEN';
            $request->validate([
                'ssid' => 'required|string|min:3|max:32',
                'wlan_index' => 'nullable|integer|between:1,5',
            ]);
            $newPassword = null;
        } else {
            $request->validate([
                'ssid' => 'required|string|min:3|max:32',
                'password' => 'nullable|string|min:8|max:64',
                'wlan_index' => 'nullable|integer|between:1,5',
            ]);
            $newPassword = $request->input('password') ? trim($request->input('password')) : null;
        }

        $wlanIndex = max(1, min(5, (int) $request->input('wlan_index', 1)));
        $user = $request->user();
        $customer = $this->getAuthenticatedCustomer($user);

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Profil pelanggan tidak ditemukan.'], 404);
        }

        $telemetry = $this->resolveCustomerOnuTelemetry($customer);
        $service = $telemetry['service'];
        $onu = $telemetry['onu'];

        if (!$service || (!$service->onu_id && !$onu)) {
            return response()->json(['success' => false, 'message' => 'Tidak ada perangkat modem aktif.'], 404);
        }

        $onuId = $service->onu_id ?: $onu->id;
        $newSsid = trim($request->input('ssid'));
        $pppoeUsername = $service->username ?? $service->pppoeUser?->username ?? null;

        try {
            $result = $this->selfService->changeOnuWifiCredentials(
                customerId: $customer->id,
                onuId: $onuId,
                newSsid: $newSsid,
                newPassword: $newPassword,
                wlanIndex: $wlanIndex,
                securityMode: $securityMode,
                pppoeUsername: $pppoeUsername
            );

            if (isset($result['success']) && $result['success'] === false) {
                return response()->json([
                    'success' => false,
                    'message' => $result['error'] ?? $result['message'] ?? "Gagal memperbarui SSID {$wlanIndex}.",
                ], 502);
            }

            if ($wlanIndex === 1) {
                ($onu ?? $service->onu)?->update([
                    'wifi_ssid' => $newSsid,
                    'wifi_password' => $newPassword ?: ($onu?->wifi_password ?? $service->onu?->wifi_password),
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => $result['message'] ?? "Pengaturan SSID {$wlanIndex} berhasil diperbarui.",
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 403);
        } catch (\Throwable $e) {
            Log::warning("Customer updateWifi failed for customer #{$customer->id}: " . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menerapkan pengaturan Wi-Fi ke modem: ' . $e->getMessage(),
            ], 502);
        }
    }

    /**
     * Get Connected Host Devices (ONU for PPPoE, MikroTik Sessions for Hotspot).
     */
    public function getConnectedDevices(Request $request): JsonResponse
    {
        $user = $request->user();
        $customer = $this->getAuthenticatedCustomer($user);

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Profil pelanggan tidak ditemukan.'], 404);
        }

        $customerServices = CustomerService::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->with(['onu.vendor', 'acsDevice', 'pppoeUser', 'hotspotUser', 'serviceProfile'])
            ->get();

        $hotspotUsers = $customerServices->pluck('hotspotUser')->filter();
        $isHotspot = false;
        if ($hotspotUsers->isNotEmpty()) {
            $isHotspot = true;
        } else {
            foreach ($customerServices as $cs) {
                $type = strtolower($cs->serviceProfile?->service_type ?? $cs->serviceProfile?->type ?? '');
                if (in_array($type, ['hotspot', 'member_hotspot', 'voucher'])) {
                    $isHotspot = true;
                    break;
                }
            }
        }

        // Cek status isolir / suspended pada customer atau layanan
        $custStatus = strtolower($customer->status ?? 'active');
        $primaryService = $customerServices->first();
        $svcStatus = strtolower($primaryService?->status ?? 'active');
        $isSuspended = in_array($custStatus, ['suspended', 'isolated', 'inactive'])
            || in_array($svcStatus, ['suspended', 'isolated', 'inactive']);

        // HOTSPOT CUSTOMER: Ambil data aktif dari HotspotActiveSession MikroTik & RADIUS
        if ($isHotspot) {
            $usernames = $customerServices->pluck('username')->filter()->values()->all();
            if ($hotspotUsers->isNotEmpty()) {
                $usernames = array_unique(array_merge($usernames, $hotspotUsers->pluck('username')->filter()->values()->all()));
            }

            // Jika pelanggan dalam status suspended/isolir, internet putus -> bersihkan sesi mati
            if ($isSuspended) {
                if (!empty($usernames)) {
                    HotspotActiveSession::whereIn('user', $usernames)->delete();
                }

                return response()->json([
                    'success' => true,
                    'service_type' => 'hotspot',
                    'is_hotspot' => true,
                    'is_online' => false,
                    'total_devices' => 0,
                    'data' => [],
                    'message' => 'Layanan internet ditangguhkan (Isolir). Tidak ada perangkat aktif.',
                ]);
            }

            $sessions = HotspotActiveSession::with('router')
                ->whereIn('user', $usernames)
                ->get();

            // Cross-check dengan RadiusAccounting dan OnlineSession
            $radiusActive = RadiusAccounting::whereIn('username', $usernames)
                ->whereNull('acct_stop_time')
                ->pluck('username')
                ->all();
            $onlineSessionUsers = OnlineSession::whereIn('username', $usernames)
                ->pluck('username')
                ->all();
            $trulyActiveUsers = array_unique(array_merge($radiusActive, $onlineSessionUsers));

            if (!empty($trulyActiveUsers)) {
                $sessions = $sessions->filter(fn($s) => in_array($s->user, $trulyActiveUsers));
            } elseif ($sessions->isNotEmpty()) {
                // Jika RADIUS mencatat offline dan sesi tidak ada di online sessions, hapus sesi zombie
                HotspotActiveSession::whereIn('user', $usernames)->delete();
                $sessions = collect();
            }

            $formatted = $sessions->map(function ($s) {
                $bytesTotal = (int)($s->bytes_in ?? 0) + (int)($s->bytes_out ?? 0);
                return [
                    'id' => $s->id,
                    'hostname' => $s->user ?: 'Hotspot Client',
                    'ip' => $s->address ?: '-',
                    'mac' => $s->mac_address ?: '-',
                    'interface' => 'MikroTik Hotspot',
                    'active' => true,
                    'uptime' => $s->uptime ?: '-',
                    'bytes_in' => (int) ($s->bytes_in ?? 0),
                    'bytes_out' => (int) ($s->bytes_out ?? 0),
                    'bytes_formatted' => $this->formatBytes($bytesTotal),
                    'router_name' => $s->router?->name ?? 'MikroTik',
                    'type' => 'hotspot',
                    'kickable' => true,
                ];
            });

            return response()->json([
                'success' => true,
                'service_type' => 'hotspot',
                'is_hotspot' => true,
                'is_online' => $formatted->isNotEmpty(),
                'total_devices' => $formatted->count(),
                'data' => $formatted,
            ]);
        }

        // PPPOE CUSTOMER: Ambil data perangkat dari ONU & GenieACS
        if ($isSuspended) {
            return response()->json([
                'success' => true,
                'service_type' => 'pppoe',
                'is_hotspot' => false,
                'is_online' => false,
                'total_devices' => 0,
                'data' => [],
                'message' => 'Layanan internet ditangguhkan (Isolir). Tidak ada perangkat aktif.',
            ]);
        }

        $telemetry = $this->resolveCustomerOnuTelemetry($customer, $primaryService, $primaryService?->pppoeUser, false, freshLive: true);
        $service = $telemetry['service'];
        $onu = $telemetry['onu'];
        $acsDevice = $telemetry['acs_device'];
        $devices = [];

        if (!empty($telemetry['raw_params'])) {
            $devices = app(\App\Services\Adapters\Monitoring\GenieACSDriver::class)
                ->extractConnectedDevicesFromParams($telemetry['raw_params']);
        }
        if (empty($devices) && ($service?->onu_id || $onu?->id)) {
            try {
                $devices = $this->selfService->getOnuConnectedDevices($customer->id, $service->onu_id ?: $onu->id);
            } catch (\Throwable $e) {
                Log::warning("GenieACS getOnuConnectedDevices error: " . $e->getMessage());
            }
        }
        if (empty($devices) && $acsDevice?->uuid) {
            try {
                $devices = app(\App\Services\Adapters\Monitoring\GenieACSDriver::class)
                    ->getConnectedDevices((string) $acsDevice->uuid);
            } catch (\Throwable $e) {
                Log::warning("GenieACS fallback getConnectedDevices error: " . $e->getMessage());
            }
        }

        $mainSsid = $telemetry['wifi_ssid'] ?: ($onu?->wifi_ssid ?? 'WiFi');

        $formatted = collect($devices)->map(function ($d) use ($mainSsid) {
            $iface = $d['interface'] ?? $d['InterfaceType'] ?? 'WiFi';
            $connectedSsid = $mainSsid;
            if (preg_match('/SSID\s*(\d+)/i', $iface, $matches)) {
                $idx = (int)$matches[1];
                $connectedSsid = ($idx === 1) ? $mainSsid : "SSID {$idx}";
            }

            return [
                'id' => 0,
                'hostname' => $d['hostname'] ?? $d['HostName'] ?? 'Unknown Device',
                'ip' => $d['ip'] ?? $d['IPAddress'] ?? '-',
                'mac' => $d['mac'] ?? $d['MACAddress'] ?? '-',
                'interface' => $iface,
                'ssid' => $connectedSsid,
                'signal' => $d['SignalStrength'] ?? null,
                'active' => !empty($d['active']) || !empty($d['Active']),
                'uptime' => '-',
                'bytes_in' => 0,
                'bytes_out' => 0,
                'bytes_formatted' => '-',
                'router_name' => 'Modem ONT',
                'type' => 'pppoe',
                'kickable' => false,
            ];
        });

        return response()->json([
            'success' => true,
            'service_type' => 'pppoe',
            'is_hotspot' => false,
            'onu_info' => [
                'model' => $telemetry['model'],
                'serial_number' => $telemetry['serial_number'] ?? '-',
                'ip_address' => $telemetry['ip_address'],
                'rx_power' => $telemetry['optical_power'],
                'tx_power' => $onu?->tx_power_dbm ? number_format($onu->tx_power_dbm, 2) . ' dBm' : null,
                'wifi_ssid' => $telemetry['wifi_ssid'] ?: ($onu?->wifi_ssid ?? 'dsBilling_WiFi'),
                'host_number_of_entries' => $telemetry['connected_devices_count'],
            ],
            'total_devices' => $formatted->count(),
            'data' => $formatted,
        ]);
    }

    /**
     * Kick / Disconnect Active Session (Hotspot / PPPoE).
     */
    public function kickSession(Request $request): JsonResponse
    {
        $user = $request->user();
        $customer = $this->getAuthenticatedCustomer($user);

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Profil pelanggan tidak ditemukan.'], 404);
        }

        $sessionId = (int) $request->input('session_id');
        $type = $request->input('type', 'hotspot');
        if ($sessionId <= 0) {
            return response()->json(['success' => false, 'message' => 'Perangkat klien ONT tidak mendukung pemutusan sesi individual.'], 422);
        }

        $validUsernames = CustomerService::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->pluck('username')
            ->filter()
            ->toArray();

        $kickService = app(SessionKickService::class);

        try {
            if ($type === 'pppoe') {
                $session = PppActiveSession::find($sessionId);
                if (!$session || !in_array($session->name, $validUsernames)) {
                    return response()->json(['success' => false, 'message' => 'Sesi PPPoE tidak ditemukan atau Anda tidak memiliki akses.'], 403);
                }
                $result = $kickService->kickPppoe($session, $user);
            } else {
                $session = HotspotActiveSession::find($sessionId);
                if (!$session || !in_array($session->user, $validUsernames)) {
                    return response()->json(['success' => false, 'message' => 'Sesi Hotspot tidak ditemukan atau Anda tidak memiliki akses.'], 403);
                }
                $result = $kickService->kickHotspot($session, $user);
            }

            if (isset($result['success']) && $result['success']) {
                return response()->json([
                    'success' => true,
                    'message' => 'Perangkat/sesi berhasil diputus dari jaringan.',
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => $result['error'] ?? 'Gagal memutus koneksi perangkat.',
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Customer kick session error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal memutus koneksi karena gangguan teknis.',
            ], 500);
        }
    }

    /**
     * Get Hotspot User Credentials for Self-Service.
     */
    public function getHotspotCredentials(Request $request): JsonResponse
    {
        $user = $request->user();
        $customer = $this->getAuthenticatedCustomer($user);

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Profil pelanggan tidak ditemukan.'], 404);
        }

        $services = CustomerService::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where('status', 'active')
            ->with(['hotspotUser', 'serviceProfile'])
            ->get();

        $hotspotUsers = $services->pluck('hotspotUser')->filter();

        if ($hotspotUsers->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki layanan Hotspot aktif.',
            ], 404);
        }

        $target = $hotspotUsers->first();
        $authType = ($target->username === $target->password) ? 'vc' : 'up';

        return response()->json([
            'success' => true,
            'data' => [
                'hotspot_user_id' => $target->id,
                'username' => $target->username,
                'password' => $target->password,
                'auth_type' => $authType,
                'service_name' => $target->customerService?->serviceProfile?->name ?? 'Hotspot',
                'all_users' => $hotspotUsers->map(fn($hu) => [
                    'id' => $hu->id,
                    'username' => $hu->username,
                    'service_name' => $hu->customerService?->serviceProfile?->name ?? 'Hotspot',
                ])->values(),
            ],
        ]);
    }

    /**
     * Update Hotspot User Credentials (Radius).
     */
    public function updateHotspotCredentials(Request $request): JsonResponse
    {
        $request->validate([
            'hotspot_user_id' => 'required|integer',
            'auth_type' => 'required|in:up,vc',
            'new_username' => 'nullable|string|min:3|max:50',
            'new_password' => 'nullable|string|min:3|max:50',
            'confirm_password' => 'nullable|string|same:new_password',
        ]);

        $user = $request->user();
        $customer = $this->getAuthenticatedCustomer($user);

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Profil pelanggan tidak ditemukan.'], 404);
        }

        $hotspotUserId = (int) $request->input('hotspot_user_id');
        $authType = $request->input('auth_type');
        $newUsername = $request->input('new_username');
        $newPassword = ($authType === 'vc') ? $newUsername : $request->input('new_password');

        $result = $this->selfService->changeHotspotCredentials(
            customerId: $customer->id,
            hotspotUserId: $hotspotUserId,
            newUsername: $newUsername,
            newPassword: $newPassword
        );

        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
        ], $result['success'] ? 200 : 422);
    }

    /**
     * Format bytes helper.
     */
    protected function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);
        return round($bytes, $precision) . ' ' . $units[$pow];
    }

    /**
     * Customer Tickets List API.
     */
    public function tickets(Request $request): JsonResponse
    {
        $user = $request->user();
        $customer = $this->getAuthenticatedCustomer($user);

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Profil pelanggan tidak ditemukan.'], 404);
        }

        $perPage = min(50, max(1, (int) $request->input('per_page', 15)));
        $paginator = $this->supportService->getPaginatedTickets($customer->id, $perPage);

        $items = collect($paginator->items())->map(fn($t) => [
            'id' => $t->id,
            'uuid' => $t->uuid,
            'ticket_number' => $t->ticket_number ?? ('TKT-' . str_pad((string) $t->id, 6, '0', STR_PAD_LEFT)),
            'title' => $t->title,
            'subject' => $t->title,
            'description' => $t->description,
            'category' => $t->category,
            'priority' => $t->priority,
            'status' => $t->status,
            'photos' => $t->photos ?? [],
            'created_at' => $t->created_at?->toIso8601String(),
            'resolved_at' => $t->resolved_at?->toIso8601String(),
            'resolution_notes' => $t->resolution_notes,
        ]);

        return response()->json([
            'success' => true,
            'data' => $items,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Create Support Ticket API.
     */
    public function createTicket(Request $request): JsonResponse
    {
        $request->validate([
            'title' => 'required_without:subject|nullable|string|max:150',
            'subject' => 'required_without:title|nullable|string|max:150',
            'description' => 'required|string',
            'category' => 'nullable|string',
            'priority' => 'nullable|string|in:low,normal,medium,high,critical',
            'photos.*' => 'nullable|image|max:5120',
        ]);

        $user = $request->user();
        $customer = $this->getAuthenticatedCustomer($user);

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Profil pelanggan tidak ditemukan.'], 404);
        }

        $photos = [];
        if ($request->hasFile('photos')) {
            foreach ($request->file('photos') as $file) {
                $path = $file->store('tickets', 'public');
                $photos[] = asset('storage/' . $path);
            }
        }

        $title = trim((string) ($request->input('title') ?: $request->input('subject') ?: ''));
        $rawPriority = strtolower(trim((string) ($request->input('priority') ?: 'medium')));
        $mappedPriority = $rawPriority === 'normal' ? 'medium' : $rawPriority;
        $category = trim((string) ($request->input('category') ?: 'gangguan'));

        $data = [
            'title' => $title,
            'description' => $request->input('description'),
            'category' => $category,
            'priority' => $mappedPriority,
            'photos' => $photos,
        ];

        $result = $this->supportService->createTicket($customer->id, $data);

        return response()->json([
            'success' => true,
            'message' => 'Laporan gangguan berhasil dikirim. Teknisi kami akan segera memproses.',
            'ticket_id' => $result['ticket_id'] ?? null,
        ], 201);
    }

    /**
     * Customer Ticket Detail API.
     */
    public function ticketDetail(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $customer = $this->getAuthenticatedCustomer($user);

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Profil pelanggan tidak ditemukan.'], 404);
        }

        $t = $this->supportService->getTicketDetails($customer->id, $id);

        if (!$t) {
            return response()->json(['success' => false, 'message' => 'Tiket tidak ditemukan.'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $t->id,
                'uuid' => $t->uuid,
                'ticket_number' => $t->ticket_number ?? ('TKT-' . str_pad((string) $t->id, 6, '0', STR_PAD_LEFT)),
                'title' => $t->title,
                'subject' => $t->title,
                'description' => $t->description,
                'category' => $t->category,
                'priority' => $t->priority,
                'status' => $t->status,
                'photos' => $t->photos ?? [],
                'created_at' => $t->created_at?->toIso8601String(),
                'resolved_at' => $t->resolved_at?->toIso8601String(),
                'resolution_notes' => $t->resolution_notes,
                'assigned_to' => $t->assignedTo?->name,
            ],
        ]);
    }

    /**
     * Customer Notifications API.
     */
    public function notifications(Request $request): JsonResponse
    {
        $user = $request->user();

        $notifications = Notification::where('recipient_id', $user->id)
            ->latest('created_at')
            ->paginate(20);

        $unreadCount = Notification::where('recipient_id', $user->id)
            ->where(function($q) {
                $q->where('status', '!=', 'read')
                  ->orWhereNull('status');
            })
            ->count();

        $items = collect($notifications->items())->map(fn($n) => [
            'id' => $n->id,
            'title' => $n->title,
            'message' => $n->message,
            'type' => $n->type,
            'status' => $n->status,
            'is_read' => ($n->status === 'read'),
            'created_at' => $n->created_at?->toIso8601String(),
        ]);

        return response()->json([
            'success' => true,
            'unread_count' => $unreadCount,
            'data' => $items,
            'pagination' => [
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
                'total' => $notifications->total(),
            ],
        ]);
    }

    /**
     * Mark single customer notification as read.
     */
    public function markAsRead(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $notif = Notification::where('recipient_id', $user->id)->find($id);

        if (!$notif) {
            return response()->json([
                'success' => false,
                'message' => 'Notifikasi tidak ditemukan.',
            ], 404);
        }

        $notif->status = 'read';
        $notif->save();

        return response()->json([
            'success' => true,
            'message' => 'Notifikasi ditandai sudah dibaca.',
        ]);
    }

    /**
     * Mark all customer notifications as read.
     */
    public function markAllAsRead(Request $request): JsonResponse
    {
        $user = $request->user();
        Notification::where('recipient_id', $user->id)
            ->where(function($q) {
                $q->where('status', '!=', 'read')
                  ->orWhereNull('status');
            })
            ->update(['status' => 'read']);

        return response()->json([
            'success' => true,
            'message' => 'Semua notifikasi ditandai sudah dibaca.',
        ]);
    }

    /**
     * Update Profile API.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'nullable|email|max:100',
            'phone' => 'nullable|string|max:20',
        ]);

        $user = $request->user();
        $this->profileService->updateProfile($user->id, [
            'name' => $request->input('name'),
            'email' => $request->input('email'),
            'phone' => $request->input('phone'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Profil berhasil diperbarui.',
        ]);
    }

    /**
     * Change Password API.
     */
    public function changePassword(Request $request): JsonResponse
    {
        // Normalize confirmation parameter name
        if (!$request->has('new_password_confirmation')) {
            $conf = $request->input('password_confirmation') ?? $request->input('confirm_password');
            if ($conf !== null) {
                $request->merge(['new_password_confirmation' => $conf]);
            }
        }
        // Normalize new password parameter name
        if (!$request->has('new_password') && $request->has('password')) {
            $request->merge(['new_password' => $request->input('password')]);
        }

        $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed',
        ]);

        $user = $request->user();
        $result = $this->profileService->changePassword(
            $user->id,
            $request->input('current_password'),
            $request->input('new_password')
        );

        if (!$result['success']) {
            return response()->json(['success' => false, 'message' => $result['message']], 422);
        }

        $user->update(['password_changed_at' => now()]);

        return response()->json([
            'success' => true,
            'message' => 'Kata sandi berhasil diubah.',
        ]);
    }

    /**
     * Contact Admin / WhatsApp CS API.
     */
    public function contactAdmin(Request $request): JsonResponse
    {
        $user = $request->user();
        $customer = $this->getAuthenticatedCustomer($user);
        $branch = $customer?->branch;

        $host = request()->getHost();
        $subdomain = explode('.', $host)[0];
        $defaultTenantName = ($subdomain && !in_array($subdomain, ['localhost', '127', 'dsbilling', 'www'])) ? ucfirst($subdomain) : config('app.name', 'dsBilling');

        $companyName = Setting::getValue('company.name') ?: $branch?->name ?: $defaultTenantName;
        $companyPhone = Setting::getValue('company.phone') ?: Setting::getValue('company.whatsapp') ?: $branch?->phone ?: null;
        $companyWhatsapp = Setting::getValue('company.whatsapp') ?: $companyPhone;
        $companyLogo = Setting::getValue('company.logo_url') ?: Setting::getValue('company.logo') ?: asset('images/logo.png');
        $companyEmail = Setting::getValue('company.email') ?: Setting::getValue('company.support_email') ?: $branch?->email ?: ('cs@' . (str_contains($host, '.') ? $host : 'dsbilling.id'));

        $waUrl = null;
        if (!empty($companyWhatsapp)) {
            $cleanPhone = preg_replace('/[^0-9]/', '', (string)$companyWhatsapp);
            if (str_starts_with($cleanPhone, '0')) {
                $cleanPhone = '62' . substr($cleanPhone, 1);
            }
            $custName = urlencode($customer?->name ?? $user->name);
            $custCode = urlencode($customer?->code ?? '-');
            $message = urlencode("Halo Admin {$companyName}, saya {$custName} (ID: {$custCode}) ingin bertanya perihal layanan internet saya.");
            $waUrl = "https://wa.me/{$cleanPhone}?text={$message}";
        }

        return response()->json([
            'success' => true,
            'data' => [
                'company_name' => $companyName,
                'company_logo' => $companyLogo,
                'whatsapp' => $companyWhatsapp,
                'phone' => $companyPhone,
                'whatsapp_url' => $waUrl,
                'email' => $companyEmail,
            ],
        ]);
    }

    /**
     * List Available Service Plans for Change Plan Request.
     */
    public function getAvailablePlans(Request $request): JsonResponse
    {
        $category = strtolower(trim((string) $request->input('category', 'all')));
        if (empty($category)) {
            $category = 'all';
        }
        $user = $request->user();
        $customer = $this->getAuthenticatedCustomer($user);

        $query = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()
            ->where(function ($q) {
                $q->whereIn('status', ['active', 'enabled', '1', 'aktif'])->orWhereNull('status');
            })
            ->where(function ($q) {
                $q->whereNull('is_free')->orWhere('is_free', false);
            })
            ->where(function ($q) {
                $q->where('base_price', '>', 0)
                  ->orWhere('reseller_price', '>', 0)
                  ->orWhere('owner_price', '>', 0)
                  ->orWhere('cost_price', '>', 0);
            })
            ->where(function ($q) {
                $q->whereNull('visibility')->orWhere('visibility', '!=', 'hidden');
            })
            ->where('name', 'NOT LIKE', '%gratis%')
            ->where('name', 'NOT LIKE', '%isolir%')
            ->where('name', 'NOT LIKE', '%voucher%')
            ->where(function ($q) {
                $q->whereNull('service_type')
                  ->orWhereRaw('LOWER(service_type) NOT IN (?, ?, ?)', ['voucher', 'hotspot_voucher', 'member_voucher']);
            });

        // Filter branch only if there are profiles specifically defined for this branch
        if ($customer && $customer->branch_id) {
            $hasBranchProfiles = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()
                ->where('branch_id', $customer->branch_id)
                ->exists();

            if ($hasBranchProfiles) {
                $query->where(function ($q) use ($customer) {
                    $q->where('branch_id', $customer->branch_id)
                      ->orWhereNull('branch_id')
                      ->orWhere('branch_id', 0);
                });
            }
        }

        if ($category === 'pppoe') {
            $query->where(function ($q) {
                $q->whereRaw('LOWER(service_type) IN (?, ?, ?)', ['pppoe', 'combined', 'ftth'])
                  ->orWhereNull('service_type');
            });
        } elseif ($category === 'hotspot') {
            $query->where(function ($q) {
                $q->whereRaw('LOWER(service_type) IN (?, ?)', ['hotspot', 'member_hotspot'])
                  ->orWhere('service_type', 'LIKE', '%hotspot%');
            });
        }

        $rawPlans = $query->orderBy('base_price')->get();

        // Safety fallback: if filters were too restrictive, load all non-voucher service profiles
        if ($rawPlans->isEmpty()) {
            $fallbackQuery = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()
                ->where('name', 'NOT LIKE', '%isolir%')
                ->where('name', 'NOT LIKE', '%gratis%')
                ->where('name', 'NOT LIKE', '%voucher%');

            if ($category === 'pppoe') {
                $fallbackQuery->where(function ($q) {
                    $q->whereRaw('LOWER(service_type) IN (?, ?, ?)', ['pppoe', 'combined', 'ftth'])->orWhereNull('service_type');
                });
            } elseif ($category === 'hotspot') {
                $fallbackQuery->where('service_type', 'LIKE', '%hotspot%');
            }

            $rawPlans = $fallbackQuery->orderBy('base_price')->get();
        }

        $plans = $rawPlans->map(function ($plan) {
            $rawType = strtolower($plan->service_type ?? '');
            $typeLabel = (in_array($rawType, ['hotspot', 'member_hotspot']) || str_contains($rawType, 'hotspot')) ? 'Hotspot' : 'PPPoE';
            $price = (int) ($plan->price ?? $plan->base_price ?? $plan->reseller_price ?? $plan->owner_price ?? 0);
            return [
                'id' => $plan->id,
                'name' => $plan->name,
                'type' => $typeLabel,
                'service_type' => $typeLabel,
                'price' => $price,
                'price_formatted' => 'Rp ' . number_format($price, 0, ',', '.'),
                'download_speed' => $plan->download_speed ? ($plan->download_speed . ' Mbps') : '-',
                'upload_speed' => $plan->upload_speed ? ($plan->upload_speed . ' Mbps') : '-',
                'description' => $plan->description ?: 'Koneksi Cepat & Kuota Unlimited',
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $plans,
        ]);
    }

    /**
     * Submit Change Plan Request.
     */
    public function requestChangePlan(Request $request): JsonResponse
    {
        $request->validate([
            'plan_id' => 'required',
            'reason' => 'nullable|string|max:500',
        ]);

        $user = $request->user();
        $customer = $this->getAuthenticatedCustomer($user);

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Data pelanggan tidak ditemukan.'], 404);
        }

        $newPlan = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()->find($request->input('plan_id'));
        if (!$newPlan) {
            return response()->json(['success' => false, 'message' => 'Paket layanan yang dipilih tidak ditemukan.'], 404);
        }

        $data = $this->dashboardService->getDashboardData($customer->id);
        $currentPlan = $data['service_profile'];

        if (!$currentPlan) {
            $custService = CustomerService::withoutGlobalScopes()
                ->where('customer_id', $customer->id)
                ->whereNotNull('service_profile_id')
                ->first();
            if ($custService?->service_profile_id) {
                $currentPlan = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()->find($custService->service_profile_id);
            }
        }

        if ($currentPlan && $currentPlan->id === $newPlan->id) {
            return response()->json(['success' => false, 'message' => 'Anda sudah menggunakan paket ini.'], 422);
        }

        $currentPrice = (int) ($currentPlan?->price ?? $currentPlan?->base_price ?? $currentPlan?->reseller_price ?? 0);
        $newPrice = (int) ($newPlan->price ?? $newPlan->base_price ?? $newPlan->reseller_price ?? 0);
        $changeType = ($newPrice >= $currentPrice) ? 'Upgrade' : 'Downgrade';

        $reason = trim((string) $request->input('reason', '-'));

        // 1. Create In-App Notification (Resilient against foreign key / missing user)
        try {
            $adminUser = User::whereIn('role', ['admin', 'superadmin', 'owner', 'administrator'])->first() ?? User::first();
            $recipientId = $adminUser?->id ?? $user->id;

            Notification::create([
                'uuid' => (string) Str::uuid(),
                'recipient_id' => $recipientId,
                'title' => "[Pengajuan {$changeType} Paket] {$customer->name}",
                'message' => "Pelanggan {$customer->name} (#{$customer->code}) mengajukan {$changeType} paket dari \"{$currentPlan?->name}\" ke \"{$newPlan->name}\". Alasan: {$reason}",
                'type' => 'system',
                'status' => 'pending',
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);
        } catch (\Throwable $e) {
            Log::warning("[requestChangePlan] Notification error: " . $e->getMessage());
        }

        // 2. Create Support Ticket (Helpdesk / Service Ticket)
        try {
            $this->supportService->createTicket($customer->id, [
                'title' => "Pengajuan {$changeType} Paket ke {$newPlan->name}",
                'description' => "Pelanggan {$customer->name} (#{$customer->code}) mengajukan {$changeType} paket layanan dari \"{$currentPlan?->name}\" ke \"{$newPlan->name}\".\nAlasan: {$reason}",
                'category' => 'service',
                'priority' => 'medium',
                'photos' => [],
            ]);
        } catch (\Throwable $e) {
            Log::warning("[requestChangePlan] Ticket error: " . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => "Permintaan {$changeType} paket ke \"{$newPlan->name}\" berhasil dikirim! Tim operasional kami akan segera memproses dalam 1x24 jam.",
        ]);
    }

    /**
     * Speedtest Server Config API.
     */
    public function speedtestConfig(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'public_ip' => $request->ip(),
                'isp_name' => Setting::getValue('company.name', 'dsBilling High-Speed Fiber'),
                'server_name' => 'Local ISP Edge Server',
                'ping_url' => url('/speedtest/ping'),
                'download_url' => url('/speedtest/download'),
                'upload_url' => url('/speedtest/upload'),
            ],
        ]);
    }
}
