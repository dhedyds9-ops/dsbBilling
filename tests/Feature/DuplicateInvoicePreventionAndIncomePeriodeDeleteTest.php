<?php

namespace Tests\Feature;

use App\Jobs\Billing\GenerateInvoiceJob;
use App\Jobs\Billing\GenerateRecurringInvoiceJob;
use App\Livewire\Billing\Invoice\Create as InvoiceCreate;
use App\Livewire\Keuangan\IncomePeriode\Index as IncomePeriodeIndex;
use App\Models\Billing\Invoice;
use App\Models\Billing\Subscription;
use App\Models\CRM\Contract;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\ISP\Voucher;
use App\Models\ISP\VoucherPool;
use App\Models\VoucherOrder;
use App\Models\Master\Branch;
use App\Models\Payment\Payment;
use App\Models\Role;
use App\Models\User;
use App\Services\Billing\CustomerRenewalService;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentService;
use App\Services\Billing\PeriodeTagihanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class DuplicateInvoicePreventionAndIncomePeriodeDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $reseller;
    private Branch $branch;
    private ServiceProfile $pppoeProfile;
    private ServiceProfile $voucherProfile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Cabang Test',
            'code' => 'BR-TEST',
            'status' => 'active',
        ]);

        $adminRole = Role::firstOrCreate(['name' => 'administrator'], ['display_name' => 'Administrator', 'guard_name' => 'web']);
        $resellerRole = Role::firstOrCreate(['name' => 'reseller'], ['display_name' => 'Reseller', 'guard_name' => 'web']);

        $this->admin = User::factory()->create([
            'email' => 'admin_dup_' . uniqid() . '@example.com',
            'job_function' => 'ADMINISTRATOR',
            'is_active' => true,
            'branch_id' => $this->branch->id,
        ]);
        $this->admin->roles()->attach($adminRole->id);

        $this->reseller = User::factory()->create([
            'email' => 'reseller_dup_' . uniqid() . '@example.com',
            'job_function' => 'RESELLER',
            'is_active' => true,
            'branch_id' => $this->branch->id,
        ]);
        $this->reseller->roles()->attach($resellerRole->id);

        $pppType = ServiceProfileType::firstOrCreate(['code' => 'PPPOE'], ['name' => 'PPPoE', 'status' => 'active']);
        $this->pppoeProfile = ServiceProfile::create([
            'service_profile_type_id' => $pppType->id,
            'code' => 'PPP-DUP-20M',
            'name' => 'Paket 20 Mbps',
            'service_type' => 'pppoe',
            'base_price' => 150000,
            'download_speed' => 20,
            'upload_speed' => 10,
            'status' => 'active',
        ]);

        $vcrType = ServiceProfileType::firstOrCreate(['code' => 'VOUCHER'], ['name' => 'Voucher', 'status' => 'active']);
        $this->voucherProfile = ServiceProfile::create([
            'service_profile_type_id' => $vcrType->id,
            'code' => 'VCR-DUP-5K',
            'name' => 'Voucher 5K',
            'service_type' => 'voucher',
            'base_price' => 5000,
            'download_speed' => 5,
            'upload_speed' => 2,
            'status' => 'active',
        ]);
    }

    private function createSubscriber(?User $reseller = null): array
    {
        $suffix = strtoupper(Str::random(5));
        $customer = Customer::create([
            'code' => 'CUST-' . $suffix,
            'name' => 'Pelanggan ' . $suffix,
            'phone' => '0812' . random_int(10000000, 99999999),
            'status' => 'active',
            'reseller_id' => $reseller?->id,
            'branch_id' => $this->branch->id,
        ]);

        $contract = Contract::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_number' => 'CTR-' . $suffix,
            'start_date' => now()->subMonth(),
            'status' => 'active',
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        $cs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'service_profile_id' => $this->pppoeProfile->id,
            'username' => 'user_' . strtolower($suffix),
            'password' => 'secret123',
            'status' => 'active',
            'reseller_id' => $reseller?->id,
            'branch_id' => $this->branch->id,
        ]);

        $subscription = Subscription::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'customer_service_id' => $cs->id,
            'status' => 'active',
            'start_date' => now()->subMonth(),
            'billing_cycle' => 'monthly',
            'recurring_price' => 150000,
            'next_billing_date' => now()->subDay(),
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        return compact('customer', 'contract', 'cs', 'subscription');
    }

    public function test_periode_tagihan_and_billing_jobs_do_not_create_duplicate_invoices_in_same_month(): void
    {
        $sub = $this->createSubscriber();
        $now = now();

        // 1. Jalankan PeriodeTagihanService terlebih dahulu
        $periodeSvc = app(PeriodeTagihanService::class);
        $res = $periodeSvc->generateForPeriod((int) $now->year, (int) $now->month, $this->admin->id);
        $this->assertSame(1, $res['count']);

        // 2. Jalankan GenerateInvoiceJob dan GenerateRecurringInvoiceJob di bulan yang sama
        app()->call([new GenerateInvoiceJob($sub['subscription']), 'handle']);
        app()->call([new GenerateRecurringInvoiceJob($sub['subscription']), 'handle']);

        // 3. Jalankan lagi generateForPeriod
        $res2 = $periodeSvc->generateForPeriod((int) $now->year, (int) $now->month, $this->admin->id);
        $this->assertSame(0, $res2['count']);

        $this->assertSame(
            1,
            Invoice::withoutGlobalScopes()
                ->where('customer_service_id', $sub['cs']->id)
                ->whereYear('issue_date', $now->year)
                ->whereMonth('issue_date', $now->month)
                ->count()
        );
        $this->assertNotNull($sub['subscription']->fresh()->last_billing_date);
    }

    public function test_voucher_order_invoice_does_not_block_subscription_invoice_in_same_month(): void
    {
        $sub = $this->createSubscriber();
        $invoiceService = app(InvoiceService::class);

        $voucherInvoice = $invoiceService->createInvoice(
            customerId: $sub['customer']->id,
            userId: $this->admin->id,
            items: [['description' => 'Voucher 5K', 'quantity' => 1, 'unit_price' => 5000]],
            issueDate: now(),
        );

        VoucherOrder::create([
            'invoice_id' => $voucherInvoice->id,
            'service_profile_id' => $this->voucherProfile->id,
            'wa_number' => '628123456789',
            'service_profile_name' => 'Voucher 5K',
            'unit_price' => 5000,
            'quantity' => 1,
            'total_amount' => 5000,
            'status' => VoucherOrder::STATUS_PENDING,
        ]);

        // Pembelian voucher tidak boleh dianggap sebagai tagihan langganan bulanan
        $existingForPeriod = $invoiceService->findExistingInvoiceForServicePeriod(
            $sub['customer']->id,
            $sub['cs']->id,
            now()
        );
        $this->assertNull($existingForPeriod);

        // Idempotent createInvoice dengan preventDuplicateInPeriod=true tetap membuat 1 invoice langganan saja
        $inv1 = $invoiceService->createInvoice(
            customerId: $sub['customer']->id,
            userId: $this->admin->id,
            items: [['description' => 'Langganan', 'quantity' => 1, 'unit_price' => 150000]],
            issueDate: now(),
            customerServiceId: $sub['cs']->id,
            preventDuplicateInPeriod: true,
        );
        $inv2 = $invoiceService->createInvoice(
            customerId: $sub['customer']->id,
            userId: $this->admin->id,
            items: [['description' => 'Langganan', 'quantity' => 1, 'unit_price' => 150000]],
            issueDate: now(),
            customerServiceId: $sub['cs']->id,
            preventDuplicateInPeriod: true,
        );

        $this->assertSame($inv1->id, $inv2->id);
        $this->assertSame(
            1,
            Invoice::withoutGlobalScopes()->where('customer_service_id', $sub['cs']->id)->count()
        );
    }

    public function test_manual_invoice_create_links_customer_service_and_blocks_duplicate_unless_explicitly_allowed(): void
    {
        $sub = $this->createSubscriber();
        $this->actingAs($this->admin);

        // Buat invoice pertama lewat komponen Livewire
        Livewire::test(InvoiceCreate::class)
            ->set('customer_id', $sub['customer']->id)
            ->set('items', [[
                'description' => 'Tagihan Internet',
                'quantity' => 1,
                'unit_price' => 150000,
                'subtotal' => 150000,
            ]])
            ->call('save')
            ->assertRedirect();

        $this->assertDatabaseHas('invoices', [
            'customer_id' => $sub['customer']->id,
            'customer_service_id' => $sub['cs']->id,
        ]);

        // Percobaan kedua di bulan yang sama tanpa centang allow_duplicate_in_month ditolak
        Livewire::test(InvoiceCreate::class)
            ->set('customer_id', $sub['customer']->id)
            ->set('items', [[
                'description' => 'Tagihan Duplikat',
                'quantity' => 1,
                'unit_price' => 150000,
                'subtotal' => 150000,
            ]])
            ->call('save')
            ->assertHasErrors(['issue_date']);

        $this->assertSame(1, Invoice::withoutGlobalScopes()->where('customer_id', $sub['customer']->id)->count());

        // Jika explicitly dicentang, boleh membuat invoice tambahan (mis. biaya instalasi/addon)
        Livewire::test(InvoiceCreate::class)
            ->set('customer_id', $sub['customer']->id)
            ->set('allow_duplicate_in_month', true)
            ->set('items', [[
                'description' => 'Biaya Tambahan',
                'quantity' => 1,
                'unit_price' => 50000,
                'subtotal' => 50000,
            ]])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(2, Invoice::withoutGlobalScopes()->where('customer_id', $sub['customer']->id)->count());
    }

    public function test_renewal_invoice_returns_existing_open_invoice_instead_of_duplicating(): void
    {
        $sub = $this->createSubscriber();
        $renewalSvc = app(CustomerRenewalService::class);

        $inv1 = $renewalSvc->createRenewalInvoice($sub['cs'], $this->admin->id);
        $inv2 = $renewalSvc->createRenewalInvoice($sub['cs'], $this->admin->id);

        $this->assertSame($inv1->id, $inv2->id);
        $this->assertSame(1, Invoice::withoutGlobalScopes()->where('customer_service_id', $sub['cs']->id)->count());
    }

    public function test_admin_can_delete_paid_invoice_and_voucher_from_income_periode_while_reseller_cannot(): void
    {
        $sub = $this->createSubscriber($this->reseller);
        $invoiceService = app(InvoiceService::class);
        $paymentService = app(PaymentService::class);

        $invoice = $invoiceService->createInvoice(
            customerId: $sub['customer']->id,
            userId: $this->admin->id,
            items: [['description' => 'Paket 20 Mbps', 'quantity' => 1, 'unit_price' => 150000]],
            issueDate: now(),
            customerServiceId: $sub['cs']->id,
        );

        $payment = $paymentService->createPayment(
            customerId: $sub['customer']->id,
            amount: 150000,
            userId: $this->admin->id,
            invoiceIds: [$invoice->id],
            method: 'cash',
            status: 'success',
        );

        $pool = VoucherPool::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Pool Test',
            'service_profile_id' => $this->voucherProfile->id,
            'prefix' => 'VCR',
            'length' => 8,
            'quota' => 10,
            'validity_days' => 1,
            'total_vouchers' => 2,
            'status' => 'active',
            'created_by' => $this->reseller->id,
        ]);

        $voucherToDelete = Voucher::create([
            'uuid' => (string) Str::uuid(),
            'code' => 'VCR-DEL-001',
            'voucher_pool_id' => $pool->id,
            'service_profile_id' => $this->voucherProfile->id,
            'reseller_id' => $this->reseller->id,
            'status' => 'used',
            'activated_at' => now(),
            'created_by' => $this->reseller->id,
        ]);

        // Voucher yang di-soft-delete dari menu Voucher (bukan void) harus tetap tampil
        $voucherSoftDeletedFromUi = Voucher::create([
            'uuid' => (string) Str::uuid(),
            'code' => 'VCR-KEEP-002',
            'voucher_pool_id' => $pool->id,
            'service_profile_id' => $this->voucherProfile->id,
            'reseller_id' => $this->reseller->id,
            'status' => 'used',
            'activated_at' => now(),
            'created_by' => $this->reseller->id,
        ]);
        $voucherSoftDeletedFromUi->delete();

        // Reseller tidak boleh melihat tombol Hapus maupun mengeksekusi deleteTransaction
        $this->actingAs($this->reseller);
        Livewire::test(IncomePeriodeIndex::class)
            ->assertSee($invoice->invoice_number)
            ->assertSee('VCR-DEL-001')
            ->assertSet('canDeleteIncome', false)
            ->call('deleteTransaction', 'invoice', $invoice->id)
            ->assertForbidden();

        // Admin melihat tombol Hapus dan bisa menghapus baris invoice & voucher
        $this->actingAs($this->admin);
        $adminComponent = Livewire::test(IncomePeriodeIndex::class)
            ->assertSee($invoice->invoice_number)
            ->assertSee('VCR-DEL-001')
            ->assertSee('VCR-KEEP-002')
            ->assertSee('Hapus')
            ->call('deleteTransaction', 'invoice', $invoice->id)
            ->assertSee("Invoice {$invoice->invoice_number} dan pembayaran terkait berhasil dihapus.");

        $rowsAfterInvoiceDelete = collect($adminComponent->get('periodData')['rows'])->pluck('invoice_number')->all();
        $this->assertNotContains($invoice->invoice_number, $rowsAfterInvoiceDelete);

        $adminComponent
            ->call('deleteTransaction', 'voucher', $voucherToDelete->id)
            ->assertSee('Data pemasukan voucher VCR-DEL-001 berhasil dihapus.')
            ->assertSee('VCR-KEEP-002');

        $rowsAfterVoucherDelete = collect($adminComponent->get('periodData')['rows'])->pluck('invoice_number')->all();
        $this->assertNotContains('VCR-DEL-001', $rowsAfterVoucherDelete);
        $this->assertContains('VCR-KEEP-002', $rowsAfterVoucherDelete);

        $this->assertSoftDeleted('invoices', ['id' => $invoice->id]);
        $this->assertSoftDeleted('payments', ['id' => $payment->id]);
        $this->assertSoftDeleted('vouchers', ['id' => $voucherToDelete->id]);
        $this->assertSame('void', $voucherToDelete->fresh()->status);
    }
}
