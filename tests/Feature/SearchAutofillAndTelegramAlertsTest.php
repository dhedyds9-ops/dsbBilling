<?php

namespace Tests\Feature;

use App\Jobs\Notifications\TelegramNotificationJob;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\Olt;
use App\Models\ISP\Onu;
use App\Models\ISP\NetworkIncident;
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
use App\Services\Telegram\TelegramTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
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
            ['id' => '-100111222333', 'name' => 'NOC Group', 'enabled' => true, 'events' => 'outage,pppoe,alarm,olt,router,onu'],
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

    public function test_onu_status_alert_debounces_offline_then_holds_down_recovery(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 5001]], 200),
        ]);

        $olt = Olt::create([
            'name' => 'OLT-DEBOUNCE-01',
            'code' => 'OLT-DBG-01',
            'ip_address' => '10.98.0.1',
            'status' => 'active',
        ]);

        $onu = Onu::create([
            'olt_id' => $olt->id,
            'name' => 'ONU Debounce',
            'serial_number' => 'DEBOUNCE0001',
            'status' => 'active',
        ]);

        $telegram = new TelegramService();
        $sentOnline = fn () => collect(Http::recorded())
            ->contains(fn ($pair) => str_contains($pair[0]->data()['text'] ?? '', 'ONLINE (AKTIF)'));

        // 1) Satu kegagalan belum memicu OFFLINE (debounce 2x).
        $telegram->sendOnuStatusAlert($onu, 'OFFLINE');
        Http::assertNothingSent();

        // 2) Kegagalan kedua -> OFFLINE dipublikasikan.
        $telegram->sendOnuStatusAlert($onu, 'OFFLINE');
        Http::assertSent(fn ($request) => str_contains($request->data()['text'], 'OFFLINE (TERPUTUS)'));

        // 3) Pemulihan terlalu cepat (< 60 detik) ditahan oleh hold-down.
        $telegram->sendOnuStatusAlert($onu, 'ONLINE');
        $this->assertFalse($sentOnline(), 'ONLINE tidak boleh dikirim sebelum ambang hold-down terlewati.');

        // 4) Setelah ambang hold-down terlewati -> ONLINE dipublikasikan.
        $this->travel(61)->seconds();
        $telegram->sendOnuStatusAlert($onu, 'ONLINE');
        $this->assertTrue($sentOnline());
    }

    public function test_onu_offline_alert_is_suppressed_only_for_active_incident_on_same_pon_segment(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 5002]], 200),
        ]);

        $olt = Olt::create([
            'name' => 'OLT-SEGMENT-01',
            'code' => 'OLT-SEG-01',
            'ip_address' => '10.97.0.1',
            'status' => 'active',
        ]);

        $onu = Onu::create([
            'olt_id' => $olt->id,
            'pon_port' => 5,
            'name' => 'ONU Segment',
            'serial_number' => 'SEGMENT0001',
            'status' => 'active',
        ]);

        $telegram = new TelegramService();

        // Insiden aktif pada PON yang SAMA dengan ONU -> OFFLINE individual diredam.
        NetworkIncident::create([
            'type' => 'pon_down',
            'reference_id' => "OLT-{$olt->id}-PON-5",
            'impacted_customers_count' => 12,
            'status' => 'active',
            'description' => 'Mass outage PON 5',
            'started_at' => now(),
        ]);

        $telegram->sendOnuStatusAlert($onu, 'OFFLINE');
        $telegram->sendOnuStatusAlert($onu, 'OFFLINE');
        Http::assertNothingSent();

        // Insiden diselesaikan -> OFFLINE individual kembali dikirim.
        NetworkIncident::query()->update(['status' => 'resolved', 'resolved_at' => now()]);

        $telegram->sendOnuStatusAlert($onu, 'OFFLINE');
        Http::assertSent(fn ($request) => str_contains($request->data()['text'], 'OFFLINE (TERPUTUS)'));
    }

    public function test_telegram_service_diverts_to_queue_when_burst_threshold_exceeded(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 5003]], 200),
        ]);

        $telegram = new TelegramService();

        // Kondisi normal: pengiriman langsung menaikkan penghitung burst.
        $telegram->sendMessage('Halo normal', '-100111222333');
        $this->assertSame(1, (int) Cache::get('telegram:burst-count'));

        // Simulasi burst: penghitung sudah melewati ambang.
        Cache::put('telegram:burst-count', 20, now()->addMinute());
        $telegram->sendMessage('Halo burst', '-100111222333');

        // Jalur queue diambil → penghitung TIDAK ikut bertambah, namun pesan tetap terkirim.
        $this->assertSame(20, (int) Cache::get('telegram:burst-count'));
        Http::assertSent(fn ($request) => str_contains($request->data()['text'], 'Halo burst'));
    }

    public function test_telegram_uses_template_content_when_template_enabled(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 6001]], 200),
        ]);

        Setting::setValue('telegram.templates', [
            [
                'code' => 'OUTAGE_ALERT',
                'enabled' => true,
                'content' => 'KUSTOM GANGGUAN: {{device_name}} ({{ip_address}}) status {{status}}',
            ],
        ]);

        (new TelegramService())->sendNetworkDeviceAlert('Router-Test-01', '10.0.0.1', 'OFFLINE', 'ping timeout');

        // Pesan memakai template kustom (bukan format baku) dengan variabel ter-render.
        Http::assertSent(fn ($request) => $request->data()['text'] === 'KUSTOM GANGGUAN: Router-Test-01 (10.0.0.1) status GANGGUAN (OFFLINE / DOWN)');
    }

    public function test_telegram_uses_builtin_message_when_template_disabled(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 6002]], 200),
        ]);

        Setting::setValue('telegram.templates', [
            [
                'code' => 'OUTAGE_ALERT',
                'enabled' => false,
                'content' => 'KUSTOM GANGGUAN: {{device_name}}',
            ],
        ]);

        (new TelegramService())->sendNetworkDeviceAlert('Router-Test-02', '10.0.0.2', 'OFFLINE', 'ping timeout');

        // Template nonaktif -> kembali ke format baku (perilaku lama tetap terjaga).
        Http::assertSent(function ($request) {
            $text = $request->data()['text'];
            return str_contains($text, 'STATUS PERANGKAT JARINGAN')
                && !str_contains($text, 'KUSTOM GANGGUAN');
        });
    }

    public function test_telegram_uses_onu_template_when_enabled(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 6101]], 200),
        ]);

        Setting::setValue('telegram.templates', [
            [
                'code' => 'ONU_STATUS',
                'enabled' => true,
                'content' => 'KUSTOM ONU: {{customer_name}} status {{status}} SN {{serial_number}}',
            ],
        ]);

        $olt = Olt::create([
            'name' => 'OLT-TPL-01',
            'code' => 'OLT-TPL-01',
            'ip_address' => '10.90.0.1',
            'status' => 'active',
        ]);

        $onu = Onu::create([
            'olt_id' => $olt->id,
            'pon_port' => 1,
            'name' => 'ONU Template',
            'serial_number' => 'ZTEGTPL0001',
            'status' => 'active',
        ]);

        $telegram = new TelegramService();
        // Debounce mewajibkan dua kegagalan berturut-turut sebelum OFFLINE dipublikasikan.
        $telegram->sendOnuStatusAlert($onu, 'OFFLINE');
        $telegram->sendOnuStatusAlert($onu, 'OFFLINE');

        Http::assertSent(function ($request) {
            $text = $request->data()['text'];
            return str_contains($text, 'KUSTOM ONU:')
                && str_contains($text, 'OFFLINE (TERPUTUS)')
                && str_contains($text, 'ZTEGTPL0001');
        });
    }

    public function test_telegram_uses_hotspot_template_when_enabled(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 6102]], 200),
        ]);

        Setting::setValue('telegram.chatIds', [
            ['id' => '-100111222333', 'name' => 'NOC Group', 'enabled' => true, 'events' => 'hotspot'],
        ]);
        Setting::setValue('telegram.templates', [
            [
                'code' => 'HOTSPOT_SESSION',
                'enabled' => true,
                'content' => 'KUSTOM HOTSPOT: {{username}} {{ip_address}} {{status}}',
            ],
        ]);

        (new TelegramService())->sendHotspotSessionAlert('nana', '192.168.200.9', 'DOWN', 'HWTC123', 'Nana');

        Http::assertSent(fn ($request) => $request->data()['text'] === 'KUSTOM HOTSPOT: nana 192.168.200.9 DOWN (TERPUTUS)');
    }

    public function test_telegram_uses_pppoe_template_when_enabled(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 6103]], 200),
        ]);

        Setting::setValue('telegram.templates', [
            [
                'code' => 'PPPOE_SESSION',
                'enabled' => true,
                'content' => 'KUSTOM PPPOE: {{username}} {{ip_address}} {{status}}',
            ],
        ]);

        (new TelegramService())->sendPppoeSessionAlert('budi@isp', '10.10.10.99', 'DOWN', 'CCR-01');

        Http::assertSent(fn ($request) => $request->data()['text'] === 'KUSTOM PPPOE: budi@isp 10.10.10.99 DOWN (TERPUTUS)');
    }

    public function test_telegram_uses_installation_template_when_enabled(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 6104]], 200),
        ]);

        Setting::setValue('telegram.chatIds', [
            ['id' => '-100111222333', 'name' => 'NOC Group', 'enabled' => true, 'events' => 'installation'],
        ]);
        Setting::setValue('telegram.templates', [
            [
                'code' => 'INSTALLATION',
                'enabled' => true,
                'content' => 'KUSTOM PASANG: {{wo_number}} {{customer_name}} {{technician_name}} {{priority}}',
            ],
        ]);

        (new TelegramService())->sendInstallationNotification([
            'wo_id' => 123,
            'customer_name' => 'Budi',
            'customer_phone' => '0812',
            'customer_address' => 'Jl. Test',
            'scheduled_date' => '2027-01-05',
            'scheduled_time' => '10:00',
            'technician_name' => 'Teknisi A',
            'priority' => 'high',
            'notes' => 'Bawa kabel',
        ]);

        Http::assertSent(fn ($request) => $request->data()['text'] === 'KUSTOM PASANG: 123 Budi Teknisi A HIGH');
    }

    public function test_event_matching_is_exact_per_keyword_without_cross_type_leak(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 7001]], 200),
        ]);

        // Tiga grup terpisah: masing-masing HANYA mendaftarkan satu jenis perangkat.
        Setting::setValue('telegram.chatIds', [
            ['id' => '-100777000001', 'name' => 'Hanya Router', 'enabled' => true, 'events' => 'router'],
            ['id' => '-100777000002', 'name' => 'Hanya OLT', 'enabled' => true, 'events' => 'olt'],
            ['id' => '-100777000003', 'name' => 'Hanya ONU', 'enabled' => true, 'events' => 'onu'],
        ]);

        $telegram = new TelegramService();

        // PPPoE & Hotspot tidak didaftarkan di grup mana pun -> tidak boleh terkirim.
        $telegram->sendPppoeSessionAlert('user2', '10.0.0.1', 'DOWN', 'RTR-1');
        $telegram->sendHotspotSessionAlert('user1', '192.168.200.1', 'DOWN', 'SN-1');

        // Kirim tiga jenis perangkat yang berbeda.
        $telegram->sendNetworkDeviceAlert('Router-1', '10.0.0.9', 'OFFLINE', 'ping timeout', 'Router MikroTik');
        $telegram->sendNetworkDeviceAlert('OLT-1', '10.0.0.10', 'OFFLINE', 'ping timeout', 'OLT Fiber Optic');

        $olt = Olt::create([
            'name' => 'OLT-SPLIT-01',
            'code' => 'OLT-SPL-01',
            'ip_address' => '10.96.0.1',
            'status' => 'active',
        ]);
        $onu = Onu::create([
            'olt_id' => $olt->id,
            'name' => 'ONU Split',
            'serial_number' => 'SPLIT0001',
            'status' => 'active',
        ]);
        // Debounce OFFLINE butuh 2 evaluasi gagal berturut-turut.
        $telegram->sendOnuStatusAlert($onu, 'OFFLINE');
        $telegram->sendOnuStatusAlert($onu, 'OFFLINE');

        // Setiap grup HANYA menerima jenisnya sendiri.
        Http::assertSent(fn ($r) => $r->data()['chat_id'] === '-100777000001'
            && str_contains($r->data()['text'], 'STATUS PERANGKAT JARINGAN')
            && str_contains($r->data()['text'], 'Router-1'));
        Http::assertSent(fn ($r) => $r->data()['chat_id'] === '-100777000002'
            && str_contains($r->data()['text'], 'STATUS PERANGKAT JARINGAN')
            && str_contains($r->data()['text'], 'OLT-1'));
        Http::assertSent(fn ($r) => $r->data()['chat_id'] === '-100777000003'
            && str_contains($r->data()['text'], 'STATUS ONU PELANGGAN'));

        // Tidak ada kebocoran lintas jenis.
        Http::assertNotSent(fn ($r) => $r->data()['chat_id'] === '-100777000001'
            && str_contains($r->data()['text'], 'OLT-1'));
        Http::assertNotSent(fn ($r) => $r->data()['chat_id'] === '-100777000002'
            && str_contains($r->data()['text'], 'Router-1'));
        Http::assertNotSent(fn ($r) => $r->data()['chat_id'] === '-100777000001'
            && str_contains($r->data()['text'], 'STATUS ONU PELANGGAN'));
        Http::assertNotSent(fn ($r) => $r->data()['chat_id'] === '-100777000002'
            && str_contains($r->data()['text'], 'STATUS ONU PELANGGAN'));
        Http::assertNotSent(fn ($r) => $r->data()['chat_id'] === '-100777000003'
            && str_contains($r->data()['text'], 'STATUS PERANGKAT JARINGAN'));

        // PPPoE & Hotspot tidak dikirim sama sekali (tak ada grup yang mendaftarkannya).
        Http::assertNotSent(fn ($r) => str_contains($r->data()['text'], 'STATUS IP PPPoE CLIENT'));
        Http::assertNotSent(fn ($r) => str_contains($r->data()['text'], 'STATUS SESI HOTSPOT PELANGGAN'));
    }

    public function test_template_service_renders_all_defined_templates_with_interpolation(): void
    {
        // Setiap kode template kanonik harus bisa di-render dengan token-nya terisi.
        foreach (array_keys(TelegramTemplateService::definitions()) as $code) {
            $variables = [];
            foreach (TelegramTemplateService::definitions()[$code]['variables'] as $var) {
                $variables[$var] = "v{$var}";
            }

            Setting::setValue('telegram.templates', [
                ['code' => $code, 'enabled' => true, 'content' => 'X ' . implode(' ', array_map(fn ($v) => "{{{$v}}}", array_keys($variables)))],
            ]);

            $this->assertSame(
                'X ' . implode(' ', array_values($variables)),
                TelegramTemplateService::render($code, $variables),
                "Template {$code} gagal di-render"
            );
        }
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
