<?php

namespace Tests\Feature\Billing;

use App\Jobs\Billing\GenerateInvoiceJob;
use App\Jobs\Billing\GenerateRecurringInvoiceJob;
use App\Models\Billing\Invoice;
use App\Models\Billing\Subscription;
use App\Models\CRM\Contract;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\Router;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\Master\Branch;
use App\Models\Role;
use App\Models\User;
use App\Services\Billing\PeriodeTagihanService;
use App\Services\ISP\PPPoEService;
use App\Services\Provisioning\ProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class InvoiceDeduplicationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Branch $branch;
    protected Router $router;
    protected ServiceProfile $profile120;
    protected ServiceProfile $profile150;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => 'administrator'], ['display_name' => 'Administrator']);
        Role::firstOrCreate(['name' => 'customer'], ['display_name' => 'Customer']);

        $this->branch = Branch::create([
            'uuid' => (string) Str::uuid(),
            'code' => 'PST',
            'name' => 'Kantor Pusat',
            'is_active' => true,
        ]);

        $this->admin = User::factory()->create([
            'name' => 'Admin Billing',
            'email' => 'admin_inv_dedup@test.com',
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $this->admin->roles()->attach($adminRole->id);

        $this->router = Router::create([
            'code' => 'RTR-INV',
            'name' => 'Router Test',
            'ip_address' => '10.10.20.1',
            'username' => 'admin',
            'password' => 'admin',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $type = ServiceProfileType::firstOrCreate(
            ['code' => 'PPPOE'],
            ['name' => 'PPPoE', 'status' => 'active']
        );

        $this->profile120 = ServiceProfile::create([
            'service_profile_type_id' => $type->id,
            'code' => 'HOME-120',
            'name' => 'Home 120',
            'service_type' => 'pppoe',
            'base_price' => 120000,
            'is_active' => true,
        ]);

        $this->profile150 = ServiceProfile::create([
            'service_profile_type_id' => $type->id,
            'code' => 'HOME-150',
            'name' => 'Home 150',
            'service_type' => 'pppoe',
            'base_price' => 150000,
            'is_active' => true,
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

    public function test_activating_pppoe_service_creates_exactly_one_invoice_with_package_description(): void
    {
        $mockPppoe = Mockery::mock(PPPoEService::class);
        $mockUser = new PPPoEUser(['username' => 'medi_ds', 'status' => 'active']);
        $mockUser->id = 10;
        $mockPppoe->shouldReceive('createPPPoEUser')->once()->andReturn($mockUser);
        $mockPppoe->shouldReceive('activatePPPoEUser')->zeroOrMoreTimes()->andReturn($mockUser);
        $this->app->instance(PPPoEService::class, $mockPppoe);

        $result = app(ProvisioningService::class)->activatePPPoEService([
            'name' => 'Medi',
            'phone' => '083200825222',
            'username' => 'medi_ds',
            'password' => 'secret123',
            'service_profile_id' => $this->profile120->id,
            'router_id' => $this->router->id,
            'branch_id' => $this->branch->id,
            'due_date' => now()->addDays(7)->format('Y-m-d'),
            'status' => 'active',
        ], $this->admin->id);

        $customer = $result['customer'];
        $sub = $result['subscription']->fresh();

        $invoices = Invoice::withoutGlobalScopes()
            ->with('items')
            ->where('customer_id', $customer->id)
            ->get();

        $this->assertCount(1, $invoices, 'Activation must create exactly ONE initial invoice.');
        $this->assertStringContainsString('Home 120', $invoices->first()->items->first()->description);
        $this->assertNotNull($sub->last_billing_date, 'Subscription last_billing_date must be initialized after first invoice.');
    }

    public function test_billing_jobs_do_not_duplicate_invoice_in_same_month_even_when_due_date_passes(): void
    {
        $customer = Customer::create([
            'code' => '2026120607',
            'name' => 'Medi',
            'phone' => '083200825222',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $contract = Contract::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_number' => 'CTR-MEDI-01',
            'start_date' => now(),
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->profile120->id,
            'username' => 'medi_ds',
            'password' => 'secret',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        // Due date is in the past (still inside this month), and this month's invoice already exists
        $sub = Subscription::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs->id,
            'status' => 'active',
            'start_date' => now()->startOfMonth(),
            'last_billing_date' => now(),
            'next_billing_date' => now()->subDay(),
            'billing_cycle' => 'monthly',
            'recurring_price' => 120000,
        ]);

        Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs->id,
            'invoice_number' => 'INV-THISMONTH-01',
            'issue_date' => now(),
            'due_date' => now()->addDays(7),
            'total_amount' => 120000,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'status' => 'unpaid',
            'branch_id' => $this->branch->id,
        ]);

        GenerateInvoiceJob::dispatchSync($sub);
        GenerateInvoiceJob::dispatchSync($sub);
        GenerateRecurringInvoiceJob::dispatchSync($sub);

        $this->assertEquals(1, Invoice::withoutGlobalScopes()->where('customer_service_id', $cs->id)->count());
        $this->assertTrue($sub->fresh()->next_billing_date->isFuture());
    }

    public function test_generate_invoice_job_creates_single_invoice_when_new_month_is_due(): void
    {
        $customer = Customer::create([
            'code' => '2026110607',
            'name' => 'Sanip',
            'phone' => '083200825333',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $contract = Contract::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_number' => 'CTR-SANIP-01',
            'start_date' => now()->subMonth(),
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->profile120->id,
            'username' => 'sanip_ds',
            'password' => 'secret',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $sub = Subscription::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs->id,
            'status' => 'active',
            'start_date' => now()->subMonth(),
            'last_billing_date' => now()->subMonth(),
            'next_billing_date' => now()->subMinute(),
            'billing_cycle' => 'monthly',
            'recurring_price' => 120000,
        ]);

        Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs->id,
            'invoice_number' => 'INV-LASTMONTH-01',
            'issue_date' => now()->subMonth(),
            'due_date' => now()->subMonth()->addDays(7),
            'total_amount' => 120000,
            'paid_amount' => 120000,
            'currency' => 'IDR',
            'status' => 'paid',
            'branch_id' => $this->branch->id,
        ]);

        // Dispatch twice in parallel/cron overlap -> still creates only 1 new invoice for this month
        GenerateInvoiceJob::dispatchSync($sub);
        GenerateInvoiceJob::dispatchSync($sub);

        $this->assertEquals(2, Invoice::withoutGlobalScopes()->where('customer_service_id', $cs->id)->count());
    }

    public function test_periode_tagihan_respects_per_service_and_deduplicate_command_cleans_unpaid_duplicates(): void
    {
        $customer = Customer::create([
            'code' => '2026120606',
            'name' => 'Tes Baru',
            'phone' => '032558522',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $contract = Contract::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_number' => 'CTR-TES-01',
            'start_date' => now(),
            'status' => 'active',
        ]);

        $cs1 = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->profile120->id,
            'username' => 'tesbaru',
            'password' => 'pppoe',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $cs2 = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->profile150->id,
            'username' => 'TesLagi@diah',
            'password' => 'pass',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        Subscription::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs1->id,
            'status' => 'active',
            'start_date' => now(),
            'next_billing_date' => now()->addMonth(),
            'billing_cycle' => 'monthly',
            'recurring_price' => 120000,
        ]);

        Subscription::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs2->id,
            'status' => 'active',
            'start_date' => now(),
            'next_billing_date' => now()->addMonth(),
            'billing_cycle' => 'monthly',
            'recurring_price' => 150000,
        ]);

        // Service 1 already has 2 duplicate unpaid invoices this month; Service 2 has 0
        Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs1->id,
            'invoice_number' => 'INV-DUP-1A',
            'issue_date' => now(),
            'due_date' => now()->addDays(7),
            'total_amount' => 120000,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'status' => 'unpaid',
            'branch_id' => $this->branch->id,
        ]);

        Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs1->id,
            'invoice_number' => 'INV-DUP-1B',
            'issue_date' => now(),
            'due_date' => now()->addDays(7),
            'total_amount' => 120000,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'status' => 'unpaid',
            'branch_id' => $this->branch->id,
        ]);

        $res = app(PeriodeTagihanService::class)->generateForPeriod((int) now()->year, (int) now()->month, $this->admin->id);
        $this->assertEquals(1, $res['count'], 'Only Service 2 should get a new monthly invoice.');

        // Dry run keeps all 3 invoices
        $this->artisan('billing:deduplicate-invoices')->assertExitCode(0);
        $this->assertEquals(3, Invoice::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])->where('customer_id', $customer->id)->count());

        // Force deletes only the duplicate unpaid invoice on Service 1
        $this->artisan('billing:deduplicate-invoices', ['--force' => true])->assertExitCode(0);
        $this->assertEquals(2, Invoice::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])->where('customer_id', $customer->id)->count());
        $this->assertEquals(1, Invoice::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])->where('customer_service_id', $cs1->id)->count());
        $this->assertEquals(1, Invoice::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])->where('customer_service_id', $cs2->id)->count());
    }

    public function test_customer_portal_excludes_soft_deleted_and_cancelled_invoices_and_returns_404_on_deleted_detail(): void
    {
        $customerUser = User::factory()->create([
            'name' => 'Pelanggan Portal',
            'email' => 'portal_inv@test.com',
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $customerRole = Role::where('name', 'customer')->firstOrFail();
        $customerUser->roles()->attach($customerRole->id);

        $customer = Customer::create([
            'user_id' => $customerUser->id,
            'code' => '2026120801',
            'name' => 'Pelanggan Portal',
            'phone' => '081234560001',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $contract = Contract::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_number' => 'CTR-PORTAL-01',
            'start_date' => now(),
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->profile120->id,
            'username' => 'portal_pppoe',
            'password' => 'secret',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        // 1 legacy invoice (customer_service_id = null) + 1 service invoice in same month -> same amount
        $legacyDup = Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => null,
            'invoice_number' => 'INV-PORTAL-LEGACY',
            'issue_date' => now(),
            'due_date' => now()->addDays(7),
            'total_amount' => 120000,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'status' => 'unpaid',
            'branch_id' => $this->branch->id,
        ]);

        $activeInv = Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs->id,
            'invoice_number' => 'INV-PORTAL-ACTIVE',
            'issue_date' => now(),
            'due_date' => now()->addDays(7),
            'total_amount' => 120000,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'status' => 'unpaid',
            'branch_id' => $this->branch->id,
        ]);

        $cancelledInv = Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs->id,
            'invoice_number' => 'INV-PORTAL-CANCELLED',
            'issue_date' => now(),
            'due_date' => now()->addDays(7),
            'total_amount' => 120000,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'status' => 'cancelled',
            'branch_id' => $this->branch->id,
        ]);

        // Deduplicate cleans up legacy + service-linked duplicate on single-service customer
        $this->artisan('billing:deduplicate-invoices', ['--force' => true])->assertExitCode(0);
        $this->assertSoftDeleted('invoices', ['id' => $legacyDup->id]);

        $billingSvc = app(\App\Services\CustomerPortal\CustomerBillingService::class);
        $paginated = $billingSvc->getPaginatedInvoices($customer->id);
        $this->assertCount(1, $paginated->items(), 'Soft-deleted and cancelled invoices must not appear in customer portal.');
        $this->assertSame($activeInv->id, $paginated->items()[0]->id);
        $this->assertNull($billingSvc->getInvoiceDetails($customer->id, $legacyDup->id));
        $this->assertNull($billingSvc->getInvoiceDetails($customer->id, $cancelledInv->id));

        $dashboard = app(\App\Services\CustomerPortal\CustomerDashboardService::class)->getDashboardData($customer->id);
        $this->assertCount(1, $dashboard['active_invoices']);
        $this->assertCount(1, $dashboard['recent_invoices']);
        $this->assertEquals(120000.0, (float) $dashboard['total_outstanding']);

        // Web Customer Portal routes: active invoice returns 200, soft-deleted duplicate returns 404
        $this->actingAs($customerUser)
            ->get(route('customer-portal.billing.invoice-list'))
            ->assertOk()
            ->assertSee($activeInv->invoice_number)
            ->assertDontSee($legacyDup->invoice_number)
            ->assertDontSee($cancelledInv->invoice_number);

        $this->actingAs($customerUser)
            ->get(route('customer-portal.billing.invoice-show', $activeInv->id))
            ->assertOk()
            ->assertSee($activeInv->invoice_number);

        $this->actingAs($customerUser)
            ->get(route('customer-portal.billing.invoice-show', $legacyDup->id))
            ->assertNotFound();

        // SubscriptionService does not create duplicate active subscription for same CustomerService
        $subSvc = app(\App\Services\Billing\SubscriptionService::class);
        $sub1 = $subSvc->createSubscription($cs, $contract, 120000, $this->admin->id);
        $sub2 = $subSvc->createSubscription($cs, $contract, 120000, $this->admin->id);
        $this->assertSame($sub1->id, $sub2->id);
        $this->assertEquals(1, Subscription::withoutGlobalScopes()->where('customer_service_id', $cs->id)->where('status', 'active')->count());
    }
}
