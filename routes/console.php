<?php

use App\Jobs\ISP\SendInvoiceRemindersJob;
use App\Jobs\Monitoring\RunCollectorJob;
use App\Services\ISP\FiberLinkStatusService;
use App\Services\ISP\OdpOccupancyService;
use App\Services\ISP\OltPollingService;
use App\Services\Monitoring\Collectors\RouterCollector;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(\Illuminate\Foundation\Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('billing:mass-generate')
    ->dailyAt('01:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(30)
    ->name('Mass Billing Generator');

Schedule::command('billing:run-automation')
    ->dailyAt('18:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(30)
    ->name('Billing Automation');

Schedule::command('billing:auto-suspend')
    ->dailyAt('00:01')
    ->timezone('Asia/Jakarta')
    ->name('Engine Isolir Otomatis - Janji Bayar Check');

Schedule::job(new SendInvoiceRemindersJob())
    ->dailyAt('08:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(60)
    ->name('Invoice Due Reminder H-3 / H-1 / H+1');

Schedule::command('radius:reap-dead-sessions --timeout=600')
    ->everyFiveMinutes()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(5)
    ->name('Reap Dead Radius Accounting Sessions');

Schedule::command('radius:resolve-lifecycle-fk --limit=5000')
    ->everyFifteenMinutes()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(15)
    ->name('Resolve Radius Accounting Lifecycle FK Backfill');

Schedule::command('radius:nas-map-device')
    ->hourly()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(20)
    ->name('Map radius_nas to nas_devices by IP address');

Schedule::command('voucher:reap-expired')
    ->everyFifteenMinutes()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(15)
    ->name('Reap Expired Vouchers');

// =================== FIELD SERVICE SLA MONITORING ===================
Schedule::command('dsbilling:monitor-sla')
    ->everyFiveMinutes()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(5)
    ->name('Field Service SLA Monitoring & Auto-Escalation');

// =================== ISP FIBER POLLING ===================
// pollAll() kini menjadi orkestrator multi-tenant: mengumpulkan OLT dari DB pusat +
// seluruh DB tenant lalu me-dispatch satu Bus::batch (paralel per-OLT) di konteks pusat.
Schedule::call(function () {
    app(OltPollingService::class)->pollAll();
})
    ->everyTenMinutes()
    ->timezone('Asia/Jakarta')
    ->name('OLT / ONU SNMP Signal Polling')
    ->withoutOverlapping(10);

// =================== ROUTER (MIKROTIK) POLLING ===================
Schedule::call(function () {
    \App\Services\ACS\MonitoringService::runAcrossTenants(function () {
        app(RouterCollector::class)->collect();
    });
})
    ->everyMinute()
    ->timezone('Asia/Jakarta')
    ->name('MikroTik Router Status Polling')
    ->withoutOverlapping(2);

Schedule::command('acs:monitor-alarms')
    ->everyFifteenMinutes()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(15)
    ->name('ACS Alarms Polling');

Schedule::command('acs:evaluate-stale-devices')
    ->everyFiveMinutes()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(5)
    ->name('ACS Database Stale State Evaluator');

Schedule::call(function (OdpOccupancyService $svc) {
    $svc->recalculateAll();
})
    ->everyThirtyMinutes()
    ->timezone('Asia/Jakarta')
    ->name('ODP Occupancy Recalculator')
    ->withoutOverlapping(15);

Schedule::call(function (FiberLinkStatusService $svc) {
    $problems = $svc->getProblematicOdps(100);
    if (count($problems) > 0) {
        \Illuminate\Support\Facades\Log::warning('ODP problem detected', [
            'count' => count($problems),
            'top5' => array_slice($problems, 0, 5),
        ]);
    }
})
    ->hourly()
    ->timezone('Asia/Jakarta')
    ->name('Fiber Link Quality Alerting (Problem ODP)')
    ->withoutOverlapping(30);

// =================== PAYMENT RECONCILIATION ===================
Schedule::command('payment:reconcile')
    ->everyFifteenMinutes()
    ->timezone('Asia/Jakarta')
    ->name('Reconcile Payment Gateways')
    ->withoutOverlapping(10);

Schedule::command('gacs:reconcile-states')
    ->hourly()
    ->timezone('Asia/Jakarta')
    ->name('GACS State Reconciliation Hourly')
    ->withoutOverlapping(30);

// =================== DATA RETENTION / PRUNING ===================
Schedule::command('model:prune')
    ->dailyAt('03:00')
    ->timezone('Asia/Jakarta')
    ->name('Database Model Auto Pruning');

