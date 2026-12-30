<?php
namespace App\Livewire\ResellerPortal\Customer;

use App\Livewire\AdminComponent;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\Odp;
use App\Models\ISP\Onu;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\Router;
use App\Models\ISP\ServiceProfile;
use Illuminate\Support\Str;

class Edit extends AdminComponent
{
    public $customerId;
    
    // Section 1: Customer Profile
    public $name;
    public $phone;
    public $email;
    public $address;
    public $latitude;
    public $longitude;
    public $notes;

    // Section 2: Service & Network
    public $service_type = 'pppoe'; // 'pppoe' or 'hotspot'
    public $login_method = 'username_and_password';
    public $username;
    public $password;
    public $router_id;
    public $service_profile_id;
    public $static_ip;
    public $mac_address;
    public $odp_id;
    public $port_number;
    public $onu_id; // ONU Serial Number or ID

    // Section 3: Billing & Status
    public $status = 'active';
    public $suspended_at;
    public $billing_cycle = 'monthly';
    public $setup_fee = 0;

    // Akun Portal Pelanggan
    public $portal_username = '';
    public $portal_password = '';
    public string $initialPortalPassword = '';
    public bool $send_whatsapp_on_save = false;

    public function mount($id = null)
    {
        parent::mount();
        $this->activeModule = 'reseller-portal';
        $this->activePage = 'customers.index';
        
        $ownerId = auth()->user()->getEffectiveResellerId();
        $customer = Customer::with([
            'customerServices.serviceProfile',
            'customerServices.onu',
            'customerServices.pppoeUser',
            'customerServices.hotspotUser',
        ])
        ->where(function($q) use ($ownerId) {
            $q->where('reseller_id', $ownerId)->orWhere('created_by', $ownerId);
        })->findOrFail($id);

        $this->customerId = $customer->id;
        $this->name = $customer->name;
        $this->phone = $customer->phone;
        $this->email = $customer->email;
        $this->address = $customer->address;
        $this->latitude = $customer->latitude;
        $this->longitude = $customer->longitude;
        $this->notes = $customer->notes;
        $this->status = $customer->status ?? 'active';

        $cs = $customer->customerServices->first();
        $pppoe = $cs?->pppoeUser;
        $hotspot = $cs?->hotspotUser;

        $this->suspended_at = $cs?->suspended_at ? $cs->suspended_at->format('Y-m-d') : ($pppoe?->suspended_at ? $pppoe->suspended_at->format('Y-m-d') : ($hotspot?->suspended_at ? $hotspot->suspended_at->format('Y-m-d') : null));

        if ($hotspot && !$pppoe) {
            $this->service_type = 'hotspot';
            $userModel = $hotspot;
        } else {
            $this->service_type = 'pppoe';
            $userModel = $pppoe;
        }

        $this->username = $userModel?->username ?? $cs?->username ?? '';
        $this->password = $userModel?->password ?? $cs?->password ?? '';
        $this->service_profile_id = $userModel?->service_profile_id ?? $cs?->service_profile_id ?? '';
        $this->router_id = $userModel?->router_id ?? '';
        $this->static_ip = $userModel?->static_ip ?? '';
        $this->mac_address = $userModel?->mac_address ?? '';
        $this->odp_id = $userModel?->odp_id ?? '';
        $this->port_number = $userModel?->port_number ?? '';
        $this->billing_cycle = $userModel?->billing_cycle ?? 'monthly';
        $this->setup_fee = $userModel?->setup_fee ?? 0;
        $this->onu_id = $cs?->onu?->serial_number ?? $customer->onu_device['sn'] ?? '';

        // Akun Portal Pelanggan: tampilkan ID login & password (jika tersimpan terenkripsi)
        $portalUser = $customer->user_id ? \App\Models\User::find($customer->user_id) : null;
        $this->portal_username = $portalUser?->username ?: ($customer->code ?: $this->username);
        $this->portal_password = \App\Services\CustomerPortal\CustomerCredentialService::getPlainPortalPassword($portalUser, $customer, $cs) ?? '';
        $this->initialPortalPassword = (string) $this->portal_password;

        $this->breadcrumbs = [
            ['label' => 'Reseller Portal', 'url' => route('reseller-portal.dashboard')],
            ['label' => 'Pelanggan Saya', 'url' => route('reseller-portal.customers.index')],
            ['label' => 'Edit ' . $customer->name],
        ];
    }

