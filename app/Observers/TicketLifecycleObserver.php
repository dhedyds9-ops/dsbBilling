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
        // Seluruh logika diserahkan ke SSOT UnifiedFieldService::syncTicket(), termasuk
        // delegasi ke SPK Instalasi untuk tiket yang bertaut ke Instalasi (PSB), agar
        // tidak ada duplikasi logika di observer.
        try {
            app(UnifiedFieldService::class)->syncTicket($ticket, auth()->id());
        } catch (\Throwable $e) {
            Log::warning("[TicketLifecycleObserver] Gagal sinkronisasi SPK Tiket #{$ticket->id}: {$e->getMessage()}");
        }
    }
}
