<?php

namespace App\Jobs\Billing;

use App\Models\Billing\Subscription;
use App\Services\Billing\InvoiceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateRecurringInvoiceJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $uniqueFor = 300;

    public function __construct(
        protected Subscription $subscription,
    ) {}

    public function uniqueId(): string
    {
        return $this->subscription->customer_service_id
            ? 'recurring-cs-' . $this->subscription->customer_service_id
            : 'recurring-cust-' . $this->subscription->customer_id;
    }

    public function handle(InvoiceService $invoiceService): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($invoiceService) {
            $subscription = Subscription::withoutGlobalScopes()
                ->whereKey($this->subscription->id)
                ->lockForUpdate()
                ->first();

            if (!$subscription || $subscription->status !== 'active') {
                return;
            }

            $invoiceService->lockBillingScope(
                (int) $subscription->customer_id,
                $subscription->customer_service_id ? (int) $subscription->customer_service_id : null
            );

            $now = now();
            $alreadyBilledThisMonth = $subscription->last_billing_date
                && $subscription->last_billing_date->format('Y-m') === $now->format('Y-m');

            $existingInvoice = $invoiceService->findExistingInvoiceForServicePeriod(
                (int) $subscription->customer_id,
                $subscription->customer_service_id ? (int) $subscription->customer_service_id : null,
                $now
            );

            if ($alreadyBilledThisMonth || $existingInvoice) {
                if (!$subscription->last_billing_date) {
                    $subscription->update([
                        'last_billing_date' => $existingInvoice?->issue_date ?? $now,
                    ]);
                }
                return;
            }

            $contract = $subscription->contract;
            $customerService = $subscription->customerService;
            $userId = 1;
            $packageName = $customerService?->serviceProfile?->name
                ?? $customerService?->service?->name
                ?? 'Layanan';

            $isFree = ((float) $subscription->recurring_price) <= 0;
            $status = $isFree ? 'paid' : 'unpaid';

            $invoice = $invoiceService->createInvoice(
                $contract?->customer_id ?? $subscription->customer_id,
                $userId,
                [
                    [
                        'description' => 'Langganan ' . $packageName,
                        'quantity' => 1,
                        'unit_price' => $subscription->recurring_price,
                    ],
                ],
                null,
                null,
                null,
                $contract?->id ?? $subscription->contract_id,
                'IDR',
                $status,
                $customerService?->id,
            );

            if ($isFree) {
                $invoice->update([
                    'paid_amount' => 0,
                    'paid_at' => $now,
                    'payment_method' => 'free',
                    'status' => 'paid',
                ]);
            }

            $subscription->update([
                'last_billing_date' => $now,
                'next_billing_date' => $this->calculateNextBillingDate($subscription),
            ]);

            // SSOT: sinkronkan due_date di CustomerService agar getDueDate() tidak stale
            if ($customerService) {
                $attrs = is_array($customerService->attributes) ? $customerService->attributes : [];
                $attrs['due_date'] = $invoice->due_date instanceof \DateTimeInterface
                    ? $invoice->due_date->format('Y-m-d')
                    : (string) $invoice->due_date;
                $customerService->forceFill(['attributes' => $attrs])->saveQuietly();
            }
        });
    }

    protected function calculateNextBillingDate(?Subscription $sub = null): \DateTimeInterface
    {
        $sub = $sub ?? $this->subscription;
        $nextDate = ($sub->next_billing_date ?? now())->copy();

        do {
            switch ($sub->billing_cycle) {
                case 'quarterly':
                    $nextDate->addMonthsNoOverflow(3);
                    break;
                case 'yearly':
                    $nextDate->addYearNoOverflow();
                    break;
                case 'monthly':
                case 'prepaid':
                case 'postpaid':
                default:
                    $nextDate->addMonthNoOverflow();
                    break;
            }
        } while ($nextDate->lessThanOrEqualTo(now()));

        return $nextDate;
    }
}
