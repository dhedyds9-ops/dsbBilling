<?php

namespace App\Livewire\Keuangan\BukuKomisiSales;

use App\Enums\UserRole;
use App\Livewire\AdminComponent;
use App\Models\User;
use App\Services\Keuangan\SalesCommissionLedgerService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;

class Index extends AdminComponent
{
    public string $activeModule = 'keuangan';
    public string $activePage = 'buku-komisi-sales';

    public string $search = '';

    // Panel detail
    public ?int $detailSalesId = null;
    public string $detailStatus = 'all';

    // Modal pencairan
    public bool $showPayoutModal = false;
    public ?int $payoutSalesId = null;
    public float $payoutAmount = 0;
    public string $payoutMethod = 'cash';
    public string $payoutDate = '';
    public string $payoutNotes = '';

    protected SalesCommissionLedgerService $ledger;

    public function boot(SalesCommissionLedgerService $ledger): void
    {
        $this->ledger = $ledger;
    }

    public function mount(): void
    {
        parent::mount();

        $user = Auth::user();
        if (!$user) {
            abort(403);
        }

        $allowed = $user->hasAnyRole([UserRole::Administrator->value, UserRole::Manager->value, 'superadmin'])
            || $user->hasPermission('finance.report')
            || $user->hasPermission('finance.view');
        if (!$allowed) {
            abort(403, 'Anda tidak memiliki akses ke Buku Komisi Sales.');
        }

        $this->payoutDate = now()->toDateString();
        $this->breadcrumbs = [
            ['label' => 'Data Keuangan', 'url' => '#'],
            ['label' => 'Buku Komisi Sales', 'url' => ''],
        ];
    }

    #[Computed]
    public function salesSummary()
    {
        return $this->ledger->getSalesSummary($this->search);
    }

    #[Computed]
    public function totals(): array
    {
        return $this->ledger->getTotals();
    }

    #[Computed]
    public function selectedSales(): ?User
    {
        return $this->detailSalesId ? User::find($this->detailSalesId) : null;
    }

    #[Computed]
    public function selectedEntries()
    {
        if (!$this->detailSalesId) {
            return collect();
        }
        return $this->ledger->getEntries($this->detailSalesId, $this->detailStatus);
    }

    #[Computed]
    public function payouts()
    {
        return $this->ledger->getPayouts();
    }

    public function openDetail(int $salesId): void
    {
        $this->detailSalesId = $salesId;
        $this->detailStatus = 'all';
        unset($this->selectedSales, $this->selectedEntries);
    }

    public function closeDetail(): void
    {
        $this->detailSalesId = null;
        unset($this->selectedSales, $this->selectedEntries);
    }

    public function updatedDetailStatus(): void
    {
        unset($this->selectedEntries);
    }

    public function openPayout(int $salesId): void
    {
        $summary = $this->salesSummary->firstWhere('sales_id', $salesId);
        $this->payoutSalesId = $salesId;
        $this->payoutAmount = (float) ($summary['unpaid_total'] ?? 0);
        $this->payoutMethod = 'cash';
        $this->payoutDate = now()->toDateString();
        $this->payoutNotes = '';
        $this->showPayoutModal = true;
    }

    public function closePayout(): void
    {
        $this->showPayoutModal = false;
        $this->payoutSalesId = null;
        $this->resetValidation();
    }

    public function confirmPayout(): void
    {
        if (!$this->payoutSalesId) {
            return;
        }

        try {
            $payout = $this->ledger->payOut($this->payoutSalesId, [
                'payout_date' => $this->payoutDate,
                'method' => $this->payoutMethod,
                'notes' => $this->payoutNotes,
            ], (int) Auth::id());
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->addError('payout', collect($e->errors())->flatten()->first());
            return;
        }

        session()->flash('success', 'Pencairan ' . $payout->code . ' sebesar Rp ' . number_format((float) $payout->total_amount, 0, ',', '.') . ' berhasil dicatat.');
        $this->closePayout();
        $this->refreshLedger();
    }

    public function voidPayout(int $payoutId): void
    {
        if ($this->ledger->voidPayout($payoutId)) {
            session()->flash('success', 'Pencairan berhasil dibatalkan; entri komisi kembali menjadi belum dibayar.');
        } else {
            session()->flash('error', 'Pencairan tidak ditemukan.');
        }
        $this->refreshLedger();
    }

    public function sync(): void
    {
        $created = $this->ledger->reconcile(null, null, (int) Auth::id());
        session()->flash('success', $created > 0
            ? $created . ' entri komisi baru berhasil disinkronkan dari invoice lunas.'
            : 'Tidak ada entri komisi baru; semua invoice lunas sudah tercatat.');
        $this->refreshLedger();
    }

    protected function refreshLedger(): void
    {
        unset($this->salesSummary, $this->totals, $this->payouts, $this->selectedEntries, $this->selectedSales);
    }

    public function render()
    {
        return view('livewire.keuangan.buku-komisi-sales.index');
    }
}
