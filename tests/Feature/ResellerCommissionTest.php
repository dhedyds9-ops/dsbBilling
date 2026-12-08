<?php

namespace Tests\Feature;

use App\Livewire\Admin\Settings\Index as SettingsIndex;
use App\Livewire\Admin\User\Edit as UserEdit;
use App\Livewire\Isp\ServiceProfile\Create as ServiceProfileCreate;
use App\Livewire\Isp\ServiceProfile\Edit as ServiceProfileEdit;
use App\Models\CRM\Customer;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentService;
use App\Services\ISP\VoucherRequestService;
use App\Services\Keuangan\IncomeReportService;
use App\Services\Keuangan\ResellerCommissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ResellerCommissionTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $roleName, array $attrs = []): User
    {
        $role = Role::firstOrCreate(['name' => $roleName], ['display_name' => ucfirst($roleName), 'guard_name' => 'web']);
        $user = User::factory()->create(array_merge(['is_active' => true], $attrs));
        $user->roles()->attach($role->id);
        return $user;
    }

    public function test_global_and_per_reseller_commission_percentage_resolution(): void
    {
        $service = app(ResellerCommissionService::class);

        // 1. Default global setting = 15%
        Setting::setValue('reseller_commission_percent', 15, 'billing');
        Cache::forget(Setting::CACHE_KEY);

        $resellerDefault = $this->createUserWithRole('reseller', ['commission_percent' => null]);
        $resellerVip = $this->createUserWithRole('reseller', ['commission_percent' => 25]);

        $this->assertEquals(15.0, $resellerDefault->getEffectiveCommissionPercent());
        $this->assertEquals(25.0, $resellerVip->getEffectiveCommissionPercent());

        // When package has no lower reseller price (0), uses global 15% => 85,000 buy, 15,000 commission
        $this->assertEquals(85000.0, $service->resolveResellerSettlementPrice(100000, 0, $resellerDefault));
        $this->assertEquals(15000.0, $service->calculateCommission(100000, 0, $resellerDefault));

        // When package has explicit reseller price (80,000) and reseller has no override => keeps 80,000
        $this->assertEquals(80000.0, $service->resolveResellerSettlementPrice(100000, 80000, $resellerDefault));
        $this->assertEquals(20000.0, $service->calculateCommission(100000, 80000, $resellerDefault));

        // Per-reseller override (25%) overrides both global default & explicit price => 75,000 buy, 25,000 margin
        $this->assertEquals(75000.0, $service->resolveResellerSettlementPrice(100000, 80000, $resellerVip));
        $this->assertEquals(25000.0, $service->calculateCommission(100000, 80000, $resellerVip));
    }

    public function test_admin_can_save_global_reseller_commission_setting_and_bidirectional_profile_calc(): void
    {
        $admin = $this->createUserWithRole('administrator');
        $this->actingAs($admin);

        Livewire::test(SettingsIndex::class)
            ->set('reseller_commission_percent', 15)
            ->call('saveBilling')
            ->assertHasNoErrors();

        Cache::forget(Setting::CACHE_KEY);
        $this->assertEquals(15.0, (float) Setting::getValue('reseller_commission_percent'));

        Livewire::test(ServiceProfileCreate::class)
            ->assertSet('commission_percent', 15.0)
            ->set('base_price', 200000)
            ->assertSet('reseller_price', 170000.0)
            ->set('commission_percent', 20)
            ->assertSet('reseller_price', 160000.0)
            ->set('reseller_price', 150000)
            ->assertSet('commission_percent', 25.0);
    }

    public function test_invoice_and_income_report_apply_reseller_commission_percent(): void
    {
        Setting::setValue('reseller_commission_percent', 15, 'billing');
        Cache::forget(Setting::CACHE_KEY);

        $admin = $this->createUserWithRole('administrator');
        $reseller = $this->createUserWithRole('reseller', ['commission_percent' => 15]);

        $customer = Customer::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Pelanggan Komisi 15 Persen',
            'code' => '2026120701',
            'phone' => '081234500001',
            'status' => 'active',
            'reseller_id' => $reseller->id,
        ]);

        $invoiceService = app(InvoiceService::class);
        $invoice = $invoiceService->createInvoice(
            customerId: $customer->id,
            userId: $admin->id,
            items: [[
                'description' => 'Home 20 Mbps',
                'quantity' => 1,
                'unit_price' => 200000,
            ]],
        );

        $this->assertEquals(170000.0, (float) $invoice->items->first()->reseller_settlement_price);

        app(PaymentService::class)->createPayment(
            customerId: $customer->id,
            amount: 200000,
            userId: $reseller->id,
            invoiceIds: [$invoice->id],
            method: 'cash',
            status: 'success',
        );

        $report = app(IncomeReportService::class)->getTransactions([
            'reseller_id' => $reseller->id,
            'user_type' => 'customer',
        ]);

        $this->assertCount(1, $report['rows']);
        $this->assertEquals(30000.0, (float) $report['rows']->first()['fee_seller']);
        $this->assertEquals(170000.0, (float) $report['rows']->first()['profit']);
    }

    public function test_voucher_request_stores_margin_not_cost_price_as_fee_seller(): void
    {
        Setting::setValue('reseller_commission_percent', 15, 'billing');
        Cache::forget(Setting::CACHE_KEY);

        $admin = $this->createUserWithRole('administrator');
        $reseller = $this->createUserWithRole('reseller', ['commission_percent' => 15]);
        $type = ServiceProfileType::firstOrCreate(['code' => 'voucher'], ['name' => 'Voucher', 'is_active' => true]);

        $profile = ServiceProfile::create([
            'service_profile_type_id' => $type->id,
            'name' => 'Voucher 10rb',
            'code' => 'VCR-10K-TEST',
            'service_type' => 'voucher',
            'status' => 'active',
            'download_speed' => 5,
            'upload_speed' => 5,
            'base_price' => 10000,
            'reseller_price' => 0,
            'owner_price' => 0,
            'is_free' => false,
        ]);

        $vrService = app(VoucherRequestService::class);
        $vr = $vrService->createRequest([
            'service_profile_id' => $profile->id,
            'quantity' => 2,
            'delivery_type' => 'digital',
            'payment_method' => 'cash',
        ], $reseller);

        $this->assertEquals(10000.0, (float) $vr->unit_price);
        $this->assertEquals(8500.0, (float) $vr->cost_price);

        $approved = $vrService->approveAndGenerate($vr, $admin);
        $generatedVouchers = \App\Models\ISP\Voucher::whereIn('id', $approved->generated_voucher_ids ?? [])->get();

        $this->assertCount(2, $generatedVouchers);
        // Margin is 10000 - 8500 = 1500, NOT cost_price 8500!
        $this->assertEquals(1500.0, (float) $generatedVouchers->first()->fee_seller);
    }

    public function test_admin_can_edit_per_reseller_commission_percent_override(): void
    {
        $admin = $this->createUserWithRole('administrator');
        $reseller = $this->createUserWithRole('reseller', [
            'identity_number' => '3201000000000001',
            'commission_percent' => null,
        ]);

        $this->actingAs($admin);

        Livewire::test(UserEdit::class, ['id' => $reseller->id])
            ->set('identity_number', '3201000000000001')
            ->set('commission_percent', 18.5)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals(18.5, (float) $reseller->fresh()->commission_percent);

        Livewire::test(UserEdit::class, ['id' => $reseller->id])
            ->set('identity_number', '3201000000000001')
            ->set('commission_percent', '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($reseller->fresh()->commission_percent);
    }

    public function test_service_profile_edit_renders_two_decimal_step_for_inferred_percent_like_33_33(): void
    {
        $admin = $this->createUserWithRole('administrator');
        $type = ServiceProfileType::firstOrCreate(['code' => 'hotspot'], ['name' => 'Hotspot', 'is_active' => true]);

        $profile = ServiceProfile::create([
            'service_profile_type_id' => $type->id,
            'name' => 'Paket 7 Jam',
            'code' => 'PKT-7J-TEST',
            'service_type' => 'hotspot',
            'status' => 'active',
            'download_speed' => 5,
            'upload_speed' => 5,
            'base_price' => 3000,
            'reseller_price' => 2000,
            'owner_price' => 0,
            'is_free' => false,
            'validity_days' => 1,
            'validity_hours' => 7,
            'validity_unit' => 'hours',
            'max_devices' => 1,
        ]);

        $this->actingAs($admin);

        Livewire::test(ServiceProfileEdit::class, ['id' => $profile->id])
            ->assertSet('commission_percent', 33.33)
            ->assertSeeHtml('wire:model.live.debounce.300ms="commission_percent" min="0" max="100" step="0.01"')
            ->assertSeeHtml('wire:model.live.debounce.300ms="reseller_price" min="0" step="any"')
            ->assertSeeHtml('wire:model.live.debounce.300ms="base_price" min="0" step="any"')
            ->call('save')
            ->assertHasNoErrors();
    }
}
