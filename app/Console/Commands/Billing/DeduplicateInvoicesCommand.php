<?php

namespace App\Console\Commands\Billing;

use App\Models\Billing\Invoice;
use Illuminate\Console\Command;

class DeduplicateInvoicesCommand extends Command
{
    protected $signature = 'billing:deduplicate-invoices
                            {--force : Terapkan soft-delete pada invoice duplikat belum dibayar (tanpa opsi ini hanya simulasi dry-run)}';

    protected $description = 'Deteksi dan bersihkan invoice duplikat pada periode bulan & layanan yang sama secara aman';

    public function handle(): int
    {
        $apply = (bool) $this->option('force');
        $this->info($apply ? '[LIVE] Membersihkan invoice duplikat...' : '[DRY-RUN] Simulasi deteksi invoice duplikat...');

        $invoices = Invoice::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->whereNotIn('status', ['cancelled', 'void', 'draft'])
            ->whereNotExists(function ($sub) {
                $sub->select('id')
                    ->from('voucher_orders')
                    ->whereColumn('voucher_orders.invoice_id', 'invoices.id');
            })
            ->orderBy('id')
            ->get();

        $singleServiceCustomerIds = \App\Models\Customer\CustomerService::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
            ->whereNull('deleted_at')
            ->selectRaw('customer_id, COUNT(*) as cnt')
            ->groupBy('customer_id')
            ->having('cnt', '<=', 1)
            ->pluck('customer_id')
            ->flip();

        $groups = $invoices->groupBy(function (Invoice $inv) use ($singleServiceCustomerIds) {
            if ($inv->customer_service_id && !$singleServiceCustomerIds->has($inv->customer_id)) {
                $scope = 'cs:' . $inv->customer_service_id;
            } else {
                $scope = 'cust:' . $inv->customer_id;
            }
            $ym = $inv->issue_date ? $inv->issue_date->format('Y-m') : 'unknown';
            $amount = number_format((float) ($inv->total_amount ?? 0), 2, '.', '');
            return "{$scope}|{$ym}|{$amount}";
        });

        $duplicateRows = [];
        $removed = 0;

        foreach ($groups as $key => $items) {
            if ($items->count() <= 1) {
                continue;
            }

            // Pertahankan 1 invoice utama: prioritas paid/partial > punya customer_service_id > ID paling awal
            $sorted = $items->sortBy(function (Invoice $inv) {
                $paidRank = (in_array($inv->status, ['paid', 'partial'], true) || (float) $inv->paid_amount > 0) ? 0 : 1;
                $csRank = $inv->customer_service_id ? 0 : 1;
                return sprintf('%d-%d-%010d', $paidRank, $csRank, $inv->id);
            })->values();

            $keeper = $sorted->first();

            foreach ($sorted->slice(1) as $dup) {
                $hasPayment = in_array($dup->status, ['paid', 'partial'], true)
                    || (float) $dup->paid_amount > 0
                    || $dup->payments()->exists();

                if ($hasPayment) {
                    continue;
                }

                $duplicateRows[] = [
                    'keep_id' => $keeper->id,
                    'keep_no' => $keeper->invoice_number,
                    'dup_id' => $dup->id,
                    'dup_no' => $dup->invoice_number,
                    'customer_id' => $dup->customer_id,
                    'cs_id' => $dup->customer_service_id ?? '-',
                    'amount' => $dup->total_amount,
                    'period' => $dup->issue_date?->format('Y-m') ?? '-',
                ];

                if ($apply) {
                    $dup->delete();
                    $removed++;
                }
            }
        }

        if (empty($duplicateRows)) {
            $this->info('Tidak ditemukan invoice duplikat yang belum dibayar.');
            return self::SUCCESS;
        }

        $this->table(
            ['Keep ID', 'Keep No', 'Dup ID', 'Dup No', 'Cust ID', 'Service ID', 'Total', 'Periode'],
            $duplicateRows
        );

        if ($apply) {
            $this->info("Selesai: {$removed} invoice duplikat berhasil di-soft-delete.");
        } else {
            $this->comment('Total kandidat duplikat: ' . count($duplicateRows) . '. Jalankan ulang dengan --force untuk menghapusnya secara aman.');
        }

        return self::SUCCESS;
    }
}
