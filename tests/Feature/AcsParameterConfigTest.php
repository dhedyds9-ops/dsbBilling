<?php

namespace Tests\Feature;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Livewire\ACS\Device\Show as DeviceShow;
use App\Livewire\ACS\ParameterConfig\Form as ParameterConfigForm;
use App\Livewire\ACS\ParameterConfig\Index as ParameterConfigIndex;
use App\Models\ACS\ACSDevice;
use App\Models\ACS\ConfigurationProfile;
use App\Models\ACS\DeviceTask;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\ACS\AcsParameterMapResolver;
use App\Services\ACS\AcsTelemetryParser;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AcsParameterConfigTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\PermissionSeeder::class);
        AcsParameterMapResolver::clearCache();
    }

    private function makeUserWithRole(string $roleName, array $attrs = []): User
    {
        $role = Role::firstOrCreate(['name' => $roleName], ['display_name' => ucfirst($roleName)]);
        $user = User::factory()->create(array_merge(['is_active' => true], $attrs));
        $user->roles()->attach($role);
        return $user;
    }

    private function makeDevice(array $attrs = []): ACSDevice
    {
        return ACSDevice::create(array_merge([
            'uuid' => '202BC1-F609-ZTEGC1234567',
            'serial_number' => 'ZTEGC1234567',
            'manufacturer' => 'ZTE',
            'model' => 'F609',
            'product_class' => 'F609',
            'status' => 'online',
        ], $attrs));
    }

    public function test_permission_seeder_registers_parameter_config_permissions(): void
    {
        $this->assertDatabaseHas('permissions', ['name' => UserPermission::AcsParameterConfigView->value]);
        $this->assertDatabaseHas('permissions', ['name' => UserPermission::AcsParameterConfigManage->value]);
    }

    public function test_rbac_route_parity_between_acs_and_noc_acs(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Administrator->value);
        $nocOp = $this->makeUserWithRole('noc', ['job_function' => 'NOC']);
        $kasir = $this->makeUserWithRole('kasir');

        $this->actingAs($admin)->get(route('acs.parameter-config.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('acs.parameter-config.create'))->assertStatus(200);

        // Non-privileged staff dialihkan oleh RoleMiddleware (302) atau ditolak (403) —
        // keduanya menandakan akses tidak diberikan.
        $this->assertTrue(in_array($this->actingAs($kasir)->get(route('acs.parameter-config.index'))->status(), [302, 403], true));
        $this->assertTrue(in_array($this->actingAs($kasir)->get(route('acs.parameter-config.create'))->status(), [302, 403], true));

        // NOC non-admin/non-manager cannot access settings, firmware, or parameter-config on noc.acs.*
        $this->assertTrue(in_array($this->actingAs($nocOp)->get(route('noc.acs.parameter-config.index'))->status(), [302, 403], true));
        $this->assertTrue(in_array($this->actingAs($nocOp)->get(route('noc.acs.settings'))->status(), [302, 403], true));
        $this->assertTrue(in_array($this->actingAs($nocOp)->get(route('noc.acs.firmware.index'))->status(), [302, 403], true));
    }

    public function test_device_show_write_actions_are_blocked_for_unauthorized_roles(): void
    {
        Http::fake(['*' => Http::response([], 200)]);
        $kasir = $this->makeUserWithRole('kasir');
        $tech = $this->makeUserWithRole('technician', ['job_function' => 'TECHNICIAN']);
        $device = $this->makeDevice();

        // Kasir cannot change WiFi
        Livewire::actingAs($kasir)
            ->test(DeviceShow::class, ['id' => $device->id])
            ->set('wifiEnabled', true)
            ->set('wifiSsid', 'TestWifi')
            ->set('wifiPassword', '12345678')
            ->set('wifiSecurity', 'WPA2')
            ->call('saveWifi')
            ->assertForbidden();

        // Technician cannot change SuperAdmin or Factory Reset
        Livewire::actingAs($tech)
            ->test(DeviceShow::class, ['id' => $device->id])
            ->set('superadminEditUser', 'admin')
            ->set('superadminEditPassword', 'secret123')
            ->call('saveSuperadmin')
            ->assertForbidden();

        Livewire::actingAs($tech)
            ->test(DeviceShow::class, ['id' => $device->id])
            ->call('factoryResetDevice')
            ->assertForbidden();
    }

    public function test_resolver_prioritizes_specific_active_db_profile_and_falls_back_when_inactive(): void
    {
        ConfigurationProfile::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Generic ZTE WiFi',
            'type' => 'wifi',
            'vendor' => 'ZTE',
            'model' => null,
            'status' => 'active',
            'config' => [
                'ssid' => ['path' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.{i}.X_GENERIC_SSID', 'xsd_type' => 'xsd:string', 'wlan_indexed' => true, 'writable' => true, 'sensitive' => false],
            ],
        ]);

        ConfigurationProfile::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'ZTE F609 Specific',
            'type' => 'wifi',
            'vendor' => 'ZTE',
            'model' => 'F609',
            'status' => 'active',
            'config' => [
                'ssid' => ['path' => 'Device.WiFi.SSID.{i}.SSID', 'xsd_type' => 'xsd:string', 'wlan_indexed' => true, 'writable' => true, 'sensitive' => false],
            ],
        ]);

        AcsParameterMapResolver::clearCache();

        $specific = AcsParameterMapResolver::resolvePath('wifi', 'ssid', 'ZTE', 'F609', 'F609', 2);
        $this->assertSame('Device.WiFi.SSID.2.SSID', $specific);

        // Deactivate all profiles -> falls back to config/acs_vendors.php
        ConfigurationProfile::query()->update(['status' => 'inactive']);
        AcsParameterMapResolver::clearCache();

        $fallback = AcsParameterMapResolver::resolvePath('wifi', 'ssid', 'ZTE', 'F609', 'F609', 1);
        $this->assertSame('InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID', $fallback);
    }

    public function test_driver_and_parser_use_db_parameter_config_and_populate_task_parameters(): void
    {
        ConfigurationProfile::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Custom WiFi F609',
            'type' => 'wifi',
            'vendor' => 'ZTE',
            'model' => 'F609',
            'status' => 'active',
            'config' => [
                'ssid' => ['path' => 'Device.WiFi.SSID.{i}.CustomSSID', 'xsd_type' => 'xsd:string', 'wlan_indexed' => true, 'writable' => true, 'sensitive' => false],
                'password' => ['path' => 'Device.WiFi.AccessPoint.{i}.CustomPass', 'xsd_type' => 'xsd:string', 'wlan_indexed' => true, 'writable' => true, 'sensitive' => true],
            ],
        ]);
        ConfigurationProfile::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Custom ONT F609',
            'type' => 'ont',
            'vendor' => 'ZTE',
            'model' => 'F609',
            'status' => 'active',
            'config' => [
                'rx_power' => ['path' => 'InternetGatewayDevice.Custom.Optical.RX', 'xsd_type' => 'xsd:string', 'wlan_indexed' => false, 'writable' => false, 'sensitive' => false],
                'superadmin_user' => ['path' => 'InternetGatewayDevice.Custom.AdminUser', 'xsd_type' => 'xsd:string', 'wlan_indexed' => false, 'writable' => true, 'sensitive' => false],
                'superadmin_pass' => ['path' => 'InternetGatewayDevice.Custom.AdminPass', 'xsd_type' => 'xsd:string', 'wlan_indexed' => false, 'writable' => true, 'sensitive' => true],
            ],
        ]);
        AcsParameterMapResolver::clearCache();

        // Parser uses custom DB optical & wifi paths
        $optical = AcsTelemetryParser::parseOptical([
            'InternetGatewayDevice.DeviceInfo.Manufacturer' => 'ZTE',
            'InternetGatewayDevice.DeviceInfo.ModelName' => 'F609',
            'InternetGatewayDevice.Custom.Optical.RX' => '-19.45',
        ]);
        $this->assertEquals(-19.45, $optical['rx_power']);

        $wifi = AcsTelemetryParser::parseWifi([
            'InternetGatewayDevice.DeviceInfo.Manufacturer' => 'ZTE',
            'InternetGatewayDevice.DeviceInfo.ModelName' => 'F609',
            'Device.WiFi.SSID.1.CustomSSID' => 'MyCustomNet',
            'Device.WiFi.AccessPoint.1.CustomPass' => 'Secret99',
        ]);
        $this->assertSame('MyCustomNet', $wifi['ssid_1']);
        $this->assertSame('Secret99', $wifi['wifi_password_1']);

        // Driver + Show::saveWifi sends custom paths and logs DeviceTask.parameters
        Http::fake([
            '*/devices*' => Http::response(['_id' => '202BC1-F609-ZTEGC1234567'], 200),
            '*' => Http::response(['_id' => 'task-1'], 200),
        ]);

        $admin = $this->makeUserWithRole(UserRole::Administrator->value);
        $device = $this->makeDevice();

        Livewire::actingAs($admin)
            ->test(DeviceShow::class, ['id' => $device->id])
            ->set('wlanTarget', '2')
            ->set('wifiEnabled', true)
            ->set('wifiSsid', 'RumahBaru')
            ->set('wifiPassword', 'PassBaru123')
            ->set('wifiSecurity', 'WPA2')
            ->call('saveWifi');

        Http::assertSent(function ($request) {
            if (!str_contains($request->url(), '/tasks')) {
                return false;
            }
            $body = $request->data();
            if (($body['name'] ?? '') !== 'setParameterValues') {
                return false;
            }
            $paths = collect($body['parameterValues'] ?? [])->pluck(0)->all();
            return in_array('Device.WiFi.SSID.2.CustomSSID', $paths, true)
                && in_array('Device.WiFi.AccessPoint.2.CustomPass', $paths, true);
        });

        $task = DeviceTask::where('acs_device_id', $device->id)->where('type', 'change_wifi_2')->first();
        $this->assertNotNull($task);
        $this->assertSame('RumahBaru', $task->parameters['ssid'] ?? null);
        $this->assertSame('***', $task->parameters['password'] ?? null);
    }

    public function test_parameter_config_form_saves_audits_and_masks_sensitive_test_path_results(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Administrator->value);
        $device = $this->makeDevice();

        Http::fake([
            '*/devices*' => Http::response([
                [
                    '_id' => $device->uuid,
                    'InternetGatewayDevice' => [
                        'LANDevice' => [
                            '1' => [
                                'WLANConfiguration' => [
                                    '1' => [
                                        'SSID' => ['_value' => 'PelangganWiFi'],
                                        'KeyPassphrase' => ['_value' => 'RahasiaSuper123'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $component = Livewire::actingAs($admin)
            ->test(ParameterConfigForm::class)
            ->set('name', 'Profil Uji ZTE')
            ->set('type', 'wifi')
            ->set('vendor', 'ZTE')
            ->set('model', 'F609')
            ->set('sampleDeviceId', $device->id)
            ->call('testAllPaths');

        $results = $component->get('testResults');
        $this->assertTrue($results['ssid']['found'] ?? false);
        $this->assertSame('PelangganWiFi', $results['ssid']['masked_value'] ?? null);
        $this->assertTrue($results['password']['found'] ?? false);
        $this->assertStringContainsString('•', $results['password']['masked_value'] ?? '');
        $this->assertFalse($component->get('revealSensitive'));

        $component->call('save')->assertRedirect(route('acs.parameter-config.index'));

        $profile = ConfigurationProfile::where('name', 'Profil Uji ZTE')->first();
        $this->assertNotNull($profile);

        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => ConfigurationProfile::class,
            'auditable_id' => $profile->id,
            'event' => 'created',
            'user_id' => $admin->id,
        ]);

        // Toggle status & delete via Index -> writes AuditLog
        Livewire::actingAs($admin)
            ->test(ParameterConfigIndex::class)
            ->call('toggleStatus', $profile->id)
            ->call('delete', $profile->id);

        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => ConfigurationProfile::class,
            'auditable_id' => $profile->id,
            'event' => 'deactivated',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => ConfigurationProfile::class,
            'auditable_id' => $profile->id,
            'event' => 'deleted',
        ]);
    }

    public function test_seed_default_presets_creates_nine_profiles_idempotently_and_logs_audit(): void
    {
        $admin = $this->makeUserWithRole(UserRole::Administrator->value);

        Livewire::actingAs($admin)
            ->test(ParameterConfigIndex::class)
            ->call('seedDefaultPresets')
            ->assertSee('ZTE Default - WiFi')
            ->assertSee('Huawei Default - PPPoE')
            ->assertSee('FiberHome Default - Parameter ONT')
            ->call('seedDefaultPresets');

        $this->assertSame(9, ConfigurationProfile::whereIn('type', ['wifi', 'pppoe', 'ont'])->count());
        $this->assertSame(9, AuditLog::where('auditable_type', ConfigurationProfile::class)->where('event', 'created')->count());
    }

    public function test_generic_tr181_wifi_preset_uses_tr181_ssid_base_path(): void
    {
        $presets = AcsParameterMapResolver::defaultPresets('wifi', 'generic_tr181');

        $this->assertSame('Device.WiFi.SSID.{i}.SSID', $presets['ssid']['path']);
    }

    public function test_vendor_without_catalog_entry_does_not_leak_zte_vlan_leaf(): void
    {
        // Nokia/VSOL/vendor tak dikenal belum punya leaf VLAN terverifikasi -> path harus
        // netral (kosong), bukan mewarisi X_ZTE-COM_VLANID milik ZTE.
        foreach (['nokia', 'vsol', 'unknownvendor'] as $vendor) {
            $presets = AcsParameterMapResolver::defaultPresets('pppoe', $vendor);
            $this->assertSame('', $presets['vlan_id']['path'], "Vendor {$vendor} tidak boleh mewarisi leaf VLAN ZTE");
        }
    }

    public function test_known_vendors_keep_their_specific_vlan_leaf(): void
    {
        $this->assertStringContainsString(
            'X_ZTE-COM_VLANID',
            AcsParameterMapResolver::defaultPresets('pppoe', 'zte')['vlan_id']['path']
        );
        $this->assertStringContainsString(
            'X_HW_VLAN',
            AcsParameterMapResolver::defaultPresets('pppoe', 'huawei')['vlan_id']['path']
        );
        $this->assertStringContainsString(
            'X_FH_WANGponLinkConfig',
            AcsParameterMapResolver::defaultPresets('pppoe', 'fiberhome')['vlan_id']['path']
        );
    }
}
