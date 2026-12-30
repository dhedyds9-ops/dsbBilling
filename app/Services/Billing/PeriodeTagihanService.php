<?php

namespace App\Services\Billing;

use App\Models\Billing\Invoice;
use App\Models\Billing\Subscription;
use App\Repositories\Billing\InvoiceRepository;
use App\Repositories\Billing\InvoiceItemRepository;
use App\Repositories\Billing\SubscriptionRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Src\Domain\Billing\Events\InvoiceBatchGeneratedEvent;

class PeriodeTagihanService
{
    public function __construct(
        protected InvoiceRepository $invoiceRepository,
        protected InvoiceItemRepository $invoiceItemRepository,
        protected SubscriptionRepository $subscriptionRepository,
    ) {}

    protected function invoiceBase(?string $search, array $filters): \Illuminate\Database\Eloquent\Builder
    {
        $query = Invoice::query()
            ->leftJoin('users as customers', 'invoices.customer_id', '=', 'customers.id')
            ->leftJoin('subscriptions', 'invoices.customer_id', '=', 'subscriptions.customer_id')
            ->leftJoin('customer_services', 'subscriptions.customer_service_id', '=', 'customer_services.id')
            ->leftJoin('users as creators', 'invoices.created_by', '=', 'creators.id')
            ->select([
                'invoices.id',
                'invoices.customer_id',
                'invoices.invoice_number',
                'invoices.issue_date',
                'invoices.due_date',
                'invoices.total_amount',
                'invoices.paid_amount',
                'invoices.status',
                'invoices.created_by',
                'customers.name as customer_name',
                'customer_services.service_profile_id as package_id',
                'customer_services.id as customer_service_id',
            ]);

        if ($search) {
            $query->where(function ($sq) use ($search) {
                $sq->where('invoices.invoice_number', 'like', "%{$search}%")
                   ->orWhere('customers.name', 'like', "%{$search}%");
            });
        }
        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $query->where('invoices.status', $filters['status']);
        }
        if (!empty($filters['start_date'])) {
            $query->whereDate('invoices.issue_date', '>=', $filters['start_date']);
        }
        if (!empty($filters['end_date'])) {
            $query->whereDate('invoices.issue_date', '<=', $filters['end_date']);
        }
        if (empty($filters['start_date']) && empty($filters['end_date'])) {
            if (!empty($filters['tahun']) && $filters['tahun'] !== 'all') {
                $query->whereYear('invoices.issue_date', (int)$filters['tahun']);
            }
        }
        if (!empty($filters['bulan']) && $filters['bulan'] !== 'all') {
            $query->whereMonth('invoices.issue_date', (int)$filters['bulan']);
        }
        if (!empty($filters['sales_id'])) {
            $query->whereExists(function ($sq) use ($filters) {
                $sq->select(DB::raw(1))
                    ->from('customer_services as cs_sales')
                    ->whereRaw('cs_sales.customer_id = invoices.customer_id')
                    ->where('cs_sales.created_by', $filters['sales_id']);
            });
        }
        if (!empty($filters['reseller_id']) && $filters['reseller_id'] !== 'all') {
            $resellerId = $filters['reseller_id'];
            $query->where(function ($sq) use ($resellerId) {
                $sq->where('invoices.reseller_id', $resellerId)
                   ->orWhere('invoices.created_by', $resellerId)
                   ->orWhere('customers.reseller_id', $resellerId)
                   ->orWhere('customers.created_by', $resellerId);
            });
        }
        if (!empty($filters['package_id'])) {
            $query->whereExists(function ($sq) use ($filters) {
                $sq->select(DB::raw(1))
                    ->from('invoice_items as ii')
                    ->whereRaw('ii.invoice_id = invoices.id')
                    ->where('ii.package_id', $filters['package_id']);
            });
        }
        if (!empty($filters['router_id'])) {
            $query->whereExists(function ($sq) use ($filters) {
                $sq->select(DB::raw(1))
                    ->from('customer_services as cs_router')
                    ->leftJoin('pppoe_users as pu', 'cs_router.id', '=', 'pu.customer_service_id')
                    ->leftJoin('hotspot_users as hu', 'cs_router.id', '=', 'hu.customer_service_id')
                    ->leftJoin('nas_devices as nd_p', 'pu.nas_device_id', '=', 'nd_p.id')
                    ->leftJoin('nas_devices as nd_h', 'hu.nas_device_id', '=', 'nd_h.id')
                    ->whereRaw('cs_router.customer_id = invoices.customer_id')
                    ->where(function ($qq) use ($filters) {
                        $qq->where('nd_p.id', $filters['router_id'])
                           ->orWhere('nd_h.id', $filters['router_id']);
                    });
            });
        }

