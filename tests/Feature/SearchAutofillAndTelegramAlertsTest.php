<?php

namespace Tests\Feature;

use App\Jobs\Notifications\TelegramNotificationJob;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\Olt;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\Router;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\Setting;
use App\Services\Adapters\Monitoring\MikroTikDriver;
use App\Services\Adapters\Provisioning\Contracts\OltDriverInterface;
use App\Services\Adapters\Provisioning\OltRegistry;
use App\Services\ISP\OltPollingService;
use App\Services\ISP\Session\OnlineSessionStore;
use App\Services\Monitoring\AlertEngine;
use App\Services\Monitoring\Collectors\RouterCollector;
use App\Services\Notifications\Telegram\TelegramService as NotificationTelegramService;
use App\Services\Telegram\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class SearchAutofillAndTelegramAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::setValue('telegram.bot', [
            'bot_token' => '999999:TEST_BOT_TOKEN',
        ]);
        Setting::setValue('telegram.chatIds', [
            ['id' => '-100111222333', 'name' => 'NOC Group', 'enabled' => true, 'events' => 'outage,pppoe,alarm'],
        ]);
    }

    public function test_search_inputs_and_portal_modal_prevent_browser_autofill(): void
    {
        $searchViews = [
            resource_path('views/livewire/isp/pppoe-user/index.blade.php'),
            resource_path('views/livewire/isp/hotspot-user/index.blade.php'),
            resource_path('views/livewire/crm/customer/index.blade.php'),
            resource_path('views/livewire/reseller-portal/customer/index.blade.php'),
            resource_path('views/livewire/reseller-portal/customer/pppoe.blade.php'),
            resource_path('views/livewire/reseller-portal/customer/hotspot.blade.php'),
            resource_path('views/livewire/global-search.blade.php'),
        ];

        foreach ($searchViews as $path) {
            $content = file_get_contents($path);
            $this->assertNotFalse($content, "Unable to read {$path}");
            $this->assertStringContainsString('type="search"', $content, "Expected type=\"search\" in {$path}");
            $this->assertStringContainsString('autocomplete="off"', $content, "Expected autocomplete=\"off\" in {$path}");
            $this->assertStringContainsString('data-lpignore="true"', $content, "Expected data-lpignore=\"true\" in {$path}");
        }

        // Partial modal kredensial sengaja memakai type="text" + autocomplete="off" dan atribut
        // anti-password-manager (data-lpignore / data-1p-ignore / data-form-type="other") agar
        // Chrome tidak memunculkan popup "Save Password" (lihat commit 75f89eb9).
        $portalActions = file_get_contents(resource_path('views/livewire/isp/partials/quick-modal-portal-actions.blade.php'));
        $this->assertNotFalse($portalActions);
        $this->assertStringContainsString('autocomplete="off"', $portalActions);
        $this->assertStringContainsString('name="portal_pw_no_autofill"', $portalActions);
        $this->assertStringContainsString('data-form-type="other"', $portalActions);
    }

    public function test_setting_cache_key_isolates_cli_tenants(): void
    {
        $originalTenant = $_SERVER['TENANT_NAME'] ?? null;

        try {
            $_SERVER['TENANT_NAME'] = 'tenant_alpha';
            $alphaKey = Setting::getCacheKey('telegram.bot');

            $_SERVER['TENANT_NAME'] = 'tenant_beta';
            $betaKey = Setting::getCacheKey('telegram.bot');

            $this->assertNotSame($alphaKey, $betaKey);
            $this->assertStringContainsString('tenant_alpha', $alphaKey);
            $this->assertStringContainsString('tenant_beta', $betaKey);
        } finally {
            if ($originalTenant === null) {
                unset($_SERVER['TENANT_NAME']);
            } else {
                $_SERVER['TENANT_NAME'] = $originalTenant;
            }
        }
    }

    public function test_router_collector_emits_pppoe_up_and_down_alerts_after_baseline_without_initial_spam(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 2001]], 200),
        ]);

        $router = Router::create([
            'name' => 'CCR-Core-01',
            'code' => 'RTR-CORE-01',
            'ip_address' => '10.20.30.1',
            'status' => 'active',
        ]);

        $type = ServiceProfileType::firstOrCreate(['code' => 'PPPOE'], ['name' => 'PPPoE', 'status' => 'active']);
        $profile = ServiceProfile::create([
            'service_profile_type_id' => $type->id,
            'code' => 'HOME-10M',
            'name' => 'Home 10 Mbps',
            'service_type' => 'pppoe',
            'price' => 150000,
            'base_price' => 150000,
            'download_speed' => 10,
            'upload_speed' => 10,
            'billing_cycle' => 'monthly',
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'code' => 'CUST-PPPOE-01',
            'name' => 'Budi Fiber',
            'phone' => '081234567899',
            'status' => 'active',
        ]);
        $service = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'service_profile_id' => $profile->id,
            'username' => 'budi@isp',
            'status' => 'active',
        ]);
        PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_service_id' => $service->id,
            'service_profile_id' => $profile->id,
            'router_id' => $router->id,
            'username' => 'budi@isp',
            'password' => 'secret123',
            'status' => 'active',
        ]);

        $alertEngine = new AlertEngine();
        $telegram = new TelegramService();

        $mockDriverWithSessions = function (array $pppSessions) use ($router) {
            $driver = Mockery::mock(MikroTikDriver::class);
            $driver->shouldReceive('ping')->with(Mockery::on(fn ($r) => $r->id === $router->id))->andReturn(true);
            $driver->shouldReceive('getSystemInfo')->andReturn([
                'identity' => 'CCR-Core-01',
                'version' => '7.14',
                'cpu_load' => 12,
                'free_memory' => 50000000,
                'total_memory' => 100000000,
                'uptime' => '2d',
            ]);
            $driver->shouldReceive('getPPPActive')->andReturn($pppSessions);
            $driver->shouldReceive('getHotspotActive')->andReturn([]);
            $driver->shouldReceive('getQueueStats')->andReturn([]);
            $driver->shouldReceive('getInterfaceStats')->andReturn([]);

            return $driver;
        };

        $mockSessionStore = function () {
            $store = Mockery::mock(OnlineSessionStore::class);
            $store->shouldReceive('upsertPppoeFromRouter')->andReturnNull();
            $store->shouldReceive('upsertHotspotFromRouter')->andReturnNull();
            return $store;
        };

        // 1. Poll pertama: inisialisasi baseline, tidak boleh spam UP untuk sesi awal
        (new RouterCollector($mockDriverWithSessions([
            ['name' => 'budi@isp', 'address' => '10.10.10.50', 'caller_id' => 'AA:BB:CC:11:22:33', 'uptime' => '1h'],
        ]), $alertEngine, $mockSessionStore(), $telegram))->collect();

        Http::assertNothingSent();

        // 2. Poll kedua: budi@isp terputus -> harus kirim alert DOWN
        (new RouterCollector($mockDriverWithSessions([]), $alertEngine, $mockSessionStore(), $telegram))->collect();

        Http::assertSent(function ($request) {
            $body = $request->data();
            return str_contains($body['text'], 'STATUS IP PPPoE CLIENT')
                && str_contains($body['text'], 'DOWN (TERPUTUS)')
                && str_contains($body['text'], 'budi@isp')
                && str_contains($body['text'], 'Budi Fiber')
                && str_contains($body['text'], '10.10.10.50');
        });

        // 3. Poll ketiga: budi@isp connect lagi dengan IP baru -> harus kirim alert UP
        (new RouterCollector($mockDriverWithSessions([
            ['name' => 'budi@isp', 'address' => '10.10.10.55', 'caller_id' => 'AA:BB:CC:11:22:33', 'uptime' => '1m'],
        ]), $alertEngine, $mockSessionStore(), $telegram))->collect();

        Http::assertSent(function ($request) {
            $body = $request->data();
            return str_contains($body['text'], 'STATUS IP PPPoE CLIENT')
                && str_contains($body['text'], 'UP (TERHUBUNG)')
                && str_contains($body['text'], 'budi@isp')
                && str_contains($body['text'], '10.10.10.55');
        });
    }

    public function test_olt_polling_sends_offline_and_online_telegram_alerts_on_transitions(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 3001]], 200),
        ]);

        $olt = Olt::create([
            'name' => 'OLT-POP-UTAMA',
            'code' => 'OLT-UTAMA',
            'ip_address' => '172.16.0.10',
            'status' => 'active',
            'pon_type' => 'gpon',
            'pon_port_count' => 1,
        ]);

        // 1. OLT polling gagal (offline) -> harus kirim alert OFFLINE
        $offlineDriver = Mockery::mock(OltDriverInterface::class);
        $offlineDriver->shouldReceive('getSystemInfo')->andReturn(['status' => 'offline']);

        $registry = Mockery::mock(OltRegistry::class);
        $registry->shouldReceive('forOlt')->andReturn($offlineDriver);

        $resultDown = (new OltPollingService($registry))->pollOlt($olt->fresh());
        $this->assertFalse($resultDown['success']);
        $this->assertSame('inactive', $olt->fresh()->status);

        Http::assertSent(function ($request) {
            $body = $request->data();
            return str_contains($body['text'], 'GANGGUAN (OFFLINE / DOWN)')
                && str_contains($body['text'], 'OLT-POP-UTAMA')
                && str_contains($body['text'], '172.16.0.10');
        });

        // 2. OLT kembali online -> harus kirim alert ONLINE setelah seluruh transaksi sukses
        $onlineDriver = Mockery::mock(OltDriverInterface::class);
        $onlineDriver->shouldReceive('getSystemInfo')->andReturn([
            'status' => 'online',
            'uptime' => '5 days',
            'temperature' => 42,
            'model' => 'GP210',
        ]);
        $onlineDriver->shouldReceive('getPonPortsStatus')->andReturn([
            ['port_index' => 1, 'port_name' => 'GPON 0/1/1', 'status' => 'up', 'tx_power_dbm' => 4.2],
        ]);
        $onlineDriver->shouldReceive('getOnuRxPower')->andReturn([]);

        $onlineRegistry = Mockery::mock(OltRegistry::class);
        $onlineRegistry->shouldReceive('forOlt')->andReturn($onlineDriver);

        $resultUp = (new OltPollingService($onlineRegistry))->pollOlt($olt->fresh());
        $this->assertTrue($resultUp['success']);
        $this->assertSame('active', $olt->fresh()->status);

        Http::assertSent(function ($request) {
            $body = $request->data();
            return str_contains($body['text'], 'PULIH (ONLINE / UP)')
                && str_contains($body['text'], 'OLT-POP-UTAMA');
        });
    }

    public function test_notification_telegram_service_reads_camel_case_chat_ids_setting(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 4001]], 200),
        ]);

        $service = new NotificationTelegramService();
        $sentCount = $service->broadcastToChannels('outage', 'Test Group Broadcast');

        $this->assertSame(1, $sentCount);
        Http::assertSent(function ($request) {
            $body = $request->data();
            return $body['chat_id'] === '-100111222333' && $body['text'] === 'Test Group Broadcast';
        });
    }

    public function test_telegram_fallback_queue_dispatches_job_with_bot_token_override(): void
    {
        Bus::fake();
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Transient error'], 500),
        ]);

        (new TelegramService())->broadcastEvent('pppoe', 'Queued PPPoE Alert');

        Bus::assertDispatched(TelegramNotificationJob::class, function ($job) {
            return $job->chatId === '-100111222333'
                && $job->message === 'Queued PPPoE Alert'
                && $job->botTokenOverride === '999999:TEST_BOT_TOKEN';
        });
    }
}
