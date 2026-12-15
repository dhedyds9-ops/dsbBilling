<?php

namespace App\Console\Commands\Billing;

use App\Models\Customer\CustomerService;
use App\Services\Billing\ServiceBillingProvisioner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * billing:backfill-hotspot-subscriptions
 *
 * Memasang Subscription (dan invoice periode berjalan) untuk layanan hotspot yang
 * dibuat tanpa melewati wizard provisioning — umumnya hasil import massal Excel.
 *
 * Pipeline tagihan harian (billing:run-automation) hanya membaca tabel
 * `subscriptions`. Selama Subscription belum ada, layanan hotspot tidak akan
 * pernah ditagih sehingga Customer 360 selalu menampilkan "Lunas".
 */
class BackfillHotspotSubscriptions extends Command
{
    protected $signature = 'billing:backfill-hotspot-subscriptions
                            {--dry-run : Tampilkan rencana tanpa mengubah database}
                            {--skip-invoice : Hanya pasang Subscription, tanpa membuat invoice periode ini}
                            {--limit= : Batasi jumlah layanan yang diproses (untuk uji coba)}';

    protected $description = 'Pasang Subscription + invoice periode berjalan untuk layanan hotspot yang belum tertagih';

    public function handle(ServiceBillingProvisioner $provisioner): int
    {
        $dryRun       = (bool) $this->option('dry-run');
        $skipInvoice  = (bool) $this->option('skip-invoice');
        $limit        = $this->option('limit') ? (int) $this->option('limit') : null;
        $systemUserId = 1;

        $query = CustomerService::withoutGlobalScopes()
            ->whereNull('customer_services.deleted_at')
            ->where('customer_services.status', 'active')
            ->whereIn('customer_services.id', function ($sub) {
                $sub->select('customer_service_id')
                    ->from('hotspot_users')
                    ->whereNull('deleted_at')
                    ->whereNotNull('customer_service_id');
            })
            ->whereNotIn('customer_services.id', function ($sub) {
                $sub->select('customer_service_id')
                    ->from('subscriptions')
                    ->whereNull('deleted_at')
                    ->whereNotNull('customer_service_id');
            })
            ->with('serviceProfile')
            ->orderBy('customer_services.id');

        if ($limit) {
            $query->limit($limit);
        }

        $targets = $query->get();

        $this->info('=== Backfill Subscription Hotspot ===');
        $this->info($dryRun ? '[DRY-RUN] Tidak ada perubahan yang disimpan.' : '[LIVE] Perubahan akan disimpan.');
        $this->line('Kandidat layanan hotspot aktif tanpa Subscription: ' . $targets->count());

        if ($targets->isEmpty()) {
            $this->info('Tidak ada yang perlu diperbaiki.');
            return self::SUCCESS;
        }

        if (!$dryRun && !$skipInvoice) {
            $this->warn('Invoice periode berjalan akan dibuat dengan jatuh tempo mengikuti setting billing.due_days.');
        }

        $stats = ['subscription' => 0, 'invoice' => 0, 'skipped' => 0, 'failed' => 0];
        $rows  = [];

        foreach ($targets as $cs) {
            $packageName = $cs->serviceProfile->name ?? '-';
            $price       = (float) ($cs->serviceProfile->base_price ?? 0);

            $rows[] = [
                (string) $cs->id,
                (string) $cs->username,
                $packageName,
                number_format($price, 0, ',', '.'),
            ];

            if ($dryRun) {
                continue;
            }

            try {
                DB::transaction(function () use ($cs, $provisioner, $systemUserId, $skipInvoice, &$stats) {
                    $result = $provisioner->ensure($cs, $systemUserId, !$skipInvoice, null);

                    if (!$result['subscription']) {
                        $stats['skipped']++;
                        return;
                    }
                    if ($result['created_subscription']) {
                        $stats['subscription']++;
                    }
                    if ($result['created_invoice']) {
                        $stats['invoice']++;
                    }
                });
            } catch (Throwable $e) {
                $stats['failed']++;
                $this->error("  x CS #{$cs->id} ({$cs->username}): " . $e->getMessage());
            }
        }

        if ($dryRun) {
            $this->table(['CS ID', 'Username', 'Paket', 'Harga'], $rows);
            $this->comment('[DRY-RUN] Tidak ada data diubah. Jalankan tanpa --dry-run untuk menerapkan.');
            return self::SUCCESS;
        }

        $this->line('');
        $this->table(['Hasil', 'Jumlah'], [
            ['Subscription dipasang', $stats['subscription']],
            ['Invoice periode berjalan dibuat', $stats['invoice']],
            ['Dilewati (paket tanpa harga)', $stats['skipped']],
            ['Gagal', $stats['failed']],
        ]);

        return self::SUCCESS;
    }
}
