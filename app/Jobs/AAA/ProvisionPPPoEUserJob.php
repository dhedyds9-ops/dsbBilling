<?php

namespace App\Jobs\AAA;

use App\Models\ISP\PPPoEUser;
use App\Services\ISP\PPPoEService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProvisionPPPoEUserJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        protected PPPoEUser $pppoeUser,
    ) {}

    public function handle(PPPoEService $pppoeService): void
    {
        // SSOT: provisioning akun PPPoE ke MikroTik didelegasikan ke PPPoEService.
        $pppoeService->provisionToMikrotik($this->pppoeUser, isCreate: true);
    }
}
