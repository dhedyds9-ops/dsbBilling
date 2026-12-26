<?php

namespace App\Livewire\Billing\Invoice;

use App\Livewire\Billing\BaseBillingComponent;
use App\Models\Billing\Invoice;
use App\Models\CRM\Customer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use App\Services\Billing\PaymentService;

class Index extends BaseBillingComponent
{
    public $showFilterModal = false;
    public $selectAll = false;
    public $selected = [];
    public string $activeTab = 'unpaid';

    public $showPaymentModal = false;
    public $paymentInvoiceId = null;
    public $paymentInvoiceTotal = 0;
    public $paymentAmount = 0;
    public $paymentMethod = 'cash';
    public $paymentReference = '';
    public bool $isSubmittingPayment = false;
    public ?int $lastPaidInvoiceId = null;
    public ?string $lastPaidInvoiceNumber = null;

    public function getIsResellerProperty(): bool
    {
        $user = auth()->user();
        return $user && ($user->hasRole('reseller') || !empty($user->getEffectiveResellerId()));
    }

    public function getEffectiveResellerIdProperty(): ?int
    {
        $user = auth()->user();
        return $user ? ($user->getEffectiveResellerId() ?? ($user->hasRole('reseller') ? $user->id : null)) : null;
    }

    public function mount()
    {
        parent::mount();

        $this->authorize('viewAny', Invoice::class);

        $reqFilters = request('filters', []);
        $defaultStatus = (isset($reqFilters['tahun']) || isset($reqFilters['bulan'])) ? '' : 'unpaid';
        
        $this->filters = [
            'status' => $reqFilters['status'] ?? $defaultStatus,
            'service_type' => $reqFilters['service_type'] ?? 'all',
            'reseller_id' => $reqFilters['reseller_id'] ?? 'all',
            'tahun' => $reqFilters['tahun'] ?? '',
            'bulan' => $reqFilters['bulan'] ?? ''
        ];
        $this->perPage = 20;

        if ($this->isReseller) {
            $this->activeModule = 'reseller-portal';
            $this->activePage = 'reseller-portal.billing.invoices';
            $this->breadcrumbs = [
                ['label' => 'Portal Reseller', 'url' => route('reseller-portal.dashboard')],
                ['label' => 'Data Tagihan', 'url' => route('reseller-portal.billing.invoices')],
                ['label' => 'Semua Tagihan'],
            ];
            $this->filters['reseller_id'] = (string) $this->effectiveResellerId;
        } else {
            $this->activeModule = 'billing';
            $this->activePage = 'invoices';
            $this->breadcrumbs = [
                ['label' => 'Dashboard', 'url' => route('dashboard')],
                ['label' => 'Billing', 'url' => route('billing.invoices.index')],
                ['label' => 'Invoices'],
            ];
        }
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

    public function setTab($tab)
    {
        if (!in_array($tab, ['all', 'unpaid', 'paid', 'overdue'], true)) {
            $tab = 'unpaid';
        }
        $this->activeTab = $tab;
        $this->selected = [];
        $this->selectAll = false;
        $this->resetPage();
    }

    protected function buildScopedQuery($forStats = false)
    {
        $query = Invoice::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])->whereNull('invoices.deleted_at');
        
        if (!$forStats) {
            $query->with(['customerService.serviceProfile', 'customer.customerServices.serviceProfile', 'items', 'customer.reseller', 'reseller']);
        }

        $query->whereNotExists(function ($sub) {
            $sub->select('id')
                ->from('voucher_orders')
                ->whereColumn('voucher_orders.invoice_id', 'invoices.id');
        });

        if ($this->isReseller) {
            $effectiveId = $this->effectiveResellerId;
            $query->where(function($q) use ($effectiveId) {
                $q->where('invoices.reseller_id', $effectiveId)
                  ->orWhereHas('customer', function($cq) use ($effectiveId) {
                      $cq->withoutGlobalScopes()->where(function($sub) use ($effectiveId) {
                          $sub->where('customers.reseller_id', $effectiveId)
                              ->orWhere('customers.created_by', $effectiveId);
                      });
                  });
            });
        } elseif (!empty($this->filters['reseller_id']) && $this->filters['reseller_id'] !== 'all') {
            $resellerId = $this->filters['reseller_id'];
            $query->where(function($q) use ($resellerId) {
                $q->where('invoices.reseller_id', $resellerId)
                  ->orWhereHas('customer', function($cq) use ($resellerId) {
                      $cq->withoutGlobalScopes()->where(function($sub) use ($resellerId) {
                          $sub->where('customers.reseller_id', $resellerId)
                              ->orWhere('customers.created_by', $resellerId);
                      });
                  });
            });
        }

