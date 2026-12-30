<?php

namespace Tests\Feature\Keuangan;

use App\Livewire\Admin\Settings\Index as SettingsIndex;
use App\Models\CRM\Customer;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentService;
use App\Services\Keuangan\IncomeReportService;
use App\Services\Keuangan\SalesCommissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class SalesCommissionTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $roleName, array $attrs = []): User
    {
        $role = Role::firstOrCreate(['name' => $roleName], ['display_name' => ucfirst($roleName), 'guard_name' => 'web']);
        $user = User::factory()->create(array_merge(['is_active' => true], $attrs));
        $user->roles()->attach($role->id);
        return $user;
    }

    public function test_global_and_per_sales_commission_percentage_resolution(): void
    {
        $service = app(SalesCommissionService::class);

        // Global default 10%
        Setting::setValue('sales_commission_percent', 10, 'billing');
        Cache::forget(Setting::getCacheKey());

        $salesDefault = $this->createUserWithRole('marketing', ['commission_percent' => null]);
        $salesVip = $this->createUserWithRole('marketing', ['commission_percent' => 20]);

        $this->assertEquals(10.0, $service->resolveEffectivePercent($salesDefault));
        $this->assertEquals(20.0, $service->resolveEffectivePercent($salesVip));

        // Komisi = persen × harga jual paket
        $this->assertEquals(10000.0, $service->calculateCommission(100000, $salesDefault));
        $this->assertEquals(20000.0, $service->calculateCommission(100000, $salesVip));

        // Harga jual <= 0 => komisi 0
        $this->assertEquals(0.0, $service->calculateCommission(0, $salesVip));
    }

    public function test_global_sales_commission_percent_is_clamped_to_valid_range(): void
    {
        $service = app(SalesCommissionService::class);

        Setting::setValue('sales_commission_percent', 150, 'billing');
        Cache::forget(Setting::getCacheKey());
        $this->assertEquals(100.0, $service->getGlobalCommissionPercent());

        Setting::setValue('sales_commission_percent', -5, 'billing');
        Cache::forget(Setting::getCacheKey());
        $this->assertEquals(0.0, $service->getGlobalCommissionPercent());
    }

    public function test_admin_can_save_global_sales_commission_setting(): void
    {
        $admin = $this->createUserWithRole('administrator');
        $this->actingAs($admin);

        Livewire::test(SettingsIndex::class)
            ->set('sales_commission_percent', 12.5)
            ->call('saveBilling')
            ->assertHasNoErrors();

        Cache::forget(Setting::getCacheKey());
        $this->assertEquals(12.5, (float) Setting::getValue('sales_commission_percent'));
    }

    public function test_income_report_surfaces_sales_commission_following_customer_sales_id(): void
    {
        Setting::setValue('sales_commission_percent', 10, 'billing');
        Cache::forget(Setting::getCacheKey());

        $admin = $this->createUserWithRole('administrator');
        $sales = $this->createUserWithRole('marketing', ['commission_percent' => null]);

        $customer = Customer::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Pelanggan Komisi Sales 10 Persen',
            'code' => '2026123001',
            'phone' => '081234500099',
            'status' => 'active',
            'sales_id' => $sales->id,
        ]);

        $invoice = app(InvoiceService::class)->createInvoice(
            customerId: $customer->id,
            userId: $admin->id,
            items: [[
                'description' => 'Home 20 Mbps',
                'quantity' => 1,
                'unit_price' => 200000,
            ]],
        );

        app(PaymentService::class)->createPayment(
            customerId: $customer->id,
            amount: 200000,
            userId: $admin->id,
            invoiceIds: [$invoice->id],
            method: 'cash',
            status: 'success',
        );

        $report = app(IncomeReportService::class)->getTransactions([
            'user_type' => 'customer',
        ]);

        $this->assertCount(1, $report['rows']);
        // Komisi sales = 10% × 200.000 = 20.000
        $this->assertEquals(20000.0, (float) $report['rows']->first()['fee_sales']);
        $this->assertEquals(20000.0, (float) $report['summary']['fee_sales']);
    }

    public function test_per_sales_override_used_in_income_report(): void
    {
        // Global 10% tapi sales punya override 15%
        Setting::setValue('sales_commission_percent', 10, 'billing');
        Cache::forget(Setting::getCacheKey());

        $admin = $this->createUserWithRole('administrator');
        $sales = $this->createUserWithRole('marketing', ['commission_percent' => 15]);

        $customer = Customer::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Pelanggan Override Sales 15 Persen',
            'code' => '2026123002',
            'phone' => '081234500098',
            'status' => 'active',
            'sales_id' => $sales->id,
        ]);

        $invoice = app(InvoiceService::class)->createInvoice(
            customerId: $customer->id,
            userId: $admin->id,
            items: [[
                'description' => 'Home 20 Mbps',
                'quantity' => 1,
                'unit_price' => 200000,
            ]],
        );

        app(PaymentService::class)->createPayment(
            customerId: $customer->id,
            amount: 200000,
            userId: $admin->id,
            invoiceIds: [$invoice->id],
            method: 'cash',
            status: 'success',
        );

        $report = app(IncomeReportService::class)->getTransactions([
            'user_type' => 'customer',
        ]);

        // Komisi sales = 15% × 200.000 = 30.000
        $this->assertEquals(30000.0, (float) $report['rows']->first()['fee_sales']);
    }

    public function test_customer_without_sales_has_zero_sales_commission(): void
    {
        Setting::setValue('sales_commission_percent', 10, 'billing');
        Cache::forget(Setting::getCacheKey());

        $admin = $this->createUserWithRole('administrator');

        $customer = Customer::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Pelanggan Tanpa Sales',
            'code' => '2026123003',
            'phone' => '081234500097',
            'status' => 'active',
        ]);

        $invoice = app(InvoiceService::class)->createInvoice(
            customerId: $customer->id,
            userId: $admin->id,
            items: [[
                'description' => 'Home 20 Mbps',
                'quantity' => 1,
                'unit_price' => 200000,
            ]],
        );

        app(PaymentService::class)->createPayment(
            customerId: $customer->id,
            amount: 200000,
            userId: $admin->id,
            invoiceIds: [$invoice->id],
            method: 'cash',
            status: 'success',
        );

        $report = app(IncomeReportService::class)->getTransactions([
            'user_type' => 'customer',
        ]);

        $this->assertEquals(0.0, (float) $report['rows']->first()['fee_sales']);
    }
}
