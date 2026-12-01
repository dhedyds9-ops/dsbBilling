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
        $this->reseller_id = $cust?->reseller_id ?? $this->pppoeUser->reseller_id;
        $this->notes = is_array($cs?->attributes) ? ($cs->attributes['notes'] ?? '') : '';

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
            \App\Services\CRM\CustomerValidationService::validatePhone($this->phone, $customerId, $userId);
        } catch (\InvalidArgumentException $e) {
            $this->addError('phone', $e->getMessage());
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
            return;
        }

        if ($cust) {
            $cust->update([
                'name' => $this->name,
                'phone' => $this->phone,
                'email' => $this->email,
                'address' => $this->address,
                'reseller_id' => $this->reseller_id,
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
            ]);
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
            'status' => 'required|in:active,inactive,suspended,terminated',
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
