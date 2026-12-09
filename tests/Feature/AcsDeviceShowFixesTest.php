<?php

namespace Tests\Feature;

use App\Livewire\ACS\Device\Show as AcsDeviceShow;
use App\Livewire\ResellerPortal\Network\AcsDevice\Show as ResellerAcsDeviceShow;
use App\Models\ACS\ACSDevice;
use App\Models\Master\Branch;
use App\Models\Role;
use App\Models\User;
use App\Services\ACS\AcsTelemetryParser;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AcsDeviceShowFixesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $reseller;
    protected ACSDevice $device;

    protected function setUp(): void
    {
        parent::setUp();

        $branch = Branch::create([
            'name' => 'Cabang Test ACS Show',
            'code' => 'BR-ACS-SHOW-01',
            'city' => 'Ciamis',
            'province' => 'Jawa Barat',
            'is_active' => true,
        ]);

        $adminRole = Role::firstOrCreate(
            ['name' => 'administrator'],
            ['display_name' => 'Administrator', 'guard_name' => 'web', 'is_system' => true]
        );
        $this->admin = User::factory()->create([
            'email' => 'admin_acs_show_fix@test.local',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $this->admin->roles()->sync([$adminRole->id]);

        $resellerRole = Role::firstOrCreate(
            ['name' => 'reseller'],
            ['display_name' => 'Reseller', 'guard_name' => 'web', 'is_system' => true]
        );
        $this->reseller = User::factory()->create([
            'email' => 'reseller_acs_show_fix@test.local',
            'job_function' => 'RESELLER',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $this->reseller->roles()->sync([$resellerRole->id]);

        $this->device = ACSDevice::create([
            'uuid' => '001122-HG6145D2-FHTTC165E3AC',
            'device_id' => '001122-HG6145D2-FHTTC165E3AC',
            'serial_number' => 'FHTTC165E3AC',
            'mac_address' => 'AA:BB:CC:DD:EE:01',
            'manufacturer' => 'FiberHome',
            'product_class' => 'HG6145D2',
            'ip_address' => '192.168.200.236',
            'software_version' => 'RP2804',
            'status' => 'online',
            'rx_power' => -20.06,
        ]);
    }

    private function sampleFiberHomePayload(): array
    {
        return [
            '_id' => '001122-HG6145D2-FHTTC165E3AC',
            '_lastInform' => now()->toIso8601String(),
            '_deviceId' => [
                '_Manufacturer' => 'FiberHome',
                '_OUI' => '001122',
                '_ProductClass' => 'HG6145D2',
                '_SerialNumber' => 'FHTTC165E3AC',
            ],
            'VirtualParameters' => [
                'pppoeUsername' => ['_value' => 'cuma@winets.id'],
                'pppoePassword' => ['_value' => 'stale_pass'],
            ],
            'InternetGatewayDevice' => [
                'DeviceInfo' => [
                    'Manufacturer' => ['_value' => 'FiberHome'],
                    'ModelName' => ['_value' => 'HG6145D2'],
                ],
                'LANDevice' => [
                    '1' => [
                        'WLANConfiguration' => [
                            '1' => [
                                'Enable' => ['_value' => true],
                                'SSID' => ['_value' => 'Rumah_2G'],
                                'BeaconType' => ['_value' => '11i'],
                                'PreSharedKey' => ['1' => ['KeyPassphrase' => ['_value' => 'secret1234']]],
                                'SSIDAdvertisementEnabled' => ['_value' => true],
                            ],
                            '2' => [
                                'Enable' => ['_value' => 'false'],
                                'SSID' => ['_value' => ''],
                                'BeaconType' => ['_value' => '11i'],
                                'SSIDAdvertisementEnabled' => ['_value' => true],
                            ],
                            '5' => [
                                'Enable' => ['_value' => true],
                                'SSID' => ['_value' => 'Rumah_5G'],
                                'BeaconType' => ['_value' => '11i'],
                                'PreSharedKey' => ['1' => ['KeyPassphrase' => ['_value' => 'secret5678']]],
                                'SSIDAdvertisementEnabled' => ['_value' => true],
                            ],
                            '6' => [
                                'Enable' => ['_value' => '0'],
                                'SSID' => ['_value' => 'Guest_5G'],
                                'BeaconType' => ['_value' => '11i'],
                            ],
                        ],
                    ],
                ],
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Name' => ['_value' => '1_INTERNET_R_VID_100'],
                                        'Enable' => ['_value' => false],
                                        'ConnectionStatus' => ['_value' => 'Disconnected'],
                                        'ConnectionType' => ['_value' => 'IP_Routed'],
                                        'Username' => ['_value' => 'cuma@winets.id'],
                                        'Password' => ['_value' => 'stale_pass'],
                                    ],
                                ],
                            ],
                            '3' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Name' => ['_value' => '3_INTERNET_R_VID_200'],
                                        'Enable' => ['_value' => true],
                                        'NATEnabled' => ['_value' => true],
                                        'ConnectionStatus' => ['_value' => 'Connected'],
                                        'ConnectionType' => ['_value' => 'IP_Routed'],
                                        'Username' => ['_value' => 'mamahlela'],
                                        'Password' => ['_value' => 'newpass123'],
                                        'X_FH_ServiceList' => ['_value' => 'INTERNET'],
                                        'X_FH_LanInterface' => ['_value' => 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.3,InternetGatewayDevice.LANDevice.1.WLANConfiguration.2,InternetGatewayDevice.LANDevice.1.WLANConfiguration.6'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    public function test_pppoe_card_and_edit_modal_prioritize_active_live_wan_over_stale_virtual_parameters(): void
    {
        $payload = $this->sampleFiberHomePayload();
        $recordedTasks = [];

        Http::fake([
            '*/devices*' => function ($request) use ($payload, &$recordedTasks) {
                if (str_contains($request->url(), '/tasks')) {
                    $recordedTasks[] = $request->data();
                    return Http::response(['_id' => 'task-1'], 200);
                }
                return Http::response([$payload], 200);
            },
        ]);

        Livewire::actingAs($this->admin)
            ->test(AcsDeviceShow::class, ['id' => $this->device->id])
            ->assertStatus(200)
            ->assertSet('deviceStatus.pppoe_username', 'mamahlela')
            ->assertSet('deviceStatus.pppoe_password', 'newpass123')
            ->call('openPppoeModal')
            ->assertSet('pppoeEditUsername', 'mamahlela')
            ->set('pppoeEditUsername', 'mamahlela_baru')
            ->set('pppoeEditPassword', 'passbaru99')
            ->call('savePppoe')
            ->assertHasNoErrors();

        $this->assertNotEmpty($recordedTasks);
        $lastTask = end($recordedTasks);
        $this->assertSame('setParameterValues', $lastTask['name'] ?? null);
        $writtenPaths = collect($lastTask['parameterValues'] ?? [])->pluck(0)->all();
        $this->assertContains('InternetGatewayDevice.WANDevice.1.WANConnectionDevice.3.WANPPPConnection.1.Username', $writtenPaths);
        $this->assertNotContains('InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Username', $writtenPaths);
    }

    public function test_overview_cards_use_discovered_fiberhome_ssids_and_do_not_invent_admin_credentials(): void
    {
        $payload = $this->sampleFiberHomePayload();
        $payload['VirtualParameters']['superAdmin'] = ['_value' => 'admin'];
        $payload['VirtualParameters']['superPassword'] = ['_value' => 'admin'];
        $wlans = &$payload['InternetGatewayDevice']['LANDevice']['1']['WLANConfiguration'];
        unset($wlans['1'], $wlans['5']);
        $wlans['3'] = [
            'Enable' => ['_value' => true],
            'SSID' => ['_value' => 'FiberHome_24G_Instance_3'],
            'Channel' => ['_value' => 6],
        ];
        $wlans['7'] = [
            'Enable' => ['_value' => true],
            'SSID' => ['_value' => 'FiberHome_5G_Instance_7'],
            'Channel' => ['_value' => 44],
        ];

        Http::fake([
            '*/devices*' => Http::response([$payload], 200),
        ]);

        Livewire::actingAs($this->admin)
            ->test(AcsDeviceShow::class, ['id' => $this->device->id])
            ->assertSet('deviceStatus.ssid_1', 'FiberHome_24G_Instance_3')
            ->assertSet('deviceStatus.ssid_2', 'FiberHome_5G_Instance_7')
            ->assertSet('deviceStatus.superadmin_user', '-')
            ->assertSet('deviceStatus.superadmin_password', '-')
            ->assertSee('Belum terbaca');
    }

    public function test_overview_superadmin_card_reads_fiberhome_account_parameters(): void
    {
        $payload = $this->sampleFiberHomePayload();
        $payload['InternetGatewayDevice']['DeviceInfo']['X_FH_Account']['X_FH_WebUserInfo'] = [
            'WebSuperUsername' => ['_value' => 'fiberhome_operator'],
            'WebSuperPassword' => ['_value' => 'fh-secret-123'],
        ];

        Http::fake([
            '*/devices*' => Http::response([$payload], 200),
        ]);

        Livewire::actingAs($this->admin)
            ->test(AcsDeviceShow::class, ['id' => $this->device->id])
            ->assertSet('deviceStatus.superadmin_user', 'fiberhome_operator')
            ->assertSet('deviceStatus.superadmin_password', 'fh-secret-123');
    }

    public function test_f663_overview_card_uses_the_same_routed_pppoe_username_as_the_wan_row(): void
    {
        $device = ACSDevice::create([
            'uuid' => '001122-F663NV3A-ZICGA577D0E1',
            'device_id' => '001122-F663NV3A-ZICGA577D0E1',
            'serial_number' => 'ZICGA577D0E1',
            'mac_address' => 'F8:14:FE:77:D0:E2',
            'manufacturer' => 'ZTE',
            'product_class' => 'F663NV3A',
            'ip_address' => '10.20.20.254',
            'status' => 'online',
        ]);

        $payload = $this->sampleFiberHomePayload();
        $payload['_id'] = '001122-F663NV3A-ZICGA577D0E1';
        $payload['_deviceId'] = [
            '_Manufacturer' => 'ZTE',
            '_OUI' => '001122',
            '_ProductClass' => 'F663NV3A',
            '_SerialNumber' => 'ZICGA577D0E1',
        ];
        $payload['InternetGatewayDevice']['DeviceInfo']['Manufacturer'] = ['_value' => 'ZTE'];
        $payload['InternetGatewayDevice']['DeviceInfo']['ModelName'] = ['_value' => 'F663NV3A'];
        $payload['InternetGatewayDevice']['WANDevice'] = [
            '1' => [
                'WANConnectionDevice' => [
                    '2' => [
                        'WANPPPConnection' => [
                            '1' => [
                                'Name' => ['_value' => '5_INTERNET_B_VID_300'],
                                'Enable' => ['_value' => true],
                                'ConnectionType' => ['_value' => 'PPPoE_Bridged'],
                                'Username' => ['_value' => ''],
                            ],
                        ],
                    ],
                    '3' => [
                        'WANPPPConnection' => [
                            '1' => [
                                'Name' => ['_value' => '2_INTERNET_R_VID_200'],
                                'Enable' => ['_value' => true],
                                'ConnectionStatus' => ['_value' => 'Connected'],
                                'ConnectionType' => ['_value' => 'IP_Routed'],
                                'Username' => ['_value' => 'Sanip_Lela'],
                                'NATEnabled' => ['_value' => true],
                                'X_ZTE-COM_VLANID' => ['_value' => 200],
                            ],
                        ],
                    ],
                ],
            ],
        ];
        $payload['InternetGatewayDevice']['LANDevice']['1']['WLANConfiguration']['1']['SSID'] = ['_value' => 'ZTE_24G'];
        $payload['InternetGatewayDevice']['LANDevice']['1']['WLANConfiguration']['5']['SSID'] = ['_value' => 'ZTE_5G'];
        $payload['InternetGatewayDevice']['UserInterface']['X_ZTE-COM_WebUserInfo'] = [
            'AdminName' => ['_value' => 'admin'],
            'AdminPassword' => ['_value' => 'zte-secret'],
        ];

        Http::fake([
            '*/devices*' => Http::response([$payload], 200),
        ]);

        Livewire::actingAs($this->admin)
            ->test(AcsDeviceShow::class, ['id' => $device->id])
            ->assertSet('deviceStatus.pppoe_username', 'Sanip_Lela')
            ->assertSet('deviceStatus.ssid_1', 'ZTE_24G')
            ->assertSet('deviceStatus.ssid_2', 'ZTE_5G')
            ->assertSee('Sanip_Lela');
    }

    public function test_wan_modal_parses_existing_port_bindings_and_renders_all_dual_band_ssids(): void
    {
        $payload = $this->sampleFiberHomePayload();

        Http::fake([
            '*/devices*' => Http::response([$payload], 200),
        ]);

        Livewire::actingAs($this->admin)
            ->test(AcsDeviceShow::class, ['id' => $this->device->id])
            ->call('openEditWanModal', 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.3.WANPPPConnection.1')
            ->assertSet('wanBindLan', [1, 3])
            ->assertSet('wanBindWlan', [2, 6])
            ->assertSee('SSID 1 (2.4G)')
            ->assertSee('SSID 2 (2.4G)')
            ->assertSee('SSID 3 (2.4G)')
            ->assertSee('SSID 4 (2.4G)')
            ->assertSee('SSID 5 (5G)')
            ->assertSee('SSID 6 (5G)')
            ->assertSee('SSID 7 (5G)')
            ->assertSee('SSID 8 (5G)')
            ->assertSee('Guest_5G')
            ->call('applyPresetAllPorts')
            ->assertSet('wanBindLan', [1, 2, 3, 4])
            ->assertSet('wanBindWlan', [1, 2, 3, 4, 5, 6, 7, 8]);
    }

    public function test_enable_and_disable_ssid_handles_string_false_and_sends_enable_false(): void
    {
        $payload = $this->sampleFiberHomePayload();
        $wifiDetails = AcsTelemetryParser::parseWifiDetailed($payload);
        $ssids = collect($wifiDetails['all_ssids'])->keyBy('instance');

        $this->assertTrue($ssids->get(1)['enabled']);
        $this->assertFalse($ssids->get(2)['enabled']);
        $this->assertFalse($ssids->get(6)['enabled']);

        $recordedTasks = [];
        Http::fake([
            '*/devices*' => function ($request) use ($payload, &$recordedTasks) {
                if (str_contains($request->url(), '/tasks')) {
                    $recordedTasks[] = $request->data();
                    return Http::response(['_id' => 'task-wifi'], 200);
                }
                return Http::response([$payload], 200);
            },
        ]);

        Livewire::actingAs($this->admin)
            ->test(AcsDeviceShow::class, ['id' => $this->device->id])
            ->call('openEditSpecificWifiModal', 2)
            ->assertSet('wifiEnabled', false)
            ->call('openEditSpecificWifiModal', 1)
            ->assertSet('wifiEnabled', true)
            ->set('wifiEnabled', false)
            ->set('wifiSsid', '')
            ->set('wifiPassword', '')
            ->call('saveWifi')
            ->assertHasNoErrors();

        $this->assertNotEmpty($recordedTasks);
        $lastTask = end($recordedTasks);
        $paramMap = collect($lastTask['parameterValues'] ?? [])->mapWithKeys(fn ($row) => [$row[0] => $row[1]])->all();
        $this->assertSame(false, $paramMap['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.Enable'] ?? null);
        $this->assertArrayNotHasKey('InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID', $paramMap);

        // Verify HTML has :required="enabled" and wlanTarget outside x-show="enabled"
        $componentHtml = file_get_contents(resource_path('views/livewire/acs/device/show.blade.php'));
        $this->assertStringContainsString(':required="enabled"', $componentHtml);
    }

    public function test_genieacs_driver_wifi_fallback_preserves_enable_false_without_overwriting_ssid(): void
    {
        $payload = $this->sampleFiberHomePayload();
        $fallbackTasks = [];
        $attempt = 0;

        Http::fake([
            '*/devices*' => function ($request) use ($payload, &$fallbackTasks, &$attempt) {
                if (str_contains($request->url(), '/tasks')) {
                    $attempt++;
                    if ($attempt === 1) {
                        return Http::response('CPE rejected optional param', 400);
                    }
                    $fallbackTasks[] = $request->data();
                    return Http::response(['_id' => 'fallback-ok'], 200);
                }
                return Http::response([$payload], 200);
            },
        ]);

        $driver = new GenieACSDriver();
        $res = $driver->updateWifiSsidAndPassword(
            $this->device->uuid,
            '',
            'pass12345',
            'FiberHome',
            2,
            'WPA_WPA2',
            false,
            false
        );

        $this->assertTrue($res);
        $this->assertSame(2, $attempt);
        $this->assertNotEmpty($fallbackTasks);
        $fallbackMap = collect($fallbackTasks[0]['parameterValues'] ?? [])->mapWithKeys(fn ($row) => [$row[0] => $row[1]])->all();
        $this->assertSame(false, $fallbackMap['InternetGatewayDevice.LANDevice.1.WLANConfiguration.2.Enable'] ?? null);
        $this->assertArrayNotHasKey('InternetGatewayDevice.LANDevice.1.WLANConfiguration.2.SSID', $fallbackMap);
    }

    public function test_reseller_acs_show_picks_active_pppoe_and_sends_wifi_enable_flag(): void
    {
        $payload = $this->sampleFiberHomePayload();
        $recordedTasks = [];

        Http::fake([
            '*/devices*' => function ($request) use ($payload, &$recordedTasks) {
                if (str_contains($request->url(), '/tasks')) {
                    $recordedTasks[] = $request->data();
                    return Http::response(['_id' => 'task-reseller-wifi'], 200);
                }
                return Http::response([$payload], 200);
            },
        ]);

        Livewire::actingAs($this->reseller)
            ->test(ResellerAcsDeviceShow::class, ['id' => $this->device->id])
            ->assertStatus(200)
            ->assertSet('deviceStatus.pppoe_username', 'mamahlela')
            ->assertSet('deviceStatus.pppoe_password', 'newpass123')
            ->call('openWifiModal')
            ->set('wlanTarget', '2')
            ->assertSet('wifiEnabled', false)
            ->set('wlanTarget', '1')
            ->assertSet('wifiEnabled', true)
            ->set('wifiEnabled', false)
            ->set('wifiSsid', '')
            ->set('wifiPassword', '')
            ->call('saveWifi')
            ->assertHasNoErrors();

        $this->assertNotEmpty($recordedTasks);
        $lastTask = end($recordedTasks);
        $paramMap = collect($lastTask['parameterValues'] ?? [])->mapWithKeys(fn ($row) => [$row[0] => $row[1]])->all();
        $this->assertSame(false, $paramMap['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.Enable'] ?? null);
    }

    public function test_reseller_acs_show_falls_back_to_virtual_parameters_and_masks_password(): void
    {
        $payload = [
            '_id' => $this->device->uuid,
            '_lastInform' => now()->toIso8601String(),
            '_deviceId' => [
                '_Manufacturer' => 'FiberHome',
                '_OUI' => '001122',
                '_ProductClass' => 'HG6145D2',
                '_SerialNumber' => $this->device->serial_number,
            ],
            'VirtualParameters' => [
                'pppoeUsername' => ['_value' => 'ida'],
                'pppoePassword' => ['_value' => 'rahasia123'],
            ],
            'InternetGatewayDevice' => [
                'DeviceInfo' => [
                    'Manufacturer' => ['_value' => 'FiberHome'],
                    'ModelName' => ['_value' => 'HG6145D2'],
                ],
            ],
        ];

        Http::fake([
            '*/devices*' => fn () => Http::response([$payload], 200),
        ]);

        Livewire::actingAs($this->reseller)
            ->test(ResellerAcsDeviceShow::class, ['id' => $this->device->id])
            ->assertStatus(200)
            ->assertSet('deviceStatus.pppoe_username', 'ida')
            ->assertSet('deviceStatus.pppoe_password', 'rahasia123')
            ->assertSee('••••••••')
            ->assertSee('visibility');
    }

    public function test_reseller_acs_show_falls_back_to_database_pppoe_when_genieacs_fails(): void
    {
        $customer = \App\Models\CRM\Customer::create([
            'name' => 'Ida Pasar DB',
            'code' => 'CUST-IDA-01',
            'phone' => '0815000001',
            'reseller_id' => $this->reseller->id,
            'status' => 'active',
        ]);

        $profileType = \App\Models\ISP\ServiceProfileType::firstOrCreate(
            ['code' => 'PPPOE'],
            ['name' => 'PPPoE Profile', 'status' => 'active']
        );

        $profile = \App\Models\ISP\ServiceProfile::create([
            'code' => 'PKG-IDA-LITE',
            'name' => 'Home Lite',
            'service_profile_type_id' => $profileType->id,
            'service_type' => 'pppoe',
            'base_price' => 100000,
            'price' => 100000,
            'status' => 'active',
        ]);

        $cs = \App\Models\Customer\CustomerService::create([
            'customer_id' => $customer->id,
            'service_profile_id' => $profile->id,
            'status' => 'active',
            'username' => 'ida',
            'password' => 'dbpass123',
        ]);

        \App\Models\ISP\PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_service_id' => $cs->id,
            'service_profile_id' => $profile->id,
            'username' => 'ida',
            'password' => 'dbpass123',
            'status' => 'active',
            'reseller_id' => $this->reseller->id,
        ]);

        $this->device->update(['customer_service_id' => $cs->id]);

        Http::fake([
            '*/devices*' => fn () => Http::response('GenieACS timeout', 504),
        ]);

        Livewire::actingAs($this->reseller)
            ->test(ResellerAcsDeviceShow::class, ['id' => $this->device->id])
            ->assertStatus(200)
            ->assertSet('deviceStatus.pppoe_username', 'ida')
            ->assertSet('deviceStatus.pppoe_password', 'dbpass123');
    }

    public function test_acs_and_wan_popups_enforce_mobile_safe_wrapping_and_uniform_actions(): void
    {
        $wanBlade = file_get_contents(resource_path('views/livewire/acs/device/wan-manager.blade.php'));
        $resellerAcsBlade = file_get_contents(resource_path('views/livewire/reseller-portal/network/acs-device/show.blade.php'));
        $adminAcsBlade = file_get_contents(resource_path('views/livewire/acs/device/show.blade.php'));

        $this->assertStringContainsString('flex-col sm:flex-row sm:items-center justify-between gap-2.5', $wanBlade);
        $this->assertStringContainsString('max-h-[calc(100dvh-1rem)] sm:max-h-[92vh]', $wanBlade);
        $this->assertStringContainsString('min-h-[38px]', $wanBlade);

        $this->assertStringContainsString('min-h-[38px]', $resellerAcsBlade);
        $this->assertStringContainsString('max-h-[calc(100dvh-1rem)] sm:max-h-[90vh]', $resellerAcsBlade);

        $this->assertStringContainsString('max-h-[calc(100dvh-1rem)] sm:max-h-[92vh]', $adminAcsBlade);
        $this->assertStringContainsString('grid grid-cols-2 sm:flex sm:items-center sm:justify-end', $adminAcsBlade);
    }

    public function test_summon_refreshes_wan_objects_and_overview_prioritizes_active_pppoe_wan_ip(): void
    {
        $payload = $this->sampleFiberHomePayload();
        $payload['VirtualParameters']['pppoeIP'] = ['_value' => '10.0.0.1']; // stale VirtualParameter
        $payload['InternetGatewayDevice']['WANDevice']['1']['WANConnectionDevice']['1']['WANPPPConnection']['1']['ExternalIPAddress'] = ['_value' => '10.0.0.1'];
        $payload['InternetGatewayDevice']['WANDevice']['1']['WANConnectionDevice']['3']['WANPPPConnection']['1']['ExternalIPAddress'] = ['_value' => '103.55.66.77'];

        $recordedRefreshObjects = [];
        Http::fake([
            '*/devices/*/tasks*' => function (\Illuminate\Http\Client\Request $request) use (&$recordedRefreshObjects) {
                if ($request->method() === 'GET') {
                    return Http::response([], 200);
                }
                $data = $request->data();
                if (($data['name'] ?? null) === 'refreshObject' && !empty($data['objectName'])) {
                    $recordedRefreshObjects[] = $data['objectName'];
                }
                return Http::response(['_id' => 'task-wan-refresh'], 200);
            },
            '*/devices*' => Http::response([$payload], 200),
        ]);

        Livewire::actingAs($this->admin)
            ->test(AcsDeviceShow::class, ['id' => $this->device->id])
            ->assertSet('deviceStatus.wan_ip', '103.55.66.77')
            ->call('summonDevice')
            ->assertHasNoErrors();

        $this->assertContains('InternetGatewayDevice.WANDevice.1.WANConnectionDevice', $recordedRefreshObjects);
        $this->assertNotContains('InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig', $recordedRefreshObjects);
    }
}
