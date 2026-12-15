<?php

namespace App\Livewire\Isp\PPPoEUser;

use App\Livewire\AdminComponent;
use App\Models\ISP\PPPoEUser;
use App\Models\Customer\CustomerService;
use App\Models\ISP\ServiceProfile;

class Edit extends AdminComponent
{
    public $pppoeUserId;
    public $pppoeUser;

    // Customer
    public $name, $phone, $email, $address, $notes, $reseller_id, $latitude, $longitude;

    // Service
    public $username, $password, $service_profile_id, $billing_cycle, $setup_fee, $status, $activation_date;
    public $due_date, $due_date_reason;

    // Network
    public $router_id, $mac_address, $static_ip, $odp_id, $port_number, $onu_id, $genieacs_device_id, $network_profile_id;

    // Customer Portal & WhatsApp
    public $portal_username = '';
    public $portal_password = '';
    public bool $send_whatsapp_on_save = false;

    // Multi-service / Split Customer guards
    public bool $apply_reseller_to_all_services = false;
    public int $siblingServicesCount = 0;
    public array $siblingUsernames = [];
    public ?string $customerDisplayId = null;
    public $split_name = '';
    public $split_phone = '';

    public function mount($id = null)
    {
        parent::mount();
        $this->activeModule = 'isp';
        $this->activePage = 'pppoe-users';
        $this->pppoeUserId = $id;
        $this->pppoeUser = PPPoEUser::with('customerService.customer')->findOrFail($id);

        $cs = $this->pppoeUser->customerService;
        $cust = $this->pppoeUser->real_customer;

        $this->name = $cust?->name;
        $this->phone = $cust?->phone;
        $this->email = $cust?->email;
        $this->address = $cust?->address;
        $this->latitude = $cust?->latitude;
        $this->longitude = $cust?->longitude;
        $this->reseller_id = $this->pppoeUser->reseller_id ?? $cs?->reseller_id ?? $cust?->reseller_id;
        $this->notes = is_array($cs?->attributes) ? ($cs->attributes['notes'] ?? '') : '';
        $this->customerDisplayId = $cust?->display_id;
        $this->split_name = $cust?->name ?: $this->pppoeUser->username;
        $this->split_phone = '';
        $this->refreshSiblingState($cust, $cs);

        $portalUser = null;
        if (!empty($cust?->user_id)) {
            $portalUser = \App\Models\User::find($cust->user_id);
        }
        if (!$portalUser && !empty($cust?->code)) {
            $lowerCode = mb_strtolower(trim((string) $cust->code));
            $portalUser = \App\Models\User::whereRaw('LOWER(username) = ?', [$lowerCode])
                ->orWhereRaw('LOWER(customer_code) = ?', [$lowerCode])
                ->first();
        }
        $this->portal_username = $portalUser?->username ?: ($cust?->code ?: $this->pppoeUser->username);
        $this->portal_password = \App\Services\CustomerPortal\CustomerCredentialService::getPlainPortalPassword($portalUser, $cust, $cs) ?? '';

        $this->username = $this->pppoeUser->username;
        $this->password = $this->pppoeUser->password;
        $this->service_profile_id = $this->pppoeUser->service_profile_id;
        $this->billing_cycle = $this->pppoeUser->billing_cycle ?? 'monthly';
        $this->setup_fee = $this->pppoeUser->setup_fee;
        $this->status = $this->pppoeUser->status;
        $this->activation_date = $this->pppoeUser->activated_at ? $this->pppoeUser->activated_at->format('Y-m-d') : '';

        $dueDateService = app(\App\Services\Billing\CustomerBillingDueDateService::class);
        $this->due_date = $cs ? $dueDateService->getDueDate($cs) : null;

        $this->router_id = $this->pppoeUser->router_id;
        $this->mac_address = $this->pppoeUser->mac_address;
        $this->static_ip = $this->pppoeUser->static_ip;
        $this->odp_id = $this->pppoeUser->odp_id;
        $this->port_number = $this->pppoeUser->port_number;
        
        $this->onu_id = $cs?->onu?->serial_number ?? $cs?->onu_id;
        $this->network_profile_id = $cs?->network_profile_id;
        $this->genieacs_device_id = is_array($cs?->attributes) ? ($cs->attributes['genieacs_device_id'] ?? '') : '';
    }

