<?php
namespace App\Livewire\ResellerPortal\Customer;

use App\Livewire\AdminComponent;
use App\Models\CRM\Customer;
use App\Models\ISP\Router;
use App\Models\ISP\ServiceProfile;
use App\Services\Provisioning\ProvisioningService;
use Illuminate\Support\Str;

class Create extends AdminComponent
{
    public $name;
    public $customer_code;
    public $phone;
    public $email;
    public $address;
    public $notes;

    public $username;
    public $password;
    public $login_method = 'username_and_password';
    public $router_id;
    public $service_profile_id;
    public $network_profile_id;

    public $mac_address;
    public $static_ip;
    public $genieacs_device_id;
    public $odp_id;
    public $port_number;
    public $onu_id;
    public $dropcore_meters = 0;
    public $fast_connector_qty = 0;
    public $latitude;
    public $longitude;

    public $billing_cycle = 'monthly';
    public $setup_fee;
    public $payment_status = 'unpaid';
    public $reseller_id; // Will be set to auth()->user()->getEffectiveResellerId()

    public $activation_date;
    public $status = 'active';

    // Akun Portal Pelanggan
    public $portal_password = '';
    public bool $send_whatsapp = true;

    public function mount()
    {
        parent::mount();
        $this->activeModule = 'reseller-portal';
        $this->activePage = 'customers.index';
        $this->reseller_id = auth()->user()->getEffectiveResellerId();
        $this->activation_date = date('Y-m-d');
        $this->portal_password = \App\Services\CustomerPortal\CustomerCredentialService::generatePassword();

        $this->breadcrumbs = [
            ['label' => 'Reseller Portal', 'url' => route('reseller-portal.dashboard')],
            ['label' => 'Pelanggan Saya', 'url' => route('reseller-portal.customers.index')],
            ['label' => 'Tambah Pelanggan PPPoE'],
        ];
    }

    public function generatePortalPassword()
    {
        $this->portal_password = \App\Services\CustomerPortal\CustomerCredentialService::generatePassword();
    }

    public function updatedOdpId($value)
    {
        if ($value && (empty($this->latitude) || empty($this->longitude))) {
            $odp = \App\Models\ISP\Odp::withoutGlobalScopes()->find($value);
            if ($odp && !empty($odp->latitude) && !empty($odp->longitude)) {
                $this->latitude = (string) $odp->latitude;
                $this->longitude = (string) $odp->longitude;
            }
        }
    }

