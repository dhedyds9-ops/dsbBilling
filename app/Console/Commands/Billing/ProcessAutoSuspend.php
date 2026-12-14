<?php

namespace App\Console\Commands\Billing;

use App\Services\Billing\BillingAutomationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ProcessAutoSuspend extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'billing:auto-suspend';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Proses isolir otomatis untuk tagihan jatuh tempo (Engine Isolir)';

    /**
     * Execute the console command.
     *
     * Delegasi penuh ke BillingAutomationService (SSOT engine isolir) agar
     * logika isolir hanya hidup di satu tempat.
     */
    public function handle(BillingAutomationService $engine): int
    {
        $this->info('Memulai pengecekan tagihan jatuh tempo...');
        Log::info('Cron: Memulai proses auto-suspend.');

        $marked = $engine->markOverdueInvoices();
        $stats  = $engine->suspendOverdueCustomers();

        $this->info('Proses Auto-Suspend selesai.');
        $this->info("Invoice ditandai overdue: {$marked}");
        $this->info("Total diisolir: {$stats['suspended']}, Dilewati: {$stats['skipped']}, Gagal: {$stats['failed']}");

        if (!empty($stats['errors'])) {
            foreach ($stats['errors'] as $error) {
                $this->error($error);
            }
        }

        Log::info('Cron: Proses auto-suspend selesai.', [
            'marked_overdue' => $marked,
            'suspended'      => $stats['suspended'],
            'skipped'        => $stats['skipped'],
            'failed'         => $stats['failed'],
        ]);

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
