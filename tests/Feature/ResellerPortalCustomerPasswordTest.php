<?php

namespace Tests\Feature;

use App\Livewire\Crm\Customer\Index as CrmCustomerIndex;
use App\Livewire\ResellerPortal\Customer\Hotspot as ResellerHotspot;
use App\Livewire\ResellerPortal\Customer\Index as ResellerCustomerIndex;
use App\Livewire\ResellerPortal\Customer\Pppoe as ResellerPppoe;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\NasDevice;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\Router;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\Master\Branch;
use App\Models\Role;
use App\Models\User;
use App\Services\CustomerPortal\CustomerCredentialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ResellerPortalCustomerPasswordTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected User $admin;
    protected User $resellerA;
    protected User $resellerB;
    protected Customer $customerA;
    protected Customer $customerB;
    protected PPPoEUser $pppoeA;
    protected HotspotUser $hotspotA;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(
            ['name' => 'administrator'],
            ['display_name' => 'Administrator', 'guard_name' => 'web', 'is_system' => true]
        );
        $resellerRole = Role::firstOrCreate(
            ['name' => 'reseller'],
            ['display_name' => 'Reseller', 'guard_name' => 'web', 'is_system' => true]
        );

        $this->branch = Branch::create([
            'name' => 'Cabang Utama',
            'code' => 'BR-PORTAL-01',
            'city' => 'Lebak',
            'province' => 'Banten',
            'is_active' => true,
        ]);

        $this->admin = User::factory()->create([
            'name' => 'Super Admin',
            'username' => 'admin_portal_test',
            'email' => 'admin_portal_' . uniqid() . '@example.com',
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $this->admin->roles()->attach($adminRole->id);

        $this->resellerA = User::factory()->create([
            'name' => 'Reseller A',
            'username' => 'reseller_a',
            'email' => 'reseller_a_' . uniqid() . '@example.com',
            'job_function' => 'RESELLER',
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $this->resellerA->roles()->attach($resellerRole->id);

        $this->resellerB = User::factory()->create([
            'name' => 'Reseller B',
            'username' => 'reseller_b',
            'email' => 'reseller_b_' . uniqid() . '@example.com',
            'job_function' => 'RESELLER',
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $this->resellerB->roles()->attach($resellerRole->id);

        NasDevice::create([
            'code' => 'NAS-PTL-01',
            'name' => 'NAS Test',
            'ip_address' => '10.10.10.1',
            'username' => 'admin',
            'password' => 'secret123',
            'nas_type' => 'mikrotik',
            'status' => 'active',
        ]);

        $router = Router::create([
            'name' => 'Router Test',
            'code' => 'RTR-PTL-01',
            'ip_address' => '10.10.10.2',
            'username' => 'admin',
            'password' => 'secret123',
            'status' => 'online',
        ]);

        $pppoeType = ServiceProfileType::firstOrCreate(['code' => 'PPPOE'], ['name' => 'PPPoE Profile', 'status' => 'active']);
        $hotspotType = ServiceProfileType::firstOrCreate(['code' => 'HOTSPOT'], ['name' => 'Hotspot Profile', 'status' => 'active']);

        $pppoeProfile = ServiceProfile::create([
            'code' => 'PTL-PPPOE',
            'name' => 'Home 120',
            'service_profile_type_id' => $pppoeType->id,
            'service_type' => 'pppoe',
            'base_price' => 120000,
            'price' => 120000,
            'reseller_price' => 100000,
            'status' => 'active',
            'branch_id' => $this->branch->id,
        ]);

        $hotspotProfile = ServiceProfile::create([
            'code' => 'PTL-HS',
            'name' => 'Hotspot Gratis',
            'service_profile_type_id' => $hotspotType->id,
            'service_type' => 'hotspot',
            'base_price' => 0,
            'price' => 0,
            'reseller_price' => 0,
            'status' => 'active',
            'branch_id' => $this->branch->id,
        ]);

        $this->customerA = Customer::create([
            'code' => '2026120701',
            'name' => 'Dedi Suryadi',
            'phone' => '083139935921',
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $this->customerB = Customer::create([
            'code' => '2026120702',
            'name' => 'Pelanggan Reseller B',
            'phone' => '081299998888',
            'reseller_id' => $this->resellerB->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $csHotspot = CustomerService::create([
            'customer_id' => $this->customerA->id,
            'service_profile_id' => $hotspotProfile->id,
            'service_type' => 'hotspot',
            'router_id' => $router->id,
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $this->hotspotA = HotspotUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $this->customerA->id,
            'customer_service_id' => $csHotspot->id,
            'service_profile_id' => $hotspotProfile->id,
            'router_id' => $router->id,
            'username' => '271015Ds',
            'password' => '271015Ds',
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $csPppoe = CustomerService::create([
            'customer_id' => $this->customerA->id,
            'service_profile_id' => $pppoeProfile->id,
            'service_type' => 'pppoe',
            'router_id' => $router->id,
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $this->pppoeA = PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $this->customerA->id,
            'customer_service_id' => $csPppoe->id,
            'service_profile_id' => $pppoeProfile->id,
            'router_id' => $router->id,
            'username' => 'dedi_pppoe',
            'password' => 'pppoepass1',
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);
    }

    public function test_reseller_customer_index_renders_and_saves_portal_password_with_isolation(): void
    {
        Livewire::actingAs($this->resellerA)
            ->test(ResellerCustomerIndex::class)
            ->assertSee('Akun Portal Pelanggan')
            ->assertSee('Password Portal:')
            ->call('saveQuickPortalPassword', $this->customerA->id, 'PassBaru99')
            ->assertDispatched('portal-password-updated');

        $this->customerA->refresh();
        $portalUser = User::findOrFail($this->customerA->user_id);
        $this->assertTrue(Hash::check('PassBaru99', $portalUser->password));
        $this->assertSame('PassBaru99', CustomerCredentialService::getPlainPortalPassword($portalUser, $this->customerA));

        Livewire::actingAs($this->resellerA)
            ->test(ResellerCustomerIndex::class)
            ->call('saveQuickPortalPassword', $this->customerB->id, 'Hack1234')
            ->assertForbidden();
    }

    public function test_reseller_pppoe_and_hotspot_lists_manage_portal_password(): void
    {
        Livewire::actingAs($this->resellerA)
            ->test(ResellerPppoe::class)
            ->assertSee('Akun Portal Pelanggan')
            ->call('saveQuickPortalPassword', $this->pppoeA->id, 'PppPortal88')
            ->assertDispatched('portal-password-updated');

        $this->customerA->refresh();
        $portalUser = User::findOrFail($this->customerA->user_id);
        $this->assertSame('PppPortal88', CustomerCredentialService::getPlainPortalPassword($portalUser, $this->customerA));

        Livewire::actingAs($this->resellerA)
            ->test(ResellerHotspot::class)
            ->assertSee('Akun Portal Pelanggan')
            ->call('saveQuickPortalPassword', $this->hotspotA->id, 'HsPortal77')
            ->assertDispatched('portal-password-updated');

        $portalUser->refresh();
        $this->assertSame('HsPortal77', CustomerCredentialService::getPlainPortalPassword($portalUser, $this->customerA));
    }

    public function test_admin_crm_customer_index_renders_and_saves_portal_password(): void
    {
        Livewire::actingAs($this->admin)
            ->test(CrmCustomerIndex::class)
            ->assertSee('Akun Portal Pelanggan')
            ->call('saveQuickPortalPassword', $this->customerA->id, 'AdminSet55')
            ->assertDispatched('portal-password-updated');

        $this->customerA->refresh();
        $portalUser = User::findOrFail($this->customerA->user_id);
        $this->assertTrue(Hash::check('AdminSet55', $portalUser->password));
        $this->assertSame('AdminSet55', CustomerCredentialService::getPlainPortalPassword($portalUser, $this->customerA));
    }
}
