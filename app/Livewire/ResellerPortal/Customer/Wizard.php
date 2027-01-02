<?php

namespace App\Livewire\ResellerPortal\Customer;

use App\Livewire\AdminComponent;
use App\Models\ISP\Odp;
use App\Models\ISP\Router;
use App\Models\ISP\ServiceProfile;
use App\Services\Provisioning\ProvisioningService;
use Illuminate\Support\Facades\Log;

/**
 * Wizard Pendaftaran Pelanggan Baru (Portal Reseller).
 *
 * Menggabungkan alur PPPoE & Hotspot dalam satu wizard multi-langkah.
 * Lapisan presentasi saja — logika provisioning tetap SSOT di
 * ProvisioningService::activatePPPoEService()/activateHotspotService().
 */
class Wizard extends AdminComponent
{
    /** 1..6 = langkah input, 7 = layar hasil. */
    public int $currentStep = 1;

    // Jenis layanan: pppoe | hotspot
    public string $service_type = 'pppoe';

    // Identitas pelanggan
    public $name;
    public $customer_code;
    public $phone;
    public $email;
    public $address;
    public $notes;
    public $latitude;
    public $longitude;

    // Akun portal pelanggan & notifikasi WhatsApp
    public $portal_password = '';
    public bool $send_whatsapp = true;

    // Paket & kredensial jaringan
    public $service_profile_id;
    public $login_method = 'username_and_password';
    public $username;
    public $password;
    public $router_id;

    // Jaringan & perangkat (khusus PPPoE)
    public $static_ip;
    public $mac_address;
    public $odp_id;
    public $port_number;
    public $onu_id;
    public $dropcore_meters = 0;
    public $fast_connector_qty = 0;

    // Tagihan & aktivasi
    public $billing_cycle = 'monthly';
    public $setup_fee;
    public $activation_date;
    public $status = 'active';

    // Hasil
    public bool $completed = false;
    public array $result = [];

    // Route index portal pemanggil (tombol Batal & Lihat Daftar Pelanggan)
    public string $exitRoute = 'reseller-portal.customers.index';

    // Kepemilikan: hanya ditampilkan bila portal pemanggil memerlukannya (mis. Portal Admin)
    public bool $showOwnershipFields = false;
    public $reseller_id = '';
    public $sales_id = '';
    public $branch_id = '';

    public function mount()
    {
        parent::mount();
        $this->activeModule = 'reseller-portal';
        $this->activePage = 'customers.index';
        $this->activation_date = date('Y-m-d');
        $this->portal_password = \App\Services\CustomerPortal\CustomerCredentialService::generatePassword();

        // Preselect jenis layanan bila masuk dari halaman PPPoE/Hotspot (?type=pppoe|hotspot).
        $type = request()->query('type');
        if (in_array($type, ['pppoe', 'hotspot'], true)) {
            $this->service_type = $type;
        }

        $this->breadcrumbs = [
            ['label' => 'Reseller Portal', 'url' => route('reseller-portal.dashboard')],
            ['label' => 'Pelanggan Saya', 'url' => route('reseller-portal.customers.index')],
            ['label' => 'Wizard Pelanggan Baru'],
        ];
    }

    public function generatePortalPassword(): void
    {
        $this->portal_password = \App\Services\CustomerPortal\CustomerCredentialService::generatePassword();
    }

    /** Pilih jenis layanan pada langkah 1 (reset paket karena daftar paket berbeda). */
    public function selectServiceType(string $type): void
    {
        if (in_array($type, ['pppoe', 'hotspot'], true)) {
            $this->service_type = $type;
            $this->service_profile_id = null;
        }
    }

    public function updatedOdpId($value): void
    {
        if ($value && (empty($this->latitude) || empty($this->longitude))) {
            $odp = Odp::withoutGlobalScopes()->find($value);
            if ($odp && !empty($odp->latitude) && !empty($odp->longitude)) {
                $this->latitude = (string) $odp->latitude;
                $this->longitude = (string) $odp->longitude;
            }
        }
    }

    public function nextStep(): void
    {
        $this->validateStep();
        if ($this->currentStep < 6) {
            $this->currentStep++;
        }
    }

    public function previousStep(): void
    {
        if ($this->currentStep > 1 && $this->currentStep < 7) {
            $this->currentStep--;
        }
    }

    public function goToStep(int $step): void
    {
        // Hanya boleh mundur ke langkah sebelumnya (tidak lompat ke depan).
        if ($step >= 1 && $step < $this->currentStep && $this->currentStep < 7) {
            $this->currentStep = $step;
        }
    }

