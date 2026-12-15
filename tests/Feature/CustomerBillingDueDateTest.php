<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Jobs\Billing\ReactivateCustomerJob;
use App\Models\AuditLog;
use App\Models\Billing\Invoice;
use App\Models\Billing\Subscription;
use App\Models\CRM\Contract;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\Router;
use App\Models\ISP\ServiceProfile;
use App\Models\Master\Branch;
use App\Models\Role;
use App\Models\ServiceCatalog\Service;
use App\Models\ServiceCatalog\ServiceCatalog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Billing\CustomerBillingDueDateService;
use App\Services\Billing\ServiceBillingProvisioner;
use App\Services\Provisioning\ProvisioningService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use App\Integration\MikroTik\Contracts\RouterOSDriverInterface;
use App\Integration\MikroTik\Services\RouterOSService;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerBillingDueDateTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch1;
    protected Branch $branch2;
    protected User $adminUser;
    protected User $resellerUser1;
    protected User $resellerUser2;
    protected User $unauthorizedUser;
    protected ServiceProfile $pppoeProfile;
    protected ServiceProfile $hotspotProfile;
    protected Router $router;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => UserRole::Administrator->value], ['display_name' => 'Administrator']);
        Role::firstOrCreate(['name' => UserRole::Manager->value], ['display_name' => 'Manager']);
        Role::firstOrCreate(['name' => UserRole::Reseller->value], ['display_name' => 'Reseller']);
        Role::firstOrCreate(['name' => UserRole::Teknisi->value], ['display_name' => 'Teknisi']);

        $this->branch1 = Branch::create(['name' => 'Cabang Barat', 'code' => 'BR-01']);
        $this->branch2 = Branch::create(['name' => 'Cabang Timur', 'code' => 'BR-02']);

        $this->adminUser = User::factory()->create([
            'name' => 'Administrator',
            'username' => 'admin_test_' . Str::random(4),
            'branch_id' => $this->branch1->id,
        ]);
        $this->adminUser->attachRole(UserRole::Administrator->value);

        $this->resellerUser1 = User::factory()->create([
            'name' => 'Reseller 1',
            'username' => 'reseller1_' . Str::random(4),
            'branch_id' => $this->branch1->id,
            'job_function' => 'RESELLER',
        ]);
        $this->resellerUser1->attachRole(UserRole::Reseller->value);

        $this->resellerUser2 = User::factory()->create([
            'name' => 'Reseller 2',
            'username' => 'reseller2_' . Str::random(4),
            'branch_id' => $this->branch2->id,
            'job_function' => 'RESELLER',
        ]);
        $this->resellerUser2->attachRole(UserRole::Reseller->value);

        $this->unauthorizedUser = User::factory()->create([
            'name' => 'Teknisi Non Billing',
            'username' => 'teknisi_' . Str::random(4),
            'branch_id' => $this->branch1->id,
            'job_function' => 'TECHNICIAN',
        ]);
        $this->unauthorizedUser->attachRole(UserRole::Teknisi->value);

        $catalog = ServiceCatalog::firstOrCreate(
            ['name' => 'Katalog Test'],
            ['uuid' => (string) Str::uuid(), 'description' => 'Test Catalog', 'is_active' => true]
        );
        Service::firstOrCreate(
            ['name' => 'Default Internet Service'],
            ['uuid' => (string) Str::uuid(), 'service_catalog_id' => $catalog->id, 'type' => 'pppoe', 'price' => 150000, 'is_active' => true]
        );

        $pppoeType = \App\Models\ISP\ServiceProfileType::firstOrCreate(
            ['code' => 'PPPOE'],
            ['name' => 'PPPoE Profile', 'status' => 'active']
        );
        $hotspotType = \App\Models\ISP\ServiceProfileType::firstOrCreate(
            ['code' => 'HOTSPOT'],
            ['name' => 'Hotspot Profile', 'status' => 'active']
        );

        $this->pppoeProfile = ServiceProfile::create([
            'service_profile_type_id' => $pppoeType->id,
            'code' => 'PKG-PPPOE-20M',
            'name' => 'Paket PPPoE 20M',
            'service_type' => 'pppoe',
            'price' => 200000,
            'base_price' => 200000,
            'download_speed' => 20,
            'upload_speed' => 20,
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->hotspotProfile = ServiceProfile::create([
            'service_profile_type_id' => $hotspotType->id,
            'code' => 'PKG-HOTSPOT-10M',
            'name' => 'Paket Hotspot 10M',
            'service_type' => 'hotspot',
            'price' => 100000,
            'base_price' => 100000,
            'download_speed' => 10,
            'upload_speed' => 10,
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->router = Router::create([
            'code' => 'RTR-01',
            'name' => 'Router Utama',
            'ip_address' => '10.0.0.1',
            'username' => 'admin',
            'password' => 'secret',
            'status' => 'active',
        ]);

        $this->mockRouterSuccess();
    }

    protected function mockRouterSuccess(): void
    {
        $mockDriver = $this->createMock(RouterOSDriverInterface::class);
        $mockDriver->method('connect')->willReturn(true);
        $mockDriver->method('addPPPoESecret')->willReturn(true);
        $mockDriver->method('setPppSecretProfile')->willReturn(true);
        $mockDriver->method('enablePppSecret')->willReturn(true);
        $mockDriver->method('disconnectPppoeUser')->willReturn(true);

        $mockRouterOs = $this->createMock(RouterOSService::class);
        $mockRouterOs->method('getDriver')->willReturn($mockDriver);
        $this->app->instance(RouterOSService::class, $mockRouterOs);
    }

    /**
     * 1. Create PPPoE dengan tanggal jatuh tempo.
     */
    public function test_01_create_pppoe_with_due_date(): void
    {
        $this->actingAs($this->adminUser);

        $chosenDueDate = now()->addDays(14)->format('Y-m-d');

        Livewire::test(\App\Livewire\Isp\PPPoEUser\Create::class)
            ->set('name', 'Budi PPPoE')
            ->set('phone', '081234567891')
            ->set('username', 'budi_pppoe_' . Str::random(3))
            ->set('password', 'password123')
            ->set('service_profile_id', $this->pppoeProfile->id)
            ->set('router_id', $this->router->id)
            ->set('due_date', $chosenDueDate)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $cs = CustomerService::where('username', 'LIKE', 'budi_pppoe_%')->first();
        $this->assertNotNull($cs);
        $this->assertEquals($chosenDueDate, $cs->due_date);

        $subscription = Subscription::where('customer_service_id', $cs->id)->first();
        $this->assertNotNull($subscription);
        $this->assertEquals($chosenDueDate, $subscription->next_billing_date->format('Y-m-d'));

        $invoice = Invoice::where('customer_id', $cs->customer_id)->first();
        $this->assertNotNull($invoice);
        $this->assertEquals($chosenDueDate, $invoice->due_date->format('Y-m-d'));
        $this->assertSame((int) $cs->id, (int) $invoice->customer_service_id);
    }

    /**
     * 2. Edit tanggal jatuh tempo PPPoE.
     */
    public function test_02_edit_pppoe_due_date(): void
    {
        $this->actingAs($this->adminUser);

        $initialDueDate = now()->addDays(5)->format('Y-m-d');
        $provisioning = app(ProvisioningService::class);
        $res = $provisioning->activatePPPoEService([
            'name' => 'Agus PPPoE',
            'phone' => '081234567892',
            'username' => 'agus_pppoe_' . Str::random(3),
            'password' => 'secret123',
            'service_profile_id' => $this->pppoeProfile->id,
            'router_id' => $this->router->id,
            'due_date' => $initialDueDate,
            'status' => 'active',
            'billing_cycle' => 'monthly',
        ], $this->adminUser->id);

        $pppoeUser = $res['pppoe_user'];
        $newDueDate = now()->addDays(20)->format('Y-m-d');

        Livewire::test(\App\Livewire\Isp\PPPoEUser\Edit::class, ['id' => $pppoeUser->id])
            ->set('due_date', $newDueDate)
            ->set('due_date_reason', 'Customer requested payday date change')
            ->call('updateService')
            ->assertHasNoErrors()
            ->assertDispatched('toast');

        $cs = $pppoeUser->customerService->fresh();
        $this->assertEquals($newDueDate, $cs->due_date);

        $sub = Subscription::where('customer_service_id', $cs->id)->first();
        $this->assertEquals($newDueDate, $sub->next_billing_date->format('Y-m-d'));

        $unpaidInv = Invoice::where('customer_id', $cs->customer_id)->where('status', 'unpaid')->first();
        $this->assertEquals($newDueDate, $unpaidInv->due_date->format('Y-m-d'));

        // Assert Audit Log
        $audit = AuditLog::where('auditable_type', CustomerService::class)
            ->where('auditable_id', $cs->id)
            ->where('event', 'due_date_updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertEquals($initialDueDate, $audit->old_values['due_date']);
        $this->assertEquals($newDueDate, $audit->new_values['due_date']);
        $this->assertEquals('Customer requested payday date change', $audit->notes);
    }

    /**
     * 3. Edit dari Detail PPPoE.
     */
    public function test_03_edit_due_date_from_pppoe_detail(): void
    {
        $this->actingAs($this->adminUser);

        $provisioning = app(ProvisioningService::class);
        $res = $provisioning->activatePPPoEService([
            'name' => 'Charlie PPPoE',
            'phone' => '081234567893',
            'username' => 'charlie_' . Str::random(3),
            'password' => 'secret123',
            'service_profile_id' => $this->pppoeProfile->id,
            'due_date' => now()->addDays(7)->format('Y-m-d'),
            'status' => 'active',
            'billing_cycle' => 'monthly',
        ], $this->adminUser->id);

        $pppoeUser = $res['pppoe_user'];
        $newDueDate = now()->addDays(25)->format('Y-m-d');

        Livewire::test(\App\Livewire\Isp\PPPoEUser\Show::class, ['id' => $pppoeUser->id])
            ->call('openEditDueDateModal')
            ->assertSet('showEditDueDateModal', true)
            ->set('edit_due_date', $newDueDate)
            ->set('edit_due_date_reason', 'Diubah dari modal detail PPPoE')
            ->call('saveDueDate')
            ->assertHasNoErrors()
            ->assertSet('showEditDueDateModal', false)
            ->assertDispatched('toast');

        $cs = $pppoeUser->customerService->fresh();
        $this->assertEquals($newDueDate, $cs->due_date);
    }

    /**
     * 4. Create Hotspot dengan tanggal jatuh tempo.
     */
    public function test_04_create_hotspot_with_due_date(): void
    {
        $this->actingAs($this->adminUser);

        $chosenDueDate = now()->addDays(10)->format('Y-m-d');

        Livewire::test(\App\Livewire\Isp\HotspotUser\Create::class)
            ->set('name', 'Dewi Hotspot')
            ->set('phone', '081234567894')
            ->set('username', 'dewi_hs_' . Str::random(3))
            ->set('password', 'password123')
            ->set('service_profile_id', $this->hotspotProfile->id)
            ->set('router_id', $this->router->id)
            ->set('due_date', $chosenDueDate)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $cs = CustomerService::where('username', 'LIKE', 'dewi_hs_%')->first();
        $this->assertNotNull($cs);
        $this->assertEquals($chosenDueDate, $cs->due_date);

        $sub = Subscription::where('customer_service_id', $cs->id)->first();
        $this->assertNotNull($sub);
        $this->assertEquals($chosenDueDate, $sub->next_billing_date->format('Y-m-d'));

        $inv = Invoice::where('customer_id', $cs->customer_id)->first();
        $this->assertNotNull($inv);
        $this->assertEquals($chosenDueDate, $inv->due_date->format('Y-m-d'));
        $this->assertSame((int) $cs->id, (int) $inv->customer_service_id);
    }

    /**
     * 5. Edit tanggal jatuh tempo Hotspot.
     */
    public function test_05_edit_hotspot_due_date(): void
    {
        $this->actingAs($this->adminUser);

        $initialDueDate = now()->addDays(4)->format('Y-m-d');
        $provisioning = app(ProvisioningService::class);
        $res = $provisioning->activateHotspotService([
            'name' => 'Eko Hotspot',
            'phone' => '081234567895',
            'username' => 'eko_hs_' . Str::random(3),
            'password' => 'secret123',
            'service_profile_id' => $this->hotspotProfile->id,
            'router_id' => $this->router->id,
            'due_date' => $initialDueDate,
            'status' => 'active',
            'billing_cycle' => 'monthly',
        ], $this->adminUser->id);

        $hotspotUser = $res['hotspot_user'];
        $newDueDate = now()->addDays(18)->format('Y-m-d');

        Livewire::test(\App\Livewire\Isp\HotspotUser\Edit::class, ['id' => $hotspotUser->id])
            ->set('due_date', $newDueDate)
            ->set('due_date_reason', 'Perubahan jatuh tempo Hotspot')
            ->call('updateService')
            ->assertHasNoErrors()
            ->assertDispatched('toast');

        $cs = $hotspotUser->customerService->fresh();
        $this->assertEquals($newDueDate, $cs->due_date);

        $sub = Subscription::where('customer_service_id', $cs->id)->first();
        $this->assertEquals($newDueDate, $sub->next_billing_date->format('Y-m-d'));
    }

    /**
     * 6. Edit dari Detail Hotspot.
     */
    public function test_06_edit_due_date_from_hotspot_detail(): void
    {
        $this->actingAs($this->adminUser);

        $provisioning = app(ProvisioningService::class);
        $res = $provisioning->activateHotspotService([
            'name' => 'Fajar Hotspot',
            'phone' => '081234567896',
            'username' => 'fajar_hs_' . Str::random(3),
            'password' => 'secret123',
            'service_profile_id' => $this->hotspotProfile->id,
            'due_date' => now()->addDays(7)->format('Y-m-d'),
            'status' => 'active',
            'billing_cycle' => 'monthly',
        ], $this->adminUser->id);

        $hotspotUser = $res['hotspot_user'];
        $newDueDate = now()->addDays(22)->format('Y-m-d');

        Livewire::test(\App\Livewire\Isp\HotspotUser\Show::class, ['id' => $hotspotUser->id])
            ->call('openEditDueDateModal')
            ->assertSet('showEditDueDateModal', true)
            ->set('edit_due_date', $newDueDate)
            ->set('edit_due_date_reason', 'Diubah via detail hotspot')
            ->call('saveDueDate')
            ->assertHasNoErrors()
            ->assertSet('showEditDueDateModal', false)
            ->assertDispatched('toast');

        $cs = $hotspotUser->customerService->fresh();
        $this->assertEquals($newDueDate, $cs->due_date);
    }

    /**
     * 7. Pelanggan memiliki beberapa layanan (independent due dates).
     */
    public function test_07_customer_with_multiple_services_has_independent_due_dates(): void
    {
        $this->actingAs($this->adminUser);

        $customer = Customer::create([
            'name' => 'Multi Service Customer',
            'phone' => '081234567897',
            'branch_id' => $this->branch1->id,
        ]);

        $contract = Contract::create([
            'customer_id' => $customer->id,
            'contract_number' => 'CTR-MULTI-01',
            'start_date' => now(),
            'status' => 'active',
        ]);

        $dueDateService = app(CustomerBillingDueDateService::class);

        // Service 1: PPPoE
        $cs1 = CustomerService::create([
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'username' => 'multi_pppoe',
            'password' => 'pass1',
            'status' => 'active',
            'branch_id' => $this->branch1->id,
            'attributes' => ['due_date' => '2026-10-10'],
        ]);
        Subscription::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs1->id,
            'next_billing_date' => Carbon::parse('2026-10-10'),
            'billing_cycle' => 'monthly',
            'recurring_price' => 200000,
        ]);

        // Service 2: Hotspot
        $cs2 = CustomerService::create([
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->hotspotProfile->id,
            'username' => 'multi_hotspot',
            'password' => 'pass2',
            'status' => 'active',
            'branch_id' => $this->branch1->id,
            'attributes' => ['due_date' => '2026-10-20'],
        ]);
        Subscription::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs2->id,
            'next_billing_date' => Carbon::parse('2026-10-20'),
            'billing_cycle' => 'monthly',
            'recurring_price' => 100000,
        ]);

        $invoice1 = Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs1->id,
            'invoice_number' => 'INV-MULTI-PPPOE',
            'issue_date' => Carbon::parse('2026-10-01'),
            'due_date' => Carbon::parse('2026-10-10'),
            'total_amount' => 200000,
            'paid_amount' => 0,
            'status' => 'unpaid',
            'branch_id' => $this->branch1->id,
        ]);
        $invoice2 = Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs2->id,
            'invoice_number' => 'INV-MULTI-HOTSPOT',
            'issue_date' => Carbon::parse('2026-10-01'),
            'due_date' => Carbon::parse('2026-10-20'),
            'total_amount' => 100000,
            'paid_amount' => 0,
            'status' => 'unpaid',
            'branch_id' => $this->branch1->id,
        ]);

        $this->assertSame('2026-10-10', $dueDateService->getDueDate($cs1));
        $this->assertSame('2026-10-20', $dueDateService->getDueDate($cs2));

        // Update Service 1 due date to 2026-11-05
        $dueDateService->updateDueDate($cs1, '2026-11-05', 'Reschedule PPPoE only', $this->adminUser->id);

        $cs1Fresh = $cs1->fresh();
        $cs2Fresh = $cs2->fresh();

        $this->assertEquals('2026-11-05', $cs1Fresh->due_date);
        $this->assertEquals('2026-10-20', $cs2Fresh->due_date, 'Service 2 due date must remain untouched');

        $sub1 = Subscription::where('customer_service_id', $cs1->id)->first();
        $sub2 = Subscription::where('customer_service_id', $cs2->id)->first();

        $this->assertEquals('2026-11-05', $sub1->next_billing_date->format('Y-m-d'));
        $this->assertEquals('2026-10-20', $sub2->next_billing_date->format('Y-m-d'));
        $this->assertSame('2026-11-05', $invoice1->fresh()->due_date->format('Y-m-d'));
        $this->assertSame('2026-10-20', $invoice2->fresh()->due_date->format('Y-m-d'));
    }

    /**
     * 8. Invoice sudah dibayar tidak berubah (Paid invoice immutability).
     */
    public function test_08_paid_invoices_are_not_modified_when_due_date_changes(): void
    {
        $this->actingAs($this->adminUser);

        $customer = Customer::create([
            'name' => 'Paid Invoice Cust',
            'phone' => '081234567898',
            'branch_id' => $this->branch1->id,
        ]);
        $contract = Contract::create([
            'customer_id' => $customer->id,
            'contract_number' => 'CTR-PAID-01',
            'start_date' => now(),
            'status' => 'active',
        ]);
        $cs = CustomerService::create([
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'username' => 'paid_cust',
            'password' => 'secret',
            'status' => 'active',
            'branch_id' => $this->branch1->id,
            'attributes' => ['due_date' => '2026-09-10'],
        ]);

        $paidInvoice = Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'invoice_number' => 'INV-PAID-001',
            'issue_date' => Carbon::parse('2026-09-01'),
            'due_date' => Carbon::parse('2026-09-10'),
            'total_amount' => 200000,
            'paid_amount' => 200000,
            'status' => 'paid',
            'branch_id' => $this->branch1->id,
        ]);

        $dueDateService = app(CustomerBillingDueDateService::class);
        $dueDateService->updateDueDate($cs, '2026-10-25', 'Pembaruan due date', $this->adminUser->id);

        $this->assertEquals(
            '2026-09-10',
            $paidInvoice->fresh()->due_date->format('Y-m-d'),
            'Paid invoice due date must NEVER be altered'
        );
    }

    /**
     * 9. Invoice belum dibayar mengikuti kebijakan yang dipilih (Unpaid invoice update).
     */
    public function test_09_unpaid_invoices_update_due_date(): void
    {
        $this->actingAs($this->adminUser);

        $customer = Customer::create([
            'name' => 'Unpaid Invoice Cust',
            'phone' => '081234567899',
            'branch_id' => $this->branch1->id,
        ]);
        $contract = Contract::create([
            'customer_id' => $customer->id,
            'contract_number' => 'CTR-UNPAID-01',
            'start_date' => now(),
            'status' => 'active',
        ]);
        $cs = CustomerService::create([
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'username' => 'unpaid_cust',
            'password' => 'secret',
            'status' => 'active',
            'branch_id' => $this->branch1->id,
            'attributes' => ['due_date' => '2026-10-01'],
        ]);

        $unpaidInvoice = Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'invoice_number' => 'INV-UNPAID-001',
            'issue_date' => Carbon::parse('2026-10-01'),
            'due_date' => Carbon::parse('2026-10-08'),
            'total_amount' => 200000,
            'paid_amount' => 0,
            'status' => 'unpaid',
            'branch_id' => $this->branch1->id,
        ]);

        $dueDateService = app(CustomerBillingDueDateService::class);
        $res = $dueDateService->updateDueDate($cs, '2026-10-25', 'Follow payday policy', $this->adminUser->id);

        $this->assertEquals(1, $res['updated_invoices_count']);
        $this->assertEquals('2026-10-25', $unpaidInvoice->fresh()->due_date->format('Y-m-d'));
    }

    /**
     * 10. User tanpa permission ditolak.
     */
    public function test_10_user_without_billing_permission_is_rejected(): void
    {
        $customer = Customer::create([
            'name' => 'Protected Customer',
            'phone' => '081234567800',
            'branch_id' => $this->branch1->id,
        ]);
        $cs = CustomerService::create([
            'customer_id' => $customer->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'username' => 'protected_cust',
            'password' => 'secret',
            'status' => 'active',
            'branch_id' => $this->branch1->id,
            'attributes' => ['due_date' => '2026-10-10'],
        ]);

        $dueDateService = app(CustomerBillingDueDateService::class);

        $this->expectException(AuthorizationException::class);
        $dueDateService->updateDueDate($cs, '2026-10-30', 'Unauthorized try', $this->unauthorizedUser->id);
    }

    /**
     * 11. Cross-tenant update ditolak (Branch / Reseller isolation).
     */
    public function test_11_cross_tenant_update_is_rejected(): void
    {
        // Customer belongs to Reseller 2 in Branch 2
        $customer = Customer::create([
            'name' => 'Branch 2 Customer',
            'phone' => '081234567801',
            'branch_id' => $this->branch2->id,
            'reseller_id' => $this->resellerUser2->id,
        ]);
        $cs = CustomerService::create([
            'customer_id' => $customer->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'username' => 'branch2_cust',
            'password' => 'secret',
            'status' => 'active',
            'branch_id' => $this->branch2->id,
            'reseller_id' => $this->resellerUser2->id,
            'attributes' => ['due_date' => '2026-10-10'],
        ]);

        $dueDateService = app(CustomerBillingDueDateService::class);

        // Reseller 1 (Branch 1) attempts to update customer of Reseller 2 (Branch 2)
        $this->expectException(AuthorizationException::class);
        $dueDateService->updateDueDate($cs, '2026-10-30', 'Cross tenant attack', $this->resellerUser1->id);
    }

    /**
     * 12. Tidak ada duplikasi invoice setelah perubahan.
     */
    public function test_12_no_duplicate_invoices_generated_after_due_date_change(): void
    {
        $this->actingAs($this->adminUser);

        $provisioning = app(ProvisioningService::class);
        $res = $provisioning->activatePPPoEService([
            'name' => 'Single Invoice Cust',
            'phone' => '081234567802',
            'username' => 'single_inv_' . Str::random(3),
            'password' => 'secret123',
            'service_profile_id' => $this->pppoeProfile->id,
            'due_date' => '2026-10-15',
            'status' => 'active',
            'billing_cycle' => 'monthly',
        ], $this->adminUser->id);

        $cs = $res['customer_service'];
        $customerId = $cs->customer_id;

        $initialInvoiceCount = Invoice::where('customer_id', $customerId)->count();
        $this->assertEquals(1, $initialInvoiceCount);

        $dueDateService = app(CustomerBillingDueDateService::class);
        // Change due date 3 consecutive times
        $dueDateService->updateDueDate($cs, '2026-10-20', 'Change 1', $this->adminUser->id);
        $dueDateService->updateDueDate($cs, '2026-10-25', 'Change 2', $this->adminUser->id);
        $dueDateService->updateDueDate($cs, '2026-10-30', 'Change 3', $this->adminUser->id);

        $finalInvoiceCount = Invoice::where('customer_id', $customerId)->count();
        $this->assertEquals(
            1,
            $finalInvoiceCount,
            'Invoice count must remain strictly 1 with zero duplication'
        );

        $finalInvoice = Invoice::where('customer_id', $customerId)->first();
        $this->assertEquals('2026-10-30', $finalInvoice->due_date->format('Y-m-d'));
    }

    /**
     * 13. Default due date WAJIB mengikuti SSOT setting billing.due_days (PPPoE & Hotspot).
     */
    public function test_13_default_due_date_follows_billing_due_days_setting(): void
    {
        $this->actingAs($this->adminUser);

        Setting::setValue('billing.due_days', 21, 'integer', 'billing');
        $expected = now()->addDays(21)->format('Y-m-d');

        // PPPoE: nilai default form + hasil persist harus dari setting yang sama.
        Livewire::test(\App\Livewire\Isp\PPPoEUser\Create::class)
            ->assertSet('due_date', $expected)
            ->set('name', 'Setting Due PPPoE')
            ->set('phone', '081234567810')
            ->set('username', 'setting_due_pppoe_' . Str::random(3))
            ->set('password', 'password123')
            ->set('service_profile_id', $this->pppoeProfile->id)
            ->set('router_id', $this->router->id)
            ->call('save')
            ->assertHasNoErrors();

        $cs = CustomerService::where('username', 'LIKE', 'setting_due_pppoe_%')->first();
        $this->assertNotNull($cs);
        $this->assertEquals($expected, $cs->due_date);

        // Hotspot harus membaca SSOT yang sama.
        Livewire::test(\App\Livewire\Isp\HotspotUser\Create::class)
            ->assertSet('due_date', $expected);
    }

    /**
     * 14. activation_date wajib ikut tersimpan saat CustomerService sudah ada (bukan hanya saat create baru).
     */
    public function test_14_activation_date_applied_when_service_already_exists(): void
    {
        $this->actingAs($this->adminUser);
        $provisioning = app(ProvisioningService::class);

        $username = 'actdate_' . Str::random(4);
        $base = [
            'name' => 'Aktivasi Date Cust',
            'phone' => '081234567811',
            'username' => $username,
            'password' => 'secret123',
            'service_profile_id' => $this->pppoeProfile->id,
            'router_id' => $this->router->id,
            'status' => 'active',
            'billing_cycle' => 'monthly',
        ];

        $first = $provisioning->activatePPPoEService(
            $base + ['activation_date' => now()->format('Y-m-d')],
            $this->adminUser->id
        );
        $csFirst = $first['customer_service'];
        $originalActivatedAt = $csFirst->activated_at->format('Y-m-d');

        $newActivation = now()->subDays(30)->format('Y-m-d');
        $second = $provisioning->activatePPPoEService(
            $base + ['customer_id' => $csFirst->customer_id, 'activation_date' => $newActivation],
            $this->adminUser->id
        );

        $csFresh = $second['customer_service']->fresh();
        $this->assertEquals($newActivation, $csFresh->activated_at->format('Y-m-d'));
        $this->assertNotEquals($originalActivatedAt, $csFresh->activated_at->format('Y-m-d'));
    }

    /**
     * 15. Halaman Pengaturan Billing menulis kunci kanonik billing.due_days (SSOT).
     */
    public function test_15_admin_settings_writes_canonical_billing_due_days_key(): void
    {
        $this->actingAs($this->adminUser);

        Livewire::test(\App\Livewire\Admin\Settings\Index::class)
            ->set('invoice_due_days', 21)
            ->call('saveBilling')
            ->assertHasNoErrors();

        $this->assertEquals(21, (int) Setting::getValue('billing.due_days'));
        $this->assertNull(Setting::getValue('invoice_due_days'));
    }

    /**
     * 16. Pelanggan yang ter-isolir otomatis aktif kembali ketika jatuh tempo digeser ke depan
     *     dan tidak ada lagi tagihan yang lewat jatuh tempo.
     */
    public function test_16_moving_due_date_forward_reactivates_isolated_customer(): void
    {
        $this->actingAs($this->adminUser);

        $customer = Customer::create([
            'name' => 'Isolir Customer',
            'phone' => '081234567820',
            'branch_id' => $this->branch1->id,
            'status' => 'suspend',
        ]);

        $contract = Contract::create([
            'customer_id' => $customer->id,
            'contract_number' => 'CTR-ISOLIR-01',
            'start_date' => now()->subMonths(2),
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'username' => 'isolir_cust',
            'password' => 'secret',
            'status' => 'suspended',
            'suspended_at' => now()->subDays(3),
            'branch_id' => $this->branch1->id,
            'attributes' => ['due_date' => now()->subDays(3)->format('Y-m-d')],
        ]);

        Subscription::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs->id,
            'next_billing_date' => now()->subDays(3),
            'billing_cycle' => 'monthly',
            'recurring_price' => 200000,
        ]);

        $overdueInvoice = Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'invoice_number' => 'INV-ISOLIR-001',
            'issue_date' => now()->subDays(10),
            'due_date' => now()->subDays(3),
            'total_amount' => 200000,
            'paid_amount' => 0,
            'status' => 'overdue',
            'branch_id' => $this->branch1->id,
        ]);

        $newDueDate = now()->addDays(10)->format('Y-m-d');

        $dueDateService = app(CustomerBillingDueDateService::class);
        $res = $dueDateService->updateDueDate($cs, $newDueDate, 'Geser jatuh tempo, pulihkan layanan', $this->adminUser->id);

        // Invoice tidak lagi overdue dan mengikuti jatuh tempo baru
        $overdueFresh = $overdueInvoice->fresh();
        $this->assertEquals($newDueDate, $overdueFresh->due_date->format('Y-m-d'));
        $this->assertEquals('unpaid', $overdueFresh->status);

        // Layanan dan pelanggan kembali aktif
        $csFresh = $cs->fresh();
        $this->assertEquals('active', $csFresh->status);
        $this->assertNull($csFresh->suspended_at);
        $this->assertEquals('active', $customer->fresh()->status);

        $this->assertTrue($res['reactivated'], 'Layanan ter-isolir harus otomatis aktif kembali');
    }

    /**
     * 17. Layanan yang tidak ter-isolir tidak memicu reaktivasi (tidak ada side-effect).
     */
    public function test_17_active_service_does_not_trigger_reactivation(): void
    {
        $this->actingAs($this->adminUser);
        Queue::fake();

        $customer = Customer::create([
            'name' => 'Active Customer',
            'phone' => '081234567821',
            'branch_id' => $this->branch1->id,
            'status' => 'active',
        ]);

        $contract = Contract::create([
            'customer_id' => $customer->id,
            'contract_number' => 'CTR-ACTIVE-01',
            'start_date' => now()->subMonth(),
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'username' => 'active_cust',
            'password' => 'secret',
            'status' => 'active',
            'branch_id' => $this->branch1->id,
            'attributes' => ['due_date' => now()->format('Y-m-d')],
        ]);

        $newDueDate = now()->addDays(15)->format('Y-m-d');

        $dueDateService = app(CustomerBillingDueDateService::class);
        $res = $dueDateService->updateDueDate($cs, $newDueDate, 'Perpanjang jatuh tempo', $this->adminUser->id);

        $this->assertFalse($res['reactivated'], 'Layanan aktif biasa tidak boleh memicu reaktivasi');
        Queue::assertNotPushed(ReactivateCustomerJob::class);
    }

    public function test_18_moving_due_date_updates_partial_invoice_without_losing_partial_status(): void
    {
        $this->actingAs($this->adminUser);

        $customer = Customer::create([
            'name' => 'Partial Payment Customer',
            'phone' => '081234567822',
            'branch_id' => $this->branch1->id,
            'status' => 'active',
        ]);

        $contract = Contract::create([
            'customer_id' => $customer->id,
            'contract_number' => 'CTR-PARTIAL-01',
            'start_date' => now()->subMonth(),
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->hotspotProfile->id,
            'username' => 'partial_hotspot',
            'password' => 'secret',
            'status' => 'active',
            'branch_id' => $this->branch1->id,
            'attributes' => ['due_date' => now()->subDays(3)->format('Y-m-d')],
        ]);

        $invoice = Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'invoice_number' => 'INV-PARTIAL-001',
            'issue_date' => now()->subDays(10),
            'due_date' => now()->subDays(3),
            'total_amount' => 200000,
            'paid_amount' => 50000,
            'status' => 'partial',
            'branch_id' => $this->branch1->id,
        ]);

        $newDueDate = now()->addDays(10)->format('Y-m-d');

        app(CustomerBillingDueDateService::class)->updateDueDate(
            $cs,
            $newDueDate,
            'Geser jatuh tempo invoice parsial',
            $this->adminUser->id,
        );

        $invoice->refresh();
        $this->assertSame($newDueDate, $invoice->due_date->format('Y-m-d'));
        $this->assertSame('partial', $invoice->status);
        $this->assertSame('50000.00', $invoice->paid_amount);
    }

    public function test_19_auto_suspend_processes_overdue_partial_but_not_invoice_due_today(): void
    {
        $createServiceAndInvoice = function (string $suffix, Carbon $dueDate) {
            $customer = Customer::create([
                'name' => "Auto Suspend {$suffix}",
                'phone' => '0812345678' . ($suffix === 'today' ? '23' : '24'),
                'branch_id' => $this->branch1->id,
                'status' => 'active',
            ]);

            $contract = Contract::create([
                'customer_id' => $customer->id,
                'contract_number' => "CTR-AUTO-{$suffix}",
                'start_date' => now()->subMonth(),
                'status' => 'active',
            ]);

            $service = CustomerService::create([
                'customer_id' => $customer->id,
                'contract_id' => $contract->id,
                'service_profile_id' => $this->hotspotProfile->id,
                'username' => "auto_{$suffix}",
                'password' => 'secret',
                'status' => 'active',
                'branch_id' => $this->branch1->id,
            ]);

            Invoice::create([
                'uuid' => (string) Str::uuid(),
                'customer_id' => $customer->id,
                'contract_id' => $contract->id,
                'invoice_number' => "INV-AUTO-{$suffix}",
                'issue_date' => now()->subDays(10),
                'due_date' => $dueDate,
                'total_amount' => 200000,
                'paid_amount' => 50000,
                'status' => 'partial',
                'branch_id' => $this->branch1->id,
            ]);

            return $service;
        };

        $dueTodayService = $createServiceAndInvoice('today', now()->startOfDay());
        $overdueService = $createServiceAndInvoice('overdue', now()->subDay()->startOfDay());

        $this->mock(\App\Services\ISP\ISPProvisioningService::class)
            ->shouldReceive('suspendCustomerService')
            ->once()
            ->with(\Mockery::on(fn ($service) => (int) $service->id === (int) $overdueService->id))
            ->andReturn(['success' => true, 'errors' => []]);

        $this->artisan('billing:auto-suspend')->assertExitCode(0);

        $this->assertSame('active', $dueTodayService->fresh()->status);
        $this->assertSame('active', $overdueService->fresh()->status);
        $this->assertSame('partial', Invoice::where('invoice_number', 'INV-AUTO-today')->value('status'));
        $this->assertSame('partial', Invoice::where('invoice_number', 'INV-AUTO-overdue')->value('status'));
    }

    public function test_20_reactivation_job_only_restores_invoice_service(): void
    {
        $customer = Customer::create([
            'name' => 'Scoped Reactivation Customer',
            'phone' => '081234567825',
            'branch_id' => $this->branch1->id,
            'status' => 'suspend',
        ]);

        $contract = Contract::create([
            'customer_id' => $customer->id,
            'contract_number' => 'CTR-SCOPED-REACTIVATION',
            'start_date' => now()->subMonth(),
            'status' => 'active',
        ]);

        $pppoe = CustomerService::create([
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'username' => 'scoped_pppoe',
            'password' => 'secret',
            'status' => 'suspended',
            'branch_id' => $this->branch1->id,
        ]);

        $hotspot = CustomerService::create([
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->hotspotProfile->id,
            'username' => 'scoped_hotspot',
            'password' => 'secret',
            'status' => 'suspended',
            'branch_id' => $this->branch1->id,
        ]);

        $invoice = Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $pppoe->id,
            'invoice_number' => 'INV-SCOPED-REACTIVATION',
            'issue_date' => now(),
            'due_date' => now()->addDays(10),
            'total_amount' => 200000,
            'paid_amount' => 0,
            'status' => 'unpaid',
            'branch_id' => $this->branch1->id,
        ]);

        $provisioningService = \Mockery::mock(\App\Services\ISP\ISPProvisioningService::class);
        $provisioningService->shouldReceive('reactivateCustomerService')
            ->once()
            ->with(\Mockery::on(fn ($service) => (int) $service->id === (int) $pppoe->id))
            ->andReturn(['success' => true]);

        (new ReactivateCustomerJob($invoice, $pppoe->id))->handle($provisioningService);

        $this->assertSame('active', $pppoe->fresh()->status);
        $this->assertSame('suspended', $hotspot->fresh()->status);
        $this->assertSame('suspend', $customer->fresh()->status);
    }

    public function test_21_auto_suspend_only_targets_invoice_customer_service(): void
    {
        $customer = Customer::create([
            'name' => 'Scoped Auto Suspend Customer',
            'phone' => '081234567826',
            'branch_id' => $this->branch1->id,
            'status' => 'active',
        ]);

        $contract = Contract::create([
            'customer_id' => $customer->id,
            'contract_number' => 'CTR-SCOPED-AUTO',
            'start_date' => now()->subMonth(),
            'status' => 'active',
        ]);

        $pppoe = CustomerService::create([
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'username' => 'scoped_auto_pppoe',
            'password' => 'secret',
            'status' => 'active',
            'branch_id' => $this->branch1->id,
        ]);

        CustomerService::create([
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->hotspotProfile->id,
            'username' => 'scoped_auto_hotspot',
            'password' => 'secret',
            'status' => 'active',
            'branch_id' => $this->branch1->id,
        ]);

        Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $pppoe->id,
            'invoice_number' => 'INV-SCOPED-AUTO',
            'issue_date' => now()->subDays(10),
            'due_date' => now()->subDay()->startOfDay(),
            'total_amount' => 200000,
            'paid_amount' => 0,
            'status' => 'overdue',
            'branch_id' => $this->branch1->id,
        ]);

        $this->mock(\App\Services\ISP\ISPProvisioningService::class)
            ->shouldReceive('suspendCustomerService')
            ->once()
            ->with(\Mockery::on(fn ($service) => (int) $service->id === (int) $pppoe->id))
            ->andReturn(['success' => true, 'errors' => []]);

        $this->artisan('billing:auto-suspend')->assertExitCode(0);
    }

    /**
     * 22. Kolom "Jatuh Tempo Terakhir" pada halaman Isolir harus identik dengan
     *     resolver form Edit (CustomerBillingDueDateService::getDueDate) dan
     *     tidak menghasilkan baris ganda meski ada beberapa invoice terbuka.
     */
    public function test_22_isolir_page_due_date_matches_edit_form_resolver(): void
    {
        $this->actingAs($this->adminUser);

        $customer = Customer::create([
            'name' => 'Pelanggan Isolir Konsisten',
            'phone' => '081234567830',
            'branch_id' => $this->branch1->id,
            'status' => 'suspend',
        ]);

        $contract = Contract::create([
            'customer_id' => $customer->id,
            'contract_number' => 'CTR-ISOLIR-CONSISTENT',
            'start_date' => now()->subMonths(2),
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'username' => 'isolir_cons_' . Str::random(4),
            'password' => 'secret',
            'status' => 'suspended',
            'suspended_at' => now()->subDays(5),
            'branch_id' => $this->branch1->id,
        ]);

        $pppoe = PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'username' => $cs->username,
            'password' => 'secret',
            'customer_service_id' => $cs->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'router_id' => $this->router->id,
            'status' => 'suspended',
            'suspended_at' => now()->subDays(5),
            'branch_id' => $this->branch1->id,
        ]);

        // Dua invoice terbuka: yang terbaru harus dipakai (sama seperti form Edit).
        Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs->id,
            'invoice_number' => 'INV-ISOLIR-CONS-OLD',
            'issue_date' => now()->subDays(40),
            'due_date' => now()->subDays(30),
            'total_amount' => 200000,
            'paid_amount' => 0,
            'status' => 'overdue',
            'branch_id' => $this->branch1->id,
        ]);
        Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs->id,
            'invoice_number' => 'INV-ISOLIR-CONS-NEW',
            'issue_date' => now()->subDays(10),
            'due_date' => now()->subDays(3),
            'total_amount' => 200000,
            'paid_amount' => 0,
            'status' => 'overdue',
            'branch_id' => $this->branch1->id,
        ]);

        $expected = app(CustomerBillingDueDateService::class)->getDueDate($cs);
        $this->assertSame(now()->subDays(3)->format('Y-m-d'), $expected);

        $rows = app(\App\Services\Pelanggan\IsolirService::class)
            ->list(null, [], 'since_isolir', 'desc', 1, 50);

        $matching = collect($rows->items())->where('username', $pppoe->username);
        $this->assertCount(1, $matching, 'Halaman Isolir tidak boleh menghasilkan baris ganda.');
        $this->assertSame(
            $expected,
            \Illuminate\Support\Carbon::parse($matching->first()->last_due_date)->format('Y-m-d'),
            'Jatuh tempo di halaman Isolir harus sama dengan resolver form Edit.'
        );
    }

    /**
     * 23. Layanan hotspot hasil import (tanpa Subscription) harus dilengkapi
     *     mesin penagih sehingga memiliki tagihan belum lunas.
     */
    public function test_23_import_style_hotspot_service_gets_subscription_and_unpaid_invoice(): void
    {
        $this->actingAs($this->adminUser);

        $customer = Customer::create([
            'name' => 'Pelanggan Import Hotspot',
            'phone' => '081234567840',
            'branch_id' => $this->branch1->id,
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'customer_id' => $customer->id,
            'service_profile_id' => $this->hotspotProfile->id,
            'username' => 'import_hs_' . Str::random(4),
            'password' => 'secret',
            'status' => 'active',
            'branch_id' => $this->branch1->id,
        ]);

        HotspotUser::create([
            'uuid' => (string) Str::uuid(),
            'username' => $cs->username,
            'password' => 'secret',
            'customer_service_id' => $cs->id,
            'service_profile_id' => $this->hotspotProfile->id,
            'router_id' => $this->router->id,
            'status' => 'active',
            'branch_id' => $this->branch1->id,
        ]);

        // Kondisi awal: layanan ada, tetapi belum punya mesin penagih.
        $this->assertNull(Subscription::where('customer_service_id', $cs->id)->first());
        $this->assertSame(0, Invoice::where('customer_service_id', $cs->id)->count());

        $result = app(ServiceBillingProvisioner::class)->ensure($cs, $this->adminUser->id);

        $this->assertTrue($result['created_subscription']);
        $this->assertTrue($result['created_invoice']);

        $subscription = Subscription::where('customer_service_id', $cs->id)->first();
        $this->assertNotNull($subscription);
        $this->assertEqualsWithDelta(100000, (float) $subscription->recurring_price, 0.01);

        $invoice = Invoice::where('customer_service_id', $cs->id)->first();
        $this->assertNotNull($invoice);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertEqualsWithDelta(100000, (float) $invoice->total_amount, 0.01);
        $this->assertSame($invoice->due_date->format('Y-m-d'), $cs->fresh()->due_date);
    }

    /**
     * 24. Perintah backfill memasang Subscription + invoice pada hotspot yang belum tertagih.
     */
    public function test_24_backfill_command_provisions_hotspot_subscriptions(): void
    {
        $this->actingAs($this->adminUser);

        $customer = Customer::create([
            'name' => 'Pelanggan Backfill Hotspot',
            'phone' => '081234567841',
            'branch_id' => $this->branch1->id,
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'customer_id' => $customer->id,
            'service_profile_id' => $this->hotspotProfile->id,
            'username' => 'backfill_hs_' . Str::random(4),
            'password' => 'secret',
            'status' => 'active',
            'branch_id' => $this->branch1->id,
        ]);

        HotspotUser::create([
            'uuid' => (string) Str::uuid(),
            'username' => $cs->username,
            'password' => 'secret',
            'customer_service_id' => $cs->id,
            'service_profile_id' => $this->hotspotProfile->id,
            'router_id' => $this->router->id,
            'status' => 'active',
            'branch_id' => $this->branch1->id,
        ]);

        // Dry-run tidak boleh mengubah apa pun.
        $this->artisan('billing:backfill-hotspot-subscriptions', ['--dry-run' => true])
            ->assertSuccessful();
        $this->assertSame(0, Subscription::where('customer_service_id', $cs->id)->count());

        // Eksekusi nyata.
        $this->artisan('billing:backfill-hotspot-subscriptions')
            ->assertSuccessful();

        $this->assertNotNull(Subscription::where('customer_service_id', $cs->id)->first());
        $this->assertSame(
            1,
            Invoice::where('customer_service_id', $cs->id)->where('status', 'unpaid')->count()
        );
    }

    /**
     * 25. Saat pelanggan ganti paket, Subscription.recurring_price harus ikut ter-sync
     *     ke harga paket baru, DAN invoice periode berjalan yang BELUM LUNAS harus
     *     ikut menyesuaikan ke paket baru. Invoice yang sudah LUNAS bersifat immutable.
     */
    public function test_25_package_change_updates_subscription_price_and_outstanding_invoice(): void
    {
        $this->actingAs($this->adminUser);

        $customer = Customer::create([
            'name' => 'Pelanggan Ganti Paket',
            'phone' => '081234567842',
            'branch_id' => $this->branch1->id,
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'customer_id' => $customer->id,
            'service_profile_id' => $this->hotspotProfile->id,
            'username' => 'ganti_paket_' . Str::random(4),
            'password' => 'secret',
            'status' => 'active',
            'branch_id' => $this->branch1->id,
        ]);

        // Pasang mesin penagih awal (paket 100k).
        app(ServiceBillingProvisioner::class)->ensure($cs, $this->adminUser->id);

        $subscription = Subscription::where('customer_service_id', $cs->id)->first();
        $this->assertNotNull($subscription);
        $this->assertEqualsWithDelta(100000, (float) $subscription->recurring_price, 0.01);

        $existingInvoice = Invoice::where('customer_service_id', $cs->id)->first();
        $this->assertNotNull($existingInvoice);
        $this->assertEqualsWithDelta(100000, (float) $existingInvoice->total_amount, 0.01);
        $this->assertContains($existingInvoice->status, Invoice::OUTSTANDING_STATUSES);

        // Simulasikan ganti paket: 100k -> 200k.
        $cs->update(['service_profile_id' => $this->pppoeProfile->id]);

        // Sinkronkan harga Subscription (dipanggil oleh form Edit Hotspot/PPPoE/Reseller & popup Ganti Paket Isolir).
        $result = app(ServiceBillingProvisioner::class)->syncSubscriptionPrice($cs->fresh());

        $this->assertNotNull($result);
        $this->assertEqualsWithDelta(200000, (float) $result->fresh()->recurring_price, 0.01);

        // Invoice belum lunas wajib ikut berubah mengikuti paket baru.
        $invoiceAfter = Invoice::find($existingInvoice->id);
        $this->assertSame($existingInvoice->id, $invoiceAfter->id);
        $this->assertEqualsWithDelta(200000, (float) $invoiceAfter->fresh()->total_amount, 0.01);

        $firstItem = $invoiceAfter->fresh()->items()->first();
        $this->assertNotNull($firstItem);
        $this->assertEqualsWithDelta(200000, (float) $firstItem->unit_price, 0.01);
    }

    public function test_26_deleting_pppoe_user_cascades_soft_delete_to_customer_service(): void
    {
        $this->actingAs($this->adminUser);

        $customer = Customer::create([
            'name' => 'Pelanggan Cascade PPPoE',
            'phone' => '081234567850',
            'branch_id' => $this->branch1->id,
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'customer_id' => $customer->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'username' => 'cascade_pppoe_' . Str::random(4),
            'password' => 'secret',
            'status' => 'active',
            'branch_id' => $this->branch1->id,
        ]);

        $pppoe = PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'username' => $cs->username,
            'password' => 'secret',
            'customer_service_id' => $cs->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'status' => 'active',
            'branch_id' => $this->branch1->id,
        ]);

        $pppoe->delete();

        // Menghapus user PPPoE otomatis menonaktifkan (soft delete) layanan pelanggan.
        $this->assertSoftDeleted('pppoe_users', ['id' => $pppoe->id]);
        $this->assertSoftDeleted('customer_services', ['id' => $cs->id]);
        // Customer tetap utuh (tidak ikut terhapus).
        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'deleted_at' => null]);

        // Restore user memulihkan layanan pelanggan (simetri cascade).
        $pppoe->restore();
        $this->assertDatabaseHas('customer_services', ['id' => $cs->id, 'deleted_at' => null]);
    }

    public function test_27_deleting_hotspot_user_cascades_soft_delete_to_customer_service(): void
    {
        $this->actingAs($this->adminUser);

        $customer = Customer::create([
            'name' => 'Pelanggan Cascade Hotspot',
            'phone' => '081234567851',
            'branch_id' => $this->branch1->id,
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'customer_id' => $customer->id,
            'service_profile_id' => $this->hotspotProfile->id,
            'username' => 'cascade_hs_' . Str::random(4),
            'password' => 'secret',
            'status' => 'active',
            'branch_id' => $this->branch1->id,
        ]);

        $hotspot = HotspotUser::create([
            'uuid' => (string) Str::uuid(),
            'username' => $cs->username,
            'password' => 'secret',
            'customer_service_id' => $cs->id,
            'service_profile_id' => $this->hotspotProfile->id,
            'status' => 'active',
            'branch_id' => $this->branch1->id,
        ]);

        $hotspot->delete();

        $this->assertSoftDeleted('hotspot_users', ['id' => $hotspot->id]);
        $this->assertSoftDeleted('customer_services', ['id' => $cs->id]);
        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'deleted_at' => null]);
    }

    public function test_28_deleting_customer_still_cascades_without_recursion(): void
    {
        $this->actingAs($this->adminUser);

        $customer = Customer::create([
            'name' => 'Pelanggan Cascade Customer',
            'phone' => '081234567852',
            'branch_id' => $this->branch1->id,
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'customer_id' => $customer->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'username' => 'cascade_cust_' . Str::random(4),
            'password' => 'secret',
            'status' => 'active',
            'branch_id' => $this->branch1->id,
        ]);

        $pppoe = PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'username' => $cs->username,
            'password' => 'secret',
            'customer_service_id' => $cs->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'status' => 'active',
            'branch_id' => $this->branch1->id,
        ]);

        // Cascade Customer -> CustomerService -> PPPoEUser tanpa rekursi tak berujung.
        $customer->delete();

        $this->assertSoftDeleted('customers', ['id' => $customer->id]);
        $this->assertSoftDeleted('customer_services', ['id' => $cs->id]);
        $this->assertSoftDeleted('pppoe_users', ['id' => $pppoe->id]);
    }

    /**
     * 29. Ganti paket dari Customer360 CRM (Edit Layanan) harus menyinkronkan
     *     recurring_price Subscription & invoice periode berjalan yang belum lunas
     *     ke paket baru (gap yang ditutup agar konsisten dengan form Edit PPPoE/Hotspot).
     */
    public function test_29_crm_customer360_update_service_syncs_outstanding_invoice(): void
    {
        $this->actingAs($this->adminUser);

        $newProfile = ServiceProfile::create([
            'service_profile_type_id' => $this->pppoeProfile->service_profile_type_id,
            'code' => 'PKG-PPPOE-50M',
            'name' => 'Paket PPPoE 50M',
            'service_type' => 'pppoe',
            'price' => 300000,
            'base_price' => 300000,
            'download_speed' => 50,
            'upload_speed' => 50,
            'status' => 'active',
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'name' => 'Pelanggan Customer360 CRM',
            'phone' => '081234567860',
            'branch_id' => $this->branch1->id,
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'customer_id' => $customer->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'username' => 'c360_crm_' . Str::random(4),
            'password' => 'secret',
            'status' => 'active',
            'branch_id' => $this->branch1->id,
        ]);

        PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'username' => $cs->username,
            'password' => 'secret',
            'customer_service_id' => $cs->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'router_id' => $this->router->id,
            'status' => 'active',
            'branch_id' => $this->branch1->id,
        ]);

        // Mesin penagih awal (paket 200k) + invoice belum lunas.
        app(ServiceBillingProvisioner::class)->ensure($cs, $this->adminUser->id);

        $invoiceBefore = Invoice::where('customer_service_id', $cs->id)->first();
        $this->assertNotNull($invoiceBefore);
        $this->assertEqualsWithDelta(200000, (float) $invoiceBefore->total_amount, 0.01);
        $this->assertContains($invoiceBefore->status, Invoice::OUTSTANDING_STATUSES);

        // Ganti paket 200k -> 300k melalui modal Edit Layanan Customer360.
        Livewire::test(\App\Livewire\Crm\Customer\Customer360::class, ['id' => $customer->id])
            ->set('edit_service_id', $cs->id)
            ->set('edit_service_type', 'pppoe')
            ->set('edit_service_profile_id', $newProfile->id)
            ->set('edit_service_username', $cs->username)
            ->call('updateService')
            ->assertHasNoErrors();

        $subscription = Subscription::where('customer_service_id', $cs->id)->first();
        $this->assertNotNull($subscription);
        $this->assertEqualsWithDelta(300000, (float) $subscription->fresh()->recurring_price, 0.01);

        $invoiceAfter = Invoice::find($invoiceBefore->id);
        $this->assertEqualsWithDelta(300000, (float) $invoiceAfter->fresh()->total_amount, 0.01);
    }

    /**
     * 30. Ganti paket dari Customer360 Reseller Portal (Edit Layanan) juga harus
     *     menyinkronkan harga Subscription & invoice belum lunas ke paket baru.
     */
    public function test_30_reseller_customer360_update_service_syncs_outstanding_invoice(): void
    {
        $this->actingAs($this->adminUser);

        $newProfile = ServiceProfile::create([
            'service_profile_type_id' => $this->pppoeProfile->service_profile_type_id,
            'code' => 'PKG-PPPOE-50M-R',
            'name' => 'Paket PPPoE 50M R',
            'service_type' => 'pppoe',
            'price' => 350000,
            'base_price' => 350000,
            'download_speed' => 50,
            'upload_speed' => 50,
            'status' => 'active',
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'name' => 'Pelanggan Customer360 Reseller',
            'phone' => '081234567861',
            'branch_id' => $this->branch1->id,
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'customer_id' => $customer->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'username' => 'c360_res_' . Str::random(4),
            'password' => 'secret',
            'status' => 'active',
            'branch_id' => $this->branch1->id,
        ]);

        PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'username' => $cs->username,
            'password' => 'secret',
            'customer_service_id' => $cs->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'router_id' => $this->router->id,
            'status' => 'active',
            'branch_id' => $this->branch1->id,
        ]);

        app(ServiceBillingProvisioner::class)->ensure($cs, $this->adminUser->id);

        $invoiceBefore = Invoice::where('customer_service_id', $cs->id)->first();
        $this->assertNotNull($invoiceBefore);
        $this->assertEqualsWithDelta(200000, (float) $invoiceBefore->total_amount, 0.01);

        Livewire::test(\App\Livewire\ResellerPortal\Customer\Customer360::class, ['id' => $customer->id])
            ->set('edit_service_id', $cs->id)
            ->set('edit_service_type', 'pppoe')
            ->set('edit_service_profile_id', $newProfile->id)
            ->set('edit_service_username', $cs->username)
            ->call('updateService')
            ->assertHasNoErrors();

        $subscription = Subscription::where('customer_service_id', $cs->id)->first();
        $this->assertNotNull($subscription);
        $this->assertEqualsWithDelta(350000, (float) $subscription->fresh()->recurring_price, 0.01);

        $invoiceAfter = Invoice::find($invoiceBefore->id);
        $this->assertEqualsWithDelta(350000, (float) $invoiceAfter->fresh()->total_amount, 0.01);
    }
}
