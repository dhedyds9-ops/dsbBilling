<?php

namespace App\Livewire\Crm\Customer;

use App\Livewire\AdminComponent;
use App\Models\CRM\Customer;

class Edit extends AdminComponent
{
    public $customerId;
    public $customer;
    
    // basic fields that might exist in blade
    public $name = '';
    public $customer_code = '';
    public $email = '';
    public $phone = '';
    public $address = '';
    public $latitude = '';
    public $longitude = '';
    public $status = '';
    public $onu_serial_number = '';
    public $reseller_id = '';
    public $sales_id = '';
    public $branch_id = '';
    public $notes = '';

    /** Akun layanan pelanggan (kredensial PPPoE/Hotspot) — dikelola via CustomerServiceAccountService. */
    public array $pppoeAccounts = [];
    public array $hotspotAccounts = [];

    public function mount($id = null)
    {
        parent::mount();
        $this->activeModule = 'crm';
        $this->activePage = 'customers';
        $this->customerId = $id;
        $this->customer = Customer::findOrFail($id);
        
        $this->name = $this->customer->name;
        $this->customer_code = $this->customer->customer_code;
        $this->email = $this->customer->email;
        $this->phone = $this->customer->phone;
        $this->address = $this->customer->address;
        $this->latitude = $this->customer->latitude;
        $this->longitude = $this->customer->longitude;
        $this->status = $this->customer->status;
        $this->onu_serial_number = $this->customer->onu_device['sn'] ?? '';
        $this->reseller_id = $this->customer->reseller_id;
        $this->sales_id = $this->customer->sales_id;
        $this->branch_id = $this->customer->branch_id;
        $this->notes = $this->customer->notes;

        $this->loadServiceAccounts();
    }

    /**
     * Muat akun PPPoE & Hotspot milik pelanggan ke bentuk array yang dapat di-bind form.
     * Password sengaja dikosongkan agar tidak terkirim balik ke browser.
     */
    private function loadServiceAccounts(): void
    {
        $service = app(\App\Services\CRM\CustomerServiceAccountService::class);

        $this->pppoeAccounts = $service->pppoeAccounts($this->customer)
            ->mapWithKeys(fn ($acc) => [$acc->id => [
                'id' => $acc->id,
                'username' => $acc->username,
                'password' => '',
                'package' => $acc->serviceProfile?->name,
            ]])
            ->toArray();

        $this->hotspotAccounts = $service->hotspotAccounts($this->customer)
            ->mapWithKeys(fn ($acc) => [$acc->id => [
                'id' => $acc->id,
                'username' => $acc->username,
                'password' => '',
                'package' => $acc->serviceProfile?->name,
            ]])
            ->toArray();
    }