    protected function validateStep(): void
    {
        if ($this->currentStep === 1) {
            $this->validate([
                'name'    => 'required|string|max:255',
                'phone'   => 'required|string|max:20',
                'email'   => 'nullable|email|max:255',
                'address' => 'nullable|string',
            ], [], [
                'name'  => 'Nama Pelanggan',
                'phone' => 'Nomor HP',
            ]);
        } elseif ($this->currentStep === 3) {
            $this->validate([
                'service_profile_id' => [
                    'required',
                    'exists:service_profiles,id',
                    function ($attribute, $value, $fail) {
                        $profile = ServiceProfile::find($value);
                        $user = auth()->user();
                        if ($profile && $profile->isFreePackage() && (!$user || !$user->isSuperAdmin())) {
                            $fail('Paket Gratis (0 Rupiah) hanya dapat dipilih oleh Administrator.');
                        }
                    },
                ],
                'username'  => 'required|string',
                'password'  => $this->login_method === 'username_only' ? 'nullable' : 'required|string',
                'router_id' => 'nullable|exists:routers,id',
            ]);
        } elseif ($this->currentStep === 4) {
            if ($this->service_type === 'pppoe') {
                $this->validate([
                    'dropcore_meters'    => 'nullable|numeric|min:0',
                    'fast_connector_qty' => 'nullable|integer|min:0',
                ]);
            }
        } elseif ($this->currentStep === 5) {
            $this->validate([
                'billing_cycle'   => 'required|in:monthly,prepaid,postpaid',
                'activation_date' => 'required|date',
                'status'          => 'required|in:active,inactive',
                'setup_fee'       => 'nullable|numeric|min:0',
            ] + $this->ownershipRules());
        }
    }

    /** Aturan validasi kepemilikan (hanya relevan bila kolomnya ditampilkan). */
    protected function ownershipRules(): array
    {
        if (!$this->showOwnershipFields) {
            return [];
        }

        return [
            'reseller_id' => 'nullable|exists:users,id',
            'sales_id'    => 'nullable|exists:users,id',
            'branch_id'   => 'nullable|exists:branches,id',
        ];
    }

