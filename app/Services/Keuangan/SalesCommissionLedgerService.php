<?php

namespace App\Services\Keuangan;

use App\Models\Billing\Invoice;
use App\Models\CRM\Customer;
use App\Models\Keuangan\SalesCommissionEntry;
use App\Models\Keuangan\SalesCommissionPayout;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Single Source of Truth untuk BUKU & PENCAIRAN komisi SALES.
 *
 * - Akrual: setiap invoice yang LUNAS milik pelanggan dengan `sales_id` menghasilkan
 *   satu entri komisi (idempotent per invoice).
 * - Saldo sales = total entri berstatus `unpaid`.
 * - Pencairan (payout) menandai entri `unpaid` menjadi `paid` dan mencatat satu batch payout.
 *
 * Nominal komisi dihitung oleh SalesCommissionService (persen efektif × harga jual).
 */
class SalesCommissionLedgerService
{
    public function __construct(
        protected SalesCommissionService $commissionService,
    ) {
    }

    /**
     * Akrual komisi untuk satu invoice yang sudah lunas (idempotent).
     * Mengembalikan entri baru, atau null bila tidak ada sales / sudah pernah diakru / komisi 0.
     */
    public function accrueForInvoice(Invoice $invoice, ?int $userId = null, ?string $entryDate = null): ?SalesCommissionEntry
    {
        if (!$invoice->id || !$invoice->customer_id) {
            return null;
        }

        if (SalesCommissionEntry::where('invoice_id', $invoice->id)->exists()) {
            return null;
        }

        $customer = Customer::withoutGlobalScopes()->with('sales')->find($invoice->customer_id);
        $sales = $customer?->sales;
        if (!$sales) {
            return null;
        }

        $base = (float) $invoice->total_amount;
        $amount = $this->commissionService->calculateCommission($base, $sales);
        if ($amount <= 0) {
            return null;
        }

        $percent = $this->commissionService->resolveEffectivePercent($sales);
        $label = $invoice->invoice_number ?: ('#' . $invoice->id);

        return SalesCommissionEntry::create([
            'sales_id' => $sales->id,
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'entry_date' => $entryDate ?: now()->toDateString(),
            'description' => 'Komisi invoice ' . $label . ($customer->name ? ' - ' . $customer->name : ''),
            'base_amount' => $base,
            'percent' => $percent,
            'amount' => $amount,
            'status' => SalesCommissionEntry::STATUS_UNPAID,
            'source_type' => 'auto_invoice',
            'created_by' => $userId,
        ]);
    }

