<?php

namespace Tests\Feature\Keuangan;

use App\Livewire\Keuangan\BukuKomisiSales\Index as LedgerIndex;
use App\Models\CRM\Customer;
use App\Models\Keuangan\SalesCommissionEntry;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentService;
use App\Services\Keuangan\SalesCommissionLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class SalesCommissionLedgerTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $roleName, array $attrs = []): User
    {
        $role = Role::firstOrCreate(['name' => $roleName], ['display_name' => ucfirst($roleName), 'guard_name' => 'web']);
        $user = User::factory()->create(array_merge(['is_active' => true], $attrs));
        $user->roles()->attach($role->id);
        return $user;
    }

    private function setGlobalPercent(float $percent): void
    {
        Setting::setValue('sales_commission_percent', $percent, 'billing');
        Cache::forget(Setting::getCacheKey());
    }

    private function makeCustomer(array $attrs = []): Customer
    {
        return Customer::create(array_merge([
            'uuid' => (string) Str::uuid(),
            'name' => 'Pelanggan Komisi Sales',
            'code' => '2026123' . random_int(100, 999),
            'phone' => '0812345000' . random_int(10, 99),
            'status' => 'active',
        ], $attrs));
    }

    private function payInvoice(Customer $customer, User $actor, float $unitPrice = 200000): void
    {
        $invoice = app(InvoiceService::class)->createInvoice(
            customerId: $customer->id,
            userId: $actor->id,
            items: [[
                'description' => 'Home 20 Mbps',
                'quantity' => 1,
                'unit_price' => $unitPrice,
            ]],
        );

        app(PaymentService::class)->createPayment(
            customerId: $customer->id,
            amount: $unitPrice,
            userId: $actor->id,
            invoiceIds: [$invoice->id],
            method: 'cash',
            status: 'success',
        );
    }

    public function test_paid_invoice_accrues_sales_commission_entry(): void
    {
        $this->setGlobalPercent(10);
        $admin = $this->createUserWithRole('administrator');
        $sales = $this->createUserWithRole('marketing', ['commission_percent' => null]);
        $customer = $this->makeCustomer(['sales_id' => $sales->id]);

        $this->payInvoice($customer, $admin);

        $entry = SalesCommissionEntry::first();
        $this->assertNotNull($entry);
        $this->assertEquals($sales->id, $entry->sales_id);
        $this->assertEquals(200000.0, (float) $entry->base_amount);
        $this->assertEquals(10.0, (float) $entry->percent);
        $this->assertEquals(20000.0, (float) $entry->amount);
        $this->assertEquals('unpaid', $entry->status);
    }

    public function test_per_sales_override_is_used_for_accrual(): void
    {
        $this->setGlobalPercent(10);
        $admin = $this->createUserWithRole('administrator');
        $sales = $this->createUserWithRole('marketing', ['commission_percent' => 15]);
        $customer = $this->makeCustomer(['sales_id' => $sales->id]);

        $this->payInvoice($customer, $admin);

        $this->assertEquals(30000.0, (float) SalesCommissionEntry::first()->amount);
    }

    public function test_no_accrual_when_customer_has_no_sales(): void
    {
        $this->setGlobalPercent(10);
        $admin = $this->createUserWithRole('administrator');
        $customer = $this->makeCustomer();

        $this->payInvoice($customer, $admin);

        $this->assertEquals(0, SalesCommissionEntry::count());
    }

    public function test_reconcile_is_idempotent_and_backfills_missing_entries(): void
    {
        $this->setGlobalPercent(10);
        $admin = $this->createUserWithRole('administrator');
        $sales = $this->createUserWithRole('marketing', ['commission_percent' => null]);
        $service = app(SalesCommissionLedgerService::class);

        // Pelanggan tanpa sales saat bayar -> tidak ada entri
        $customer = $this->makeCustomer();
        $this->payInvoice($customer, $admin);
        $this->assertEquals(0, SalesCommissionEntry::count());

        // Sales ditunjuk setelah pembayaran -> reconcile membuat entri
        $customer->update(['sales_id' => $sales->id]);
        $this->assertEquals(1, $service->reconcile(null, null, $admin->id));
        $this->assertEquals(1, SalesCommissionEntry::count());

        // Reconcile ulang tidak menduplikasi
        $this->assertEquals(0, $service->reconcile(null, null, $admin->id));
        $this->assertEquals(1, SalesCommissionEntry::count());
    }

    public function test_payout_marks_entries_paid_and_records_batch_then_void_reverts(): void
    {
        $this->setGlobalPercent(10);
        $admin = $this->createUserWithRole('administrator');
        $sales = $this->createUserWithRole('marketing', ['commission_percent' => null]);
        $customer = $this->makeCustomer(['sales_id' => $sales->id]);

        $this->payInvoice($customer, $admin);
        $this->payInvoice($customer, $admin);

        $service = app(SalesCommissionLedgerService::class);
        $summary = $service->getSalesSummary()->firstWhere('sales_id', $sales->id);
        $this->assertEquals(40000.0, $summary['unpaid_total']);

        $payout = $service->payOut($sales->id, ['method' => 'transfer', 'notes' => 'cair'], $admin->id);
        $this->assertEquals(40000.0, (float) $payout->total_amount);
        $this->assertEquals(2, (int) $payout->entry_count);
        $this->assertEquals(0, SalesCommissionEntry::where('status', 'unpaid')->count());
        $this->assertEquals(2, SalesCommissionEntry::where('status', 'paid')->count());

        // Void -> kembali unpaid, batch terhapus
        $this->assertTrue($service->voidPayout($payout->id));
        $this->assertEquals(2, SalesCommissionEntry::where('status', 'unpaid')->count());
        $this->assertEquals(0, SalesCommissionEntry::where('status', 'paid')->count());
    }

    public function test_payout_without_unpaid_entries_throws_validation_error(): void
    {
        $this->setGlobalPercent(10);
        $admin = $this->createUserWithRole('administrator');
        $sales = $this->createUserWithRole('marketing', ['commission_percent' => null]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(SalesCommissionLedgerService::class)->payOut($sales->id, [], $admin->id);
    }

    public function test_ledger_page_renders_for_admin_and_can_payout_via_component(): void
    {
        $this->setGlobalPercent(10);
        $admin = $this->createUserWithRole('administrator');
        $sales = $this->createUserWithRole('marketing', ['commission_percent' => null]);
        $customer = $this->makeCustomer(['sales_id' => $sales->id]);
        $this->payInvoice($customer, $admin);

        $this->actingAs($admin);

        Livewire::test(LedgerIndex::class)
            ->assertSee('Buku Komisi Sales')
            ->assertSee($sales->name)
            ->call('openPayout', $sales->id)
            ->assertSet('showPayoutModal', true)
            ->call('confirmPayout')
            ->assertHasNoErrors();

        $this->assertEquals(1, SalesCommissionEntry::where('status', 'paid')->count());
    }
}