    public function updatedLoginMethod($val)
    {
        if ($val === 'username_only') {
            $this->password = $this->username;
        }
    }

    public function updatedUsername($val)
    {
        if ($this->login_method === 'username_only') {
            $this->password = $val;
        }
    }

    public function generatePortalPassword()
    {
        $this->portal_password = \App\Services\CustomerPortal\CustomerCredentialService::generatePassword();
    }

    /**
     * Sinkronkan akun portal pelanggan (buat bila belum ada) dan simpan password bila diberikan.
     *
     * @return array{0: ?\App\Models\CRM\Customer, 1: ?\App\Models\User, 2: ?string}
     */
    protected function syncPortalAccount(?string $plainPassword = null): array
    {
        $customer = Customer::findOrFail($this->customerId);
        $cs = $customer->customerServices()->first();

        $synced = app(\App\Services\CustomerPortal\CustomerCredentialService::class)->syncPortalAccountForCustomer(
            $customer,
            [
                'name' => $this->name ?: $customer->name,
                'whatsapp' => $this->phone ?: $customer->phone,
                'pppoe_username' => $this->username ?: null,
            ],
            $plainPassword,
            $cs
        );

        $this->portal_username = $synced['portal_username'];
        if (!empty($synced['plain_password'])) {
            $this->portal_password = $synced['plain_password'];
        }

        return [$synced['customer'], $synced['user'], $synced['plain_password']];
    }

    public function save()
    {
        return $this->update();
    }

