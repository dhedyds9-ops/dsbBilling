<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Dashboard\Index;
use App\Models\Billing\Invoice;
use App\Models\CRM\Customer;
use App\Models\Payment\Payment;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardRevenueQueryTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_loads_and_aggregates_paid_payments_using_paid_at_or_created_at(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:30:00', config('app.timezone')));

        try {
            Cache::flush();

            $adminRole = Role::firstOrCreate(['name' => UserRole::Administrator->value], ['label' => 'Administrator']);
            $admin = User::factory()->create(['email' => 'admin-dash@test.local', 'is_active' => true]);
            $admin->roles()->attach($adminRole->id);

            $customer = Customer::create([
                'name' => 'Pelanggan Uji',
                'code' => 'CUST-DASH-01',
                'phone' => '081200000099',
                'status' => 'active',
            ]);

            // Paid today with explicit paid_at in the 08:00-11:59 bucket
            Payment::create([
                'uuid' => (string) Str::uuid(),
                'customer_id' => $customer->id,
                'amount' => 150000,
                'currency' => 'IDR',
                'method' => 'cash',
                'status' => 'success',
                'reference_number' => 'PAY-OK-1',
                'paid_at' => Carbon::parse('2026-12-10 09:15:00', config('app.timezone')),
                'gateway' => 'manual',
            ]);

            // Paid today with null paid_at (falls back to created_at in 08:00-11:59 bucket)
            $fallbackPayment = Payment::create([
                'uuid' => (string) Str::uuid(),
                'customer_id' => $customer->id,
                'amount' => 50000,
                'currency' => 'IDR',
                'method' => 'cash',
                'status' => 'paid',
                'reference_number' => 'PAY-OK-2',
                'paid_at' => null,
                'gateway' => 'manual',
            ]);
            $fallbackPayment->forceFill([
                'created_at' => Carbon::parse('2026-12-10 10:00:00', config('app.timezone')),
            ])->saveQuietly();

            // Pending payment must be ignored
            Payment::create([
                'uuid' => (string) Str::uuid(),
                'customer_id' => $customer->id,
                'amount' => 999000,
                'currency' => 'IDR',
                'method' => 'bank_transfer',
                'status' => 'pending',
                'reference_number' => 'PAY-PENDING',
                'paid_at' => Carbon::parse('2026-12-10 10:05:00', config('app.timezone')),
                'gateway' => 'manual',
            ]);

            // Kartu "Tagihan Periode Ini" memakai SSOT kolom invoice: Lunas = SUM(paid_amount)
            // pada invoice yang diterbitkan di periode ini, agar Lunas + Belum + Overdue = Tagihan.
            // Chart arus kas tetap memakai Payment (diuji lewat chartData.revenue.paid di bawah).
            Invoice::create([
                'uuid' => (string) Str::uuid(),
                'invoice_number' => 'INV-DASH-REV-01',
                'customer_id' => $customer->id,
                'issue_date' => Carbon::parse('2026-12-10 09:00:00', config('app.timezone')),
                'due_date' => Carbon::parse('2026-12-20 23:59:59', config('app.timezone')),
                'total_amount' => 200000,
                'paid_amount' => 200000,
                'currency' => 'IDR',
                'status' => 'paid',
            ]);

            $component = Livewire::actingAs($admin)
                ->test(Index::class)
                ->assertStatus(200)
                ->assertDontSee('@else')
                ->assertDontSee('@endif')
                ->assertSee('200.000');

            $kpi = $component->get('kpi');
            $chartData = $component->get('chartData');

            $this->assertSame(200000.0, (float) ($kpi['billing']['paid'] ?? 0));
            $this->assertSame(['00:00', '04:00', '08:00', '12:00', '16:00', '20:00'], $chartData['revenue']['categories']);
            $this->assertSame([0, 0, 200000, 0, 0, 0], $chartData['revenue']['paid']);

            // Switch to monthly range (exercises the weekly bucket branch as well)
            $component->call('setDateRange', 'this_month')
                ->assertStatus(200);

            $monthlyKpi = $component->get('kpi');
            $monthlyChart = $component->get('chartData');

            $this->assertSame(200000.0, (float) ($monthlyKpi['billing']['paid'] ?? 0));
            $this->assertSame(['Minggu 1', 'Minggu 2', 'Minggu 3', 'Minggu 4'], $monthlyChart['revenue']['categories']);
            $this->assertSame([0, 200000, 0, 0], $monthlyChart['revenue']['paid']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_admin_dashboard_falls_back_to_paid_invoices_when_no_payments_exist(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:30:00', config('app.timezone')));

        try {
            Cache::flush();

            $adminRole = Role::firstOrCreate(['name' => UserRole::Administrator->value], ['label' => 'Administrator']);
            $admin = User::factory()->create(['email' => 'admin-dash-inv@test.local', 'is_active' => true]);
            $admin->roles()->attach($adminRole->id);

            $customer = Customer::create([
                'name' => 'Pelanggan Invoice',
                'code' => 'CUST-DASH-02',
                'phone' => '081200000088',
                'status' => 'active',
            ]);

            $invoice = Invoice::create([
                'uuid' => (string) Str::uuid(),
                'invoice_number' => 'INV-DASH-001',
                'customer_id' => $customer->id,
                'issue_date' => Carbon::parse('2026-12-10 05:00:00', config('app.timezone')),
                'due_date' => Carbon::parse('2026-12-10 23:59:59', config('app.timezone')),
                'total_amount' => 175000,
                'paid_amount' => 175000,
                'currency' => 'IDR',
                'status' => 'paid',
            ]);
            $invoice->forceFill([
                'updated_at' => Carbon::parse('2026-12-10 05:30:00', config('app.timezone')),
            ])->saveQuietly();

            $component = Livewire::actingAs($admin)
                ->test(Index::class)
                ->assertStatus(200);

            $kpi = $component->get('kpi');
            $chartData = $component->get('chartData');

            $this->assertSame(175000.0, (float) ($kpi['billing']['paid'] ?? 0));
            $this->assertSame([0, 175000, 0, 0, 0, 0], $chartData['revenue']['paid']);
        } finally {
            Carbon::setTestNow();
        }
    }
}
