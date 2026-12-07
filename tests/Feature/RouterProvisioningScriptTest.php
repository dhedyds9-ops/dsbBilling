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
    }
}
