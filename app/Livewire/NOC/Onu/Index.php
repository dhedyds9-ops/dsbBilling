<?php

namespace App\Livewire\NOC\Onu;

use App\Livewire\AdminComponent;
use App\Models\ISP\Onu;
use App\Models\ISP\Olt;
use App\Models\ISP\Odp;
use Livewire\WithPagination;
use Livewire\Attributes\Computed;

class Index extends AdminComponent
{
    use WithPagination;

    #[\Livewire\Attributes\Url]
    public string $search = '';
    
    #[\Livewire\Attributes\Url]
    public string $statusFilter = 'all';
    
    #[\Livewire\Attributes\Url]
    public string $oltFilter   = '';
    
    #[\Livewire\Attributes\Url]
    public string $ponFilter   = '';
    public string $sortField   = 'serial_number';
    public string $sortDirection = 'asc';
    #[\Livewire\Attributes\Url]
    public int $perPage = 25;

    public $editingOnuId = null;
    public $selectedCustomerId = '';
    public $showCustomerModal = false;
    public $editingOnu = null;

    #[Computed]
    public function allCustomers()
    {
        return \App\Models\CRM\Customer::withoutGuests()
            ->where(function ($q) {
                $q->whereNull('code')
                  ->orWhere('code', 'not like', 'GST-%');
            })
            ->where('name', 'not like', 'Guest %')
            ->select('id', 'name', 'code', 'phone')
            ->orderBy('name')
            ->get();
    }

    public function editCustomer($onuId, $currentCustomerId = null)
    {
        $this->editingOnuId = $onuId;
        $this->editingOnu = \App\Models\ISP\Onu::with(['customerService.customer', 'olt', 'ponPort'])->find($onuId);
        $this->selectedCustomerId = $currentCustomerId ?? ($this->editingOnu?->customerService?->customer_id ?? '');
        $this->showCustomerModal = true;
    }

    public function cancelEditCustomer()
    {
        $this->editingOnuId = null;
        $this->editingOnu = null;
        $this->selectedCustomerId = '';
        $this->showCustomerModal = false;
    }

    public function assignCustomer($onuId = null)
    {
        $targetId = $onuId ?: $this->editingOnuId;
        if (!$targetId) return;

        try {
            $onu = \App\Models\ISP\Onu::findOrFail($targetId);
            
            // Unassign current services linked to this ONU
            \App\Models\Customer\CustomerService::withoutGlobalScopes()
                ->where('onu_id', $onu->id)
                ->update(['onu_id' => null]);

            if (\Illuminate\Support\Facades\Schema::hasColumn('onus', 'customer_id')) {
                $onu->customer_id = null;
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('onus', 'pppoe_username')) {
                $onu->pppoe_username = null;
            }
            $onu->save();

            // Lepas kaitan MAC di PPPoE user lama jika ada
            if (!empty($onu->mac_address)) {
                \App\Models\ISP\PPPoEUser::withoutGlobalScopes()
                    ->where('mac_address', $onu->mac_address)
                    ->update(['mac_address' => null]);
            }

            if ($this->selectedCustomerId) {
                // Assign to the first active service of the selected customer
                $service = \App\Models\Customer\CustomerService::withoutGlobalScopes()
                    ->where('customer_id', $this->selectedCustomerId)
                    ->orderBy('id', 'desc')
                    ->first();
                
                if ($service) {
                    $service->onu_id = $onu->id;
                    $service->save();
                    
                    // Sinkronkan ke ACS Device (GenieACS)
                    \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                        ->where(function ($q) use ($onu) {
                            $q->where('onu_id', $onu->id);
                            if (!empty($onu->serial_number)) {
                                $q->orWhere('serial_number', $onu->serial_number);
                            }
                            if (!empty($onu->mac_address)) {
                                $q->orWhere('mac_address', $onu->mac_address);
                            }
                        })
                        ->update([
                            'customer_service_id' => $service->id,
                            'onu_id' => $onu->id,
                        ]);

                    session()->flash('success', 'ONU berhasil dipasangkan ke pelanggan ' . ($service->customer?->name ?? 'Pelanggan'));
                } else {
                    // Buatkan default CustomerService jika belum ada
                    $customer = \App\Models\CRM\Customer::findOrFail($this->selectedCustomerId);
                    $service = \App\Models\Customer\CustomerService::create([
                        'customer_id' => $customer->id,
                        'onu_id' => $onu->id,
                        'status' => 'active',
                        'service_status' => 'active',
                    ]);

                    \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                        ->where(function ($q) use ($onu) {
                            $q->where('onu_id', $onu->id);
                            if (!empty($onu->serial_number)) {
                                $q->orWhere('serial_number', $onu->serial_number);
                            }
                            if (!empty($onu->mac_address)) {
                                $q->orWhere('mac_address', $onu->mac_address);
                            }
                        })
                        ->update([
                            'customer_service_id' => $service->id,
                            'onu_id' => $onu->id,
                        ]);

                    session()->flash('success', 'ONU berhasil dipasangkan ke pelanggan ' . $customer->name);
                }
            } else {
                // Lepaskan juga kaitan di ACS Device (GenieACS)
                \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                    ->where(function ($q) use ($onu) {
                        $q->where('onu_id', $onu->id);
                        if (!empty($onu->serial_number)) {
                            $q->orWhere('serial_number', $onu->serial_number);
                        }
                        if (!empty($onu->mac_address)) {
                            $q->orWhere('mac_address', $onu->mac_address);
                        }
                    })
                    ->update([
                        'customer_service_id' => null,
                    ]);

                session()->flash('success', 'ONU berhasil dilepas dari pelanggan dan disinkronkan dengan GenieACS.');
            }
            
            $this->cancelEditCustomer();
            
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal mengupdate pelanggan: ' . $e->getMessage());
        }
    }

