<?php

namespace Tests\Feature;

use App\Integration\MikroTik\Contracts\RouterOSDriverInterface;
use App\Integration\MikroTik\Services\RouterOSService;
use App\Jobs\Notifications\SendWaMessageJob;
use App\Livewire\ACS\Device\Index as AcsDeviceIndex;
use App\Livewire\Isp\PPPoEUser\Index as PPPoEUserIndex;
use App\Livewire\ResellerPortal\Customer\Edit as ResellerCustomerEdit;
use App\Models\ACS\ACSDevice;
use App\Models\Master\Branch;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\Onu;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\RadiusAccounting;
use App\Models\ISP\Router;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\Role;
use App\Models\ServiceCatalog\Service;
use App\Models\ServiceCatalog\ServiceCatalog;
use App\Models\User;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use App\Services\ISP\PPPoEService;
use App\Services\ISP\Session\OnlineSessionStore;
use App\Services\Provisioning\ProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class OnlineStatusAndProvisioningSpeedTest extends TestCase
{
    use RefreshDatabase;

    private function seedCoreFixture(): array
    {
        Role::firstOrCreate(['name' => 'administrator'], ['display_name' => 'Administrator']);
        Role::firstOrCreate(['name' => 'reseller'], ['display_name' => 'Reseller']);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->attachRole('administrator');

        $branch = Branch::create(['name' => 'Pusat', 'code' => 'HQ-01', 'is_active' => true]);
        $catalog = ServiceCatalog::create(['uuid' => (string) Str::uuid(), 'name' => 'Internet', 'is_active' => true]);
        $service = Service::create([
            'uuid' => (string) Str::uuid(),
            'service_catalog_id' => $catalog->id,
            'name' => 'PPPoE Home',
            'type' => 'pppoe',
            'price' => 150000,
            'is_active' => true,
        ]);

        $profileType = ServiceProfileType::firstOrCreate(['code' => 'PPPOE'], ['name' => 'PPPoE', 'status' => 'active']);
        $profile = ServiceProfile::create([
            'service_profile_type_id' => $profileType->id,
            'code' => 'HOME-GOLD',
            'name' => 'Home Gold',
            'price' => 150000,
            'base_price' => 150000,
            'download_speed' => 20480,
            'upload_speed' => 10240,
            'service_type' => 'pppoe',
            'status' => 'active',
            'is_active' => true,
            'branch_id' => $branch->id,
        ]);

        $router1 = Router::create([
            'code' => 'RTR-01',
            'name' => 'MikroTik Utama',
            'ip_address' => '10.10.10.1',
            'username' => 'admin',
            'password' => 'secret',
            'api_port' => 8728,
            'status' => 'online',
            'branch_id' => $branch->id,
        ]);

        Router::create([
            'code' => 'RTR-02',
            'name' => 'MikroTik Kedua',
            'ip_address' => '10.10.10.2',
            'username' => 'admin',
            'password' => 'secret',
            'api_port' => 8728,
            'status' => 'online',
            'branch_id' => $branch->id,
        ]);

        return compact('admin', 'branch', 'service', 'profile', 'router1');
    }

    public function test_stale_radius_and_online_sessions_do_not_show_pppoe_as_online_and_poller_cleans_ghosts(): void
    {
        $f = $this->seedCoreFixture();
        $this->actingAs($f['admin']);

        $customer = Customer::create([
            'uuid' => (string) Str::uuid(),
            'code' => '2026120101',
            'name' => 'Cuma Tes',
            'phone' => '08123450001',
            'status' => 'active',
            'branch_id' => $f['branch']->id,
        ]);
        $cs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'service_id' => $f['service']->id,
            'service_profile_id' => $f['profile']->id,
            'username' => 'cuma@winets.id',
            'password' => '123456',
            'status' => 'active',
            'branch_id' => $f['branch']->id,
        ]);
        $pppoe = PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_service_id' => $cs->id,
            'service_profile_id' => $f['profile']->id,
            'router_id' => $f['router1']->id,
            'username' => 'cuma@winets.id',
            'password' => '123456',
            'status' => 'active',
            'branch_id' => $f['branch']->id,
        ]);

        // 1. Stale unclosed RADIUS row (45 menit lalu) dan stale online_sessions row (45 menit lalu)
        DB::table('radius_accounting')->insert([
            'uuid' => (string) Str::uuid(),
            'username' => 'cuma@winets.id',
            'pppoe_user_id' => $pppoe->id,
            'nas_ip_address' => $f['router1']->ip_address,
            'acct_session_id' => 'ghost-acct-1',
            'acct_start_time' => now()->subMinutes(50),
            'acct_stop_time' => null,
            'framed_ip_address' => '10.20.20.254',
            'received_at' => now()->subMinutes(45),
            'created_at' => now()->subMinutes(45),
            'updated_at' => now()->subMinutes(45),
        ]);

        DB::table('online_sessions')->insert([
            'session_key' => 'pppoe|' . $f['router1']->ip_address . '|cuma@winets.id||10.20.20.254',
            'protocol' => 'pppoe',
            'username' => 'cuma@winets.id',
            'router_id' => $f['router1']->id,
            'pppoe_user_id' => $pppoe->id,
            'address' => '10.20.20.254',
            'source' => 'radius_accounting',
            'last_seen_at' => now()->subMinutes(45),
            'created_at' => now()->subMinutes(45),
            'updated_at' => now()->subMinutes(45),
        ]);

        // Must NOT report online or stale IP when > 10 minutes old
        $this->assertFalse($pppoe->fresh()->is_online);
        $this->assertNull($pppoe->fresh()->ip_address);
        $this->assertEquals(0, PPPoEUser::where('status', 'active')->whereOnline()->count());

        // 2. Even if an unclosed radius_accounting row was updated 2 minutes ago, polling empty router clears it!
        DB::table('radius_accounting')->insert([
            'uuid' => (string) Str::uuid(),
            'username' => 'cuma@winets.id',
            'pppoe_user_id' => $pppoe->id,
            'nas_ip_address' => $f['router1']->ip_address,
            'acct_session_id' => 'ghost-acct-2',
            'acct_start_time' => now()->subMinutes(3),
            'acct_stop_time' => null,
            'framed_ip_address' => '10.20.20.254',
            'received_at' => now()->subMinutes(2),
            'created_at' => now()->subMinutes(2),
            'updated_at' => now()->subMinutes(2),
        ]);
        app(OnlineSessionStore::class)->upsertPppoeFromRouter($f['router1'], []);
        $f['router1']->update(['last_seen_at' => now()]);

        $this->assertDatabaseMissing('radius_accounting', [
            'acct_session_id' => 'ghost-acct-2',
            'acct_stop_time' => null,
        ]);
        $this->assertFalse($pppoe->fresh()->is_online);
        $this->assertEquals(0, PPPoEUser::where('status', 'active')->whereOnline()->count());

        // Verify Livewire PPPoE Index KPI matches row offline state cleanly
        Livewire::test(PPPoEUserIndex::class)
            ->assertViewHas('stats', fn($stats) => ($stats['online'] ?? -1) === 0);
    }

    public function test_acs_device_marks_offline_when_last_inform_stale_even_with_active_olt_signal(): void
    {
        $f = $this->seedCoreFixture();
        $this->actingAs($f['admin']);

        $onu = Onu::create([
            'name' => 'ONU-TEST',
            'code' => 'ONU-01',
            'serial_number' => 'FHTTC165E3AC',
            'status' => 'active',
            'rx_power_dbm' => -20.09,
            'last_seen_at' => now(),
            'branch_id' => $f['branch']->id,
        ]);

        $device = ACSDevice::create([
            'uuid' => '000AC2-HG6145D2-FHTTC165E3AC',
            'serial_number' => 'FHTTC165E3AC',
            'onu_id' => $onu->id,
            'status' => 'online',
            'last_inform' => now()->subMinutes(40),
        ]);

        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('listDevices')
            ->andReturn([
                [
                    '_id' => '000AC2-HG6145D2-FHTTC165E3AC',
                    '_ip' => '192.168.200.236',
                    '_lastInform' => now()->subMinutes(40)->toIso8601String(),
                ],
            ]);
        $this->app->instance(GenieACSDriver::class, $driverMock);

        $component = new AcsDeviceIndex();
        $component->pollLiveStatus();

        $this->assertEquals('offline', $device->fresh()->status);
    }

    public function test_pppoe_create_provisions_targeted_router_once_queues_wa_and_reseller_edit_skips_redundant_mikrotik(): void
    {
        Queue::fake();
        $f = $this->seedCoreFixture();
        $this->actingAs($f['admin']);

        $mockDriver = $this->createMock(RouterOSDriverInterface::class);
        $mockDriver->expects($this->once())->method('connect')->willReturn(true);
        $mockDriver->expects($this->once())->method('addPPPoESecret')->willReturn(true);
        $mockDriver->expects($this->never())->method('disconnectPppoeUser');
        $mockDriver->expects($this->once())->method('disconnect');

        $mockRouterOs = $this->createMock(RouterOSService::class);
        $mockRouterOs->expects($this->once())
            ->method('getDriver')
            ->with($this->callback(fn($r) => $r->id === $f['router1']->id))
            ->willReturn($mockDriver);
        $this->app->instance(RouterOSService::class, $mockRouterOs);

        $result = app(ProvisioningService::class)->activatePPPoEService([
            'name' => 'Pelanggan Cepat',
            'phone' => '081299988877',
            'service_profile_id' => $f['profile']->id,
            'router_id' => $f['router1']->id,
            'username' => 'cepat_pppoe',
            'password' => 'secret99',
            'branch_id' => $f['branch']->id,
        ], $f['admin']->id);

        $this->assertTrue($result['success']);
        Queue::assertPushed(SendWaMessageJob::class);

        // Editing customer metadata only via ResellerPortal\Customer\Edit must NOT call MikroTik
        $pppoeServiceMock = Mockery::mock(PPPoEService::class);
        $pppoeServiceMock->shouldNotReceive('reactivatePPPoEUser');
        $pppoeServiceMock->shouldNotReceive('suspendPPPoEUser');
        $this->app->instance(PPPoEService::class, $pppoeServiceMock);

        Livewire::test(ResellerCustomerEdit::class, ['id' => $result['customer']->id])
            ->set('name', 'Pelanggan Cepat Edited')
            ->set('address', 'Jl. Baru No. 99')
            ->call('update')
            ->assertRedirect(route('reseller-portal.customers.index'));

        $this->assertEquals('Pelanggan Cepat Edited', $result['customer']->fresh()->name);
    }
}