        // Eksklusikan invoice dari pembelian voucher
        $query->whereNotExists(function ($sub) {
            $sub->select('id')
                ->from('voucher_orders')
                ->whereColumn('voucher_orders.invoice_id', 'invoices.id');
        });

        return $query;
    }

    public function aggregatePeriode(array $filters, ?string $search, string $sort, string $dir): Collection
    {
        $base = $this->invoiceBase($search, $filters);
        $driver = DB::connection()->getDriverName();
        $yearSql = $driver === 'sqlite' ? "CAST(strftime('%Y', issue_date) AS INTEGER)" : "YEAR(issue_date)";
        $monthSql = $driver === 'sqlite' ? "CAST(strftime('%m', issue_date) AS INTEGER)" : "MONTH(issue_date)";

        $raw = DB::query()
            ->select([
                DB::raw("$yearSql as tahun"),
                DB::raw("$monthSql as bulan"),
                DB::raw("COUNT(DISTINCT id) as jumlah_invoice"),
                DB::raw("COALESCE(SUM(total_amount), 0) as total_tagihan"),
                DB::raw("COALESCE(SUM(paid_amount), 0) as sudah_dibayar"),
                DB::raw("COALESCE(SUM(CASE WHEN status = 'paid' THEN total_amount ELSE 0 END), 0) as total_lunas"),
                DB::raw("COALESCE(SUM(total_amount), 0) - COALESCE(SUM(paid_amount), 0) as belum_dibayar"),
                DB::raw("SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid_count"),
                DB::raw("SUM(CASE WHEN status = 'overdue' THEN 1 ELSE 0 END) as overdue_count"),
            ])
            ->from(DB::raw("({$base->toSql()}) as inv_base"))
            ->mergeBindings($base->getQuery())
            ->groupBy('tahun', 'bulan');

        if (empty($filters['start_date']) && empty($filters['end_date'])) {
            if (!empty($filters['tahun']) && $filters['tahun'] !== 'all') {
                $raw->having('tahun', (int)$filters['tahun']);
            }
        }
        if (!empty($filters['bulan']) && $filters['bulan'] !== 'all') {
            $raw->having('bulan', (int)$filters['bulan']);
        }

        $sortCol = match ($sort) {
            'tahun' => 'tahun',
            'bulan' => 'bulan',
            'jumlah_invoice' => 'jumlah_invoice',
            'total_tagihan' => 'total_tagihan',
            'sudah_dibayar' => 'sudah_dibayar',
            'belum_dibayar' => 'belum_dibayar',
            'overdue_count' => 'overdue_count',
            default => 'tahun',
        };
        $sortDir = strtolower($dir) === 'asc' ? 'asc' : 'desc';

        $rows = $raw->orderBy($sortCol, $sortDir)->get();

        return $rows->map(function ($r) {
            $r->lunas_pct = $r->total_tagihan > 0
                ? (int) round(($r->sudah_dibayar / $r->total_tagihan) * 100)
                : 0;
            $r->label_periode = $this->periodeLabel((int)$r->tahun, (int)$r->bulan);
            return $r;
        });
    }

    protected function periodeLabel(int $tahun, int $bulan): string
    {
        $namaBulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        return ($namaBulan[$bulan] ?? $bulan) . ' ' . $tahun;
    }

    public function summary(array $filters): array
    {
        $base = $this->invoiceBase(null, $filters);
        $agg = DB::query()
            ->select([
                DB::raw("COUNT(DISTINCT id) as total_invoice"),
                DB::raw("COALESCE(SUM(total_amount), 0) as total_tagihan"),
                DB::raw("COALESCE(SUM(CASE WHEN status IN ('unpaid','partial','pending') THEN (total_amount - paid_amount) ELSE 0 END), 0) as belum_bayar"),
                DB::raw("COALESCE(SUM(paid_amount), 0) as sudah_bayar"),
                DB::raw("COALESCE(SUM(CASE WHEN status = 'overdue' THEN (total_amount - paid_amount) ELSE 0 END), 0) as overdue"),
            ])
            ->from(DB::raw("({$base->toSql()}) as inv_base"))
            ->mergeBindings($base->getQuery())
            ->first();

        return [
            'total_tagihan' => (float)($agg->total_tagihan ?? 0),
            'belum_bayar' => (float)($agg->belum_bayar ?? 0),
            'sudah_bayar' => (float)($agg->sudah_bayar ?? 0),
            'lunas' => (float)($agg->sudah_bayar ?? 0),
            'overdue' => (float)($agg->overdue ?? 0),
        ];
    }

    public function generateForPeriod(int $tahun, int $bulan, int $userId): array
    {
        return DB::transaction(function () use ($tahun, $bulan, $userId) {
            $subs = Subscription::with(['customer', 'customerService', 'customerService.serviceProfile'])
                ->where('status', 'active')
                ->get();

            $createdIds = collect();
            $totalAmount = 0;

            foreach ($subs as $sub) {
                try {
                    $invoice = $this->ensureInvoiceForPeriod($sub, $tahun, $bulan, $userId);
                    if ($invoice) {
                        $createdIds->push($invoice->id);
                        $totalAmount += (float) $invoice->total_amount;
                    }
                } catch (\Throwable $e) {
                    Log::warning('Generate invoice periode gagal', [
                        'sub_id' => $sub->id,
                        'err' => $e->getMessage(),
                    ]);
                }
            }

            try {
                Event::dispatch(new InvoiceBatchGeneratedEvent(
                    tahun: $tahun,
                    bulan: $bulan,
                    invoiceIds: $createdIds,
                    generatedByUserId: $userId,
                    totalGenerated: $createdIds->count(),
                    totalAmount: $totalAmount,
                ));
            } catch (\Throwable $e) {
                Log::warning('InvoiceBatchGeneratedEvent dispatch failed', ['err' => $e->getMessage()]);
            }

            return [
                'count' => $createdIds->count(),
                'ids' => $createdIds->all(),
                'total_amount' => $totalAmount,
            ];
        });
    }

    protected function ensureInvoiceForPeriod($sub, int $tahun, int $bulan, int $userId)
    {
        $sub = Subscription::withoutGlobalScopes()
            ->with(['customer', 'customerService', 'customerService.serviceProfile'])
            ->whereKey($sub->id)
            ->lockForUpdate()
            ->first();

        if (!$sub || $sub->status !== 'active') {
            return null;
        }

        $start = \Illuminate\Support\Carbon::create($tahun, $bulan, 1, 0, 0, 0);
        $end = $start->copy()->endOfMonth();

        $invoiceService = app(InvoiceService::class);
        $invoiceService->lockBillingScope(
            (int) $sub->customer_id,
            $sub->customer_service_id ? (int) $sub->customer_service_id : null
        );

        $alreadyBilledThisPeriod = $sub->last_billing_date
            && $sub->last_billing_date->format('Y-m') === $start->format('Y-m');
        if ($alreadyBilledThisPeriod) {
            return null;
        }

        $existing = $invoiceService->findExistingInvoiceForServicePeriod(
            (int) $sub->customer_id,
            $sub->customer_service_id ? (int) $sub->customer_service_id : null,
            $start
        );
        if ($existing) {
            return null;
        }

        $profile = $sub->customerService?->serviceProfile;
        
        // Use recurring price from subscription if available, otherwise fallback to profile price
        $baseAmount = (float)($sub->recurring_price ?? $profile?->base_price ?? $profile?->promo_price ?? 0);
        if ($baseAmount <= 0) {
            return null;
        }

        // Determine issue_date and calculate prorate if applicable
        $issueDate = $start->copy();
        $amount = $baseAmount;
        $isProrated = false;
        $notes = '';

        if ($sub->start_date && $sub->start_date->year == $tahun && $sub->start_date->month == $bulan) {
            // Subscription started in this exact month
            $issueDate = $sub->start_date->copy();
            
            // Check if prorata is enabled
            if ($profile && $profile->prorata_billing) {
                $daysInMonth = $start->daysInMonth;
                $activeDays = $end->diffInDays($issueDate) + 1; // inclusive
                $amount = round(($baseAmount / $daysInMonth) * $activeDays);
                $isProrated = true;
                $notes = " (Prorata $activeDays/$daysInMonth Hari)";
            }
        }

        $prefix = 'INV-' . $tahun . str_pad($bulan, 2, '0', STR_PAD_LEFT) . '-';
        $invoiceNumber = $prefix . str_pad(Invoice::withTrashed()->count() + 1, 6, '0', STR_PAD_LEFT);
        if (Invoice::withTrashed()->where('invoice_number', $invoiceNumber)->exists()) {
            $invoiceNumber = $prefix . strtoupper(Str::random(6));
        }

        // Due date mengikuti SSOT global: billing.due_days (default 7 hari), sama seperti
        // InvoiceService::createInvoice() dan GenerateInvoiceJob agar tidak ada drift.
        $dueDays = (int) \App\Models\Setting::getValue('billing.due_days', 7);
        $dueDate = $issueDate->copy()->addDays($dueDays);

        $invoice = $this->invoiceRepository->create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $sub->customer_id,
            'contract_id' => $sub->contract_id ?? null,
            'customer_service_id' => $sub->customer_service_id ?? null,
            'invoice_number' => $invoiceNumber,
            'issue_date' => $issueDate,
            'due_date' => $dueDate,
            'total_amount' => $amount,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'status' => 'unpaid',
            'reseller_id' => $sub->customerService?->reseller_id ?? $sub->customer?->reseller_id,
            'branch_id' => $sub->customerService?->branch_id ?? $sub->customer?->branch_id,
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);

        // SSOT settlement pricing: sama seperti InvoiceService::buildInvoiceItemRows
        // & GenerateInvoiceJob agar laporan komisi (fee_seller) tidak nol.
        $commissionSvc = app(\App\Services\Keuangan\ResellerCommissionService::class);
        $ownerSettlement = (float) ($profile?->owner_settlement_price ?: $profile?->owner_price ?? 0);
        $branchSettlement = (float) ($profile?->branch_settlement_price ?? 0);
        $rawResellerSettlement = (float) ($profile?->reseller_settlement_price ?: $profile?->reseller_price ?? 0);
        $resellerUser = $invoice->reseller_id ? \App\Models\User::find($invoice->reseller_id) : null;
        $resellerSettlement = $invoice->reseller_id
            ? $commissionSvc->resolveResellerSettlementPrice($amount, $rawResellerSettlement, $resellerUser)
            : $rawResellerSettlement;

        $this->invoiceItemRepository->create([
            'uuid' => (string) Str::uuid(),
            'invoice_id' => $invoice->id,
            'description' => 'Tagihan ' . $this->periodeLabel($tahun, $bulan)
                . ' - ' . ($profile?->name ?? 'Paket Langganan') . $notes,
            'quantity' => 1,
            'unit_price' => $amount,
            'owner_settlement_price' => $ownerSettlement,
            'branch_settlement_price' => $branchSettlement,
            'reseller_settlement_price' => $resellerSettlement,
            'subtotal' => $amount,
            'package_id' => $profile?->id ?? null,
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);

        // Sinkronkan anchor penagihan Subscription agar GenerateInvoiceJob tidak menerbitkan tagihan ulang
        $nextBilling = $sub->next_billing_date ? $sub->next_billing_date->copy() : $issueDate->copy();
        if (!$sub->next_billing_date || $nextBilling->lessThanOrEqualTo($issueDate)) {
            $nextBilling = Subscription::advanceCycleDate($issueDate, $sub->billing_cycle);
        }

        $subUpdates = ['next_billing_date' => $nextBilling];
        if (!$sub->last_billing_date || $sub->last_billing_date->lessThan($issueDate)) {
            $subUpdates['last_billing_date'] = $issueDate;
        }
        $sub->update($subUpdates);

        return $invoice;
    }

    public function sendWaBulk(array $invoiceIds): int
    {
        $count = 0;
        $invoices = Invoice::with('customer')->whereIn('id', $invoiceIds)->get();
        $waService = app(\App\Services\Notifications\WhatsApp\WhatsAppNotificationService::class);

        foreach ($invoices as $inv) {
            if (!empty($inv->customer?->phone)) {
                try {
                    $waService->notifyInvoiceCreated($inv);
                    $count++;
                } catch (\Throwable $e) {
                    Log::warning("Gagal kirim WA invoice #{$inv->id}: " . $e->getMessage());
                }
            }
        }
        return $count;
    }

    public function exportCsv($rows): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $filename = 'periode_tagihan_' . date('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Periode', 'Jumlah Invoice', 'Total Tagihan',
                'Sudah Dibayar', 'Belum Dibayar', 'Lunas (%)', 'Overdue',
            ]);
            foreach ($rows as $r) {
                fputcsv($handle, [
                    $r->label_periode ?? ($r->tahun . '-' . $r->bulan),
                    $r->jumlah_invoice,
                    (string)$r->total_tagihan,
                    (string)$r->sudah_dibayar,
                    (string)$r->belum_dibayar,
                    ($r->lunas_pct ?? 0) . '%',
                    (string)($r->overdue_count ?? 0),
                ]);
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }
}
