<?php

namespace App\Services\Keuangan;

use App\Enums\UserRole;
use App\Models\Billing\Invoice;
use App\Models\ISP\Voucher;
use App\Models\Keuangan\Expense;
use App\Models\Keuangan\ResellerSharingExpense;
use App\Models\Keuangan\ResellerSharingLedgerEntry;
use App\Models\Keuangan\ResellerSharingLine;
use App\Models\Keuangan\ResellerSharingPeriod;
use App\Models\Payroll;
use App\Models\Setting;
use App\Models\User;
use App\Services\Auth\UserQueryService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Isolated calculation engine for Reseller Profit & Shared Expense Consolidation.
 * Reads live billing/voucher/expense records read-only without mutating existing ledgers.
 */
class ResellerProfitSharingService
{
    public const PREFIX = 'reseller_profit_sharing';

    public function __construct(
        protected UserQueryService $userQueryService,
        protected ResellerCommissionService $commissionService,
        protected SettlementCalculator $settlementCalculator,
    ) {
    }

    public function isEnabled(): bool
    {
        return (bool) Setting::getValue(self::PREFIX . '.enabled', false);
    }

    public function getSettings(): array
    {
        return [
            'enabled' => (bool) Setting::getValue(self::PREFIX . '.enabled', false),
            'reseller_portal_visibility' => (string) Setting::getValue(self::PREFIX . '.reseller_portal_visibility', 'self_only'),
            'cutoff_start_day' => max(1, min(31, (int) Setting::getValue(self::PREFIX . '.cutoff_start_day', 26))),
            'cutoff_end_day' => max(1, min(31, (int) Setting::getValue(self::PREFIX . '.cutoff_end_day', 25))),
            'expense_grace_days' => max(0, min(31, (int) Setting::getValue(self::PREFIX . '.expense_grace_days', 5))),
            'allocation_mode' => (string) Setting::getValue(self::PREFIX . '.allocation_mode', 'proportional'),
            'revenue_basis' => (string) Setting::getValue(self::PREFIX . '.revenue_basis', 'net_setoran'),
            'expense_source' => (string) Setting::getValue(self::PREFIX . '.expense_source', 'manual_and_approved'),
            'include_payroll_expenses' => (bool) Setting::getValue(self::PREFIX . '.include_payroll_expenses', false),
            'rounding_mode' => (string) Setting::getValue(self::PREFIX . '.rounding_mode', 'largest_remainder'),
            'participant_ids' => array_values(array_map('intval', (array) Setting::getValue(self::PREFIX . '.participant_ids', []))),
            'include_office_row' => (bool) Setting::getValue(self::PREFIX . '.include_office_row', false),
            'office_label' => (string) Setting::getValue(self::PREFIX . '.office_label', 'KANTOR'),
            'office_include_unassigned' => (bool) Setting::getValue(self::PREFIX . '.office_include_unassigned', true),
            'office_user_ids' => array_values(array_map('intval', (array) Setting::getValue(self::PREFIX . '.office_user_ids', []))),
            'show_monthly_cash_to_reseller' => (bool) Setting::getValue(self::PREFIX . '.show_monthly_cash_to_reseller', false),
            'show_office_ledger_to_reseller' => (bool) Setting::getValue(self::PREFIX . '.show_office_ledger_to_reseller', false),
            'custom_percents' => (array) Setting::getValue(self::PREFIX . '.custom_percents', []),
            'deduction_rules' => array_values((array) Setting::getValue(self::PREFIX . '.deduction_rules', [])),
            'management_percent' => max(0.0, min(100.0, (float) Setting::getValue(self::PREFIX . '.management_percent', 10))),
        ];
    }

    public function getResellerPortalVisibility(): string
    {
        $val = (string) Setting::getValue(self::PREFIX . '.reseller_portal_visibility', 'self_only');
        return in_array($val, ['hidden', 'self_only', 'transparent'], true) ? $val : 'self_only';
    }

    public function isVisibleToReseller(int $resellerId): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        $visibility = $this->getResellerPortalVisibility();
        if ($visibility === 'hidden') {
            return false;
        }

        $settings = $this->getSettings();
        $participantIds = array_values(array_filter(array_map('intval', (array) ($settings['participant_ids'] ?? []))));
        if (!empty($participantIds) && !in_array($resellerId, $participantIds, true)) {
            return false;
        }

