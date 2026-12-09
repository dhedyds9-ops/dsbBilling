<?php

namespace App\Services\Keuangan;

use App\Models\Billing\Invoice;
use App\Models\ISP\Voucher;
use App\Models\Keuangan\Expense;
use App\Models\Keuangan\ResellerSharingExpense;
use App\Models\Keuangan\ResellerSharingLine;
use App\Models\Keuangan\ResellerSharingPeriod;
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
            'allocation_mode' => (string) Setting::getValue(self::PREFIX . '.allocation_mode', 'proportional'),
            'revenue_basis' => (string) Setting::getValue(self::PREFIX . '.revenue_basis', 'net_setoran'),
            'expense_source' => (string) Setting::getValue(self::PREFIX . '.expense_source', 'manual_and_approved'),
            'rounding_mode' => (string) Setting::getValue(self::PREFIX . '.rounding_mode', 'largest_remainder'),
            'participant_ids' => array_values(array_map('intval', (array) Setting::getValue(self::PREFIX . '.participant_ids', []))),
            'custom_percents' => (array) Setting::getValue(self::PREFIX . '.custom_percents', []),
            'deduction_rules' => array_values((array) Setting::getValue(self::PREFIX . '.deduction_rules', [])),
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
            fn (array $row) => (int) ($row['reseller_id'] ?? 0) === $resellerId
        ));

        $ownRow = $ownRows[0] ?? [
            'reseller_id' => $resellerId,
            'reseller_name' => (string) (User::find($resellerId)?->name ?? 'Reseller'),
            'member_revenue' => 0.0,
            'voucher_revenue' => 0.0,
            'total_revenue' => 0.0,
            'share_percent' => 0.0,
            'expense_share' => 0.0,
            'net_amount' => 0.0,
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
        foreach ((array) ($input['custom_percents'] ?? []) as $resellerId => $pct) {
            $cleanPercents[(string) (int) $resellerId] = max(0.0, min(100.0, round((float) $pct, 2)));
        }

        $payload = [
            self::PREFIX . '.enabled' => (bool) ($input['enabled'] ?? false),
            self::PREFIX . '.reseller_portal_visibility' => in_array(($input['reseller_portal_visibility'] ?? 'self_only'), ['hidden', 'self_only', 'transparent'], true)
                ? ($input['reseller_portal_visibility'] ?? 'self_only')
                : 'self_only',
            self::PREFIX . '.cutoff_start_day' => max(1, min(31, (int) ($input['cutoff_start_day'] ?? 26))),
            self::PREFIX . '.cutoff_end_day' => max(1, min(31, (int) ($input['cutoff_end_day'] ?? 25))),
            self::PREFIX . '.allocation_mode' => in_array(($input['allocation_mode'] ?? 'proportional'), ['proportional', 'custom_percent'], true)
                ? ($input['allocation_mode'] ?? 'proportional')
                : 'proportional',
            self::PREFIX . '.revenue_basis' => in_array(($input['revenue_basis'] ?? 'net_setoran'), ['net_setoran', 'gross'], true)
                ? ($input['revenue_basis'] ?? 'net_setoran')
                : 'net_setoran',
            self::PREFIX . '.expense_source' => in_array(($input['expense_source'] ?? 'manual_and_approved'), ['manual_and_approved', 'manual_only', 'approved_only'], true)
                ? ($input['expense_source'] ?? 'manual_and_approved')
                : 'manual_and_approved',
            self::PREFIX . '.rounding_mode' => in_array(($input['rounding_mode'] ?? 'largest_remainder'), ['largest_remainder', 'standard_round'], true)
                ? ($input['rounding_mode'] ?? 'largest_remainder')
                : 'largest_remainder',
            self::PREFIX . '.participant_ids' => array_values(array_unique(array_filter(array_map('intval', (array) ($input['participant_ids'] ?? []))))),
            self::PREFIX . '.custom_percents' => $cleanPercents,
            self::PREFIX . '.deduction_rules' => $cleanRules,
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
            $settings['revenue_basis']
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
                'reseller_id' => (int) $reseller->id,
                'reseller_name' => (string) $reseller->name,
                'member_revenue' => $memberRev,
                'voucher_revenue' => $voucherRev,
                'total_revenue' => $rowTotal,
                'share_percent' => 0.0,
                'expense_share' => 0.0,
                'net_amount' => 0.0,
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
        foreach ($distributed as $line) {
            $totalExpenseDistributed += (float) $line['expense_share'];
            $totalNet += (float) $line['net_amount'];
            $totalSharePercent += (float) $line['share_percent'];
        }

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'settings' => $settings,
            'rows' => $distributed,
            'expenses' => $expenseBundle['items'],
            'totals' => [
                'member_revenue' => round($totalMemberRevenue, 2),
                'voucher_revenue' => round($totalVoucherRevenue, 2),
                'total_revenue' => round($totalRevenue, 2),
                'total_expense' => round($totalExpense, 2),
                'total_expense_distributed' => round($totalExpenseDistributed, 2),
                'total_net' => round($totalNet, 2),
                'total_share_percent' => round($totalSharePercent, 2),
            ],
            'unassigned' => $revenueAggregation['unassigned'],
            'excluded_resellers_revenue' => $revenueAggregation['excluded'],
        ];
    }

    /**
     * Aggregate live Member/PPPoE & Voucher revenues per Reseller account.
     * Matches IncomeReportService net setoran calculation (`harga - fee_seller`).
     */
    protected function aggregateResellerRevenues(
        string $startDate,
        string $endDate,
        Collection $allResellers,
        Collection $participants,
        string $revenueBasis
    ): array {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();

        $byReseller = [];
        foreach ($participants as $reseller) {
            $byReseller[$reseller->id] = [
                'member_revenue' => 0.0,
                'voucher_revenue' => 0.0,
            ];
        }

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

            if ($revenueBasis === 'net_setoran') {
                $feeSeller = 0.0;
                $hasReseller = $resellerUser !== null;

                foreach ($invoice->items as $item) {
                    $qty = max(1, (int) $item->quantity);
                    $unitPrice = (float) $item->unit_price;
                    $ownerPrice = (float) $item->owner_settlement_price;
                    $branchPrice = (float) $item->branch_settlement_price;
                    $rawResellerPrice = (float) $item->reseller_settlement_price;

                    $resellerPrice = $hasReseller
                        ? $this->commissionService->resolveResellerSettlementPrice($unitPrice, $rawResellerPrice, $resellerUser)
                        : $rawResellerPrice;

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
            $resellerPrice = (float) ($sp?->reseller_price ?: ($sp?->reseller_settlement_price ?: 0));

            $netAmount = $basePrice;
            if ($revenueBasis === 'net_setoran') {
                $feeSeller = 0.0;
                if ($resellerUser) {
                    if (!empty($voucher->fee_seller) && (float) $voucher->fee_seller > 0) {
                        $feeSeller = (float) $voucher->fee_seller;
                    } else {
                        $feeSeller = $this->commissionService->calculateCommission(
                            $basePrice,
                            $resellerPrice,
                            $resellerUser
                        );
                    }
                }
                $netAmount = max(0.0, $basePrice - $feeSeller);
            }

            if ($resellerId && in_array($resellerId, $participantIds, true)) {
                $byReseller[$resellerId]['voucher_revenue'] += $netAmount;
            } elseif ($resellerId) {
                $excluded['voucher'] += $netAmount;
            } else {
                $unassigned['voucher'] += $netAmount;
            }
        }

        return [
            'by_reseller' => $byReseller,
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

    protected function collectExpenses(string $startDate, string $endDate, float $totalRevenue, array $settings): array
    {
        $source = $settings['expense_source'] ?? 'manual_and_approved';
        $items = [];
        $totalExpense = 0.0;

        if (in_array($source, ['manual_only', 'manual_and_approved'], true)) {
            $manualItems = ResellerSharingExpense::whereNull('period_id')
                ->whereDate('range_start_date', $startDate)
                ->whereDate('range_end_date', $endDate)
                ->orderBy('expense_date')
                ->orderBy('id')
                ->get();

            foreach ($manualItems as $item) {
                $amt = round((float) $item->amount, 2);
                $totalExpense += $amt;
                $items[] = [
                    'id' => $item->id,
                    'category' => $item->category,
                    'expense_date' => $item->expense_date ? $item->expense_date->format('Y-m-d') : null,
                    'amount' => $amt,
                    'notes' => $item->notes,
                    'source_type' => 'manual',
                    'editable' => true,
                ];
            }
        }

        if (in_array($source, ['approved_only', 'manual_and_approved'], true)) {
            $approvedExpenses = Expense::withoutGlobalScopes()
                ->where('status', 'approved')
                ->whereBetween('expense_date', [$startDate, $endDate])
                ->orderBy('expense_date')
                ->orderBy('id')
                ->get();

            foreach ($approvedExpenses as $exp) {
                $amt = round((float) $exp->amount, 2);
                $totalExpense += $amt;
                $items[] = [
                    'id' => null,
                    'source_expense_id' => $exp->id,
                    'category' => $exp->category,
                    'expense_date' => $exp->expense_date ? $exp->expense_date->format('Y-m-d') : null,
                    'amount' => $amt,
                    'notes' => $exp->description ?: $exp->code,
                    'source_type' => 'expense_table',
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
                'category' => ($rule['name'] ?? 'Potongan') . ' (' . rtrim(rtrim(number_format($pct, 2, ',', '.'), '0'), ',') . '%)',
                'expense_date' => $endDate,
                'amount' => $amt,
                'notes' => 'Otomatis ' . $pct . '% dari Total Pendapatan',
                'source_type' => 'percent_rule',
                'editable' => false,
            ];
        }

        return [
            'items' => $items,
            'total_expense' => round($totalExpense, 2),
        ];
    }

    /**
     * Distribute total shared expenses across participating resellers.
     */
    protected function distributeExpenses(array $rows, float $totalRevenue, float $totalExpense, array $settings): array
    {
        if (empty($rows)) {
            return [];
        }

        $mode = $settings['allocation_mode'] ?? 'proportional';
        $roundingMode = $settings['rounding_mode'] ?? 'largest_remainder';
        $customPercents = (array) ($settings['custom_percents'] ?? []);

        $rawShares = [];
        $customSum = 0.0;
        if ($mode === 'custom_percent') {
            foreach ($rows as $row) {
                $customSum += max(0.0, (float) ($customPercents[(string) $row['reseller_id']] ?? 0));
            }
        }

        foreach ($rows as $idx => $row) {
            if ($mode === 'custom_percent') {
                $pctInput = max(0.0, (float) ($customPercents[(string) $row['reseller_id']] ?? 0));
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
        return ResellerSharingExpense::create([
            'period_id' => null,
            'range_start_date' => $startDate,
            'range_end_date' => $endDate,
            'category' => trim((string) $data['category']),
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

            foreach ($calc['rows'] as $row) {
                ResellerSharingLine::create([
                    'period_id' => $period->id,
                    'reseller_id' => $row['reseller_id'],
                    'reseller_name' => $row['reseller_name'],
                    'member_revenue' => $row['member_revenue'],
                    'voucher_revenue' => $row['voucher_revenue'],
                    'total_revenue' => $row['total_revenue'],
                    'share_percent' => $row['share_percent'],
                    'expense_share' => $row['expense_share'],
                    'net_amount' => $row['net_amount'],
                ]);
            }

            foreach ($calc['expenses'] as $exp) {
                ResellerSharingExpense::create([
                    'period_id' => $period->id,
                    'range_start_date' => $startDate,
                    'range_end_date' => $endDate,
                    'category' => $exp['category'],
                    'expense_date' => $exp['expense_date'],
                    'amount' => $exp['amount'],
                    'notes' => $exp['notes'],
                    'source_type' => $exp['source_type'],
                    'source_expense_id' => $exp['source_expense_id'] ?? null,
                    'created_by' => $userId,
                ]);
            }

            return $period->fresh(['lines', 'expenses']);
        });
    }
}
