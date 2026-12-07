<?php

namespace Tests\Feature\Livewire\Billing;

use App\Livewire\Billing\Invoice\Index as InvoiceIndex;
use App\Models\Billing\Invoice;
use App\Models\CRM\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InvoiceComponentTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_successfully()
    {
        $user = User::factory()->create();
        $role = \App\Models\Role::firstOrCreate(
            ['name' => 'administrator'],
            ['display_name' => 'Administrator', 'description' => 'Administrator Role']
        );
        $user->roles()->attach($role);

        Livewire::actingAs($user)
            ->test(InvoiceIndex::class)
            ->assertStatus(200);
    }

    public function test_can_search_invoices()
    {
        $user = User::factory()->create();
        $role = \App\Models\Role::firstOrCreate(
            ['name' => 'administrator'],
            ['display_name' => 'Administrator', 'description' => 'Administrator Role']
        );
        $user->roles()->attach($role);

        $customer = Customer::create([
            'code' => 'CUST-001',
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'email' => 'budi@example.com',
            'status' => 'active'
        ]);

        Invoice::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-2026-SEARCHME',
            'status' => 'unpaid',
            'billing_period' => '2026-08',
            'issue_date' => now(),
            'due_date' => now()->addDays(7),
            'total_amount' => 100000,
        ]);

        Livewire::actingAs($user)
            ->test(InvoiceIndex::class)
            ->set('search', 'SEARCHME')
            ->assertSee('INV-2026-SEARCHME');
    }

    public function test_reseller_can_open_and_submit_cash_payment_and_modal_calls_wire_before_clearing_active_item()
    {
        $resellerRole = \App\Models\Role::firstOrCreate(
            ['name' => 'reseller'],
            ['display_name' => 'Reseller', 'description' => 'Reseller Role']
        );
        $reseller = User::factory()->create(['is_active' => true]);
        $reseller->roles()->attach($resellerRole);

        $customer = Customer::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'code' => 'CUST-RES-CASH',
            'name' => 'Dedi Surya Cash',
            'phone' => '081234567891',
            'email' => 'dedi-cash@example.com',
            'status' => 'active',
            'reseller_id' => $reseller->id,
        ]);

        // Invoice with reseller_id omitted/null on invoice row, owned via customer->reseller_id
        $invoice = Invoice::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-20261207-CASH',
            'status' => 'unpaid',
            'billing_period' => '2026-12',
            'issue_date' => now(),
            'due_date' => now()->addDays(7),
            'total_amount' => 150000,
            'paid_amount' => 0,
        ]);

        // Ensure quick modal Blade button evaluates $wire.openPaymentModal(activeItem.id) BEFORE closeQuickModal()
        $bladeSource = file_get_contents(resource_path('views/livewire/billing/invoice/index.blade.php'));
        $this->assertStringContainsString('$wire.openPaymentModal(activeItem.id); closeQuickModal();', $bladeSource);
        $this->assertStringNotContainsString('closeQuickModal(); $wire.openPaymentModal(activeItem.id)', $bladeSource);
        $this->assertStringContainsString('wire:loading.attr="disabled" wire:target="submitPayment"', $bladeSource);

        Livewire::actingAs($reseller)
            ->test(InvoiceIndex::class)
            ->call('openPaymentModal', $invoice->id)
            ->assertSet('showPaymentModal', true)
            ->assertSet('paymentInvoiceId', $invoice->id)
            ->assertSet('paymentMethod', 'cash')
            ->assertSet('paymentAmount', 150000)
            ->call('submitPayment')
            ->assertSet('showPaymentModal', false)
            ->assertSet('lastPaidInvoiceId', $invoice->id)
            ->assertSet('lastPaidInvoiceNumber', 'INV-20261207-CASH');

        $fresh = $invoice->fresh();
        $this->assertEquals('paid', $fresh->status);
        $this->assertEquals(150000.0, (float) $fresh->paid_amount);
    }
}