        return true;
    }

    /**
     * Scope a full calculation result for a Reseller user based on configured privacy mode.
     */
    public function scopeCalculationForReseller(array $calc, int $resellerId, ?string $visibility = null): array
    {
        $mode = $visibility ?? $this->getResellerPortalVisibility();
        $scoped = $calc;
        $scoped['unassigned'] = ['member' => 0.0, 'voucher' => 0.0, 'total' => 0.0];
        $scoped['excluded_resellers_revenue'] = ['member' => 0.0, 'voucher' => 0.0, 'total' => 0.0];

        if ($mode === 'transparent') {
            return $scoped;
        }

        // self_only: only expose this reseller's own row and the shared expenses needed to verify their share
        $ownRows = array_values(array_filter(
            $calc['rows'] ?? [],
            fn (array $row) => ($row['line_type'] ?? 'reseller') === 'reseller' && (int) ($row['reseller_id'] ?? 0) === $resellerId
        ));

        $ownRow = $ownRows[0] ?? [
            'line_type' => 'reseller',
            'reseller_id' => $resellerId,
            'reseller_name' => (string) (User::find($resellerId)?->name ?? 'Reseller'),
            'member_revenue' => 0.0,
            'voucher_revenue' => 0.0,
            'total_revenue' => 0.0,
            'share_percent' => 0.0,
            'expense_share' => 0.0,
            'net_amount' => 0.0,
            'destination_label' => 'MASUK KE INVESTOR',
        ];

        $scoped['rows'] = $ownRows;
        $scoped['totals'] = [
            'member_revenue' => round((float) $ownRow['member_revenue'], 2),
            'voucher_revenue' => round((float) $ownRow['voucher_revenue'], 2),
            'total_revenue' => round((float) $ownRow['total_revenue'], 2),
            'total_expense' => round((float) ($calc['totals']['total_expense'] ?? 0), 2),
            'total_expense_distributed' => round((float) $ownRow['expense_share'], 2),
            'total_net' => round((float) $ownRow['net_amount'], 2),
            'total_share_percent' => round((float) $ownRow['share_percent'], 2),
            'investor_revenue' => round((float) $ownRow['total_revenue'], 2),
            'investor_expense_share' => round((float) $ownRow['expense_share'], 2),
            'investor_net' => round((float) $ownRow['net_amount'], 2),
            'office_revenue' => 0.0,
            'office_expense_share' => 0.0,
            'office_net' => 0.0,
        ];

        return $scoped;
    }

    public function saveSettings(array $input): array
    {
        $cleanRules = [];
        foreach ((array) ($input['deduction_rules'] ?? []) as $rule) {
            $name = trim((string) ($rule['name'] ?? ''));
            $percent = max(0.0, min(100.0, round((float) ($rule['percent'] ?? 0), 2)));
            if ($name === '' && $percent <= 0) {
                continue;
            }
            $cleanRules[] = [
                'name' => $name !== '' ? $name : 'Potongan Persentase',
                'percent' => $percent,
                'active' => (bool) ($rule['active'] ?? true),
            ];
        }

        $cleanPercents = [];
        foreach ((array) ($input['custom_percents'] ?? []) as $key => $pct) {
            $cleanKey = (string) $key === 'office' ? 'office' : (string) (int) $key;
            $cleanPercents[$cleanKey] = max(0.0, min(100.0, round((float) $pct, 2)));
        }

        $officeLabel = trim((string) ($input['office_label'] ?? 'KANTOR'));

        $payload = [
            self::PREFIX . '.enabled' => (bool) ($input['enabled'] ?? false),
            self::PREFIX . '.reseller_portal_visibility' => in_array(($input['reseller_portal_visibility'] ?? 'self_only'), ['hidden', 'self_only', 'transparent'], true)
                ? ($input['reseller_portal_visibility'] ?? 'self_only')
                : 'self_only',
            self::PREFIX . '.cutoff_start_day' => max(1, min(31, (int) ($input['cutoff_start_day'] ?? 26))),
            self::PREFIX . '.cutoff_end_day' => max(1, min(31, (int) ($input['cutoff_end_day'] ?? 25))),
            self::PREFIX . '.expense_grace_days' => max(0, min(31, (int) ($input['expense_grace_days'] ?? 5))),
            self::PREFIX . '.allocation_mode' => in_array(($input['allocation_mode'] ?? 'proportional'), ['proportional', 'custom_percent'], true)
                ? ($input['allocation_mode'] ?? 'proportional')
                : 'proportional',
            self::PREFIX . '.revenue_basis' => in_array(($input['revenue_basis'] ?? 'net_setoran'), ['net_setoran', 'gross'], true)
                ? ($input['revenue_basis'] ?? 'net_setoran')
                : 'net_setoran',
            self::PREFIX . '.expense_source' => in_array(($input['expense_source'] ?? 'manual_and_approved'), ['manual_and_approved', 'manual_only', 'approved_only'], true)
                ? ($input['expense_source'] ?? 'manual_and_approved')
                : 'manual_and_approved',
            self::PREFIX . '.include_payroll_expenses' => (bool) ($input['include_payroll_expenses'] ?? false),
            self::PREFIX . '.rounding_mode' => in_array(($input['rounding_mode'] ?? 'largest_remainder'), ['largest_remainder', 'standard_round'], true)
                ? ($input['rounding_mode'] ?? 'largest_remainder')
                : 'largest_remainder',
            self::PREFIX . '.participant_ids' => array_values(array_unique(array_filter(array_map('intval', (array) ($input['participant_ids'] ?? []))))),
            self::PREFIX . '.include_office_row' => (bool) ($input['include_office_row'] ?? false),
            self::PREFIX . '.office_label' => $officeLabel !== '' ? $officeLabel : 'KANTOR',
            self::PREFIX . '.office_include_unassigned' => (bool) ($input['office_include_unassigned'] ?? true),
            self::PREFIX . '.office_user_ids' => array_values(array_unique(array_filter(array_map('intval', (array) ($input['office_user_ids'] ?? []))))),
            self::PREFIX . '.show_monthly_cash_to_reseller' => (bool) ($input['show_monthly_cash_to_reseller'] ?? false),
            self::PREFIX . '.show_office_ledger_to_reseller' => (bool) ($input['show_office_ledger_to_reseller'] ?? false),
            self::PREFIX . '.custom_percents' => $cleanPercents,
            self::PREFIX . '.deduction_rules' => $cleanRules,
            self::PREFIX . '.management_percent' => max(0.0, min(100.0, round((float) ($input['management_percent'] ?? 10), 2))),
        ];

        foreach ($payload as $key => $value) {
            $type = match (true) {
                is_bool($value) => 'boolean',
                is_int($value) => 'integer',
                is_array($value) => 'json',
                default => 'string',
            };
            Setting::setValue($key, $value, $type, 'keuangan');
        }
        Cache::forget(Setting::getCacheKey());
        Cache::forget(Setting::CACHE_KEY);

        return $this->getSettings();
    }

    /**
     * Resolve default cut-off date range based on configured start/end days (e.g. 26th -> 25th).
     */
    public function resolveDefaultPeriodRange(?Carbon $referenceDate = null): array
    {
        $ref = ($referenceDate ? $referenceDate->copy() : now())->startOfDay();
        $settings = $this->getSettings();
        $startDay = $settings['cutoff_start_day'];
        $endDay = $settings['cutoff_end_day'];

        if ($startDay <= $endDay) {
            $start = $ref->copy()->day(min($startDay, $ref->daysInMonth));
            $end = $ref->copy()->day(min($endDay, $ref->daysInMonth));
            return [$start->toDateString(), $end->toDateString()];
        }

        // Cross-month cycle (e.g. 26th of previous month to 25th of current month)
        if ($ref->day <= $endDay) {
            $prevMonth = $ref->copy()->subMonthNoOverflow();
            $start = $prevMonth->day(min($startDay, $prevMonth->daysInMonth));
            $end = $ref->copy()->day(min($endDay, $ref->daysInMonth));
        } else {
            $nextMonth = $ref->copy()->addMonthNoOverflow();
            $start = $ref->copy()->day(min($startDay, $ref->daysInMonth));
            $end = $nextMonth->day(min($endDay, $nextMonth->daysInMonth));
        }

        return [$start->toDateString(), $end->toDateString()];
    }

    public function getEligibleResellers(): Collection
    {
        return $this->userQueryService->getResellers(true);
    }

    public function getEligibleOfficeUsers(): Collection
    {
        return User::whereHas('roles', fn ($q) => $q->whereIn('name', [
                UserRole::Administrator->value,
                UserRole::Manager->value,
                UserRole::Kasir->value,
                'superadmin',
            ]))
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function calculate(string $startDate, string $endDate, ?array $overrideSettings = null): array
    {
        $settings = $overrideSettings ? array_merge($this->getSettings(), $overrideSettings) : $this->getSettings();
        $allResellers = $this->userQueryService->getResellers(false)->keyBy('id');

        $selectedIds = array_values(array_filter(array_map('intval', (array) ($settings['participant_ids'] ?? []))));
        if (!empty($selectedIds)) {
            $participants = $allResellers->filter(fn (User $u) => in_array((int) $u->id, $selectedIds, true));
        } else {
            $participants = $allResellers->filter(fn (User $u) => (bool) $u->is_active);
        }

        $revenueAggregation = $this->aggregateResellerRevenues(
            $startDate,
            $endDate,
            $allResellers,
            $participants,
            $settings
        );

        $rows = [];
        $totalMemberRevenue = 0.0;
        $totalVoucherRevenue = 0.0;
        $totalRevenue = 0.0;

        foreach ($participants as $reseller) {
            $stats = $revenueAggregation['by_reseller'][$reseller->id] ?? [
                'member_revenue' => 0.0,
                'voucher_revenue' => 0.0,
            ];
            $memberRev = round((float) $stats['member_revenue'], 2);
            $voucherRev = round((float) $stats['voucher_revenue'], 2);
            $rowTotal = round($memberRev + $voucherRev, 2);

            $totalMemberRevenue += $memberRev;
            $totalVoucherRevenue += $voucherRev;
            $totalRevenue += $rowTotal;

            $rows[] = [
                'line_type' => 'reseller',
                'reseller_id' => (int) $reseller->id,
                'reseller_name' => (string) $reseller->name,
                'member_revenue' => $memberRev,
                'voucher_revenue' => $voucherRev,
                'total_revenue' => $rowTotal,
                'share_percent' => 0.0,
                'expense_share' => 0.0,
                'net_amount' => 0.0,
                'destination_label' => 'MASUK KE INVESTOR',
            ];
        }

        if (!empty($settings['include_office_row'])) {
            $officeMember = round((float) ($revenueAggregation['office']['member'] ?? 0), 2);
            $officeVoucher = round((float) ($revenueAggregation['office']['voucher'] ?? 0), 2);
            $officeTotal = round($officeMember + $officeVoucher, 2);

            $totalMemberRevenue += $officeMember;
            $totalVoucherRevenue += $officeVoucher;
            $totalRevenue += $officeTotal;

            $rows[] = [
                'line_type' => 'office',
                'reseller_id' => null,
                'reseller_name' => (string) ($settings['office_label'] ?: 'KANTOR'),
                'member_revenue' => $officeMember,
                'voucher_revenue' => $officeVoucher,
                'total_revenue' => $officeTotal,
                'share_percent' => 0.0,
                'expense_share' => 0.0,
                'net_amount' => 0.0,
                'destination_label' => 'MASUK KE KANTOR',
            ];
        }

        $expenseBundle = $this->collectExpenses($startDate, $endDate, $totalRevenue, $settings);
        $totalExpense = (float) $expenseBundle['total_expense'];

        $distributed = $this->distributeExpenses(
            $rows,
            $totalRevenue,
            $totalExpense,
            $settings
        );

        $totalNet = 0.0;
        $totalExpenseDistributed = 0.0;
        $totalSharePercent = 0.0;
        $investorRevenue = 0.0;
        $investorExpense = 0.0;
        $investorNet = 0.0;
        $officeRevenue = 0.0;
        $officeExpense = 0.0;
        $officeNet = 0.0;

        foreach ($distributed as $line) {
            $totalExpenseDistributed += (float) $line['expense_share'];
            $totalNet += (float) $line['net_amount'];
            $totalSharePercent += (float) $line['share_percent'];

            if (($line['line_type'] ?? 'reseller') === 'office') {
                $officeRevenue += (float) $line['total_revenue'];
                $officeExpense += (float) $line['expense_share'];
                $officeNet += (float) $line['net_amount'];
            } else {
                $investorRevenue += (float) $line['total_revenue'];
                $investorExpense += (float) $line['expense_share'];
                $investorNet += (float) $line['net_amount'];
            }
        }

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'expense_window_end' => $expenseBundle['window_end'],
            'settings' => $settings,
            'rows' => $distributed,
            'expenses' => $expenseBundle['items'],
            'expenses_period' => array_values(array_filter($expenseBundle['items'], fn ($e) => ($e['expense_group'] ?? 'period') === 'period')),
            'expenses_management' => array_values(array_filter($expenseBundle['items'], fn ($e) => ($e['expense_group'] ?? 'period') === 'management')),
            'totals' => [
                'member_revenue' => round($totalMemberRevenue, 2),
                'voucher_revenue' => round($totalVoucherRevenue, 2),
                'total_revenue' => round($totalRevenue, 2),
                'total_expense' => round($totalExpense, 2),
                'total_expense_period' => round((float) ($expenseBundle['period_total'] ?? 0), 2),
                'total_expense_management' => round((float) ($expenseBundle['management_total'] ?? 0), 2),
                'total_expense_distributed' => round($totalExpenseDistributed, 2),
                'total_net' => round($totalNet, 2),
                'total_share_percent' => round($totalSharePercent, 2),
                'investor_revenue' => round($investorRevenue, 2),
                'investor_expense_share' => round($investorExpense, 2),
                'investor_net' => round($investorNet, 2),
                'office_revenue' => round($officeRevenue, 2),
                'office_expense_share' => round($officeExpense, 2),
                'office_net' => round($officeNet, 2),
            ],
            'unassigned' => !empty($settings['include_office_row']) && !empty($settings['office_include_unassigned'])
                ? ['member' => 0.0, 'voucher' => 0.0, 'total' => 0.0]
                : $revenueAggregation['unassigned'],
            'excluded_resellers_revenue' => $revenueAggregation['excluded'],
        ];
    }

    /**
     * Aggregate live Member/PPPoE & Voucher revenues per Reseller account (and optionally Kantor/Pusat).
     * Matches IncomeReportService net setoran calculation (`harga - fee_seller`).
     */
    protected function aggregateResellerRevenues(
        string $startDate,
        string $endDate,
        Collection $allResellers,
        Collection $participants,
        array $settings
    ): array {
        $revenueBasis = (string) ($settings['revenue_basis'] ?? 'net_setoran');
        $includeOffice = (bool) ($settings['include_office_row'] ?? false);
        $officeIncludeUnassigned = (bool) ($settings['office_include_unassigned'] ?? true);
        $officeUserIds = array_values(array_filter(array_map('intval', (array) ($settings['office_user_ids'] ?? []))));

        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();

        $byReseller = [];
        foreach ($participants as $reseller) {
            $byReseller[$reseller->id] = [
                'member_revenue' => 0.0,
                'voucher_revenue' => 0.0,
            ];
        }

        $office = ['member' => 0.0, 'voucher' => 0.0];
        $unassigned = ['member' => 0.0, 'voucher' => 0.0];
        $excluded = ['member' => 0.0, 'voucher' => 0.0];
        $allResellerIds = $allResellers->pluck('id')->map(fn ($id) => (int) $id)->all();
        $participantIds = $participants->pluck('id')->map(fn ($id) => (int) $id)->all();

        // 1. Member & PPPoE (Paid Invoices in payment date window)
        $invoices = Invoice::withoutGlobalScopes()
            ->whereIn('status', ['paid', 'success', 'lunas'])
            ->whereHas('payments', function ($q) use ($start, $end) {
                $q->withoutGlobalScopes()
                    ->where('status', 'success')
                    ->whereBetween('paid_at', [$start, $end]);
            })
            ->with([
                'customer' => fn ($q) => $q->withoutGlobalScopes()->with(['reseller', 'createdBy']),
                'items',
                'reseller',
            ])
            ->get();

        foreach ($invoices as $invoice) {
            $resellerId = $this->resolveInvoiceResellerId($invoice, $allResellerIds);
            $resellerUser = $resellerId ? $allResellers->get($resellerId) : null;

            $grossAmount = (float) $invoice->total_amount;
            $netAmount = $grossAmount;

            if ($revenueBasis === 'net_setoran' && $resellerUser) {
                $feeSeller = 0.0;
                foreach ($invoice->items as $item) {
                    $qty = max(1, (int) $item->quantity);
                    $unitPrice = (float) $item->unit_price;
                    $ownerPrice = (float) $item->owner_settlement_price;
                    $branchPrice = (float) $item->branch_settlement_price;
                    $rawResellerPrice = (float) $item->reseller_settlement_price;

                    $resellerPrice = $this->commissionService->resolveResellerSettlementPrice($unitPrice, $rawResellerPrice, $resellerUser);
                    $allocation = $this->settlementCalculator->calculateItem(
                        $unitPrice,
                        $ownerPrice,
                        $branchPrice,
                        $resellerPrice,
                        $qty,
                        1.0
                    );
                    $feeSeller += $allocation['reseller_margin'];
                }

                $netAmount = max(0.0, $grossAmount - $feeSeller);
            }

            if ($resellerId && in_array($resellerId, $participantIds, true)) {
                $byReseller[$resellerId]['member_revenue'] += $netAmount;
            } elseif ($resellerId) {
                $excluded['member'] += $netAmount;
            } elseif ($includeOffice && $this->belongsToOffice($invoice->customer?->created_by, $invoice->reseller_id, $officeUserIds, $officeIncludeUnassigned)) {
                $office['member'] += $netAmount;
            } else {
                $unassigned['member'] += $netAmount;
            }
        }

        // 2. Voucher (Activated or Created within date window)
        $vouchers = Voucher::withTrashed()
            ->withoutGlobalScopes()
            ->with(['serviceProfile', 'reseller', 'createdBy'])
            ->where(function ($q) {
                $q->whereIn('status', ['used', 'active', 'expired'])
                    ->orWhereNotNull('activated_at');
            })
            ->where(function ($q) use ($start, $end) {
                $q->where(function ($sq) use ($start, $end) {
                    $sq->whereNotNull('activated_at')->whereBetween('activated_at', [$start, $end]);
                })->orWhere(function ($sq) use ($start, $end) {
                    $sq->whereNull('activated_at')->whereBetween('created_at', [$start, $end]);
                });
            })
            ->get();

        foreach ($vouchers as $voucher) {
            $resellerId = $this->resolveVoucherResellerId($voucher, $allResellerIds);
            $resellerUser = $resellerId ? $allResellers->get($resellerId) : null;

            $sp = $voucher->serviceProfile;
            $basePrice = (float) ($sp?->base_price ?: ($sp?->price ?: 0));
            // SSOT: kolom *_settlement_price adalah acuan; legacy reseller_price hanya fallback.
            $resellerPrice = (float) ($sp?->reseller_settlement_price ?: ($sp?->reseller_price ?: 0));

            $netAmount = $basePrice;
            if ($revenueBasis === 'net_setoran' && $resellerUser) {
                if (!empty($voucher->fee_seller) && (float) $voucher->fee_seller > 0) {
                    $feeSeller = (float) $voucher->fee_seller;
                } else {
                    $feeSeller = $this->commissionService->calculateCommission(
                        $basePrice,
                        $resellerPrice,
                        $resellerUser
                    );
                }
                $netAmount = max(0.0, $basePrice - $feeSeller);
            }

            if ($resellerId && in_array($resellerId, $participantIds, true)) {
                $byReseller[$resellerId]['voucher_revenue'] += $netAmount;
            } elseif ($resellerId) {
                $excluded['voucher'] += $netAmount;
            } elseif ($includeOffice && $this->belongsToOffice($voucher->created_by, $voucher->reseller_id, $officeUserIds, $officeIncludeUnassigned)) {
                $office['voucher'] += $netAmount;
            } else {
                $unassigned['voucher'] += $netAmount;
            }
        }

        return [
            'by_reseller' => $byReseller,
            'office' => [
                'member' => round($office['member'], 2),
                'voucher' => round($office['voucher'], 2),
                'total' => round($office['member'] + $office['voucher'], 2),
            ],
            'unassigned' => [
                'member' => round($unassigned['member'], 2),
                'voucher' => round($unassigned['voucher'], 2),
                'total' => round($unassigned['member'] + $unassigned['voucher'], 2),
            ],
            'excluded' => [
                'member' => round($excluded['member'], 2),
                'voucher' => round($excluded['voucher'], 2),
                'total' => round($excluded['member'] + $excluded['voucher'], 2),
            ],
        ];
    }

    protected function belongsToOffice(?int $createdById, ?int $resellerId, array $officeUserIds, bool $includeUnassigned): bool
    {
        if (!empty($officeUserIds)) {
            if (($createdById && in_array($createdById, $officeUserIds, true))
                || ($resellerId && in_array($resellerId, $officeUserIds, true))) {
                return true;
            }
        }

        return $includeUnassigned;
    }

    protected function resolveInvoiceResellerId(Invoice $invoice, array $allResellerIds): ?int
    {
        $candidates = [
            $invoice->customer?->reseller_id,
            $invoice->reseller_id,
            $invoice->customer?->created_by,
        ];

        foreach ($candidates as $candidate) {
            if ($candidate && in_array((int) $candidate, $allResellerIds, true)) {
                return (int) $candidate;
            }
        }

        return null;
    }

    protected function resolveVoucherResellerId(Voucher $voucher, array $allResellerIds): ?int
    {
        $candidates = [
            $voucher->reseller_id,
            $voucher->created_by,
        ];

        foreach ($candidates as $candidate) {
            if ($candidate && in_array((int) $candidate, $allResellerIds, true)) {
                return (int) $candidate;
            }
        }

        return null;
    }

    /**
     * Classify an expense role into the "period" (shared per-period burden) or "management" group.
     */
    protected function expenseGroupForRole(string $role): string
    {
        return in_array($role, ['payroll', 'bps', 'server', 'kas_bulanan', 'management_other'], true)
            ? 'management'
            : 'period';
    }

    protected function collectExpenses(string $startDate, string $endDate, float $totalRevenue, array $settings): array
    {
        $source = $settings['expense_source'] ?? 'manual_and_approved';
        $graceDays = max(0, min(31, (int) ($settings['expense_grace_days'] ?? 5)));
        $windowEnd = Carbon::parse($endDate)->addDays($graceDays)->toDateString();
        $includePayroll = (bool) ($settings['include_payroll_expenses'] ?? false);

        $items = [];
        $totalExpense = 0.0;

        // Automatic "Manajemen" burden = management_percent% of Gross Revenue (Omzet Kotor)
        $managementPercent = max(0.0, min(100.0, (float) ($settings['management_percent'] ?? 0)));
        if ($managementPercent > 0 && $totalRevenue > 0) {
            $mgmtAmount = round($totalRevenue * ($managementPercent / 100), 0);
            $mgmtLabel = rtrim(rtrim(number_format($managementPercent, 2, ',', '.'), '0'), ',');
            $totalExpense += $mgmtAmount;
            $items[] = [
                'id' => null,
                'source_expense_id' => null,
                'source_ref_id' => null,
                'category' => 'Manajemen (' . $mgmtLabel . '%)',
                'expense_role' => 'management',
                'expense_group' => 'period',
                'expense_date' => $endDate,
                'amount' => $mgmtAmount,
                'notes' => 'Otomatis ' . $mgmtLabel . '% dari Omzet Kotor',
                'source_type' => 'auto_management',
                'editable' => false,
            ];
        }

        if (in_array($source, ['manual_only', 'manual_and_approved'], true)) {
            $manualItems = ResellerSharingExpense::whereNull('period_id')
                ->whereDate('range_start_date', $startDate)
                ->whereDate('range_end_date', $endDate)
                ->orderBy('expense_date')
                ->orderBy('id')
                ->get();

            foreach ($manualItems as $item) {
                $amt = round((float) $item->amount, 2);
                $role = $item->expense_role ?? 'general';
                $totalExpense += $amt;
                $items[] = [
                    'id' => $item->id,
                    'category' => $item->category,
                    'expense_role' => $role,
                    'expense_group' => $this->expenseGroupForRole($role),
                    'expense_date' => $item->expense_date ? $item->expense_date->format('Y-m-d') : null,
                    'amount' => $amt,
                    'notes' => $item->notes,
                    'source_type' => 'manual',
                    'source_expense_id' => null,
                    'source_ref_id' => null,
                    'editable' => true,
                ];
            }
        }

        if (in_array($source, ['approved_only', 'manual_and_approved'], true)) {
            $usedExpenseIds = ResellerSharingExpense::whereHas('period', fn ($q) => $q->whereNull('deleted_at'))
                ->where('source_type', 'expense_table')
                ->whereNotNull('source_expense_id')
                ->pluck('source_expense_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $approvedExpenses = Expense::withoutGlobalScopes()
                ->where('status', 'approved')
                ->whereBetween('expense_date', [$startDate, $windowEnd])
                ->when(!empty($usedExpenseIds), fn ($q) => $q->whereNotIn('id', $usedExpenseIds))
                ->orderBy('expense_date')
                ->orderBy('id')
                ->get();

            foreach ($approvedExpenses as $exp) {
                $amt = round((float) $exp->amount, 2);
                $totalExpense += $amt;
                $role = match (strtolower((string) $exp->category)) {
                    'isp_tools', 'isp' => 'isp',
                    'pegawai', 'gaji', 'payroll' => 'payroll',
                    'kas_bulanan' => 'kas_bulanan',
                    'bps' => 'bps',
                    'server' => 'server',
                    default => 'general',
                };
                $items[] = [
                    'id' => null,
                    'source_expense_id' => $exp->id,
                    'source_ref_id' => $exp->id,
                    'category' => $exp->category,
                    'expense_role' => $role,
                    'expense_group' => $this->expenseGroupForRole($role),
                    'expense_date' => $exp->expense_date ? $exp->expense_date->format('Y-m-d') : null,
                    'amount' => $amt,
                    'notes' => $exp->description ?: $exp->code,
                    'source_type' => 'expense_table',
                    'editable' => false,
                ];
            }
        }

        if ($includePayroll) {
            $usedPayrollIds = ResellerSharingExpense::whereHas('period', fn ($q) => $q->whereNull('deleted_at'))
                ->where('source_type', 'payroll_table')
                ->whereNotNull('source_ref_id')
                ->pluck('source_ref_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $payrolls = Payroll::with('employee')
                ->where('status', 'paid')
                ->where(function ($q) use ($startDate, $windowEnd) {
                    $q->where(function ($sq) use ($startDate, $windowEnd) {
                        $sq->whereNotNull('payment_date')->whereBetween('payment_date', [$startDate, $windowEnd]);
                    })->orWhere(function ($sq) use ($startDate, $windowEnd) {
                        $sq->whereNull('payment_date')->whereBetween('period_end', [$startDate, $windowEnd]);
                    });
                })
                ->when(!empty($usedPayrollIds), fn ($q) => $q->whereNotIn('id', $usedPayrollIds))
                ->orderBy('payment_date')
                ->orderBy('id')
                ->get();

            foreach ($payrolls as $payroll) {
                $amt = round((float) $payroll->net_salary, 2);
                $totalExpense += $amt;
                $empName = $payroll->employee?->name ?? ('Karyawan #' . $payroll->employee_id);
                $payDate = $payroll->payment_date ?? $payroll->period_end;
                $items[] = [
                    'id' => null,
                    'source_expense_id' => null,
                    'source_ref_id' => $payroll->id,
                    'category' => 'GAJI: ' . $empName,
                    'expense_role' => 'payroll',
                    'expense_group' => 'management',
                    'expense_date' => $payDate ? $payDate->format('Y-m-d') : $endDate,
                    'amount' => $amt,
                    'notes' => $payroll->notes ?: ('Gaji periode ' . $payroll->period_month . '/' . $payroll->period_year),
                    'source_type' => 'payroll_table',
                    'editable' => false,
                ];
            }
        }

        // Optional percentage deduction rules (empty by default)
        foreach ((array) ($settings['deduction_rules'] ?? []) as $rule) {
            if (empty($rule['active'])) {
                continue;
            }
            $pct = (float) ($rule['percent'] ?? 0);
            if ($pct <= 0 || $totalRevenue <= 0) {
                continue;
            }
            $amt = round($totalRevenue * ($pct / 100), 0);
            $totalExpense += $amt;
            $items[] = [
                'id' => null,
                'source_expense_id' => null,
                'source_ref_id' => null,
                'category' => ($rule['name'] ?? 'Potongan') . ' (' . rtrim(rtrim(number_format($pct, 2, ',', '.'), '0'), ',') . '%)',
                'expense_role' => 'percent_rule',
                'expense_group' => 'period',
                'expense_date' => $endDate,
                'amount' => $amt,
                'notes' => 'Otomatis ' . $pct . '% dari Total Pendapatan',
                'source_type' => 'percent_rule',
                'editable' => false,
            ];
        }

        $periodTotal = 0.0;
        $managementTotal = 0.0;
        foreach ($items as $item) {
            if (($item['expense_group'] ?? 'period') === 'management') {
                $managementTotal += (float) $item['amount'];
            } else {
                $periodTotal += (float) $item['amount'];
            }
        }

        return [
            'items' => $items,
            'total_expense' => round($totalExpense, 2),
            'period_total' => round($periodTotal, 2),
            'management_total' => round($managementTotal, 2),
            'window_end' => $windowEnd,
        ];
    }

    /**
     * Distribute total shared expenses across participating resellers (and optional Kantor row).
     */
    protected function distributeExpenses(array $rows, float $totalRevenue, float $totalExpense, array $settings): array
    {
        if (empty($rows)) {
            return [];
        }

        $mode = $settings['allocation_mode'] ?? 'proportional';
        $roundingMode = $settings['rounding_mode'] ?? 'largest_remainder';
        $customPercents = (array) ($settings['custom_percents'] ?? []);

        $percentKeyForRow = fn (array $row): string => ($row['line_type'] ?? 'reseller') === 'office'
            ? 'office'
            : (string) $row['reseller_id'];

        $rawShares = [];
        $customSum = 0.0;
        if ($mode === 'custom_percent') {
            foreach ($rows as $row) {
                $customSum += max(0.0, (float) ($customPercents[$percentKeyForRow($row)] ?? 0));
            }
        }

        foreach ($rows as $idx => $row) {
            if ($mode === 'custom_percent') {
                $pctInput = max(0.0, (float) ($customPercents[$percentKeyForRow($row)] ?? 0));
                $ratio = $customSum > 0 ? ($pctInput / $customSum) : 0.0;
                $displayPercent = $customSum > 0 ? round(($pctInput / $customSum) * 100, 2) : 0.0;
            } else {
                $ratio = $totalRevenue > 0 ? ($row['total_revenue'] / $totalRevenue) : 0.0;
                $displayPercent = round($ratio * 100, 2);
            }

            $rows[$idx]['share_percent'] = $displayPercent;
            $rawShares[$idx] = $ratio * $totalExpense;
        }

        if ($roundingMode === 'largest_remainder' && $totalExpense > 0) {
            $targetTotal = (int) round($totalExpense);
            $floors = [];
            $remainders = [];
            $floorSum = 0;

            foreach ($rawShares as $idx => $raw) {
                $floor = (int) floor($raw);
                $floors[$idx] = $floor;
                $remainders[$idx] = $raw - $floor;
                $floorSum += $floor;
            }

            $diff = $targetTotal - $floorSum;
            if ($diff > 0) {
                arsort($remainders);
                foreach (array_keys($remainders) as $idx) {
                    if ($diff <= 0) {
                        break;
                    }
                    $floors[$idx] += 1;
                    $diff--;
                }
            }

            foreach ($rows as $idx => $row) {
                $share = (float) $floors[$idx];
                $rows[$idx]['expense_share'] = $share;
                $rows[$idx]['net_amount'] = round($row['total_revenue'] - $share, 2);
            }
        } else {
            foreach ($rows as $idx => $row) {
                $share = (float) round($rawShares[$idx], 0);
                $rows[$idx]['expense_share'] = $share;
                $rows[$idx]['net_amount'] = round($row['total_revenue'] - $share, 2);
            }
        }

        return $rows;
    }

    public function addManualExpense(string $startDate, string $endDate, array $data, int $userId): ResellerSharingExpense
    {
        $role = in_array(($data['expense_role'] ?? 'general'), ['general', 'isp', 'management', 'payroll', 'bps', 'server', 'kas_bulanan', 'management_other'], true)
            ? ($data['expense_role'] ?? 'general')
            : 'general';

        return ResellerSharingExpense::create([
            'period_id' => null,
            'range_start_date' => $startDate,
            'range_end_date' => $endDate,
            'category' => trim((string) $data['category']),
            'expense_role' => $role,
            'expense_date' => !empty($data['expense_date']) ? $data['expense_date'] : $endDate,
            'amount' => max(0.0, (float) ($data['amount'] ?? 0)),
            'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
            'source_type' => 'manual',
            'created_by' => $userId,
        ]);
    }

    public function deleteManualExpense(int $expenseId): bool
    {
        $exp = ResellerSharingExpense::whereNull('period_id')->find($expenseId);
        if (!$exp) {
            return false;
        }
        return (bool) $exp->delete();
    }

    public function lockPeriod(string $startDate, string $endDate, string $title, int $userId, ?string $notes = null): ResellerSharingPeriod
    {
        return DB::transaction(function () use ($startDate, $endDate, $title, $userId, $notes) {
            $calc = $this->calculate($startDate, $endDate);
            $settings = $calc['settings'];

            $period = ResellerSharingPeriod::create([
                'code' => 'RSP-' . now()->format('YmdHis'),
                'title' => trim($title) !== '' ? trim($title) : ('Periode ' . Carbon::parse($startDate)->format('d M Y') . ' - ' . Carbon::parse($endDate)->format('d M Y')),
                'start_date' => $startDate,
                'end_date' => $endDate,
                'allocation_mode' => $settings['allocation_mode'],
                'revenue_basis' => $settings['revenue_basis'],
                'total_member_revenue' => $calc['totals']['member_revenue'],
                'total_voucher_revenue' => $calc['totals']['voucher_revenue'],
                'total_revenue' => $calc['totals']['total_revenue'],
                'total_expense' => $calc['totals']['total_expense'],
                'total_net' => $calc['totals']['total_net'],
                'settings_snapshot' => $settings,
                'status' => 'locked',
                'locked_by' => $userId,
                'locked_at' => now(),
                'created_by' => $userId,
                'notes' => $notes,
            ]);

            $monthLabel = strtoupper(Carbon::parse($endDate)->translatedFormat('F Y'));

            foreach ($calc['rows'] as $row) {
                $lineType = $row['line_type'] ?? 'reseller';
                ResellerSharingLine::create([
                    'period_id' => $period->id,
                    'line_type' => $lineType,
                    'reseller_id' => $lineType === 'office' ? null : $row['reseller_id'],
                    'reseller_name' => $row['reseller_name'],
                    'member_revenue' => $row['member_revenue'],
                    'voucher_revenue' => $row['voucher_revenue'],
                    'total_revenue' => $row['total_revenue'],
                    'share_percent' => $row['share_percent'],
                    'expense_share' => $row['expense_share'],
                    'net_amount' => $row['net_amount'],
                    'destination_label' => $row['destination_label'] ?? ($lineType === 'office' ? 'MASUK KE KANTOR' : 'MASUK KE INVESTOR'),
                ]);

                if ($lineType === 'office' && (float) $row['net_amount'] > 0) {
                    ResellerSharingLedgerEntry::create([
                        'ledger_type' => 'office_income',
                        'period_id' => $period->id,
                        'entry_type' => 'income',
                        'entry_date' => $endDate,
                        'period_label' => 'PENDAPATAN ' . $monthLabel,
                        'description' => 'PENDAPATAN ' . $monthLabel . ' (' . $row['reseller_name'] . ')',
                        'amount' => round((float) $row['net_amount'], 2),
                        'source_type' => 'auto_period',
                        'created_by' => $userId,
                    ]);
                }
            }

            foreach ($calc['expenses'] as $exp) {
                ResellerSharingExpense::create([
                    'period_id' => $period->id,
                    'range_start_date' => $startDate,
                    'range_end_date' => $endDate,
                    'category' => $exp['category'],
                    'expense_role' => $exp['expense_role'] ?? 'general',
                    'expense_date' => $exp['expense_date'],
                    'amount' => $exp['amount'],
                    'notes' => $exp['notes'],
                    'source_type' => $exp['source_type'],
                    'source_expense_id' => $exp['source_expense_id'] ?? null,
                    'source_ref_id' => $exp['source_ref_id'] ?? null,
                    'created_by' => $userId,
                ]);

                if (($exp['expense_role'] ?? 'general') === 'kas_bulanan' && (float) $exp['amount'] > 0) {
                    ResellerSharingLedgerEntry::create([
                        'ledger_type' => 'monthly_cash',
                        'period_id' => $period->id,
                        'entry_type' => 'income',
                        'entry_date' => $exp['expense_date'] ?: $endDate,
                        'period_label' => 'BULAN ' . $monthLabel,
                        'description' => $exp['category'] . ($exp['notes'] ? ' - ' . $exp['notes'] : ''),
                        'amount' => round((float) $exp['amount'], 2),
                        'source_type' => 'auto_period',
                        'created_by' => $userId,
                    ]);
                }
            }

            return $period->fresh(['lines', 'expenses', 'ledgerEntries']);
        });
    }

    public function deletePeriod(int $periodId): bool
    {
        return DB::transaction(function () use ($periodId) {
            $period = ResellerSharingPeriod::find($periodId);
            if (!$period) {
                return false;
            }
            ResellerSharingLedgerEntry::where('period_id', $period->id)->delete();
            return (bool) $period->delete();
        });
    }

    public function getLedgerSummary(string $ledgerType): array
    {
        $entries = ResellerSharingLedgerEntry::where('ledger_type', $ledgerType)
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get();

        $totalIncome = 0.0;
        $totalExpense = 0.0;
        $running = 0.0;
        $timeline = [];
        $grouped = [];

        foreach ($entries as $entry) {
            $amt = round((float) $entry->amount, 2);
            $income = $entry->entry_type === 'income' ? $amt : 0.0;
            $expense = $entry->entry_type === 'expense' ? $amt : 0.0;

            $totalIncome += $income;
            $totalExpense += $expense;
            $running += ($income - $expense);

            $label = trim((string) ($entry->period_label ?: ($entry->entry_date ? strtoupper($entry->entry_date->translatedFormat('F Y')) : 'UMUM')));

            $timeline[] = [
                'id' => $entry->id,
                'period_id' => $entry->period_id,
                'entry_type' => $entry->entry_type,
                'entry_date' => $entry->entry_date ? $entry->entry_date->format('Y-m-d') : null,
                'period_label' => $label,
                'description' => $entry->description,
                'income' => $income,
                'expense' => $expense,
                'running_balance' => round($running, 2),
                'source_type' => $entry->source_type,
                'editable' => $entry->source_type === 'manual',
            ];

            if (!isset($grouped[$label])) {
                $grouped[$label] = [
                    'period_label' => $label,
                    'income' => 0.0,
                    'expense' => 0.0,
                    'net' => 0.0,
                ];
            }
            $grouped[$label]['income'] += $income;
            $grouped[$label]['expense'] += $expense;
            $grouped[$label]['net'] = round($grouped[$label]['income'] - $grouped[$label]['expense'], 2);
        }

        return [
            'entries' => $timeline,
            'monthly_rows' => array_values($grouped),
            'totals' => [
                'total_income' => round($totalIncome, 2),
                'total_expense' => round($totalExpense, 2),
                'final_balance' => round($totalIncome - $totalExpense, 2),
            ],
        ];
    }

    public function addLedgerEntry(string $ledgerType, array $data, int $userId): ResellerSharingLedgerEntry
    {
        $type = in_array($ledgerType, ['monthly_cash', 'office_income'], true) ? $ledgerType : 'monthly_cash';
        $entryType = in_array(($data['entry_type'] ?? 'expense'), ['income', 'expense'], true) ? $data['entry_type'] : 'expense';
        $date = !empty($data['entry_date']) ? $data['entry_date'] : now()->toDateString();
        $defaultLabel = $type === 'monthly_cash'
            ? 'BULAN ' . strtoupper(Carbon::parse($date)->translatedFormat('F Y'))
            : 'PENDAPATAN ' . strtoupper(Carbon::parse($date)->translatedFormat('F Y'));

        return ResellerSharingLedgerEntry::create([
            'ledger_type' => $type,
            'period_id' => null,
            'entry_type' => $entryType,
            'entry_date' => $date,
            'period_label' => !empty($data['period_label']) ? trim((string) $data['period_label']) : $defaultLabel,
            'description' => trim((string) $data['description']),
            'amount' => max(0.0, (float) ($data['amount'] ?? 0)),
            'source_type' => 'manual',
            'created_by' => $userId,
        ]);
    }

    public function deleteLedgerEntry(int $entryId): bool
    {
        $entry = ResellerSharingLedgerEntry::where('source_type', 'manual')->find($entryId);
        if (!$entry) {
            return false;
        }
        return (bool) $entry->delete();
    }
}
