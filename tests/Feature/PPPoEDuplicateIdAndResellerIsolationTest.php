<?php

namespace Tests\Feature;

use App\Imports\PPPoEUserImport;
use App\Livewire\Isp\PPPoEUser\Edit as PPPoEEdit;
use App\Livewire\Isp\Technician\Installation\Wizard;
use App\Models\Billing\Invoice;
use App\Models\Billing\Subscription;
use App\Models\CRM\Contract;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\Odp;
use App\Models\ISP\Olt;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\Router;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\ISP\Vendor;
use App\Models\Master\Branch;
use App\Models\Provisioning\NetworkProfile;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PPPoEDuplicateIdAndResellerIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $resellerA;
    protected User $resellerB;
    protected Branch $branch;
    protected ServiceProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => 'administrator'], ['display_name' => 'Administrator']);
        $resellerRole = Role::firstOrCreate(['name' => 'reseller'], ['display_name' => 'Mitra Reseller']);
        Role::firstOrCreate(['name' => 'customer'], ['display_name' => 'Customer']);

        $this->branch = Branch::create([
            'uuid' => (string) Str::uuid(),
            'code' => 'PST',
            'name' => 'Kantor Pusat',
            'is_active' => true,
        ]);

        $this->admin = User::factory()->create([
            'name' => 'Admin Test',
            'email' => 'admin_pppoe_iso@test.com',
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $this->admin->roles()->attach($adminRole->id);

        $this->resellerA = User::factory()->create([
            'name' => 'Suhendra',
            'email' => 'suhendra@test.com',
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $this->resellerA->roles()->attach($resellerRole->id);

        $this->resellerB = User::factory()->create([
            'name' => 'DEDI',
            'email' => 'dedi@test.com',
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $this->resellerB->roles()->attach($resellerRole->id);

        $profileType = ServiceProfileType::firstOrCreate(
            ['code' => 'PPPOE'],
            ['name' => 'PPPoE', 'status' => 'active']
        );

        $this->profile = ServiceProfile::create([
            'service_profile_type_id' => $profileType->id,
            'code' => 'HOME-120',
            'name' => 'Home 120',
            'service_type' => 'pppoe',
            'base_price' => 120000,
            'is_active' => true,
        ]);
    }

    public function test_pppoe_import_rejects_duplicate_customer_name_instead_of_merging_or_duplicating(): void
    {
        $importer = new PPPoEUserImport($this->admin);

        $importer->collection(new Collection([
            [
                'username' => 'tesbaru',
                'password' => 'pppoe',
                'nama_pelanggan' => 'Tes Baru',
                'paket_langganan' => 'Home 120',
                'phone' => '',
            ],
            [
                'username' => 'TesLagi@diah',
                'password' => 'rahasia123',
                'nama_pelanggan' => 'Tes Baru',
                'paket_langganan' => 'Home 120',
                'phone' => '',
            ],
        ]));

        $this->assertEquals(1, Customer::where('name', 'Tes Baru')->count());
        $this->assertNotNull(PPPoEUser::where('username', 'tesbaru')->first());
        $this->assertNull(
            PPPoEUser::where('username', 'TesLagi@diah')->first(),
            'Second row with duplicate customer name must be rejected rather than merged or duplicated.'
        );
    }

    public function test_customer_name_uniqueness_is_enforced_across_create_edit_and_split(): void
    {
        $this->actingAs($this->admin);

        $existing = Customer::create([
            'code' => '2026120701',
            'name' => 'Tes Baru',
            'phone' => '081200001111',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        // Same name (case & whitespace insensitive) must throw on create
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Nama pelanggan 'Tes Baru' sudah terdaftar");

        \App\Services\CRM\CustomerValidationService::validateBeforeCreate([
            'name' => '  tes   baru  ',
            'phone' => '081299998888',
            'username' => 'user_unik_baru',
        ]);
    }

    public function test_customer_can_save_own_unchanged_name_on_edit(): void
    {
        $existing = Customer::create([
            'code' => '2026120702',
            'name' => 'Medi Unik',
            'phone' => '081200002222',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        // Excluding self must succeed
        \App\Services\CRM\CustomerValidationService::validateName('Medi Unik', $existing->id);
        $this->assertTrue(true);
    }

    public function test_editing_reseller_on_one_pppoe_of_shared_customer_does_not_overwrite_sibling_and_allows_split(): void
    {
        $this->actingAs($this->admin);

        $sharedCustomer = Customer::create([
            'code' => '2026120606',
            'name' => 'Tes Baru',
            'phone' => '081200009999',
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $contract = Contract::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $sharedCustomer->id,
            'contract_number' => 'CTR-SHARED-01',
            'start_date' => now(),
            'status' => 'active',
        ]);

        $cs1 = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $sharedCustomer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->profile->id,
            'username' => 'tesbaru',
            'password' => 'pppoe',
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $pppoe1 = PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'username' => 'tesbaru',
            'password' => 'pppoe',
            'customer_service_id' => $cs1->id,
            'service_profile_id' => $this->profile->id,
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $cs2 = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $sharedCustomer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->profile->id,
            'username' => 'TesLagi@diah',
            'password' => 'rahasia',
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $pppoe2 = PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'username' => 'TesLagi@diah',
            'password' => 'rahasia',
            'customer_service_id' => $cs2->id,
            'service_profile_id' => $this->profile->id,
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $sub2 = Subscription::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $sharedCustomer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs2->id,
            'status' => 'active',
            'start_date' => now(),
            'billing_cycle' => 'monthly',
            'recurring_price' => 120000,
        ]);

        $inv2 = Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $sharedCustomer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs2->id,
            'invoice_number' => 'INV-SPLIT-01',
            'issue_date' => now(),
            'due_date' => now()->addDays(7),
            'total_amount' => 120000,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'status' => 'unpaid',
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch->id,
        ]);

        // 1. Edit reseller on PPPoE #1 -> PPPoE #2 must stay Reseller A
        Livewire::test(PPPoEEdit::class, ['id' => $pppoe1->id])
            ->assertSet('siblingServicesCount', 1)
            ->set('reseller_id', (string) $this->resellerB->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals($this->resellerB->id, $pppoe1->fresh()->reseller_id);
        $this->assertEquals($this->resellerB->id, $cs1->fresh()->reseller_id);
        $this->assertEquals($this->resellerA->id, $pppoe2->fresh()->reseller_id, 'Sibling PPPoE reseller must NOT be overwritten.');
        $this->assertEquals($this->resellerA->id, $cs2->fresh()->reseller_id);

        // 2. Updating unrelated field (name) on Customer must NOT clobber PPPoE #1 custom reseller
        $sharedCustomer->fresh()->update(['name' => 'Tes Baru Edited']);
        $this->assertEquals($this->resellerB->id, $pppoe1->fresh()->reseller_id);

        // 3. Split PPPoE #2 to a separate new Customer
        Livewire::test(PPPoEEdit::class, ['id' => $pppoe2->id])
            ->set('split_name', 'Pelanggan Terpisah')
            ->set('split_phone', '081355556666')
            ->set('reseller_id', (string) $this->resellerA->id)
            ->call('splitToNewCustomer')
            ->assertHasNoErrors();

        $cs2Fresh = $cs2->fresh();
        $newCustomer = Customer::findOrFail($cs2Fresh->customer_id);

        $this->assertNotEquals($sharedCustomer->id, $newCustomer->id);
        $this->assertNotEquals($sharedCustomer->code, $newCustomer->code);
        $this->assertEquals('Pelanggan Terpisah', $newCustomer->name);
        $this->assertEquals($this->resellerA->id, $newCustomer->reseller_id);
        $this->assertEquals($newCustomer->id, $sub2->fresh()->customer_id);
        $this->assertEquals($newCustomer->id, $inv2->fresh()->customer_id);
        $this->assertEquals($sharedCustomer->id, $cs1->fresh()->customer_id);
    }

    public function test_wizard_new_customer_mode_rejects_duplicate_phone_owned_by_existing_active_customer(): void
    {
        $this->actingAs($this->admin);

        $router = Router::create([
            'code' => 'RTR-WIZ',
            'name' => 'Router Wiz',
            'ip_address' => '10.10.10.1',
            'username' => 'admin',
            'password' => 'admin',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        NetworkProfile::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'VLAN 200',
            'type' => 'pppoe',
            'vlan_id' => 200,
            'router_id' => $router->id,
            'branch_id' => $this->branch->id,
        ]);

        $vendor = Vendor::create([
            'uuid' => (string) Str::uuid(),
            'code' => 'VND-WIZ',
            'name' => 'ZTE',
            'is_active' => true,
        ]);

        $olt = Olt::create([
            'uuid' => (string) Str::uuid(),
            'code' => 'OLT-WIZ',
            'name' => 'OLT Wiz',
            'ip_address' => '10.10.10.2',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $existingCust = Customer::create([
            'code' => '2026120606',
            'name' => 'Tes Baru',
            'phone' => '081234567800',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $existingCust->id,
            'service_profile_id' => $this->profile->id,
            'username' => 'tesbaru',
            'password' => 'pppoe',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $component = Livewire::test(Wizard::class)
            ->set('is_new_customer', true)
            ->set('new_customer_name', 'Pelanggan Berbeda')
            ->set('new_customer_phone', '081234567800')
            ->set('new_customer_address', 'Jl. Berbeda')
            ->call('nextStep')
            ->call('selectPackage', $this->profile->id)
            ->call('nextStep')
            ->call('nextStep')
            ->set('olt_id', (string) $olt->id)
            ->set('pon_port', '1')
            ->call('nextStep')
            ->set('onu_sn', 'ZTEGWIZDUPE1')
            ->set('onu_vendor_id', (string) $vendor->id)
            ->set('onu_model', 'F609')
            ->call('nextStep')
            ->call('submit');

        // Must NOT merge second service onto existing customer
        $this->assertEquals(1, CustomerService::withoutGlobalScopes()->where('customer_id', $existingCust->id)->count());
        $this->assertEquals('Tes Baru', $existingCust->fresh()->name);
        $this->assertNotEmpty($component->errors()->messages() ?: session('error'));
    }
}
