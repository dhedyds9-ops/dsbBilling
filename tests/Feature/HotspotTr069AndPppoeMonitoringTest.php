<?php

namespace Tests\Feature;

use App\Models\ACS\ACSDevice;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\Router;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\Setting;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use App\Services\Adapters\Monitoring\MikroTikDriver;
use App\Services\ISP\Session\OnlineSessionStore;
use App\Services\Monitoring\AlertEngine;
use App\Services\Monitoring\Collectors\RouterCollector;
use App\Services\Monitoring\HotspotTr069MonitorService;
use App\Services\Telegram\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class HotspotTr069AndPppoeMonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::setValue('telegram.bot', [
            'bot_token' => '888888:HOTSPOT_TR069_TOKEN',
        ]);
        Setting::setValue('telegram.chatIds', [
            ['id' => '-100555666777', 'name' => 'NOC Group', 'enabled' => true, 'events' => 'outage,pppoe,hotspot'],
        ]);
    }

    public function test_hotspot_customer_receives_telegram_up_down_alerts_via_tr069_ip_ping_probe(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 5001]], 200),
        ]);

        $router = Router::create([
            'name' => 'MikroTik-Hotspot-01',
            'code' => 'RTR-HS-01',
            'ip_address' => '10.30.0.1',
            'status' => 'active',
        ]);

        $hsType = ServiceProfileType::firstOrCreate(['code' => 'HOTSPOT'], ['name' => 'Hotspot', 'status' => 'active']);
        $profile = ServiceProfile::create([
            'service_profile_type_id' => $hsType->id,
            'code' => 'HS-HOME-20M',
            'name' => 'Hotspot Home 20M',
            'service_type' => 'hotspot',
            'price' => 150000,
            'base_price' => 150000,
            'download_speed' => 20,
            'upload_speed' => 10,
            'billing_cycle' => 'monthly',
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'code' => 'CUST-HS-01',
            'name' => 'Siti Hotspot',
            'phone' => '081299990001',
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'service_profile_id' => $profile->id,
            'username' => 'siti@hotspot',
            'status' => 'active',
        ]);

        HotspotUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_service_id' => $cs->id,
            'service_profile_id' => $profile->id,
            'router_id' => $router->id,
            'username' => 'siti@hotspot',
            'password' => 'hs12345',
            'status' => 'active',
        ]);

        $acsDevice = ACSDevice::create([
            'uuid' => '28C01B-ZTE-ZTEGHS000001',
            'serial_number' => 'ZTEGHS000001',
            'connection_request_url' => 'http://10.88.1.25:7547/',
            'ip_address' => '10.88.1.25',
            'customer_service_id' => $cs->id,
            'status' => 'online',
            'last_inform' => now()->subMinute(),
            'last_contact' => now()->subMinute(),
        ]);

        $alertEngine = new AlertEngine();
        $telegram = new TelegramService();
        $hotspotMonitor = new HotspotTr069MonitorService($telegram);

        $makeCollector = function (bool $tr069PingReachable) use ($router, $alertEngine, $telegram, $hotspotMonitor) {
            $driver = Mockery::mock(MikroTikDriver::class);
            $driver->shouldReceive('ping')->with(Mockery::on(fn ($r) => $r->id === $router->id))->andReturn(true);
            $driver->shouldReceive('getSystemInfo')->andReturn([
                'identity' => 'MikroTik-Hotspot-01',
                'version' => '7.14',
                'cpu_load' => 8,
                'free_memory' => 50000000,
                'total_memory' => 100000000,
                'uptime' => '5d',
            ]);
            $driver->shouldReceive('getPPPActive')->andReturn([]);
            $driver->shouldReceive('getHotspotActive')->andReturn([]);
            $driver->shouldReceive('getQueueStats')->andReturn([]);
            $driver->shouldReceive('getInterfaceStats')->andReturn([]);
            $driver->shouldReceive('pingHost')
                ->with(Mockery::on(fn ($r) => $r->id === $router->id), '10.88.1.25', Mockery::any())
                ->andReturn($tr069PingReachable);

            $store = Mockery::mock(OnlineSessionStore::class);
            $store->shouldReceive('upsertPppoeFromRouter')->andReturnNull();
            $store->shouldReceive('upsertHotspotFromRouter')->andReturnNull();

            return new RouterCollector($driver, $alertEngine, $store, $telegram, $hotspotMonitor);
        };

        // 1. Poll pertama: IP TR-069 reachable -> inisialisasi baseline, tidak boleh spam UP
        $makeCollector(true)->collect();
        Http::assertNothingSent();

        // 2. Poll kedua: Inform sudah stale + IP TR-069 tidak merespons ping -> kirim Telegram DOWN.
        // Probe ping bersifat observer murni: TIDAK mengubah status ACSDevice (SSOT status = Inform GenieACS).
        $acsDevice->update(['last_inform' => now()->subMinutes(40), 'last_contact' => now()->subMinutes(40)]);
        $makeCollector(false)->collect();
        $this->assertSame('online', $acsDevice->fresh()->status, 'Probe ping tidak boleh menulis status ACSDevice.');

        Http::assertSent(function ($request) {
            $body = $request->data();
            return str_contains($body['text'], 'STATUS IP TR-069 PELANGGAN HOTSPOT')
                && str_contains($body['text'], 'DOWN (TERPUTUS)')
                && str_contains($body['text'], 'Siti Hotspot')
                && str_contains($body['text'], 'siti@hotspot')
                && str_contains($body['text'], '10.88.1.25')
                && str_contains($body['text'], 'ZTEGHS000001');
        });

        // 3. Poll ketiga: IP TR-069 merespons ping kembali -> kirim Telegram UP
        $makeCollector(true)->collect();

        Http::assertSent(function ($request) {
            $body = $request->data();
            return str_contains($body['text'], 'STATUS IP TR-069 PELANGGAN HOTSPOT')
                && str_contains($body['text'], 'UP (TERHUBUNG)')
                && str_contains($body['text'], '10.88.1.25');
        });
    }

    public function test_icmp_blocked_hotspot_ont_does_not_false_down_and_alerts_via_tr069_inform_evaluator(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 6001]], 200),
        ]);

        $router = Router::create([
            'name' => 'MikroTik-HS-ICMP-Block',
            'code' => 'RTR-HS-02',
            'ip_address' => '10.30.0.2',
            'status' => 'active',
        ]);

        $hsType = ServiceProfileType::firstOrCreate(['code' => 'HOTSPOT'], ['name' => 'Hotspot', 'status' => 'active']);
        $profile = ServiceProfile::create([
            'service_profile_type_id' => $hsType->id,
            'code' => 'HS-BLOCK-10M',
            'name' => 'Hotspot Block 10M',
            'service_type' => 'hotspot',
            'price' => 100000,
            'base_price' => 100000,
            'download_speed' => 10,
            'upload_speed' => 5,
            'billing_cycle' => 'monthly',
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'code' => 'CUST-HS-02',
            'name' => 'Andi Firewall',
            'phone' => '081299990002',
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'service_profile_id' => $profile->id,
            'username' => 'andi@hotspot',
            'status' => 'active',
        ]);

        HotspotUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_service_id' => $cs->id,
            'service_profile_id' => $profile->id,
            'router_id' => $router->id,
            'username' => 'andi@hotspot',
            'password' => 'hs54321',
            'status' => 'active',
        ]);

        $acsDevice = ACSDevice::create([
            'uuid' => '28C01B-FH-FHTTHS000002',
            'serial_number' => 'FHTTHS000002',
            'connection_request_url' => 'http://10.99.2.15:7547/',
            'customer_service_id' => $cs->id,
            'status' => 'online',
            'last_inform' => now()->subMinute(),
            'last_contact' => now()->subMinute(),
        ]);

        // Simulasikan ONT memblokir ping ICMP dari awal -> pingHost(false) TIDAK boleh menandai DOWN palsu
        $driver = Mockery::mock(MikroTikDriver::class);
        $driver->shouldReceive('ping')->andReturn(true);
        $driver->shouldReceive('getSystemInfo')->andReturn(['identity' => 'MikroTik-HS-ICMP-Block', 'version' => '7.14', 'cpu_load' => 5, 'free_memory' => 50000000, 'total_memory' => 100000000, 'uptime' => '1d']);
        $driver->shouldReceive('getPPPActive')->andReturn([]);
        $driver->shouldReceive('getHotspotActive')->andReturn([]);
        $driver->shouldReceive('getQueueStats')->andReturn([]);
        $driver->shouldReceive('getInterfaceStats')->andReturn([]);
        $driver->shouldReceive('pingHost')->andReturn(false);

        $store = Mockery::mock(OnlineSessionStore::class);
        $store->shouldReceive('upsertPppoeFromRouter')->andReturnNull();
        $store->shouldReceive('upsertHotspotFromRouter')->andReturnNull();

        (new RouterCollector($driver, new AlertEngine(), $store, new TelegramService(), new HotspotTr069MonitorService()))->collect();

        $this->assertSame('online', $acsDevice->fresh()->status);
        Http::assertNothingSent();

        // Sekarang last_inform melewati batas toleransi offline -> acs:evaluate-stale-devices kirim DOWN via IP TR-069
        $acsDevice->update([
            'last_inform' => now()->subMinutes(40),
            'last_contact' => now()->subMinutes(40),
        ]);

        $offlineGenie = Mockery::mock(GenieACSDriver::class);
        $offlineGenie->shouldReceive('listDevices')->andReturn([]);
        $this->app->instance(GenieACSDriver::class, $offlineGenie);

        $this->artisan('acs:evaluate-stale-devices')->assertExitCode(0);
        $this->assertSame('offline', $acsDevice->fresh()->status);

        Http::assertSent(function ($request) {
            $body = $request->data();
            return str_contains($body['text'], 'STATUS IP TR-069 PELANGGAN HOTSPOT')
                && str_contains($body['text'], 'DOWN (TERPUTUS)')
                && str_contains($body['text'], 'Andi Firewall')
                && str_contains($body['text'], '10.99.2.15');
        });

        // GenieACS NBI kembali melaporkan Inform segar + IP TR-069 baru -> kirim UP
        $onlineGenie = Mockery::mock(GenieACSDriver::class);
        $onlineGenie->shouldReceive('listDevices')->andReturn([
            [
                '_id' => '28C01B-FH-FHTTHS000002',
                '_lastInform' => now()->toIso8601String(),
                '_deviceId' => ['_SerialNumber' => 'FHTTHS000002'],
                'InternetGatewayDevice' => [
                    'ManagementServer' => [
                        'PeriodicInformInterval' => ['_value' => 300],
                        'ConnectionRequestURL' => ['_value' => 'http://10.99.2.88:7547/'],
                    ],
                ],
            ],
        ]);
        $this->app->instance(GenieACSDriver::class, $onlineGenie);

        $this->artisan('acs:evaluate-stale-devices')->assertExitCode(0);
        $this->assertSame('online', $acsDevice->fresh()->status);
        $this->assertSame('http://10.99.2.88:7547/', $acsDevice->fresh()->connection_request_url);

        Http::assertSent(function ($request) {
            $body = $request->data();
            return str_contains($body['text'], 'STATUS IP TR-069 PELANGGAN HOTSPOT')
                && str_contains($body['text'], 'UP (TERHUBUNG)')
                && str_contains($body['text'], '10.99.2.88');
        });
    }

    public function test_pppoe_customer_device_is_excluded_from_hotspot_tr069_alerts(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 7001]], 200),
        ]);

        $pppType = ServiceProfileType::firstOrCreate(['code' => 'PPPOE'], ['name' => 'PPPoE', 'status' => 'active']);
        $profile = ServiceProfile::create([
            'service_profile_type_id' => $pppType->id,
            'code' => 'PPP-ONLY-20M',
            'name' => 'PPPoE Only 20M',
            'service_type' => 'pppoe',
            'price' => 175000,
            'base_price' => 175000,
            'download_speed' => 20,
            'upload_speed' => 10,
            'billing_cycle' => 'monthly',
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'code' => 'CUST-PPP-EX-01',
            'name' => 'Rudi PPPoE',
            'phone' => '081299990003',
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'service_profile_id' => $profile->id,
            'username' => 'rudi@pppoe',
            'status' => 'active',
        ]);

        PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_service_id' => $cs->id,
            'service_profile_id' => $profile->id,
            'username' => 'rudi@pppoe',
            'password' => 'secret123',
            'status' => 'active',
        ]);

        $acsDevice = ACSDevice::create([
            'uuid' => '28C01B-ZTE-ZTEGPPP00001',
            'serial_number' => 'ZTEGPPP00001',
            'connection_request_url' => 'http://10.77.1.5:7547/',
            'customer_service_id' => $cs->id,
            'status' => 'online',
        ]);

        $monitor = new HotspotTr069MonitorService();
        $this->assertFalse($monitor->isHotspotDevice($acsDevice));
        $this->assertFalse($monitor->notifyStateTransition($acsDevice, 'DOWN', 'acs_inform'));

        Http::assertNothingSent();
    }
}
