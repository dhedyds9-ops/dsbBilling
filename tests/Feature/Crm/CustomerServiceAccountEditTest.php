<?php

namespace Tests\Feature\Crm;

use App\Livewire\Crm\Customer\Edit as CustomerEdit;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\Master\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Menguji pengelolaan kredensial akun PPPoE & Hotspot dari form Edit Customer
 * (section "Akun Layanan") beserta sinkronisasi ke CustomerService pasangannya.
 */
class CustomerServiceAccountEditTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Branch $branch;
    private ServiceProfile $pppoeProfile;
    private ServiceProfile $hotspotProfile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Cabang Akun',
            'code' => 'BR-ACC',
            'status' => 'active',
        ]);

        $adminRole = Role::firstOrCreate(['name' => 'administrator'], ['display_name' => 'Administrator', 'guard_name' => 'web']);
        foreach (['customer.view', 'customer.update'] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName], ['display_name' => $permName, 'guard_name' => 'web']);
            $adminRole->permissions()->syncWithoutDetaching([$perm->id]);
        }

        $this->admin = User::factory()->create([
            'email' => 'admin_acc_' . uniqid() . '@example.com',
            'job_function' => 'ADMINISTRATOR',
            'is_active' => true,
            'branch_id' => $this->branch->id,
        ]);
        $this->admin->roles()->attach($adminRole->id);

        $pppType = ServiceProfileType::firstOrCreate(['code' => 'PPPOE'], ['name' => 'PPPoE', 'status' => 'active']);
        $this->pppoeProfile = ServiceProfile::create([
            'service_profile_type_id' => $pppType->id,
            'code' => 'PPP-ACC-20M',
            'name' => 'Paket PPPoE 20M',
            'service_type' => 'pppoe',
            'base_price' => 150000,
            'download_speed' => 20,
            'upload_speed' => 10,
            'status' => 'active',
        ]);

        $hsType = ServiceProfileType::firstOrCreate(['code' => 'HOTSPOT'], ['name' => 'Hotspot', 'status' => 'active']);
        $this->hotspotProfile = ServiceProfile::create([
            'service_profile_type_id' => $hsType->id,
            'code' => 'HS-ACC-10M',
            'name' => 'Paket Hotspot 10M',
            'service_type' => 'hotspot',
            'base_price' => 100000,
            'download_speed' => 10,
            'upload_speed' => 5,
            'status' => 'active',
        ]);
    }

    /**
     * @return array{customer: Customer, pppoe: PPPoEUser, hotspot: HotspotUser}
     */
    private function createCustomerWithAccounts(): array
    {
        $suffix = Str::lower(Str::random(6));

        $customer = Customer::create([
            'code' => 'CUST-ACC-' . strtoupper($suffix),
            'name' => 'Pelanggan Akun ' . strtoupper($suffix),
            'phone' => '0813' . random_int(10000000, 99999999),
            'status' => 'active',
            'branch_id' => $this->branch->id,
        ]);

        $pppoeCs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'username' => "pppoe_{$suffix}",
            'password' => 'oldpass1',
            'status' => 'active',
            'branch_id' => $this->branch->id,
        ]);

        $hotspotCs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'service_profile_id' => $this->hotspotProfile->id,
            'username' => "hotspot_{$suffix}",
            'password' => 'oldpass2',
            'status' => 'active',
            'branch_id' => $this->branch->id,
        ]);

        $pppoe = PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_service_id' => $pppoeCs->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'username' => $pppoeCs->username,
            'password' => 'oldpass1',
            'status' => 'active',
            'branch_id' => $this->branch->id,
        ]);

        $hotspot = HotspotUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_service_id' => $hotspotCs->id,
            'service_profile_id' => $this->hotspotProfile->id,
            'username' => $hotspotCs->username,
            'password' => 'oldpass2',
            'status' => 'active',
            'branch_id' => $this->branch->id,
        ]);

        return compact('customer', 'pppoe', 'hotspot');
    }

    public function test_edit_form_shows_pppoe_and_hotspot_accounts(): void
    {
        $ctx = $this->createCustomerWithAccounts();
        $this->actingAs($this->admin);

        Livewire::test(CustomerEdit::class, ['id' => $ctx['customer']->id])
            ->assertSee('Akun Layanan')
            ->assertSee('PPPoE')
            ->assertSee('HOTSPOT')
            ->assertSee('Paket PPPoE 20M')
            ->assertSee('Paket Hotspot 10M')
            ->assertSet("pppoeAccounts.{$ctx['pppoe']->id}.username", $ctx['pppoe']->username)
            ->assertSet("hotspotAccounts.{$ctx['hotspot']->id}.username", $ctx['hotspot']->username);
    }

    public function test_updating_pppoe_credentials_syncs_to_customer_service(): void
    {
        $ctx = $this->createCustomerWithAccounts();
        $this->actingAs($this->admin);

        $newUsername = 'pppoe_new_' . Str::lower(Str::random(5));

        Livewire::test(CustomerEdit::class, ['id' => $ctx['customer']->id])
            ->set("pppoeAccounts.{$ctx['pppoe']->id}.username", $newUsername)
            ->set("pppoeAccounts.{$ctx['pppoe']->id}.password", 'newpass99')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('pppoe_users', [
            'id' => $ctx['pppoe']->id,
            'username' => $newUsername,
            'password' => 'newpass99',
        ]);

        $this->assertDatabaseHas('customer_services', [
            'id' => $ctx['pppoe']->customer_service_id,
            'username' => $newUsername,
            'password' => 'newpass99',
        ]);
    }

    public function test_updating_hotspot_credentials_syncs_to_customer_service(): void
    {
        $ctx = $this->createCustomerWithAccounts();
        $this->actingAs($this->admin);

        $newUsername = 'hotspot_new_' . Str::lower(Str::random(5));

        Livewire::test(CustomerEdit::class, ['id' => $ctx['customer']->id])
            ->set("hotspotAccounts.{$ctx['hotspot']->id}.username", $newUsername)
            ->set("hotspotAccounts.{$ctx['hotspot']->id}.password", 'hspass77')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('hotspot_users', [
            'id' => $ctx['hotspot']->id,
            'username' => $newUsername,
            'password' => 'hspass77',
        ]);

        $this->assertDatabaseHas('customer_services', [
            'id' => $ctx['hotspot']->customer_service_id,
            'username' => $newUsername,
            'password' => 'hspass77',
        ]);
    }

    public function test_blank_password_leaves_credentials_unchanged(): void
    {
        $ctx = $this->createCustomerWithAccounts();
        $this->actingAs($this->admin);

        Livewire::test(CustomerEdit::class, ['id' => $ctx['customer']->id])
            ->set("pppoeAccounts.{$ctx['pppoe']->id}.password", '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('pppoe_users', [
            'id' => $ctx['pppoe']->id,
            'username' => $ctx['pppoe']->username,
            'password' => 'oldpass1',
        ]);
    }

    public function test_duplicate_username_shows_validation_error(): void
    {
        $ctx = $this->createCustomerWithAccounts();
        $other = $this->createCustomerWithAccounts();
        $this->actingAs($this->admin);

        Livewire::test(CustomerEdit::class, ['id' => $ctx['customer']->id])
            ->set("pppoeAccounts.{$ctx['pppoe']->id}.username", $other['pppoe']->username)
            ->call('save')
            ->assertHasErrors("pppoeAccounts.{$ctx['pppoe']->id}.username");

        $this->assertDatabaseHas('pppoe_users', [
            'id' => $ctx['pppoe']->id,
            'username' => $ctx['pppoe']->username,
        ]);
    }
}
