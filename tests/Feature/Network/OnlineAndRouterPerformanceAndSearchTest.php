<?php

namespace Tests\Feature\Network;

use App\Livewire\Isp\Router\Index as IspRouterIndex;
use App\Livewire\Isp\UserOnline\Index as IspUserOnlineIndex;
use App\Livewire\NOC\Router\Index as NocRouterIndex;
use App\Livewire\ResellerPortal\Customer\UserOnline as ResellerUserOnline;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\HotspotActiveSession;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\PppActiveSession;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\Router;
use App\Models\ISP\Voucher;
use App\Models\Role;
use App\Models\User;
use App\Services\Adapters\Monitoring\MikroTikDriver;
use App\Services\Monitoring\Collectors\RouterCollector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class OnlineAndRouterPerformanceAndSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $reseller;
    private Router $router;
    private \App\Models\ISP\ServiceProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\PermissionSeeder::class);

        $adminRole = Role::firstOrCreate(['name' => 'administrator'], ['display_name' => 'Administrator']);
        $resellerRole = Role::firstOrCreate(['name' => 'reseller'], ['display_name' => 'Reseller']);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->roles()->attach($adminRole->id);

        $this->reseller = User::factory()->create(['is_active' => true]);
        $this->reseller->roles()->attach($resellerRole->id);

        $type = \App\Models\ISP\ServiceProfileType::firstOrCreate(
            ['code' => 'PPPOE'],
            ['name' => 'PPPoE', 'status' => 'active']
        );
        $this->profile = \App\Models\ISP\ServiceProfile::create([
            'service_profile_type_id' => $type->id,
            'code' => 'PROF-ONLINE-01',
            'name' => 'Paket Online Test',
            'service_type' => 'pppoe',
            'base_price' => 120000,
            'is_active' => true,
        ]);

        // Unreachable TEST-NET IP: if page load touches TCP/API synchronously, test would either fail mock or stall.
        $this->router = Router::create([
            'name' => 'Core Unreachable Test',
            'code' => 'RTR-NONBLOCK-01',
            'ip_address' => '192.0.2.99',
            'api_port' => 8728,
            'username' => 'admin',
            'password' => 'secret',
            'status' => 'active',
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);
    }

    protected function tearDown(): void
    {
        try {
            Mockery::close();
        } finally {
            parent::tearDown();
        }
    }

    public function test_online_and_router_pages_do_not_run_blocking_router_polling_on_render(): void
    {
        $mockDriver = Mockery::mock(MikroTikDriver::class);
        $mockDriver->shouldNotReceive('ping');
        $mockDriver->shouldNotReceive('getSystemInfo');
        $mockDriver->shouldNotReceive('getInterfaceStats');
        $mockDriver->shouldNotReceive('getPPPActive');
        $mockDriver->shouldNotReceive('getHotspotActive');
        $this->app->instance(MikroTikDriver::class, $mockDriver);

        $mockCollector = Mockery::mock(RouterCollector::class);
        $mockCollector->shouldNotReceive('collect');
        $this->app->instance(RouterCollector::class, $mockCollector);

        Livewire::actingAs($this->admin)
            ->test(IspUserOnlineIndex::class)
            ->assertOk()
            ->call('autoPollSync')
            ->assertOk();

        Livewire::actingAs($this->admin)
            ->test(IspRouterIndex::class)
            ->assertOk()
            ->assertSee('Core Unreachable Test');

        Livewire::actingAs($this->admin)
            ->test(NocRouterIndex::class)
            ->assertOk()
            ->assertSee('Core Unreachable Test');

        Livewire::actingAs($this->reseller)
            ->test(ResellerUserOnline::class)
            ->assertOk();
    }

    public function test_online_search_matches_customer_name_username_ip_and_mac_for_admin_and_reseller(): void
    {
        $custPpp = Customer::create([
            'code' => '2026120901',
            'name' => 'Budi Santoso Fiber',
            'phone' => '081234560011',
            'reseller_id' => $this->reseller->id,
            'status' => 'active',
        ]);
        $csPpp = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $custPpp->id,
            'service_profile_id' => $this->profile->id,
            'username' => 'budi_ppp@win',
            'password' => 'secret',
            'reseller_id' => $this->reseller->id,
            'status' => 'active',
        ]);
        PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_service_id' => $csPpp->id,
            'service_profile_id' => $this->profile->id,
            'router_id' => $this->router->id,
            'username' => 'budi_ppp@win',
            'password' => 'secret',
            'mac_address' => 'AA:BB:CC:11:22:33',
            'reseller_id' => $this->reseller->id,
            'status' => 'active',
        ]);
        PppActiveSession::create([
            'router_id' => $this->router->id,
            'name' => 'budi_ppp@win',
            'service' => 'pppoe',
            'caller_id' => 'AA:BB:CC:11:22:33',
            'address' => '10.20.30.44',
            'uptime' => '1h10m',
            'bytes_in' => 1000,
            'bytes_out' => 2000,
            'session_started_at' => now(),
        ]);

        // Unrelated second PPPoE user to verify filtering actually excludes non-matches
        PppActiveSession::create([
            'router_id' => $this->router->id,
            'name' => 'other_ppp@win',
            'service' => 'pppoe',
            'caller_id' => 'FF:EE:DD:99:88:77',
            'address' => '10.20.30.99',
            'uptime' => '5m',
            'bytes_in' => 100,
            'bytes_out' => 200,
            'session_started_at' => now()->subMinute(),
        ]);

        // Hotspot + Voucher sessions
        $custHs = Customer::create([
            'code' => '2026120902',
            'name' => 'Siti Rahayu Hotspot',
            'phone' => '081234560022',
            'reseller_id' => $this->reseller->id,
            'status' => 'active',
        ]);
        $csHs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $custHs->id,
            'service_profile_id' => $this->profile->id,
            'username' => 'siti_hs',
            'password' => 'secret',
            'reseller_id' => $this->reseller->id,
            'status' => 'active',
        ]);
        HotspotUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_service_id' => $csHs->id,
            'service_profile_id' => $this->profile->id,
            'router_id' => $this->router->id,
            'username' => 'siti_hs',
            'password' => 'secret',
            'mac_address' => '11:22:33:44:55:66',
            'reseller_id' => $this->reseller->id,
            'status' => 'active',
        ]);
        HotspotActiveSession::create([
            'router_id' => $this->router->id,
            'user' => 'siti_hs',
            'address' => '172.16.10.55',
            'mac_address' => '11:22:33:44:55:66',
            'uptime' => '25m',
            'bytes_in' => 500,
            'bytes_out' => 800,
            'session_started_at' => now(),
        ]);

        $pool = \App\Models\ISP\VoucherPool::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Pool Test',
            'service_profile_id' => $this->profile->id,
            'prefix' => 'VCR',
            'length' => 6,
            'quota' => 10,
            'validity_days' => 1,
            'status' => 'active',
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        Voucher::create([
            'uuid' => (string) Str::uuid(),
            'voucher_pool_id' => $pool->id,
            'service_profile_id' => $this->profile->id,
            'code' => 'VCR-778899',
            'reseller_id' => $this->reseller->id,
            'status' => 'active',
        ]);
        HotspotActiveSession::create([
            'router_id' => $this->router->id,
            'user' => 'VCR-778899',
            'address' => '172.16.10.88',
            'mac_address' => '66:55:44:33:22:11',
            'uptime' => '10m',
            'bytes_in' => 300,
            'bytes_out' => 400,
            'session_started_at' => now(),
        ]);

        // 1. Admin UserOnline: search PPPoE by Name, Username, IP, MAC + Tab All + Hotspot
        foreach (['Budi Santoso Fiber', 'budi_ppp@win', '10.20.30.44', 'AA:BB:CC:11:22:33'] as $term) {
            Livewire::actingAs($this->admin)
                ->test(IspUserOnlineIndex::class)
                ->set('search', $term)
                ->assertSee('budi_ppp@win')
                ->assertDontSee('other_ppp@win');
        }

        Livewire::actingAs($this->admin)
            ->test(IspUserOnlineIndex::class)
            ->call('setActiveTab', 'hotspot')
            ->set('search', 'Siti Rahayu')
            ->assertSee('siti_hs')
            ->assertDontSee('VCR-778899');

        Livewire::actingAs($this->admin)
            ->test(IspUserOnlineIndex::class)
            ->call('setActiveTab', 'all')
            ->set('search', '172.16.10.88')
            ->assertSee('VCR-778899')
            ->assertDontSee('budi_ppp@win');

        // 2. Reseller Portal UserOnline: search PPPoE by Name, Username, IP, MAC & Hotspot by Name & MAC
        foreach (['Budi Santoso Fiber', 'budi_ppp@win', '10.20.30.44', 'AA:BB:CC:11:22:33'] as $term) {
            Livewire::actingAs($this->reseller)
                ->test(ResellerUserOnline::class)
                ->set('search', $term)
                ->assertSee('budi_ppp@win')
                ->assertDontSee('other_ppp@win');
        }

        Livewire::actingAs($this->reseller)
            ->test(ResellerUserOnline::class)
            ->call('setActiveTab', 'hotspot')
            ->set('search', 'Siti Rahayu')
            ->assertSee('siti_hs')
            ->set('search', '11:22:33:44:55:66')
            ->assertSee('siti_hs');
    }
}