        if (!$forStats) {
            if ($this->activeTab === 'unpaid') {
                $query->whereIn('status', ['pending', 'unpaid', 'partial', 'draft', 'overdue']);
            } elseif ($this->activeTab === 'paid') {
                $query->where('status', 'paid');
            } elseif ($this->activeTab === 'overdue') {
                $today = Carbon::today()->toDateString();
                $query->where(function ($q) use ($today) {
                    $q->where('status', 'overdue')
                      ->orWhere(function ($sq) use ($today) {
                          $sq->whereDate('due_date', '<', $today)
                             ->whereIn('status', ['pending', 'unpaid', 'partial', 'draft']);
                      });
                });
            }
        }

        if ($this->search) {
            $query->where(function($q) {
                $q->where('invoice_number', 'like', '%' . $this->search . '%')
                  ->orWhereHas('customer', function($cq) {
                      $cq->withoutGlobalScopes()->where(function($sq) {
                          $sq->where('name', 'like', '%' . $this->search . '%')
                            ->orWhere('code', 'like', '%' . $this->search . '%')
                            ->orWhere('phone', 'like', '%' . $this->search . '%');
                      });
                  });
            });
        }

        if (!empty($this->filters['tahun'])) {
            $query->whereYear('issue_date', $this->filters['tahun']);
        }
        if (!empty($this->filters['bulan'])) {
            $query->whereMonth('issue_date', $this->filters['bulan']);
        }

        if (!empty($this->filters['service_type']) && $this->filters['service_type'] !== 'all') {
            $type = $this->filters['service_type'];
            $query->whereHas('customer.customerServices.serviceProfile', function($q) use ($type) {
                $q->where('service_type', $type);
            });
        }

