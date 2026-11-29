<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Support\SupportMaintenance;
use App\Services\Workforce\UnifiedFieldService;
use Illuminate\Support\Facades\Log;

class SupportMaintenanceLifecycleObserver
{
    public function saved(SupportMaintenance $maintenance): void
    {
        // Jika maintenance ini turunan dari tiket, tiket sudah menangani SPK-nya
        if ($maintenance->ticket_id) {
            return;
        }

        try {
            app(UnifiedFieldService::class)->syncMaintenance($maintenance, auth()->id());
        } catch (\Throwable $e) {
            Log::warning("[SupportMaintenanceLifecycleObserver] Gagal sinkronisasi SPK Maintenance #{$maintenance->id}: {$e->getMessage()}");
        }
    }
}
