<?php

namespace App\Services\Billing;

use App\Jobs\Billing\GenerateInvoiceJob;
use App\Jobs\Billing\ReactivateCustomerJob;
use App\Models\Billing\Invoice;
use App\Models\Billing\Subscription;
use App\Models\Customer\CustomerService;
use App\Services\ISP\ISPProvisioningService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BillingAutomationService
{
    public function __construct(
        private ISPProvisioningService $provisioningService
    ) {}

    public function generateInvoicesForDueSubscriptions(): void
    {
        $subscriptions = Subscription::where('status', 'active')
            ->where('next_billing_date', '<=', now())
            ->get();

        foreach ($subscriptions as $subscription) {
            GenerateInvoiceJob::dispatch($subscription);
        }
    }

    /**
     * Tandai invoice yang belum lunas dan sudah lewat jatuh tempo sebagai overdue.
     *
     * SSOT penandaan status overdue — dipakai oleh engine isolir dan pipeline
     * otomasi billing harian agar tidak ada drift status antar jalur.
     *
     * @return int jumlah invoice yang (akan) ditandai overdue
     */
    public function markOverdueInvoices(bool $dryRun = false): int
    {
        $query = Invoice::where('status', 'unpaid')
            ->where('due_date', '<', now()->startOfDay());

        $count = (clone $query)->count();

        if ($dryRun || $count === 0) {
            return $count;
        }

        $query->update(['status' => 'overdue', 'updated_at' => now()]);

        return $count;
    }

    /**
     * Engine isolir SSOT: isolir seluruh layanan aktif dari invoice yang lewat
     * jatuh tempo. Enforcement jaringan (soft/hard, PoD, notifikasi WhatsApp)
     * didelegasikan ke ISPProvisioningService::suspendCustomerService() sehingga
     * tidak ada jalur isolir yang menyimpang. Grace period (janji bayar) dihormati
     * per invoice.
     *
     * @return array{scanned:int,suspended:int,skipped:int,failed:int,errors:array<int,string>}
     */
    public function suspendOverdueCustomers(bool $dryRun = false): array
    {
        $stats = [
            'scanned'   => 0,
            'suspended' => 0,
            'skipped'   => 0,
            'failed'    => 0,
            'errors'    => [],
        ];

        $invoices = Invoice::with(['customer'])
            ->whereIn('status', Invoice::OUTSTANDING_STATUSES)
            ->where('due_date', '<', now()->startOfDay())
            ->get();

        $stats['scanned'] = $invoices->count();

        foreach ($invoices as $invoice) {
            $this->suspendServicesForInvoice($invoice, $stats, $dryRun);
        }

        Log::info('BillingAutomation suspendOverdueCustomers selesai', [
            'scanned'   => $stats['scanned'],
            'suspended' => $stats['suspended'],
            'skipped'   => $stats['skipped'],
            'failed'    => $stats['failed'],
            'dry_run'   => $dryRun,
        ]);

        return $stats;
    }

    /**
     * Isolir on-demand untuk satu pelanggan (SSOT). Dipakai aksi manual seperti
     * mengubah jatuh tempo ke tanggal lampau, agar isolir langsung berjalan tanpa
     * menunggu proses billing terjadwal (00:01 / 18:00).
     *
     * @return array{scanned:int,suspended:int,skipped:int,failed:int,errors:array<int,string>}
     */
    public function suspendOverdueForCustomer(int $customerId, bool $dryRun = false): array
    {
        $stats = [
            'scanned'   => 0,
            'suspended' => 0,
            'skipped'   => 0,
            'failed'    => 0,
            'errors'    => [],
        ];

        $invoices = Invoice::with(['customer'])
            ->where('customer_id', $customerId)
            ->whereIn('status', Invoice::OUTSTANDING_STATUSES)
            ->where('due_date', '<', now()->startOfDay())
            ->get();

        $stats['scanned'] = $invoices->count();

        foreach ($invoices as $invoice) {
            $this->suspendServicesForInvoice($invoice, $stats, $dryRun);
        }

        return $stats;
    }

    /**
     * Proses isolir untuk satu invoice: hormati grace period (janji bayar) dan
     * hanya menyasar CustomerService berstatus active.
     */
    private function suspendServicesForInvoice(Invoice $invoice, array &$stats, bool $dryRun): void
    {
        // Hormati janji bayar / grace period.
        if ($invoice->hasActiveGracePeriod()) {
            $stats['skipped']++;
            return;
        }

        $services = CustomerService::where('customer_id', $invoice->customer_id)
            ->when($invoice->customer_service_id, fn ($query) => $query->whereKey($invoice->customer_service_id))
            ->where('status', 'active')
            ->get();

        if ($services->isEmpty()) {
            $stats['skipped']++;
            return;
        }

        foreach ($services as $service) {
            if ($dryRun) {
                $stats['suspended']++;
                continue;
            }

            try {
                $result = $this->provisioningService->suspendCustomerService($service);

                if ($result['success'] ?? false) {
                    $stats['suspended']++;
                } else {
                    $stats['failed']++;
                    $stats['errors'][] = sprintf('CS#%d: %s', $service->id, implode(' | ', $result['errors'] ?? []));
                }
            } catch (\Throwable $e) {
                $stats['failed']++;
                $stats['errors'][] = sprintf('CS#%d: %s', $service->id, $e->getMessage());
                Log::error('BillingAutomation suspendOverdueCustomers failed', [
                    'cs_id' => $service->id,
                    'invoice_id' => $invoice->id,
                    'err' => $e->getMessage(),
                ]);
            }
        }
    }

    public function verifyPayment(Invoice $invoice, float $amount): void
    {
        DB::transaction(function () use ($invoice, $amount) {
            $newPaidAmount = $invoice->paid_amount + $amount;
            $invoice->update(['paid_amount' => $newPaidAmount]);

            if ($newPaidAmount >= $invoice->total_amount && $invoice->status !== 'paid') {
                $invoice->update(['status' => 'paid']);

                $subscription = Subscription::where('customer_id', $invoice->customer_id)->first();
                if ($subscription && $subscription->customer_service_id) {
                    $customerService = \App\Models\Customer\CustomerService::find($subscription->customer_service_id);
                    if ($customerService) {
                        try {
                            $reactivateResult = $this->provisioningService->reactivateCustomerService($customerService);
                            Log::info('BillingAutomation reactivate provisioning', [
                                'invoice_id' => $invoice->id,
                                'cs_id' => $customerService->id,
                                'enabled' => $reactivateResult['enabled'] ?? 0,
                                'kicked' => $reactivateResult['kicked'] ?? 0,
                                'errors' => $reactivateResult['errors'] ?? [],
                            ]);
                        } catch (\Throwable $e) {
                            Log::error('BillingAutomation reactivate provisioning FATAL', [
                                'cs_id' => $customerService->id,
                                'invoice_id' => $invoice->id,
                                'err' => $e->getMessage(),
                                'trace' => $e->getTraceAsString(),
                            ]);
                        }
                    }
                }

                ReactivateCustomerJob::dispatch($invoice);
            }
        });
    }
}