        return $query;
    }

    
    public function openPaymentModal($id)
    {
        $invoice = Invoice::withoutGlobalScopes()
            ->with(['customer' => fn($q) => $q->withoutGlobalScopes()])
            ->find($id);
        if (!$invoice) {
            session()->flash('error', "Invoice #{$id} tidak ditemukan.");
            return;
        }
        $this->authorize('update', $invoice);
        
        $this->paymentInvoiceId = $invoice->id;
        $this->paymentInvoiceTotal = max(0, (float) $invoice->total_amount - (float) $invoice->paid_amount);
        $this->paymentAmount = $this->paymentInvoiceTotal;
        $this->paymentMethod = 'cash';
        $this->paymentReference = 'MANUAL-' . now()->format('YmdHi');
        
        $this->showPaymentModal = true;
    }

    public function closePaymentModal()
    {
        $this->showPaymentModal = false;
        $this->reset(['paymentInvoiceId', 'paymentAmount', 'paymentMethod', 'paymentReference', 'paymentInvoiceTotal']);
    }

    public function bulkPaymentModal()
    {
        if (empty($this->selected)) return;
        
        $invoices = $this->buildScopedQuery()
            ->whereIn('invoices.id', array_map('intval', $this->selected))
            ->whereIn('status', ['unpaid', 'pending', 'partial', 'overdue'])
            ->get();
            
        if ($invoices->isEmpty()) {
            session()->flash('warning', 'Tidak ada tagihan yang bisa dibayar pada pilihan Anda.');
            return;
        }

        $this->paymentInvoiceId = null; // null indicates bulk payment
        $this->paymentInvoiceTotal = $invoices->sum(fn($i) => $i->total_amount - $i->paid_amount);
        $this->paymentAmount = $this->paymentInvoiceTotal;
        $this->paymentMethod = 'cash';
        $this->paymentReference = 'BULK-MANUAL-' . now()->format('YmdHi');
        
        $this->showPaymentModal = true;
    }

    public function submitPayment()
    {
        if ($this->isSubmittingPayment) {
            return;
        }

        $this->validate([
            'paymentAmount' => 'required|numeric|min:1',
            'paymentMethod' => 'required|string',
        ]);

        $this->isSubmittingPayment = true;

        try {
            $paymentService = app(\App\Services\Billing\PaymentService::class);
            
            if ($this->paymentInvoiceId) {
                // Single Payment
                $invoice = Invoice::withoutGlobalScopes()
                    ->with(['customer' => fn($q) => $q->withoutGlobalScopes()])
                    ->find($this->paymentInvoiceId);
                if (!$invoice) {
                    session()->flash('error', "Invoice #{$this->paymentInvoiceId} tidak ditemukan.");
                    $this->closePaymentModal();
                    return;
                }
                $this->authorize('update', $invoice);
                if ($invoice->status === 'paid') {
                    session()->flash('warning', "Invoice {$invoice->invoice_number} sudah lunas sebelumnya.");
                    $this->lastPaidInvoiceId = $invoice->id;
                    $this->lastPaidInvoiceNumber = $invoice->invoice_number;
                    $this->closePaymentModal();
                    return;
                }
                
                $paymentService->createPayment(
                    customerId: $invoice->customer_id,
                    amount: $this->paymentAmount,
                    userId: auth()->id(),
                    invoiceIds: [$invoice->id],
                    method: $this->paymentMethod,
                    status: 'success',
                    referenceNumber: $this->paymentReference ?: null,
                    gateway: 'manual'
                );

                $this->lastPaidInvoiceId = $invoice->id;
                $this->lastPaidInvoiceNumber = $invoice->invoice_number;
                $this->closePaymentModal();
                session()->flash('success', "Pembayaran {$invoice->invoice_number} berhasil dicatat (LUNAS)!");
                return;
            } else {
                // Bulk Payment
                $invoices = $this->buildScopedQuery()
                    ->whereIn('invoices.id', array_map('intval', $this->selected))
                    ->whereIn('status', ['unpaid', 'pending', 'partial', 'overdue'])
                    ->get();
                foreach ($invoices as $bulkInv) {
                    $this->authorize('update', $bulkInv);
                }
                
                if ($invoices->isEmpty()) {
                    session()->flash('warning', 'Tidak ada tagihan yang bisa dibayar.');
                    $this->closePaymentModal();
                    return;
                }

                // Group by customer_id because createPayment requires a single customer_id
                $groupedInvoices = $invoices->groupBy('customer_id');
                
                // If paymentAmount is exactly the total, we distribute exactly.
                // If it's less/more, we might need to handle it. For simplicity, bulk payments usually assume full payment.
                if ($this->paymentAmount < $this->paymentInvoiceTotal) {
                    session()->flash('error', 'Pembayaran bulk harus lunas sepenuhnya. (Nominal tidak sesuai)');
                    return;
                }
                
                DB::beginTransaction();
                foreach ($groupedInvoices as $customerId => $customerInvoices) {
                    $totalForCustomer = $customerInvoices->sum(fn($i) => $i->total_amount - $i->paid_amount);
                    
                    $paymentService->createPayment(
                        customerId: $customerId,
                        amount: $totalForCustomer,
                        userId: auth()->id(),
                        invoiceIds: $customerInvoices->pluck('id')->toArray(),
                        method: $this->paymentMethod,
                        status: 'success',
                        referenceNumber: $this->paymentReference ?: null,
                        gateway: 'manual'
                    );
                }
                DB::commit();

                $this->selected = [];
                $this->selectAll = false;
                $this->closePaymentModal();
                session()->flash('success', 'Pembayaran massal (' . $invoices->count() . ' tagihan) berhasil dicatat!');
            }
        } catch (\Exception $e) {
            if (isset($groupedInvoices)) {
                DB::rollBack();
            }
            session()->flash('error', 'Gagal mencatat pembayaran: ' . $e->getMessage());
            $this->closePaymentModal();
        } finally {
            $this->isSubmittingPayment = false;
        }
    }

    public function delete($id)
    {
        $invoice = Invoice::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])->findOrFail($id);
        $this->authorize('delete', $invoice);

        if (in_array($invoice->status, ['paid', 'partial'], true)) {
            session()->flash('error', 'Tidak dapat menghapus invoice yang sudah dibayar (Lunas/Sebagian).');
            return;
        }

        $invoice->delete();
        $this->selected = array_values(array_diff($this->selected, [(string) $id]));
        $this->selectAll = false;
        session()->flash('success', 'Invoice ' . $invoice->invoice_number . ' berhasil dihapus!');
    }

    public function sendWhatsApp($id)
    {
        $invoice = Invoice::findOrFail($id);
        $this->authorize('view', $invoice);

        try {
            app(\App\Services\Notifications\WhatsApp\WhatsAppNotificationService::class)->notifyInvoiceCreated($invoice);
            session()->flash('success', 'Tagihan berhasil dikirim ke WhatsApp pelanggan!');
        } catch (\Exception $e) {
            session()->flash('error', 'Gagal mengirim WhatsApp: ' . $e->getMessage());
        }
    }

    public function bulkDelete()
    {
        if (empty($this->selected)) return;

        $scopedIds = $this->buildScopedQuery()
            ->whereIn('invoices.id', array_values(array_map('intval', $this->selected)))
            ->pluck('invoices.id')
            ->map(fn($id) => (string) $id)
            ->toArray();

        $count = 0;
        $skippedPaid = 0;
        $invoices = Invoice::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
            ->whereIn('id', array_map('intval', $scopedIds))
            ->get();
        foreach ($invoices as $invoice) {
            try {
                $this->authorize('delete', $invoice);
            } catch (\Throwable $e) {
                continue;
            }
            if (in_array($invoice->status, ['paid', 'partial'], true)) {
                $skippedPaid++;
                continue;
            }
            $invoice->delete();
            $count++;
        }

        $this->selected = [];
        $this->selectAll = false;

        if ($skippedPaid > 0) {
            session()->flash('warning', "$count invoice dihapus. $skippedPaid invoice dibayar dilewati.");
        } elseif ($count > 0) {
            session()->flash('success', "$count Invoice berhasil dihapus!");
        } else {
            session()->flash('error', "Gagal menghapus invoice. Pastikan Anda memiliki hak akses dan invoice belum dibayar.");
        }
    }

    public function updatedSelectAll($value)
    {
        if ($value) {
            $this->selected = $this->buildScopedQuery()
                ->orderBy($this->sortField, $this->sortDirection)
                ->limit(min(5000, max(500, (int) $this->perPage * 10)))
                ->pluck('id')
                ->map(fn($id) => (string) $id)
                ->toArray();
        } else {
            $this->selected = [];
        }
    }

    public function export()
    {
        $this->authorize('export', Invoice::class);

        $invoices = $this->buildScopedQuery()
            ->orderBy($this->sortField, $this->sortDirection)
            ->get();

        $filename = 'data-tagihan-' . now()->format('YmdHis') . '.xlsx';

        return response()->streamDownload(function () use ($invoices) {
            echo \Maatwebsite\Excel\Facades\Excel::raw(
                new \App\Exports\InvoiceExport($invoices, $this->isReseller),
                \Maatwebsite\Excel\Excel::XLSX
            );
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function render()
    {
        // sync activeTab from filters
        if (isset($this->filters['status'])) {
            $this->activeTab = empty($this->filters['status']) ? 'all' : $this->filters['status'];
        }

        $query = $this->buildScopedQuery();

        $invoices = (clone $query)
            ->orderBy($this->sortField, $this->sortDirection)
            ->paginate($this->perPage);

        $today = Carbon::today()->toDateString();
        $statsQuery = $this->buildScopedQuery(true);

        $agg = (clone $statsQuery)
            ->selectRaw("COUNT(*) as total")
            ->selectRaw("COALESCE(SUM(total_amount), 0) as total_amount")
            ->selectRaw("COALESCE(SUM(paid_amount), 0) as paid_amount")
            ->selectRaw("SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid")
            ->selectRaw("SUM(CASE WHEN status IN ('pending','unpaid','partial','draft','overdue') THEN 1 ELSE 0 END) as pending")
            ->selectRaw("SUM(CASE WHEN status = 'overdue' OR (date(due_date) < ? AND status IN ('pending','unpaid','partial','draft')) THEN 1 ELSE 0 END) as overdue_count", [$today])
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('pending','unpaid','partial','draft','overdue') THEN (total_amount - paid_amount) ELSE 0 END), 0) as outstanding")
            ->first();

        $stats = [
            'total' => (int) ($agg->total ?? 0),
            'total_amount' => (float) ($agg->total_amount ?? 0),
            'paid' => (int) ($agg->paid ?? 0),
            'pending' => (int) ($agg->pending ?? 0),
            'overdue' => (int) ($agg->overdue_count ?? 0),
            'outstanding' => (float) ($agg->outstanding ?? 0),
            'paid_amount' => (float) ($agg->paid_amount ?? 0),
            'pokok' => (float) ($agg->total_amount ?? 0),
            'fee' => 0,
        ];

        $userQueryService = app(\App\Services\Auth\UserQueryService::class);
        $resellers = $userQueryService->getResellers();

        return view('livewire.billing.invoice.index', compact('invoices', 'stats', 'resellers'));
    }
}


