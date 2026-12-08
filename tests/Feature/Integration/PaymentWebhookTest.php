<?php

namespace Tests\Feature\Integration;

use Tests\TestCase;
use App\Livewire\Pengaturan\PaymentGateway\Index as PaymentGatewayIndex;
use App\Models\Billing\Invoice;
use App\Models\CRM\Customer;
use App\Models\Master\Member;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Adapters\Payment\Drivers\TripayPaymentDriver;
use App\Services\Adapters\Payment\ValueObjects\CreatePaymentRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_payment_webhook_invalid_signature_token()
    {
        // 1. Arrange: setup env
        Config::set('app.key', 'base64:invalidkey...');
        
        $driver = 'midtrans';
        $invalidToken = 'invalid123';
        
        // 2. Act
        $response = $this->postJson("/api/payment/webhook/{$driver}/{$invalidToken}", []);

        // 3. Assert
        $response->assertStatus(401);
        $response->assertJson([
            'ok' => false,
            'status' => 'invalid_callback_token'
        ]);
    }

    public function test_payment_webhook_unknown_driver()
    {
        // 1. Arrange: setup env
        $driver = 'unknown_driver';
        $token = md5(config('app.key') . $driver);
        
        // 2. Act
        $response = $this->postJson("/api/payment/webhook/{$driver}/{$token}", []);

        // 3. Assert
        $response->assertStatus(404);
        $response->assertJson([
            'ok' => false,
            'status' => 'unknown_driver'
        ]);
    }

    public function test_tripay_webhook_valid_payment_status_returns_success_true_and_handles_dedup(): void
    {
        Config::set('app.key', 'base64:dGVzdGtleWZvcnRyaXBheXdlYmhvb2sxMjM0NTY3ODkwMTI=');
        $privateKey = 'tripay-private-secret';

        Setting::setValue('payment_gateway.tripay', [
            'enabled' => true,
            'environment' => 'sandbox',
            'merchant_code' => 'T1234',
            'private_key' => $privateKey,
            'api_key_sandbox' => 'DEV-API-KEY',
        ], 'json', 'payment_gateway');

        $payload = [
            'reference' => 'DEV-T123400001',
            'merchant_ref' => 'DSB-20261208-TEST0001',
            'payment_method' => 'BRIVA',
            'total_amount' => 150000,
            'status' => 'PAID',
            'paid_at' => 1700000000,
        ];
        $rawJson = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $signature = hash_hmac('sha256', $rawJson, $privateKey);
        $token = md5(config('app.key') . 'tripay');

        $response = $this->call(
            'POST',
            "/api/payment/webhook/tripay/{$token}",
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_CALLBACK_EVENT' => 'payment_status',
                'HTTP_X_CALLBACK_SIGNATURE' => $signature,
            ],
            $rawJson
        );

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'ok' => true,
            'event_type' => 'payment.paid',
            'merchant_order_id' => 'DSB-20261208-TEST0001',
            'amount_idr' => 150000,
        ]);

        // Duplicate payload replay must also respond HTTP 200 {"success": true}
        $dupResponse = $this->call(
            'POST',
            "/api/payment/webhook/tripay/{$token}",
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_CALLBACK_EVENT' => 'payment_status',
                'HTTP_X_CALLBACK_SIGNATURE' => $signature,
            ],
            $rawJson
        );

        $dupResponse->assertStatus(200);
        $dupResponse->assertJson([
            'success' => true,
            'ok' => true,
            'status' => 'duplicate_already_processed',
            'duplicate' => true,
        ]);
    }

    public function test_tripay_webhook_rejects_when_private_key_not_configured(): void
    {
        Config::set('app.key', 'base64:dGVzdGtleWZvcnRyaXBheXdlYmhvb2sxMjM0NTY3ODkwMTI=');
        $token = md5(config('app.key') . 'tripay');
        $rawJson = json_encode(['reference' => 'R1', 'merchant_ref' => 'ORD-1', 'status' => 'PAID', 'total_amount' => 10000]);

        Setting::setValue('payment_gateway.tripay', [
            'enabled' => true,
            'environment' => 'sandbox',
            'merchant_code' => 'T1234',
            'private_key' => '',
            'api_key_sandbox' => 'DEV-API-KEY',
        ], 'json', 'payment_gateway');

        $resp = $this->call('POST', "/api/payment/webhook/tripay/{$token}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CALLBACK_EVENT' => 'payment_status',
            'HTTP_X_CALLBACK_SIGNATURE' => 'any-sig',
        ], $rawJson);

        $resp->assertStatus(401)->assertJson(['success' => false, 'status' => 'invalid_signature']);
    }

    public function test_tripay_webhook_rejects_invalid_hmac_signature(): void
    {
        Config::set('app.key', 'base64:dGVzdGtleWZvcnRyaXBheXdlYmhvb2sxMjM0NTY3ODkwMTI=');
        $token = md5(config('app.key') . 'tripay');
        $rawJson = json_encode(['reference' => 'R1', 'merchant_ref' => 'ORD-1', 'status' => 'PAID', 'total_amount' => 10000]);

        Setting::setValue('payment_gateway.tripay', [
            'enabled' => true,
            'environment' => 'sandbox',
            'merchant_code' => 'T1234',
            'private_key' => 'tripay-private-secret',
            'api_key_sandbox' => 'DEV-API-KEY',
        ], 'json', 'payment_gateway');

        $resp = $this->call('POST', "/api/payment/webhook/tripay/{$token}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CALLBACK_EVENT' => 'payment_status',
            'HTTP_X_CALLBACK_SIGNATURE' => 'wrong-signature',
        ], $rawJson);

        $resp->assertStatus(401)->assertJson(['success' => false, 'status' => 'invalid_signature']);
    }

    public function test_tripay_webhook_rejects_unrecognized_callback_event(): void
    {
        Config::set('app.key', 'base64:dGVzdGtleWZvcnRyaXBheXdlYmhvb2sxMjM0NTY3ODkwMTI=');
        $privateKey = 'tripay-private-secret';
        $token = md5(config('app.key') . 'tripay');
        $rawJson = json_encode(['reference' => 'R1', 'merchant_ref' => 'ORD-1', 'status' => 'PAID', 'total_amount' => 10000]);
        $validSig = hash_hmac('sha256', $rawJson, $privateKey);

        Setting::setValue('payment_gateway.tripay', [
            'enabled' => true,
            'environment' => 'sandbox',
            'merchant_code' => 'T1234',
            'private_key' => $privateKey,
            'api_key_sandbox' => 'DEV-API-KEY',
        ], 'json', 'payment_gateway');

        $resp = $this->call('POST', "/api/payment/webhook/tripay/{$token}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CALLBACK_EVENT' => 'other_event',
            'HTTP_X_CALLBACK_SIGNATURE' => $validSig,
        ], $rawJson);

        $resp->assertStatus(400)->assertJson(['success' => false, 'status' => 'parse_error']);
    }

    public function test_tripay_driver_detects_va_and_retail_modes_correctly(): void
    {
        Http::fake([
            'https://tripay.co.id/api-sandbox/transaction/create' => Http::sequence()
                ->push([
                    'success' => true,
                    'data' => [
                        'reference' => 'TREF-VA-1',
                        'pay_code' => '888801234567890',
                        'checkout_url' => 'https://tripay.co.id/checkout/TREF-VA-1',
                        'expired_time' => time() + 3600,
                    ],
                ])
                ->push([
                    'success' => true,
                    'data' => [
                        'reference' => 'TREF-IND-1',
                        'pay_code' => 'IND123456789',
                        'checkout_url' => 'https://tripay.co.id/checkout/TREF-IND-1',
                        'expired_time' => time() + 3600,
                    ],
                ]),
        ]);

        $driver = (new TripayPaymentDriver())->withConfig([
            'environment' => 'sandbox',
            'server_key' => 'DEV-KEY',
            'webhook_secret' => 'PRIV-KEY',
            'merchant_id' => 'T1234',
        ]);

        $vaResp = $driver->createPayment(new CreatePaymentRequest(
            orderId: 'ORD-VA-1',
            amountIdr: 50000,
            paymentMethodCode: 'cimb_va',
        ));
        $this->assertTrue($vaResp->success);
        $this->assertSame('va_number', $vaResp->paymentMode);
        $this->assertSame('cimb', $vaResp->bankCode);
        $this->assertSame('888801234567890', $vaResp->vaNumber);

        $retailResp = $driver->createPayment(new CreatePaymentRequest(
            orderId: 'ORD-RET-1',
            amountIdr: 50000,
            paymentMethodCode: 'indomaret',
        ));
        $this->assertTrue($retailResp->success);
        $this->assertSame('retail_code', $retailResp->paymentMode);
        $this->assertSame('indomaret', $retailResp->retailOutlet);
        $this->assertSame('IND123456789', $retailResp->retailCode);
    }

    public function test_payment_gateway_settings_displays_tripay_callback_url(): void
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(
            ['name' => 'administrator'],
            ['display_name' => 'Administrator', 'description' => 'Administrator Role']
        );
        $user->roles()->attach($role);

        $expectedUrl = url('/api/payment/webhook/tripay/' . md5(config('app.key') . 'tripay'));

        Livewire::actingAs($user)
            ->test(PaymentGatewayIndex::class)
            ->call('setActiveTab', 'tripay')
            ->assertSee('Callback / Webhook URL')
            ->assertSee($expectedUrl);
    }

    public function test_tripay_connection_check_uses_payment_channel_endpoint_and_reports_active_channels(): void
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(
            ['name' => 'administrator'],
            ['display_name' => 'Administrator', 'description' => 'Administrator Role']
        );
        $user->roles()->attach($role);

        \Illuminate\Support\Facades\Http::fake([
            'https://tripay.co.id/api-sandbox/merchant/payment-channel' => \Illuminate\Support\Facades\Http::response([
                'success' => true,
                'message' => 'Success',
                'data' => [
                    ['code' => 'QRIS', 'name' => 'QRIS', 'active' => true],
                    ['code' => 'BRIVA', 'name' => 'BRI VA', 'active' => true],
                    ['code' => 'ALFAMART', 'name' => 'Alfamart', 'active' => false],
                ],
            ], 200),
        ]);

        Livewire::actingAs($user)
            ->test(PaymentGatewayIndex::class)
            ->call('setActiveTab', 'tripay')
            ->set('tripay.environment', 'sandbox')
            ->set('tripay.merchant_code', 'T42476')
            ->set('tripay.api_key_sandbox', 'DEV-TEST-KEY')
            ->set('tripay.private_key', '')
            ->call('testTripayBalance')
            ->assertSee('Koneksi Tripay OK (Mode: SANDBOX)')
            ->assertSee('2 channel aktif dari 3 channel')
            ->assertSee('Private Key masih kosong');
    }
}