    public function syncFromOlt(): void
    {
        if (!empty($this->oltFilter) && $this->oltFilter !== 'all') {
            $this->syncOlt((int) $this->oltFilter);
        } else {
            $this->syncAll();
        }
    }

    public function syncAll(): void
    {
        try {
            $olts = \App\Models\ISP\Olt::whereNotNull('ip_address')->get();
            if ($olts->isEmpty()) {
                session()->flash('info', 'Tidak ada OLT yang memiliki IP Address terdaftar.');
                return;
            }

            $service = app(\App\Services\ISP\OltPollingService::class);
            $successCount = 0;
            $failMessages = [];

            foreach ($olts as $olt) {
                try {
                    $res = $service->pollOlt($olt);
                    if (!empty($res['success'])) {
                        $successCount++;
                    } else {
                        $err = $res['error'] ?? $res['message'] ?? 'Gagal komunikasi OLT';
                        $failMessages[] = "{$olt->name}: {$err}";
                    }
                } catch (\Throwable $e) {
                    $failMessages[] = "{$olt->name}: " . $e->getMessage();
                }
            }

            if ($successCount > 0) {
                $msg = "Sinkronisasi ONU berhasil untuk {$successCount} OLT.";
                if (!empty($failMessages)) {
                    $msg .= " (Kendala: " . implode(' | ', $failMessages) . ")";
                    session()->flash('warning', $msg);
                } else {
                    session()->flash('success', $msg);
                }
            } else {
                session()->flash('error', "Gagal sinkronisasi OLT: " . implode(' | ', $failMessages));
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('ONU syncAll failed: ' . $e->getMessage());
            session()->flash('error', 'Gagal sinkronisasi ONU: ' . $e->getMessage());
        }
    }

    public function syncOlt(int $oltId): void
    {
        try {
            $olt = \App\Models\ISP\Olt::findOrFail($oltId);
            $service = app(\App\Services\ISP\OltPollingService::class);
            $res = $service->pollOlt($olt);

            if (!empty($res['success'])) {
                session()->flash('success', "Sinkronisasi ONU dari OLT {$olt->name} berhasil diselesaikan!");
            } else {
                $err = $res['error'] ?? $res['message'] ?? 'Gagal komunikasi OLT';
                session()->flash('error', "Gagal sinkronisasi OLT {$olt->name}: {$err}");
            }
        } catch (\Throwable $e) {
            session()->flash('error', "Gagal sinkronisasi OLT: " . $e->getMessage());
        }
    }

    public function syncSingleOnu(int $onuId): void
    {
        try {
            $onu = Onu::with('olt')->findOrFail($onuId);
            if (!$onu->olt) {
                session()->flash('error', 'ONU ini tidak terhubung ke OLT manapun.');
                return;
            }

            $service = app(\App\Services\ISP\OltPollingService::class);
            $res = $service->pollOlt($onu->olt);

            if (!empty($res['success'])) {
                session()->flash('success', "Data ONU {$onu->serial_number} berhasil diperbarui dari OLT {$onu->olt->name}!");
            } else {
                $err = $res['error'] ?? $res['message'] ?? 'Gagal membaca status OLT';
                session()->flash('error', "Gagal sinkronisasi ONU: {$err}");
            }
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal sinkronisasi ONU: ' . $e->getMessage());
        }
    }

    public function configure(): void
    {
    }

    public function mount(): void
    {
        $this->activeModule = 'noc';
        $this->activePage   = 'onus';
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedOltFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->statusFilter = 'all';
        $this->oltFilter = '';
        $this->ponFilter = '';
        $this->resetPage();
    }

    public function sort(string $field): void
    {
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField     = $field;
            $this->sortDirection = 'asc';
        }
    }