    public function save()
    {
        $this->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'required|string|max:50',
            'address' => 'nullable|string',
            'latitude' => 'nullable|string',
            'longitude' => 'nullable|string',
            'status' => 'required|in:active,inactive,suspended',
            'reseller_id' => 'nullable|exists:users,id',
            'sales_id' => 'nullable|exists:users,id',
            'onu_serial_number' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'pppoeAccounts.*.username' => 'nullable|string|max:255',
            'pppoeAccounts.*.password' => 'nullable|string|max:255',
            'hotspotAccounts.*.username' => 'nullable|string|max:255',
            'hotspotAccounts.*.password' => 'nullable|string|max:255',
        ]);

        $customer = Customer::findOrFail($this->customerId);

        try {
            \App\Services\CRM\CustomerValidationService::validateName($this->name, $customer->id);
            \App\Services\CRM\CustomerValidationService::validatePhone($this->phone, $customer->id, $customer->user_id);
        } catch (\InvalidArgumentException $e) {
            $field = str_contains($e->getMessage(), 'Nama pelanggan') ? 'name' : 'phone';
            $this->addError($field, $e->getMessage());
            session()->flash('error', $e->getMessage());
            return;
        }

        $oldResellerId = $customer->reseller_id;
        $newResellerId = $this->reseller_id ?: null;

        $customer->update([
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'latitude' => $this->latitude ?: null,
            'longitude' => $this->longitude ?: null,
            'status' => $this->status,
            'reseller_id' => $newResellerId,
            'sales_id' => $this->sales_id ?: null,
            'notes' => $this->notes,
            'updated_by' => auth()->id(),
        ]);

        // Manage ONU Serial Number association
        $actualOnuId = null;
        if (!empty(trim((string)$this->onu_serial_number))) {
            $cleanSn = strtoupper(trim($this->onu_serial_number));
            $onu = \App\Models\ISP\Onu::where('serial_number', $cleanSn)
                ->orWhere('id', $cleanSn)
                ->first();

            if (!$onu) {
                $onu = \App\Models\ISP\Onu::create([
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

        $service = $customer->customerServices()->first();
        if ($service) {
            $service->update(['onu_id' => $actualOnuId]);
        } elseif ($actualOnuId) {
            $customer->customerServices()->create([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'onu_id' => $actualOnuId,
                'status' => 'active',
                'created_by' => auth()->id(),
            ]);
        }

        // Cascade reseller_id changes to all child services if changed
        if ($oldResellerId !== $newResellerId) {
            \Illuminate\Support\Facades\DB::transaction(function () use ($customer, $newResellerId) {
                // Get all services bypassing branch scope (since Admin is running this)
                $services = \App\Models\Customer\CustomerService::withoutGlobalScope('branch_isolation')
                    ->where('customer_id', $customer->id)
                    ->get();
                
                foreach ($services as $service) {
                    $service->update(['reseller_id' => $newResellerId]);
                    
                    // Update PPPoE User
                    $pppoe = \App\Models\ISP\PPPoEUser::withoutGlobalScope('branch_isolation')
                        ->where('customer_service_id', $service->id)
                        ->first();
                    if ($pppoe) {
                        $pppoe->update(['reseller_id' => $newResellerId]);
                    }

                    // Update Hotspot User
                    $hotspot = \App\Models\ISP\HotspotUser::withoutGlobalScope('branch_isolation')
                        ->where('customer_service_id', $service->id)
                        ->first();
                    if ($hotspot) {
                        $hotspot->update(['reseller_id' => $newResellerId]);
                    }
                }
            });
        }

        if (!$this->persistServiceAccounts($customer)) {
            return;
        }

        session()->flash('success', 'Customer berhasil diperbarui!');
        return redirect()->route('crm.customers.index');
    }

    /**
     * Simpan perubahan kredensial akun PPPoE & Hotspot pelanggan.
     * Mengembalikan false bila ada kesalahan validasi (form tetap terbuka).
     */
    private function persistServiceAccounts(Customer $customer): bool
    {
        $service = app(\App\Services\CRM\CustomerServiceAccountService::class);
        $userId = auth()->id();
        $hasError = false;

        foreach ($this->pppoeAccounts as $accountId => $row) {
            try {
                $service->updatePppoeCredentials($customer, (int) $accountId, $row['username'] ?? null, $row['password'] ?? null, $userId);
            } catch (\InvalidArgumentException $e) {
                $this->addError("pppoeAccounts.{$accountId}.username", $e->getMessage());
                $hasError = true;
            }
        }

        foreach ($this->hotspotAccounts as $accountId => $row) {
            try {
                $service->updateHotspotCredentials($customer, (int) $accountId, $row['username'] ?? null, $row['password'] ?? null, $userId);
            } catch (\InvalidArgumentException $e) {
                $this->addError("hotspotAccounts.{$accountId}.username", $e->getMessage());
                $hasError = true;
            }
        }

        if ($hasError) {
            session()->flash('error', 'Sebagian kredensial akun gagal disimpan. Periksa pesan kesalahan.');
            return false;
        }

        return true;
    }

    public function render()
    {
        $resellers = app(\App\Services\Auth\UserQueryService::class)->getResellers();
        $availableOnus = \App\Models\ISP\Onu::orderBy('serial_number')
            ->take(50)
            ->get(['id', 'serial_number', 'name', 'model']);

        // Daftar Sales (user aktif non-customer) — ditunjuk manual untuk komisi sales
        $salesOptions = \App\Models\User::query()
            ->where('is_active', true)
            ->whereDoesntHave('roles', fn($q) => $q->where('name', 'customer'))
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('livewire.crm.customer.edit', compact('resellers', 'availableOnus', 'salesOptions'));
    }
}
