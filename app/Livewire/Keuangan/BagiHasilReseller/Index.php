<?php

namespace App\Livewire\Keuangan\BagiHasilReseller;

use App\Enums\UserRole;
use App\Exports\BagiHasilResellerExport;
use App\Livewire\AdminComponent;
use App\Models\Keuangan\ResellerSharingPeriod;
use App\Services\Keuangan\ResellerProfitSharingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Maatwebsite\Excel\Facades\Excel;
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
    public string $expRole = 'general';
    public string $expDate = '';
    public $expAmount = '';
    public string $expNotes = '';

    // Manual management expense inline form (Gaji, BPS, Server, Kas Bulanan, dll)
    public string $mgPos = 'payroll';
    public string $mgCategory = '';
    public string $mgDate = '';
    public $mgAmount = '';
    public string $mgNotes = '';

    // Kas Bulanan manual ledger form
    public string $mcEntryType = 'expense';
    public string $mcEntryDate = '';
    public string $mcPeriodLabel = '';
    public string $mcDescription = '';
    public $mcAmount = '';

    // Pendapatan Kantor manual ledger form
    public string $ofEntryType = 'expense';
    public string $ofEntryDate = '';
    public string $ofPeriodLabel = '';
    public string $ofDescription = '';
    public $ofAmount = '';

    // History modal / detail view
    public ?int $viewingPeriodId = null;

    // Module configuration state
    public bool $cfgEnabled = false;
    public string $cfgResellerPortalVisibility = 'self_only';
    public int $cfgCutoffStartDay = 26;
    public int $cfgCutoffEndDay = 25;
    public int $cfgExpenseGraceDays = 5;
    public string $cfgAllocationMode = 'proportional';
    public string $cfgRevenueBasis = 'net_setoran';
    public string $cfgExpenseSource = 'manual_and_approved';
    public bool $cfgIncludePayrollExpenses = false;
    public string $cfgRoundingMode = 'largest_remainder';
    public array $cfgParticipantIds = [];
    public bool $cfgIncludeOfficeRow = false;
    public string $cfgOfficeLabel = 'KANTOR';
    public bool $cfgOfficeIncludeUnassigned = true;
    public array $cfgOfficeUserIds = [];
    public bool $cfgShowMonthlyCashToReseller = false;
    public bool $cfgShowOfficeLedgerToReseller = false;
    public array $cfgCustomPercents = [];
    public array $cfgDeductionRules = [];
    public float $cfgManagementPercent = 10.0;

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
        $this->mgDate = $defaultEnd;
        $this->mcEntryDate = now()->toDateString();
        $this->ofEntryDate = now()->toDateString();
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
        $this->cfgExpenseGraceDays = (int) ($settings['expense_grace_days'] ?? 5);
        $this->cfgAllocationMode = (string) $settings['allocation_mode'];
        $this->cfgRevenueBasis = (string) $settings['revenue_basis'];
        $this->cfgExpenseSource = (string) $settings['expense_source'];
        $this->cfgIncludePayrollExpenses = (bool) ($settings['include_payroll_expenses'] ?? false);
        $this->cfgRoundingMode = (string) $settings['rounding_mode'];
        $this->cfgParticipantIds = array_map('intval', (array) $settings['participant_ids']);
        $this->cfgIncludeOfficeRow = (bool) ($settings['include_office_row'] ?? false);
        $this->cfgOfficeLabel = (string) ($settings['office_label'] ?? 'KANTOR');
        $this->cfgOfficeIncludeUnassigned = (bool) ($settings['office_include_unassigned'] ?? true);
        $this->cfgOfficeUserIds = array_map('intval', (array) ($settings['office_user_ids'] ?? []));
        $this->cfgShowMonthlyCashToReseller = (bool) ($settings['show_monthly_cash_to_reseller'] ?? false);
        $this->cfgShowOfficeLedgerToReseller = (bool) ($settings['show_office_ledger_to_reseller'] ?? false);
        $this->cfgDeductionRules = array_values((array) $settings['deduction_rules']);
        $this->cfgManagementPercent = (float) ($settings['management_percent'] ?? 10);

        $eligible = $this->sharingService->getEligibleResellers();
        $savedPercents = (array) $settings['custom_percents'];
        $percents = [];
        foreach ($eligible as $reseller) {
            $percents[(string) $reseller->id] = isset($savedPercents[(string) $reseller->id])
                ? (float) $savedPercents[(string) $reseller->id]
                : 0.0;
        }
        $percents['office'] = isset($savedPercents['office']) ? (float) $savedPercents['office'] : 0.0;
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
            $this->mgDate = $this->endDate;
        }
    }

    public function setActiveTab(string $tab): void
    {
        $allowed = ['calculator', 'history'];
        if ($this->canViewMonthlyCash || $this->canViewOfficeLedger) {
            $allowed[] = 'ledgers';
        }
        if ($this->canManageSettings()) {
            $allowed[] = 'settings';
        }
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
        $this->mgDate = $defaultEnd;
        $this->mcEntryDate = now()->toDateString();
        $this->ofEntryDate = now()->toDateString();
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
            'expRole' => 'required|in:general,isp,management',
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
            'expense_role' => $this->expRole,
            'expense_date' => $this->expDate ?: $this->endDate,
            'amount' => $this->expAmount,
            'notes' => $this->expNotes,
        ], (int) Auth::id());

        $this->reset(['expCategory', 'expAmount', 'expNotes']);
        $this->expRole = 'general';
        $this->expDate = $this->endDate;
        unset($this->calculation);
        $this->dispatch('notify', type: 'success', message: 'Item pengeluaran ditambahkan.');
    }

    public function addManagementExpense(): void
    {
        if (!$this->canManageSettings()) {
            abort(403);
        }

        $this->validate([
            'mgPos' => 'required|in:payroll,bps,server,kas_bulanan,management_other',
            'mgCategory' => 'required|string|max:120',
            'mgDate' => 'nullable|date',
            'mgAmount' => 'required|numeric|min:0',
            'mgNotes' => 'nullable|string|max:255',
        ], [
            'mgCategory.required' => 'Kategori pengeluaran manajemen wajib diisi.',
            'mgAmount.required' => 'Jumlah pengeluaran wajib diisi.',
            'mgAmount.min' => 'Jumlah tidak boleh negatif.',
        ]);

        $this->sharingService->addManualExpense($this->startDate, $this->endDate, [
            'category' => $this->mgCategory,
            'expense_role' => $this->mgPos,
            'expense_date' => $this->mgDate ?: $this->endDate,
            'amount' => $this->mgAmount,
            'notes' => $this->mgNotes,
        ], (int) Auth::id());

        $this->reset(['mgCategory', 'mgAmount', 'mgNotes']);
        $this->mgPos = 'payroll';
        $this->mgDate = $this->endDate;
        unset($this->calculation);
        $this->dispatch('notify', type: 'success', message: 'Pengeluaran Manajemen ditambahkan.');
    }

    public function addMonthlyCashEntry(): void
    {
        if (!$this->canManageSettings()) {
            abort(403);
        }

        $this->validate([
            'mcEntryType' => 'required|in:income,expense',
            'mcEntryDate' => 'required|date',
            'mcPeriodLabel' => 'nullable|string|max:80',
            'mcDescription' => 'required|string|max:200',
            'mcAmount' => 'required|numeric|min:1',
        ]);

        $this->sharingService->addLedgerEntry('monthly_cash', [
            'entry_type' => $this->mcEntryType,
            'entry_date' => $this->mcEntryDate,
            'period_label' => $this->mcPeriodLabel,
            'description' => $this->mcDescription,
            'amount' => $this->mcAmount,
        ], (int) Auth::id());

        $this->reset(['mcDescription', 'mcAmount', 'mcPeriodLabel']);
        unset($this->monthlyCashSummary);
        $this->dispatch('notify', type: 'success', message: 'Entri Kas Bulanan disimpan.');
    }

    public function removeMonthlyCashEntry(int $entryId): void
    {
        if (!$this->canManageSettings()) {
            abort(403);
        }
        $this->sharingService->deleteLedgerEntry($entryId);
        unset($this->monthlyCashSummary);
        $this->dispatch('notify', type: 'success', message: 'Entri Kas Bulanan dihapus.');
    }

    public function addOfficeLedgerEntry(): void
    {
        if (!$this->canManageSettings()) {
            abort(403);
        }

        $this->validate([
            'ofEntryType' => 'required|in:income,expense',
            'ofEntryDate' => 'required|date',
            'ofPeriodLabel' => 'nullable|string|max:80',
            'ofDescription' => 'required|string|max:200',
            'ofAmount' => 'required|numeric|min:1',
        ]);

        $this->sharingService->addLedgerEntry('office_income', [
            'entry_type' => $this->ofEntryType,
            'entry_date' => $this->ofEntryDate,
            'period_label' => $this->ofPeriodLabel,
            'description' => $this->ofDescription,
            'amount' => $this->ofAmount,
        ], (int) Auth::id());

        $this->reset(['ofDescription', 'ofAmount', 'ofPeriodLabel']);
        unset($this->officeLedgerSummary);
        $this->dispatch('notify', type: 'success', message: 'Entri Pendapatan Kantor disimpan.');
    }

    public function removeOfficeLedgerEntry(int $entryId): void
    {
        if (!$this->canManageSettings()) {
            abort(403);
        }
        $this->sharingService->deleteLedgerEntry($entryId);
        unset($this->officeLedgerSummary);
        $this->dispatch('notify', type: 'success', message: 'Entri Pendapatan Kantor dihapus.');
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
            'cfgExpenseGraceDays' => 'required|integer|min:0|max:31',
            'cfgAllocationMode' => 'required|in:proportional,custom_percent',
            'cfgRevenueBasis' => 'required|in:net_setoran,gross',
            'cfgExpenseSource' => 'required|in:manual_and_approved,manual_only,approved_only',
            'cfgRoundingMode' => 'required|in:largest_remainder,standard_round',
            'cfgOfficeLabel' => 'nullable|string|max:60',
            'cfgManagementPercent' => 'required|numeric|min:0|max:100',
        ]);

        $this->sharingService->saveSettings([
            'enabled' => $this->cfgEnabled,
            'reseller_portal_visibility' => $this->cfgResellerPortalVisibility,
            'cutoff_start_day' => $this->cfgCutoffStartDay,
            'cutoff_end_day' => $this->cfgCutoffEndDay,
            'expense_grace_days' => $this->cfgExpenseGraceDays,
            'allocation_mode' => $this->cfgAllocationMode,
            'revenue_basis' => $this->cfgRevenueBasis,
            'expense_source' => $this->cfgExpenseSource,
            'include_payroll_expenses' => $this->cfgIncludePayrollExpenses,
            'rounding_mode' => $this->cfgRoundingMode,
            'participant_ids' => $this->cfgParticipantIds,
            'include_office_row' => $this->cfgIncludeOfficeRow,
            'office_label' => $this->cfgOfficeLabel,
            'office_include_unassigned' => $this->cfgOfficeIncludeUnassigned,
            'office_user_ids' => $this->cfgOfficeUserIds,
            'show_monthly_cash_to_reseller' => $this->cfgShowMonthlyCashToReseller,
            'show_office_ledger_to_reseller' => $this->cfgShowOfficeLedgerToReseller,
            'custom_percents' => $this->cfgCustomPercents,
            'deduction_rules' => $this->cfgDeductionRules,
            'management_percent' => $this->cfgManagementPercent,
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
        unset($this->savedPeriods, $this->viewedPeriod, $this->monthlyCashSummary, $this->officeLedgerSummary, $this->calculation);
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
        $this->sharingService->deletePeriod($periodId);
        if ($this->viewingPeriodId === $periodId) {
            $this->viewingPeriodId = null;
        }
        unset($this->savedPeriods, $this->viewedPeriod, $this->monthlyCashSummary, $this->officeLedgerSummary, $this->calculation);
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
            foreach (($calc['expenses_period'] ?? []) as $i => $exp) {
                fputcsv($out, [
                    $i + 1,
                    $exp['category'],
                    $exp['expense_date'] ?? '-',
                    $exp['amount'],
                    $exp['notes'] ?? '',
                ]);
            }
            fputcsv($out, ['', 'TOTAL PENGELUARAN PERIODE', '', $calc['totals']['total_expense_period'] ?? 0, '']);
            fputcsv($out, []);

            fputcsv($out, ['PENGELUARAN MANAJEMEN']);
            fputcsv($out, ['No', 'Kategori', 'Tanggal', 'Jumlah', 'Keterangan']);
            foreach (($calc['expenses_management'] ?? []) as $i => $exp) {
                fputcsv($out, [
                    $i + 1,
                    $exp['category'],
                    $exp['expense_date'] ?? '-',
                    $exp['amount'],
                    $exp['notes'] ?? '',
                ]);
            }
            fputcsv($out, ['', 'TOTAL PENGELUARAN MANAJEMEN', '', $calc['totals']['total_expense_management'] ?? 0, '']);
            fputcsv($out, ['', 'TOTAL PENGELUARAN', '', $calc['totals']['total_expense'], '']);
            fputcsv($out, []);

            fputcsv($out, ['SUB TOTAL PENDAPATAN DAN PENGELUARAN']);
            fputcsv($out, ['No', 'Nama', 'Pendapatan', 'Pengeluaran', 'Sisa Bersih', 'Keterangan']);
            foreach ($calc['rows'] as $i => $row) {
                fputcsv($out, [
                    $i + 1,
                    $row['reseller_name'],
                    $row['total_revenue'],
                    $row['expense_share'],
                    $row['net_amount'],
                    $row['destination_label'] ?? 'MASUK KE INVESTOR',
                ]);
            }
            fputcsv($out, ['', 'TOTAL', $calc['totals']['total_revenue'], $calc['totals']['total_expense_distributed'], $calc['totals']['total_net'], '']);

            if ($this->canViewMonthlyCash) {
                $mc = $this->monthlyCashSummary;
                fputcsv($out, []);
                fputcsv($out, ['DATA KAS BULANAN']);
                fputcsv($out, ['No', 'Keterangan / Bulan', 'Pendapatan', 'Pengeluaran', 'Sisa']);
                foreach ($mc['monthly_rows'] as $i => $mr) {
                    fputcsv($out, [$i + 1, $mr['period_label'], $mr['income'], $mr['expense'], $mr['net']]);
                }
                fputcsv($out, ['', 'TOTAL KAS BULANAN', $mc['totals']['total_income'], $mc['totals']['total_expense'], $mc['totals']['final_balance']]);
            }

            if ($this->canViewOfficeLedger) {
                $of = $this->officeLedgerSummary;
                fputcsv($out, []);
                fputcsv($out, ['DATA PENDAPATAN KANTOR']);
                fputcsv($out, ['No', 'Tanggal', 'Keterangan', 'Pendapatan', 'Pengeluaran', 'Saldo Berjalan']);
                foreach ($of['entries'] as $i => $oe) {
                    fputcsv($out, [$i + 1, $oe['entry_date'] ?? '-', $oe['description'], $oe['income'], $oe['expense'], $oe['running_balance']]);
                }
                fputcsv($out, ['', '', 'TOTAL SALDO KANTOR', $of['totals']['total_income'], $of['totals']['total_expense'], $of['totals']['final_balance']]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportExcel()
    {
        $calc = $this->calculation;
        $filename = 'bagi-hasil-reseller-' . $this->startDate . '-sd-' . $this->endDate . '-' . now()->format('His') . '.xlsx';

        return response()->streamDownload(function () use ($calc) {
            echo Excel::raw(
                new BagiHasilResellerExport($calc, $this->startDate, $this->endDate, $this->periodTitle),
                \Maatwebsite\Excel\Excel::XLSX
            );
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function exportPdf()
    {
        $calc = $this->calculation;

        $pdf = Pdf::loadView('exports.bagi-hasil-reseller-pdf', [
            'calc' => $calc,
            'startDate' => $this->startDate,
            'endDate' => $this->endDate,
            'periodTitle' => $this->periodTitle,
            'monthlyCash' => $this->canViewMonthlyCash ? $this->monthlyCashSummary : null,
            'officeLedger' => $this->canViewOfficeLedger ? $this->officeLedgerSummary : null,
        ])->setPaper('a4', 'landscape');

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, 'bagi-hasil-reseller-' . now()->format('YmdHis') . '.pdf');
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
    public function eligibleOfficeUsers()
    {
        return $this->sharingService->getEligibleOfficeUsers();
    }

    #[Computed]
    public function canViewMonthlyCash(): bool
    {
        return !$this->isReseller || (bool) ($this->sharingService->getSettings()['show_monthly_cash_to_reseller'] ?? false);
    }

    #[Computed]
    public function canViewOfficeLedger(): bool
    {
        return !$this->isReseller || (bool) ($this->sharingService->getSettings()['show_office_ledger_to_reseller'] ?? false);
    }

    #[Computed]
    public function monthlyCashSummary(): array
    {
        return $this->sharingService->getLedgerSummary('monthly_cash');
    }

    #[Computed]
    public function officeLedgerSummary(): array
    {
        return $this->sharingService->getLedgerSummary('office_income');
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