    #[Computed]
    public function onus(): \Illuminate\Pagination\LengthAwarePaginator
    {
        $staleAt  = now()->subMinutes(5);
        $rxLow    = -27.0;
        $rxCrit   = -30.0;

        $paginator = Onu::withoutTrashed()
            ->with([
                'olt:id,name',
                'branch:id,name,code',
                'odp:id,name,code',
                'ponPort:id,name,port_number',
                'customerService:id,onu_id,customer_id',
                'customerService.customer:id,name,code',
                'customerService.pppoeUser:id,customer_service_id,static_ip,ip_allocation_id',
                'customerService.pppoeUser.ipAllocation:id,ip_address',
                'acsDevice:id,serial_number,ip_address,mac_address,signal,last_inform'
            ])
            ->select([
                'id', 'code', 'name', 'serial_number', 'mac_address', 'status',
                'rx_power_dbm', 'tx_power_dbm', 'temperature',
                'last_seen_at', 'olt_id', 'branch_id', 'pon_port_id', 'odp_id',
                'pon_port',
            ])
            ->when($this->oltFilter, fn ($q) => $q->where('olt_id', $this->oltFilter))
            ->when($this->ponFilter, fn ($q) => $q->where('pon_port_id', $this->ponFilter))
            ->when($this->statusFilter === 'online', fn ($q) => $q->where('status', 'active')->where(function ($sub) {
                $sub->where(function ($sigSub) {
                    $sigSub->whereNotNull('rx_power_dbm')->whereBetween('rx_power_dbm', [-38.0, -6.0]);
                })->orWhere(function ($oltSub) {
                    $oltSub->whereNotNull('last_seen_at')->where('last_seen_at', '>=', now()->subHours(24));
                })->orWhereHas('acsDevice', function ($aq) {
                    $aq->where('status', 'online')->where(function ($iq) {
                        $iq->whereNull('last_inform')->orWhere('last_inform', '>=', now()->subHours(2));
                    });
                });
            }))
            ->when($this->statusFilter === 'offline', fn ($q) => $q->where(function ($sq) {
                $sq->where('status', 'inactive')
                   ->orWhere(function ($sub) {
                       $sub->whereNull('rx_power_dbm')
                           ->where(function ($staleSub) {
                               $staleSub->whereNull('last_seen_at')->orWhere('last_seen_at', '<', now()->subHours(24));
                           })
                           ->whereDoesntHave('acsDevice', function ($aq) {
                               $aq->where('status', 'online')->where(function ($iq) {
                                   $iq->whereNull('last_inform')->orWhere('last_inform', '>=', now()->subHours(2));
                               });
                           });
                   });
            }))
            ->when($this->statusFilter === 'los', fn ($q) => $q->where(function ($q) use ($rxCrit) {
                $q->where('status', 'los')->orWhere('rx_power_dbm', '<', $rxCrit);
            }))
            ->when($this->statusFilter === 'low_rx', fn ($q) => $q->whereBetween('rx_power_dbm', [$rxCrit, $rxLow]))
            ->when(!empty($this->search), function ($q) {
                $s = trim($this->search);
                $sUpper = strtoupper($s);
                $searchAlts = [$s];
                
                // Fiberhome HEX <-> ASCII (46485454 <-> FHTT)
                if (str_starts_with($sUpper, 'FHTT')) {
                    $searchAlts[] = '46485454' . substr($sUpper, 4);
                } elseif (str_starts_with($sUpper, '46485454')) {
                    $searchAlts[] = 'FHTT' . substr($sUpper, 8);
                }
                // Huawei HEX <-> ASCII (48575443 <-> HWTC)
                if (str_starts_with($sUpper, 'HWTC')) {
                    $searchAlts[] = '48575443' . substr($sUpper, 4);
                } elseif (str_starts_with($sUpper, '48575443')) {
                    $searchAlts[] = 'HWTC' . substr($sUpper, 8);
                }
                // ZTE HEX <-> ASCII (5A544547 <-> ZTEG)
                if (str_starts_with($sUpper, 'ZTEG')) {
                    $searchAlts[] = '5A544547' . substr($sUpper, 4);
                } elseif (str_starts_with($sUpper, '5A544547')) {
                    $searchAlts[] = 'ZTEG' . substr($sUpper, 8);
                }
                // VSOL HEX <-> ASCII (56534F4C <-> VSOL)
                if (str_starts_with($sUpper, 'VSOL')) {
                    $searchAlts[] = '56534F4C' . substr($sUpper, 4);
                } elseif (str_starts_with($sUpper, '56534F4C')) {
                    $searchAlts[] = 'VSOL' . substr($sUpper, 8);
                }

                $q->where(function ($sq) use ($searchAlts, $s) {
                    foreach (array_unique($searchAlts) as $alt) {
                        $sq->orWhere('serial_number', 'like', "%{$alt}%");
                    }
                    $sq->orWhere('name', 'like', "%{$s}%")
                       ->orWhere('mac_address', 'like', "%{$s}%")
                       ->orWhereHas('customerService.customer', function ($cq) use ($s) {
                           $cq->where('name', 'like', "%{$s}%")
                              ->orWhere('code', 'like', "%{$s}%");
                       })
                       ->orWhereHas('acsDevice', function ($aq) use ($s) {
                           $aq->where('ip_address', 'like', "%{$s}%");
                       })
                       ->orWhereHas('olt', function ($oq) use ($s) {
                           $oq->where('name', 'like', "%{$s}%");
                       })
                       ->orWhereHas('odp', function ($odpq) use ($s) {
                           $odpq->where('name', 'like', "%{$s}%");
                       })
                       ->orWhereHas('ponPort', function ($pq) use ($s) {
                           $pq->where('name', 'like', "%{$s}%");
                       });
                });
            })
            ->when(
                in_array($this->sortField, ['serial_number', 'status', 'rx_power_dbm', 'last_seen_at', 'name']),
                fn ($q) => $q->orderBy($this->sortField, $this->sortDirection)
            )
            ->paginate($this->perPage === 0 ? 1000000 : $this->perPage);

        // Resolusi optik kanonik (SSOT) agar RX/TX konsisten dengan halaman ACS:
        // prioritas OLT DDM -> fallback TR-069 (acsDevice.signal).
        $opticalService = app(\App\Services\Network\CanonicalOnuDataService::class);
        $paginator->getCollection()->transform(function ($onu) use ($opticalService) {
            $optical = $opticalService->resolveOptical($onu, $onu->acsDevice);
            $onu->setAttribute('resolved_rx_power', $optical['rx_power']);
            $onu->setAttribute('resolved_tx_power', $optical['tx_power']);
            $onu->setAttribute('resolved_rx_source', $optical['rx_power_source']);
            return $onu;
        });

        return $paginator;
    }

