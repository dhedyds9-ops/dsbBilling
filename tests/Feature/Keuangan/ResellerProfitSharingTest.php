<?php

namespace Tests\Feature\Keuangan;

use App\Livewire\Admin\Settings\Index as SettingsIndex;
use App\Livewire\Keuangan\BagiHasilReseller\Index as BagiHasilIndex;
use App\Models\CRM\Customer;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\ISP\Voucher;
use App\Models\ISP\VoucherPool;
use App\Models\Keuangan\Expense;
use App\Models\Keuangan\ResellerSharingPeriod;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Navigation\MenuRegistry;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentService;
use App\Services\Keuangan\IncomeReportService;
use App\Services\Keuangan\ResellerProfitSharingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ResellerProfitSharingTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $roleName, array $attrs = []): User
    {
        $role = Role::firstOrCreate(['name' => $roleName], ['display_name' => ucfirst($roleName), 'guard_name' => 'web']);
        $user = User::factory()->create(array_merge(['is_active' => true], $attrs));
        $user->roles()->attach($role->id);
        return $user;
    }

    public function test_module_is_disabled_by_default_and_toggleable_from_settings_and_menu(): void
    {
        $admin = $this->createUserWithRole('administrator');
        $this->actingAs($admin);

        Cache::forget(Setting::getCacheKey());
        $service = app(ResellerProfitSharingService::class);
        $this->assertFalse($service->isEnabled());
        $this->assertEmpty($service->getSettings()['deduction_rules']);

        // Menu item should be hidden while disabled
        $navOff = MenuRegistry::getNavigation();
        $financeGroupOff = collect($navOff[0]['groups'])->firstWhere('label', 'Data Keuangan');
        $routesOff = collect($financeGroupOff['items'])->pluck('route')->all();
        $this->assertNotContains('keuangan.bagi-hasil-reseller', $routesOff);

        // Livewire page shows disabled state and allows admin to enable
        Livewire::test(BagiHasilIndex::class)
            ->assertSee('Modul Bagi Hasil Reseller Sedang Nonaktif')
            ->call('enableModule')
            ->assertSee('1. Pendapatan (+) Member');

        $this->assertTrue($service->isEnabled());

        // Menu item should now appear when enabled
        $navOn = MenuRegistry::getNavigation();
        $financeGroupOn = collect($navOn[0]['groups'])->firstWhere('label', 'Data Keuangan');
        $routesOn = collect($financeGroupOn['items'])->pluck('route')->all();
        $this->assertContains('keuangan.bagi-hasil-reseller', $routesOn);

        // Admin Settings Billing tab can turn it back OFF
        Livewire::test(SettingsIndex::class)
            ->assertSet('reseller_profit_sharing_enabled', true)
            ->set('reseller_profit_sharing_enabled', false)
            ->call('saveBilling')
            ->assertHasNoErrors();

        $this->assertFalse($service->isEnabled());
    }

    public function test_proportional_net_setoran_calculation_without_legacy_percent_deductions(): void
    {
        $admin = $this->createUserWithRole('administrator');
        $hendra = $this->createUserWithRole('reseller', ['name' => 'HENDRA', 'commission_percent' => 10]);
        $aceng = $this->createUserWithRole('reseller', ['name' => 'ACENG', 'commission_percent' => 20]);

        $this->actingAs($admin);

        // Enable module with cut-off 26-25
        $service = app(ResellerProfitSharingService::class);
        $service->saveSettings([
            'enabled' => true,
            'cutoff_start_day' => 26,
            'cutoff_end_day' => 25,
            'allocation_mode' => 'proportional',
            'revenue_basis' => 'net_setoran',
            'expense_source' => 'manual_and_approved',
            'rounding_mode' => 'largest_remainder',
            'participant_ids' => [$hendra->id, $aceng->id],
            'deduction_rules' => [],
        ]);

        // Verify cut-off default range resolver for June 8 => May 26 - June 25
        [$rangeStart, $rangeEnd] = $service->resolveDefaultPeriodRange(Carbon::parse('2026-06-08'));
        $this->assertSame('2026-05-26', $rangeStart);
        $this->assertSame('2026-06-25', $rangeEnd);

        // Customers & Member/PPPoE Invoices paid within 2026-05-26 .. 2026-06-25
        $custHendra = Customer::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Pelanggan Hendra',
            'code' => '2026060101',
            'phone' => '081111111111',
            'status' => 'active',
            'reseller_id' => $hendra->id,
        ]);
        $custAceng = Customer::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Pelanggan Aceng',
            'code' => '2026060102',
            'phone' => '081111111112',
            'status' => 'active',
            'reseller_id' => $aceng->id,
        ]);

        $invoiceSvc = app(InvoiceService::class);
        $paymentSvc = app(PaymentService::class);

        // Hendra invoice gross = 1,000,000 -> 10% commission => net setoran = 900,000
        $invH = $invoiceSvc->createInvoice($custHendra->id, $admin->id, [[
            'description' => 'PPPoE 10M',
            'quantity' => 1,
            'unit_price' => 1000000,
        ]]);
        $paymentSvc->createPayment(
            customerId: $custHendra->id,
            amount: 1000000,
            userId: $hendra->id,
            invoiceIds: [$invH->id],
            method: 'cash',
            status: 'success',
            paidAt: Carbon::parse('2026-06-10 10:00:00'),
        );

        // Aceng invoice gross = 1,000,000 -> 20% commission => net setoran = 800,000
        $invA = $invoiceSvc->createInvoice($custAceng->id, $admin->id, [[
            'description' => 'PPPoE 10M',
            'quantity' => 1,
            'unit_price' => 1000000,
        ]]);
        $paymentSvc->createPayment(
            customerId: $custAceng->id,
            amount: 1000000,
            userId: $aceng->id,
            invoiceIds: [$invA->id],
            method: 'cash',
            status: 'success',
            paidAt: Carbon::parse('2026-06-12 10:00:00'),
        );

        // Vouchers: Hendra gross 100,000 (10% fee = 10,000 => net 90,000 -> total Hendra 990,000)
        // Aceng gross 500,000 (20% fee = 100,000 => net 400,000 -> total Aceng 1,200,000)
        $vType = ServiceProfileType::firstOrCreate(['code' => 'voucher'], ['name' => 'Voucher', 'is_active' => true]);
        $vProf1 = ServiceProfile::create([
            'service_profile_type_id' => $vType->id,
            'name' => 'VCR 100K',
            'code' => 'VCR-100K',
            'service_type' => 'voucher',
            'status' => 'active',
            'download_speed' => 5,
            'upload_speed' => 5,
            'base_price' => 100000,
            'reseller_price' => 0,
            'owner_price' => 0,
            'is_free' => false,
        ]);
        $vProf2 = ServiceProfile::create([
            'service_profile_type_id' => $vType->id,
            'name' => 'VCR 500K',
            'code' => 'VCR-500K',
            'service_type' => 'voucher',
            'status' => 'active',
            'download_speed' => 10,
            'upload_speed' => 10,
            'base_price' => 500000,
            'reseller_price' => 0,
            'owner_price' => 0,
            'is_free' => false,
        ]);

        $pool1 = VoucherPool::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Pool 100K',
            'service_profile_id' => $vProf1->id,
            'status' => 'active',
        ]);
        $pool2 = VoucherPool::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Pool 500K',
            'service_profile_id' => $vProf2->id,
            'status' => 'active',
        ]);

        Voucher::create([
            'uuid' => (string) Str::uuid(),
            'code' => 'VCRH001',
            'voucher_pool_id' => $pool1->id,
            'service_profile_id' => $vProf1->id,
            'reseller_id' => $hendra->id,
            'status' => 'used',
            'activated_at' => '2026-06-15 08:00:00',
        ]);
        Voucher::create([
            'uuid' => (string) Str::uuid(),
            'code' => 'VCRA001',
            'voucher_pool_id' => $pool2->id,
            'service_profile_id' => $vProf2->id,
            'reseller_id' => $aceng->id,
            'status' => 'used',
            'activated_at' => '2026-06-15 09:00:00',
        ]);

        // Expenses: 1 approved Expense (400,000) + 1 manual consolidation expense (330,000) = 730,000
        // No 5% or 2% auto deductions applied!
        Expense::create([
            'category' => 'ISP CMD',
            'description' => 'Bandwidth Juni',
            'amount' => 400000,
            'status' => 'approved',
            'requested_by' => $admin->id,
            'approved_by' => $admin->id,
            'approved_at' => now(),
            'expense_date' => '2026-06-20',
        ]);
        $service->addManualExpense('2026-05-26', '2026-06-25', [
            'category' => 'KAS BERSAMA',
            'expense_date' => '2026-06-25',
            'amount' => 330000,
            'notes' => 'Kas bulanan',
        ], $admin->id);

        $result = $service->calculate('2026-05-26', '2026-06-25');

        // Total Net Revenue = 990,000 + 1,200,000 = 2,190,000
        $this->assertEquals(1700000.0, $result['totals']['member_revenue']);
        $this->assertEquals(490000.0, $result['totals']['voucher_revenue']);
        $this->assertEquals(2190000.0, $result['totals']['total_revenue']);
        $this->assertEquals(730000.0, $result['totals']['total_expense']);
        // 730,000 / 2,190,000 = 1/3 exact!
        // Hendra expense share = 990,000 / 3 = 330,000, Net = 660,000
        // Aceng expense share = 1,200,000 / 3 = 400,000, Net = 800,000
        $rows = collect($result['rows'])->keyBy('reseller_name');
        $this->assertEquals(990000.0, $rows['HENDRA']['total_revenue']);
        $this->assertEquals(330000.0, $rows['HENDRA']['expense_share']);
        $this->assertEquals(660000.0, $rows['HENDRA']['net_amount']);
        $this->assertEquals(1200000.0, $rows['ACENG']['total_revenue']);
        $this->assertEquals(400000.0, $rows['ACENG']['expense_share']);
        $this->assertEquals(800000.0, $rows['ACENG']['net_amount']);
        $this->assertEquals(1460000.0, $result['totals']['total_net']);

        // Standard IncomeReportService remains completely unaffected (matches total_revenue = 2,190,000)
        $standardReport = app(IncomeReportService::class)->getTransactions([
            'start_date' => '2026-05-26',
            'end_date' => '2026-06-25',
            'user_type' => 'all',
        ]);
        $this->assertEquals(2190000.0, (float) $standardReport['summary']['profit']);

        // Lock snapshot & verify persistence + Livewire CSV export
        Livewire::test(BagiHasilIndex::class)
            ->set('startDate', '2026-05-26')
            ->set('endDate', '2026-06-25')
            ->set('periodTitle', 'Periode 26 Mei - 25 Juni 2026')
            ->call('lockCurrentPeriod')
            ->assertHasNoErrors();

        $saved = ResellerSharingPeriod::with('lines')->first();
        $this->assertNotNull($saved);
        $this->assertSame('locked', $saved->status);
        $this->assertEquals(1460000.0, (float) $saved->total_net);
        $this->assertCount(2, $saved->lines);
    }

    public function test_custom_percent_allocation_and_optional_deduction_rules_are_configurable(): void
    {
        $admin = $this->createUserWithRole('administrator');
        $r1 = $this->createUserWithRole('reseller', ['name' => 'Reseller Satu', 'commission_percent' => 0]);
        $r2 = $this->createUserWithRole('reseller', ['name' => 'Reseller Dua', 'commission_percent' => 0]);
        $this->actingAs($admin);

        $cust1 = Customer::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Cust Satu',
            'code' => '2026060201',
            'phone' => '081200000001',
            'status' => 'active',
            'reseller_id' => $r1->id,
        ]);
        $inv1 = app(InvoiceService::class)->createInvoice($cust1->id, $admin->id, [[
            'description' => 'Paket 1M',
            'quantity' => 1,
            'unit_price' => 1000000,
        ]]);
        app(PaymentService::class)->createPayment(
            customerId: $cust1->id,
            amount: 1000000,
            userId: $r1->id,
            invoiceIds: [$inv1->id],
            method: 'cash',
            status: 'success',
            paidAt: Carbon::parse('2026-06-15 10:00:00'),
        );

        $service = app(ResellerProfitSharingService::class);
        $service->saveSettings([
            'enabled' => true,
            'allocation_mode' => 'custom_percent',
            'revenue_basis' => 'net_setoran',
            'expense_source' => 'manual_only',
            'participant_ids' => [$r1->id, $r2->id],
            'custom_percents' => [
                $r1->id => 60,
                $r2->id => 40,
            ],
            'deduction_rules' => [
                ['name' => 'Cadangan Kas', 'percent' => 10, 'active' => true],
            ],
        ]);

        $res = $service->calculate('2026-06-01', '2026-06-30');

        // 10% of 1,000,000 = 100,000 expense -> split 60/40 => 60,000 / 40,000
        $rows = collect($res['rows'])->keyBy('reseller_id');
        $this->assertEquals(100000.0, $res['totals']['total_expense']);
        $this->assertEquals(60.0, $rows[$r1->id]['share_percent']);
        $this->assertEquals(60000.0, $rows[$r1->id]['expense_share']);
        $this->assertEquals(940000.0, $rows[$r1->id]['net_amount']);
        $this->assertEquals(40.0, $rows[$r2->id]['share_percent']);
        $this->assertEquals(40000.0, $rows[$r2->id]['expense_share']);
        $this->assertEquals(-40000.0, $rows[$r2->id]['net_amount']);
    }

    public function test_reseller_portal_visibility_modes_self_only_transparent_and_hidden(): void
    {
        $admin = $this->createUserWithRole('administrator');
        $hendra = $this->createUserWithRole('reseller', ['name' => 'HENDRA', 'commission_percent' => 10]);
        $aceng = $this->createUserWithRole('reseller', ['name' => 'ACENG', 'commission_percent' => 10]);
        $budi = $this->createUserWithRole('reseller', ['name' => 'BUDI', 'commission_percent' => 10]);

        $custH = Customer::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Cust H',
            'code' => '2026060301',
            'phone' => '081300000001',
            'status' => 'active',
            'reseller_id' => $hendra->id,
        ]);
        $custA = Customer::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Cust A',
            'code' => '2026060302',
            'phone' => '081300000002',
            'status' => 'active',
            'reseller_id' => $aceng->id,
        ]);

        $invSvc = app(InvoiceService::class);
        $paySvc = app(PaymentService::class);

        $invH = $invSvc->createInvoice($custH->id, $admin->id, [['description' => 'P1', 'quantity' => 1, 'unit_price' => 1000000]]);
        $paySvc->createPayment($custH->id, 1000000, $hendra->id, [$invH->id], 'cash', 'success', paidAt: Carbon::parse('2026-06-10 10:00:00'));

        $invA = $invSvc->createInvoice($custA->id, $admin->id, [['description' => 'P2', 'quantity' => 1, 'unit_price' => 2000000]]);
        $paySvc->createPayment($custA->id, 2000000, $aceng->id, [$invA->id], 'cash', 'success', paidAt: Carbon::parse('2026-06-11 10:00:00'));

        $service = app(ResellerProfitSharingService::class);

        // 1. Hidden mode: reseller cannot see menu or access portal route
        $service->saveSettings([
            'enabled' => true,
            'reseller_portal_visibility' => 'hidden',
            'participant_ids' => [$hendra->id, $aceng->id],
        ]);
        $this->actingAs($hendra);
        $navHidden = MenuRegistry::getNavigation();
        $finHidden = collect($navHidden[0]['groups'])->firstWhere('label', 'Data Keuangan');
        $this->assertNotContains('reseller-portal.reports.bagi-hasil', collect($finHidden['items'])->pluck('route')->all());
        $this->get(route('reseller-portal.reports.bagi-hasil'))->assertForbidden();

        // 2. Self-only mode: Hendra sees only Hendra, cannot see Aceng, cannot mutate, Budi excluded
        $service->saveSettings([
            'enabled' => true,
            'reseller_portal_visibility' => 'self_only',
            'participant_ids' => [$hendra->id, $aceng->id],
        ]);

        $this->actingAs($budi);
        $navBudi = MenuRegistry::getNavigation();
        $finBudi = collect($navBudi[0]['groups'])->firstWhere('label', 'Data Keuangan');
        $this->assertNotContains('reseller-portal.reports.bagi-hasil', collect($finBudi['items'])->pluck('route')->all());
        $this->get(route('reseller-portal.reports.bagi-hasil'))->assertForbidden();

        $this->actingAs($hendra);
        $navSelf = MenuRegistry::getNavigation();
        $finSelf = collect($navSelf[0]['groups'])->firstWhere('label', 'Data Keuangan');
        $this->assertContains('reseller-portal.reports.bagi-hasil', collect($finSelf['items'])->pluck('route')->all());

        Livewire::test(BagiHasilIndex::class)
            ->set('startDate', '2026-06-01')
            ->set('endDate', '2026-06-30')
            ->assertSee('HENDRA')
            ->assertDontSee('ACENG')
            ->assertDontSee('Pengaturan Persentase')
            ->assertDontSee('Kunci & Simpan')
            ->call('saveConfiguration')
            ->assertForbidden();

        // 3. Transparent mode: Hendra sees both Hendra and Aceng read-only
        $service->saveSettings([
            'enabled' => true,
            'reseller_portal_visibility' => 'transparent',
            'participant_ids' => [$hendra->id, $aceng->id],
        ]);

        Livewire::test(BagiHasilIndex::class)
            ->set('startDate', '2026-06-01')
            ->set('endDate', '2026-06-30')
            ->assertSee('HENDRA')
            ->assertSee('ACENG')
            ->assertDontSee('Pengaturan Persentase')
            ->call('lockCurrentPeriod')
            ->assertForbidden();
    }
}
