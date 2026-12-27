<?php

namespace Tests\Feature;

use App\Models\ISP\Router;
use App\Models\Provisioning\NetworkProfile;
use App\Models\User;
use App\Services\Provisioning\RouterProvisioningScriptGenerator;
use App\Services\Provisioning\RouterProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RouterProvisioningScriptTest extends TestCase
{
    use RefreshDatabase;

    private function createRouter(array $overrides = []): Router
    {
        return Router::create(array_merge([
            'uuid' => (string) Str::uuid(),
            'code' => 'RTR-TEST-01',
            'name' => 'CoreRouter01',
            'ip_address' => '10.10.10.1',
            'api_port' => 8728,
            'username' => 'api.dsb.corerouter01',
            'password' => 'SecretApiPass123!',
            'status' => 'active',
            'routeros_version' => 'v7',
        ], $overrides));
    }

    public function test_generator_produces_safe_v7_script_with_custom_uplink_and_non_destructive_profiles(): void
    {
        config(['app.url' => 'https://mstore.mstore.id']);
        config(['radius.secret' => 'RadiusSecretProd123!']);

        $router = $this->createRouter();

        NetworkProfile::create([
            'router_id' => $router->id,
            'name' => 'VLAN PPPoE 100',
            'vlan_id' => 100,
            'type' => 'pppoe',
        ]);

        $generator = app(RouterProvisioningScriptGenerator::class);
        $script = $generator->generateScript($router, 'sfp-sfpplus1', ['version' => 'v7']);

        // Safe cleanup scoped strictly to managed-by=dsbilling router rules (never delete OLT rules)
        $this->assertStringContainsString('/ip firewall filter remove [find comment~"managed-by=dsbilling" && !(comment~"OLT")]', $script);
        $this->assertStringContainsString('/ip firewall nat remove [find comment~"managed-by=dsbilling" && !(comment~"OLT")]', $script);
        $this->assertStringNotContainsString('remove [find comment~"dsBilling"]', $script);

        // Non-destructive PPP & Hotspot profile handling
        $this->assertStringContainsString('/ppp profile add name="dsb-pppoe"', $script);
        $this->assertStringNotContainsString('/ppp profile set [find name=default]', $script);
        $this->assertStringNotContainsString('login-by=http-pap', $script);

        // Custom uplink interface applied to VLAN & external proxy blocker
        $this->assertStringContainsString('interface="sfp-sfpplus1"', $script);
        $this->assertStringContainsString('chain=input action=drop protocol=tcp dst-port=8080 in-interface="sfp-sfpplus1"', $script);

        // Full HTTPS redirect target for RouterOS v7
        $this->assertStringContainsString('action=redirect action-data="https://mstore.mstore.id/bayar-tagihan"', $script);

        // Distinct DNS comments & RouterOS v7 destination=0 move syntax
        $this->assertStringContainsString('Allow Isolir DNS UDP', $script);
        $this->assertStringContainsString('Allow Isolir DNS TCP', $script);
        $this->assertStringContainsString('/ip firewall filter move [find comment="managed-by=dsbilling: Allow Isolir Whitelist"] destination=0', $script);
    }

    public function test_generator_supports_v6_syntax_and_vpn_tunnel_creation(): void
    {
        config(['app.url' => 'https://winets.mstore.id']);
        config(['radius.secret' => 'RadiusSecretProd123!']);

        $router = $this->createRouter(['name' => 'MikroTikCabang']);
        $generator = app(RouterProvisioningScriptGenerator::class);

        $script = $generator->generateScript($router, 'ether1', [
            'version' => 'v6',
            'connection_mode' => 'vpn',
            'host' => '157.20.128.10',
        ]);

        $this->assertStringContainsString('/interface pptp-client add name="dsb-vpn-tunnel" connect-to="157.20.128.10"', $script);
        $this->assertStringContainsString('/radius add address=10.200.0.1', $script);
        $this->assertStringContainsString('action=deny redirect-to="https://winets.mstore.id/bayar-tagihan"', $script);
    }

    public function test_one_line_fetch_command_uses_double_quotes_and_cert_flag_for_https(): void
    {
        $httpsCmd = RouterProvisioningScriptGenerator::buildOneLineFetchCommand(
            'https://mstore.mstore.id/api/v1/provision/router',
            'tok123',
            'sfp-sfpplus1'
        );

        $this->assertStringContainsString('url="https://mstore.mstore.id/api/v1/provision/router?uplink=sfp-sfpplus1"', $httpsCmd);
        $this->assertStringContainsString('check-certificate=no', $httpsCmd);
        $this->assertStringContainsString('http-header-field="Authorization: Bearer tok123"', $httpsCmd);
        $this->assertStringNotContainsString("'", $httpsCmd);

        $httpCmd = RouterProvisioningScriptGenerator::buildOneLineFetchCommand(
            'http://192.168.1.10/api/v1/provision/router',
            'tok123'
        );
        $this->assertStringNotContainsString('check-certificate=no', $httpCmd);
    }

    public function test_bootstrap_endpoint_preserves_http_status_codes_and_serves_script_once(): void
    {
        config(['radius.secret' => 'RadiusSecretProd123!']);

        $user = User::factory()->create();
        $router = $this->createRouter();
        $service = app(RouterProvisioningService::class);

        $modalData = $service->prepareProvisioningModalData(
            $router,
            $user->id,
            'https://mstore.mstore.id/api/v1/provision/router',
            'ether2'
        );

        $this->assertNotEmpty($modalData['token']);
        $this->assertStringContainsString('interface="ether2"', $modalData['raw_script']);
        $this->assertStringContainsString($modalData['token'], $modalData['one_liner']);

        // 1. Invalid token -> 404
        $this->get('/api/v1/provision/router?token=invalid-token')->assertStatus(404);

        // 2. First valid bootstrap -> 200 text/plain
        $ok = $this->withHeaders([
            'Authorization' => 'Bearer ' . $modalData['token'],
        ])->get('/api/v1/provision/router?uplink=ether2');
        $ok->assertStatus(200);
        $this->assertStringContainsString('interface="ether2"', $ok->getContent());

        // 3. Reuse single-use token -> 403
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $modalData['token'],
        ])->get('/api/v1/provision/router')->assertStatus(403);
    }

    public function test_v7_script_avoids_invalid_policy_names_inline_v6_proxy_syntax_and_unescaped_special_chars(): void
    {
        config(['app.url' => 'https://winets.dsbill.web.id']);
        config(['radius.secret' => 'Sec$ret"123\\']);

        $router = $this->createRouter([
            'name' => 'PC_Dedy',
            'password' => 'Pass$word"123',
            'routeros_version' => 'v7',
        ]);

        $script = app(RouterProvisioningScriptGenerator::class)->generateScript($router, 'ether1', ['version' => 'v7']);

        // RouterOS v7 removed !dude policy and auto-denies unlisted policies
        $this->assertStringContainsString('/user group add name=dsb-api policy=api,read,write,policy,test comment="managed-by=dsbilling"', $script);
        $this->assertStringNotContainsString('!dude', $script);
        $this->assertStringNotContainsString('!romon', $script);

        // v7 proxy rule must not embed v6 redirect-to= inside on-error (parser error at column 201)
        $this->assertStringContainsString('action=redirect action-data="https://winets.dsbill.web.id/bayar-tagihan"', $script);
        $this->assertStringNotContainsString('redirect-to=', $script);

        // Escaped special characters inside RouterOS double-quoted strings
        $this->assertStringContainsString('secret="Sec\$ret\\"123\\\\"', $script);
        $this->assertStringContainsString('password="Pass\$word\\"123"', $script);
    }

    public function test_generator_supports_openvpn_vpn_mode_src_address_and_dedicated_api_user(): void
    {
        config(['app.url' => 'https://winets.dsbill.web.id']);
        config(['radius.secret' => 'RadiusSecretProd123!']);

        $router = $this->createRouter([
            'name' => 'PC_Dedy',
            'ip_address' => '10.200.0.6',
            'username' => 'ds',
            'password' => '271015@#$Ds',
            'routeros_version' => 'v7',
        ]);

        $script = app(RouterProvisioningScriptGenerator::class)->generateScript($router, 'ether1', [
            'version' => 'v7',
            'connection_mode' => 'vpn',
            'vpn_protocol' => 'openvpn',
            'vpn_ip' => '10.200.0.6',
            'host' => '191.222.35.120',
            'create_new_api_user' => true,
        ]);

        // OpenVPN client script + private RADIUS 10.200.0.1 with src-address=10.200.0.6
        $this->assertStringContainsString('/interface ovpn-client add name="dsb-vpn-tunnel" connect-to="191.222.35.120" port=1194 protocol=tcp mode=ip', $script);
        $this->assertStringContainsString('/radius add address=10.200.0.1 src-address=10.200.0.6', $script);

        // Dedicated API credentials generated instead of overwriting personal admin user 'ds'
        $this->assertStringContainsString('/user add name="api.dsb.pcdedy"', $script);
        $this->assertStringNotContainsString('/user add name="ds"', $script);
        $this->assertStringStartsWith('api.dsb.', $router->fresh()->username);
    }

    public function test_provisioning_service_auto_detects_vpn_and_passes_mode_in_one_liner(): void
    {
        config(['app.url' => 'https://winets.dsbill.web.id']);
        config(['radius.secret' => 'RadiusSecretProd123!']);

        $user = User::factory()->create();
        $router = $this->createRouter([
            'name' => 'ROUTER_CCR',
            'ip_address' => '10.200.0.6',
            'routeros_version' => 'v7',
        ]);

        $service = app(RouterProvisioningService::class);
        $modalData = $service->prepareProvisioningModalData(
            $router,
            $user->id,
            'https://winets.dsbill.web.id/api/v1/provision/router',
            'ether1'
        );

        $this->assertStringContainsString('mode=vpn', $modalData['one_liner']);
        $this->assertStringContainsString('vpn_protocol=openvpn', $modalData['one_liner']);
        $this->assertStringContainsString('/interface ovpn-client add', $modalData['raw_script']);
        $this->assertStringContainsString('address=10.200.0.1 src-address=10.200.0.6', $modalData['raw_script']);

        $res = $this->withHeaders([
            'Authorization' => 'Bearer ' . $modalData['token'],
        ])->get('/api/v1/provision/router?uplink=ether1&mode=vpn&vpn_protocol=openvpn&version=v7');

        $res->assertStatus(200);
        $this->assertStringContainsString('/radius add address=10.200.0.1', $res->getContent());
        $this->assertStringContainsString('/ip service set winbox port=8291', $res->getContent());
        $this->assertStringContainsString('/api/v1/provision/router/callback', $res->getContent());
    }

    public function test_auto_vpn_router_create_saves_without_manual_ip_allocates_unique_vpn_ip_and_opens_script_modal(): void
    {
        config(['app.url' => 'https://winets.dsbill.web.id']);
        config(['radius.secret' => 'RadiusSecretProd123!']);

        $this->seed(\Database\Seeders\PermissionSeeder::class);
        $role = \App\Models\Role::firstOrCreate(['name' => 'administrator'], ['display_name' => 'Administrator']);
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->attach($role->id);

        // First Auto-VPN router: only Name + WinBox port, NO manual IP required
        $component1 = \Livewire\Livewire::actingAs($user)
            ->test(\App\Livewire\Isp\Router\Create::class)
            ->set('onboardingMode', 'auto_vpn')
            ->set('vpnProtocol', 'openvpn')
            ->set('name', 'Router Cabang A')
            ->set('winbox_port', 8292)
            ->call('save');

        $router1 = Router::where('name', 'Router Cabang A')->firstOrFail();
        $this->assertSame('auto_vpn', $router1->connection_mode);
        $this->assertSame('10.200.0.10', $router1->vpn_ip);
        $this->assertSame('10.200.0.10', $router1->ip_address);
        $this->assertSame(8292, $router1->winbox_port);
        $this->assertNotEmpty($router1->vpn_username);
        $this->assertNotEmpty($router1->vpn_password);
        $component1->assertRedirect(route('isp.routers.index', ['provision' => $router1->id]));

        // Second Auto-VPN router gets next sequential unique VPN IP (10.200.0.11)
        \Livewire\Livewire::actingAs($user)
            ->test(\App\Livewire\Isp\Router\Create::class)
            ->set('onboardingMode', 'auto_vpn')
            ->set('name', 'Router Cabang B')
            ->call('save');

        $router2 = Router::where('name', 'Router Cabang B')->firstOrFail();
        $this->assertSame('10.200.0.11', $router2->vpn_ip);

        // Navigating to Isp\Router\Index with ?provision= automatically opens provisioning modal with script & one-liner
        $this->actingAs($user);
        \Livewire\Livewire::withQueryParams(['provision' => $router1->id])
            ->test(\App\Livewire\Isp\Router\Index::class)
            ->assertSet('showProvisioningModal', true)
            ->assertSee('Skrip Auto Config MikroTik (Router Cabang A)')
            ->assertSee('mode=vpn')
            ->set('modalTab', 'manual')
            ->assertSee('/ip service set winbox port=8292');
    }

    public function test_provisioning_callback_endpoint_verifies_hmac_and_updates_router_telemetry_and_radius_nas(): void
    {
        config(['app.url' => 'https://winets.dsbill.web.id']);
        config(['radius.secret' => 'RadiusSecretProd123!']);

        $router = $this->createRouter([
            'name' => 'CallbackRouter',
            'ip_address' => '10.200.0.10',
            'vpn_ip' => '10.200.0.10',
            'connection_mode' => 'auto_vpn',
            'model' => null,
            'routeros_version' => null,
        ]);

        $provSvc = app(RouterProvisioningService::class);
        $sig = $provSvc->generateCallbackSignature($router);

        // 1. Invalid signature rejected with 403
        $this->getJson("/api/v1/provision/router/callback?router={$router->id}&sig=bad-signature")
            ->assertStatus(403);

        // 2. Valid signature updates version, model, hostname, last_seen_at, provisioned_at & RadiusNas
        $resp = $this->withServerVariables(['REMOTE_ADDR' => '10.200.0.15'])
            ->getJson("/api/v1/provision/router/callback?router={$router->id}&sig={$sig}&ros=7.16.2&board=RB4011iGS%2B&identity=MikroTik-CabangA");

        $resp->assertStatus(200)->assertJson([
            'success' => true,
            'router_id' => $router->id,
            'ip_address' => '10.200.0.15',
            'routeros_version' => 'v7',
        ]);

        $fresh = $router->fresh();
        $this->assertSame('10.200.0.15', $fresh->vpn_ip);
        $this->assertSame('10.200.0.15', $fresh->ip_address);
        $this->assertSame('v7', $fresh->routeros_version);
        $this->assertSame('RB4011iGS+', $fresh->model);
        $this->assertSame('MikroTik-CabangA', $fresh->hostname);
        $this->assertNotNull($fresh->last_seen_at);
        $this->assertNotNull($fresh->provisioned_at);

        $this->assertDatabaseHas('radius_nas', [
            'nas_ip_address' => '10.200.0.15',
            'nas_name' => 'CallbackRouter',
        ]);
    }

    public function test_generator_supports_l2tp_failover_same_or_separate_vps_with_anti_flapping_scheduler(): void
    {
        config(['app.url' => 'https://winets.dsbill.web.id']);
        config(['radius.secret' => 'RadiusSecretProd123!']);

        $router = $this->createRouter([
            'name' => 'RouterFailover',
            'ip_address' => '10.200.0.20',
            'vpn_ip' => '10.200.0.20',
            'vpn_username' => 'rtr-failover',
            'vpn_password' => 'VpnPass123!',
            'routeros_version' => 'v7',
        ]);

        $generator = app(RouterProvisioningScriptGenerator::class);

        // 1. Same VPS (fallback_vpn_host omitted)
        $sameVps = $generator->generateScript($router, 'ether1', [
            'version' => 'v7',
            'connection_mode' => 'vpn',
            'vpn_protocol' => 'openvpn',
            'vpn_ip' => '10.200.0.20',
            'host' => '191.222.35.120',
            'enable_vpn_failover' => true,
        ]);

        $this->assertStringContainsString('/interface ovpn-client add name="dsb-vpn-tunnel" connect-to="191.222.35.120"', $sameVps);
        $this->assertStringContainsString('/interface l2tp-client add name="dsb-vpn-backup" connect-to="191.222.35.120" user="rtr-failover" password="VpnPass123!" allow=mschap2 disabled=yes', $sameVps);
        $this->assertStringNotContainsString('use-ipsec=yes', $sameVps);
        $this->assertStringContainsString('/system scheduler add name="dsb-vpn-failover" interval=30s policy=read,write,test', $sameVps);
        $this->assertStringContainsString('src-address=10.200.0.20', $sameVps);
        $this->assertStringContainsString('dsbVpnFailCount >= 3', $sameVps);

        // 2. Separate backup VPS + IPsec secret
        $separateVps = $generator->generateScript($router, 'ether1', [
            'version' => 'v7',
            'connection_mode' => 'vpn',
            'vpn_protocol' => 'openvpn',
            'vpn_ip' => '10.200.0.20',
            'host' => '191.222.35.120',
            'enable_vpn_failover' => true,
            'fallback_vpn_host' => 'vpn2.dsbill.web.id',
            'fallback_vpn_ipsec_secret' => 'Ipsec$Key"1',
        ]);

        $this->assertStringContainsString('/interface l2tp-client add name="dsb-vpn-backup" connect-to="vpn2.dsbill.web.id" user="rtr-failover" password="VpnPass123!" use-ipsec=yes ipsec-secret="Ipsec\\$Key\\"1" allow=mschap2 disabled=yes', $separateVps);

        // 3. One-liner includes failover params
        $oneLiner = RouterProvisioningScriptGenerator::buildOneLineFetchCommand(
            'https://winets.dsbill.web.id/api/v1/provision/router',
            'tok123',
            'ether1',
            [
                'connection_mode' => 'vpn',
                'vpn_protocol' => 'openvpn',
                'enable_vpn_failover' => true,
                'fallback_vpn_host' => 'vpn2.dsbill.web.id',
            ]
        );
        $this->assertStringContainsString('vpn_failover=1', $oneLiner);
        $this->assertStringContainsString('fallback_host=vpn2.dsbill.web.id', $oneLiner);
    }
}
