<?php

namespace App\Console\Commands\Billing;

use App\Models\Billing\Invoice;
use App\Models\Billing\Subscription;
use App\Models\Customer\CustomerService;
use Illuminate\Console\Command;

/**
 * billing:diagnose
 *
 * Diagnostik isolir untuk satu layanan pelanggan. Menampilkan semua faktor yang
 * dipakai engine isolir (SSOT: BillingAutomationService) sehingga bisa dijelaskan
 * kenapa sebuah layanan terisolir atau justru TIDAK terisolir.
 *
 * Contoh:
 *   php artisan billing:diagnose nursih
 *   php artisan billing:diagnose --customer-service=123
 */
class DiagnoseBilling extends Command
{
    protected $signature = 'billing:diagnose
                            {username? : Username layanan (hotspot/PPPoE)}
                            {--cs= : ID CustomerService secara langsung (alternatif username)}';

    protected $description = 'Diagnostik isolir: tampilkan status layanan, invoice terbuka, jatuh tempo, grace period, dan alasan terisolir/tidak';

    public function handle(): int
    {
        $customerService = $this->resolveCustomerService();

        if (!$customerService) {
            $this->error('Layanan tidak ditemukan. Cek kembali username atau gunakan --cs={id}.');
            return self::FAILURE;
        }

        $today = now()->startOfDay();
        $dueDays = (int) \App\Models\Setting::getValue('billing.due_days', 7);
        $graceDays = (int) \App\Models\Setting::getValue('billing.grace_period_days', 0);

        $this->line('');
        $this->info('=== DIAGNOSTIK ISOLIR ===');
        $this->line('Waktu      : ' . now()->format('Y-m-d H:i:s'));
        $this->line('Hari ini   : ' . $today->format('Y-m-d'));

        $this->line('');
        $this->info('Layanan');
        $this->table(
            ['Field', 'Nilai'],
            [
                ['CustomerService ID', $customerService->id],
                ['Customer ID',        $customerService->customer_id],
                ['Username',           $customerService->username ?? '-'],
                ['Status layanan',     $customerService->status ?? '-'],
                ['Reseller ID',        $customerService->reseller_id ?? '-'],
                ['Branch ID',          $customerService->branch_id ?? '-'],
                ['Suspended at',       optional($customerService->suspended_at)->format('Y-m-d H:i') ?? '-'],
            ]
        );

        // ── Invoice terbuka ────────────────────────────────────────────────────
        $invoices = Invoice::withoutGlobalScopes()
            ->where('customer_id', $customerService->customer_id)
            ->whereIn('status', Invoice::OUTSTANDING_STATUSES)
            ->orderBy('due_date')
            ->get();

        $this->line('');
        $this->info('Invoice terbuka (status dianggap terutang: ' . implode(', ', Invoice::OUTSTANDING_STATUSES) . ')');

        if ($invoices->isEmpty()) {
            $this->warn('  Tidak ada invoice terbuka untuk pelanggan ini.');
            $this->warn('  → Pastikan tagihan sudah diterbitkan. Tanpa invoice terbuka, engine tidak akan mengisolir.');
        } else {
            $rows = [];
            foreach ($invoices as $inv) {
                $pastDue = $inv->due_date && $inv->due_date->lt($today);
                $rows[] = [
                    $inv->id,
                    $inv->invoice_number,
                    $inv->status,
                    optional($inv->due_date)->format('Y-m-d') ?? '-',
                    $pastDue ? 'YA' : 'tidak',
                    $inv->hasActiveGracePeriod() ? 'AKTIF' : 'tidak',
                    $inv->customer_service_id ?? 'null',
                ];
            }
            $this->table(
                ['ID', 'No Invoice', 'Status', 'Due Date', 'Lewat jatuh tempo?', 'Grace/Janji Bayar?', 'CS ID'],
                $rows
            );
        }

        // ── Subscription ───────────────────────────────────────────────────────
        $subscription = Subscription::withoutGlobalScopes()
            ->where('customer_service_id', $customerService->id)
            ->first();

        $this->line('');
        $this->info('Subscription');
        $this->table(
            ['Field', 'Nilai'],
            [
                ['Status',             $subscription->status ?? '(tidak ada)'],
                ['Billing cycle',      $subscription->billing_cycle ?? '-'],
                ['Next billing date',  optional($subscription?->next_billing_date)->format('Y-m-d') ?? '-'],
                ['Last billing date',  optional($subscription?->last_billing_date)->format('Y-m-d') ?? '-'],
            ]
        );

        // ── Setting terkait ────────────────────────────────────────────────────
        $this->line('');
        $this->info('Setting terkait');
        $this->table(
            ['Key', 'Nilai'],
            [
                ['billing.due_days',          $dueDays],
                ['billing.grace_period_days', $graceDays],
            ]
        );

        // ── Kesimpulan ─────────────────────────────────────────────────────────
        $this->line('');
        $this->info('=== KESIMPULAN ===');

        if (!$customerService->status || $customerService->status !== 'active') {
            $this->warn("Status layanan bukan 'active' => engine tidak menyasar layanan ini (sudah terisolir / nonaktif).");
        }

        $reasons = [];
        $miickable = $invoices->filter(fn ($inv) => $inv->due_date && $inv->due_date->lt($today) && !$inv->hasActiveGracePeriod());

        if ($miickable->isEmpty()) {
            if ($invoices->isEmpty()) {
                $reasons[] = 'Tidak ada invoice terbuka.';
            } else {
                $reasons[] = 'Tidak ada invoice yang melewati tanggal jatuh tempo (due_date < hari ini) tanpa grace period.';
                $reasons[] = 'Catatan: jatuh tempo HARI INI belum diisolir — engine memakai due_date < startOfDay (isolir efektif H+1).';
            }
            $this->warn('Layanan ini TIDAK akan diisolir oleh engine saat ini. Alasan:');
            foreach ($reasons as $r) {
                $this->line('  - ' . $r);
            }
        } else {
            $this->info('Layanan ini MEMENUHI syarat isolir (ada tagihan lewat jatuh tempo tanpa grace period).');
            $this->line('  Invoice pemicu isolir: ' . $miickable->pluck('invoice_number')->implode(', '));
            if ($customerService->status === 'active') {
                $this->line('  Jalankan: php artisan billing:auto-suspend   (untuk memproses isolir segera)');
            }
        }

        return self::SUCCESS;
    }

    private function resolveCustomerService(): ?CustomerService
    {
        $csId = $this->option('cs');
        if ($csId) {
            return CustomerService::withoutGlobalScopes()->find((int) $csId);
        }

        $username = $this->argument('username');
        if (!$username) {
            return null;
        }

        return CustomerService::withoutGlobalScopes()
            ->where('username', $username)
            ->first();
    }
}