    #[Computed]
    public function olts(): \Illuminate\Database\Eloquent\Collection
    {
        return Olt::withoutTrashed()->select('id', 'name')->orderBy('name')->get();
    }

    #[Computed]
    public function summary(): array
    {
        $baseQuery = Onu::withoutTrashed()
            ->when($this->oltFilter, fn ($q) => $q->where('olt_id', $this->oltFilter))
            ->when($this->ponFilter, fn ($q) => $q->where('pon_port_id', $this->ponFilter));

        $total = (clone $baseQuery)->count();
        $online = (clone $baseQuery)->where('status', 'active')
            ->where(function ($sub) {
                $sub->where(function ($sigSub) {
                    $sigSub->whereNotNull('rx_power_dbm')->whereBetween('rx_power_dbm', [-38.0, -6.0]);
                })->orWhere(function ($oltSub) {
                    $oltSub->whereNotNull('last_seen_at')->where('last_seen_at', '>=', now()->subHours(24));
                })->orWhereHas('acsDevice', function ($aq) {
                    $aq->where('status', 'online')->where(function ($iq) {
                        $iq->whereNull('last_inform')->orWhere('last_inform', '>=', now()->subHours(2));
                    });
                });
            })
            ->count();

        $los = (clone $baseQuery)->where(function ($q) {
            $q->where('status', 'los')->orWhere('rx_power_dbm', '<', -30.0);
        })->count();

        $lowRx = (clone $baseQuery)->whereBetween('rx_power_dbm', [-30.0, -27.0])->count();
        $offline = max(0, $total - $online);

        return [
            'total'   => $total,
            'online'  => $online,
            'offline' => $offline,
            'los'     => $los,
            'low_rx'  => $lowRx,
        ];
    }

