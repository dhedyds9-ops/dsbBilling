<?php

namespace Tests\Feature;

use App\Livewire\ResellerPortal\Customer\Hotspot as ResellerHotspot;
use App\Livewire\ResellerPortal\Customer\Index as ResellerCustomerIndex;
use App\Livewire\ResellerPortal\Customer\Pppoe as ResellerPppoe;
use App\Livewire\ResellerPortal\Customer\UserOnline as ResellerUserOnline;
use App\Livewire\ResellerPortal\Dashboard as ResellerDashboard;
use App\Livewire\ResellerPortal\Finance\Balance as ResellerBalance;
use App\Livewire\ResellerPortal\Network\SensusArea;
use App\Livewire\ResellerPortal\Reports\Commission as ResellerCommissionReport;
use App\Livewire\ResellerPortal\Reports\Sales as ResellerSalesReport;
use App\Livewire\ResellerPortal\Sales\VoucherIndex as ResellerVoucherIndex;
use App\Livewire\ResellerPortal\VoucherRequest\Index as ResellerVoucherRequestIndex;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\NasDevice;
use App\Models\ISP\Odp;
use App\Models\ISP\Olt;
use App\Models\ISP\Onu;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\Router;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\Master\Branch;
use App\Models\Role;
use App\Models\User;
use App\Navigation\MenuRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ResellerPortalMobileAndSensusTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected User $reseller;
    protected User $otherReseller;
    protected Customer $ownCustomer;
    protected Customer $otherCustomer;
    protected Olt $olt;
    protected Odp $odp;
    protected ServiceProfile $pppoeProfile;
    protected ServiceProfile $hotspotProfile;
    protected NasDevice $nasDevice;

    protected function setUp(): void
    {
        parent::setUp();

        $resellerRole = Role::firstOrCreate(
            ['name' => 'reseller'],
            ['display_name' => 'Reseller', 'guard_name' => 'web', 'is_system' => true]
        );

        $this->branch = Branch::create([
            'name' => 'Cabang Mobile & Sensus',
            'code' => 'BR-SENSUS-01',
            'city' => 'Ciamis',
            'province' => 'Jawa Barat',
            'is_active' => true,
        ]);

        $this->reseller = User::factory()->create([
            'name' => 'Reseller Satu',
            'username' => 'reseller_satu_' . uniqid(),
            'email' => 'rsl1_' . uniqid() . '@example.com',
            'job_function' => 'RESELLER',
            'branch_id' => $this->branch->id,
            'is_active' => true,
            'balance' => 250000,
            'is_balance_active' => true,
        ]);
        $this->reseller->roles()->attach($resellerRole->id);

        $this->otherReseller = User::factory()->create([
            'name' => 'Reseller Dua',
            'username' => 'reseller_dua_' . uniqid(),
            'email' => 'rsl2_' . uniqid() . '@example.com',
            'job_function' => 'RESELLER',
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $this->otherReseller->roles()->attach($resellerRole->id);

        $this->nasDevice = NasDevice::create([
            'code' => 'NAS-SEN-01',
            'name' => 'NAS Test',
            'ip_address' => '10.30.30.1',
            'username' => 'admin',
            'password' => 'secret123',
            'nas_type' => 'mikrotik',
            'status' => 'active',
        ]);

        Router::create([
            'name' => 'Router Test',
            'code' => 'RTR-SEN-01',
            'ip_address' => '10.30.30.2',
            'username' => 'admin',
            'password' => 'secret123',
            'status' => 'online',
        ]);

        $this->olt = Olt::create([
            'code' => 'OLT-SEN-01',
            'name' => 'OLT Sensus Test',
            'ip_address' => '10.30.40.2',
            'status' => 'active',
            'port_count' => 8,
            'branch_id' => $this->branch->id,
        ]);

        $this->odp = Odp::create([
            'code' => 'ODP-SEN-01',
            'name' => 'ODP Sensus Satu',
            'olt_id' => $this->olt->id,
            'branch_id' => $this->branch->id,
            'port_count' => 16,
            'used_port_count' => 0,
            'status' => 'active',
        ]);

        $pppoeType = ServiceProfileType::firstOrCreate(
            ['code' => 'PPPOE'],
            ['name' => 'PPPoE Profile', 'status' => 'active']
        );
        $hotspotType = ServiceProfileType::firstOrCreate(
            ['code' => 'HOTSPOT'],
            ['name' => 'Hotspot Profile', 'status' => 'active']
        );

        $this->pppoeProfile = ServiceProfile::create([
            'code' => 'SEN-PPPOE-20M',
            'name' => 'Paket 20M',
            'service_profile_type_id' => $pppoeType->id,
            'service_type' => 'pppoe',
            'base_price' => 150000,
            'price' => 150000,
            'reseller_price' => 120000,
            'status' => 'active',
            'branch_id' => $this->branch->id,
        ]);

        $this->hotspotProfile = ServiceProfile::create([
            'code' => 'SEN-HS-5K',
            'name' => 'Hotspot 5K',
            'service_profile_type_id' => $hotspotType->id,
            'service_type' => 'hotspot',
            'base_price' => 5000,
            'price' => 5000,
            'reseller_price' => 3500,
            'status' => 'active',
            'branch_id' => $this->branch->id,
        ]);

        // Own customer registered THIS MONTH
        $this->ownCustomer = Customer::create([
            'code' => 'CUST-OWN-01',
            'name' => 'Pelanggan Milik Reseller',
            'phone' => '08111111111',
            'reseller_id' => $this->reseller->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        // Another own customer registered LAST MONTH (to verify current-month KPI accuracy)
        $oldCustomer = Customer::create([
            'code' => 'CUST-OWN-OLD',
            'name' => 'Pelanggan Lama Reseller',
            'phone' => '08111111112',
            'reseller_id' => $this->reseller->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);
        $oldCustomer->timestamps = false;
        $oldCustomer->created_at = now()->subMonths(2);
        $oldCustomer->save();

        // Cross-reseller customer (must NOT be accessible by $this->reseller)
        $this->otherCustomer = Customer::create([
            'code' => 'CUST-OTHER-01',
            'name' => 'Pelanggan Reseller Lain',
            'phone' => '08222222222',
            'reseller_id' => $this->otherReseller->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'customer_id' => $this->ownCustomer->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'nas_device_id' => $this->nasDevice->id,
            'username' => 'sen_ppp_01',
            'password' => 'pass123',
            'status' => 'active',
        ]);

        PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $this->ownCustomer->id,
            'customer_service_id' => $cs->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'nas_device_id' => $this->nasDevice->id,
            'username' => 'sen_ppp_01',
            'password' => 'pass123',
            'static_ip' => '10.60.0.10',
            'status' => 'active',
            'reseller_id' => $this->reseller->id,
            'branch_id' => $this->branch->id,
        ]);

        HotspotUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $this->ownCustomer->id,
            'service_profile_id' => $this->hotspotProfile->id,
            'nas_device_id' => $this->nasDevice->id,
            'username' => 'sen_hs_01',
            'password' => 'pass123',
            'status' => 'active',
            'reseller_id' => $this->reseller->id,
            'branch_id' => $this->branch->id,
        ]);
    }

    public function test_reseller_menu_points_sensus_area_to_reseller_portal_route_and_loads_page(): void
    {
        $response = $this->actingAs($this->reseller)->get(route('reseller-portal.network.sensus'));
        $response->assertStatus(200);
        $response->assertSee('Sensus Area');
        $response->assertSee('Pelanggan Resmi');

        $menu = MenuRegistry::getNavigation();
        $groups = collect($menu)->flatMap(fn($section) => $section['groups'] ?? []);
        $networkSection = $groups->firstWhere('label', 'Network & GIS');
        $this->assertNotNull($networkSection);

        $sensusItem = collect($networkSection['items'] ?? [])->firstWhere('label', 'Sensus Area');
        $this->assertNotNull($sensusItem);
        $this->assertSame('reseller-portal.network.sensus', $sensusItem['route']);
    }

    public function test_reseller_sensus_area_enforces_ownership_and_saves_audit_record(): void
    {
        $this->actingAs($this->reseller);

        $component = Livewire::test(SensusArea::class)
            ->assertStatus(200);

        $results = $component->instance()->searchCustomers('Pelanggan');
        $returnedIds = collect($results)->pluck('value')->all();

        $this->assertContains((string) $this->ownCustomer->id, $returnedIds);
        $this->assertNotContains((string) $this->otherCustomer->id, $returnedIds);

        // Attempt cross-reseller customer submission must fail ownership check
        Livewire::test(SensusArea::class)
            ->set('is_titipan', false)
            ->set('customer_id', $this->otherCustomer->id)
            ->set('olt_id', $this->olt->id)
            ->set('pon_port', 1)
            ->set('onu_sn', 'ZTEG99990001')
            ->set('odp_id', $this->odp->id)
            ->set('odp_port', 2)
            ->call('submit')
            ->assertHasErrors(['customer_id']);

        $this->assertDatabaseMissing('onus', [
            'serial_number' => 'ZTEG99990001',
        ]);

        // Valid reseller sensus submission persists ONU, updates ODP port & Customer coordinates
        Livewire::test(SensusArea::class)
            ->set('is_titipan', false)
            ->set('customer_id', $this->ownCustomer->id)
            ->set('olt_id', $this->olt->id)
            ->set('pon_port', 2)
            ->set('onu_sn', 'ZTEG88881234')
            ->set('odp_id', $this->odp->id)
            ->set('odp_port', 4)
            ->set('latitude', -7.3274)
            ->set('longitude', 108.3531)
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('onus', [
            'serial_number' => 'ZTEG88881234',
            'olt_id' => $this->olt->id,
            'odp_id' => $this->odp->id,
            'pon_port' => 2,
            'audited_by' => $this->reseller->id,
        ]);

        $onu = Onu::where('serial_number', 'ZTEG88881234')->firstOrFail();
        $this->assertDatabaseHas('customer_services', [
            'customer_id' => $this->ownCustomer->id,
            'onu_id' => $onu->id,
        ]);

        $this->assertEquals(1, $this->odp->fresh()->used_port_count);
    }

    public function test_reseller_dashboard_pppoe_hotspot_and_customer_render_compact_cards_and_new_this_month_kpi(): void
    {
        $this->actingAs($this->reseller);

        Livewire::test(ResellerCustomerIndex::class)
            ->assertStatus(200)
            ->assertSee('Baru Bulan Ini', false)
            ->assertSee('overflow-x-hidden', false);

        $pppoeTest = Livewire::test(ResellerPppoe::class)
            ->assertStatus(200)
            ->assertSee('Baru Bulan Ini', false)
            ->assertSee('lg:grid-cols-6', false)
            ->assertSee('overflow-x-hidden', false);
        $this->assertEquals(1, $pppoeTest->viewData('stats')['new_this_month']);

        $hotspotTest = Livewire::test(ResellerHotspot::class)
            ->assertStatus(200)
            ->assertSee('Baru Bulan Ini', false)
            ->assertSee('lg:grid-cols-6', false)
            ->assertSee('overflow-x-hidden', false);
        $this->assertEquals(1, $hotspotTest->viewData('stats')['new_this_month']);

        $dashboardTest = Livewire::test(ResellerDashboard::class)
            ->assertStatus(200)
            ->assertSee('Baru Bln Ini', false)
            ->assertSee('lg:grid-cols-6', false)
            ->assertSee('overflow-x-hidden', false);
        $this->assertEquals(1, $dashboardTest->get('mixData')['new_customers_this_month']);
    }

    public function test_remaining_reseller_views_render_compact_overflow_safe_mobile_layouts(): void
    {
        $this->actingAs($this->reseller);

        Livewire::test(ResellerUserOnline::class)
            ->assertStatus(200)
            ->assertSee('overflow-x-hidden', false)
            ->assertSee('text-lg sm:text-2xl', false);

        Livewire::test(ResellerVoucherIndex::class)
            ->assertStatus(200)
            ->assertSee('overflow-x-hidden', false)
            ->assertSee('grid-cols-2 sm:flex', false);

        Livewire::test(ResellerBalance::class)
            ->assertStatus(200)
            ->assertSee('overflow-x-hidden', false)
            ->assertSee('text-lg sm:text-2xl', false);

        Livewire::test(ResellerVoucherRequestIndex::class)
            ->assertStatus(200)
            ->assertSee('overflow-x-hidden', false)
            ->assertSee('text-lg sm:text-2xl', false);

        Livewire::test(ResellerSalesReport::class)
            ->assertStatus(200)
            ->assertSee('overflow-x-hidden', false)
            ->assertSee('grid-cols-2 lg:grid-cols-4', false);

        Livewire::test(ResellerCommissionReport::class)
            ->assertStatus(200)
            ->assertSee('overflow-x-hidden', false)
            ->assertSee('grid-cols-2 lg:grid-cols-4', false);
    }
}
