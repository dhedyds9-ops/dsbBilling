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

    public function deleting(Installation $installation): void
    {
        try {
            \App\Models\Workforce\WorkOrder::withoutGlobalScopes()
                ->where('installation_id', $installation->id)
                ->orWhere(function ($sub) use ($installation) {
                    $sub->where('source_type', 'installation')
                        ->where('source_id', $installation->id);
                })
                ->delete();
        } catch (\Throwable $e) {
            Log::warning("[InstallationLifecycleObserver] Gagal menghapus SPK terkait saat Instalasi #{$installation->id} dihapus: {$e->getMessage()}");
        }
    }
}
