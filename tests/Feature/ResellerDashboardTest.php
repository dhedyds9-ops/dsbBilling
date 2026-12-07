<?php

namespace Tests\Feature;

use App\Livewire\ResellerPortal\Dashboard;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\Payment\Payment;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ResellerDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_separates_today_vs_monthly_customer_income_and_shows_pppoe_service_and_code(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-08 00:07:00', config('app.timezone')));

        try {
            $resellerRole = Role::firstOrCreate(['name' => 'reseller'], ['label' => 'Reseller']);
            $reseller = User::factory()->create(['email' => 'dedi-dash@test.local', 'is_active' => true]);
            $reseller->roles()->attach($resellerRole->id);

            $customer = Customer::create([
                'name' => 'UNEH',
                'code' => '2026120701',
                'phone' => '081200000001',
                'reseller_id' => $reseller->id,
                'status' => 'active',
            ]);

            $profileType = ServiceProfileType::firstOrCreate(
                ['code' => 'PPPOE'],
                ['name' => 'PPPoE Profile', 'status' => 'active']
            );

            $profile = ServiceProfile::create([
                'code' => 'HOME-120',
                'name' => 'Home 120',
                'service_profile_type_id' => $profileType->id,
                'service_type' => 'pppoe',
                'base_price' => 120000,
                'price' => 120000,
                'status' => 'active',
            ]);

            $cs = CustomerService::create([
                'customer_id' => $customer->id,
                'service_profile_id' => $profile->id,
                'status' => 'active',
                'username' => 'uneh@winets',
                'password' => 'secret123',
            ]);

            PPPoEUser::create([
                'uuid' => (string) Str::uuid(),
                'customer_service_id' => $cs->id,
                'service_profile_id' => $profile->id,
                'username' => 'uneh@winets',
                'password' => 'secret123',
                'status' => 'active',
                'reseller_id' => $reseller->id,
            ]);

            // Yesterday's payment (same month, previous day -> contributes to monthly total, not today's total)
            Payment::create([
                'uuid' => (string) Str::uuid(),
                'customer_id' => $customer->id,
                'amount' => 120000,
                'currency' => 'IDR',
                'method' => 'cash',
                'status' => 'paid',
                'reference_number' => 'MANUAL-202612072145',
                'paid_at' => Carbon::parse('2026-12-07 21:45:00', config('app.timezone')),
                'gateway' => 'manual',
                'reseller_id' => $reseller->id,
            ]);

            // Excluded topup should never appear in reseller customer income
            Payment::create([
                'uuid' => (string) Str::uuid(),
                'customer_id' => $customer->id,
                'amount' => 500000,
                'currency' => 'IDR',
                'method' => 'bank_transfer',
                'status' => 'paid',
                'reference_number' => 'TOPUP-IGNORE',
                'paid_at' => Carbon::parse('2026-12-08 00:01:00', config('app.timezone')),
                'gateway' => 'reseller_topup',
                'reseller_id' => $reseller->id,
            ]);

            Livewire::actingAs($reseller)
                ->test(Dashboard::class)
                ->assertStatus(200)
                ->assertSet('mixData.income_pelanggan_hari_ini', 0)
                ->assertSet('mixData.income_pelanggan_bulan_ini', 120000)
                ->assertSee('Omset Pelanggan')
                ->assertSee('Hari ini')
                ->assertSee('120.000')
                ->assertSee('#MANUAL-202612072145')
                ->assertSee('PPPOE')
                ->assertDontSee('HOTSPOT')
                ->assertSee('2026120701')
                ->assertDontSee('TOPUP-IGNORE');
        } finally {
            Carbon::setTestNow();
        }
    }
}
