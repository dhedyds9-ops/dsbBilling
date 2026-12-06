<?php

namespace App\Jobs\Billing;

use App\Models\Billing\Subscription;
use App\Services\Billing\InvoiceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateRecurringInvoiceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        protected Subscription $subscription,
    ) {}

    public function handle(InvoiceService $invoiceService): void
    {
        $contract = $this->subscription->contract;
        $customerService = $this->subscription->customerService;
        $userId = 1; // TODO: gunakan user system

        $isFree = ((float) $this->subscription->recurring_price) <= 0;
        $status = $isFree ? 'paid' : 'unpaid';

        $invoice = $invoiceService->createInvoice(
            $contract->customer_id,
            $userId,
            [
                [
                    'description' => 'Langganan ' . ($customerService->service->name ?? 'Layanan'),
                    'quantity' => 1,
                    'unit_price' => $this->subscription->recurring_price,
                ],
            ],
            null,
            null,
            null,
            $contract->id,
            'IDR',
            $status,
            $customerService?->id,
        );

        if ($isFree) {
            $invoice->update([
                'paid_amount' => 0,
                'paid_at' => now(),
                'payment_method' => 'free',
                'status' => 'paid',
            ]);
        }

        $this->subscription->update([
            'last_billing_date' => now(),
            'next_billing_date' => $this->calculateNextBillingDate(),
        ]);

        // SSOT: sinkronkan due_date di CustomerService agar getDueDate() tidak stale
        if ($customerService) {
            $attrs = is_array($customerService->attributes) ? $customerService->attributes : [];
            $attrs['due_date'] = $invoice->due_date instanceof \DateTimeInterface
                ? $invoice->due_date->format('Y-m-d')
                : (string) $invoice->due_date;
            $customerService->forceFill(['attributes' => $attrs])->saveQuietly();
        }
    }

    protected function calculateNextBillingDate(): \DateTimeInterface
    {
        $nextDate = clone $this->subscription->next_billing_date;

        switch ($this->subscription->billing_cycle) {
            case 'monthly':
                $nextDate->add(new \DateInterval('P1M'));
                break;
            case 'quarterly':
                $nextDate->add(new \DateInterval('P3M'));
                break;
            case 'yearly':
                $nextDate->add(new \DateInterval('P1Y'));
                break;
        }

        return $nextDate;
    }
}
