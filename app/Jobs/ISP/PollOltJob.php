<?php

declare(strict_types=1);

namespace App\Jobs\ISP;

use App\Models\ISP\Olt;
use App\Services\ACS\MonitoringService;
use App\Services\ISP\OltPollingService;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PollOltJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public function __construct(
        public int $oltId,
        public ?string $tenantName = null,
    ) {
    }

    public function handle(OltPollingService $service): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $poll = function () use ($service): void {
            $olt = Olt::find($this->oltId);
            if ($olt) {
                $service->pollOlt($olt);
            }
        };

        if ($this->tenantName === null || $this->tenantName === '') {
            $poll();

            return;
        }

        // Job berjalan di worker (konteks DB pusat) — pindah ke DB tenant sebelum polling.
        MonitoringService::useTenant($this->tenantName, $poll);
    }
}
