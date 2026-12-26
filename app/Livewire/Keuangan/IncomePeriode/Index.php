<?php

namespace App\Livewire\Keuangan\IncomePeriode;

use Maatwebsite\Excel\Facades\Excel;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Exports\IncomeExport;
use Carbon\Carbon;

use App\Livewire\BaseEnterpriseList;
use App\Services\Keuangan\IncomeReportService;
use App\Services\Auth\UserQueryService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;

class Index extends BaseEnterpriseList
{
    public string $activeModule = 'keuangan';
    public string $activePage = 'income-periode';

    protected IncomeReportService $service;

    public function boot(IncomeReportService $service): void
    {
        $this->service = $service;
    }

    public $showFilterModal = false;

    #[Computed]
    public function getIsResellerProperty(): bool
    {
        $user = Auth::user();
        if (!$user) return false;
        if ($user->hasAnyRole(['administrator', 'superadmin', 'manager'])) {
            return false;
        }
        return $user->hasRole('reseller') || !empty($user->getEffectiveResellerId());
    }

    #[Computed]
    public function getEffectiveResellerIdProperty(): ?int
    {
        $user = Auth::user();
        if (!$user) return null;
        if ($user->hasAnyRole(['administrator', 'superadmin', 'manager'])) {
            return null;
        }
        return $user->getEffectiveResellerId() ?? ($user->hasRole('reseller') ? $user->id : null);
    }

    public function mount(): void
    {
        parent::mount();

        if ($this->isReseller) {
            $this->activeModule = 'reseller-portal';
            $this->activePage = 'reports.sales';
            $this->breadcrumbs = [
                ['label' => 'Portal Reseller', 'url' => route('reseller-portal.dashboard')],
                ['label' => 'Data Keuangan', 'url' => '#'],
                ['label' => 'Pemasukan Bulanan', 'url' => ''],
            ];
            $defaultResellerId = $this->effectiveResellerId;
        } else {
            $this->activeModule = 'keuangan';
            $this->activePage = 'income-periode';
            $this->breadcrumbs = [
                ['label' => 'Data Keuangan', 'url' => '#'],
                ['label' => 'Pemasukan Bulanan', 'url' => ''],
            ];
            $defaultResellerId = 'all';
        }
        
        $this->filters = [
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->endOfMonth()->toDateString(),
            'user_type' => 'all', // all, customer, voucher
            'service_type' => 'all',
            'profile_paket' => 'all',
            'reseller_id' => $defaultResellerId,
            'method' => '',
        ];
        $this->perPage = 20;
    }

    public function openFilterModal()
    {
        $this->showFilterModal = true;
    }

    public function applyFilter()
    {
        $this->showFilterModal = false;
        $this->resetPage();
    }

    #[Computed]
    public function getCanDeleteIncomeProperty(): bool
    {
        return $this->canDeleteRow('invoice') || $this->canDeleteRow('voucher');
    }

    public function canDeleteRow(string $rowType): bool
    {
        $user = Auth::user();
        if (!$user || $this->isReseller) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->hasRole(['administrator', 'admin', 'super_admin'])) {
            return true;
        }

        if ($rowType === 'voucher') {
            return $user->hasPermission('voucher.delete');
        }

