<?php

namespace Tests\Feature;

use App\Livewire\Billing\Invoice\Index as AdminInvoiceIndex;
use App\Livewire\Crm\Customer\Index as AdminCustomerIndex;
use App\Livewire\Isp\HotspotUser\Index as AdminHotspotIndex;
use App\Livewire\Isp\PPPoEUser\Index as AdminPppoeIndex;
use App\Livewire\ResellerPortal\Billing\Invoices as ResellerInvoiceIndex;
use App\Livewire\ResellerPortal\Customer\Hotspot as ResellerHotspotIndex;
use App\Livewire\ResellerPortal\Customer\Index as ResellerCustomerIndex;
use App\Livewire\ResellerPortal\Customer\Pppoe as ResellerPppoeIndex;
use App\Models\Billing\Invoice;
use App\Models\Billing\Subscription;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\Master\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Billing\CustomerRenewalService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class CashRenewalAndOverdueInvoiceFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $reseller;
    private User $otherReseller;
    private User $teknisi;
    private Branch $branch;
    private ServiceProfile $pppoeProfile;
    private ServiceProfile $hotspotProfile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Cabang Pusat',
            'code' => 'BR-HQ',
            'status' => 'active',
        ]);

        $adminRole = Role::firstOrCreate(['name' => 'administrator'], ['display_name' => 'Administrator', 'guard_name' => 'web']);
        $resellerRole = Role::firstOrCreate(['name' => 'reseller'], ['display_name' => 'Reseller', 'guard_name' => 'web']);
        $teknisiRole = Role::firstOrCreate(['name' => 'teknisi'], ['display_name' => 'Teknisi', 'guard_name' => 'web']);

        foreach (['invoice.view', 'invoice.create', 'invoice.update', 'customer.view', 'customer.update'] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName], ['display_name' => $permName, 'guard_name' => 'web']);
            $adminRole->permissions()->syncWithoutDetaching([$perm->id]);
        }

        $this->admin = User::factory()->create([
            'email' => 'admin_renew_' . uniqid() . '@example.com',
            'job_function' => 'ADMINISTRATOR',
            'is_active' => true,
            'branch_id' => $this->branch->id,
        ]);
        $this->admin->roles()->attach($adminRole->id);

        $this->reseller = User::factory()->create([
            'email' => 'reseller_renew_' . uniqid() . '@example.com',
            'job_function' => 'RESELLER',
            'is_active' => true,
            'branch_id' => $this->branch->id,
        ]);
        $this->reseller->roles()->attach($resellerRole->id);

        $this->otherReseller = User::factory()->create([
            'email' => 'other_reseller_renew_' . uniqid() . '@example.com',
            'job_function' => 'RESELLER',
            'is_active' => true,
            'branch_id' => $this->branch->id,
        ]);
        $this->otherReseller->roles()->attach($resellerRole->id);

        $this->teknisi = User::factory()->create([
            'email' => 'teknisi_renew_' . uniqid() . '@example.com',
            'job_function' => 'TECHNICIAN',
            'is_active' => true,
            'branch_id' => $this->branch->id,
        ]);
        $this->teknisi->roles()->attach($teknisiRole->id);

        $pppType = ServiceProfileType::firstOrCreate(['code' => 'PPPOE'], ['name' => 'PPPoE', 'status' => 'active']);
        $this->pppoeProfile = ServiceProfile::create([
            'service_profile_type_id' => $pppType->id,
            'code' => 'PPP-RENEW-20M',
            'name' => 'Paket PPPoE 20M',
            'service_type' => 'pppoe',
            'base_price' => 150000,
            'download_speed' => 20,
            'upload_speed' => 10,
            'status' => 'active',
        ]);

        $hsType = ServiceProfileType::firstOrCreate(['code' => 'HOTSPOT'], ['name' => 'Hotspot', 'status' => 'active']);
        $this->hotspotProfile = ServiceProfile::create([
            'service_profile_type_id' => $hsType->id,
            'code' => 'HS-RENEW-10M',
            'name' => 'Paket Hotspot 10M',
            'service_type' => 'hotspot',
            'base_price' => 100000,
            'download_speed' => 10,
            'upload_speed' => 5,
            'status' => 'active',
        ]);
    }

    /**
     * @return array{customer: Customer, cs: CustomerService, pppoe?: PPPoEUser, hotspot?: HotspotUser}
     */
    private function createSuspendedSubscriber(string $type = 'pppoe', ?User $reseller = null): array
    {
        $suffix = Str::lower(Str::random(5));
        $customer = Customer::create([
            'code' => 'CUST-' . strtoupper($suffix),
            'name' => 'Pelanggan Uji ' . strtoupper($suffix),
            'phone' => '0812' . random_int(10000000, 99999999),
            'status' => 'suspend',
            'reseller_id' => $reseller?->id,
            'branch_id' => $this->branch->id,
        ]);

        $profile = $type === 'hotspot' ? $this->hotspotProfile : $this->pppoeProfile;

        $cs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'service_profile_id' => $profile->id,
            'username' => "{$type}_{$suffix}",
            'password' => 'pass1234',
            'status' => 'suspended',
            'suspended_at' => now()->subDays(2),
            'reseller_id' => $reseller?->id,
            'branch_id' => $this->branch->id,
        ]);

        if ($type === 'hotspot') {
            $user = HotspotUser::create([
                'uuid' => (string) Str::uuid(),
                'customer_service_id' => $cs->id,
                'service_profile_id' => $profile->id,
                'username' => $cs->username,
                'password' => 'pass1234',
                'status' => 'suspended',
                'suspended_at' => now()->subDays(2),
                'reseller_id' => $reseller?->id,
                'branch_id' => $this->branch->id,
            ]);

            return compact('customer', 'cs') + ['hotspot' => $user];
        }

        $user = PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_service_id' => $cs->id,
            'service_profile_id' => $profile->id,
            'username' => $cs->username,
            'password' => 'pass1234',
            'status' => 'suspended',
            'suspended_at' => now()->subDays(2),
            'reseller_id' => $reseller?->id,
            'branch_id' => $this->branch->id,
        ]);

        return compact('customer', 'cs') + ['pppoe' => $user];
    }

    public function test_overdue_status_invoices_appear_in_unpaid_and_overdue_tabs_for_admin_and_reseller(): void
    {
        $sub = $this->createSuspendedSubscriber('pppoe', $this->reseller);

        $overdueInvoice = Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $sub['customer']->id,
            'contract_id' => $sub['cs']->contract_id,
            'customer_service_id' => $sub['cs']->id,
            'invoice_number' => 'INV-OVERDUE-001',
            'issue_date' => now()->subDays(15),
            'due_date' => now()->subDays(5),
            'total_amount' => 150000,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'status' => 'overdue',
            'reseller_id' => $this->reseller->id,
            'branch_id' => $this->branch->id,
        ]);

        $this->actingAs($this->admin);
        Livewire::test(AdminInvoiceIndex::class)
            ->assertSee($overdueInvoice->invoice_number)
            ->set('filters.status', 'overdue')
            ->assertSee($overdueInvoice->invoice_number);

        $this->actingAs($this->reseller);
        Livewire::test(ResellerInvoiceIndex::class)
            ->set('status', 'unpaid')
            ->assertSee($overdueInvoice->invoice_number)
            ->set('status', 'overdue')
            ->assertSee($overdueInvoice->invoice_number);
    }

    public function test_admin_pppoe_cash_renewal_when_suspended_without_invoice_creates_paid_invoice_and_activates(): void
    {
        $sub = $this->createSuspendedSubscriber('pppoe');
        $pppoeUser = $sub['pppoe'];

        $this->assertDatabaseCount('invoices', 0);

        $this->actingAs($this->admin);

        Livewire::test(AdminPppoeIndex::class)
            ->call('openCashRenewModal', $pppoeUser->id)
            ->assertSet('showCashRenewModal', true)
            ->assertSet('cashRenewMode', 'new_cycle')
            ->assertSet('cashRenewAmount', 150000.0)
            ->assertSet('cashRenewIsSuspended', true)
            ->call('submitCashRenew')
            ->assertSet('showCashRenewModal', false);

        $this->assertDatabaseHas('invoices', [
            'customer_id' => $sub['customer']->id,
            'customer_service_id' => $sub['cs']->id,
            'total_amount' => 150000,
            'paid_amount' => 150000,
            'status' => 'paid',
        ]);
        $this->assertDatabaseHas('payments', [
            'customer_id' => $sub['customer']->id,
            'amount' => 150000,
            'method' => 'cash',
            'status' => 'success',
        ]);
        $this->assertDatabaseHas('subscriptions', [
            'customer_service_id' => $sub['cs']->id,
            'status' => 'active',
        ]);

        $this->assertSame('active', $sub['customer']->fresh()->status);
        $this->assertSame('active', $sub['cs']->fresh()->status);
        $this->assertNull($sub['cs']->fresh()->suspended_at);
        $this->assertSame('active', $pppoeUser->fresh()->status);
        $this->assertNull($pppoeUser->fresh()->suspended_at);
    }

    public function test_admin_hotspot_and_customer_cash_renewal_pay_existing_overdue_invoice_and_reactivate(): void
    {
        $hsSub = $this->createSuspendedSubscriber('hotspot');
        $hsInvoice = Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $hsSub['customer']->id,
            'contract_id' => $hsSub['cs']->contract_id,
            'customer_service_id' => $hsSub['cs']->id,
            'invoice_number' => 'INV-HS-OVR-01',
            'issue_date' => now()->subDays(12),
            'due_date' => now()->subDays(3),
            'total_amount' => 100000,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'status' => 'overdue',
            'branch_id' => $this->branch->id,
        ]);

        $this->actingAs($this->admin);

        Livewire::test(AdminHotspotIndex::class)
            ->call('openCashRenewModal', $hsSub['hotspot']->id)
            ->assertSet('showCashRenewModal', true)
            ->assertSet('cashRenewMode', 'pay_existing')
            ->assertSet('cashRenewAmount', 100000.0)
            ->call('submitCashRenew')
            ->assertSet('showCashRenewModal', false);

        $this->assertSame('paid', $hsInvoice->fresh()->status);
        $this->assertSame('active', $hsSub['hotspot']->fresh()->status);
        $this->assertSame('active', $hsSub['customer']->fresh()->status);

        // Customer list cash renewal (without open invoice)
        $custSub = $this->createSuspendedSubscriber('pppoe');

        Livewire::test(AdminCustomerIndex::class)
            ->call('openCashRenewModal', $custSub['customer']->id)
            ->assertSet('showCashRenewModal', true)
            ->assertSet('cashRenewMode', 'new_cycle')
            ->call('submitCashRenew')
            ->assertSet('showCashRenewModal', false);

        $this->assertSame('active', $custSub['customer']->fresh()->status);
        $this->assertSame('active', $custSub['pppoe']->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'customer_id' => $custSub['customer']->id,
            'method' => 'cash',
            'status' => 'success',
        ]);
    }

    public function test_reseller_portal_pppoe_hotspot_and_customer_can_renew_cash_and_respect_isolation(): void
    {
        $pppSub = $this->createSuspendedSubscriber('pppoe', $this->reseller);
        $hsSub = $this->createSuspendedSubscriber('hotspot', $this->reseller);
        $custSub = $this->createSuspendedSubscriber('pppoe', $this->reseller);
        $foreignSub = $this->createSuspendedSubscriber('pppoe', $this->otherReseller);

        $this->actingAs($this->reseller);

        Livewire::test(ResellerPppoeIndex::class)
            ->call('openCashRenewModal', $pppSub['pppoe']->id)
            ->assertSet('showCashRenewModal', true)
            ->call('submitCashRenew');
        $this->assertSame('active', $pppSub['pppoe']->fresh()->status);

        Livewire::test(ResellerHotspotIndex::class)
            ->call('openCashRenewModal', $hsSub['hotspot']->id)
            ->assertSet('showCashRenewModal', true)
            ->call('submitCashRenew');
        $this->assertSame('active', $hsSub['hotspot']->fresh()->status);

        Livewire::test(ResellerCustomerIndex::class)
            ->call('openCashRenewModal', $custSub['customer']->id)
            ->assertSet('showCashRenewModal', true)
            ->call('submitCashRenew');
        $this->assertSame('active', $custSub['customer']->fresh()->status);

        // Reseller tidak boleh memperpanjang pelanggan milik reseller lain
        $this->expectException(AuthorizationException::class);
        app(CustomerRenewalService::class)->renewWithCash($foreignSub['cs'], $this->reseller->id, 150000, 'cash');
    }

    public function test_teknisi_without_billing_permission_cannot_renew_with_cash(): void
    {
        $sub = $this->createSuspendedSubscriber('pppoe');

        $this->expectException(AuthorizationException::class);
        app(CustomerRenewalService::class)->renewWithCash($sub['cs'], $this->teknisi->id, 150000, 'cash');
    }

    public function test_legacy_renew_button_creates_unpaid_invoice_without_existing_contract(): void
    {
        $sub = $this->createSuspendedSubscriber('pppoe');
        if ($sub['cs']->contract_id) {
            \App\Models\CRM\Contract::whereKey($sub['cs']->contract_id)->delete();
        }
        Subscription::withoutGlobalScopes()->where('customer_service_id', $sub['cs']->id)->delete();

        $this->actingAs($this->admin);
        Livewire::test(AdminPppoeIndex::class)
            ->call('renew', $sub['pppoe']->id);

        $this->assertDatabaseHas('invoices', [
            'customer_id' => $sub['customer']->id,
            'customer_service_id' => $sub['cs']->id,
            'total_amount' => 150000,
            'status' => 'unpaid',
        ]);
    }
}
