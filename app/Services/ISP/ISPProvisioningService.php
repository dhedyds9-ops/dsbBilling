<?php

namespace App\Services\ISP;

use App\Integration\MikroTik\Services\RouterOSService;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\Router;
use Illuminate\Support\Facades\Log;
use Throwable;

class ISPProvisioningService
{
    public function __construct(
        private RouterOSService $routerOSService
    ) {}

    public function suspendCustomerService(CustomerService $customerService): array
    {
        $result = [
            'success' => false,
            'disabled' => 0,
            'kicked' => 0,
            'routers_checked' => 0,
            'errors' => [],
            'service_type' => null,
            'usernames' => [],
        ];

        try {
            $pppoeUser = $customerService->pppoeUser()->first();
            $hotspotUser = $customerService->hotspotUser()->first();

            $targets = [];

            if ($pppoeUser && !empty($pppoeUser->username)) {
                $targets[] = [
                    'kind' => 'pppoe',
                    'username' => $pppoeUser->username,
                ];
                $result['service_type'] = 'pppoe';
                $result['usernames'][] = $pppoeUser->username;
            }

            if ($hotspotUser && !empty($hotspotUser->username)) {
                $targets[] = [
                    'kind' => 'hotspot',
                    'username' => $hotspotUser->username,
                ];
                $result['service_type'] = $result['service_type'] ?? 'hotspot';
                $result['usernames'][] = $hotspotUser->username;
            }

            if (empty($targets)) {
                $csUsername = $customerService->username;
                if (!empty($csUsername)) {
                    $serviceType = $customerService->service?->type;
                    $kind = ($serviceType && str_contains(strtolower($serviceType), 'hotspot')) ? 'hotspot' : 'pppoe';
                    $targets[] = [
                        'kind' => $kind,
                        'username' => $csUsername,
                    ];
                    $result['service_type'] = $kind;
                    $result['usernames'][] = $csUsername;
                }
            }

            if (empty($targets)) {
                $result['errors'][] = 'Tidak ada username PPPoE / Hotspot yang ditemukan untuk CustomerService #' . $customerService->id;
                return $result;
            }

            $routers = Router::active()->get();
            if ($routers->isEmpty()) {
                $result['errors'][] = 'Tidak ada Router MikroTik aktif.';
                return $result;
            }

            $suspendMode = \App\Models\Setting::getValue('billing.suspend_mode', 'soft'); // 'soft' (Walled Garden/Profile change) or 'hard' (Disable secret)
            $isolirProfile = \App\Models\Setting::getValue('billing.isolir_profile', 'ISOLIR');

            foreach ($routers as $router) {
                try {
                    $driver = $this->routerOSService->getDriver($router);
                    if (!$driver->connect()) {
                        continue;
                    }
                    $result['routers_checked']++;
                } catch (Throwable $e) {
                    Log::warning('ISPProvisioning skip router connect gagal', [
                        'router_id' => $router->id,
                        'cs_id' => $customerService->id,
                        'err' => $e->getMessage(),
                    ]);
                    continue;
                }

                try {
                    foreach ($targets as $t) {
                        $username = $t['username'];
                        try {
                            if ($suspendMode === 'soft') {
                                // SOFT ISOLIR: Ganti profile ke isolir (Walled Garden / Payment Portal) lalu kick session
                                if ($t['kind'] === 'pppoe') {
                                    $changed = $driver->setPppSecretProfile($username, $isolirProfile);
                                    if ($changed) $result['disabled']++;
                                    $kicked = $driver->disconnectPppoeUser($username);
                                    if ($kicked) $result['kicked']++;
                                } else {
                                    $changed = $driver->setHotspotUserProfile($username, $isolirProfile);
                                    if ($changed) $result['disabled']++;
                                    $kicked = $driver->disconnectHotspotUser($username);
                                    if ($kicked) $result['kicked']++;
                                }
                            } else {
                                // HARD ISOLIR: Disable secret & putus koneksi total
                                if ($t['kind'] === 'pppoe') {
                                    $disabled = $driver->disablePppSecret($username);
                                    if ($disabled) $result['disabled']++;
                                    $kicked = $driver->disconnectPppoeUser($username);
                                    if ($kicked) $result['kicked']++;
                                } else {
                                    $disabled = $driver->disableHotspotUser($username);
                                    if ($disabled) $result['disabled']++;
                                    $kicked = $driver->disconnectHotspotUser($username);
                                    if ($kicked) $result['kicked']++;
                                }
                            }

                            // RADIUS PoD kick (RFC 5176) untuk user berbasis FreeRADIUS
                            try {
                                $nas = \App\Models\ISP\RadiusNas::withoutGlobalScopes()->where('nas_ip_address', $router->ip_address)->first();
                                if ($nas) {
                                    app(\App\Services\ISP\Radius\RFC5176DisconnectService::class)->sendDisconnect($nas, [
                                        \App\Services\ISP\Radius\RFC5176DisconnectService::ATTR_USER_NAME => $username,
                                    ]);
                                }
                            } catch (Throwable $e) {}
                        } catch (Throwable $e) {
                            $result['errors'][] = sprintf('Router #%d (%s/%s): %s', $router->id, $t['kind'], $username, $e->getMessage());
                        }
                    }
                } catch (Throwable $e) {
                    $result['errors'][] = sprintf('Router #%d loop error: %s', $router->id, $e->getMessage());
                }

                try { $driver->disconnect(); } catch (Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Swallowed exception caught: " . $e->getMessage());
        }
            }

            // Sukses hanya bila minimal satu router benar-benar terjangkau DAN aksi isolir
            // diterapkan (atau idempoten: sudah terisolir tanpa error). Ini mencegah DB
            // ditandai 'suspended' ketika seluruh router gagal connect (tidak diisolir nyata).
            $reachable = $result['routers_checked'] > 0;
            $result['success'] = $reachable
                && (($result['disabled'] > 0 || $result['kicked'] > 0) || count($result['errors']) === 0);

            if ($result['success']) {
                try {
                    $customerService->timestamps = false;
                    $customerService->status = 'suspended';
                    $customerService->suspended_at = $customerService->suspended_at ?? now();
                    $customerService->saveQuietly();

                    if ($pppoeUser) {
                        $pppoeUser->timestamps = false;
                        $pppoeUser->status = 'suspended';
                        $pppoeUser->suspended_at = $customerService->suspended_at;
                        $pppoeUser->saveQuietly();
                    }
                    if ($hotspotUser) {
                        $hotspotUser->timestamps = false;
                        $hotspotUser->status = 'suspended';
                        $hotspotUser->suspended_at = $customerService->suspended_at;
                        $hotspotUser->saveQuietly();
                    }
                    if ($customerService->customer) {
                        $customerService->customer->update(['status' => 'suspend']);
                    }

                    // Otomatis kirim notifikasi WhatsApp Isolir beserta Direct Payment Link
                    try {
                        $unpaidInvoice = \App\Models\Billing\Invoice::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
                            ->whereNull('deleted_at')
                            ->where('customer_id', $customerService->customer_id)
                            ->whereIn('status', ['unpaid', 'overdue', 'partial'])
                            ->orderBy('due_date', 'asc')
                            ->first();
                        if ($unpaidInvoice) {
                            app(\App\Services\Notifications\WhatsApp\WhatsAppNotificationService::class)->notifyServiceSuspended($unpaidInvoice);
                        }
                    } catch (\Throwable $waErr) {
                        Log::warning('Gagal kirim notif WhatsApp saat suspendCustomerService: ' . $waErr->getMessage());
                    }
                } catch (Throwable $e) {
                    $result['errors'][] = 'Update DB status CustomerService gagal: ' . $e->getMessage();
                }
            }

            Log::info('ISPProvisioning suspendCustomerService selesai', [
                'cs_id' => $customerService->id,
                'result' => $result,
            ]);

            return $result;
        } catch (Throwable $e) {
            $result['errors'][] = 'FATAL: ' . $e->getMessage();
            Log::error('ISPProvisioning suspendCustomerService FATAL', [
                'cs_id' => $customerService->id,
                'err' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return $result;
        }
    }

    public function reactivateCustomerService(CustomerService $customerService): array
    {
        $result = [
            'success' => false,
            'enabled' => 0,
            'kicked' => 0,
            'routers_checked' => 0,
            'errors' => [],
            'service_type' => null,
            'usernames' => [],
        ];

        try {
            $pppoeUser = $customerService->pppoeUser()->first();
            $hotspotUser = $customerService->hotspotUser()->first();

            $targets = [];

            if ($pppoeUser && !empty($pppoeUser->username)) {
                $targets[] = [
                    'kind' => 'pppoe',
                    'username' => $pppoeUser->username,
                ];
                $result['service_type'] = 'pppoe';
                $result['usernames'][] = $pppoeUser->username;
            }

            if ($hotspotUser && !empty($hotspotUser->username)) {
                $targets[] = [
                    'kind' => 'hotspot',
                    'username' => $hotspotUser->username,
                ];
                $result['service_type'] = $result['service_type'] ?? 'hotspot';
                $result['usernames'][] = $hotspotUser->username;
            }

            if (empty($targets)) {
                $csUsername = $customerService->username;
                if (!empty($csUsername)) {
                    $serviceType = $customerService->service?->type;
                    $kind = ($serviceType && str_contains(strtolower($serviceType), 'hotspot')) ? 'hotspot' : 'pppoe';
                    $targets[] = [
                        'kind' => $kind,
                        'username' => $csUsername,
                    ];
                    $result['service_type'] = $kind;
                    $result['usernames'][] = $csUsername;
                }
            }

            if (empty($targets)) {
                $result['errors'][] = 'Tidak ada username PPPoE / Hotspot yang ditemukan untuk CustomerService #' . $customerService->id;
                return $result;
            }

            $routers = Router::active()->get();
            if ($routers->isEmpty()) {
                Log::info('ISPProvisioning reactivate: Tidak ada Router MikroTik aktif, menerapkan aktivasi database lokal');
            }

            $activeProfile = $customerService->serviceProfile?->name ?? 'default';

            foreach ($routers as $router) {
                try {
                    $driver = $this->routerOSService->getDriver($router);
                    if (!$driver->connect()) {
                        continue;
                    }
                    $result['routers_checked']++;
                } catch (Throwable $e) {
                    Log::warning('ISPProvisioning skip router connect gagal (reactivate)', [
                        'router_id' => $router->id,
                        'cs_id' => $customerService->id,
                        'err' => $e->getMessage(),
                    ]);
                    continue;
                }

                try {
                    foreach ($targets as $t) {
                        $username = $t['username'];
                        try {
                            if ($t['kind'] === 'pppoe') {
                                $enabled = $driver->enablePppSecret($username);
                                if ($customerService->serviceProfile) {
                                    $driver->setPppSecretProfile($username, $activeProfile);
                                }
                                if ($enabled) $result['enabled']++;
                                $kicked = $driver->disconnectPppoeUser($username);
                                if ($kicked) $result['kicked']++;
                            } else {
                                $enabled = $driver->enableHotspotUser($username);
                                if ($customerService->serviceProfile) {
                                    $driver->setHotspotUserProfile($username, $activeProfile);
                                }
                                if ($enabled) $result['enabled']++;
                                $kicked = $driver->disconnectHotspotUser($username);
                                if ($kicked) $result['kicked']++;
                            }

                            // RADIUS PoD kick (RFC 5176) untuk mengaktifkan kembali sesi
                            try {
                                $nas = \App\Models\ISP\RadiusNas::withoutGlobalScopes()->where('nas_ip_address', $router->ip_address)->first();
                                if ($nas) {
                                    app(\App\Services\ISP\Radius\RFC5176DisconnectService::class)->sendDisconnect($nas, [
                                        \App\Services\ISP\Radius\RFC5176DisconnectService::ATTR_USER_NAME => $username,
                                    ]);
                                }
                            } catch (Throwable $e) {}
                        } catch (Throwable $e) {
                            $result['errors'][] = sprintf('Router #%d (%s/%s): %s', $router->id, $t['kind'], $username, $e->getMessage());
                        }
                    }
                } catch (Throwable $e) {
                    $result['errors'][] = sprintf('Router #%d loop error: %s', $router->id, $e->getMessage());
                }

                try { $driver->disconnect(); } catch (Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Swallowed exception caught: " . $e->getMessage());
        }
            }

            $result['success'] = ($result['enabled'] > 0 || count($result['errors']) === 0);

            // Selalu pulihkan status record database agar pelanggan yang sudah lunas tidak tetap terisolir di CRM
            try {
                $customerService->timestamps = false;
                if ($customerService->status === 'suspended' || $customerService->status === 'pending') {
                    $customerService->status = 'active';
                }
                $customerService->suspended_at = null;
                if (empty($customerService->activated_at)) {
                    $customerService->activated_at = now();
                }
                $customerService->saveQuietly();

                if ($pppoeUser) {
                    $pppoeUser->timestamps = false;
                    $pppoeUser->status = 'active';
                    $pppoeUser->suspended_at = null;
                    $pppoeUser->saveQuietly();
                }
                if ($hotspotUser) {
                    $hotspotUser->timestamps = false;
                    $hotspotUser->status = 'active';
                    $hotspotUser->suspended_at = null;
                    $hotspotUser->saveQuietly();
                }
                if ($customerService->customer) {
                    $customerService->customer->update(['status' => 'active']);
                }
            } catch (Throwable $e) {
                $result['errors'][] = 'Update DB status CustomerService gagal: ' . $e->getMessage();
            }

            Log::info('ISPProvisioning reactivateCustomerService selesai', [
                'cs_id' => $customerService->id,
                'result' => $result,
            ]);

            return $result;
        } catch (Throwable $e) {
            $result['errors'][] = 'FATAL: ' . $e->getMessage();
            Log::error('ISPProvisioning reactivateCustomerService FATAL', [
                'cs_id' => $customerService->id,
                'err' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return $result;
        }
    }

    /**
     * Isolir/suspend seluruh layanan pelanggan (PPPoE & Hotspot) beserta statusnya.
     *
     * SSOT aksi isolir level pelanggan dari UI agar Livewire tetap tipis.
     * Setiap CustomerService diproses independen (fail-open per layanan) sehingga
     * kegagalan satu layanan (mis. router offline) tidak membatalkan layanan lain.
     *
     * @return array<int,bool> map CustomerService id => berhasil/tidak
     */
    public function suspendCustomer(Customer $customer, int $userId = 0): array
    {
        $customer->update(['status' => 'suspend']);

        $results = [];

        foreach ($customer->customerServices()->with(['pppoeUser', 'hotspotUser'])->get() as $customerService) {
            try {
                $customerService->update([
                    'status' => 'suspended',
                    'suspended_at' => now(),
                ]);

                if ($customerService->pppoeUser) {
                    app(PPPoEService::class)->suspendPPPoEUser($customerService->pppoeUser->id, $userId);
                }

                if ($customerService->hotspotUser) {
                    app(HotspotService::class)->suspendHotspotUser($customerService->hotspotUser->id, $userId);
                }

                $results[$customerService->id] = true;
            } catch (Throwable $e) {
                $results[$customerService->id] = false;
                Log::error('ISPProvisioning suspendCustomer gagal pada CustomerService', [
                    'customer_id' => $customer->id,
                    'cs_id' => $customerService->id,
                    'err' => $e->getMessage(),
                ]);
            }
        }

        return $results;
    }

    /**
     * Aktifkan kembali seluruh layanan pelanggan (PPPoE & Hotspot) beserta statusnya.
     *
     * SSOT aksi reaktivasi level pelanggan dari UI agar Livewire tetap tipis.
     * Setiap CustomerService diproses independen (fail-open per layanan).
     *
     * @return array<int,bool> map CustomerService id => berhasil/tidak
     */
    public function reactivateCustomer(Customer $customer, int $userId = 0): array
    {
        $customer->update(['status' => 'active']);

        $results = [];

        foreach ($customer->customerServices()->with(['pppoeUser', 'hotspotUser'])->get() as $customerService) {
            try {
                $customerService->update([
                    'status' => 'active',
                    'suspended_at' => null,
                ]);

                if ($customerService->pppoeUser) {
                    app(PPPoEService::class)->reactivatePPPoEUser($customerService->pppoeUser->id, $userId);
                }

                if ($customerService->hotspotUser) {
                    app(HotspotService::class)->activateHotspotUser($customerService->hotspotUser->id, $userId);
                }

                $results[$customerService->id] = true;
            } catch (Throwable $e) {
                $results[$customerService->id] = false;
                Log::error('ISPProvisioning reactivateCustomer gagal pada CustomerService', [
                    'customer_id' => $customer->id,
                    'cs_id' => $customerService->id,
                    'err' => $e->getMessage(),
                ]);
            }
        }

        return $results;
    }
}
