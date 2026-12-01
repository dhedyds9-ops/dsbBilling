<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Support\Ticket;
use App\Services\Workforce\UnifiedFieldService;
use Illuminate\Support\Facades\Log;

class TicketLifecycleObserver
{
    public function saved(Ticket $ticket): void
    {
        // Hindari sync tiket yang bertipe PSB murni jika sudah ada SPK Instalasi terkait
        if (in_array(strtolower((string) $ticket->category), ['installation', 'psb'], true) && $ticket->installation_id) {
            try {
                \App\Models\Workforce\WorkOrder::withoutGlobalScopes()
                    ->where('source_type', 'ticket')
                    ->where('source_id', $ticket->id)
                    ->whereIn('status', ['open', 'pending', 'assigned', 'accepted'])
                    ->delete();

                $inst = \App\Models\CRM\Installation::withoutGlobalScopes()->find($ticket->installation_id);
                if ($inst) {
                    app(UnifiedFieldService::class)->syncInstallation($inst, auth()->id());
                }
            } catch (\Throwable $e) {
                Log::warning("[TicketLifecycleObserver] Gagal cleanup duplikat SPK PSB Tiket #{$ticket->id}: {$e->getMessage()}");
            }
            return;
        }

        try {
            app(UnifiedFieldService::class)->syncTicket($ticket, auth()->id());
        } catch (\Throwable $e) {
            Log::warning("[TicketLifecycleObserver] Gagal sinkronisasi SPK Tiket #{$ticket->id}: {$e->getMessage()}");
        }
    }
}
