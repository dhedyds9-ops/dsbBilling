<?php

namespace App\Jobs\Billing;

use App\Models\Billing\Invoice;
use App\Models\Billing\InvoiceItem;
use App\Models\Billing\Subscription;
use App\Models\Customer\CustomerService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GenerateInvoiceJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $uniqueFor = 300;

    public function __construct(
        public readonly Subscription $subscription,
    ) {}

    public function uniqueId(): string
    {
        return $this->subscription->customer_service_id
            ? 'cs-' . $this->subscription->customer_service_id
            : 'cust-' . $this->subscription->customer_id;
    }

    public function handle(\App\Services\Billing\InvoiceService $invoiceService): void
    {
        DB::transaction(function () use ($invoiceService) {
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
                $nextDate = $this->calculateNextFutureBillingDate($subscription);
                $subscription->update([
                    'last_billing_date' => $subscription->last_billing_date ?? $existingInvoice?->issue_date ?? $now,
                    'next_billing_date' => $nextDate,
                ]);
                return;
            }

            $customerService = CustomerService::withoutGlobalScopes()
                ->with(['service', 'serviceProfile'])
                ->find($subscription->customer_service_id);
            $customer = \App\Models\CRM\Customer::withoutGlobalScopes()->find($subscription->customer_id);
            $serviceName = $customerService?->serviceProfile?->name
                ?? $customerService?->service?->name
                ?? 'Langganan';

            // Baca settlement price: coba kolom owner_settlement_price (lama),
            // fallback ke owner_price (baru) jika nol
            $ownerSettlementPrice    = (float) ($customerService?->serviceProfile?->owner_settlement_price
                ?: $customerService?->serviceProfile?->owner_price ?? 0);
            $branchSettlementPrice   = (float) ($customerService?->serviceProfile?->branch_settlement_price ?? 0);
            $resellerSettlementPrice = (float) ($customerService?->serviceProfile?->reseller_settlement_price
                ?: $customerService?->serviceProfile?->reseller_price ?? 0);

            $invoiceNumber = 'INV-' . date('Ymd') . '-' . strtoupper(Str::random(6));

            $isFree = ((float) $subscription->recurring_price) <= 0;

            $invoice = Invoice::create([
                'uuid' => (string) Str::uuid(),
                'customer_id' => $subscription->customer_id,
                'contract_id' => $subscription->contract_id,
                'customer_service_id' => $subscription->customer_service_id,
                'invoice_number' => $invoiceNumber,
                'issue_date' => $now,
                'due_date' => $now->copy()->addDays((int) \App\Models\Setting::getValue('billing.due_days', 7)),
                'total_amount' => $subscription->recurring_price,
                'currency' => 'IDR',
                'status' => $isFree ? 'paid' : 'unpaid',
                'paid_amount' => 0,
                'paid_at' => $isFree ? $now : null,
                'payment_method' => $isFree ? 'free' : null,
                'reseller_id' => $customerService?->reseller_id ?? $customer?->reseller_id,
                'branch_id' => $customerService?->branch_id ?? $customer?->branch_id,
                'created_by' => auth()->id() ?? 1,
                'updated_by' => auth()->id() ?? 1,
            ]);

            InvoiceItem::create([
                'uuid' => (string) Str::uuid(),
                'invoice_id' => $invoice->id,
                'description' => 'Langganan ' . $serviceName,
                'quantity' => 1,
                'unit_price' => $subscription->recurring_price,
                'subtotal' => $subscription->recurring_price,
                'owner_settlement_price' => $ownerSettlementPrice,
                'branch_settlement_price' => $branchSettlementPrice,
                'reseller_settlement_price' => $resellerSettlementPrice,
                'created_by' => auth()->id() ?? 1,
                'updated_by' => auth()->id() ?? 1,
            ]);

            $subscription->update([
                'last_billing_date' => $now,
                'next_billing_date' => $this->calculateNextFutureBillingDate($subscription),
            ]);

            // SSOT: sinkronkan due_date di CustomerService agar getDueDate() tidak stale
            if ($customerService) {
                $attrs = is_array($customerService->attributes) ? $customerService->attributes : [];
                $attrs['due_date'] = $invoice->due_date instanceof \DateTimeInterface
                    ? $invoice->due_date->format('Y-m-d')
                    : (string) $invoice->due_date;
                $customerService->forceFill(['attributes' => $attrs])->saveQuietly();
            }

            \Illuminate\Support\Facades\Event::dispatch(new \Src\Domain\Billing\Events\InvoiceCreatedEvent(
                $invoice->uuid,
                $invoice->customer_id,
                $invoice->contract_id ?? 0
            ));
        });
    }

    private function calculateNextFutureBillingDate(?Subscription $sub = null): \Illuminate\Support\Carbon
    {
        $sub = $sub ?? $this->subscription;
        $next = ($sub->next_billing_date ?? now())->copy();

        do {
            switch ($sub->billing_cycle) {
                case 'weekly':
                    $next->addWeek();
                    break;
                case 'biweekly':
                    $next->addWeeks(2);
                    break;
                case 'quarterly':
                    $next->addMonthsNoOverflow(3);
                    break;
                case 'yearly':
                    $next->addYearNoOverflow();
                    break;
                case 'monthly':
                case 'prepaid':
                case 'postpaid':
                default:
                    $next->addMonthNoOverflow();
                    break;
            }
        } while ($next->lessThanOrEqualTo(now()));

        return $next;
    }
}
