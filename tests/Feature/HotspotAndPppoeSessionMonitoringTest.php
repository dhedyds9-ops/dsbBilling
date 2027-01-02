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

class HotspotAndPppoeSessionMonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::setValue('telegram.bot', [
            'bot_token' => '888888:HOTSPOT_SESSION_TOKEN',
        ]);
        Setting::setValue('telegram.chatIds', [
            ['id' => '-100555666777', 'name' => 'NOC Group', 'enabled' => true, 'events' => 'pppoe,hotspot'],
        ]);
    }

    public function test_hotspot_customer_receives_telegram_up_down_alerts_from_mikrotik_session(): void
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

        $alertEngine = new AlertEngine();
        $telegram = new TelegramService();

        $makeCollector = function (array $hotspotSessions) use ($router, $alertEngine, $telegram) {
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
            $driver->shouldReceive('getHotspotActive')->andReturn($hotspotSessions);
            $driver->shouldReceive('getQueueStats')->andReturn([]);
            $driver->shouldReceive('getInterfaceStats')->andReturn([]);

            $store = Mockery::mock(OnlineSessionStore::class);
            $store->shouldReceive('upsertPppoeFromRouter')->andReturnNull();
            $store->shouldReceive('upsertHotspotFromRouter')->andReturnNull();

            return new RouterCollector($driver, $alertEngine, $store, $telegram);
        };

        $session = fn (string $ip, string $mac) => [[
            'user' => 'siti@hotspot',
            'address' => $ip,
            'mac_address' => $mac,
            'server' => 'hotspot1',
            'login_by' => 'http-chap',
            'uptime' => '1h',
        ]];

        // 1. Poll pertama: inisialisasi baseline, tidak boleh spam UP untuk sesi awal.
        $makeCollector($session('10.5.0.20', 'AA:BB:CC:00:00:01'))->collect();
        Http::assertNothingSent();

        // 2. Poll kedua: sesi hotspot pelanggan hilang -> kirim Telegram DOWN.
        $makeCollector([])->collect();
        Http::assertSent(function ($request) {
            $body = $request->data();
            return str_contains($body['text'], 'STATUS SESI HOTSPOT PELANGGAN')
                && str_contains($body['text'], 'DOWN (TERPUTUS)')
                && str_contains($body['text'], 'Siti Hotspot')
                && str_contains($body['text'], 'siti@hotspot')
                && str_contains($body['text'], '10.5.0.20');
        });

        // 3. Poll ketiga: sesi hotspot muncul lagi dengan IP baru -> kirim Telegram UP.
        $makeCollector($session('10.5.0.28', 'AA:BB:CC:00:00:01'))->collect();
        Http::assertSent(function ($request) {
            $body = $request->data();
            return str_contains($body['text'], 'STATUS SESI HOTSPOT PELANGGAN')
                && str_contains($body['text'], 'UP (TERHUBUNG)')
                && str_contains($body['text'], '10.5.0.28');
        });
    }

    public function test_acs_stale_evaluation_does_not_emit_hotspot_telegram_alert(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 6001]], 200),
        ]);

        $router = Router::create([
            'name' => 'MikroTik-HS-ACS',
            'code' => 'RTR-HS-02',
            'ip_address' => '10.30.0.2',
            'status' => 'active',
        ]);

        $hsType = ServiceProfileType::firstOrCreate(['code' => 'HOTSPOT'], ['name' => 'Hotspot', 'status' => 'active']);
        $profile = ServiceProfile::create([
            'service_profile_type_id' => $hsType->id,
            'code' => 'HS-ACS-10M',
            'name' => 'Hotspot ACS 10M',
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
            'name' => 'Andi Hotspot',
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
            'last_inform' => now()->subMinutes(40),
            'last_contact' => now()->subMinutes(40),
        ]);

        $offlineGenie = Mockery::mock(GenieACSDriver::class);
        $offlineGenie->shouldReceive('listDevices')->andReturn([]);
        $this->app->instance(GenieACSDriver::class, $offlineGenie);

        $this->artisan('acs:evaluate-stale-devices')->assertExitCode(0);
        $this->assertSame('offline', $acsDevice->fresh()->status);

        // Notifikasi Hotspot kini bersumber dari sesi MikroTik, BUKAN dari jalur TR-069/ACS.
        Http::assertNotSent(function ($request) {
            $text = $request->data()['text'] ?? '';
            return str_contains($text, 'SESI HOTSPOT PELANGGAN')
                || str_contains($text, 'IP TR-069 PELANGGAN HOTSPOT');
        });
    }

    public function test_hotspot_and_pppoe_customer_devices_are_classified_by_service_source(): void
    {
        $router = Router::create([
            'name' => 'MikroTik-Class-01',
            'code' => 'RTR-CLASS-01',
            'ip_address' => '10.30.0.9',
            'status' => 'active',
        ]);

        // Pelanggan PPPoE -> bukan Hotspot.
        $pppType = ServiceProfileType::firstOrCreate(['code' => 'PPPOE'], ['name' => 'PPPoE', 'status' => 'active']);
        $pppProfile = ServiceProfile::create([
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

        $pppCustomer = Customer::create([
            'code' => 'CUST-PPP-EX-01',
            'name' => 'Rudi PPPoE',
            'phone' => '081299990003',
            'status' => 'active',
        ]);

        $pppCs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $pppCustomer->id,
            'service_profile_id' => $pppProfile->id,
            'username' => 'rudi@pppoe',
            'status' => 'active',
        ]);

        PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_service_id' => $pppCs->id,
            'service_profile_id' => $pppProfile->id,
            'username' => 'rudi@pppoe',
            'password' => 'secret123',
            'status' => 'active',
        ]);

        $pppDevice = ACSDevice::create([
            'uuid' => '28C01B-ZTE-ZTEGPPP00001',
            'serial_number' => 'ZTEGPPP00001',
            'connection_request_url' => 'http://10.77.1.5:7547/',
            'customer_service_id' => $pppCs->id,
            'status' => 'online',
        ]);

        // Pelanggan Hotspot -> dikenali sebagai Hotspot.
        $hsType = ServiceProfileType::firstOrCreate(['code' => 'HOTSPOT'], ['name' => 'Hotspot', 'status' => 'active']);
        $hsProfile = ServiceProfile::create([
            'service_profile_type_id' => $hsType->id,
            'code' => 'HS-CLASS-10M',
            'name' => 'Hotspot Class 10M',
            'service_type' => 'hotspot',
            'price' => 100000,
            'base_price' => 100000,
            'download_speed' => 10,
            'upload_speed' => 5,
            'billing_cycle' => 'monthly',
            'is_active' => true,
        ]);

        $hsCustomer = Customer::create([
            'code' => 'CUST-HS-CLASS',
            'name' => 'Nana Hotspot',
            'phone' => '081299990004',
            'status' => 'active',
        ]);

        $hsCs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $hsCustomer->id,
            'service_profile_id' => $hsProfile->id,
            'username' => 'nana@hotspot',
            'status' => 'active',
        ]);

        HotspotUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_service_id' => $hsCs->id,
            'service_profile_id' => $hsProfile->id,
            'router_id' => $router->id,
            'username' => 'nana@hotspot',
            'password' => 'hs00001',
            'status' => 'active',
        ]);

        $hsDevice = ACSDevice::create([
            'uuid' => '28C01B-ZTE-ZTEGHS000009',
            'serial_number' => 'ZTEGHS000009',
            'connection_request_url' => 'http://10.88.1.99:7547/',
            'customer_service_id' => $hsCs->id,
            'status' => 'online',
        ]);

        $monitor = new HotspotTr069MonitorService();
        $this->assertFalse($monitor->isHotspotDevice($pppDevice));
        $this->assertTrue($monitor->isHotspotDevice($hsDevice));
    }
}
