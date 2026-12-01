<?php

namespace Tests\Feature;

use App\Livewire\ResellerPortal\Billing\Invoices as ResellerInvoices;
use App\Livewire\ResellerPortal\Customer\Active as ResellerCustomerActive;
use App\Livewire\ResellerPortal\Customer\Hotspot as ResellerHotspot;
use App\Livewire\ResellerPortal\Customer\Index as ResellerCustomerIndex;
use App\Livewire\ResellerPortal\Customer\Isolated as ResellerCustomerIsolated;
use App\Livewire\ResellerPortal\Customer\Pppoe as ResellerPppoe;
use App\Livewire\ResellerPortal\Customer\UserOnline as ResellerUserOnline;
use App\Livewire\ResellerPortal\Finance\ExpenseIndex as ResellerExpenseIndex;
use App\Livewire\ResellerPortal\Network\AcsDevice\Index as ResellerAcsDeviceIndex;
use App\Livewire\ResellerPortal\Network\Olt\Index as ResellerOltIndex;
use App\Livewire\ResellerPortal\Network\Onu\Index as ResellerOnuIndex;
use App\Livewire\ResellerPortal\Sales\VoucherIndex as ResellerVoucherIndex;
use App\Livewire\ResellerPortal\VoucherRequest\Index as ResellerVoucherRequestIndex;
use App\Models\Billing\Invoice;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\NasDevice;
use App\Models\ISP\Olt;
use App\Models\ISP\Onu;
use App\Models\ISP\PppActiveSession;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\Router;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\ISP\Voucher;
use App\Models\ISP\VoucherPool;
use App\Models\ISP\VoucherRequest;
use App\Models\Keuangan\Expense;
use App\Models\Master\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ResellerPortalActionColumnStandardizationTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected User $reseller;
    protected Customer $customer;
    protected ServiceProfile $pppoeProfile;
    protected ServiceProfile $hotspotProfile;
    protected NasDevice $nasDevice;
    protected Router $router;

    protected function setUp(): void
    {
        parent::setUp();

        $resellerRole = Role::firstOrCreate(
            ['name' => 'reseller'],
            ['display_name' => 'Reseller', 'guard_name' => 'web', 'is_system' => true]
        );

        $this->branch = Branch::create([
            'name' => 'Cabang Reseller Test',
            'code' => 'BR-RSL-01',
            'city' => 'Ciamis',
            'province' => 'Jawa Barat',
            'is_active' => true,
        ]);

        $this->reseller = User::factory()->create([
            'name' => 'Reseller Mitra Jaya',
            'username' => 'mitra_jaya',
            'email' => 'mitra_' . uniqid() . '@example.com',
            'job_function' => 'RESELLER',
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $this->reseller->roles()->attach($resellerRole->id);

        $this->nasDevice = NasDevice::create([
            'code' => 'NAS-RSL-01',
            'name' => 'NAS MikroTik Reseller',
            'ip_address' => '10.20.30.1',
            'username' => 'admin',
            'password' => 'secret123',
            'nas_type' => 'mikrotik',
            'status' => 'active',
        ]);

        $this->router = Router::create([
            'name' => 'MikroTik Core Reseller',
            'code' => 'RTR-RSL-01',
            'ip_address' => '10.20.30.2',
            'username' => 'admin',
            'password' => 'secret123',
            'status' => 'online',
        ]);

        $pppoeType = ServiceProfileType::firstOrCreate(
            ['code' => 'PPPOE'],
            ['name' => 'PPPoE Profile', 'status' => 'active']
        );
        $hotspotType = ServiceProfileType::firstOrCreate(
            ['code' => 'HOTSPOT'],
            ['name' => 'Hotspot Profile', 'status' => 'active']
        );

        $this->pppoeProfile = ServiceProfile::create([
            'code' => 'RSL-PPPOE-20M',
            'name' => 'Paket Reseller 20M',
            'service_profile_type_id' => $pppoeType->id,
            'service_type' => 'pppoe',
            'base_price' => 150000,
            'price' => 150000,
            'reseller_price' => 120000,
            'status' => 'active',
            'branch_id' => $this->branch->id,
        ]);

        $this->hotspotProfile = ServiceProfile::create([
            'code' => 'RSL-HS-5K',
            'name' => 'Voucher Harian 5K',
            'service_profile_type_id' => $hotspotType->id,
            'service_type' => 'hotspot',
            'base_price' => 5000,
            'price' => 5000,
            'reseller_price' => 3500,
            'status' => 'active',
            'branch_id' => $this->branch->id,
        ]);

        $this->customer = Customer::create([
            'code' => 'CUST-RSL-001',
            'name' => 'Pelanggan Reseller Satu',
            'phone' => '081234567891',
            'reseller_id' => $this->reseller->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'customer_id' => $this->customer->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'nas_device_id' => $this->nasDevice->id,
            'username' => 'rsl_user_01',
            'password' => 'pass123',
            'status' => 'active',
        ]);

        PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $this->customer->id,
            'customer_service_id' => $cs->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'nas_device_id' => $this->nasDevice->id,
            'username' => 'rsl_user_01',
            'password' => 'pass123',
            'static_ip' => '10.50.0.10',
            'status' => 'active',
            'reseller_id' => $this->reseller->id,
            'branch_id' => $this->branch->id,
        ]);

        HotspotUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $this->customer->id,
            'service_profile_id' => $this->hotspotProfile->id,
            'nas_device_id' => $this->nasDevice->id,
            'username' => 'hs_user_01',
            'password' => 'pass123',
            'status' => 'active',
            'reseller_id' => $this->reseller->id,
            'branch_id' => $this->branch->id,
        ]);

        PppActiveSession::create([
            'router_id' => $this->router->id,
            'name' => 'rsl_user_01',
            'service' => 'pppoe',
            'caller_id' => 'AA:BB:CC:DD:EE:01',
            'address' => '10.50.0.10',
            'uptime' => '1h10m',
            'bytes_in' => 102400,
            'bytes_out' => 204800,
            'session_started_at' => now()->subHour(),
        ]);

        Invoice::create([
            'uuid' => (string) Str::uuid(),
            'invoice_number' => 'INV-RSL-001',
            'customer_id' => $this->customer->id,
            'reseller_id' => $this->reseller->id,
            'issue_date' => today(),
            'due_date' => today()->addDays(7),
            'total_amount' => 150000,
            'paid_amount' => 0,
            'status' => 'unpaid',
            'branch_id' => $this->branch->id,
        ]);

        Expense::create([
            'reseller_id' => $this->reseller->id,
            'requested_by' => $this->reseller->id,
            'expense_date' => today(),
            'category' => 'operasional',
            'amount' => 75000,
            'description' => 'Pembelian konektor & patchcord',
            'status' => 'approved',
        ]);

        VoucherRequest::create([
            'request_no' => 'VR-TEST-0001',
            'reseller_id' => $this->reseller->id,
            'service_profile_id' => $this->hotspotProfile->id,
            'quantity' => 50,
            'unit_price' => 5000,
            'cost_price' => 3500,
            'total_amount' => 175000,
            'estimated_profit' => 75000,
            'delivery_type' => VoucherRequest::DELIVERY_PHYSICAL_PRINT,
            'payment_method' => VoucherRequest::PAYMENT_DEPOSIT,
            'payment_status' => VoucherRequest::PAYMENT_STATUS_UNPAID,
            'status' => VoucherRequest::STATUS_PENDING,
        ]);

        $olt = Olt::create([
            'code' => 'OLT-RSL-01',
            'name' => 'OLT Reseller Pusat',
            'ip_address' => '10.10.20.2',
            'status' => 'active',
            'port_count' => 8,
            'branch_id' => $this->branch->id,
        ]);

        Customer::create([
            'code' => 'CUST-RSL-002',
            'name' => 'Pelanggan Reseller Isolir',
            'phone' => '081234567892',
            'reseller_id' => $this->reseller->id,
            'branch_id' => $this->branch->id,
            'status' => 'suspended',
        ]);

        $onu = Onu::create([
            'code' => 'ONU-RSL-01',
            'name' => 'ONU Pelanggan Reseller',
            'serial_number' => 'ZTEG1234ABCD',
            'olt_id' => $olt->id,
            'status' => 'online',
            'rx_power_dbm' => -19.5,
            'tx_power_dbm' => 2.1,
            'branch_id' => $this->branch->id,
            'last_seen_at' => now(),
        ]);

        \App\Models\ACS\ACSDevice::create([
            'uuid' => (string) Str::uuid(),
            'serial_number' => 'ZTEG1234ABCD',
            'mac_address' => 'AA:BB:CC:DD:EE:99',
            'model' => 'F609',
            'manufacturer' => 'ZTE',
            'ip_address' => '10.60.0.5',
            'status' => 'online',
            'customer_service_id' => $cs->id,
            'onu_id' => $onu->id,
            'olt_id' => $olt->id,
            'last_inform' => now(),
        ]);

        $pool = VoucherPool::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Batch Reseller Test',
            'service_profile_id' => $this->hotspotProfile->id,
            'quota' => 1,
            'total_vouchers' => 1,
            'status' => 'active',
        ]);

        Voucher::create([
            'uuid' => (string) Str::uuid(),
            'code' => 'VC-RSL-001',
            'voucher_pool_id' => $pool->id,
            'service_profile_id' => $this->hotspotProfile->id,
            'nas_device_id' => $this->nasDevice->id,
            'reseller_id' => $this->reseller->id,
            'status' => 'available',
            'type' => 'HOTSPOT',
        ]);
    }

    protected function assertStandardizedQuickActionRendered(string $componentClass, array $expectedSnippets = []): void
    {
        $this->actingAs($this->reseller);

        $test = Livewire::test($componentClass)
            ->assertStatus(200)
            ->assertSee('btn-quick-action', false)
            ->assertSee('⚡ Kelola', false)
            ->assertSee('w-[95px]', false)
            ->assertSee('closeQuickModal()', false);

        foreach ($expectedSnippets as $snippet) {
            $test->assertSee($snippet, false);
        }
    }

    public function test_reseller_billing_invoices_renders_standardized_action_column(): void
    {
        $this->assertStandardizedQuickActionRendered(ResellerInvoices::class, [
            'Proses Pembayaran Tagihan',
            'Detail Tagihan',
        ]);
    }

    public function test_reseller_finance_expense_renders_standardized_action_column(): void
    {
        $this->assertStandardizedQuickActionRendered(ResellerExpenseIndex::class, [
            'openEditModal(activeItem.id)',
            'confirmDelete(activeItem.id)',
        ]);
    }

    public function test_reseller_voucher_request_renders_standardized_action_column(): void
    {
        $this->assertStandardizedQuickActionRendered(ResellerVoucherRequestIndex::class, [
            'Batalkan Permintaan',
            'Cetak Voucher Mandiri',
        ]);
    }

    public function test_reseller_customer_variants_render_standardized_action_column(): void
    {
        $this->assertStandardizedQuickActionRendered(ResellerCustomerIndex::class, [
            'Tgl Isolir / Janji',
            'Detail 360',
        ]);
        $this->assertStandardizedQuickActionRendered(ResellerCustomerActive::class, [
            'Tgl Isolir / Janji',
        ]);
        $this->assertStandardizedQuickActionRendered(ResellerCustomerIsolated::class, [
            'Tgl Isolir / Janji',
        ]);
    }

    public function test_reseller_pppoe_and_hotspot_render_standardized_action_column(): void
    {
        $this->assertStandardizedQuickActionRendered(ResellerPppoe::class, [
            'Suspend Akun PPPoE',
            'Detail 360',
        ]);
        $this->assertStandardizedQuickActionRendered(ResellerHotspot::class, [
            'Suspend Akun Hotspot',
            'Detail 360',
        ]);
    }

    public function test_reseller_user_online_renders_standardized_action_column(): void
    {
        $this->assertStandardizedQuickActionRendered(ResellerUserOnline::class, [
            'Putuskan Sesi (Kick)',
        ]);
    }

    public function test_reseller_network_modules_render_standardized_action_column(): void
    {
        $this->assertStandardizedQuickActionRendered(ResellerOltIndex::class, [
            'Sinkronkan OLT Ini Sekarang',
            'Lihat ONU Terpasang',
        ]);
        $this->assertStandardizedQuickActionRendered(ResellerOnuIndex::class, [
            'Sinkronkan Status & Redaman ONU',
            'Tautkan Pelanggan',
        ]);
        $this->assertStandardizedQuickActionRendered(ResellerAcsDeviceIndex::class, [
            '⚡ Kelola',
        ]);
    }

    public function test_reseller_sales_voucher_renders_standardized_action_column(): void
    {
        $this->assertStandardizedQuickActionRendered(ResellerVoucherIndex::class, [
            'Cetak Voucher & Batch',
            'Hapus Voucher',
        ]);
    }
}