    public function getOnuStatus(Onu $onu): string
    {
        if ($onu->status === 'inactive') {
            return 'OFFLINE';
        }

        $hasRecentAcs = $onu->relationLoaded('acsDevice')
            && $onu->acsDevice?->status === 'online'
            && (
                empty($onu->acsDevice?->last_inform)
                || abs($onu->acsDevice->last_inform->diffInMinutes(now())) <= 120
            );

        // Cek apakah ONU aktif di database dan terlihat oleh OLT dalam 24 jam terakhir
        $isRecentlySeen = !empty($onu->last_seen_at) && $onu->last_seen_at->diffInHours(now()) <= 24;

        // Jika tidak terlihat dalam 24 jam dan tidak ada kontak ACS terkini, data optik di DB adalah historis usang -> OFFLINE
        if (!$isRecentlySeen && !$hasRecentAcs) {
            return 'OFFLINE';
        }

        // RX efektif: OLT DDM, fallback TR-069 (konsisten dengan kolom RX yang ditampilkan)
        $rxForStatus = $onu->resolved_rx_power ?? $onu->rx_power_dbm;

        // Jika live, periksa apakah terjadi Loss of Signal (LOS)
        if ($onu->status === 'los' || ($rxForStatus !== null && (float)$rxForStatus < -30.0)) {
            return 'LOS';
        }

        // Jika redaman lemah (-27 dBm s.d -30 dBm)
        if ($rxForStatus !== null && (float)$rxForStatus < -27.0) {
            return 'LOW_RX';
        }

        return 'ONLINE';
    }

    #[Computed]
    public function ponPorts()
    {
        if (empty($this->oltFilter) || $this->oltFilter === 'all') {
            return collect();
        }
        $query = \App\Models\ISP\PonPort::where('olt_id', $this->oltFilter);
        if (\Illuminate\Support\Facades\Schema::hasColumn('pon_ports', 'port_number')) {
            $query->orderBy('port_number', 'asc');
        } elseif (\Illuminate\Support\Facades\Schema::hasColumn('pon_ports', 'port_index')) {
            $query->orderBy('port_index', 'asc');
        } else {
            $query->orderBy('id', 'asc');
        }
        return $query->get();
    }

    #[\Livewire\Attributes\Layout('layouts.noc')]
    public function render()
    {
        return view('livewire.noc.onu.index', [
            'onus'    => $this->onus,
            'olts'    => $this->olts,
            'ponPorts' => $this->ponPorts,
            'summary' => $this->summary,
        ]);
    }
}








