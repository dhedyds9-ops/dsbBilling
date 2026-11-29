<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\CRM\Installation;
use App\Services\Workforce\UnifiedFieldService;
use Illuminate\Support\Facades\Log;

class InstallationLifecycleObserver
{
    public function saved(Installation $installation): void
    {
        try {
            app(UnifiedFieldService::class)->syncInstallation($installation, auth()->id());
        } catch (\Throwable $e) {
            Log::warning("[InstallationLifecycleObserver] Gagal sinkronisasi SPK Instalasi #{$installation->id}: {$e->getMessage()}");
        }
    }
}