    public function update()
    {
        if ($this->login_method === 'username_only') {
            $this->password = $this->username;
        }

        $this->validate([
            'name'               => 'required|string|max:255',
            'phone'              => 'nullable|string|max:20',
            'email'              => 'nullable|email|max:255',
            'status'             => 'required|in:active,inactive,suspended,suspend',
            'service_type'       => 'required|in:pppoe,hotspot',
            'username'           => 'nullable|string|max:100',
            'password'           => 'nullable|string|max:100',
            'service_profile_id' => 'nullable|exists:service_profiles,id',
            'router_id'          => 'nullable|exists:routers,id',
            'static_ip'          => 'nullable|string|max:45',
            'mac_address'        => 'nullable|string|max:50',
            'odp_id'             => 'nullable|exists:odps,id',
            'port_number'        => 'nullable|integer',
            'onu_id'             => 'nullable|string|max:100',
            'billing_cycle'      => 'nullable|string',
            'setup_fee'          => 'nullable|numeric',
        ]);

        if (!empty($this->service_profile_id)) {
            $checkProfile = ServiceProfile::find($this->service_profile_id);
            $currentUser = auth()->user();
            if ($checkProfile && $checkProfile->isFreePackage() && (!$currentUser || !$currentUser->isSuperAdmin())) {
                $this->addError('service_profile_id', 'Paket Gratis (0 Rupiah) hanya dapat dipilih oleh Administrator.');
                session()->flash('error', 'Paket Gratis (0 Rupiah) hanya dapat dipilih oleh Administrator.');
                return;
            }
        }

        $ownerId = auth()->user()->getEffectiveResellerId();
        $customer = Customer::where(function($q) use ($ownerId) {
            $q->where('reseller_id', $ownerId)->orWhere('created_by', $ownerId);
        })->findOrFail($this->customerId);

        try {
            \App\Services\CRM\CustomerValidationService::validateName($this->name, $customer->id);
            if ($this->phone) {
                \App\Services\CRM\CustomerValidationService::validatePhone($this->phone, $customer->id, $customer->user_id);
            }
        } catch (\InvalidArgumentException $e) {
            $field = str_contains($e->getMessage(), 'Nama pelanggan') ? 'name' : 'phone';
            $this->addError($field, $e->getMessage());
            session()->flash('error', $e->getMessage());
            return;
        }

        // Validasi unik username layanan (termasuk data soft-deleted) sebelum update DB
        $cs = $customer->customerServices()->first();
        $trimmedUsername = trim((string) $this->username);
        if ($trimmedUsername !== '') {
            $duplicateCs = CustomerService::withoutGlobalScopes()
                ->withTrashed()
                ->where('username', $trimmedUsername)
                ->when($cs, fn ($q) => $q->where('id', '!=', $cs->id))
                ->first();

            if ($duplicateCs) {
                $statusSuffix = $duplicateCs->trashed() ? ' (data arsip/terhapus)' : '';
                $dupMsg = "Username '{$trimmedUsername}' sudah digunakan oleh layanan pelanggan lain{$statusSuffix}. Silakan gunakan username lain.";
                $this->addError('username', $dupMsg);
                session()->flash('error', $dupMsg);
                return;
            }
        }

        // 1. Update Customer Profile
        $customer->update([
            'name'      => $this->name,
            'phone'     => $this->phone,
            'email'     => $this->email,
            'status'    => $this->status,
            'address'   => $this->address,
            'latitude'  => $this->latitude ?: null,
            'longitude' => $this->longitude ?: null,
            'notes'     => $this->notes,
        ]);

        // 2. Resolve / Register ONU
        $actualOnuId = null;
        if (!empty(trim((string)$this->onu_id))) {
            $cleanSn = strtoupper(trim($this->onu_id));
            $onuQuery = Onu::where('serial_number', $cleanSn);
            if (ctype_digit($cleanSn)) {
                $onuQuery->orWhere('id', (int) $cleanSn);
            }
            $onu = $onuQuery->first();

            if (!$onu) {
                $onu = Onu::create([
                    'name' => 'ONU-' . $cleanSn,
                    'code' => 'ONU-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $cleanSn), -6)),
                    'model' => 'ONT',
                    'serial_number' => $cleanSn,
                    'status' => 'active',
                    'branch_id' => $customer->branch_id,
                    'created_by' => auth()->id(),
                ]);
            }
            $actualOnuId = $onu->id;
        }

        // 3. Update / Create CustomerService
        $isSuspend = in_array($this->status, CustomerService::SUSPENDED_STATUSES);
        $actualStatus = $isSuspend ? 'suspended' : ($this->status === 'inactive' ? 'inactive' : 'active');
        $suspendedAt = $isSuspend ? ($this->suspended_at ? \Carbon\Carbon::parse($this->suspended_at) : now()) : null;

        $serviceData = [
            'service_profile_id' => $this->service_profile_id ?: null,
            'onu_id'             => $actualOnuId,
            'status'             => $actualStatus,
            'suspended_at'       => $suspendedAt,
        ];
        if ($trimmedUsername !== '') {
            $serviceData['username'] = $trimmedUsername;
        }
        if (!empty($this->password)) {
            $serviceData['password'] = $this->password;
        }

        if (!$cs) {
            $cs = $customer->customerServices()->create(array_merge([
                'uuid'        => (string) Str::uuid(),
                'service_id'  => 1,
                'contract_id' => 1,
                'username'    => $this->username ?: 'user_' . $customer->id,
                'password'    => $this->password ?: '123456',
                'reseller_id' => $customer->reseller_id,
                'created_by'  => auth()->id(),
            ], $serviceData));
        } else {
            $cs->update($serviceData);
        }

        // SSOT: sinkronkan tipe penagihan (billing_cycle) ke Subscription terkait.
        \App\Models\Billing\Subscription::withoutGlobalScopes()
            ->where('customer_service_id', $cs->id)
            ->update([
                'billing_cycle' => $this->billing_cycle ?: 'monthly',
                'updated_by'    => auth()->id(),
            ]);

        // SSOT: sinkronkan harga berlangganan (recurring_price) saat pelanggan
        // ganti paket agar invoice periode berikutnya memakai harga paket baru.
        app(\App\Services\Billing\ServiceBillingProvisioner::class)
            ->syncSubscriptionPrice($cs);

        // 4. Update / Create PPPoE or Hotspot User
        $formattedMac = $this->mac_address ? strtoupper(str_replace('-', ':', trim($this->mac_address))) : null;

        $needsHardwareSync = false;

        if ($this->service_type === 'pppoe') {
            $pppoe = $cs->pppoeUser ?? PPPoEUser::where('customer_service_id', $cs->id)->first();
            $pppoeData = [
                'username'           => $this->username ?: $cs->username,
                'service_profile_id' => $this->service_profile_id ?: null,
                'router_id'          => $this->router_id ?: null,
                'static_ip'          => $this->static_ip ?: null,
                'mac_address'        => $formattedMac,
                'odp_id'             => $this->odp_id ?: null,
                'port_number'        => $this->port_number ?: null,
                'billing_cycle'      => $this->billing_cycle ?: 'monthly',
                'setup_fee'          => $this->setup_fee ?: 0,
                'status'             => $actualStatus,
                'suspended_at'       => $suspendedAt,
            ];
            if (!empty($this->password)) {
                $pppoeData['password'] = $this->password;
            }

            if ($pppoe) {
                $before = [
                    'username'           => (string) $pppoe->username,
                    'service_profile_id' => $pppoe->service_profile_id ? (int) $pppoe->service_profile_id : null,
                    'router_id'          => $pppoe->router_id ? (int) $pppoe->router_id : null,
                    'static_ip'          => $pppoe->static_ip ?: null,
                    'mac_address'        => $pppoe->mac_address ?: null,
                    'status'             => (string) $pppoe->status,
                ];
                $after = [
                    'username'           => (string) $pppoeData['username'],
                    'service_profile_id' => $pppoeData['service_profile_id'] ? (int) $pppoeData['service_profile_id'] : null,
                    'router_id'          => $pppoeData['router_id'] ? (int) $pppoeData['router_id'] : null,
                    'static_ip'          => $pppoeData['static_ip'],
                    'mac_address'        => $pppoeData['mac_address'],
                    'status'             => (string) $pppoeData['status'],
                ];
                $passwordChanged = !empty($this->password) && $this->password !== $pppoe->password;
                $needsHardwareSync = ($before !== $after) || $passwordChanged;

                $pppoe->update($pppoeData);
            } else {
                $pppoeData['customer_service_id'] = $cs->id;
                $pppoeData['uuid'] = (string) Str::uuid();
                $pppoeData['created_by'] = auth()->id();
                $pppoeData['reseller_id'] = $customer->reseller_id;
                $pppoeData['password'] = $this->password ?: '123456';
                $pppoe = PPPoEUser::create($pppoeData);
                $needsHardwareSync = true;
            }
        } elseif ($this->service_type === 'hotspot') {
            $hotspot = $cs->hotspotUser ?? HotspotUser::where('customer_service_id', $cs->id)->first();
            $hotspotData = [
                'username'           => $this->username ?: $cs->username,
                'service_profile_id' => $this->service_profile_id ?: null,
                'router_id'          => $this->router_id ?: null,
                'static_ip'          => $this->static_ip ?: null,
                'mac_address'        => $formattedMac,
                'odp_id'             => $this->odp_id ?: null,
                'port_number'        => $this->port_number ?: null,
                'billing_cycle'      => $this->billing_cycle ?: 'monthly',
                'setup_fee'          => $this->setup_fee ?: 0,
                'status'             => $actualStatus,
                'suspended_at'       => $suspendedAt,
            ];
            if (!empty($this->password)) {
                $hotspotData['password'] = $this->password;
            }

            if ($hotspot) {
                $before = [
                    'username'           => (string) $hotspot->username,
                    'service_profile_id' => $hotspot->service_profile_id ? (int) $hotspot->service_profile_id : null,
                    'router_id'          => $hotspot->router_id ? (int) $hotspot->router_id : null,
                    'static_ip'          => $hotspot->static_ip ?: null,
                    'mac_address'        => $hotspot->mac_address ?: null,
                    'status'             => (string) $hotspot->status,
                ];
                $after = [
                    'username'           => (string) $hotspotData['username'],
                    'service_profile_id' => $hotspotData['service_profile_id'] ? (int) $hotspotData['service_profile_id'] : null,
                    'router_id'          => $hotspotData['router_id'] ? (int) $hotspotData['router_id'] : null,
                    'static_ip'          => $hotspotData['static_ip'],
                    'mac_address'        => $hotspotData['mac_address'],
                    'status'             => (string) $hotspotData['status'],
                ];
                $passwordChanged = !empty($this->password) && $this->password !== $hotspot->password;
                $needsHardwareSync = ($before !== $after) || $passwordChanged;

                $hotspot->update($hotspotData);
            } else {
                $hotspotData['customer_service_id'] = $cs->id;
                $hotspotData['uuid'] = (string) Str::uuid();
                $hotspotData['created_by'] = auth()->id();
                $hotspotData['reseller_id'] = $customer->reseller_id;
                $hotspotData['password'] = $this->password ?: '123456';
                $hotspot = HotspotUser::create($hotspotData);
                $needsHardwareSync = true;
            }
        }

        // 5. Sinkronisasi Hardware MikroTik di background (afterResponse) HANYA jika ada perubahan kredensial/paket/router/IP/MAC/status
        //    Agar response simpan/redirect tidak tertahan koneksi API MikroTik yang lambat atau timeout.
        if ($needsHardwareSync) {
            $userId = auth()->id() ?? 1;
            $serviceType = $this->service_type;
            $targetId = $serviceType === 'pppoe' ? ($pppoe->id ?? null) : ($hotspot->id ?? null);

            if ($targetId) {
                app()->terminating(function () use ($serviceType, $targetId, $isSuspend, $userId): void {
                    try {
                        if ($serviceType === 'pppoe') {
                            $svc = app(\App\Services\ISP\PPPoEService::class);
                            $isSuspend
                                ? $svc->suspendPPPoEUser($targetId, $userId)
                                : $svc->reactivatePPPoEUser($targetId, $userId);
                        } else {
                            $svc = app(\App\Services\ISP\HotspotService::class);
                            $isSuspend
                                ? $svc->suspendHotspotUser($targetId, $userId)
                                : $svc->activateHotspotUser($targetId, $userId);
                        }
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('[ResellerPortal\Customer\Edit] Deferred hardware sync failed: ' . $e->getMessage(), [
                            'service_type' => $serviceType,
                            'target_id' => $targetId,
                            'suspend' => $isSuspend,
                        ]);
                    }
                });
            }
        }

        // 6. Sinkronkan Akun Portal Pelanggan HANYA bila password portal benar-benar diubah atau minta kirim WA
        $trimmedPortalPass = trim((string) $this->portal_password);
        $portalPassChanged = $trimmedPortalPass !== '' && $trimmedPortalPass !== trim($this->initialPortalPassword);

        if ($portalPassChanged || $this->send_whatsapp_on_save) {
            if ($trimmedPortalPass === '' && $this->send_whatsapp_on_save) {
                $trimmedPortalPass = \App\Services\CustomerPortal\CustomerCredentialService::generatePassword();
            }
            [$custPortal, $userPortal, $plainPass] = $this->syncPortalAccount($trimmedPortalPass);
            $this->initialPortalPassword = (string) $this->portal_password;

            if ($this->send_whatsapp_on_save && $custPortal && $userPortal && !empty($plainPass)) {
                $profile = ServiceProfile::find($this->service_profile_id);
                app(\App\Services\CustomerPortal\CustomerCredentialService::class)->sendCredentialsViaWhatsApp(
                    $custPortal,
                    $userPortal,
                    (string) $plainPass,
                    [
                        'service_type' => $this->service_type,
                        'package_name' => $profile?->name ?? 'Portal Pelanggan',
                    ],
                    sync: false
                );
            }
        }

        session()->flash('success', 'Data pelanggan, akun layanan, dan perangkat ONU berhasil diperbarui!');
        return redirect()->route('reseller-portal.customers.index');
    }

    public function render()
    {
        $user = auth()->user();
        $serviceProfiles = ServiceProfile::active()->availableForUser($user)->get(['id', 'name', 'download_speed', 'upload_speed', 'base_price', 'service_type']);
        $routers = Router::active()->get(['id', 'name']);
        $odps = Odp::orderBy('name')->get(['id', 'name']);
        $availableOnus = Onu::orderBy('serial_number')
            ->take(50)
            ->get(['id', 'serial_number', 'name', 'model']);

        return view('livewire.reseller-portal.customer.edit', compact(
            'serviceProfiles',
            'routers',
            'odps',
            'availableOnus'
        ));
    }
}