        return $user->hasPermission('invoice.delete') && $user->hasPermission('payment.delete');
    }

    public function deleteTransaction(string $rowType, int $recordId): void
    {
        $user = Auth::user();
        if (!$user || !$this->canDeleteIncome) {
            abort(403, 'Anda tidak memiliki izin untuk menghapus data pemasukan.');
        }

        try {
            $result = $this->service->deleteIncomeTransaction($rowType, $recordId, $user);
            unset($this->periodData);

            $label = $result['label'] ?? "#{$recordId}";
            $message = ($result['type'] ?? $rowType) === 'voucher'
                ? "Data pemasukan voucher {$label} berhasil dihapus."
                : "Invoice {$label} dan pembayaran terkait berhasil dihapus.";

            session()->flash('success', $message);
            $this->dispatch('swal:alert', [
                'icon' => 'success',
                'title' => 'Berhasil Dihapus',
                'text' => $message,
            ]);
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Gagal menghapus baris income-periode: ' . $e->getMessage(), [
                'row_type' => $rowType,
                'record_id' => $recordId,
                'user_id' => $user->id,
            ]);
            session()->flash('error', 'Gagal menghapus data: ' . $e->getMessage());
            $this->dispatch('swal:alert', [
                'icon' => 'error',
                'title' => 'Gagal Menghapus',
                'text' => $e->getMessage(),
            ]);
        }
    }

    public function getRowsQuery()
    {
        return collect();
    }

    public function getRows()
    {
        return collect($this->periodData['rows'] ?? []);
    }

    #[Computed]
    public function getPeriodDataProperty(): array
    {
        $f = $this->filters;
        $f['search'] = $this->search;
        if ($this->isReseller) {
            $f['reseller_id'] = $this->effectiveResellerId;
        }
        return $this->service->getTransactions($f);
    }

    #[Computed]
    public function getResellersProperty()
    {
        return app(UserQueryService::class)->getResellers();
    }

        public function updatedFiltersUserType($value): void
    {
        $this->filters['service_type'] = 'all';
        $this->filters['profile_paket'] = 'all';
    }

    public function updatedFiltersServiceType($value): void
    {
        $this->filters['profile_paket'] = 'all';
    }

    #[Computed]
    public function getServicesProperty()
    {
        $userType = $this->filters['user_type'] ?? 'all';
        if ($userType === 'customer') {
            return [
                (object)['id' => 'pppoe', 'name' => 'PPPoE'],
                (object)['id' => 'hotspot', 'name' => 'Hotspot']
            ];
        } elseif ($userType === 'voucher') {
            return [
                (object)['id' => 'voucher', 'name' => 'Voucher'],
                (object)['id' => 'evoucher', 'name' => 'E-Voucher']
            ];
        }
        return [
            (object)['id' => 'pppoe', 'name' => 'PPPoE'],
            (object)['id' => 'hotspot', 'name' => 'Hotspot'],
            (object)['id' => 'voucher', 'name' => 'Voucher'],
            (object)['id' => 'evoucher', 'name' => 'E-Voucher']
        ];
    }

    #[Computed]
    public function getProfilesProperty()
    {
        $st = $this->filters['service_type'] ?? 'all';
        $q = \App\Models\ISP\ServiceProfile::query();
        if ($st !== 'all') {
            $q->where('service_type', $st);
        } else {
            $ut = $this->filters['user_type'] ?? 'all';
            if ($ut === 'customer') {
                $q->whereIn('service_type', ['pppoe', 'hotspot']);
            } elseif ($ut === 'voucher') {
                $q->whereIn('service_type', ['voucher', 'evoucher']);
            }
        }
        return $q->get();
    }

    #[Computed]
    public function getFilterConfigProperty(): array
    {
        $configs = [];

        if (!$this->isReseller) {
            $resellerOptions = [];
            foreach ($this->resellers as $r) {
                $resellerOptions[$r->id] = $r->name;
            }
            $configs[] = [
                'key' => 'reseller_id',
                'label' => 'Semua Reseller',
                'type' => 'select',
                'options' => $resellerOptions
            ];
        }

        $configs[] = [
            'key' => 'user_type',
            'label' => 'Semua Tipe Pengguna',
            'type' => 'select',
            'options' => [
                'customer' => 'Customer/Member',
                'voucher' => 'Voucher'
            ]
        ];

        $serviceOptions = [];
        foreach ($this->services as $s) {
            $serviceOptions[$s->id] = $s->name;
        }
        $configs[] = [
            'key' => 'service_type',
            'label' => 'Semua Layanan',
            'type' => 'select',
            'options' => $serviceOptions
        ];

        $profileOptions = [];
        foreach ($this->profiles as $p) {
            $profileOptions[$p->id] = $p->name;
        }
        $configs[] = [
            'key' => 'profile_paket',
            'label' => 'Semua Profil Paket',
            'type' => 'select',
            'options' => $profileOptions
        ];

        return $configs;
    }

    public function getBulkActionsProperty(): array
    {
        return [];
    }

    public function handleBulkAction(string $action, array $ids): int
    {
        return 0;
    }

            public function exportCsv(): \Symfony\Component\HttpFoundation\BinaryFileResponse|\Illuminate\Http\RedirectResponse
    {
        return redirect()->back()->with('error', 'Silakan gunakan Export Excel atau PDF.');
    }

    public function exportExcel()
    {
        $data = $this->periodData;
        $rows = $data['rows'] ?? [];
        $startDate = $this->filters['start_date'] ?? now()->startOfMonth()->format('Y-m-d');
        $endDate = $this->filters['end_date'] ?? now()->endOfMonth()->format('Y-m-d');
        $filename = 'income-periode-' . $startDate . '-sd-' . $endDate . '-' . now()->format('His') . '.xlsx';

        return response()->streamDownload(function () use ($rows) {
            echo Excel::raw(new IncomeExport($rows, $this->isReseller), \Maatwebsite\Excel\Excel::XLSX);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function exportPdf()
    {
        $data = $this->periodData;
        $rows = $data['rows'] ?? [];
        
        $isHarian = isset($this->filters['date']);
        
        $title = $isHarian ? 'Pemasukan Harian' : 'Pemasukan Periode';
        $subtitle = $isHarian 
            ? 'Tanggal: ' . Carbon::parse($this->filters['date'] ?? now())->translatedFormat('l, d F Y')
            : 'Periode: ' . Carbon::parse($this->filters['start_date'] ?? now())->translatedFormat('d F Y') . ' s/d ' . Carbon::parse($this->filters['end_date'] ?? now())->translatedFormat('d F Y');

        $pdf = Pdf::loadView('exports.income-pdf', [
            'rows' => $rows,
            'title' => $title,
            'subtitle' => $subtitle,
        ])->setPaper('a4', 'landscape');
        
        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, 'income-' . now()->format('YmdHis') . '.pdf');
    }

    public function render()
    {
        $data = $this->periodData;
        $items = collect($data['rows']);
        $page = $this->page ?? 1;
        
        $perPage = (int) $this->perPage > 0 ? (int) $this->perPage : 20;
        
        $rows = new \Illuminate\Pagination\LengthAwarePaginator(
            $items->forPage($page, $perPage),
            $items->count(),
            $perPage,
            $page,
            ['path' => \Illuminate\Support\Facades\Request::url(), 'query' => \Illuminate\Support\Facades\Request::query()]
        );
        
        return view('livewire.keuangan.income-periode.index', [
            'rows' => $rows,
            'summary' => $data['summary'] ?? [],
        ]);
    }
}