    public function save()
    {
        if ($this->login_method === 'username_only') {
            $this->password = $this->username;
        }

        $provisioningService = app(ProvisioningService::class);
        try {
            $this->validate([
                'name'               => 'required|string|max:255',
                'phone'              => 'required|string|max:20',
                'email'              => 'nullable|email|max:255',
                'username'           => 'required|string',
                'password'           => 'required|string',
                'service_profile_id' => 'required|exists:service_profiles,id',
                'router_id'          => 'nullable|exists:routers,id',
                'dropcore_meters'    => 'nullable|numeric|min:0',
                'fast_connector_qty' => 'nullable|integer|min:0',
            ]);

            $checkProfile = ServiceProfile::find($this->service_profile_id);
            $currentUser = auth()->user();
            if ($checkProfile && $checkProfile->isFreePackage() && (!$currentUser || !$currentUser->isSuperAdmin())) {
                $this->dispatch('toast', [
                    'type' => 'error',
                    'message' => 'Paket Gratis (0 Rupiah) hanya dapat dipilih oleh Administrator.',
                ]);
                return;
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            $errors = $e->validator->errors()->all();
            $errorMsg = implode('<br>', $errors);
            $this->dispatch('toast', [
                'type' => 'error',
                'message' => $errorMsg ?: 'Ada kolom wajib yang belum diisi atau salah!'
            ]);
            throw $e;
        }

        try {
            \App\Services\CRM\CustomerValidationService::validateBeforeCreate([
                'name' => $this->name,
                'phone' => $this->phone,
                'email' => $this->email,
                'username' => $this->username,
            ]);
        } catch (\InvalidArgumentException $e) {
            $this->dispatch('toast', [
                'type' => 'error',
                'message' => $e->getMessage()
            ]);
            $msg = $e->getMessage();
            if (str_contains($msg, 'Nama pelanggan')) {
                $this->addError('name', $msg);
            } elseif (str_contains($msg, 'Nomor HP')) {
                $this->addError('phone', $msg);
            } elseif (str_contains($msg, 'Username')) {
                $this->addError('username', $msg);
            } elseif (str_contains($msg, 'Email')) {
                $this->addError('email', $msg);
            }
            return;
        }

        try {
            $ownerId = auth()->user()->getEffectiveResellerId();
            $ownershipData = [
                'reseller_id' => $ownerId,
                'branch_id'   => null,
            ];

            // Generate customer code (pastikan unik secara global lintas reseller & cabang)
            $code = \App\Services\CRM\CustomerCodeGenerator::ensureUnique($this->customer_code);

            $result = $provisioningService->activatePPPoEService(array_merge([
                'name'               => $this->name,
                'customer_code'      => $code,
                'phone'              => $this->phone,
                'email'              => $this->email,
                'address'            => $this->address,
                'latitude'           => $this->latitude ?: null,
                'longitude'          => $this->longitude ?: null,
                'username'           => $this->username,
                'password'           => $this->password,
                'service_profile_id' => $this->service_profile_id,
                'router_id'          => $this->router_id,
                'status'             => $this->status,
                'static_ip'          => $this->static_ip,
                'mac_address'        => $this->mac_address,
                'onu_id'             => $this->onu_id,
                'odp_id'             => $this->odp_id,
                'port_number'        => $this->port_number,
                'billing_cycle'      => $this->billing_cycle,
                'setup_fee'          => $this->setup_fee,
                'activation_date'    => $this->activation_date,
                'due_date'           => $this->resolveDueDate(),
                'notes'              => json_encode(['notes' => $this->notes, 'lat' => $this->latitude, 'lng' => $this->longitude]),
                'portal_password'    => !empty(trim((string) $this->portal_password)) ? trim((string) $this->portal_password) : null,
                'send_whatsapp'      => (bool) $this->send_whatsapp,
            ], $ownershipData), $ownerId);

            if ($result['customer'] ?? null) {
                $result['customer']->update($ownershipData);

                // Potong stok custody reseller (best-effort via SSOT): hanya dipotong jika material cocok
                // dengan custody milik reseller. Jika tidak cocok, dilewati tanpa membatalkan pembuatan pelanggan.
                if ($ownerId) {
                    try {
                        app(\App\Services\Inventory\StockMutationService::class)->recordPsbConsumption(
                            technicianId: (int) $ownerId,
                            customerId: (int) $result['customer']->id,
                            onuSn: (string) $this->onu_id,
                            dropcoreMeters: (float) $this->dropcore_meters,
                            fastConnectorQty: (int) $this->fast_connector_qty,
                            resellerId: (int) $ownerId,
                            transactionId: 'PSB-RESELLER-CUST' . $result['customer']->id,
                            strictOnt: false,
                        );
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('Gagal potong custody PSB Reseller: ' . $e->getMessage());
                    }
                }
            }

            $this->dispatch('toast', [
                'type' => 'success',
                'message' => 'Pelanggan & PPPoE User berhasil dibuat!' . (!empty($result['portal_password']) ? " | Login Portal: " . ($result['customer']->code ?? $this->username) . " / Pass: {$result['portal_password']}" : ''),
                'invoice_id' => $result['invoice']->id ?? null
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Reseller Customer create failed: ' . $e->getMessage());
            $this->dispatch('toast', type: 'error', message: 'Gagal: ' . $e->getMessage());
        }
    }

    public function render()
    {
        $user = auth()->user();
        $serviceProfiles = ServiceProfile::active()
            ->availableForUser($user)
            ->whereIn('service_type', ['pppoe', 'combined', 'broadband'])
            ->get(['id', 'name', 'download_speed', 'upload_speed', 'base_price']);
        $routers = Router::active()->get(['id', 'name']);
        $odps = \App\Models\ISP\Odp::orderBy('name')->get(['id', 'name']);
        
        return view('livewire.reseller-portal.customer.create', compact('serviceProfiles', 'routers', 'odps'));
    }

    private function generateCustomerCode()
    {
        return \App\Services\CRM\CustomerCodeGenerator::generate();
    }

    /**
     * Jatuh tempo invoice pertama = tanggal aktivasi + billing.due_days (default 7 hari).
     * Selaras dengan default form admin, agar jatuh tempo yang tampil = yang diisolir engine.
     */
    private function resolveDueDate(): string
    {
        $base = !empty($this->activation_date)
            ? \Illuminate\Support\Carbon::parse($this->activation_date)
            : now();

        return $base->copy()->addDays((int) \App\Models\Setting::getValue('billing.due_days', 7))->format('Y-m-d');
    }
}
