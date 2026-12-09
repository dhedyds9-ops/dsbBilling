<?php

namespace App\Livewire\Keuangan\BagiHasilReseller;

use App\Enums\UserRole;
use App\Livewire\AdminComponent;
use App\Models\Keuangan\ResellerSharingPeriod;
use App\Services\Keuangan\ResellerProfitSharingService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Index extends AdminComponent
{
    public string $activeModule = 'keuangan';
    public string $activePage = 'bagi-hasil-reseller';
    public string $activeTab = 'calculator';

    // Active period date filter & lock metadata
    public string $startDate = '';
    public string $endDate = '';
    public string $periodTitle = '';
    public string $periodNotes = '';

    // Manual shared expense inline form
    public string $expCategory = '';
    public string $expDate = '';
    public $expAmount = '';
    public string $expNotes = '';

    // History modal / detail view
    public ?int $viewingPeriodId = null;

    // Module configuration state
    public bool $cfgEnabled = false;
    public string $cfgResellerPortalVisibility = 'self_only';
    public int $cfgCutoffStartDay = 26;
    public int $cfgCutoffEndDay = 25;
    public string $cfgAllocationMode = 'proportional';
    public string $cfgRevenueBasis = 'net_setoran';
    public string $cfgExpenseSource = 'manual_and_approved';
    public string $cfgRoundingMode = 'largest_remainder';
    public array $cfgParticipantIds = [];
    public array $cfgCustomPercents = [];
    public array $cfgDeductionRules = [];

    protected ResellerProfitSharingService $sharingService;

    public function boot(ResellerProfitSharingService $sharingService): void
    {
        $this->sharingService = $sharingService;
    }

    public function mount(): void
    {
        parent::mount();

        $user = Auth::user();
        if (!$user) {
            abort(403);
        }

        if ($this->isReseller) {
            $resellerId = $this->effectiveResellerId;
            if (!$resellerId || !$this->sharingService->isVisibleToReseller($resellerId)) {
                abort(403, 'Modul Bagi Hasil Reseller belum dibuka untuk Portal Reseller.');
            }
            $this->activeModule = 'reseller-portal';
            $this->activePage = 'reports.bagi-hasil';
            $this->breadcrumbs = [
                ['label' => 'Portal Reseller', 'url' => route('reseller-portal.dashboard')],
                ['label' => 'Data Keuangan', 'url' => '#'],
                ['label' => 'Bagi Hasil Reseller', 'url' => ''],
            ];
        } else {
            if (!$user->hasAnyRole([UserRole::Administrator->value, UserRole::Manager->value, 'superadmin'])
                && !$user->hasPermission('finance.report')
                && !$user->hasPermission('finance.view')) {
                abort(403, 'Anda tidak memiliki akses ke modul Bagi Hasil Reseller.');
            }
            $this->activeModule = request()->routeIs('reseller-portal.*') ? 'reseller-portal' : 'keuangan';
            $this->activePage = request()->routeIs('reseller-portal.*') ? 'reports.bagi-hasil' : 'bagi-hasil-reseller';
            $this->breadcrumbs = [
                ['label' => 'Data Keuangan', 'url' => '#'],
                ['label' => 'Bagi Hasil Reseller', 'url' => ''],
            ];
        }

        $this->loadConfigFromService();

        [$defaultStart, $defaultEnd] = $this->sharingService->resolveDefaultPeriodRange();
        $this->startDate = $defaultStart;
        $this->endDate = $defaultEnd;
        $this->expDate = $defaultEnd;
        $this->periodTitle = $this->formatPeriodLabel($defaultStart, $defaultEnd);
    }

    protected function canManageSettings(): bool
    {
        if ($this->isReseller) {
            return false;
        }
        $user = Auth::user();
        if (!$user) {
            return false;
        }
        return $user->hasAnyRole([UserRole::Administrator->value, UserRole::Manager->value, 'superadmin'])
            || $user->hasPermission('settings.edit')
            || $user->hasPermission('finance.settlement');
    }

    protected function loadConfigFromService(): void
    {
        $settings = $this->sharingService->getSettings();
        $this->cfgEnabled = (bool) $settings['enabled'];
        $this->cfgResellerPortalVisibility = (string) ($settings['reseller_portal_visibility'] ?? 'self_only');
        $this->cfgCutoffStartDay = (int) $settings['cutoff_start_day'];
        $this->cfgCutoffEndDay = (int) $settings['cutoff_end_day'];
        $this->cfgAllocationMode = (string) $settings['allocation_mode'];
        $this->cfgRevenueBasis = (string) $settings['revenue_basis'];
        $this->cfgExpenseSource = (string) $settings['expense_source'];
        $this->cfgRoundingMode = (string) $settings['rounding_mode'];
        $this->cfgParticipantIds = array_map('intval', (array) $settings['participant_ids']);
        $this->cfgDeductionRules = array_values((array) $settings['deduction_rules']);

        $eligible = $this->sharingService->getEligibleResellers();
        $savedPercents = (array) $settings['custom_percents'];
        $percents = [];
        foreach ($eligible as $reseller) {
            $percents[(string) $reseller->id] = isset($savedPercents[(string) $reseller->id])
                ? (float) $savedPercents[(string) $reseller->id]
                : 0.0;
        }
        $this->cfgCustomPercents = $percents;
    }

    protected function formatPeriodLabel(string $start, string $end): string
    {
        try {
            return 'Periode ' . Carbon::parse($start)->translatedFormat('d M Y') . ' - ' . Carbon::parse($end)->translatedFormat('d M Y');
        } catch (\Throwable $e) {
            return 'Periode ' . $start . ' - ' . $end;
        }
    }

    public function updatedStartDate(): void
    {
        if ($this->startDate && $this->endDate) {
            $this->periodTitle = $this->formatPeriodLabel($this->startDate, $this->endDate);
        }
    }

    public function updatedEndDate(): void
    {
        if ($this->startDate && $this->endDate) {
            $this->periodTitle = $this->formatPeriodLabel($this->startDate, $this->endDate);
            $this->expDate = $this->endDate;
        }
    }

    public function setActiveTab(string $tab): void
    {
        $allowed = $this->canManageSettings() ? ['calculator', 'history', 'settings'] : ['calculator', 'history'];
        if (in_array($tab, $allowed, true)) {
            $this->activeTab = $tab;
        }
    }

    public function applyDefaultCutoff(): void
    {
        [$defaultStart, $defaultEnd] = $this->sharingService->resolveDefaultPeriodRange();
        $this->startDate = $defaultStart;
        $this->endDate = $defaultEnd;
        $this->expDate = $defaultEnd;
        $this->periodTitle = $this->formatPeriodLabel($defaultStart, $defaultEnd);
    }

    public function enableModule(): void
    {
        if (!$this->canManageSettings()) {
            abort(403);
        }
        $this->cfgEnabled = true;
        $this->saveConfiguration(false);
        $this->dispatch('notify', type: 'success', message: 'Modul Bagi Hasil Reseller diaktifkan.');
    }

    public function addManualExpense(): void
    {
        if (!$this->canManageSettings()) {
            abort(403);
        }

        $this->validate([
            'expCategory' => 'required|string|max:120',
            'expDate' => 'nullable|date',
            'expAmount' => 'required|numeric|min:0',
            'expNotes' => 'nullable|string|max:255',
        ], [
            'expCategory.required' => 'Kategori pengeluaran wajib diisi.',
            'expAmount.required' => 'Jumlah pengeluaran wajib diisi.',
            'expAmount.min' => 'Jumlah tidak boleh negatif.',
        ]);

        $this->sharingService->addManualExpense($this->startDate, $this->endDate, [
            'category' => $this->expCategory,
            'expense_date' => $this->expDate ?: $this->endDate,
            'amount' => $this->expAmount,
            'notes' => $this->expNotes,
        ], (int) Auth::id());

        $this->reset(['expCategory', 'expAmount', 'expNotes']);
        $this->expDate = $this->endDate;
        unset($this->calculation);
        $this->dispatch('notify', type: 'success', message: 'Item pengeluaran ditambahkan.');
    }

    public function removeManualExpense(int $expenseId): void
    {
        if (!$this->canManageSettings()) {
            abort(403);
        }
        $this->sharingService->deleteManualExpense($expenseId);
        unset($this->calculation);
        $this->dispatch('notify', type: 'success', message: 'Item pengeluaran dihapus.');
    }

    public function addDeductionRule(): void
    {
        if (!$this->canManageSettings()) {
            abort(403);
        }
        $this->cfgDeductionRules[] = [
            'name' => '',
            'percent' => 0,
            'active' => true,
        ];
    }

    public function removeDeductionRule(int $index): void
    {
        if (!$this->canManageSettings()) {
            abort(403);
        }
        unset($this->cfgDeductionRules[$index]);
        $this->cfgDeductionRules = array_values($this->cfgDeductionRules);
    }

    public function saveConfiguration(bool $notify = true): void
    {
        if (!$this->canManageSettings()) {
            abort(403);
        }

        $this->validate([
            'cfgResellerPortalVisibility' => 'required|in:hidden,self_only,transparent',
            'cfgCutoffStartDay' => 'required|integer|min:1|max:31',
            'cfgCutoffEndDay' => 'required|integer|min:1|max:31',
            'cfgAllocationMode' => 'required|in:proportional,custom_percent',
            'cfgRevenueBasis' => 'required|in:net_setoran,gross',
            'cfgExpenseSource' => 'required|in:manual_and_approved,manual_only,approved_only',
            'cfgRoundingMode' => 'required|in:largest_remainder,standard_round',
        ]);

        $this->sharingService->saveSettings([
            'enabled' => $this->cfgEnabled,
            'reseller_portal_visibility' => $this->cfgResellerPortalVisibility,
            'cutoff_start_day' => $this->cfgCutoffStartDay,
            'cutoff_end_day' => $this->cfgCutoffEndDay,
            'allocation_mode' => $this->cfgAllocationMode,
            'revenue_basis' => $this->cfgRevenueBasis,
            'expense_source' => $this->cfgExpenseSource,
            'rounding_mode' => $this->cfgRoundingMode,
            'participant_ids' => $this->cfgParticipantIds,
            'custom_percents' => $this->cfgCustomPercents,
            'deduction_rules' => $this->cfgDeductionRules,
        ]);

        $this->loadConfigFromService();
        unset($this->calculation);

        if ($notify) {
            $this->dispatch('notify', type: 'success', message: 'Pengaturan modul Bagi Hasil Reseller berhasil disimpan.');
        }
    }

    public function lockCurrentPeriod(): void
    {
        if (!$this->canManageSettings()) {
            abort(403);
        }

        $this->validate([
            'startDate' => 'required|date',
            'endDate' => 'required|date|after_or_equal:startDate',
            'periodTitle' => 'required|string|max:160',
        ]);

        $period = $this->sharingService->lockPeriod(
            $this->startDate,
            $this->endDate,
            $this->periodTitle,
            (int) Auth::id(),
            $this->periodNotes ?: null
        );

        $this->viewingPeriodId = $period->id;
        $this->activeTab = 'history';
        unset($this->savedPeriods, $this->viewedPeriod);
        $this->dispatch('notify', type: 'success', message: 'Snapshot perhitungan berhasil dikunci & disimpan ke Riwayat.');
    }

    public function viewSavedPeriod(int $periodId): void
    {
        $this->viewingPeriodId = $periodId;
        unset($this->viewedPeriod);
    }

    public function closeSavedPeriod(): void
    {
        $this->viewingPeriodId = null;
        unset($this->viewedPeriod);
    }

    public function deleteSavedPeriod(int $periodId): void
    {
        if (!$this->canManageSettings()) {
            abort(403);
        }
        $period = ResellerSharingPeriod::find($periodId);
        if ($period) {
            $period->delete();
        }
        if ($this->viewingPeriodId === $periodId) {
            $this->viewingPeriodId = null;
        }
        unset($this->savedPeriods, $this->viewedPeriod);
        $this->dispatch('notify', type: 'success', message: 'Arsip periode berhasil dihapus.');
    }

    public function exportCsv(): StreamedResponse
    {
        $calc = $this->calculation;
        $filename = 'bagi-hasil-reseller-' . $this->startDate . '-sd-' . $this->endDate . '.csv';

        return response()->streamDownload(function () use ($calc) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM for clean Excel opening
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, ['DATA PENDAPATAN DAN PENGELUARAN RESELLER']);
            fputcsv($out, ['Periode', $this->startDate . ' s/d ' . $this->endDate]);
            fputcsv($out, ['Basis Nilai', $calc['settings']['revenue_basis'] === 'gross' ? 'Gross Omzet' : 'Net Setoran Setelah Komisi Reseller']);
            fputcsv($out, []);

            fputcsv($out, ['PENDAPATAN (+) MEMBER & PPPoE DAN VOUCHER']);
            fputcsv($out, ['No', 'Nama Reseller', 'Member & PPPoE', 'Voucher', 'Jumlah Pendapatan']);
            foreach ($calc['rows'] as $i => $row) {
                fputcsv($out, [
                    $i + 1,
                    $row['reseller_name'],
                    $row['member_revenue'],
                    $row['voucher_revenue'],
                    $row['total_revenue'],
                ]);
            }
            fputcsv($out, ['', 'TOTAL', $calc['totals']['member_revenue'], $calc['totals']['voucher_revenue'], $calc['totals']['total_revenue']]);
            fputcsv($out, []);

            fputcsv($out, ['PEMBAGIAN PERSEN (%) & BEBAN PENGELUARAN']);
            fputcsv($out, ['No', 'Nama Reseller', 'Pendapatan', 'Persen (%)', 'Beban Pengeluaran']);
            foreach ($calc['rows'] as $i => $row) {
                fputcsv($out, [
                    $i + 1,
                    $row['reseller_name'],
                    $row['total_revenue'],
                    number_format((float) $row['share_percent'], 2, '.', ''),
                    $row['expense_share'],
                ]);
            }
            fputcsv($out, ['', 'TOTAL', $calc['totals']['total_revenue'], number_format((float) $calc['totals']['total_share_percent'], 2, '.', ''), $calc['totals']['total_expense_distributed']]);
            fputcsv($out, []);

            fputcsv($out, ['PENGELUARAN (-) PER PERIODE']);
            fputcsv($out, ['No', 'Kategori', 'Tanggal', 'Jumlah', 'Keterangan']);
            foreach ($calc['expenses'] as $i => $exp) {
                fputcsv($out, [
                    $i + 1,
                    $exp['category'],
                    $exp['expense_date'] ?? '-',
                    $exp['amount'],
                    $exp['notes'] ?? '',
                ]);
            }
            fputcsv($out, ['', 'TOTAL PENGELUARAN', '', $calc['totals']['total_expense'], '']);
            fputcsv($out, []);

            fputcsv($out, ['SUB TOTAL PENDAPATAN DAN PENGELUARAN']);
            fputcsv($out, ['No', 'Nama Reseller', 'Pendapatan', 'Pengeluaran', 'Sisa Bersih']);
            foreach ($calc['rows'] as $i => $row) {
                fputcsv($out, [
                    $i + 1,
                    $row['reseller_name'],
                    $row['total_revenue'],
                    $row['expense_share'],
                    $row['net_amount'],
                ]);
            }
            fputcsv($out, ['', 'TOTAL', $calc['totals']['total_revenue'], $calc['totals']['total_expense_distributed'], $calc['totals']['total_net']]);

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    #[Computed]
    public function isReseller(): bool
    {
        $user = Auth::user();
        if (!$user) {
            return false;
        }
        if ($user->hasAnyRole([UserRole::Administrator->value, UserRole::Manager->value, 'superadmin'])) {
            return false;
        }
        return $user->hasRole(UserRole::Reseller->value) || !empty($user->getEffectiveResellerId());
    }

    #[Computed]
    public function effectiveResellerId(): ?int
    {
        $user = Auth::user();
        if (!$user) {
            return null;
        }
        if ($user->hasAnyRole([UserRole::Administrator->value, UserRole::Manager->value, 'superadmin'])) {
            return null;
        }
        return $user->getEffectiveResellerId() ?? ($user->hasRole(UserRole::Reseller->value) ? (int) $user->id : null);
    }

    #[Computed]
    public function portalVisibility(): string
    {
        return $this->isReseller ? $this->sharingService->getResellerPortalVisibility() : 'admin';
    }

    #[Computed]
    public function isModuleEnabled(): bool
    {
        return $this->sharingService->isEnabled();
    }

    #[Computed]
    public function isManager(): bool
    {
        return $this->canManageSettings();
    }

    #[Computed]
    public function eligibleResellers()
    {
        return $this->sharingService->getEligibleResellers();
    }

    #[Computed]
    public function calculation(): array
    {
        if (!$this->startDate || !$this->endDate) {
            [$s, $e] = $this->sharingService->resolveDefaultPeriodRange();
            $this->startDate = $s;
            $this->endDate = $e;
        }

        $calc = $this->sharingService->calculate($this->startDate, $this->endDate);

        if ($this->isReseller && $this->effectiveResellerId) {
            return $this->sharingService->scopeCalculationForReseller($calc, $this->effectiveResellerId);
        }

        return $calc;
    }

    #[Computed]
    public function savedPeriods()
    {
        $query = ResellerSharingPeriod::with(['lockedBy'])
            ->latest('end_date')
            ->latest('id');

        if ($this->isReseller && $this->effectiveResellerId) {
            $resellerId = $this->effectiveResellerId;
            $query->where('status', 'locked')
                ->whereHas('lines', fn ($q) => $q->where('reseller_id', $resellerId));
        }

        return $query->limit(50)->get();
    }

    #[Computed]
    public function viewedPeriod(): ?ResellerSharingPeriod
    {
        if (!$this->viewingPeriodId) {
            return null;
        }

        $period = ResellerSharingPeriod::with(['lines', 'expenses', 'lockedBy'])->find($this->viewingPeriodId);
        if (!$period) {
            return null;
        }

        if ($this->isReseller && $this->effectiveResellerId) {
            $resellerId = $this->effectiveResellerId;
            if ($period->status !== 'locked' || !$period->lines->contains('reseller_id', $resellerId)) {
                return null;
            }
            if ($this->portalVisibility === 'self_only') {
                $ownLine = $period->lines->where('reseller_id', $resellerId)->values();
                $period->setRelation('lines', $ownLine);
            }
        }

        return $period;
    }

    public function render()
    {
        return view('livewire.keuangan.bagi-hasil-reseller.index');
    }
}
