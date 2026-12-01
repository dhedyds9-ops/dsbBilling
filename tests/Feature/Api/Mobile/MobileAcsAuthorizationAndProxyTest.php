<?php

namespace Tests\Feature\Api\Mobile;

use App\Enums\UserPermission;
use App\Models\ACS\ACSDevice;
use App\Models\CRM\Contract;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\Onu;
use App\Models\Master\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\ServiceCatalog\Service;
use App\Models\ServiceCatalog\ServiceCatalog;
use App\Models\User;
use App\Models\Workforce\Attendance;
use App\Models\Workforce\WorkOrder;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Mockery;
use Src\Domain\Workforce\Enums\AttendanceStatus;
use Tests\TestCase;

class MobileAcsAuthorizationAndProxyTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch1;
    protected Branch $branch2;
    protected User $adminUser;
    protected User $techBranch1;
    protected User $techBranch2;
    protected User $resellerA;
    protected User $resellerB;
    protected CustomerService $csResellerA;
    protected CustomerService $csResellerB;
    protected CustomerService $csBranch2;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => 'administrator'], ['display_name' => 'Administrator', 'guard_name' => 'web']);
        $techRole = Role::firstOrCreate(['name' => 'teknisi'], ['display_name' => 'Teknisi', 'guard_name' => 'web']);
        $resellerRole = Role::firstOrCreate(['name' => 'reseller'], ['display_name' => 'Mitra Reseller', 'guard_name' => 'web']);

        $this->branch1 = Branch::firstOrCreate(['code' => 'BR-01'], ['name' => 'Cabang Barat']);
        $this->branch2 = Branch::firstOrCreate(['code' => 'BR-02'], ['name' => 'Cabang Timur']);

        $this->adminUser = User::factory()->create([
            'name' => 'Admin Control Center',
            'email' => 'admin_proxy@test.local',
            'is_active' => true,
        ]);
        $this->adminUser->roles()->attach($adminRole->id);

        $this->techBranch1 = User::factory()->create([
            'name' => 'Teknisi Lapangan 1',
            'email' => 'tech1_proxy@test.local',
            'job_function' => 'TECHNICIAN',
            'branch_id' => $this->branch1->id,
            'is_active' => true,
        ]);
        $this->techBranch1->roles()->attach($techRole->id);

        $this->techBranch2 = User::factory()->create([
            'name' => 'Teknisi Lapangan 2',
            'email' => 'tech2_proxy@test.local',
            'job_function' => 'TECHNICIAN',
            'branch_id' => $this->branch2->id,
            'is_active' => true,
        ]);
        $this->techBranch2->roles()->attach($techRole->id);

        Attendance::create([
            'technician_id' => $this->techBranch1->id,
            'date' => today(),
            'checked_in_at' => now()->subHour(),
            'status' => AttendanceStatus::CHECKED_IN,
        ]);

        $this->resellerA = User::factory()->create([
            'name' => 'Mitra Reseller A',
            'email' => 'reseller_a_proxy@test.local',
            'job_function' => 'RESELLER',
            'branch_id' => $this->branch1->id,
            'is_active' => true,
        ]);
        $this->resellerA->roles()->attach($resellerRole->id);

        $this->resellerB = User::factory()->create([
            'name' => 'Mitra Reseller B',
            'email' => 'reseller_b_proxy@test.local',
            'job_function' => 'RESELLER',
            'branch_id' => $this->branch1->id,
            'is_active' => true,
        ]);
        $this->resellerB->roles()->attach($resellerRole->id);

        $catalog = ServiceCatalog::create(['uuid' => (string) Str::uuid(), 'name' => 'Internet']);
        $service = Service::create([
            'uuid' => (string) Str::uuid(),
            'service_catalog_id' => $catalog->id,
            'name' => 'Paket 50M',
            'price' => 200000,
        ]);

        // Reseller A ONU stored in ASCII SN (matches HEX 4648545411112222)
        $custA = Customer::create([
            'code' => 'CUST-PA',
            'name' => 'Pelanggan A',
            'phone' => '0811111111',
            'address' => 'Alamat A',
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch1->id,
            'created_by' => $this->resellerA->id,
        ]);
        $contractA = Contract::create(['customer_id' => $custA->id, 'start_date' => now(), 'created_by' => $this->resellerA->id]);
        $onuA = Onu::create([
            'code' => 'ONU-PA',
            'name' => 'ONT FiberHome A',
            'serial_number' => 'FHTT11112222',
            'branch_id' => $this->branch1->id,
            'reseller_id' => $this->resellerA->id,
            'created_by' => $this->resellerA->id,
        ]);
        $this->csResellerA = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $custA->id,
            'contract_id' => $contractA->id,
            'service_id' => $service->id,
            'username' => 'pppoe_a',
            'password' => 'secret',
            'onu_id' => $onuA->id,
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch1->id,
            'created_by' => $this->resellerA->id,
        ]);

        // Reseller B CPE
        $custB = Customer::create([
            'code' => 'CUST-PB',
            'name' => 'Pelanggan B',
            'phone' => '0822222222',
            'address' => 'Alamat B',
            'reseller_id' => $this->resellerB->id,
            'branch_id' => $this->branch1->id,
            'created_by' => $this->resellerB->id,
        ]);
        $contractB = Contract::create(['customer_id' => $custB->id, 'start_date' => now(), 'created_by' => $this->resellerB->id]);
        $onuB = Onu::create([
            'code' => 'ONU-PB',
            'name' => 'ONT Reseller B',
            'serial_number' => 'ZTEGRESELLERB99',
            'branch_id' => $this->branch1->id,
            'reseller_id' => $this->resellerB->id,
            'created_by' => $this->resellerB->id,
        ]);
        $this->csResellerB = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $custB->id,
            'contract_id' => $contractB->id,
            'service_id' => $service->id,
            'username' => 'pppoe_b',
            'password' => 'secret',
            'onu_id' => $onuB->id,
            'reseller_id' => $this->resellerB->id,
            'branch_id' => $this->branch1->id,
            'created_by' => $this->resellerB->id,
        ]);
        ACSDevice::create([
            'uuid' => '202BC1-F670L-ZTEGRESELLERB99',
            'serial_number' => 'ZTEGRESELLERB99',
            'customer_service_id' => $this->csResellerB->id,
            'onu_id' => $onuB->id,
            'created_by' => $this->resellerB->id,
        ]);

        // Branch 2 Customer CPE (not owned by reseller)
        $custBr2 = Customer::create([
            'code' => 'CUST-BR2',
            'name' => 'Pelanggan Cabang Timur',
            'phone' => '0833333333',
            'address' => 'Alamat Timur',
            'branch_id' => $this->branch2->id,
        ]);
        $contractBr2 = Contract::create(['customer_id' => $custBr2->id, 'start_date' => now()]);
        $onuBr2 = Onu::create([
            'code' => 'ONU-BR2',
            'name' => 'ONT Branch 2',
            'serial_number' => 'ZTEGBR20001',
            'branch_id' => $this->branch2->id,
        ]);
        $this->csBranch2 = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $custBr2->id,
            'contract_id' => $contractBr2->id,
            'service_id' => $service->id,
            'username' => 'pppoe_br2',
            'password' => 'secret',
            'onu_id' => $onuBr2->id,
            'branch_id' => $this->branch2->id,
        ]);
        ACSDevice::create([
            'uuid' => '202BC1-F670L-ZTEGBR20001',
            'serial_number' => 'ZTEGBR20001',
            'customer_service_id' => $this->csBranch2->id,
            'onu_id' => $onuBr2->id,
        ]);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    protected function grantPermission(User $user, string $permissionName): void
    {
        $perm = Permission::firstOrCreate(['name' => $permissionName], [
            'display_name' => $permissionName,
            'guard_name' => 'web',
        ]);
        $user->directPermissions()->syncWithoutDetaching([$perm->id]);
        $user->load('directPermissions');
    }

    public function test_control_center_endpoint_includes_off_shift_technician_with_null_checkin(): void
    {
        $token = $this->adminUser->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/mobile/workforce/control-center');

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $techs = $response->json('data.technicians') ?? [];
        $offShiftTech = collect($techs)->firstWhere('id', $this->techBranch2->id);
        $this->assertNotNull($offShiftTech);
        $this->assertNull($offShiftTech['checked_in_at']);
    }

    public function test_list_devices_succeeds_for_reseller_and_technician_with_non_empty_genieacs_without_onu_serial_error(): void
    {
        $genieDevices = [
            [
                '_id' => '000AC2-HG6145D2-FHTT11112222',
                '_deviceId' => ['_SerialNumber' => 'FHTT11112222', '_Manufacturer' => 'FiberHome', '_ProductClass' => 'HG6145D2'],
                '_lastInform' => now()->toIso8601String(),
                '_tags' => [],
            ],
            [
                '_id' => '202BC1-F670L-ZTEGRESELLERB99',
                '_deviceId' => ['_SerialNumber' => 'ZTEGRESELLERB99', '_Manufacturer' => 'ZTE', '_ProductClass' => 'F670L'],
                '_lastInform' => now()->toIso8601String(),
                '_tags' => [],
            ],
            [
                '_id' => '000AC2-HG6145D2-FHTT99887766',
                '_deviceId' => ['_SerialNumber' => 'FHTT99887766', '_Manufacturer' => 'FiberHome', '_ProductClass' => 'HG6145D2'],
                '_lastInform' => now()->toIso8601String(),
                '_tags' => [],
            ],
        ];

        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('listDevices')->andReturn($genieDevices);
        $this->app->instance(GenieACSDriver::class, $driverMock);

        // Reseller A sees own device + unassigned device, and MUST NOT see Reseller B's device
        $resellerToken = $this->resellerA->createToken('test')->plainTextToken;
        $resRes = $this->withHeader('Authorization', "Bearer {$resellerToken}")
            ->getJson('/api/mobile/acs/devices');

        $resRes->assertStatus(200)
            ->assertJsonPath('success', true);
        $resIds = collect($resRes->json('data'))->pluck('_id')->all();
        $this->assertContains('000AC2-HG6145D2-FHTT11112222', $resIds);
        $this->assertContains('000AC2-HG6145D2-FHTT99887766', $resIds);
        $this->assertNotContains('202BC1-F670L-ZTEGRESELLERB99', $resIds);

        // Technician sees Branch 1 + unassigned devices cleanly
        $techToken = $this->techBranch1->createToken('test')->plainTextToken;
        $techRes = $this->withHeader('Authorization', "Bearer {$techToken}")
            ->getJson('/api/mobile/acs/devices');

        $techRes->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    public function test_technician_can_set_wifi_and_wan_on_unregistered_live_genieacs_device(): void
    {
        $unregisteredId = '000AC2-HG6145D2-FHTT99887766';
        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('resolveDeviceId')->andReturn($unregisteredId);
        $driverMock->shouldReceive('getDeviceParameters')->with($unregisteredId)->andReturn([
            '_id' => $unregisteredId,
            'InternetGatewayDevice' => [
                'DeviceInfo' => ['Manufacturer' => ['_value' => 'FiberHome']],
                'LANDevice' => [
                    '1' => [
                        'WLANConfiguration' => [
                            '1' => [
                                'SSID' => ['_value' => 'Old-FH'],
                                'Enable' => ['_value' => true],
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
                                        'Enable' => ['_value' => true],
                                        'Username' => ['_value' => 'old_ppp'],
                                        'ConnectionType' => ['_value' => 'IP_Routed'],
                                        'Name' => ['_value' => '1_INTERNET_R_VID_100'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);
        $driverMock->shouldReceive('setParameterValues')->andReturn(true);
        $driverMock->shouldReceive('refreshObject')->andReturn(true);
        $this->app->instance(GenieACSDriver::class, $driverMock);

        $techToken = $this->techBranch1->createToken('test')->plainTextToken;

        $wifiRes = $this->withHeader('Authorization', "Bearer {$techToken}")
            ->postJson("/api/mobile/acs/devices/{$unregisteredId}/wifi", [
                'wlan_index' => 1,
                'ssid' => 'FiberHome-Baru',
            ]);
        $wifiRes->assertStatus(200)->assertJsonPath('success', true);

        $wanRes = $this->withHeader('Authorization', "Bearer {$techToken}")
            ->postJson("/api/mobile/acs/devices/{$unregisteredId}/wan", [
                'wan_index' => 1,
                'connection_type' => 'PPPoE_Routed',
                'username' => 'user_baru',
                'password' => 'pass123',
                'vlan_id' => 100,
                'vlan_enabled' => true,
            ]);
        $wanRes->assertStatus(200)->assertJsonPath('success', true);
    }

    public function test_reseller_with_acs_manage_or_wifi_wan_permission_can_configure_unassigned_and_hex_sn_device_but_not_other_reseller(): void
    {
        // Grant acs.manage (when admin permits Reseller to manage GenieACS devices)
        $this->grantPermission($this->resellerA, 'acs.manage');

        $hexId = '4648545411112222'; // HEX of FHTT11112222 (Reseller A ONU)
        $unassignedId = '000AC2-HG6145D2-FHTT99887766';

        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('resolveDeviceId')->andReturnUsing(fn($id) => $id);
        $driverMock->shouldReceive('getDeviceParameters')->andReturnUsing(function ($id) {
            return [
                '_id' => $id,
                'InternetGatewayDevice' => [
                    'DeviceInfo' => ['Manufacturer' => ['_value' => 'FiberHome']],
                    'LANDevice' => [
                        '1' => ['WLANConfiguration' => ['1' => ['SSID' => ['_value' => 'Old']]]],
                    ],
                ],
            ];
        });
        $driverMock->shouldReceive('setParameterValues')->andReturn(true);
        $driverMock->shouldReceive('refreshObject')->andReturn(true);
        $this->app->instance(GenieACSDriver::class, $driverMock);

        $token = $this->resellerA->createToken('test')->plainTextToken;

        // 1. Own device addressed in HEX format -> 200
        $ownHexRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/mobile/acs/devices/{$hexId}/wifi", [
                'wlan_index' => 1,
                'ssid' => 'ResellerA-HEX-WiFi',
            ]);
        $ownHexRes->assertStatus(200)->assertJsonPath('success', true);

        // 2. Unassigned live GenieACS device (PSB activation) -> 200
        $unassignedRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/mobile/acs/devices/{$unassignedId}/wifi", [
                'wlan_index' => 1,
                'ssid' => 'ResellerA-PSB-WiFi',
            ]);
        $unassignedRes->assertStatus(200)->assertJsonPath('success', true);

        // 3. Reseller B's device -> strictly 403
        $otherRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/ZTEGRESELLERB99/wifi', [
                'wlan_index' => 1,
                'ssid' => 'Hijack',
            ]);
        $otherRes->assertStatus(403);
    }

    public function test_technician_cross_branch_wifi_allowed_only_when_assigned_to_active_phase6_work_order(): void
    {
        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('resolveDeviceId')->andReturn('202BC1-F670L-ZTEGBR20001');
        $driverMock->shouldReceive('getDeviceParameters')->andReturn([
            '_id' => '202BC1-F670L-ZTEGBR20001',
            'InternetGatewayDevice' => [
                'LANDevice' => ['1' => ['WLANConfiguration' => ['1' => ['SSID' => ['_value' => 'Old']]]]],
            ],
        ]);
        $driverMock->shouldReceive('setParameterValues')->andReturn(true);
        $driverMock->shouldReceive('refreshObject')->andReturn(true);
        $this->app->instance(GenieACSDriver::class, $driverMock);

        $techToken = $this->techBranch1->createToken('test')->plainTextToken;

        // Without active WorkOrder -> 403
        $blockedRes = $this->withHeader('Authorization', "Bearer {$techToken}")
            ->postJson('/api/mobile/acs/devices/ZTEGBR20001/wifi', [
                'wlan_index' => 1,
                'ssid' => 'ShouldFail',
            ]);
        $blockedRes->assertStatus(403);

        // Create active Phase 6 WorkOrder in CHECKED_IN status via multi-technician array
        WorkOrder::create([
            'code' => 'SPK-XB-001',
            'title' => 'Perbaikan ONT Cabang Timur',
            'type' => 'repair',
            'status' => 'CHECKED_IN',
            'customer_id' => $this->csBranch2->customer_id,
            'technician_ids' => [$this->techBranch1->id],
            'branch_id' => $this->branch2->id,
        ]);

        $allowedRes = $this->withHeader('Authorization', "Bearer {$techToken}")
            ->postJson('/api/mobile/acs/devices/ZTEGBR20001/wifi', [
                'wlan_index' => 1,
                'ssid' => 'CrossBranch-OK',
            ]);
        $this->assertEquals(200, $allowedRes->status(), 'Response: ' . $allowedRes->content());
        $allowedRes->assertJsonPath('success', true);
    }

    public function test_mobile_summon_decodes_device_id_and_executes_concurrent_genieacs_pool(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            '*/devices?query=*' => \Illuminate\Support\Facades\Http::response([
                [
                    '_id' => '000AC2-HG6145D2-FHTT 998877',
                    '_lastInform' => now()->toIso8601String(),
                ],
            ], 200),
            '*/devices/*/tasks?connection_request' => \Illuminate\Support\Facades\Http::response([
                'name' => 'refreshObject',
            ], 200),
            '*/devices/*/tasks' => \Illuminate\Support\Facades\Http::response([
                '_id' => 'task_ok',
            ], 202),
        ]);

        config()->set('genieacs.base_url', 'http://fake-genieacs.local:7557');
        config()->set('genieacs.username', 'admin');
        config()->set('genieacs.password', 'secret');
        config()->set('genieacs.timeout', 5);
        $driver = new GenieACSDriver();
        $this->app->instance(GenieACSDriver::class, $driver);

        $techToken = $this->techBranch1->createToken('test')->plainTextToken;
        $encodedId = rawurlencode('000AC2-HG6145D2-FHTT 998877');

        $res = $this->withHeader('Authorization', "Bearer {$techToken}")
            ->postJson("/api/mobile/acs/devices/{$encodedId}/summon");

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('is_online', true)
            ->assertJsonPath('details.task_queued', true)
            ->assertJsonPath('details.connection_request_success', true);
    }
}
