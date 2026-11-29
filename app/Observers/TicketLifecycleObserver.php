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
            return;
        }

        try {
            app(UnifiedFieldService::class)->syncTicket($ticket, auth()->id());
        } catch (\Throwable $e) {
            Log::warning("[TicketLifecycleObserver] Gagal sinkronisasi SPK Tiket #{$ticket->id}: {$e->getMessage()}");
        }
    }
}
