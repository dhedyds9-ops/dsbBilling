<?php

namespace App\Listeners\Billing;

use App\Jobs\Billing\GenerateRecurringInvoiceJob;
use App\Models\Billing\Subscription;
use Src\Domain\Billing\Events\SubscriptionCreatedEvent;

class SubscriptionCreatedListener
{
    public function handle(SubscriptionCreatedEvent $event): void
    {
        // Sengaja dikosongkan (no-op):
        // Semua jalur pembuat Subscription (ProvisioningService::activatePPPoEService,
        // ProvisioningService::activateHotspotService, dan RepairCustomerProvisioningCommand)
        // sudah membuat invoice perdana secara sinkron di transaksi yang sama.
        // Menjadwalkan GenerateRecurringInvoiceJob di sini menyebabkan duplikasi invoice
        // ketika queue worker aktif di production.
    }
}
