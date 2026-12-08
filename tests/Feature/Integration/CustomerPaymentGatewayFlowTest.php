<?php

namespace Tests\Feature\Integration;

use App\Livewire\CustomerPortal\Billing\InvoiceShow;
use App\Models\Billing\Invoice;
use App\Models\CRM\Customer;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerPaymentGatewayFlowTest extends TestCase
{
    use RefreshDatabase;

    private function createCustomerWithInvoice(): array
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(
            ['name' => 'customer'],
            ['display_name' => 'Customer', 'description' => 'Customer Portal Role']
        );
        $user->roles()->attach($role);

        $customer = Customer::create([
            'user_id' => $user->id,
            'code' => 'CUST-PAY-001',
            'name' => 'Budi Pelanggan',
            'phone' => '081234567890',
            'email' => 'budi.pay@example.com',
            'status' => 'active',
        ]);

        $invoice = Invoice::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-202612-001',
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 150000,
            'total_amount' => 150000,
            'paid_amount' => 0,
            'status' => 'unpaid',
        ]);

        return [$user, $customer, $invoice];
    }

    public function test_customer_api_invoice_detail_and_pay_tripay_maps_checkout_url_and_pay_code(): void
    {
        [$user, $customer, $invoice] = $this->createCustomerWithInvoice();

        Setting::setValue('payment_gateway.tripay', [
            'enabled' => true,
            'environment' => 'sandbox',
            'merchant_code' => 'T1234',
            'private_key' => 'priv-123',
            'api_key_sandbox' => 'DEV-API-123',
            'enabled_channels' => [
                'QRIS' => true,
                'BRIVA' => true,
                'BCAVA' => false,
                'CIMBVA' => true,
            ],
        ], 'json', 'payment_gateway');

        Sanctum::actingAs($user);

        $detailResp = $this->getJson("/api/customer/invoices/{$invoice->id}");
        $detailResp->assertStatus(200)->assertJson(['success' => true]);

        $gateways = $detailResp->json('data.available_gateways');
        $tripayGw = collect($gateways)->firstWhere('key', 'tripay');
        $this->assertNotNull($tripayGw);
        $codes = collect($tripayGw['method_options'])->pluck('code')->all();
        $this->assertContains('cimb_va', $codes);
        $this->assertNotContains('bca_va', $codes); // Disabled in enabled_channels

        Http::fake([
            'https://tripay.co.id/api-sandbox/transaction/create' => Http::response([
                'success' => true,
                'data' => [
                    'reference' => 'DEV-T1234999',
                    'pay_code' => '888812345678',
                    'checkout_url' => 'https://tripay.co.id/checkout/DEV-T1234999',
                    'expired_time' => time() + 3600,
                ],
            ], 200),
        ]);

        $payResp = $this->postJson("/api/customer/invoices/{$invoice->id}/pay", [
            'gateway' => 'tripay',
            'payment_method_code' => 'cimb_va',
        ]);

        $payResp->assertStatus(200)->assertJson([
            'success' => true,
            'data' => [
                'gateway' => 'tripay',
                'gateway_reference_id' => 'DEV-T1234999',
                'payment_mode' => 'va_number',
                'checkout_url' => 'https://tripay.co.id/checkout/DEV-T1234999',
                'pay_code' => '888812345678',
                'bank_code' => 'cimb',
                'amount' => 150000,
            ],
        ]);
    }

    public function test_customer_api_pay_returns_422_when_gateway_driver_fails(): void
    {
        [$user, $customer, $invoice] = $this->createCustomerWithInvoice();

        Setting::setValue('payment_gateway.tripay', [
            'enabled' => true,
            'environment' => 'sandbox',
            'merchant_code' => 'T1234',
            'private_key' => 'priv-123',
            'api_key_sandbox' => 'DEV-API-123',
        ], 'json', 'payment_gateway');

        Http::fake([
            'https://tripay.co.id/api-sandbox/transaction/create' => Http::response([
                'success' => false,
                'message' => 'Merchant channel tidak aktif',
            ], 400),
        ]);

        Sanctum::actingAs($user);

        $payResp = $this->postJson("/api/customer/invoices/{$invoice->id}/pay", [
            'gateway' => 'tripay',
            'payment_method_code' => 'qris',
        ]);

        $payResp->assertStatus(422)->assertJson(['success' => false]);
        $this->assertStringContainsString('Tripay:', (string) $payResp->json('message'));
    }

    public function test_customer_portal_supports_ipaymu_options_and_non_redirect_va_instructions(): void
    {
        [$user, $customer, $invoice] = $this->createCustomerWithInvoice();

        Setting::setValue('payment_gateway.ipaymu', [
            'enabled' => true,
            'environment' => 'sandbox',
            'va_number' => '117900012345678',
            'api_key_sandbox' => 'SANDBOX-IPAYMU-KEY',
            'enabled_channels' => [
                'qris' => true,
                'va_bca' => true,
                'va_bni' => false,
            ],
        ], 'json', 'payment_gateway');

        Setting::setValue('payment_gateway.xendit', [
            'enabled' => true,
            'environment' => 'sandbox',
            'secret_key_sandbox' => 'xnd_development_test',
        ], 'json', 'payment_gateway');

        Http::fake([
            'https://api.xendit.co/callback_virtual_accounts' => Http::response([
                'id' => 'va-xnd-001',
                'account_number' => '700199990000123',
                'expiration_date' => now()->addDay()->toIso8601String(),
            ], 200),
        ]);

        Livewire::actingAs($user)
            ->test(InvoiceShow::class, ['id' => $invoice->id])
            ->set('selectedGateway', 'ipaymu')
            ->assertSee('Semua Metode (iPaymu)')
            ->assertSee('BCA Virtual Account')
            ->assertDontSee('BNI Virtual Account')
            ->set('selectedGateway', 'xendit')
            ->set('selectedPaymentMethod', 'bca_va')
            ->call('proceedPay')
            ->assertSee('Instruksi Pembayaran (XENDIT)')
            ->assertSee('700199990000123');
    }

    public function test_customer_app_ota_check_update_reports_v10116_for_existing_v10115(): void
    {
        $resp = $this->getJson('/api/customer/app/check-update?app=customer&version_code=10115&platform=android');

        $resp->assertStatus(200)->assertJson([
            'success' => true,
            'data' => [
                'app' => 'customer',
                'current_version_code' => 10115,
                'latest_version_code' => 10116,
                'latest_version_name' => '1.1.16',
                'update_available' => true,
            ],
        ]);
    }

    public function test_customer_dashboard_reports_offline_when_service_is_active_but_router_or_onu_is_not_connected(): void
    {
        [$user, $customer] = $this->createCustomerWithInvoice();

        \App\Models\Customer\CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'username' => 'offline_cust',
            'password' => 'secret',
            'status' => 'active',
        ]);

        Sanctum::actingAs($user);

        $resp = $this->getJson('/api/customer/dashboard');
        $resp->assertStatus(200)->assertJson([
            'success' => true,
            'data' => [
                'connection' => [
                    'status' => 'offline',
                    'is_online' => false,
                    'onu_model' => null,
                ],
            ],
        ]);
    }

    public function test_tripay_invalid_api_key_returns_clear_diagnostic_and_sandbox_does_not_leak_production_key(): void
    {
        [$user, $customer, $invoice] = $this->createCustomerWithInvoice();

        Setting::setValue('payment_gateway.tripay', [
            'enabled' => true,
            'environment' => 'sandbox',
            'merchant_code' => 'T42476',
            'private_key' => 'priv-123',
            'api_key_sandbox' => 'WRONG-KEY',
            'api_key_production' => 'PROD-ONLY-KEY',
        ], 'json', 'payment_gateway');

        Http::fake([
            'https://tripay.co.id/api-sandbox/transaction/create' => Http::response([
                'success' => false,
                'message' => 'Invalid API Key',
            ], 400),
        ]);

        Sanctum::actingAs($user);

        $payResp = $this->postJson("/api/customer/invoices/{$invoice->id}/pay", [
            'gateway' => 'tripay',
            'payment_method_code' => 'qris',
        ]);

        $payResp->assertStatus(422);
        $this->assertStringContainsString('API Key sandbox tidak valid', $payResp->json('message'));
        $this->assertStringContainsString('Sandbox (awalan DEV-)', $payResp->json('message'));

        Http::assertSent(function ($request) {
            return $request->url() === 'https://tripay.co.id/api-sandbox/transaction/create'
                && $request->hasHeader('Authorization', 'Bearer WRONG-KEY');
        });
    }
}
