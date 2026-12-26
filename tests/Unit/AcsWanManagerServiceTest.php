<?php

namespace Tests\Unit;

use App\Models\ACS\ACSDevice;
use App\Models\ACS\DeviceTask;
use App\Models\User;
use App\Services\ACS\AcsWanManagerService;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class AcsWanManagerServiceTest extends TestCase
{
    use RefreshDatabase;

    protected GenieACSDriver $driverMock;
    protected AcsWanManagerService $service;
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driverMock = Mockery::mock(GenieACSDriver::class);
        $this->service = new AcsWanManagerService($this->driverMock);

        $this->user = User::factory()->create([
            'email' => 'tech_wan_unit@test.local',
        ]);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /** Test vendor detection from serial number or parameter tree */
    public function test_detect_vendor(): void
    {
        $this->assertEquals('zte', $this->service->detectVendor('202BC1-F609-ZTEGC12345678', []));
        $this->assertEquals('huawei', $this->service->detectVendor('485754-EG8141H5-HWTC99887766', []));
        $this->assertEquals('fiberhome', $this->service->detectVendor('FHTT-HG6145F-FHTT11223344', []));
        $this->assertEquals('vsol', $this->service->detectVendor('VSOL-V280-VSOL1234', []));

        // Detect from parameters when device ID is opaque
        $paramsZte = [
            'InternetGatewayDevice' => [
                'DeviceInfo' => [
                    'Manufacturer' => ['_value' => 'ZTE Corporation']
                ]
            ]
        ];
        $this->assertEquals('zte', $this->service->detectVendor('device-001', $paramsZte));
    }

    /** Test LAN and WLAN binding string builder */
    public function test_build_bind_string(): void
    {
        $dataDefault = [
            'bind_lan' => [1, 2],
            'bind_wlan' => [1],
        ];

        $bind = $this->service->buildBindString($dataDefault);
        $expected = 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.2,InternetGatewayDevice.LANDevice.1.WLANConfiguration.1';
        $this->assertEquals($expected, $bind);

        // Custom binding overrides auto generation
        $customData = [
            'custom_binding' => 'LAN1,LAN2,SSID1',
        ];
        $this->assertEquals('LAN1,LAN2,SSID1', $this->service->buildBindString($customData));
    }

    /** Test getWanConnections parses parameters tree */
    public function test_get_wan_connections(): void
    {
        $deviceId = 'ZTEGC12345678';
        $params = [
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Name' => ['_value' => '1_INTERNET_R_VID_100'],
                                        'ConnectionType' => ['_value' => 'IP_Routed'],
                                        'Enable' => ['_value' => true],
                                        'Username' => ['_value' => 'user_test'],
                                    ]
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ];

        $this->driverMock->shouldReceive('resolveDeviceId')
            ->with($deviceId)
            ->andReturn($deviceId);

        $this->driverMock->shouldReceive('getDeviceParameters')
            ->with($deviceId)
            ->andReturn($params);

        $result = $this->service->getWanConnections($deviceId);

        $this->assertEquals('zte', $result['vendor']);
        $this->assertCount(1, $result['connections']);
        $this->assertEquals('user_test', $result['connections'][0]['username']);
    }

    /** Test addWanConnection creates task and compiles provision script */
    public function test_add_wan_connection(): void
    {
        $deviceId = '202BC1-F609-ZTEGC12345678';

        $device = ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => 'ZTEGC12345678',
            'manufacturer' => 'ZTE',
        ]);

        $this->driverMock->shouldReceive('resolveDeviceId')->with($deviceId)->andReturn($deviceId);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn([]);

        $interceptedScript = null;
        $this->driverMock->shouldReceive('upsertProvision')
            ->once()
            ->with(Mockery::type('string'), Mockery::on(function ($script) use (&$interceptedScript) {
                $interceptedScript = $script;
                return true;
            }))
            ->andReturn(true);

        $this->driverMock->shouldReceive('addProvisionTask')
            ->once()
            ->with($deviceId, Mockery::type('string'))
            ->andReturn(true);

        $data = [
            'mode' => 'pppoe_route',
            'username' => 'sri_mulyani',
            'password' => 'secret789',
            'vlan_enabled' => true,
            'vlan_id' => 150,
            'nat_enabled' => true,
            'service_list' => 'INTERNET',
            'bind_lan' => [1, 2],
            'bind_wlan' => [1],
        ];

        $res = $this->service->addWanConnection($deviceId, $data, $this->user->id);

        $this->assertTrue($res['success']);
        $this->assertNotNull($res['task_id']);

        // Check provision script content
        $this->assertNotNull($interceptedScript);
        $this->assertStringContainsString('sri_mulyani', $interceptedScript);
        $this->assertStringContainsString('secret789', $interceptedScript);
        $this->assertStringContainsString('X_ZTE-COM_VLANID', $interceptedScript);
        $this->assertStringContainsString('150', $interceptedScript);

        // Check DB task record
        $task = DeviceTask::where('uuid', $res['task_id'])->first();
        $this->assertNotNull($task);
        $this->assertEquals('wan_create', $task->type);
        $this->assertContains($task->status, ['pending', 'pending_verification', 'executing']);
        $vlanExpected = $task->parameters['expected']['vlan_id'] ?? $task->parameters['vlan_id'] ?? null;
        $this->assertEquals(150, $vlanExpected);
    }

    /** Test updateWanConnection in-place update */
    public function test_update_wan_connection_in_place(): void
    {
        $deviceId = '485754-EG8141H5-HWTC99887766';
        $fullPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1';

        $device = ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => 'HWTC99887766',
            'manufacturer' => 'Huawei',
        ]);

        $this->driverMock->shouldReceive('resolveDeviceId')->with($deviceId)->andReturn($deviceId);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn([])->zeroOrMoreTimes();

        $interceptedParams = null;
        $this->driverMock->shouldReceive('setParameterValues')
            ->once()
            ->with($deviceId, Mockery::on(function ($params) use (&$interceptedParams) {
                $interceptedParams = $params;
                return true;
            }))
            ->andReturn(true);

        $this->driverMock->shouldReceive('refreshObject')
            ->with($deviceId, Mockery::any())
            ->zeroOrMoreTimes()
            ->andReturn(true);

        $data = [
            'mode' => 'pppoe_route',
            'username' => 'new_hw_user',
            'password' => 'new_hw_pass',
            'vlan_enabled' => true,
            'vlan_id' => 300,
            'nat_enabled' => true,
            'service_list' => 'INTERNET',
            'bind_lan' => [1, 2, 3, 4],
            'bind_wlan' => [1, 5],
        ];

        $res = $this->service->updateWanConnection($deviceId, $fullPath, $data, $this->user->id);

        $this->assertTrue($res['success']);
        $this->assertEquals('new_hw_user', $interceptedParams[$fullPath . '.Username']);
        $this->assertEquals('new_hw_pass', $interceptedParams[$fullPath . '.Password']);
        $this->assertEquals(300, $interceptedParams['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANEthernetLinkConfig.X_HW_VLAN']);

        // SSOT: Huawei leaf names resolve from the catalog (alias keys preserve real device params).
        $this->assertEquals(300, $interceptedParams[$fullPath . '.X_HW_VLAN']);
        $this->assertEquals('INTERNET', $interceptedParams[$fullPath . '.X_HW_SERVICELIST']);
        // X_HW_LANBIND is an object of per-port booleans (not a string leaf): bind_lan=[1..4], bind_wlan=[1].
        $this->assertTrue($interceptedParams[$fullPath . '.X_HW_LANBIND.Lan1Enable']);
        $this->assertTrue($interceptedParams[$fullPath . '.X_HW_LANBIND.Lan2Enable']);
        $this->assertTrue($interceptedParams[$fullPath . '.X_HW_LANBIND.Lan3Enable']);
        $this->assertTrue($interceptedParams[$fullPath . '.X_HW_LANBIND.Lan4Enable']);
        $this->assertTrue($interceptedParams[$fullPath . '.X_HW_LANBIND.SSID1Enable']);
        $this->assertFalse($interceptedParams[$fullPath . '.X_HW_LANBIND.SSID2Enable']);
        $this->assertArrayNotHasKey($fullPath . '.X_HW_LANBIND', $interceptedParams);
        foreach (array_keys($interceptedParams) as $paramPath) {
            $this->assertStringNotContainsString('X_ZTE-COM_', $paramPath);
        }

        $task = DeviceTask::where('uuid', $res['task_id'])->first();
        $this->assertNotNull($task);
        $this->assertEquals('wan_update', $task->type);
        $this->assertContains($task->status, ['completed', 'verified', 'pending_verification']);
    }

    /**
     * A Huawei ONU whose X_HW_LANBIND object exposes no boolean children must not receive those
     * children: the unknown parameters make the CPE reject the whole batch with cwmp.9002 and the
     * VLAN / username edit is lost with it.
     */
    public function test_update_wan_skips_huawei_bind_children_absent_from_device_tree(): void
    {
        $deviceId = '00259E-HG8145X6-48575443588FDDBA';
        $fullPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1';

        ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => '48575443588FDDBA',
            'manufacturer' => 'Huawei',
        ]);

        $paramsTree = [
            'InternetGatewayDevice' => [
                'DeviceInfo' => ['Manufacturer' => ['_value' => 'Huawei']],
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '2' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'Username' => ['_value' => 'old_user', '_type' => 'xsd:string', '_writable' => true],
                                        // Object reported by the ONU without any per-port child.
                                        'X_HW_LANBIND' => ['_object' => true, '_writable' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('resolveDeviceId')->andReturn($deviceId);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);

        $interceptedParams = null;
        $this->driverMock->shouldReceive('setParameterValues')
            ->once()
            ->andReturnUsing(function ($id, $params) use (&$interceptedParams) {
                $interceptedParams = $params;
                return true;
            });
        $this->driverMock->shouldReceive('refreshObject')->andReturn(true);

        $res = $this->service->updateWanConnection($deviceId, $fullPath, [
            'mode' => 'pppoe_route',
            'username' => 'new_hw_user',
            'password' => 'new_hw_pass',
            'vlan_enabled' => false,
            'nat_enabled' => true,
            'service_list' => 'INTERNET',
            'bind_lan' => [1, 2, 3, 4],
            'bind_wlan' => [1],
        ], $this->user->id);

        $this->assertTrue($res['success'], json_encode($res));
        $this->assertSame('new_hw_user', $interceptedParams[$fullPath . '.Username']);
        foreach (array_keys($interceptedParams) as $paramPath) {
            $this->assertStringNotContainsString('X_HW_LANBIND.', $paramPath);
        }
    }

    /**
     * Adding a WAN on a Huawei ONU that never reports the X_HW_LANBIND per-port booleans must not
     * declare those children: an unknown parameter faults the whole provision task with cwmp.9002,
     * which is exactly why the port binding (and the VLAN/username edit) used to fail.
     */
    public function test_add_wan_skips_huawei_bind_children_when_device_does_not_expose_them(): void
    {
        $deviceId = '485754-EG8141H5-HWTC55667788';

        ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => 'HWTC55667788',
            'manufacturer' => 'Huawei',
        ]);

        $paramsTree = [
            'InternetGatewayDevice' => [
                'DeviceInfo' => ['Manufacturer' => ['_value' => 'Huawei']],
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'Username' => ['_value' => 'old_user', '_type' => 'xsd:string', '_writable' => true],
                                        // Object reported by the ONU without any per-port child.
                                        'X_HW_LANBIND' => ['_object' => true, '_writable' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('resolveDeviceId')->with($deviceId)->andReturn($deviceId);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);

        $interceptedScript = null;
        $this->driverMock->shouldReceive('upsertProvision')
            ->once()
            ->with(Mockery::type('string'), Mockery::on(function ($script) use (&$interceptedScript) {
                $interceptedScript = $script;
                return true;
            }))
            ->andReturn(true);
        $this->driverMock->shouldReceive('addProvisionTask')->andReturn(true);

        $res = $this->service->addWanConnection($deviceId, [
            'mode' => 'pppoe_route',
            'username' => 'new_hw_user',
            'password' => 'new_hw_pass',
            'vlan_enabled' => true,
            'vlan_id' => 400,
            'nat_enabled' => true,
            'service_list' => 'INTERNET',
            'bind_lan' => [1, 2, 3, 4],
            'bind_wlan' => [1],
        ], $this->user->id);

        $this->assertTrue($res['success'], json_encode($res));
        $this->assertNotNull($interceptedScript);
        // The VLAN / username edit must survive the port-binding selection.
        $this->assertStringContainsString('new_hw_user', $interceptedScript);
        $this->assertStringContainsString('400', $interceptedScript);
        // The ONU exposes no X_HW_LANBIND children, so none must be declared.
        $this->assertStringNotContainsString('X_HW_LANBIND.', $interceptedScript);
    }

    /** Test deleteWanConnection dispatches provision script and deletes object */
    public function test_delete_wan_connection(): void
    {
        $deviceId = 'FHTT-HG6145F-FHTT11223344';
        $fullPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1';

        $device = ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => 'FHTT11223344',
            'manufacturer' => 'FiberHome',
        ]);

        $this->driverMock->shouldReceive('resolveDeviceId')->with($deviceId)->andReturn($deviceId);
        $this->driverMock->shouldReceive('upsertProvision')->once()->andReturn(true);
        $this->driverMock->shouldReceive('addProvisionTask')->once()->andReturn(true);
        $this->driverMock->shouldReceive('deleteObject')->once()->with($deviceId, $fullPath)->andReturn(true);

        $res = $this->service->deleteWanConnection($deviceId, $fullPath, $this->user->id);

        $this->assertTrue($res['success']);

        $task = DeviceTask::where('uuid', $res['task_id'])->first();
        $this->assertNotNull($task);
        $this->assertEquals('wan_delete', $task->type);
        $this->assertContains($task->status, ['pending', 'pending_verification']);
        $this->assertEquals($fullPath, $task->parameters['path'] ?? $task->parameters['expected']['path'] ?? $fullPath);
    }

    public function test_update_wan_filters_missing_paths_and_respects_xsd_boolean_for_zte_vlan_enable(): void
    {
        $deviceId = '202BC1-F609-ZTEGC99990001';
        $parentPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1';
        $fullPath = "{$parentPath}.WANPPPConnection.1";

        ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => 'ZTEGC99990001',
            'manufacturer' => 'ZTE',
        ]);

        $paramsTree = [
            '_deviceId' => [
                '_Manufacturer' => 'ZTE',
                '_ProductClass' => 'F609',
                '_SerialNumber' => 'ZTEGC99990001',
            ],
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'ConnectionType' => ['_value' => 'IP_Routed', '_type' => 'xsd:string', '_writable' => true],
                                        'NATEnabled' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'Name' => ['_value' => '1_INTERNET_R_VID_100', '_type' => 'xsd:string', '_writable' => true],
                                        'Username' => ['_value' => 'user1', '_type' => 'xsd:string', '_writable' => true],
                                        'Password' => ['_value' => '', '_type' => 'xsd:string', '_writable' => true],
                                        'X_ZTE-COM_ServiceList' => ['_value' => 'INTERNET', '_type' => 'xsd:string', '_writable' => true],
                                        'X_ZTE-COM_LanInterface' => ['_value' => '', '_type' => 'xsd:string', '_writable' => true],
                                        'X_ZTE-COM_VLANEnable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_ZTE-COM_VLANID' => ['_value' => 100, '_type' => 'xsd:unsignedInt', '_writable' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('resolveDeviceId')->with($deviceId)->andReturn($deviceId);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);

        $capturedScript = null;
        $this->driverMock->shouldReceive('upsertProvision')
            ->once()
            ->with("temp_update_wan_{$deviceId}", Mockery::on(function ($s) use (&$capturedScript) {
                $capturedScript = $s;
                return is_string($s);
            }))
            ->andReturn(true);
        $this->driverMock->shouldReceive('addProvisionTask')
            ->once()
            ->with($deviceId, "temp_update_wan_{$deviceId}")
            ->andReturn(true);
        $this->driverMock->shouldReceive('summonDeviceResult')->with($deviceId)->andReturn(['is_online' => true]);

        $this->driverMock->shouldReceive('refreshObject')
            ->once()
            ->with($deviceId, $parentPath)
            ->andReturn(true);

        $res = $this->service->updateWanConnection($deviceId, $fullPath, [
            'mode' => 'pppoe_route',
            'vlan_enabled' => true,
            'vlan_id' => 250,
            'service_list' => 'INTERNET',
            'nat_enabled' => true,
            'username' => 'user1',
            'bind_lan' => [1],
            'bind_wlan' => [1],
        ], $this->user->id);

        $this->assertTrue($res['success']);
        // ZTE edits are dispatched via a GenieACS provision (declare): a single rejected leaf can no
        // longer roll back the whole atomic setParameterValues batch (VLAN + service + binding).
        $this->assertStringContainsString('declare("' . $fullPath . '.X_ZTE-COM_VLANID", {value: now}, {value: 250});', $capturedScript);
        $this->assertStringContainsString('declare("' . $fullPath . '.X_ZTE-COM_VLANEnable", {value: now}, {value: true});', $capturedScript);
        $this->assertStringContainsString('declare("' . $fullPath . '.Name", {value: now}, {value: "1_INTERNET_R_VID_250"});', $capturedScript);
        $this->assertStringContainsString('declare("' . $fullPath . '.X_ZTE-COM_LanInterface"', $capturedScript);
        $this->assertStringNotContainsString($fullPath . '.X_ZTE-COM_PortBind"', $capturedScript);
        $this->assertStringNotContainsString($parentPath . '.X_ZTE-COM_VLANID"', $capturedScript);
    }

    /** ZTE port binding must be persisted to the authoritative global table when the inline leaf is read-only. */
    public function test_update_wan_zte_persists_global_port_binding_table(): void
    {
        $deviceId = '202BC1-F6201B-ZTEGDE9234FE';
        $parentPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1';
        $fullPath = "{$parentPath}.WANPPPConnection.1";
        $bindString = 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,InternetGatewayDevice.LANDevice.1.WLANConfiguration.1';

        ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => 'ZTEGDE9234FE',
            'manufacturer' => 'ZTE',
        ]);

        $paramsTree = [
            '_deviceId' => [
                '_Manufacturer' => 'ZTE',
                '_ProductClass' => 'F6201B',
                '_SerialNumber' => 'ZTEGDE9234FE',
            ],
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'ConnectionType' => ['_value' => 'IP_Routed', '_type' => 'xsd:string', '_writable' => true],
                                        'NATEnabled' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'Name' => ['_value' => '1_INTERNET_R_VID_200', '_type' => 'xsd:string', '_writable' => true],
                                        'Username' => ['_value' => 'user1', '_type' => 'xsd:string', '_writable' => true],
                                        'Password' => ['_value' => '', '_type' => 'xsd:string', '_writable' => true],
                                        'X_ZTE-COM_ServiceList' => ['_value' => 'INTERNET', '_type' => 'xsd:string', '_writable' => true],
                                        // Read-only inline leaf => must not be written, table is authoritative
                                        'X_ZTE-COM_LanInterface' => ['_value' => '', '_type' => 'xsd:string', '_writable' => false],
                                        'X_ZTE-COM_VLANEnable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_ZTE-COM_VLANID' => ['_value' => 200, '_type' => 'xsd:unsignedInt', '_writable' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'X_ZTE-COM_PortBinding' => [
                    '1' => [
                        'WANInterface' => ['_value' => $fullPath, '_type' => 'xsd:string', '_writable' => true],
                        'LANInterface' => ['_value' => 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.4', '_type' => 'xsd:string', '_writable' => true],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('resolveDeviceId')->with($deviceId)->andReturn($deviceId);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);

        $capturedScript = null;
        $this->driverMock->shouldReceive('upsertProvision')
            ->once()
            ->with("temp_update_wan_{$deviceId}", Mockery::on(function ($s) use (&$capturedScript) {
                $capturedScript = $s;
                return is_string($s);
            }))
            ->andReturn(true);
        $this->driverMock->shouldReceive('addProvisionTask')
            ->once()
            ->with($deviceId, "temp_update_wan_{$deviceId}")
            ->andReturn(true);
        $this->driverMock->shouldReceive('summonDeviceResult')->with($deviceId)->andReturn(['is_online' => true]);

        $this->driverMock->shouldReceive('refreshObject')->once()->with($deviceId, $parentPath)->andReturn(true);

        $res = $this->service->updateWanConnection($deviceId, $fullPath, [
            'mode' => 'pppoe_route',
            'vlan_enabled' => true,
            'vlan_id' => 200,
            'service_list' => 'INTERNET',
            'nat_enabled' => true,
            'username' => 'user1',
            'custom_binding' => $bindString,
        ], $this->user->id);

        $this->assertTrue($res['success']);
        // The authoritative global port-binding row that already targets this WAN is reused and its
        // LANInterface is declared by the provision script; the read-only inline leaf must not be written.
        $this->assertStringContainsString('wanVal === "' . $fullPath . '"', $capturedScript);
        $this->assertStringContainsString('declare(target + ".WANInterface", {value: now}, {value: "' . $fullPath . '"});', $capturedScript);
        $this->assertStringContainsString('declare(target + ".LANInterface", {value: now}, {value: "' . $bindString . '"});', $capturedScript);
        $this->assertStringNotContainsString($fullPath . '.X_ZTE-COM_LanInterface"', $capturedScript);
    }

    /** F6201B (V9.3.x) has no X_ZTE-COM_PortBinding row yet: the provision must create it. */
    public function test_update_wan_zte_f6201b_creates_port_binding_row_when_missing(): void
    {
        $deviceId = '202BC1-F6201B-ZTEGDE92340001';
        $parentPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1';
        $fullPath = "{$parentPath}.WANPPPConnection.1";
        $bindString = 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,InternetGatewayDevice.LANDevice.1.WLANConfiguration.1';

        ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => 'ZTEGDE92340001',
            'manufacturer' => 'ZTE',
            'product_class' => 'F6201B',
        ]);

        // Firmware V9.3.10P4N3 exposes the inline binding leaf but no authoritative PortBinding table yet.
        $paramsTree = [
            '_deviceId' => [
                '_Manufacturer' => 'ZTE',
                '_ProductClass' => 'F6201B',
                '_SerialNumber' => 'ZTEGDE92340001',
            ],
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'ConnectionType' => ['_value' => 'IP_Routed', '_type' => 'xsd:string', '_writable' => true],
                                        'NATEnabled' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'Name' => ['_value' => '1_INTERNET_R_VID_100', '_type' => 'xsd:string', '_writable' => true],
                                        'Username' => ['_value' => 'user1', '_type' => 'xsd:string', '_writable' => true],
                                        'Password' => ['_value' => '', '_type' => 'xsd:string', '_writable' => true],
                                        'X_ZTE-COM_ServiceList' => ['_value' => 'INTERNET', '_type' => 'xsd:string', '_writable' => true],
                                        'X_ZTE-COM_LanInterface' => ['_value' => '', '_type' => 'xsd:string', '_writable' => true],
                                        'X_ZTE-COM_VLANEnable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_ZTE-COM_VLANID' => ['_value' => 100, '_type' => 'xsd:unsignedInt', '_writable' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('resolveDeviceId')->with($deviceId)->andReturn($deviceId);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);

        $capturedScript = null;
        $this->driverMock->shouldReceive('upsertProvision')
            ->once()
            ->with("temp_update_wan_{$deviceId}", Mockery::on(function ($s) use (&$capturedScript) {
                $capturedScript = $s;
                return is_string($s);
            }))
            ->andReturn(true);
        $this->driverMock->shouldReceive('addProvisionTask')
            ->once()
            ->with($deviceId, "temp_update_wan_{$deviceId}")
            ->andReturn(true);
        $this->driverMock->shouldReceive('summonDeviceResult')->with($deviceId)->andReturn(['is_online' => true]);
        $this->driverMock->shouldReceive('refreshObject')->once()->with($deviceId, $parentPath)->andReturn(true);

        $res = $this->service->updateWanConnection($deviceId, $fullPath, [
            'mode' => 'pppoe_route',
            'vlan_enabled' => true,
            'vlan_id' => 200,
            'service_list' => 'INTERNET',
            'nat_enabled' => true,
            'username' => 'user1',
            'custom_binding' => $bindString,
        ], $this->user->id);

        $this->assertTrue($res['success']);
        // No row exists yet, so the provision must fall through to creating row 1 and bind the WAN to it.
        $this->assertStringContainsString('target = "InternetGatewayDevice.X_ZTE-COM_PortBinding." + (maxIdx + 1);', $capturedScript);
        $this->assertStringContainsString('declare(target, {path: 1}, {path: 1});', $capturedScript);
        $this->assertStringContainsString('declare(target + ".WANInterface", {value: now}, {value: "' . $fullPath . '"});', $capturedScript);
        $this->assertStringContainsString('declare(target + ".LANInterface", {value: now}, {value: "' . $bindString . '"});', $capturedScript);
        $this->assertStringContainsString('declare("' . $fullPath . '.X_ZTE-COM_VLANID", {value: now}, {value: 200});', $capturedScript);
    }

    /** ZTE F6201B bridge WAN: binding must also be written to the TR-098 Layer2Bridging model. */
    public function test_update_wan_zte_bridge_writes_layer2bridging_port_enable(): void
    {
        $deviceId = '202BC1-F6201B-ZTEGDE9234BRDG';
        $parentPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1';
        $fullPath = "{$parentPath}.WANPPPConnection.1";

        ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => 'ZTEGDE9234BRDG',
            'manufacturer' => 'ZTE',
            'product_class' => 'F6201B',
        ]);

        // Web UI mapping: DEV.BRIDGING.BR1.BRPORT2..13 = LAN1-4 + SSID1-8, BRPORT1 reserved, BRPORT14 WAN uplink.
        $ports = [];
        for ($i = 1; $i <= 14; $i++) {
            $ports[(string) $i] = [
                'PortName' => ['_value' => "BRPORT{$i}", '_type' => 'xsd:string', '_writable' => true],
                'PortEnable' => ['_value' => ($i === 1), '_type' => 'xsd:boolean', '_writable' => true],
            ];
        }

        $paramsTree = [
            '_deviceId' => [
                '_Manufacturer' => 'ZTE',
                '_ProductClass' => 'F6201B',
                '_SerialNumber' => 'ZTEGDE9234BRDG',
            ],
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'ConnectionType' => ['_value' => 'PPPoE_Bridged', '_type' => 'xsd:string', '_writable' => true],
                                        'NATEnabled' => ['_value' => false, '_type' => 'xsd:boolean', '_writable' => true],
                                        'Name' => ['_value' => '1_INTERNET_B_VID_100', '_type' => 'xsd:string', '_writable' => true],
                                        'X_ZTE-COM_ServiceList' => ['_value' => 'OTHER', '_type' => 'xsd:string', '_writable' => true],
                                        'X_ZTE-COM_LanInterface' => ['_value' => '', '_type' => 'xsd:string', '_writable' => false],
                                        'X_ZTE-COM_VLANEnable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_ZTE-COM_VLANID' => ['_value' => 100, '_type' => 'xsd:unsignedInt', '_writable' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'Layer2Bridging' => [
                    'Bridge' => [
                        '1' => [
                            'BridgeName' => ['_value' => 'BR1', '_type' => 'xsd:string'],
                            'Port' => $ports,
                        ],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('resolveDeviceId')->with($deviceId)->andReturn($deviceId);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);

        $capturedScript = null;
        $this->driverMock->shouldReceive('upsertProvision')
            ->once()
            ->with("temp_update_wan_{$deviceId}", Mockery::on(function ($s) use (&$capturedScript) {
                $capturedScript = $s;
                return is_string($s);
            }))
            ->andReturn(true);
        $this->driverMock->shouldReceive('addProvisionTask')
            ->once()
            ->with($deviceId, "temp_update_wan_{$deviceId}")
            ->andReturn(true);
        $this->driverMock->shouldReceive('summonDeviceResult')->with($deviceId)->andReturn(['is_online' => true]);
        $this->driverMock->shouldReceive('refreshObject')->once()->with($deviceId, $parentPath)->andReturn(true);

        $bindString = 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,'
            . 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.2,'
            . 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.3,'
            . 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.4,'
            . 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1';

        $res = $this->service->updateWanConnection($deviceId, $fullPath, [
            'mode' => 'bridge_ppp',
            'vlan_enabled' => true,
            'vlan_id' => 100,
            'service_list' => 'OTHER',
            'nat_enabled' => false,
            'custom_binding' => $bindString,
        ], $this->user->id);

        $this->assertTrue($res['success']);
        // LAN1-4 -> BRPORT2-5 and SSID1 -> BRPORT6 enabled.
        foreach ([2, 3, 4, 5, 6] as $p) {
            $this->assertStringContainsString(
                'declare("InternetGatewayDevice.Layer2Bridging.Bridge.1.Port.' . $p . '.PortEnable", {value: now}, {value: true});',
                $capturedScript
            );
        }
        // Unselected Wi-Fi SSID2-8 -> BRPORT7-13 stay disabled.
        foreach ([7, 13] as $p) {
            $this->assertStringContainsString(
                'declare("InternetGatewayDevice.Layer2Bridging.Bridge.1.Port.' . $p . '.PortEnable", {value: now}, {value: false});',
                $capturedScript
            );
        }
        // Reserved BRPORT1 and the WAN uplink BRPORT14 are never touched.
        $this->assertStringNotContainsString('Bridge.1.Port.1.PortEnable', $capturedScript);
        $this->assertStringNotContainsString('Bridge.1.Port.14.PortEnable', $capturedScript);
    }

    public function test_update_wan_recreates_non_tr069_when_vlan_path_is_readonly_and_protects_tr069(): void
    {
        $deviceId = 'FHTT-HG6145D2-FHTT99887766';
        $parentPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2';
        $fullPath = "{$parentPath}.WANPPPConnection.1";

        ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => 'FHTT99887766',
            'manufacturer' => 'FiberHome',
        ]);

        $readonlyTree = [
            '_deviceId' => [
                '_Manufacturer' => 'FiberHome',
                '_ProductClass' => 'HG6145D2',
                '_SerialNumber' => 'FHTT99887766',
            ],
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '2' => [
                                'X_FH_WANGponLinkConfig' => [
                                    'VLANIDMark' => ['_value' => 100, '_type' => 'xsd:unsignedInt', '_writable' => false],
                                ],
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_FH_ServiceList' => ['_value' => 'INTERNET', '_type' => 'xsd:string', '_writable' => true],
                                        'Username' => ['_value' => 'cust1', '_type' => 'xsd:string', '_writable' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('resolveDeviceId')->with($deviceId)->andReturn($deviceId);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($readonlyTree);
        $this->driverMock->shouldReceive('upsertProvision')
            ->once()
            ->with("temp_recreate_wan_{$deviceId}", Mockery::type('string'))
            ->andReturn(true);
        $this->driverMock->shouldReceive('addProvisionTask')
            ->once()
            ->with($deviceId, "temp_recreate_wan_{$deviceId}")
            ->andReturn(true);
        $this->driverMock->shouldReceive('summonDeviceResult')->with($deviceId)->andReturn(['is_online' => true]);
        $this->driverMock->shouldReceive('refreshObject')->with($deviceId, $parentPath)->andReturn(true);

        $res = $this->service->updateWanConnection($deviceId, $fullPath, [
            'mode' => 'pppoe_route',
            'vlan_enabled' => true,
            'vlan_id' => 200,
            'service_list' => 'INTERNET',
            'nat_enabled' => true,
            'username' => 'cust1',
        ], $this->user->id);

        $this->assertTrue($res['success']);
        $this->assertStringContainsString('Provision GenieACS', $res['message']);

        // TR-069 WAN must NOT be recreated when VLAN is read-only
        $readonlyTree['InternetGatewayDevice']['WANDevice']['1']['WANConnectionDevice']['2']['WANPPPConnection']['1']['X_FH_ServiceList']['_value'] = 'TR069,INTERNET';
        $driver2 = Mockery::mock(GenieACSDriver::class);
        $driver2->shouldReceive('resolveDeviceId')->with($deviceId)->andReturn($deviceId);
        $driver2->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($readonlyTree);
        $driver2->shouldNotReceive('upsertProvision');
        $service2 = new AcsWanManagerService($driver2);

        $resTr069 = $service2->updateWanConnection($deviceId, $fullPath, [
            'mode' => 'pppoe_route',
            'vlan_enabled' => true,
            'vlan_id' => 200,
            'service_list' => 'TR069,INTERNET',
            'nat_enabled' => true,
            'username' => 'cust1',
        ], $this->user->id);

        $this->assertFalse($resTr069['success']);
        $this->assertStringContainsString('TR-069', $resTr069['message']);
    }

    public function test_update_wan_supports_tr181_vlan_termination_and_parser_reads_it(): void
    {
        $deviceId = 'TR181-ROUTER-001';
        $fullPath = 'Device.PPP.Interface.1';
        $vlanTermPath = 'Device.Ethernet.VLANTermination.1';

        ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => 'TR1810001',
            'manufacturer' => 'Generic',
        ]);

        $tr181Tree = [
            'Device' => [
                'PPP' => [
                    'Interface' => [
                        '1' => [
                            'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                            'Name' => ['_value' => 'wan_pppoe', '_type' => 'xsd:string', '_writable' => true],
                            'Username' => ['_value' => 'tr181user', '_type' => 'xsd:string', '_writable' => true],
                            'LowerLayers' => ['_value' => 'Device.Ethernet.VLANTermination.1.', '_type' => 'xsd:string'],
                        ],
                    ],
                ],
                'Ethernet' => [
                    'VLANTermination' => [
                        '1' => [
                            'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                            'VLANID' => ['_value' => 100, '_type' => 'xsd:unsignedInt', '_writable' => true],
                        ],
                    ],
                ],
            ],
        ];

        $wans = \App\Services\ACS\AcsTelemetryParser::parseWanTree($tr181Tree, 'generic');
        $this->assertCount(1, $wans);
        $this->assertEquals(100, $wans[0]['vlan']);

        $this->driverMock->shouldReceive('resolveDeviceId')->with($deviceId)->andReturn($deviceId);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($tr181Tree);

        $capturedParams = null;
        $capturedOverrides = null;
        $this->driverMock->shouldReceive('setParameterValues')
            ->once()
            ->with(
                $deviceId,
                Mockery::on(function ($p) use (&$capturedParams) {
                    $capturedParams = $p;
                    return true;
                }),
                Mockery::on(function ($o) use (&$capturedOverrides) {
                    $capturedOverrides = $o;
                    return true;
                })
            )
            ->andReturn(true);

        $this->driverMock->shouldReceive('refreshObject')->with($deviceId, $fullPath)->andReturn(true);
        $this->driverMock->shouldReceive('refreshObject')->with($deviceId, $vlanTermPath)->andReturn(true);

        $res = $this->service->updateWanConnection($deviceId, $fullPath, [
            'mode' => 'pppoe_route',
            'vlan_enabled' => true,
            'vlan_id' => 305,
            'username' => 'tr181user',
            'nat_enabled' => true,
        ], $this->user->id);

        $this->assertTrue($res['success']);
        $this->assertSame(305, $capturedParams["{$vlanTermPath}.VLANID"]);
        $this->assertSame(true, $capturedParams["{$vlanTermPath}.Enable"]);
        $this->assertSame('xsd:unsignedInt', $capturedOverrides["{$vlanTermPath}.VLANID"]);
    }

    public function test_parse_and_update_f663nv3a_ct_com_vlan_service_and_lan_bind(): void
    {
        $deviceId = 'F814FE-F663NV3A-ZICGA577D0E1';
        $parentPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.3';
        $fullPath = "{$parentPath}.WANPPPConnection.1";

        ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => 'ZICGA577D0E1',
            'manufacturer' => 'ZICG',
            'product_class' => 'F663NV3A',
        ]);

        $ctTree = [
            '_deviceId' => [
                '_Manufacturer' => 'ZICG',
                '_ProductClass' => 'F663NV3A',
                '_SerialNumber' => 'ZICGA577D0E1',
            ],
            'InternetGatewayDevice' => [
                'LANDevice' => [
                    '1' => [
                        'LANEthernetInterfaceConfig' => [
                            '1' => ['Status' => ['_value' => 'Up']],
                            '2' => ['Status' => ['_value' => 'Up']],
                        ],
                    ],
                ],
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '3' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'ConnectionType' => ['_value' => 'IP_Routed', '_type' => 'xsd:string', '_writable' => true],
                                        'NATEnabled' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'Name' => ['_value' => '2_INTERNET_R_VID_200', '_type' => 'xsd:string', '_writable' => true],
                                        'Username' => ['_value' => 'Sanip_Lela', '_type' => 'xsd:string', '_writable' => true],
                                        'X_CT-COM_ServiceList' => ['_value' => 'INTERNET', '_type' => 'xsd:string', '_writable' => true],
                                        'X_CT-COM_LanInterface' => [
                                            '_value' => 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.2,InternetGatewayDevice.LANDevice.1.WLANConfiguration.1,InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1',
                                            '_type' => 'xsd:string',
                                            '_writable' => true,
                                        ],
                                        'X_CT-COM_VLANMode' => ['_value' => 'TAG', '_type' => 'xsd:string', '_writable' => true],
                                        'X_CT-COM_VLANID' => ['_value' => 200, '_type' => 'xsd:unsignedInt', '_writable' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $wans = \App\Services\ACS\AcsTelemetryParser::parseWanTree($ctTree, 'zte');
        $this->assertCount(1, $wans);
        $this->assertEquals('INTERNET', $wans[0]['service_list']);
        $this->assertStringContainsString('LANEthernetInterfaceConfig.2', $wans[0]['port_bind']);
        $this->assertEquals(200, $wans[0]['vlan']);

        $bindings = \App\Services\ACS\AcsPortBindingEngine::discover($ctTree, $wans, 'zte');
        $this->assertTrue($bindings['ports']['LAN1']['is_bound']);
        $this->assertTrue($bindings['ports']['LAN2']['is_bound']);

        $this->driverMock->shouldReceive('resolveDeviceId')->with($deviceId)->andReturn($deviceId);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($ctTree);

        $capturedScript = null;
        $this->driverMock->shouldReceive('upsertProvision')
            ->once()
            ->with("temp_update_wan_{$deviceId}", Mockery::on(function ($s) use (&$capturedScript) {
                $capturedScript = $s;
                return is_string($s);
            }))
            ->andReturn(true);
        $this->driverMock->shouldReceive('addProvisionTask')
            ->once()
            ->with($deviceId, "temp_update_wan_{$deviceId}")
            ->andReturn(true);
        $this->driverMock->shouldReceive('summonDeviceResult')->with($deviceId)->andReturn(['is_online' => true]);

        $this->driverMock->shouldReceive('refreshObject')->with($deviceId, $parentPath)->andReturn(true);

        $res = $this->service->updateWanConnection($deviceId, $fullPath, [
            'mode' => 'pppoe_route',
            'vlan_enabled' => true,
            'vlan_id' => 20,
            'service_list' => 'INTERNET',
            'nat_enabled' => true,
            'username' => 'Sanip_Lela',
            'bind_lan' => [1, 2],
            'bind_wlan' => [1],
        ], $this->user->id);

        $this->assertTrue($res['success']);
        // ZTE VLAN / service-list / binding edits are declared via a GenieACS provision so a single
        // rejected leaf can no longer roll back the whole batch.
        $this->assertStringContainsString('declare("' . $fullPath . '.X_CT-COM_VLANID", {value: now}, {value: 20});', $capturedScript);
        $this->assertStringContainsString('declare("' . $fullPath . '.X_CT-COM_VLANMode", {value: now}, {value: "TAG"});', $capturedScript);
        $this->assertStringContainsString('declare("' . $fullPath . '.X_CT-COM_ServiceList", {value: now}, {value: "INTERNET"});', $capturedScript);
        $this->assertStringContainsString('declare("' . $fullPath . '.X_CT-COM_LanInterface", {value: now}, {value: "', $capturedScript);
        $this->assertStringNotContainsString($fullPath . '.X_ZTE-COM_VLANID"', $capturedScript);
        $this->assertStringNotContainsString($fullPath . '.X_ZTE-COM_VLANEnable"', $capturedScript);
    }

    public function test_http_202_with_genieacs_fault_triggers_recreate_fallback(): void
    {
        // Huawei ONT: exercises the legacy setParameterValues path (ZTE now routes through a provision).
        $deviceId = '485754-EG8141H5-HWTC6655AABB';
        $parentPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.3';
        $fullPath = "{$parentPath}.WANPPPConnection.1";

        ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => 'HWTC6655AABB',
            'manufacturer' => 'Huawei',
            'product_class' => 'EG8141H5',
        ]);

        $tree = [
            '_deviceId' => [
                '_Manufacturer' => 'Huawei',
                '_ProductClass' => 'EG8141H5',
                '_SerialNumber' => 'HWTC6655AABB',
            ],
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '3' => [
                                'WANEthernetLinkConfig' => [
                                    'X_HW_VLAN' => ['_value' => 200, '_type' => 'xsd:unsignedInt', '_writable' => true],
                                ],
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_HW_SERVICELIST' => ['_value' => 'INTERNET', '_type' => 'xsd:string', '_writable' => true],
                                        'X_HW_VLAN' => ['_value' => 200, '_type' => 'xsd:unsignedInt', '_writable' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $recreateProvisionCalled = false;
        \Illuminate\Support\Facades\Http::fake([
            '*/devices?query=*' => \Illuminate\Support\Facades\Http::response([array_merge($tree, ['_id' => $deviceId])], 200),
            '*/devices/*/tasks?connection_request' => function (\Illuminate\Http\Client\Request $request) {
                $body = $request->data();
                if (($body['name'] ?? '') === 'setParameterValues') {
                    return \Illuminate\Support\Facades\Http::response(['_id' => 'task_set_202'], 202);
                }
                return \Illuminate\Support\Facades\Http::response(['_id' => 'task_other_200'], 200);
            },
            '*/devices/*/tasks' => \Illuminate\Support\Facades\Http::response([
                [
                    '_id' => 'task_set_202',
                    'name' => 'setParameterValues',
                    'fault' => [
                        'code' => 'cwmp.9008',
                        'message' => 'Attempt to set a non-writable parameter',
                    ],
                ],
            ], 200),
            '*/faults*' => \Illuminate\Support\Facades\Http::response([], 200),
            '*/provisions/*' => function (\Illuminate\Http\Client\Request $request) use (&$recreateProvisionCalled) {
                if (str_contains($request->url(), 'temp_recreate_wan_')) {
                    $recreateProvisionCalled = true;
                }
                return \Illuminate\Support\Facades\Http::response('', 200);
            },
        ]);

        $realDriver = new GenieACSDriver();
        $realService = new AcsWanManagerService($realDriver);

        $res = $realService->updateWanConnection($deviceId, $fullPath, [
            'mode' => 'pppoe_route',
            'vlan_enabled' => true,
            'vlan_id' => 20,
            'service_list' => 'INTERNET',
            'nat_enabled' => true,
            'username' => 'Sanip_Lela',
        ], $this->user->id);

        $this->assertTrue($res['success']);
        $this->assertTrue($recreateProvisionCalled);
        $this->assertStringContainsString('buat ulang WAN', $res['message']);
    }

    /** Read-back: a queued dispatch the CPE never applied must not be reported as success. */
    public function test_port_binding_readback_flags_mismatch_when_device_ignores_write(): void
    {
        $deviceId = '202BC1-F6201B-ZTEGDE9234MISM';
        $fullPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1';
        $bindString = 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,'
            . 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1';

        // Post-write tree: the inline binding leaf stayed empty and no Layer2Bridging tree exists.
        $paramsTree = [
            '_lastInform' => now()->toIso8601String(),
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_ZTE-COM_LanInterface' => ['_value' => '', '_type' => 'xsd:string', '_writable' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('waitForTasksCompletion')->andReturn(true);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);

        $verify = $this->invokePrivate('verifyPortBindingApplied', [$deviceId, $fullPath, $bindString, 'zte', time()]);
        $this->assertSame('mismatch', $verify['state']);
        $this->assertSame(['lan' => [1], 'wlan' => [1]], $verify['desired']);
        $this->assertSame('(kosong)', $verify['actual_label']);

        // The wrapper must surface the ignored write as a real error instead of a false success.
        $res = $this->invokePrivate('applyPortBindingReadBack', [
            ['success' => true, 'status' => 'pending_verification', 'message' => 'Dikirim ke GenieACS.'],
            $deviceId, $fullPath, $bindString, 'zte', time(),
        ]);

        $this->assertFalse($res['success']);
        $this->assertSame('failed', $res['status']);
        $this->assertStringContainsString('TIDAK diterapkan', $res['message']);
    }

    /**
     * ZTE keeps the authoritative binding in the global X_ZTE-COM_PortBinding table while the inline
     * X_ZTE-COM_LanInterface leaf stays empty (read-only), so the empty leaf must not mask it.
     */
    public function test_port_binding_readback_reads_zte_global_table_when_inline_leaf_is_empty(): void
    {
        $deviceId = '202BC1-F6201B-ZTEGDE9234TBL';
        $fullPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1';
        $bindString = 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,'
            . 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.2,'
            . 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.3,'
            . 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.4,'
            . 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1';

        $paramsTree = [
            '_lastInform' => now()->toIso8601String(),
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_ZTE-COM_LanInterface' => ['_value' => '', '_type' => 'xsd:string', '_writable' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'X_ZTE-COM_PortBinding' => [
                    '1' => [
                        'WANInterface' => ['_value' => $fullPath, '_type' => 'xsd:string'],
                        'LANInterface' => [
                            '_value' => 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,'
                                . 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.2,'
                                . 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.3,'
                                . 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.4,'
                                . 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1',
                            '_type' => 'xsd:string',
                        ],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('waitForTasksCompletion')->andReturn(true);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);

        $verify = $this->invokePrivate('verifyPortBindingApplied', [$deviceId, $fullPath, $bindString, 'zte', time()]);
        $this->assertSame('applied', $verify['state']);
        $this->assertSame('LAN1, LAN2, LAN3, LAN4, SSID1', $verify['actual_label']);

        $res = $this->invokePrivate('applyPortBindingReadBack', [
            ['success' => true, 'status' => 'pending_verification', 'message' => 'Dikirim ke GenieACS.'],
            $deviceId, $fullPath, $bindString, 'zte', time(),
        ]);

        $this->assertTrue($res['success']);
        $this->assertNotSame('failed', $res['status']);
        $this->assertStringNotContainsString('TIDAK diterapkan', $res['message']);
    }

    /** A bind leaf present but never reported (incomplete Inform) is pending, not a rejection. */
    public function test_port_binding_readback_defers_when_leaf_has_no_reported_value(): void
    {
        $deviceId = '000AC2-HG6145D2-FHTTUNREPORTED';
        $fullPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANIPConnection.1';
        $bindString = 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1';
        // The WAN holds a physical-port binding leaf but the ONU never reported a value for it.
        $paramsTree = [
            '_lastInform' => now()->toIso8601String(),
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANIPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_FH_LanInterface' => ['_object' => false, '_writable' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('waitForTasksCompletion')->andReturn(true);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);

        $verify = $this->invokePrivate('verifyPortBindingApplied', [$deviceId, $fullPath, $bindString, 'fiberhome', time()]);
        $this->assertSame('stale', $verify['state']);

        $res = $this->invokePrivate('applyPortBindingReadBack', [
            ['success' => true, 'status' => 'pending_verification', 'message' => 'Dikirim ke GenieACS.'],
            $deviceId, $fullPath, $bindString, 'fiberhome', time(),
        ]);
        $this->assertTrue($res['success']);
        $this->assertSame('pending_verification', $res['status']);
        $this->assertStringContainsString('menunggu Inform', $res['message']);
    }

    /** ZTE F6201B realises binding via Layer2Bridging, so the read-back must use the bridge ports. */
    public function test_port_binding_readback_reads_layer2bridging_membership(): void
    {
        $deviceId = '202BC1-F6201B-ZTEGDE9234L2B';
        $fullPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1';
        $bindString = 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,'
            . 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.2,'
            . 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.3,'
            . 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.4,'
            . 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1';

        // BRPORT2-5 (LAN1-4) and BRPORT6 (SSID1) enabled; reserved BRPORT1 and uplink BRPORT14 ignored.
        $ports = [];
        for ($i = 1; $i <= 14; $i++) {
            $ports[(string) $i] = [
                'PortName' => ['_value' => "BRPORT{$i}", '_type' => 'xsd:string', '_writable' => true],
                'PortEnable' => ['_value' => in_array($i, [2, 3, 4, 5, 6], true), '_type' => 'xsd:boolean', '_writable' => true],
            ];
        }

        $paramsTree = [
            '_lastInform' => now()->toIso8601String(),
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_ZTE-COM_LanInterface' => ['_value' => '', '_type' => 'xsd:string', '_writable' => false],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'Layer2Bridging' => [
                    'Bridge' => [
                        '1' => [
                            'BridgeName' => ['_value' => 'BR1', '_type' => 'xsd:string'],
                            'Port' => $ports,
                        ],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('waitForTasksCompletion')->andReturn(true);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);

        $verify = $this->invokePrivate('verifyPortBindingApplied', [$deviceId, $fullPath, $bindString, 'zte', time()]);
        $this->assertSame('applied', $verify['state']);
        $this->assertSame(['lan' => [1, 2, 3, 4], 'wlan' => [1]], $verify['actual']);
    }

    /** Without an Inform since the write the read-back is inconclusive -> pending, never failed. */
    public function test_port_binding_readback_defers_when_device_has_not_informed_since_write(): void
    {
        $deviceId = '202BC1-F6201B-ZTEGDE9234STALE';
        $fullPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1';
        $bindString = 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1';

        $paramsTree = [
            '_lastInform' => now()->subMinutes(10)->toIso8601String(),
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_ZTE-COM_LanInterface' => ['_value' => '', '_type' => 'xsd:string', '_writable' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('waitForTasksCompletion')->andReturn(true);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);

        $res = $this->invokePrivate('applyPortBindingReadBack', [
            ['success' => true, 'status' => 'pending_verification', 'message' => 'Dikirim ke GenieACS.'],
            $deviceId, $fullPath, $bindString, 'zte', time(),
        ]);

        $this->assertTrue($res['success']);
        $this->assertSame('pending_verification', $res['status']);
        $this->assertStringContainsString('menunggu Inform', $res['message']);
    }

    /** No binding selection (or an already-failed dispatch) must be left untouched by the read-back. */
    public function test_port_binding_readback_is_noop_without_a_binding_selection(): void
    {
        $failed = $this->invokePrivate('applyPortBindingReadBack', [
            ['success' => false, 'status' => 'failed', 'message' => 'Gagal kirim.'],
            'dev-1', 'path', 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1', 'zte', time(),
        ]);
        $this->assertFalse($failed['success']);
        $this->assertSame('failed', $failed['status']);

        $empty = $this->invokePrivate('applyPortBindingReadBack', [
            ['success' => true, 'status' => 'pending_verification', 'message' => 'Dikirim.'],
            'dev-1', 'path', '', 'zte', time(),
        ]);
        $this->assertTrue($empty['success']);
        $this->assertSame('pending_verification', $empty['status']);
        $this->assertSame('Dikirim.', $empty['message']);
    }

    /**
     * Adding a WAN on ZTE F672Y where X_ZTE-COM_LanInterface is read-only, X_ZTE-COM_PortBind is
     * absent, X_ZTE-COM_VLANEnable is xsd:boolean, and WANConnectionDevice lacks X_ZTE-COM_VLANID:
     * must skip unsupported inline leaves, honour boolean VLANEnable, reuse pre-created slot, and
     * reconcile InternetGatewayDevice.X_ZTE-COM_PortBinding.{n} via zteTarget reuse/create.
     */
    public function test_add_wan_zte_f672y_filters_readonly_inline_leaves_and_reconciles_port_binding_table(): void
    {
        $deviceId = '202BC1-F672Y-ZTEG11223344';

        ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => 'ZTEG11223344',
            'manufacturer' => 'ZTE',
            'product_class' => 'F672Y',
        ]);

        $paramsTree = [
            '_deviceId' => [
                '_Manufacturer' => 'ZTE',
                '_ProductClass' => 'F672Y',
                '_SerialNumber' => 'ZTEG11223344',
            ],
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_ZTE-COM_ServiceList' => ['_value' => 'TR069', '_type' => 'xsd:string', '_writable' => true],
                                        'X_ZTE-COM_VLANEnable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_ZTE-COM_VLANID' => ['_value' => 100, '_type' => 'xsd:unsignedInt', '_writable' => true],
                                        'X_ZTE-COM_LanInterface' => ['_value' => '', '_type' => 'xsd:string', '_writable' => false],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'X_ZTE-COM_PortBinding' => [
                    '1' => [
                        'WANInterface' => ['_value' => 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.', '_type' => 'xsd:string'],
                        'LANInterface' => ['_value' => '', '_type' => 'xsd:string'],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('resolveDeviceId')->with($deviceId)->andReturn($deviceId);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);
        $this->driverMock->shouldReceive('addObject')->andReturn(true);

        $capturedSetParams = [];
        $this->driverMock->shouldReceive('setParameterValues')
            ->once()
            ->with($deviceId, Mockery::on(function ($p) use (&$capturedSetParams) {
                $capturedSetParams = $p;
                return true;
            }))
            ->andReturn(true);

        $capturedScript = null;
        $this->driverMock->shouldReceive('upsertProvision')
            ->once()
            ->with(Mockery::type('string'), Mockery::on(function ($s) use (&$capturedScript) {
                $capturedScript = $s;
                return is_string($s);
            }))
            ->andReturn(true);
        $this->driverMock->shouldReceive('addProvisionTask')->once()->andReturn(true);
        $this->driverMock->shouldReceive('summonDeviceResult')->andReturn(['is_online' => true]);

        $res = $this->service->addWanConnection($deviceId, [
            'mode' => 'pppoe_route',
            'username' => 'f672y_user',
            'password' => 'secret',
            'vlan_enabled' => true,
            'vlan_id' => 220,
            'nat_enabled' => true,
            'service_list' => 'INTERNET',
            'bind_lan' => [1, 2, 3, 4],
            'bind_wlan' => [1],
        ], $this->user->id);

        $this->assertTrue($res['success'], json_encode($res));

        $byPath = [];
        $typesByPath = [];
        foreach ($capturedSetParams as $entry) {
            $byPath[$entry[0]] = $entry[1];
            $typesByPath[$entry[0]] = $entry[2] ?? null;
        }

        $targetBase = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2';
        $targetFull = "{$targetBase}.WANPPPConnection.1";

        // Read-only / missing inline leaves and absent parent VLAN leaf must NOT be sent.
        $this->assertArrayNotHasKey("{$targetFull}.X_ZTE-COM_LanInterface", $byPath);
        $this->assertArrayNotHasKey("{$targetFull}.X_ZTE-COM_PortBind", $byPath);
        $this->assertArrayNotHasKey("{$targetBase}.X_ZTE-COM_VLANID", $byPath);

        // X_ZTE-COM_VLANEnable must match existing xsd:boolean type.
        $this->assertSame(true, $byPath["{$targetFull}.X_ZTE-COM_VLANEnable"] ?? null);
        $this->assertSame('xsd:boolean', $typesByPath["{$targetFull}.X_ZTE-COM_VLANEnable"] ?? null);

        // Provision script must skip unsupported inline leaves, use boolean VLANEnable, reuse slot,
        // and reconcile X_ZTE-COM_PortBinding.{n} safely.
        $this->assertNotNull($capturedScript);
        $this->assertStringNotContainsString('X_ZTE-COM_LanInterface', $capturedScript);
        $this->assertStringNotContainsString('X_ZTE-COM_PortBind"', $capturedScript);
        $this->assertStringNotContainsString('basePath + ".X_ZTE-COM_VLANID"', $capturedScript);
        $this->assertStringContainsString('pppPath + ".X_ZTE-COM_VLANEnable", {value: now}, {value: true}', $capturedScript);
        $this->assertStringContainsString('let targetFull = "' . $targetFull . '";', $capturedScript);
        $this->assertStringContainsString('let zteBindings = declare("InternetGatewayDevice.X_ZTE-COM_PortBinding.*", {path: 1});', $capturedScript);
        $this->assertStringContainsString('if (!isNaN(bIdx) && bIdx > zteMaxIdx)', $capturedScript);
        $this->assertStringContainsString('replace(/\.+$/, "")', $capturedScript);
        $this->assertStringContainsString('declare(zteTarget + ".LANInterface", {value: now},', $capturedScript);
    }

    /**
     * When ZTE uses X_CT-COM_* leaves on existing connections (e.g. F663NV3A), addWanConnection()
     * must emit X_CT-COM_VLANID / X_CT-COM_VLANMode / X_CT-COM_ServiceList / X_CT-COM_LanInterface.
     */
    public function test_add_wan_zte_ct_com_variant_uses_ct_com_leaves(): void
    {
        $deviceId = 'F814FE-F663NV3A-ZICGA577D0FF';

        ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => 'ZICGA577D0FF',
            'manufacturer' => 'ZICG',
            'product_class' => 'F663NV3A',
        ]);

        $paramsTree = [
            '_deviceId' => [
                '_Manufacturer' => 'ZICG',
                '_ProductClass' => 'F663NV3A',
                '_SerialNumber' => 'ZICGA577D0FF',
            ],
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_CT-COM_VLANID' => ['_value' => 100, '_type' => 'xsd:unsignedInt', '_writable' => true],
                                        'X_CT-COM_VLANMode' => ['_value' => 'TAG', '_type' => 'xsd:string', '_writable' => true],
                                        'X_CT-COM_ServiceList' => ['_value' => 'INTERNET', '_type' => 'xsd:string', '_writable' => true],
                                        'X_CT-COM_LanInterface' => ['_value' => '', '_type' => 'xsd:string', '_writable' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('resolveDeviceId')->with($deviceId)->andReturn($deviceId);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);
        $this->driverMock->shouldReceive('addObject')->andReturn(true);

        $capturedSetParams = [];
        $this->driverMock->shouldReceive('setParameterValues')
            ->once()
            ->with($deviceId, Mockery::on(function ($p) use (&$capturedSetParams) {
                $capturedSetParams = $p;
                return true;
            }))
            ->andReturn(true);

        $capturedScript = null;
        $this->driverMock->shouldReceive('upsertProvision')
            ->once()
            ->with(Mockery::type('string'), Mockery::on(function ($s) use (&$capturedScript) {
                $capturedScript = $s;
                return is_string($s);
            }))
            ->andReturn(true);
        $this->driverMock->shouldReceive('addProvisionTask')->once()->andReturn(true);
        $this->driverMock->shouldReceive('summonDeviceResult')->andReturn(['is_online' => true]);

        $res = $this->service->addWanConnection($deviceId, [
            'mode' => 'pppoe_route',
            'username' => 'ct_user',
            'password' => 'secret',
            'vlan_enabled' => true,
            'vlan_id' => 333,
            'nat_enabled' => true,
            'service_list' => 'INTERNET',
            'bind_lan' => [1, 2],
            'bind_wlan' => [1],
        ], $this->user->id);

        $this->assertTrue($res['success']);
        $byPath = [];
        foreach ($capturedSetParams as $entry) {
            $byPath[$entry[0]] = $entry[1];
        }
        $targetFull = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1';
        $this->assertSame(333, $byPath["{$targetFull}.X_CT-COM_VLANID"] ?? null);
        $this->assertSame('TAG', $byPath["{$targetFull}.X_CT-COM_VLANMode"] ?? null);
        $this->assertArrayHasKey("{$targetFull}.X_CT-COM_LanInterface", $byPath);
        $this->assertArrayNotHasKey("{$targetFull}.X_ZTE-COM_VLANID", $byPath);
        $this->assertStringContainsString('.X_CT-COM_VLANID', $capturedScript);
        $this->assertStringContainsString('.X_CT-COM_LanInterface', $capturedScript);
    }

    /**
     * When ZTE read-back sees no writable inline leaf, no X_ZTE-COM_PortBinding table, and no
     * Layer2Bridging tree, empty read-back must be treated as pending (stale), not a false failure.
     */
    public function test_port_binding_readback_defers_for_zte_when_no_binding_source_exposed(): void
    {
        $deviceId = '202BC1-F672Y-ZTEGNOSRC';
        $fullPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1';
        $bindString = 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,'
            . 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1';

        $paramsTree = [
            '_lastInform' => now()->toIso8601String(),
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '2' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_ZTE-COM_LanInterface' => ['_value' => '', '_type' => 'xsd:string', '_writable' => false],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('waitForTasksCompletion')->andReturn(true);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);

        $verify = $this->invokePrivate('verifyPortBindingApplied', [$deviceId, $fullPath, $bindString, 'zte', time()]);
        $this->assertSame('stale', $verify['state']);

        $res = $this->invokePrivate('applyPortBindingReadBack', [
            ['success' => true, 'status' => 'pending_verification', 'message' => 'Dikirim.'],
            $deviceId, $fullPath, $bindString, 'zte', time(),
        ]);
        $this->assertTrue($res['success']);
        $this->assertSame('pending_verification', $res['status']);
    }

    /** Trailing dots in ZTE X_ZTE-COM_PortBinding.WANInterface must still match read-back verification. */
    public function test_port_binding_readback_matches_zte_table_with_trailing_dot(): void
    {
        $deviceId = '202BC1-F672Y-ZTEGDOT';
        $fullPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1';
        $bindString = 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,'
            . 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1';

        $paramsTree = [
            '_lastInform' => now()->toIso8601String(),
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '2' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'X_ZTE-COM_PortBinding' => [
                    '1' => [
                        'WANInterface' => ['_value' => "{$fullPath}.", '_type' => 'xsd:string'],
                        'LANInterface' => ['_value' => $bindString, '_type' => 'xsd:string'],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('waitForTasksCompletion')->andReturn(true);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);

        $verify = $this->invokePrivate('verifyPortBindingApplied', [$deviceId, $fullPath, $bindString, 'zte', time()]);
        $this->assertSame('applied', $verify['state']);
    }

    /** recreateWanViaProvision for ZTE must wrap VLANEnable in {value: ...} and skip read-only inline leaves. */
    public function test_recreate_wan_zte_uses_valid_declare_syntax_and_filters_readonly_leaves(): void
    {
        $deviceId = '202BC1-F672Y-ZTEGRECREATE';
        $parentPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1';
        $fullPath = "{$parentPath}.WANPPPConnection.1";

        $paramsTree = [
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'X_ZTE-COM_VLANEnable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_ZTE-COM_LanInterface' => ['_value' => '', '_type' => 'xsd:string', '_writable' => false],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $capturedScript = null;
        $this->driverMock->shouldReceive('upsertProvision')
            ->once()
            ->with(Mockery::type('string'), Mockery::on(function ($s) use (&$capturedScript) {
                $capturedScript = $s;
                return is_string($s);
            }))
            ->andReturn(true);
        $this->driverMock->shouldReceive('addProvisionTask')->once()->andReturn(true);
        $this->driverMock->shouldReceive('summonDeviceResult')->andReturn(['is_online' => true]);

        $ok = $this->invokePrivate('recreateWanViaProvision', [
            $deviceId,
            $fullPath,
            $parentPath,
            [
                'mode' => 'pppoe_route',
                'vlan_enabled' => true,
                'vlan_id' => 150,
                'service_list' => 'INTERNET',
                'bind_lan' => [1, 2],
                'bind_wlan' => [1],
            ],
            'zte',
            $paramsTree,
        ]);

        $this->assertTrue($ok);
        $this->assertStringContainsString('X_ZTE-COM_VLANEnable", {value: now}, {value: true}', $capturedScript);
        $this->assertStringNotContainsString('{value: now}, 1);', $capturedScript);
        $this->assertStringNotContainsString('X_ZTE-COM_LanInterface', $capturedScript);
        $this->assertStringNotContainsString('X_ZTE-COM_PortBind"', $capturedScript);
        $this->assertStringContainsString('X_ZTE-COM_PortBinding', $capturedScript);
    }

    /**
     * Huawei bridge_ip (WANIPConnection) must never send ConnectionTrigger (invalid on
     * WANIPConnection, causes cwmp.9002: Internal error) or unexposed NATEnabled.
     */
    public function test_update_wan_huawei_bridge_ip_omits_connection_trigger_and_unexposed_nat(): void
    {
        $deviceId = '00259E-HG8245H5-48575443AAA11122';
        $parentPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2';
        $fullPath = "{$parentPath}.WANIPConnection.1";

        ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => '48575443AAA11122',
            'manufacturer' => 'Huawei',
            'product_class' => 'HG8245H5',
        ]);

        $paramsTree = [
            'InternetGatewayDevice' => [
                'DeviceInfo' => ['Manufacturer' => ['_value' => 'Huawei']],
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '2' => [
                                'WANIPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'ConnectionType' => ['_value' => 'IP_Bridged', '_type' => 'xsd:string', '_writable' => true],
                                        'Name' => ['_value' => '2_INTERNET_B_VID_112', '_type' => 'xsd:string', '_writable' => true],
                                        'X_HW_SERVICELIST' => ['_value' => 'INTERNET', '_type' => 'xsd:string', '_writable' => true],
                                        'X_HW_VLAN' => ['_value' => 112, '_type' => 'xsd:unsignedInt', '_writable' => true],
                                        'X_HW_LANBIND' => [
                                            'Lan1Enable' => ['_value' => false, '_type' => 'xsd:boolean', '_writable' => true],
                                            'Lan2Enable' => ['_value' => false, '_type' => 'xsd:boolean', '_writable' => true],
                                            'Lan3Enable' => ['_value' => false, '_type' => 'xsd:boolean', '_writable' => true],
                                            'Lan4Enable' => ['_value' => false, '_type' => 'xsd:boolean', '_writable' => true],
                                            'SSID1Enable' => ['_value' => false, '_type' => 'xsd:boolean', '_writable' => true],
                                            'SSID5Enable' => ['_value' => false, '_type' => 'xsd:boolean', '_writable' => true],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('resolveDeviceId')->with($deviceId)->andReturn($deviceId);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);

        $captured = [];
        $this->driverMock->shouldReceive('setParameterValues')
            ->once()
            ->andReturnUsing(function ($id, $params) use (&$captured) {
                $captured = $params;
                return true;
            });
        $this->driverMock->shouldReceive('refreshObject')->andReturn(true);

        $res = $this->service->updateWanConnection($deviceId, $fullPath, [
            'mode' => 'bridge_ip',
            'vlan_enabled' => true,
            'vlan_id' => 112,
            'service_list' => 'INTERNET',
            'nat_enabled' => false,
            'bind_lan' => [1, 2, 3, 4],
            'bind_wlan' => [1, 5],
        ], $this->user->id);

        $this->assertTrue($res['success'], json_encode($res));
        $this->assertArrayNotHasKey("{$fullPath}.ConnectionTrigger", $captured);
        $this->assertArrayNotHasKey("{$fullPath}.NATEnabled", $captured);
        $this->assertSame(112, $captured["{$fullPath}.X_HW_VLAN"] ?? null);
        $this->assertTrue($captured["{$fullPath}.X_HW_LANBIND.Lan1Enable"] ?? false);
        $this->assertTrue($captured["{$fullPath}.X_HW_LANBIND.SSID1Enable"] ?? false);
        $this->assertTrue($captured["{$fullPath}.X_HW_LANBIND.SSID5Enable"] ?? false);
    }

    /**
     * When Huawei rejects a combined SetParameterValues batch with cwmp.9002 (Internal error),
     * core WAN edits must be isolated and persisted separately from X_HW_LANBIND.
     */
    public function test_update_wan_huawei_isolates_lanbind_on_cwmp_9002_internal_error(): void
    {
        $deviceId = '00259E-HG8145X6-48575443BBB22233';
        $parentPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2';
        $fullPath = "{$parentPath}.WANIPConnection.1";

        ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => '48575443BBB22233',
            'manufacturer' => 'Huawei',
            'product_class' => 'HG8145X6',
        ]);

        $paramsTree = [
            'InternetGatewayDevice' => [
                'DeviceInfo' => ['Manufacturer' => ['_value' => 'Huawei']],
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '2' => [
                                'WANIPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'ConnectionType' => ['_value' => 'IP_Bridged', '_type' => 'xsd:string', '_writable' => true],
                                        'X_HW_SERVICELIST' => ['_value' => 'INTERNET', '_type' => 'xsd:string', '_writable' => true],
                                        'X_HW_VLAN' => ['_value' => 112, '_type' => 'xsd:unsignedInt', '_writable' => true],
                                        'X_HW_LANBIND' => [
                                            'Lan1Enable' => ['_value' => false, '_type' => 'xsd:boolean', '_writable' => true],
                                            'SSID1Enable' => ['_value' => false, '_type' => 'xsd:boolean', '_writable' => true],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('resolveDeviceId')->with($deviceId)->andReturn($deviceId);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);

        $calls = [];
        $this->driverMock->shouldReceive('setParameterValues')
            ->times(3)
            ->andReturnUsing(function ($id, $params) use (&$calls) {
                $calls[] = $params;
                $hasBind = collect(array_keys($params))->contains(fn ($k) => str_contains($k, '.X_HW_LANBIND.'));
                if ($hasBind) {
                    throw new \Exception('GenieACS Fault (cwmp.9002): Internal error');
                }
                return true;
            });
        $this->driverMock->shouldReceive('refreshObject')->andReturn(true);

        $res = $this->service->updateWanConnection($deviceId, $fullPath, [
            'mode' => 'bridge_ip',
            'vlan_enabled' => true,
            'vlan_id' => 112,
            'service_list' => 'INTERNET',
            'nat_enabled' => false,
            'bind_lan' => [1],
            'bind_wlan' => [1],
        ], $this->user->id);

        $this->assertTrue($res['success'], json_encode($res));
        $this->assertStringContainsString('ditolak firmware', $res['message']);
        $this->assertCount(3, $calls);
        // 2nd call is core-only (no X_HW_LANBIND keys).
        foreach (array_keys($calls[1]) as $key) {
            $this->assertStringNotContainsString('X_HW_LANBIND', $key);
        }
        // 3rd call isolates X_HW_LANBIND only.
        foreach (array_keys($calls[2]) as $key) {
            $this->assertStringContainsString('X_HW_LANBIND.', $key);
        }
    }

    /** renderHuaweiBindDeclares must concatenate pathExpr as a JS string, never dot-access on a string. */
    public function test_render_huawei_bind_declares_uses_valid_js_string_concatenation(): void
    {
        $js = $this->invokePrivate('renderHuaweiBindDeclares', [
            'pppPath',
            ['Lan1Enable' => true, 'SSID1Enable' => false],
        ]);

        $this->assertStringContainsString('declare(pppPath + ".X_HW_LANBIND.Lan1Enable", {value: now}, {value: true});', $js);
        $this->assertStringContainsString('declare(pppPath + ".X_HW_LANBIND.SSID1Enable", {value: now}, {value: false});', $js);
        $this->assertStringNotContainsString('pppPath.X_HW_LANBIND', $js);
    }

    /**
     * Adding a Huawei bridge_ip WAN must omit ConnectionTrigger and unexposed
     * WANEthernetLinkConfig.Mode / VLAN leaves to prevent cwmp.9002.
     */
    public function test_add_wan_huawei_bridge_ip_skips_unexposed_leaves_and_connection_trigger(): void
    {
        $deviceId = '485754-HG8145X6-HWTC99001122';

        ACSDevice::create([
            'device_id' => $deviceId,
            'uuid' => $deviceId,
            'serial_number' => 'HWTC99001122',
            'manufacturer' => 'Huawei',
            'product_class' => 'HG8145X6',
        ]);

        $paramsTree = [
            'InternetGatewayDevice' => [
                'DeviceInfo' => ['Manufacturer' => ['_value' => 'Huawei']],
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANIPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_HW_SERVICELIST' => ['_value' => 'INTERNET', '_type' => 'xsd:string', '_writable' => true],
                                        'X_HW_VLAN' => ['_value' => 112, '_type' => 'xsd:unsignedInt', '_writable' => true],
                                        'X_HW_LANBIND' => [
                                            'Lan1Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                            'SSID1Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('resolveDeviceId')->with($deviceId)->andReturn($deviceId);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);
        $this->driverMock->shouldReceive('addObject')->andReturn(true);

        $capturedSetParams = [];
        $this->driverMock->shouldReceive('setParameterValues')
            ->once()
            ->with($deviceId, Mockery::on(function ($p) use (&$capturedSetParams) {
                $capturedSetParams = $p;
                return true;
            }))
            ->andReturn(true);

        $capturedScript = null;
        $this->driverMock->shouldReceive('upsertProvision')
            ->once()
            ->with(Mockery::type('string'), Mockery::on(function ($s) use (&$capturedScript) {
                $capturedScript = $s;
                return is_string($s);
            }))
            ->andReturn(true);
        $this->driverMock->shouldReceive('addProvisionTask')->once()->andReturn(true);
        $this->driverMock->shouldReceive('summonDeviceResult')->andReturn(['is_online' => true]);

        $res = $this->service->addWanConnection($deviceId, [
            'mode' => 'bridge_ip',
            'vlan_enabled' => true,
            'vlan_id' => 112,
            'nat_enabled' => false,
            'service_list' => 'INTERNET',
            'bind_lan' => [1],
            'bind_wlan' => [1],
        ], $this->user->id);

        $this->assertTrue($res['success']);
        $paths = array_column($capturedSetParams, 0);
        $targetBase = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2';
        $targetFull = "{$targetBase}.WANIPConnection.1";

        $this->assertNotContains("{$targetFull}.ConnectionTrigger", $paths);
        $this->assertNotContains("{$targetBase}.WANEthernetLinkConfig.Mode", $paths);
        $this->assertNotContains("{$targetBase}.WANEthernetLinkConfig.X_HW_VLAN", $paths);
        $this->assertContains("{$targetFull}.X_HW_VLAN", $paths);
        $this->assertContains("{$targetFull}.X_HW_SERVICELIST", $paths);
        $this->assertStringNotContainsString('ConnectionTrigger', $capturedScript);
        $this->assertStringNotContainsString('WANEthernetLinkConfig.Mode', $capturedScript);
        $this->assertStringContainsString('declare(pppPath + ".X_HW_LANBIND.Lan1Enable", {value: now}, {value: true});', $capturedScript);
        $this->assertStringNotContainsString('pppPath.X_HW_LANBIND', $capturedScript);
    }

    /**
     * GenieACSDriver::setParameterValues must accept pre-built triple lists [['path', val, 'xsd:type']]
     * (used by addWanConnection) without turning array indexes 0, 1, 2 into parameter names.
     */
    public function test_genieacs_driver_set_parameter_values_accepts_triple_list(): void
    {
        $sentPayload = null;
        \Illuminate\Support\Facades\Http::fake([
            '*/devices?query=*' => \Illuminate\Support\Facades\Http::response([['_id' => 'dev-triple']], 200),
            '*/devices/*/tasks*' => function (\Illuminate\Http\Client\Request $request) use (&$sentPayload) {
                $sentPayload = $request->data();
                return \Illuminate\Support\Facades\Http::response(['_id' => 't-triple'], 200);
            },
        ]);

        $driver = new GenieACSDriver();
        $ok = $driver->setParameterValues('dev-triple', [
            ['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Enable', true, 'xsd:boolean'],
            ['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.X_ZTE-COM_VLANID', 112, 'xsd:unsignedInt'],
        ]);

        $this->assertTrue($ok);
        $this->assertSame([
            ['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Enable', true, 'xsd:boolean'],
            ['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.X_ZTE-COM_VLANID', 112, 'xsd:unsignedInt'],
        ], $sentPayload['parameterValues'] ?? null);
    }

    /**
     * ZTE provision script must emit Layer2Bridging BEFORE X_ZTE-COM_PortBinding and skip creating
     * a new PortBinding row when the table is explicitly read-only (_writable: false).
     */
    public function test_zte_provision_script_orders_l2b_before_port_binding_and_respects_readonly_table(): void
    {
        $fullPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1';
        $bindString = 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,'
            . 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1';

        $paramsTree = [
            'InternetGatewayDevice' => [
                'X_ZTE-COM_PortBinding' => [
                    '_object' => true,
                    '_writable' => false,
                ],
                'Layer2Bridging' => [
                    'Bridge' => [
                        '1' => [
                            'Port' => [
                                '1' => ['PortName' => ['_value' => 'BRPORT1'], 'PortEnable' => ['_value' => true]],
                                '2' => ['PortName' => ['_value' => 'BRPORT2'], 'PortEnable' => ['_value' => false]],
                                '6' => ['PortName' => ['_value' => 'BRPORT6'], 'PortEnable' => ['_value' => false]],
                                '14' => ['PortName' => ['_value' => 'BRPORT14'], 'PortEnable' => ['_value' => true]],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $script = $this->invokePrivate('buildZteWanProvisionScript', [
            ["{$fullPath}.Enable" => true],
            ["{$fullPath}.Enable" => 'xsd:boolean'],
            $fullPath,
            $bindString,
            $paramsTree,
        ]);

        $this->assertStringContainsString('Layer2Bridging.Bridge.1.Port.2.PortEnable', $script);
        $this->assertStringContainsString('Layer2Bridging.Bridge.1.Port.6.PortEnable', $script);
        $this->assertStringNotContainsString('declare(target, {path: 1}, {path: 1});', $script);

        // When table IS writable, Layer2Bridging must appear before X_ZTE-COM_PortBinding.
        $paramsTree['InternetGatewayDevice']['X_ZTE-COM_PortBinding']['_writable'] = true;
        $writableScript = $this->invokePrivate('buildZteWanProvisionScript', [
            ["{$fullPath}.Enable" => true],
            ["{$fullPath}.Enable" => 'xsd:boolean'],
            $fullPath,
            $bindString,
            $paramsTree,
        ]);

        $l2bPos = strpos($writableScript, 'Layer2Bridging.Bridge.1.Port.2.PortEnable');
        $tblPos = strpos($writableScript, 'X_ZTE-COM_PortBinding.*');
        $this->assertNotFalse($l2bPos);
        $this->assertNotFalse($tblPos);
        $this->assertLessThan($tblPos, $l2bPos);
    }

    /** Mismatch error message must include diagnostic ONU binding source details. */
    public function test_port_binding_readback_includes_source_diagnostics_on_mismatch(): void
    {
        $deviceId = '202BC1-F672Y-ZTEGDIAG';
        $fullPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1';
        $bindString = 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,'
            . 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1';

        $paramsTree = [
            '_lastInform' => now()->toIso8601String(),
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true],
                                        'X_ZTE-COM_LanInterface' => ['_value' => '', '_type' => 'xsd:string', '_writable' => false],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'X_ZTE-COM_PortBinding' => [
                    '_object' => true,
                    '_writable' => true,
                ],
            ],
        ];

        $this->driverMock->shouldReceive('waitForTasksCompletion')->andReturn(true);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);

        $res = $this->invokePrivate('applyPortBindingReadBack', [
            ['success' => true, 'status' => 'pending_verification', 'message' => 'Dikirim.'],
            $deviceId, $fullPath, $bindString, 'zte', time(),
        ]);

        $this->assertFalse($res['success']);
        $this->assertStringContainsString('Sumber ONU:', $res['message']);
        $this->assertStringContainsString('inline X_ZTE-COM_LanInterface=RO', $res['message']);
        $this->assertStringContainsString('tabel X_ZTE-COM_PortBinding (RW, total=0, cocok=0)', $res['message']);
    }

    /** ensureZtePortBindingRow must call addObject and write WANInterface + LANInterface when no row matches. */
    public function test_ensure_zte_port_binding_row_creates_row_via_add_object_when_missing(): void
    {
        $deviceId = '202BC1-F672Y-ZTEGADDROW';
        $fullPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1';
        $bindString = 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,'
            . 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1';

        $paramsTree = [
            'InternetGatewayDevice' => [
                'X_ZTE-COM_PortBinding' => [
                    '_object' => true,
                    '_writable' => true,
                ],
            ],
        ];

        $this->driverMock->shouldReceive('addObject')
            ->once()
            ->with($deviceId, 'InternetGatewayDevice.X_ZTE-COM_PortBinding')
            ->andReturn(['success' => true, 'data' => ['instance' => 3]]);

        $this->driverMock->shouldReceive('setParameterValues')
            ->once()
            ->with(
                $deviceId,
                [
                    'InternetGatewayDevice.X_ZTE-COM_PortBinding.3.WANInterface' => $fullPath,
                    'InternetGatewayDevice.X_ZTE-COM_PortBinding.3.LANInterface' => $bindString,
                ],
                [
                    'InternetGatewayDevice.X_ZTE-COM_PortBinding.3.WANInterface' => 'xsd:string',
                    'InternetGatewayDevice.X_ZTE-COM_PortBinding.3.LANInterface' => 'xsd:string',
                ]
            )
            ->andReturn(true);

        $outcome = $this->invokePrivate('ensureZtePortBindingRow', [
            $deviceId, $fullPath, $bindString, $paramsTree,
        ]);

        $this->assertTrue($outcome['attempted']);
        $this->assertSame(3, $outcome['created_instance']);
        $this->assertNull($outcome['error']);
    }

    /** ensureZtePortBindingRow must preserve trailing-dot convention and update existing matching row without addObject. */
    public function test_ensure_zte_port_binding_row_preserves_trailing_dot_and_reuses_existing_row(): void
    {
        $deviceId = '202BC1-F672Y-ZTEGUPDROW';
        $fullPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1';
        $bindString = 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1';

        $paramsTree = [
            'InternetGatewayDevice' => [
                'X_ZTE-COM_PortBinding' => [
                    '_object' => true,
                    '_writable' => true,
                    '1' => [
                        'WANInterface' => ['_value' => 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANIPConnection.1.'],
                        'LANInterface' => ['_value' => 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.4'],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('addObject')
            ->once()
            ->with($deviceId, 'InternetGatewayDevice.X_ZTE-COM_PortBinding')
            ->andReturn(['success' => true, 'data' => ['instance' => 2]]);

        $this->driverMock->shouldReceive('setParameterValues')
            ->once()
            ->with(
                $deviceId,
                [
                    'InternetGatewayDevice.X_ZTE-COM_PortBinding.2.WANInterface' => "{$fullPath}.",
                    'InternetGatewayDevice.X_ZTE-COM_PortBinding.2.LANInterface' => $bindString,
                ],
                Mockery::type('array')
            )
            ->andReturn(true);

        $outcome = $this->invokePrivate('ensureZtePortBindingRow', [
            $deviceId, $fullPath, $bindString, $paramsTree,
        ]);

        $this->assertSame(2, $outcome['created_instance']);
        $this->assertNull($outcome['error']);

        // When a row already matches, addObject must NOT be called.
        $paramsTree['InternetGatewayDevice']['X_ZTE-COM_PortBinding']['2'] = [
            'WANInterface' => ['_value' => "{$fullPath}."],
            'LANInterface' => ['_value' => ''],
        ];
        $driver2 = Mockery::mock(GenieACSDriver::class);
        $driver2->shouldNotReceive('addObject');
        $driver2->shouldReceive('setParameterValues')
            ->once()
            ->with(
                $deviceId,
                ['InternetGatewayDevice.X_ZTE-COM_PortBinding.2.LANInterface' => $bindString],
                ['InternetGatewayDevice.X_ZTE-COM_PortBinding.2.LANInterface' => 'xsd:string']
            )
            ->andReturn(true);
        $service2 = new AcsWanManagerService($driver2);
        $ref = new \ReflectionMethod($service2, 'ensureZtePortBindingRow');
        $ref->setAccessible(true);
        $outcome2 = $ref->invokeArgs($service2, [$deviceId, $fullPath, $bindString, $paramsTree]);

        $this->assertSame('2', (string) $outcome2['created_instance']);
        $this->assertNull($outcome2['error']);
    }

    /** Diagnostics must display sample WANInterface values when rows exist but none match the WAN. */
    public function test_port_binding_readback_includes_row_samples_when_zero_match(): void
    {
        $deviceId = '202BC1-F672Y-ZTEGSAMPLES';
        $fullPath = 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1';
        $bindString = 'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1';

        $paramsTree = [
            '_lastInform' => now()->toIso8601String(),
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '2' => [
                                'WANPPPConnection' => [
                                    '1' => ['Enable' => ['_value' => true, '_type' => 'xsd:boolean', '_writable' => true]],
                                ],
                            ],
                        ],
                    ],
                ],
                'X_ZTE-COM_PortBinding' => [
                    '_object' => true,
                    '_writable' => true,
                    '1' => [
                        'WANInterface' => ['_value' => 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANIPConnection.1'],
                        'LANInterface' => ['_value' => 'LAN4'],
                    ],
                ],
            ],
        ];

        $this->driverMock->shouldReceive('waitForTasksCompletion')->andReturn(true);
        $this->driverMock->shouldReceive('getDeviceParameters')->with($deviceId)->andReturn($paramsTree);

        $res = $this->invokePrivate('applyPortBindingReadBack', [
            ['success' => true, 'status' => 'pending_verification', 'message' => 'Dikirim.'],
            $deviceId, $fullPath, $bindString, 'zte', time(), 'AddObject gagal contoh',
        ]);

        $this->assertFalse($res['success']);
        $this->assertStringContainsString('[Aksi Tabel: AddObject gagal contoh]', $res['message']);
        $this->assertStringContainsString('total=1, cocok=0, isi: 1=InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANIPConnection.1', $res['message']);
    }

    private function invokePrivate(string $method, array $args = []): mixed
    {
        $ref = new \ReflectionMethod($this->service, $method);
        $ref->setAccessible(true);

        return $ref->invokeArgs($this->service, $args);
    }
}