    public function submit(ProvisioningService $provisioningService): void
    {
        if ($this->login_method === 'username_only') {
            $this->password = $this->username;
        }

        // Validasi final seluruh langkah sebelum eksekusi database.
        $this->validate([
            'name'               => 'required|string|max:255',
            'phone'              => 'required|string|max:20',
            'email'              => 'nullable|email|max:255',
            'service_profile_id' => 'required|exists:service_profiles,id',
            'username'           => 'required|string',
            'password'           => 'required|string',
            'activation_date'    => 'required|date',
            'billing_cycle'      => 'required|in:monthly,prepaid,postpaid',
            'status'             => 'required|in:active,inactive',
        ] + $this->ownershipRules());

        $checkProfile = ServiceProfile::find($this->service_profile_id);
        $currentUser = auth()->user();
        if ($checkProfile && $checkProfile->isFreePackage() && (!$currentUser || !$currentUser->isSuperAdmin())) {
            $this->addError('service_profile_id', 'Paket Gratis (0 Rupiah) hanya dapat dipilih oleh Administrator.');
            return;
        }

        try {
            \App\Services\CRM\CustomerValidationService::validateBeforeCreate([
                'name'     => $this->name,
                'phone'    => $this->phone,
                'email'    => $this->email,
                'username' => $this->username,
            ]);
        } catch (\InvalidArgumentException $e) {
            $this->addError('name', $e->getMessage());
            return;
        }

        try {
            $ownerId = $this->resolveOwnerId();
            $actorId = $this->resolveActorId();
            $ownershipData = [
                'reseller_id' => $ownerId,
                'sales_id'    => $this->showOwnershipFields && !empty($this->sales_id) ? (int) $this->sales_id : null,
                'branch_id'   => $this->showOwnershipFields && !empty($this->branch_id) ? (int) $this->branch_id : null,
            ];

            $code = \App\Services\CRM\CustomerCodeGenerator::ensureUnique($this->customer_code);
            $isPppoe = $this->service_type === 'pppoe';

            $payload = array_merge([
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
                'onu_id'             => $isPppoe ? $this->onu_id : null,
                'odp_id'             => $isPppoe ? $this->odp_id : null,
                'port_number'        => $isPppoe ? $this->port_number : null,
                'billing_cycle'      => $this->billing_cycle,
                'setup_fee'          => $this->setup_fee,
                'activation_date'    => $this->activation_date,
                'due_date'           => $this->resolveDueDate(),
                'notes'              => json_encode(['notes' => $this->notes, 'lat' => $this->latitude, 'lng' => $this->longitude]),
                'portal_password'    => !empty(trim((string) $this->portal_password)) ? trim((string) $this->portal_password) : null,
                'send_whatsapp'      => (bool) $this->send_whatsapp,
            ], $ownershipData);

            if ($isPppoe) {
                $result = $provisioningService->activatePPPoEService($payload, $actorId);
            } else {
                $result = $provisioningService->activateHotspotService($payload, $actorId);
            }

            if ($result['customer'] ?? null) {
                $result['customer']->update($ownershipData);

                // Potong stok custody reseller (khusus PPPoE, best-effort via SSOT).
                // Hanya pada alur milik reseller; Portal Admin tidak memutasi stok tangan.
                if ($ownerId && $isPppoe && !$this->showOwnershipFields) {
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
                        Log::warning('Gagal potong custody PSB Reseller (wizard): ' . $e->getMessage());
                    }
                }
            }

            $this->result = [
                'service_type'    => $this->service_type,
                'customer_name'   => $this->name,
                'customer_code'   => $result['customer']->code ?? $code,
                'username'        => $this->username,
                'password'        => $this->password,
                'portal_username' => $result['customer']->code ?? $this->username,
                'portal_password' => $result['portal_password'] ?? $this->portal_password,
                'invoice_id'      => $result['invoice']->id ?? null,
            ];
            $this->completed = true;
            $this->currentStep = 7;

            $this->dispatch('toast', ['type' => 'success', 'message' => 'Pelanggan berhasil dibuat via wizard.']);
        } catch (\Throwable $e) {
            Log::error('Reseller Customer wizard create failed: ' . $e->getMessage());
            $this->addError('general', 'Gagal: ' . $e->getMessage());
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Gagal: ' . $e->getMessage()]);
        }
    }

    /** Mulai lagi dari awal untuk menambah pelanggan berikutnya. */
    public function resetWizard(): void
    {
        $this->reset();
        $this->mount();
    }

    /**
     * ID owner (reseller) untuk data kepemilikan.
     * Portal Admin dapat memilih reseller tujuan secara eksplisit.
     */
    protected function resolveOwnerId(): ?int
    {
        if ($this->showOwnershipFields && !empty($this->reseller_id)) {
            return (int) $this->reseller_id;
        }

        return auth()->user()->getEffectiveResellerId();
    }

    /** Aktor eksekusi provisioning (created_by / audit trail). */
    protected function resolveActorId(): int
    {
        return (int) ($this->resolveOwnerId() ?? auth()->id());
    }

    private function resolveDueDate(): string
    {
        $base = !empty($this->activation_date)
            ? \Illuminate\Support\Carbon::parse($this->activation_date)
            : now();

        return $base->copy()->addDays((int) \App\Models\Setting::getValue('billing.due_days', 7))->format('Y-m-d');
    }

    public function render()
    {
        $user = auth()->user();

        $profileTypes = $this->service_type === 'hotspot'
            ? ['hotspot', 'combined', 'member_hotspot']
            : ['pppoe', 'combined', 'broadband'];

        $serviceProfiles = ServiceProfile::active()
            ->availableForUser($user)
            ->whereIn('service_type', $profileTypes)
            ->get(['id', 'name', 'download_speed', 'upload_speed', 'base_price']);

        $routers = Router::active()->get(['id', 'name']);
        $odps = Odp::orderBy('name')->get(['id', 'name']);

        // Opsi kepemilikan hanya dimuat pada portal yang menampilkannya (mis. Portal Admin).
        $resellers = collect();
        $branches = collect();
        $salesOptions = collect();
        if ($this->showOwnershipFields) {
            $resellers = \App\Models\User::whereHas('roles', fn($q) => $q->where('name', 'reseller'))
                ->orderBy('name')
                ->get(['id', 'name', 'email']);

            $branches = \App\Models\Master\Branch::where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'code']);

            $salesOptions = \App\Models\User::query()
                ->where('is_active', true)
                ->whereDoesntHave('roles', fn($q) => $q->where('name', 'customer'))
                ->orderBy('name')
                ->get(['id', 'name']);
        }

        return view('livewire.reseller-portal.customer.wizard', compact(
            'serviceProfiles',
            'routers',
            'odps',
            'resellers',
            'branches',
            'salesOptions'
        ));
    }
}