    /**
     * Sinkronisasi/backfill: buat entri komisi untuk semua invoice lunas yang belum punya entri.
     * Berguna bila sales ditunjuk setelah pelanggan membayar. Mengembalikan jumlah entri baru.
     */
    public function reconcile(?string $startDate = null, ?string $endDate = null, ?int $userId = null): int
    {
        $query = Invoice::withoutGlobalScopes()
            ->whereIn('status', ['paid', 'success', 'lunas'])
            ->whereNotNull('customer_id')
            ->whereHas('customer', fn ($q) => $q->withoutGlobalScopes()->whereNotNull('sales_id'))
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('sales_commission_entries')
                    ->whereColumn('sales_commission_entries.invoice_id', 'invoices.id');
            })
            ->with(['payments' => fn ($p) => $p->withoutGlobalScopes()->where('status', 'success')->orderByDesc('paid_at')]);

        if ($startDate && $endDate) {
            $start = Carbon::parse($startDate)->startOfDay();
            $end = Carbon::parse($endDate)->endOfDay();
            $query->whereHas('payments', fn ($p) => $p->withoutGlobalScopes()
                ->where('status', 'success')
                ->whereBetween('paid_at', [$start, $end]));
        }

        $created = 0;
        foreach ($query->get() as $invoice) {
            $paidAt = $invoice->payments->first()?->paid_at;
            if ($this->accrueForInvoice($invoice, $userId, $paidAt ? $paidAt->toDateString() : null)) {
                $created++;
            }
        }

        return $created;
    }

    /**
     * Rekap komisi per sales: total diperoleh, sudah dibayar, dan outstanding.
     */
    public function getSalesSummary(?string $search = null): Collection
    {
        $aggregate = SalesCommissionEntry::query()
            ->when($search !== null && trim($search) !== '', function ($q) use ($search) {
                $q->whereHas('sales', fn ($s) => $s->where('name', 'like', '%' . trim($search) . '%'));
            })
            ->selectRaw('sales_id')
            ->selectRaw("SUM(CASE WHEN status = 'unpaid' THEN amount ELSE 0 END) as unpaid_total")
            ->selectRaw("SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) as paid_total")
            ->selectRaw('COUNT(*) as entry_count')
            ->selectRaw('MAX(entry_date) as last_entry_date')
            ->groupBy('sales_id')
            ->get();

        if ($aggregate->isEmpty()) {
            return collect();
        }

        $names = User::whereIn('id', $aggregate->pluck('sales_id'))->pluck('name', 'id');

        return $aggregate
            ->map(fn ($row) => [
                'sales_id' => (int) $row->sales_id,
                'sales_name' => (string) ($names[$row->sales_id] ?? ('Sales #' . $row->sales_id)),
                'unpaid_total' => round((float) $row->unpaid_total, 2),
                'paid_total' => round((float) $row->paid_total, 2),
                'entry_count' => (int) $row->entry_count,
                'last_entry_date' => $row->last_entry_date,
            ])
            ->sortByDesc('unpaid_total')
            ->values();
    }

    /**
     * Rincian entri komisi milik satu sales (untuk panel detail).
     */
    public function getEntries(int $salesId, ?string $status = null): Collection
    {
        return SalesCommissionEntry::with(['customer:id,name,code', 'invoice:id,invoice_number,status', 'payout:id,code'])
            ->where('sales_id', $salesId)
            ->when($status !== null && $status !== '' && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Total ringkas seluruh buku komisi sales.
     */
    public function getTotals(): array
    {
        $row = SalesCommissionEntry::query()
            ->selectRaw("SUM(CASE WHEN status = 'unpaid' THEN amount ELSE 0 END) as unpaid_total")
            ->selectRaw("SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) as paid_total")
            ->selectRaw('COUNT(*) as entry_count')
            ->selectRaw('COUNT(DISTINCT sales_id) as sales_count')
            ->first();

        return [
            'unpaid_total' => round((float) ($row->unpaid_total ?? 0), 2),
            'paid_total' => round((float) ($row->paid_total ?? 0), 2),
            'entry_count' => (int) ($row->entry_count ?? 0),
            'sales_count' => (int) ($row->sales_count ?? 0),
        ];
    }

    /**
     * Cairkan seluruh komisi berstatus `unpaid` milik satu sales menjadi satu batch payout.
     */
    public function payOut(int $salesId, array $input, int $userId): SalesCommissionPayout
    {
        return DB::transaction(function () use ($salesId, $input, $userId) {
            $sales = User::find($salesId);
            if (!$sales) {
                throw ValidationException::withMessages(['payout' => 'Sales tidak ditemukan.']);
            }

            $unpaid = SalesCommissionEntry::where('sales_id', $salesId)
                ->where('status', SalesCommissionEntry::STATUS_UNPAID)
                ->get();

            $total = round((float) $unpaid->sum('amount'), 2);
            if ($unpaid->isEmpty() || $total <= 0) {
                throw ValidationException::withMessages(['payout' => 'Tidak ada komisi belum dibayar untuk sales ini.']);
            }

            $payout = SalesCommissionPayout::create([
                'code' => 'SCP-' . now()->format('YmdHis'),
                'sales_id' => $salesId,
                'total_amount' => $total,
                'entry_count' => $unpaid->count(),
                'payout_date' => !empty($input['payout_date']) ? $input['payout_date'] : now()->toDateString(),
                'method' => !empty($input['method']) ? trim((string) $input['method']) : 'cash',
                'notes' => isset($input['notes']) ? trim((string) $input['notes']) : null,
                'created_by' => $userId,
            ]);

            SalesCommissionEntry::whereIn('id', $unpaid->pluck('id'))
                ->update([
                    'status' => SalesCommissionEntry::STATUS_PAID,
                    'payout_id' => $payout->id,
                ]);

            return $payout;
        });
    }

    /**
     * Batalkan batch payout: kembalikan entri menjadi `unpaid` dan hapus catatan payout.
     */
    public function voidPayout(int $payoutId): bool
    {
        return DB::transaction(function () use ($payoutId) {
            $payout = SalesCommissionPayout::find($payoutId);
            if (!$payout) {
                return false;
            }

            SalesCommissionEntry::where('payout_id', $payout->id)
                ->update([
                    'status' => SalesCommissionEntry::STATUS_UNPAID,
                    'payout_id' => null,
                ]);

            return (bool) $payout->delete();
        });
    }

    /**
     * Riwayat batch payout (opsional difilter per sales).
     */
    public function getPayouts(?int $salesId = null): Collection
    {
        return SalesCommissionPayout::with(['sales:id,name', 'createdBy:id,name'])
            ->when($salesId, fn ($q) => $q->where('sales_id', $salesId))
            ->orderByDesc('payout_date')
            ->orderByDesc('id')
            ->get();
    }
}
