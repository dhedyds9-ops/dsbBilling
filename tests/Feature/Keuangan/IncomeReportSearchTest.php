<?php

namespace Tests\Feature\Keuangan;

use App\Models\CRM\Customer;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\ISP\Voucher;
use App\Models\ISP\VoucherPool;
use App\Models\Role;
use App\Models\User;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentService;
use App\Services\Keuangan\IncomeReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class IncomeReportSearchTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $role = Role::firstOrCreate(['name' => 'administrator'], ['display_name' => 'Administrator', 'guard_name' => 'web']);
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->attach($role->id);

        return $user;
    }

    private function makePaidInvoice(User $admin, string $name, string $code, string $invoiceNumber, float $amount): void
    {
        $customer = Customer::create([
            'uuid' => (string) Str::uuid(),
            'name' => $name,
            'code' => $code,
            'phone' => '081200000000',
            'status' => 'active',
        ]);

        $invoice = app(InvoiceService::class)->createInvoice(
            customerId: $customer->id,
            userId: $admin->id,
            items: [[
                'description' => 'Paket Uji',
                'quantity' => 1,
                'unit_price' => $amount,
            ]],
            invoiceNumber: $invoiceNumber,
        );

        app(PaymentService::class)->createPayment(
            customerId: $customer->id,
            amount: $amount,
            userId: $admin->id,
            invoiceIds: [$invoice->id],
            method: 'cash',
            status: 'success',
        );
    }

    public function test_income_report_searches_by_invoice_number(): void
    {
        $admin = $this->admin();
        $this->makePaidInvoice($admin, 'Budi Santoso', 'CUST-001', 'INV-AAA-001', 100000);
        $this->makePaidInvoice($admin, 'Siti Aminah', 'CUST-002', 'INV-BBB-002', 200000);

        $res = app(IncomeReportService::class)->getTransactions(['search' => 'INV-AAA-001', 'user_type' => 'customer']);

        $this->assertCount(1, $res['rows']);
        $this->assertSame('INV-AAA-001', $res['rows']->first()['invoice_number']);
    }

    public function test_income_report_searches_by_customer_name(): void
    {
        $admin = $this->admin();
        $this->makePaidInvoice($admin, 'Budi Santoso', 'CUST-001', 'INV-AAA-001', 100000);
        $this->makePaidInvoice($admin, 'Siti Aminah', 'CUST-002', 'INV-BBB-002', 200000);

        $res = app(IncomeReportService::class)->getTransactions(['search' => 'Siti Aminah', 'user_type' => 'customer']);

        $this->assertCount(1, $res['rows']);
        $this->assertSame('Siti Aminah', $res['rows']->first()['customer_name']);
    }

    public function test_income_report_searches_by_customer_code(): void
    {
        $admin = $this->admin();
        $this->makePaidInvoice($admin, 'Budi Santoso', 'CUST-001', 'INV-AAA-001', 100000);
        $this->makePaidInvoice($admin, 'Siti Aminah', 'CUST-002', 'INV-BBB-002', 200000);

        $res = app(IncomeReportService::class)->getTransactions(['search' => 'CUST-001', 'user_type' => 'customer']);

        $this->assertCount(1, $res['rows']);
        $this->assertSame('CUST-001', $res['rows']->first()['customer_id']);
    }

    public function test_income_report_without_search_returns_all_rows(): void
    {
        $admin = $this->admin();
        $this->makePaidInvoice($admin, 'Budi Santoso', 'CUST-001', 'INV-AAA-001', 100000);
        $this->makePaidInvoice($admin, 'Siti Aminah', 'CUST-002', 'INV-BBB-002', 200000);

        $res = app(IncomeReportService::class)->getTransactions(['user_type' => 'customer']);

        $this->assertCount(2, $res['rows']);
    }

    public function test_income_report_searches_voucher_by_code(): void
    {
        $type = ServiceProfileType::firstOrCreate(['code' => 'voucher'], ['name' => 'Voucher', 'is_active' => true]);
        $profile = ServiceProfile::create([
            'service_profile_type_id' => $type->id,
            'name' => 'Voucher Uji',
            'code' => 'VCR-SEARCH',
            'service_type' => 'voucher',
            'status' => 'active',
            'download_speed' => 5,
            'upload_speed' => 5,
            'base_price' => 10000,
            'is_free' => false,
        ]);

        $pool = VoucherPool::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Pool Uji',
            'service_profile_id' => $profile->id,
            'status' => 'active',
        ]);

        foreach (['VCR-AAA-111', 'VCR-BBB-222'] as $code) {
            Voucher::create([
                'uuid' => (string) Str::uuid(),
                'code' => $code,
                'voucher_pool_id' => $pool->id,
                'service_profile_id' => $profile->id,
                'status' => 'active',
                'activated_at' => now(),
            ]);
        }

        $res = app(IncomeReportService::class)->getTransactions(['search' => 'VCR-AAA-111', 'user_type' => 'voucher']);

        $this->assertCount(1, $res['rows']);
        $this->assertSame('VCR-AAA-111', $res['rows']->first()['invoice_number']);
    }
}
