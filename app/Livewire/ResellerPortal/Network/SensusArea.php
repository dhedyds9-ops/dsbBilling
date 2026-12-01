<?php

namespace App\Livewire\ResellerPortal\Network;

use App\Livewire\AdminComponent;
use App\Models\CRM\Customer;
use App\Models\ISP\Odp;
use App\Models\ISP\Olt;
use App\Models\ISP\Onu;
use App\Services\ISP\OntLifecycleService;
use Illuminate\Support\Str;
use Livewire\Attributes\Renderless;

class SensusArea extends AdminComponent
{
    public bool $is_titipan = false;
    public string $titipan_name = '';
    public string $titipan_notes = '';

    public string $searchCustomer = '';
    public $customer_id = null;
    public $olt_id = null;
    public int $pon_port = 1;
    public string $onu_sn = '';
    public $odp_id = null;
    public $odp_port = null;
    public $latitude = null;
    public $longitude = null;
    public string $transaction_id = '';

    public function mount()
    {
        parent::mount();
        $this->activeModule = 'network';
        $this->activePage = 'sensus';
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'url' => route('reseller-portal.dashboard')],
            ['label' => 'Network & GIS'],
            ['label' => 'Sensus Area'],
        ];

        $this->resetTransactionId();

        $firstOlt = $this->scopedOltQuery()->first();
        if ($firstOlt) {
            $this->olt_id = (string) $firstOlt->id;
        }
    }

    private function resetTransactionId(): void
    {
        $this->transaction_id = 'SENSUS-' . (string) Str::uuid();
    }

    private function scopedCustomerQuery()
    {
        $user = auth()->user();
        $query = Customer::withoutGlobalScopes()->withoutGuests();

        if ($user && $user->hasRole('reseller')) {
            $ownerId = $user->getEffectiveResellerId();
            $query->where(function ($q) use ($ownerId) {
                $q->where('reseller_id', $ownerId)
                    ->orWhere('created_by', $ownerId);
            });
        } elseif ($user && $user->branch_id && !$user->isSuperAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->where('branch_id', $user->branch_id)->orWhereNull('branch_id');
            });
        }

        return $query;
    }

    private function scopedOltQuery()
    {
        $user = auth()->user();
        $query = Olt::withoutGlobalScope('branch_isolation')
            ->where('status', '!=', 'inactive');

        if ($user && $user->branch_id && !$user->isSuperAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->where('branch_id', $user->branch_id)->orWhereNull('branch_id');
            });
        }

        return $query->orderBy('name');
    }

    private function scopedOdpQuery()
    {
        $user = auth()->user();
        $query = Odp::withoutGlobalScopes()->where('status', 'active');

        if ($user && $user->branch_id && !$user->isSuperAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->where('branch_id', $user->branch_id)->orWhereNull('branch_id');
            });
        }

        return $query->orderBy('name');
    }

    protected function rules(): array
    {
        $rules = [
            'olt_id' => 'required|exists:olts,id',
            'pon_port' => 'required|integer|min:1|max:32',
            'onu_sn' => 'required|string|max:100',
            'odp_id' => 'required|exists:odps,id',
            'odp_port' => 'nullable|integer|min:1|max:128',
        ];

        if ($this->is_titipan) {
            $rules['titipan_name'] = 'required|string|min:3|max:100';
            $rules['customer_id'] = 'nullable';
        } else {
            $rules['customer_id'] = 'required|exists:customers,id';
        }

        return $rules;
    }

    public function submit(): void
    {
        $this->validate();

        $user = auth()->user();

        if (!$this->is_titipan && $this->customer_id) {
            $allowedCustomer = $this->scopedCustomerQuery()->where('id', $this->customer_id)->exists();
            if (!$allowedCustomer) {
                $this->addError('customer_id', 'Pelanggan tidak berada dalam cakupan akun Reseller Anda.');
                return;
            }
        }

        try {
            app(OntLifecycleService::class)->recordSensus([
                'transaction_id' => $this->transaction_id ?: ('SENSUS-' . (string) Str::uuid()),
                'is_titipan' => $this->is_titipan,
                'titipan_name' => $this->titipan_name,
                'titipan_notes' => $this->titipan_notes,
                'customer_id' => $this->customer_id,
                'olt_id' => $this->olt_id,
                'pon_port' => $this->pon_port,
                'onu_sn' => $this->onu_sn,
                'odp_id' => $this->odp_id,
                'odp_port' => $this->odp_port,
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
            ], $user);

            session()->flash('success', 'Data Sensus Area (ONU & Audit ODP) berhasil disimpan ke sistem!');

            $this->reset(['customer_id', 'titipan_name', 'titipan_notes', 'onu_sn', 'odp_port', 'latitude', 'longitude']);
            $this->resetTransactionId();
        } catch (\InvalidArgumentException $e) {
            if (str_contains($e->getMessage(), 'Pelanggan tidak ditemukan')) {
                $this->addError('customer_id', $e->getMessage());
            } else {
                $this->addError('onu_sn', $e->getMessage());
            }
        }
    }

    #[Renderless]
    public function searchCustomers(string $query = ''): array
    {
        $q = trim($query);

        return $this->scopedCustomerQuery()
            ->when($q !== '', function ($b) use ($q) {
                $b->where(function ($sub) use ($q) {
                    $sub->where('name', 'like', "%{$q}%")
                        ->orWhere('phone', 'like', "%{$q}%")
                        ->orWhere('code', 'like', "%{$q}%");
                });
            })
            ->orderBy('name')
            ->take(20)
            ->get()
            ->map(function ($c) {
                return [
                    'value' => (string) $c->id,
                    'label' => $c->name,
                    'sublabel' => ($c->phone ?: '-') . ($c->code ? " ({$c->code})" : ''),
                ];
            })
            ->toArray();
    }

    public function getSelectedCustomerLabelProperty(): ?string
    {
        if (!$this->customer_id) {
            return null;
        }
        $c = $this->scopedCustomerQuery()->find($this->customer_id);
        return $c ? "{$c->name} ({$c->phone})" : null;
    }

    public function render()
    {
        $user = auth()->user();

        $oltsOptions = $this->scopedOltQuery()
            ->get(['id', 'name', 'ip_address'])
            ->map(fn($o) => [
                'value' => (string) $o->id,
                'label' => $o->name,
                'sublabel' => $o->ip_address ?? '',
            ])
            ->toArray();

        $odpsOptions = $this->scopedOdpQuery()
            ->get()
            ->map(function ($o) {
                $used = (int) ($o->used_port_count ?? 0);
                $total = (int) ($o->port_count ?? $o->total_ports ?? 8);
                return [
                    'value' => (string) $o->id,
                    'label' => "{$o->name} (" . ($o->code ?: 'ODP') . ')',
                    'sublabel' => "Port: {$used}/{$total} | " . ($o->address ?: 'Titik Distribusi'),
                ];
            })
            ->toArray();

        $recentCensusQuery = Onu::withoutGlobalScopes()
            ->with(['customer' => fn($q) => $q->withoutGlobalScopes(), 'olt', 'odp'])
            ->latest('updated_at');

        if ($user && $user->hasRole('reseller')) {
            $ownerId = $user->getEffectiveResellerId();

            $recentCensusQuery->where(function ($q) use ($ownerId) {
                $q->where('onus.created_by', $ownerId)
                    ->orWhere('onus.audited_by', $ownerId)
                    ->orWhereHas('customer', function ($cq) use ($ownerId) {
                        $cq->withoutGlobalScopes()->where(function ($sq) use ($ownerId) {
                            $sq->where('customers.reseller_id', $ownerId)
                                ->orWhere('customers.created_by', $ownerId);
                        });
                    });
            });
        }

        $recentCensus = $recentCensusQuery->take(8)->get();

        return view('livewire.reseller-portal.network.sensus-area', compact('oltsOptions', 'odpsOptions', 'recentCensus'));
    }
}
