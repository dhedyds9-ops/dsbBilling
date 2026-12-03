<?php

namespace Tests\Feature;

use App\Jobs\Notifications\SendWaMessageJob;
use App\Models\CRM\Customer;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\Router;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\Integration\WaMessageHistory;
use App\Models\Role;
use App\Models\User;
use App\Services\CustomerPortal\CustomerCredentialService;
use App\Services\ISP\PPPoEService;
use App\Services\Provisioning\ProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class CustomerPortalFixesAndPasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'customer'], ['display_name' => 'Pelanggan', 'guard_name' => 'web']);
    }

    protected function tearDown(): void
    {
        try {
            Mockery::close();
        } finally {
            parent::tearDown();
        }
    }

    public function test_generate_password_creates_random_alphanumeric_never_123456(): void
    {
        $passwords = [];
        for ($i = 0; $i < 20; $i++) {
            $pass = CustomerCredentialService::generatePassword();
            $this->assertGreaterThanOrEqual(8, strlen($pass));
            $this->assertMatchesRegularExpression('/[a-zA-Z]/', $pass);
            $this->assertMatchesRegularExpression('/[0-9]/', $pass);
            $this->assertNotEquals('123456', $pass);
            $passwords[] = $pass;
        }

        $this->assertGreaterThan(1, count(array_unique($passwords)));
    }

    public function test_prospect_customer_creation_generates_random_password_and_sends_whatsapp(): void
    {
        Bus::fake([SendWaMessageJob::class]);

        $customer = Customer::create([
            'code' => 'CUST-WA-001',
            'name' => 'Budi Santoso',
            'phone' => '081299988877',
            'status' => 'active',
        ]);

        $res = app(CustomerCredentialService::class)->provisionAndNotify($customer, [
            'package_name' => 'Belum dipilih (Calon Pelanggan)',
            'portal_only' => true,
        ], sync: false);

        $this->assertTrue($res['created']);
        $this->assertTrue($res['wa_dispatched']);
        $this->assertNotNull($res['plain_password']);
        $this->assertNotEquals('123456', $res['plain_password']);
        $this->assertMatchesRegularExpression('/[a-zA-Z]/', $res['plain_password']);
        $this->assertMatchesRegularExpression('/[0-9]/', $res['plain_password']);

        $user = $res['user']->fresh();
        $this->assertTrue(Hash::check($res['plain_password'], $user->password));
        $this->assertFalse(Hash::check('123456', $user->password));
        $this->assertEquals($user->id, $customer->fresh()->user_id);

        $history = WaMessageHistory::latest('id')->first();
        $this->assertNotNull($history);
        $this->assertEquals('6281299988877', $history->recipient_number);
        $this->assertStringContainsString($res['plain_password'], $history->message);
        $this->assertStringContainsString('CUST-WA-001', $history->message);

        Bus::assertDispatched(SendWaMessageJob::class);
    }

    public function test_provisioning_pppoe_generates_random_password_and_sends_to_whatsapp(): void
    {
        Bus::fake([SendWaMessageJob::class]);

        $admin = User::factory()->create();
        $mockPppoe = Mockery::mock(PPPoEService::class);
        $mockUser = new PPPoEUser(['username' => 'siti_net', 'status' => 'active']);
        $mockUser->id = 77;
        $mockPppoe->shouldReceive('createPPPoEUser')->once()->andReturn($mockUser);
        $mockPppoe->shouldReceive('activatePPPoEUser')->with(77, Mockery::any(), Mockery::any())->once()->andReturn($mockUser);
        $this->app->instance(PPPoEService::class, $mockPppoe);

        $router = Router::create([
            'code' => 'RTR-WA',
            'name' => 'Router WA',
            'ip_address' => '10.10.0.1',
            'username' => 'admin',
            'password' => 'admin',
            'status' => 'active',
        ]);
        $profileType = ServiceProfileType::firstOrCreate(['code' => 'PPPOE'], ['name' => 'PPPoE', 'status' => 'active']);
        $profile = ServiceProfile::create([
            'service_profile_type_id' => $profileType->id,
            'code' => 'PKG-20M',
            'name' => 'Paket 20 Mbps',
            'service_type' => 'pppoe',
            'price' => 200000,
            'base_price' => 200000,
            'billing_cycle' => 'monthly',
            'is_active' => true,
        ]);

        $result = app(ProvisioningService::class)->activatePPPoEService([
            'name' => 'Siti Aminah',
            'phone' => '081355566677',
            'address' => 'Jl. Merdeka 10',
            'username' => 'siti_net',
            'password' => 'pppoesecret',
            'service_profile_id' => $profile->id,
            'router_id' => $router->id,
            'status' => 'active',
        ], $admin->id);

        $customer = $result['customer']->fresh();
        $portalUser = User::find($customer->user_id);
        $this->assertNotNull($portalUser);
        $this->assertFalse(Hash::check('123456', $portalUser->password));

        $history = WaMessageHistory::where('recipient_number', '6281355566677')->latest('id')->first();
        $this->assertNotNull($history);
        $this->assertStringNotContainsString('123456', $history->message);
        $this->assertStringContainsString('Paket 20 Mbps', $history->message);

        // Extract sent password and verify it actually matches the hashed password in users table
        preg_match('/Password\s*:\s*\*([A-Za-z0-9]+)\*/', $history->message, $m);
        $this->assertNotEmpty($m[1] ?? null);
        $this->assertTrue(Hash::check($m[1], $portalUser->password));
    }

    public function test_123456_login_backdoor_is_disabled_for_api_and_web(): void
    {
        $customer = Customer::create([
            'code' => 'CUST-SEC-01',
            'name' => 'Ahmad',
            'phone' => '081277788899',
            'status' => 'active',
        ]);
        $res = app(CustomerCredentialService::class)->provisionAndNotify($customer, [], sync: false);
        $user = $res['user'];

        // Attempting API login with '123456' when password_changed_at is null must fail
        $this->postJson('/api/customer/auth/login', [
            'login' => 'CUST-SEC-01',
            'password' => '123456',
        ])->assertStatus(401);

        // Logging in with the generated alphanumeric password must succeed
        $ok = $this->postJson('/api/customer/auth/login', [
            'login' => 'CUST-SEC-01',
            'password' => $res['plain_password'],
        ]);
        $ok->assertOk()->assertJsonPath('success', true);

        // Dashboard warning_password_change must be false for randomly generated password
        Sanctum::actingAs($user, ['customer']);
        $this->getJson('/api/customer/dashboard')
            ->assertOk()
            ->assertJsonPath('data.warning_password_change', false);
    }

    public function test_customer_logout_alias_and_tickets_contract_and_plans_and_speedtest_work(): void
    {
        $user = User::factory()->create(['is_active' => true, 'customer_code' => 'CUST-CONTRACT']);
        $role = Role::where('name', 'customer')->first();
        $user->roles()->attach($role->id);
        $customer = Customer::create([
            'user_id' => $user->id,
            'code' => 'CUST-CONTRACT',
            'name' => 'Contract Tester',
            'phone' => '081211122233',
            'status' => 'active',
        ]);

        Sanctum::actingAs($user, ['customer']);

        // 1. Android createTicket payload (subject + normal priority, no category)
        $createRes = $this->postJson('/api/customer/tickets', [
            'subject' => 'Lampu LOS Merah',
            'description' => 'Modem berkedip merah sejak pagi',
            'priority' => 'normal',
        ]);
        $createRes->assertStatus(201)->assertJsonPath('success', true);

        // 2. Tickets list returns subject & ticket_number
        $listRes = $this->getJson('/api/customer/tickets');
        $listRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.subject', 'Lampu LOS Merah')
            ->assertJsonPath('data.0.priority', 'medium');
        $this->assertNotEmpty($listRes->json('data.0.ticket_number'));

        // 3. Plans fallback query with category=pppoe does not fail with SQL placeholder error
        $plansRes = $this->getJson('/api/customer/plans?category=pppoe');
        $plansRes->assertOk()->assertJsonPath('success', true);

        // 4. Speedtest config returns working public routes (/speedtest/ping & /speedtest/download)
        $stRes = $this->getJson('/api/customer/speedtest/config');
        $stRes->assertOk();
        $this->assertStringEndsWith('/speedtest/ping', (string) $stRes->json('data.ping_url'));
        $this->assertStringEndsWith('/speedtest/download', (string) $stRes->json('data.download_url'));
        $this->assertStringNotContainsString('/api/customer/speedtest/', (string) $stRes->json('data.ping_url'));

        // 5. POST /api/customer/logout alias succeeds with bearer token
        $token = $user->createToken('test-device', ['customer'])->plainTextToken;
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/customer/logout')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_portal_password_persists_across_pppoe_edit_and_login_prefers_linked_customer_user(): void
    {
        Bus::fake([SendWaMessageJob::class]);

        // Simulate stale/duplicate user holding customer_code while linked user holds updated password via customer.user_id
        $customerRole = Role::where('name', 'customer')->first();
        $staleUser = User::factory()->create([
            'username' => 'stale-account',
            'customer_code' => '2026110401',
            'password' => Hash::make('OldStalePass'),
            'is_active' => true,
        ]);
        $staleUser->roles()->attach($customerRole->id);

        $linkedUser = User::factory()->create([
            'username' => '2026110401',
            'customer_code' => 'CUST-LINKED',
            'password' => Hash::make('InitialPass1'),
            'is_active' => true,
        ]);
        $linkedUser->roles()->attach($customerRole->id);

        $customer = Customer::create([
            'user_id' => $linkedUser->id,
            'code' => '2026110401',
            'name' => 'Budi Santoso',
            'phone' => '081233344455',
            'status' => 'active',
        ]);

        $type = ServiceProfileType::firstOrCreate(['code' => 'PPPOE'], ['name' => 'PPPoE', 'status' => 'active']);
        $profile = ServiceProfile::create([
            'service_profile_type_id' => $type->id,
            'code' => 'PKG-30M',
            'name' => 'Paket 30 Mbps',
            'service_type' => 'pppoe',
            'price' => 200000,
            'base_price' => 200000,
            'billing_cycle' => 'monthly',
            'is_active' => true,
        ]);

        $cs = \App\Models\Customer\CustomerService::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'customer_id' => $customer->id,
            'service_profile_id' => $profile->id,
            'username' => 'budi-pppoe',
            'password' => 'secretpppoe',
            'status' => 'active',
        ]);

        $pppoeUser = PPPoEUser::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'customer_service_id' => $cs->id,
            'service_profile_id' => $profile->id,
            'username' => 'budi-pppoe',
            'password' => 'secretpppoe',
            'status' => 'active',
        ]);

        $admin = User::factory()->create(['is_active' => true]);
        $this->actingAs($admin);

        // Save new portal password in PPPoE Edit -> must persist & survive re-opening Edit
        \Livewire\Livewire::test(\App\Livewire\Isp\PPPoEUser\Edit::class, ['id' => $pppoeUser->id])
            ->set('portal_password', 'yc8M3y7T')
            ->call('save')
            ->assertRedirect(route('isp.pppoe-users.index'));

        \Livewire\Livewire::test(\App\Livewire\Isp\PPPoEUser\Edit::class, ['id' => $pppoeUser->id])
            ->assertSet('portal_username', '2026110401')
            ->assertSet('portal_password', 'yc8M3y7T');

        // API login with customer ID must authenticate linkedUser (not staleUser)
        $this->postJson('/api/customer/auth/login', [
            'login' => '2026110401',
            'password' => 'yc8M3y7T',
        ])->assertOk()->assertJsonPath('success', true);

        // Quick action modal actions on PPPoE Index must update, persist, and dispatch events
        \Livewire\Livewire::test(\App\Livewire\Isp\PPPoEUser\Index::class)
            ->call('saveQuickPortalPassword', $pppoeUser->id, 'QuickPpp99')
            ->assertDispatched('portal-password-updated', id: $pppoeUser->id, portal_username: '2026110401', portal_password: 'QuickPpp99')
            ->call('openQuickManualWhatsapp', $pppoeUser->id, 'QuickPpp99')
            ->assertDispatched('open-wa-url');

        $this->postJson('/api/customer/auth/login', [
            'login' => 'budi-pppoe',
            'password' => 'QuickPpp99',
        ])->assertOk()->assertJsonPath('success', true);
    }

    public function test_hotspot_provisioning_edit_and_quick_modal_portal_password_parity(): void
    {
        Bus::fake([SendWaMessageJob::class]);

        $router = Router::create([
            'code' => 'RTR-HS',
            'name' => 'Core Hotspot',
            'ip_address' => '10.10.0.1',
            'username' => 'admin',
            'password' => 'secret',
            'status' => 'active',
        ]);

        $type = ServiceProfileType::firstOrCreate(['code' => 'HOTSPOT'], ['name' => 'Hotspot', 'status' => 'active']);

        $profile = ServiceProfile::create([
            'service_profile_type_id' => $type->id,
            'code' => 'HS-10M',
            'name' => 'Hotspot Rumah 10 Mbps',
            'service_type' => 'hotspot',
            'price' => 100000,
            'base_price' => 100000,
            'billing_cycle' => 'monthly',
            'is_active' => true,
        ]);

        $hotspotMock = Mockery::mock(\App\Services\ISP\HotspotService::class);
        $hotspotMock->shouldReceive('createHotspotUser')->andReturnUsing(function ($cs, $profileId, $routerId, $userId, $username, $password) use ($router) {
            return \App\Models\ISP\HotspotUser::create([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'customer_service_id' => $cs->id,
                'service_profile_id' => $profileId,
                'router_id' => $router->id,
                'username' => $username,
                'password' => $password,
                'status' => 'active',
            ]);
        });
        $hotspotMock->shouldReceive('activateHotspotUser')->andReturn(true);
        $this->app->instance(\App\Services\ISP\HotspotService::class, $hotspotMock);

        $admin = User::factory()->create(['is_active' => true]);

        $res = app(ProvisioningService::class)->activateHotspotService([
            'name' => 'Siti Hotspot',
            'phone' => '081399900011',
            'username' => 'siti-hs',
            'password' => 'hs12345',
            'portal_password' => 'HotPortal77',
            'send_whatsapp' => true,
            'service_profile_id' => $profile->id,
            'router_id' => $router->id,
        ], $admin->id);

        $this->assertSame('HotPortal77', $res['portal_password']);
        $hotspotUser = $res['hotspot_user'];
        $customer = $res['customer'];
        $portalUser = User::find($customer->user_id);

        $this->assertNotNull($portalUser);
        $this->assertSame('HotPortal77', CustomerCredentialService::getPlainPortalPassword($portalUser, $customer, $res['customer_service']));

        // Fallback works even if user column is null (simulated un-migrated state) using CustomerService attributes
        $portalUser->forceFill(['portal_password_encrypted' => null])->save();
        $this->assertSame(
            'HotPortal77',
            CustomerCredentialService::getPlainPortalPassword($portalUser->fresh(), $customer, $res['customer_service']->fresh())
        );

        // API Login works via hotspot username, customer code, and phone
        $this->postJson('/api/customer/auth/login', [
            'login' => 'siti-hs',
            'password' => 'HotPortal77',
        ])->assertOk()->assertJsonPath('success', true);

        // Livewire Hotspot Edit pre-fills persisted password & allows updating
        $this->actingAs($admin);
        \Livewire\Livewire::test(\App\Livewire\Isp\HotspotUser\Edit::class, ['id' => $hotspotUser->id])
            ->assertSet('portal_password', 'HotPortal77')
            ->set('portal_password', 'HotUpdated88')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('isp.hotspot-users.index'));

        \Livewire\Livewire::test(\App\Livewire\Isp\HotspotUser\Edit::class, ['id' => $hotspotUser->id])
            ->assertSet('portal_password', 'HotUpdated88');

        // Quick action modal on Hotspot Index works identically
        \Livewire\Livewire::test(\App\Livewire\Isp\HotspotUser\Index::class)
            ->call('generateAndSaveQuickPortalPassword', $hotspotUser->id)
            ->assertDispatched('portal-password-updated')
            ->call('saveQuickPortalPassword', $hotspotUser->id, 'HotQuick55')
            ->assertDispatched('portal-password-updated', id: $hotspotUser->id, portal_password: 'HotQuick55');

        $this->postJson('/api/customer/auth/login', [
            'login' => $customer->code,
            'password' => 'HotQuick55',
        ])->assertOk()->assertJsonPath('success', true);
    }
}
