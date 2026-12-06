<?php

namespace Tests\Unit;

use App\Console\Commands\GenieAcsSetupDefault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GenieAcsSetupDefaultTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'genieacs.base_url' => 'http://genieacs-nbi.test:7557',
            'genieacs.username' => 'admin',
            'genieacs.password' => 'secret',
            'genieacs.cpe_defaults.periodic_inform_interval_seconds' => 180,
        ]);
    }

    public function test_setup_default_pushes_all_merged_virtual_parameters_provisions_and_presets(): void
    {
        Http::fake([
            'http://genieacs-nbi.test:7557/*' => Http::response([], 200),
        ]);

        $this->artisan('genieacs:setup-default')
            ->assertExitCode(0);

        $expectedVps = [
            'RXPower',
            'TXPower',
            'pppoeUsername',
            'pppoeUsername2',
            'pppoePassword',
            'pppoeMac',
            'pppoeIP',
            'IPTR069',
            'PonMac',
            'WlanPassword',
            'superAdmin',
            'superPassword',
            'userAdmin',
            'userPassword',
            'gponSN',
            'getSerialNumber',
            'getponmode',
            'activedevices',
            'cpuUsage',
            'ramUsage',
            'cpuTemperature',
            'gettemp',
            'deviceUptime',
            'getdeviceuptime',
            'getpppuptime',
        ];

        foreach ($expectedVps as $vp) {
            Http::assertSent(fn (Request $req) => $req->method() === 'PUT'
                && $req->url() === "http://genieacs-nbi.test:7557/virtual_parameters/{$vp}");
        }

        foreach (['bootstrap', 'default', 'dsBilling_Inform'] as $provision) {
            Http::assertSent(fn (Request $req) => $req->method() === 'PUT'
                && $req->url() === "http://genieacs-nbi.test:7557/provisions/{$provision}");
        }

        foreach (['bootstrap', 'default', 'dsBilling_Inform_Preset'] as $preset) {
            Http::assertSent(fn (Request $req) => $req->method() === 'PUT'
                && $req->url() === "http://genieacs-nbi.test:7557/presets/{$preset}");
        }

        // Default preset must encode events as an empty JSON object {}, not []
        Http::assertSent(function (Request $req) {
            if ($req->url() !== 'http://genieacs-nbi.test:7557/presets/default') {
                return false;
            }
            return str_contains($req->body(), '"events":{}');
        });

        // Without --with-remote-wan, default provision omits remote WAN ACL mutations
        Http::assertSent(function (Request $req) {
            if ($req->url() !== 'http://genieacs-nbi.test:7557/provisions/default') {
                return false;
            }
            return !str_contains($req->body(), 'REMOTEACCEnable')
                && !str_contains($req->body(), 'TELNETWanEnable');
        });

        // dsBilling_Inform reflects configured periodic inform interval
        Http::assertSent(function (Request $req) {
            if ($req->url() !== 'http://genieacs-nbi.test:7557/provisions/dsBilling_Inform') {
                return false;
            }
            return str_contains($req->body(), '{value: 180}');
        });
    }

    public function test_with_remote_wan_option_includes_remote_acl_rules_in_default_provision(): void
    {
        Http::fake([
            'http://genieacs-nbi.test:7557/*' => Http::response([], 200),
        ]);

        $this->artisan('genieacs:setup-default --with-remote-wan')
            ->assertExitCode(0);

        Http::assertSent(function (Request $req) {
            if ($req->url() !== 'http://genieacs-nbi.test:7557/provisions/default') {
                return false;
            }
            return str_contains($req->body(), 'REMOTEACCEnable')
                && str_contains($req->body(), 'SSHWanEnable')
                && str_contains($req->body(), 'IPV4ServiceControl');
        });
    }

    public function test_super_admin_targets_username_paths_and_super_password_targets_password_paths(): void
    {
        $command = new GenieAcsSetupDefault();
        $vps = $command->virtualParameters();

        $this->assertCount(25, $vps);

        $this->assertStringContainsString('WebSuperUsername', $vps['superAdmin']);
        $this->assertStringContainsString('AdminName', $vps['superAdmin']);
        $this->assertStringNotContainsString('AdminPassword', $vps['superAdmin']);
        $this->assertStringNotContainsString('WebSuperPassword', $vps['superAdmin']);

        $this->assertStringContainsString('WebSuperPassword', $vps['superPassword']);
        $this->assertStringContainsString('AdminPassword', $vps['superPassword']);
    }

    public function test_setup_default_returns_failure_exit_code_when_nbi_request_fails(): void
    {
        Http::fake([
            'http://genieacs-nbi.test:7557/*' => Http::response(['error' => 'NBI down'], 500),
        ]);

        $this->artisan('genieacs:setup-default')
            ->assertExitCode(1);
    }
}
