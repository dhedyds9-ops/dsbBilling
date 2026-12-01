<?php

namespace App\Livewire\Isp\HotspotUser;

use App\Livewire\AdminComponent;
use App\Models\ISP\HotspotUser;
use App\Models\Customer\CustomerService;
use App\Models\ISP\ServiceProfile;

class Edit extends AdminComponent
{
    public $hotspotUserId;
    public $hotspotUser;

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
        $this->activePage = 'hotspot-users';
        $this->hotspotUserId = $id;
        $this->hotspotUser = HotspotUser::with('customerService.customer')->findOrFail($id);

        $cs = $this->hotspotUser->customerService;
        $cust = $this->hotspotUser->real_customer;

        $this->name = $cust?->name;
        $this->phone = $cust?->phone;
        $this->email = $cust?->email;
        $this->address = $cust?->address;
        $this->latitude = $cust?->latitude;
        $this->longitude = $cust?->longitude;
        $this->reseller_id = $cust?->reseller_id ?? $this->hotspotUser->reseller_id;
        $this->notes = is_array($cs?->attributes) ? ($cs->attributes['notes'] ?? '') : '';

        $this->username = $this->hotspotUser->username;
        // Don't prefill password for security, let them type to change
        $this->service_profile_id = $this->hotspotUser->service_profile_id;
        $this->billing_cycle = $this->hotspotUser->billing_cycle ?? 'monthly';
        $this->setup_fee = $this->hotspotUser->setup_fee;
        $this->status = $this->hotspotUser->status;
        $this->activation_date = $this->hotspotUser->activated_at ? $this->hotspotUser->activated_at->format('Y-m-d') : '';

        $dueDateService = app(\App\Services\Billing\CustomerBillingDueDateService::class);
        $this->due_date = $cs ? $dueDateService->getDueDate($cs) : null;

        $this->router_id = $this->hotspotUser->router_id;
        $this->mac_address = $this->hotspotUser->mac_address;
        $this->static_ip = $this->hotspotUser->static_ip;
        $this->odp_id = $this->hotspotUser->odp_id;
        $this->port_number = $this->hotspotUser->port_number;
        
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

        $cs = $this->hotspotUser->customerService;
        $cust = $this->hotspotUser->real_customer ?? $cs?->customer;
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
        
        $this->hotspotUser->update(['reseller_id' => $this->reseller_id]);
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
            \App\Services\CRM\CustomerValidationService::validateUsername($this->username, null, $this->hotspotUserId, null);
        } catch (\InvalidArgumentException $e) {
            $this->addError('username', $e->getMessage());
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
            return;
        }

        $this->hotspotUser->update([
            'username' => $this->username,
            'password' => $this->password ?: $this->hotspotUser->password,
            'service_profile_id' => $this->service_profile_id,
            'billing_cycle' => $this->billing_cycle,
            'setup_fee' => $this->setup_fee ?: null,
            'status' => $this->status,
            'activated_at' => $this->activation_date ? \Carbon\Carbon::parse($this->activation_date) : $this->hotspotUser->activated_at,
            'updated_by' => auth()->id(),
        ]);
        
        if ($this->hotspotUser->customerService) {
            $this->hotspotUser->customerService->update([
                'service_profile_id' => $this->service_profile_id,
                'username' => $this->username,
                'password' => $this->password ?: $this->hotspotUser->password,
                'status' => $this->status,
            ]);

            if (!empty($this->due_date)) {
                $dueDateService = app(\App\Services\Billing\CustomerBillingDueDateService::class);
                $currentDueDate = $dueDateService->getDueDate($this->hotspotUser->customerService);
                if ($this->due_date !== $currentDueDate) {
                    try {
                        $dueDateService->updateDueDate(
                            $this->hotspotUser->customerService,
                            $this->due_date,
                            $this->due_date_reason ?: 'Diperbarui melalui form Edit Hotspot User',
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
            'static_ip' => 'nullable|ip',
            'odp_id' => 'nullable|exists:odps,id',
            'port_number' => 'nullable|integer',
            'onu_id' => 'nullable|string',
            'genieacs_device_id' => 'nullable|string',
            'network_profile_id' => 'nullable|exists:network_profiles,id',
        ]);

        $this->hotspotUser->update([
            'router_id' => $this->router_id ?: null,
            'mac_address' => $this->mac_address ? strtoupper(str_replace('-', ':', $this->mac_address)) : null,
            'static_ip' => $this->static_ip ?: null,
            'odp_id' => $this->odp_id ?: null,
            'port_number' => $this->port_number ?: null,
        ]);
        
        $cs = $this->hotspotUser->customerService;
        if ($cs) {
            $attrs = is_array($cs->attributes) ? $cs->attributes : [];
            $attrs['genieacs_device_id'] = $this->genieacs_device_id;
            $cs->update([
                'network_profile_id' => $this->network_profile_id ?: null,
                'onu_id' => $this->onu_id ?: null,
                'attributes' => $attrs,
            ]);
        }

        $this->dispatch('toast', type: 'success', message: 'Topologi Jaringan berhasil diperbarui!');
    }

    public function save()
    {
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

        session()->flash('success', 'Perubahan berhasil disimpan.');
        return redirect()->route('isp.hotspot-users.index');
    }

    public function showUsedIps()
    {
        $used = \App\Models\ISP\HotspotUser::whereNotNull('static_ip')->pluck('static_ip')->toArray();
        $message = empty($used) ? 'Belum ada IP Static yang digunakan.' : 'IP yang sudah terpakai: ' . implode(', ', $used);
        session()->flash('info', $message);
    }

    public function render()
    {
        $serviceProfiles = \App\Models\ISP\ServiceProfile::where('service_type', 'hotspot')
            ->orWhere('service_type', 'combined')
            ->get(['id', 'name', 'download_speed', 'upload_speed', 'base_price']);
        $routers = \App\Models\ISP\Router::get(['id', 'name']);
        $odps = \App\Models\ISP\Odp::orderBy('name')->get(['id', 'name']);
        $userQueryService = app(\App\Services\Auth\UserQueryService::class);
        $resellers = $userQueryService->getResellers();

        return view('livewire.isp.hotspot-user.edit', compact(
            'serviceProfiles', 'routers', 'resellers', 'odps'
        ));
    }
}