    protected function refreshSiblingState($cust, $cs): void
    {
        if (!$cust) {
            $this->siblingServicesCount = 0;
            $this->siblingUsernames = [];
            return;
        }

        $siblings = CustomerService::withoutGlobalScopes()
            ->where('customer_id', $cust->id)
            ->when($cs, fn($q) => $q->where('id', '!=', $cs->id))
            ->with('pppoeUser')
            ->get();

        $this->siblingServicesCount = $siblings->count();
        $this->siblingUsernames = $siblings
            ->map(fn($item) => $item->pppoeUser?->username ?? $item->username ?? ('Layanan #' . $item->id))
            ->filter()
            ->values()
            ->all();
    }

    public function splitToNewCustomer()
    {
        $cs = $this->pppoeUser->customerService;
        $cust = $this->pppoeUser->real_customer ?? $cs?->customer;

        if (!$cs || !$cust) {
            $this->dispatch('toast', type: 'error', message: 'Layanan ini belum terhubung ke data pelanggan.');
            return;
        }

        $totalServices = CustomerService::withoutGlobalScopes()
            ->where('customer_id', $cust->id)
            ->count();

        if ($totalServices <= 1) {
            $this->dispatch('toast', type: 'info', message: 'Pelanggan ini hanya memiliki 1 layanan, tidak perlu dipisahkan.');
            return;
        }

        $this->split_name = trim((string) $this->split_name);
        $this->split_phone = trim((string) $this->split_phone);

        $this->validate([
            'split_name' => 'required|string|max:255',
            'split_phone' => 'nullable|string|max:50',
        ], [
            'split_name.required' => 'Nama pelanggan baru wajib diisi saat memisahkan akun.',
        ]);

        try {
            \App\Services\CRM\CustomerValidationService::validateName($this->split_name);
        } catch (\InvalidArgumentException $e) {
            $this->addError('split_name', $e->getMessage());
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
            return;
        }

        if ($this->split_phone !== '') {
            try {
                \App\Services\CRM\CustomerValidationService::validatePhone($this->split_phone);
            } catch (\InvalidArgumentException $e) {
                $this->addError('split_phone', $e->getMessage());
                $this->dispatch('toast', type: 'error', message: $e->getMessage());
                return;
            }
            $phoneToUse = $this->split_phone;
        } else {
            $phoneToUse = '0899' . str_pad((string) $this->pppoeUser->id, 6, '0', STR_PAD_LEFT) . random_int(10, 99);
        }

        $targetResellerId = $this->reseller_id !== '' && $this->reseller_id !== null
            ? (int) $this->reseller_id
            : null;

        $newCode = null;

        \Illuminate\Support\Facades\DB::transaction(function () use ($cust, $cs, $phoneToUse, $targetResellerId, &$newCode) {
            $newCode = \App\Services\CRM\CustomerCodeGenerator::generate();
            $plainPortalPass = \App\Services\CustomerPortal\CustomerCredentialService::generatePassword();

            $userData = [
                'name' => $this->split_name,
                'email' => null,
                'whatsapp' => $phoneToUse,
                'customer_code' => $newCode,
                'username' => $newCode,
                'pppoe_username' => $this->pppoeUser->username,
                'password' => \Illuminate\Support\Facades\Hash::make($plainPortalPass),
                'is_active' => true,
            ];
            if (\App\Services\CustomerPortal\CustomerCredentialService::hasEncryptedColumn()) {
                $userData['portal_password_encrypted'] = \App\Services\CustomerPortal\CustomerCredentialService::encryptPortalPassword($plainPortalPass);
            }

            $portalUser = \App\Models\User::create($userData);
            if ($role = \App\Models\Role::where('name', 'customer')->first()) {
                $portalUser->roles()->attach($role->id);
            }

            $newCustomer = \App\Models\CRM\Customer::create([
                'code' => $newCode,
                'user_id' => $portalUser->id,
                'name' => $this->split_name,
                'phone' => $phoneToUse,
                'email' => null,
                'address' => $this->address ?: $cust->address,
                'latitude' => $this->latitude ?: $cust->latitude,
                'longitude' => $this->longitude ?: $cust->longitude,
                'reseller_id' => $targetResellerId,
                'branch_id' => $cs->branch_id ?? $cust->branch_id,
                'status' => $cust->status ?: 'active',
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);

            $newContract = \App\Models\CRM\Contract::create([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'customer_id' => $newCustomer->id,
                'contract_number' => 'CTR-' . strtoupper(\Illuminate\Support\Str::random(8)),
                'start_date' => now(),
                'status' => 'active',
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);

            $cs->update([
                'customer_id' => $newCustomer->id,
                'contract_id' => $newContract->id,
                'reseller_id' => $targetResellerId,
                'updated_by' => auth()->id(),
            ]);

            $this->pppoeUser->update([
                'reseller_id' => $targetResellerId,
                'updated_by' => auth()->id(),
            ]);

            \App\Models\Billing\Subscription::withoutGlobalScopes()
                ->where('customer_service_id', $cs->id)
                ->update([
                    'customer_id' => $newCustomer->id,
                    'contract_id' => $newContract->id,
                ]);

            \App\Models\Billing\Invoice::withoutGlobalScopes()
                ->where('customer_service_id', $cs->id)
                ->update([
                    'customer_id' => $newCustomer->id,
                    'contract_id' => $newContract->id,
                    'reseller_id' => $targetResellerId,
                ]);
        });

        $this->mount($this->pppoeUserId);
        session()->flash('success', "Akun PPPoE '{$this->pppoeUser->username}' berhasil dipisahkan ke Pelanggan baru (ID: {$newCode}).");
        $this->dispatch('toast', type: 'success', message: "Dipisahkan ke ID Pelanggan {$newCode}!");
    }

    public function updateCustomer()
    {
        $this->reseller_id = !empty($this->reseller_id) ? (int)$this->reseller_id : null;

        $this->validate([
            'name' => 'required|string',
            'phone' => 'required|string',
            'email' => 'nullable|email',
            'address' => 'nullable|string',
            'notes' => 'nullable|string',
            'reseller_id' => 'nullable|exists:users,id',
            'latitude' => 'nullable|string',
            'longitude' => 'nullable|string',
        ]);

        $cs = $this->pppoeUser->customerService;
        $cust = $this->pppoeUser->real_customer ?? $cs?->customer;
        $customerId = $cust?->id ?? $cs?->customer_id;
        $userId = $cust?->user_id ?? $cs?->customer?->user_id;

        try {
            \App\Services\CRM\CustomerValidationService::validateName($this->name, $customerId);
            \App\Services\CRM\CustomerValidationService::validatePhone($this->phone, $customerId, $userId);
        } catch (\InvalidArgumentException $e) {
            $field = str_contains($e->getMessage(), 'Nama pelanggan') ? 'name' : 'phone';
            $this->addError($field, $e->getMessage());
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
            return;
        }

        $serviceCount = $cust
            ? CustomerService::withoutGlobalScopes()->where('customer_id', $cust->id)->count()
            : 0;

        if ($cust) {
            $customerUpdate = [
                'name' => $this->name,
                'phone' => $this->phone,
                'email' => $this->email,
                'address' => $this->address,
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
            ];

            // Jika Customer punya >1 layanan/PPPoE, jangan ubah reseller induk (yang memicu cascade ke semua layanan lain)
            // kecuali admin secara eksplisit mencentang opsi "Terapkan ke semua layanan".
            if ($serviceCount <= 1 || $this->apply_reseller_to_all_services) {
                $customerUpdate['reseller_id'] = $this->reseller_id;
            }

            $cust->update($customerUpdate);
        }

        if ($cs) {
            $attrs = is_array($cs->attributes) ? $cs->attributes : [];
            $attrs['notes'] = $this->notes;
            $cs->update([
                'reseller_id' => $this->reseller_id,
                'attributes' => $attrs,
            ]);
        }
        
        $this->pppoeUser->update(['reseller_id' => $this->reseller_id]);
        $this->refreshSiblingState($cust, $cs);
        $this->dispatch('toast', type: 'success', message: 'Profil pelanggan berhasil diperbarui!');
    }

    public function updateService()
    {
        $this->validate([
            'username' => 'required|string',
            'password' => 'nullable|string',
            'service_profile_id' => 'required|exists:service_profiles,id',
            'billing_cycle' => 'required|in:monthly,prepaid,postpaid',
            'setup_fee' => 'nullable|numeric',
            'due_date' => 'nullable|date',
            'due_date_reason' => 'nullable|string|max:255',
            'status' => 'required|in:active,inactive,suspended,terminated,pending_provisioning,failed_provisioning',
            'activation_date' => 'nullable|date',
        ]);

        try {
            \App\Services\CRM\CustomerValidationService::validateUsername($this->username, $this->pppoeUserId, null, null);
        } catch (\InvalidArgumentException $e) {
            $this->addError('username', $e->getMessage());
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
            return;
        }

        $this->pppoeUser->update([
            'username' => $this->username,
            'password' => $this->password,
            'service_profile_id' => $this->service_profile_id,
            'billing_cycle' => $this->billing_cycle,
            'setup_fee' => $this->setup_fee ?: null,
            'status' => $this->status,
            'activated_at' => $this->activation_date ? \Carbon\Carbon::parse($this->activation_date) : $this->pppoeUser->activated_at,
            'updated_by' => auth()->id(),
        ]);
        
        if ($this->pppoeUser->customerService) {
            $this->pppoeUser->customerService->update([
                'service_profile_id' => $this->service_profile_id,
                'username' => $this->username,
                'password' => $this->password,
                'status' => $this->status,
            ]);

            // SSOT: sinkronkan tipe penagihan (billing_cycle) ke Subscription terkait
            // agar engine tagih tidak memakai nilai lama.
            \App\Models\Billing\Subscription::withoutGlobalScopes()
                ->where('customer_service_id', $this->pppoeUser->customerService->id)
                ->update([
                    'billing_cycle' => $this->billing_cycle,
                    'updated_by' => auth()->id(),
                ]);

            // SSOT: sinkronkan harga berlangganan (recurring_price) saat pelanggan
            // ganti paket agar invoice periode berikutnya memakai harga paket baru.
            app(\App\Services\Billing\ServiceBillingProvisioner::class)
                ->syncSubscriptionPrice($this->pppoeUser->customerService);

            if (!empty($this->due_date)) {
                $dueDateService = app(\App\Services\Billing\CustomerBillingDueDateService::class);
                $currentDueDate = $dueDateService->getDueDate($this->pppoeUser->customerService);
                if ($this->due_date !== $currentDueDate) {
                    try {
                        $dueDateService->updateDueDate(
                            $this->pppoeUser->customerService,
                            $this->due_date,
                            $this->due_date_reason ?: 'Diperbarui melalui form Edit PPPoE User',
                            auth()->id()
                        );
                    } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
                        $this->addError('due_date', $e->getMessage());
                        $this->dispatch('toast', type: 'error', message: $e->getMessage());
                        return;
                    }
                }
            }
        }

        $this->dispatch('toast', type: 'success', message: 'Layanan & Billing berhasil diperbarui!');
    }

    public function updateNetwork()
    {
        $this->validate([
            'router_id' => 'nullable|exists:routers,id',
            'mac_address' => 'nullable|string',
            'static_ip' => 'nullable|ip|unique:pppoe_users,static_ip,' . $this->pppoeUserId,
            'odp_id' => 'nullable|exists:odps,id',
            'port_number' => 'nullable|integer',
            'onu_id' => 'nullable|string',
            'genieacs_device_id' => 'nullable|string',
            'network_profile_id' => 'nullable|exists:network_profiles,id',
        ]);

        $this->pppoeUser->update([
            'router_id' => $this->router_id ?: null,
            'mac_address' => $this->mac_address ? strtoupper(str_replace('-', ':', $this->mac_address)) : null,
            'static_ip' => $this->static_ip ?: null,
            'odp_id' => $this->odp_id ?: null,
            'port_number' => $this->port_number ?: null,
        ]);
        
        $cs = $this->pppoeUser->customerService;
        if ($cs) {
            $actualOnuId = null;
            if ($this->onu_id) {
                $onu = \App\Models\ISP\Onu::where('serial_number', $this->onu_id)->first();
                if ($onu) {
                    $actualOnuId = $onu->id;
                } elseif (is_numeric($this->onu_id)) {
                    $actualOnuId = $this->onu_id;
                } else {
                    $this->addError('onu_id', 'Serial Number tidak ditemukan di database ONU.');
                    return;
                }
            }

            $attrs = is_array($cs->attributes) ? $cs->attributes : [];
            $attrs['genieacs_device_id'] = $this->genieacs_device_id;
            $cs->update([
                'network_profile_id' => $this->network_profile_id ?: null,
                'onu_id' => $actualOnuId,
                'attributes' => $attrs,
            ]);
        }

        $this->dispatch('toast', type: 'success', message: 'Topologi Jaringan berhasil diperbarui!');
    }

    public function generatePortalPassword()
    {
        $this->portal_password = \App\Services\CustomerPortal\CustomerCredentialService::generatePassword();
    }

    protected function syncPortalAccount(?string $plainPassword = null): array
    {
        $cs = $this->pppoeUser->customerService;
        $cust = $this->pppoeUser->real_customer ?? $cs?->customer;
        if (!$cust) {
            return [null, null, null];
        }

        if (!empty($this->phone) || !empty($this->name)) {
            $cust->update([
                'name' => $this->name ?: $cust->name,
                'phone' => $this->phone ?: $cust->phone,
                'email' => $this->email ?: $cust->email,
            ]);
        }

        $synced = app(\App\Services\CustomerPortal\CustomerCredentialService::class)->syncPortalAccountForCustomer(
            $cust,
            [
                'name' => $this->name ?: $cust->name,
                'whatsapp' => $this->phone ?: $cust->phone,
                'pppoe_username' => $this->username ?: $this->pppoeUser->username,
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

    public function sendPortalWhatsApp()
    {
        $this->validate([
            'phone' => 'required|string',
            'portal_password' => 'nullable|string|min:4',
        ]);

        if (trim((string) $this->portal_password) === '') {
            $this->portal_password = \App\Services\CustomerPortal\CustomerCredentialService::generatePassword();
        }

        [$cust, $user, $plainPass] = $this->syncPortalAccount($this->portal_password);
        if (!$cust || !$user) {
            $this->dispatch('toast', type: 'error', message: 'Data pelanggan belum tertaut pada akun PPPoE ini.');
            session()->flash('error', 'Data pelanggan belum tertaut pada akun PPPoE ini.');
            return;
        }

        $profile = \App\Models\ISP\ServiceProfile::find($this->service_profile_id);
        $dueStr = !empty($this->due_date) ? \Carbon\Carbon::parse($this->due_date)->format('d M Y') : '-';

        $sent = app(\App\Services\CustomerPortal\CustomerCredentialService::class)->sendCredentialsViaWhatsApp(
            $cust,
            $user,
            (string) $plainPass,
            [
                'service_type' => 'pppoe',
                'package_name' => $profile?->name ?? 'Internet PPPoE',
                'due_date' => $dueStr,
            ],
            sync: true
        );

        if ($sent) {
            $msg = "Password portal disimpan & kredensial dikirim ke WhatsApp ({$cust->phone})! Login: {$this->portal_username} / Pass: {$plainPass}";
            $this->dispatch('toast', type: 'success', message: $msg);
            session()->flash('success', $msg);
        } else {
            $msg = "Password portal disimpan ({$plainPass}), namun pengiriman WA Gateway gagal. Gunakan tombol Kirim Manual WA.";
            $this->dispatch('toast', type: 'warning', message: $msg);
            session()->flash('info', $msg);
        }
    }

    public function openManualWhatsapp()
    {
        $this->validate([
            'phone' => 'required|string',
            'portal_password' => 'nullable|string|min:4',
        ]);

        if (trim((string) $this->portal_password) === '') {
            $this->portal_password = \App\Services\CustomerPortal\CustomerCredentialService::generatePassword();
        }

        [$cust, $user, $plainPass] = $this->syncPortalAccount($this->portal_password);
        if (!$cust || !$user) {
            $this->dispatch('toast', type: 'error', message: 'Data pelanggan belum tertaut pada akun PPPoE ini.');
            return;
        }

        $profile = \App\Models\ISP\ServiceProfile::find($this->service_profile_id);
        $dueStr = !empty($this->due_date) ? \Carbon\Carbon::parse($this->due_date)->format('d M Y') : '-';

        $waUrl = app(\App\Services\CustomerPortal\CustomerCredentialService::class)->buildWhatsAppUrl(
            (string) $this->phone,
            $cust,
            $user,
            $plainPass,
            [
                'service_type' => 'pppoe',
                'package_name' => $profile?->name ?? 'Internet PPPoE',
                'due_date' => $dueStr,
            ]
        );

        $this->dispatch('toast', type: 'success', message: "Password portal disimpan ({$plainPass}). Membuka WhatsApp...");
        $this->dispatch('open-wa-url', url: $waUrl);
    }

    public function save()
    {
        // Execute all updates sequentially
        $this->updateCustomer();
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $this->updateService();
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        // Update Portal Account before network validation so topology errors never drop password updates
        $trimmedPortalPass = trim((string) $this->portal_password);
        if ($trimmedPortalPass !== '' || $this->send_whatsapp_on_save) {
            if ($trimmedPortalPass === '' && $this->send_whatsapp_on_save) {
                $trimmedPortalPass = \App\Services\CustomerPortal\CustomerCredentialService::generatePassword();
            }
            [$cust, $user, $plainPass] = $this->syncPortalAccount($trimmedPortalPass);
            if ($this->send_whatsapp_on_save && $cust && $user && !empty($plainPass)) {
                $profile = \App\Models\ISP\ServiceProfile::find($this->service_profile_id);
                $dueStr = !empty($this->due_date) ? \Carbon\Carbon::parse($this->due_date)->format('d M Y') : '-';
                app(\App\Services\CustomerPortal\CustomerCredentialService::class)->sendCredentialsViaWhatsApp(
                    $cust,
                    $user,
                    (string) $plainPass,
                    [
                        'service_type' => 'pppoe',
                        'package_name' => $profile?->name ?? 'Internet PPPoE',
                        'due_date' => $dueStr,
                    ],
                    sync: true
                );
            }
        }

        $this->updateNetwork();
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }
        
        session()->flash('success', 'Perubahan pada PPPoE User berhasil disimpan!');
        return redirect()->route('isp.pppoe-users.index');
    }

    public function showUsedIps()
    {
        $used = \App\Models\ISP\PPPoEUser::whereNotNull('static_ip')->pluck('static_ip')->toArray();
        $message = empty($used) ? 'Belum ada IP Static yang digunakan.' : 'IP yang sudah terpakai: ' . implode(', ', $used);
        session()->flash('info', $message);
    }

    public function render()
    {
        $serviceProfiles = \App\Models\ISP\ServiceProfile::get(['id', 'name', 'download_speed', 'upload_speed', 'base_price']);
        $routers = \App\Models\ISP\Router::active()->get(['id', 'name']);
        $odps = \App\Models\ISP\Odp::orderBy('name')->get(['id', 'name']);
        $userQueryService = app(\App\Services\Auth\UserQueryService::class);
        $resellers = $userQueryService->getResellers();

        return view('livewire.isp.pppoe-user.edit', compact('serviceProfiles', 'routers', 'odps', 'resellers'));
    }
}
