<?php

namespace Tests\Feature;

use App\Enums\UserPermission;
use App\Models\ACS\ACSDevice;
use App\Models\Customer\CustomerService;
use App\Models\Master\Branch;
use App\Models\ISP\Onu;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class MobileAcsProxySecurityTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected User $technicianBranch1;
    protected User $technicianBranch2;
    protected User $resellerA;
    protected User $resellerB;
    protected User $warehouseStaff;
    protected Branch $branch1;
    protected Branch $branch2;

    protected ACSDevice $deviceResellerA;
    protected ACSDevice $deviceResellerB;
    protected ACSDevice $deviceBranch2;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => 'administrator'], ['display_name' => 'Administrator', 'guard_name' => 'web']);
        $techRole = Role::firstOrCreate(['name' => 'teknisi'], ['display_name' => 'Teknisi', 'guard_name' => 'web']);
        $resellerRole = Role::firstOrCreate(['name' => 'reseller'], ['display_name' => 'Mitra Reseller', 'guard_name' => 'web']);
        $warehouseRole = Role::firstOrCreate(['name' => 'admin_gudang'], ['display_name' => 'Admin Gudang', 'guard_name' => 'web']);

        $this->branch1 = Branch::firstOrCreate(['code' => 'BR-01'], ['name' => 'Cabang Barat']);
        $this->branch2 = Branch::firstOrCreate(['code' => 'BR-02'], ['name' => 'Cabang Timur']);

        // Admin User
        $this->adminUser = User::factory()->create([
            'name' => 'Admin Sistem',
            'email' => 'admin@dsbilling.test',
            'is_active' => true,
        ]);
        $this->adminUser->roles()->attach($adminRole->id);

        // Technician 1 (Branch 1)
        $this->technicianBranch1 = User::factory()->create([
            'name' => 'Teknisi Barat',
            'email' => 'tech1@dsbilling.test',
            'job_function' => 'TECHNICIAN',
            'branch_id' => $this->branch1->id,
            'is_active' => true,
        ]);
        $this->technicianBranch1->roles()->attach($techRole->id);

        // Technician 2 (Branch 2)
        $this->technicianBranch2 = User::factory()->create([
            'name' => 'Teknisi Timur',
            'email' => 'tech2@dsbilling.test',
            'job_function' => 'TECHNICIAN',
            'branch_id' => $this->branch2->id,
            'is_active' => true,
        ]);
        $this->technicianBranch2->roles()->attach($techRole->id);

        \App\Models\Workforce\Attendance::create([
            'technician_id' => $this->technicianBranch1->id,
            'date' => \Carbon\Carbon::today(),
            'checked_in_at' => \Carbon\Carbon::now()->subHour(),
            'checked_out_at' => null,
            'status' => \Src\Domain\Workforce\Enums\AttendanceStatus::CHECKED_IN,
        ]);
        \App\Models\Workforce\Attendance::create([
            'technician_id' => $this->technicianBranch2->id,
            'date' => \Carbon\Carbon::today(),
            'checked_in_at' => \Carbon\Carbon::now()->subHour(),
            'checked_out_at' => null,
            'status' => \Src\Domain\Workforce\Enums\AttendanceStatus::CHECKED_IN,
        ]);

        // Reseller A (Branch 1)
        $this->resellerA = User::factory()->create([
            'name' => 'Mitra Reseller A',
            'email' => 'reseller_a@dsbilling.test',
            'job_function' => 'RESELLER',
            'branch_id' => $this->branch1->id,
            'is_active' => true,
        ]);
        $this->resellerA->roles()->attach($resellerRole->id);

        // Reseller B (Branch 1)
        $this->resellerB = User::factory()->create([
            'name' => 'Mitra Reseller B',
            'email' => 'reseller_b@dsbilling.test',
            'job_function' => 'RESELLER',
            'branch_id' => $this->branch1->id,
            'is_active' => true,
        ]);
        $this->resellerB->roles()->attach($resellerRole->id);

        // Warehouse Staff
        $this->warehouseStaff = User::factory()->create([
            'name' => 'Staff Gudang',
            'email' => 'gudang@dsbilling.test',
            'job_title' => 'Admin Gudang',
            'is_active' => true,
        ]);
        $this->warehouseStaff->roles()->attach($warehouseRole->id);

        // Setup Catalog & Service
        $catalog = \App\Models\ServiceCatalog\ServiceCatalog::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Katalog Layanan',
        ]);

        $service = \App\Models\ServiceCatalog\Service::create([
            'uuid' => (string) Str::uuid(),
            'service_catalog_id' => $catalog->id,
            'name' => 'Internet 50 Mbps',
            'price' => 250000,
        ]);

        // Setup Customer & Contract for Reseller A
        $custA = \App\Models\CRM\Customer::create([
            'code' => 'CUST-RES-A',
            'name' => 'Pelanggan Reseller A',
            'phone' => '081234567891',
            'address' => 'Alamat Reseller A',
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch1->id,
            'created_by' => $this->resellerA->id,
        ]);

        $contractA = \App\Models\CRM\Contract::create([
            'customer_id' => $custA->id,
            'start_date' => now(),
            'created_by' => $this->resellerA->id,
        ]);

        // Setup Device for Reseller A via CustomerService
        $onuA = Onu::create([
            'code' => 'ONU-RESELLER-A',
            'name' => 'ONU Reseller A',
            'serial_number' => 'ZTEGCRESELLER_A',
            'branch_id' => $this->branch1->id,
            'created_by' => $this->resellerA->id,
        ]);

        $csA = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $custA->id,
            'contract_id' => $contractA->id,
            'service_id' => $service->id,
            'username' => 'cs_user_a',
            'password' => 'secret_a',
            'onu_id' => $onuA->id,
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch1->id,
            'created_by' => $this->resellerA->id,
        ]);

        $this->deviceResellerA = ACSDevice::create([
            'uuid' => (string) Str::uuid(),
            'serial_number' => 'ZTEGCRESELLER_A',
            'customer_service_id' => $csA->id,
            'onu_id' => $onuA->id,
            'created_by' => $this->resellerA->id,
        ]);

        // Setup Customer & Contract for Reseller B
        $custB = \App\Models\CRM\Customer::create([
            'code' => 'CUST-RES-B',
            'name' => 'Pelanggan Reseller B',
            'phone' => '081234567892',
            'address' => 'Alamat Reseller B',
            'reseller_id' => $this->resellerB->id,
            'branch_id' => $this->branch1->id,
            'created_by' => $this->resellerB->id,
        ]);

        $contractB = \App\Models\CRM\Contract::create([
            'customer_id' => $custB->id,
            'start_date' => now(),
            'created_by' => $this->resellerB->id,
        ]);

        // Setup Device for Reseller B via CustomerService
        $onuB = Onu::create([
            'code' => 'ONU-RESELLER-B',
            'name' => 'ONU Reseller B',
            'serial_number' => 'ZTEGCRESELLER_B',
            'branch_id' => $this->branch1->id,
            'created_by' => $this->resellerB->id,
        ]);

        $csB = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $custB->id,
            'contract_id' => $contractB->id,
            'service_id' => $service->id,
            'username' => 'cs_user_b',
            'password' => 'secret_b',
            'onu_id' => $onuB->id,
            'reseller_id' => $this->resellerB->id,
            'branch_id' => $this->branch1->id,
            'created_by' => $this->resellerB->id,
        ]);

        $this->deviceResellerB = ACSDevice::create([
            'uuid' => (string) Str::uuid(),
            'serial_number' => 'ZTEGCRESELLER_B',
            'customer_service_id' => $csB->id,
            'onu_id' => $onuB->id,
            'created_by' => $this->resellerB->id,
        ]);

        // Setup Device in Branch 2 (belonging to no reseller)
        $onuBranch2 = Onu::create([
            'code' => 'ONU-BRANCH2',
            'name' => 'ONU Branch 2',
            'serial_number' => 'ZTEGCBRANCH2',
            'branch_id' => $this->branch2->id,
        ]);

        $this->deviceBranch2 = ACSDevice::create([
            'uuid' => (string) Str::uuid(),
            'serial_number' => 'ZTEGCBRANCH2',
            'onu_id' => $onuBranch2->id,
        ]);
    }

    protected function tearDown(): void
    {
        try {
            Mockery::close();
        } finally {
            parent::tearDown();
        }
    }

    /**
     * Helper to give a permission to a user.
     */
    protected function grantPermission(User $user, string $permissionName): void
    {
        $perm = Permission::firstOrCreate(['name' => $permissionName], [
            'display_name' => $permissionName,
            'guard_name' => 'web',
        ]);
        $user->directPermissions()->syncWithoutDetaching([$perm->id]);
        $user->load('directPermissions');
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $response = $this->postJson('/api/mobile/acs/devices/ZTEGCRESELLER_A/reboot');
        $response->assertStatus(401);
    }

    public function test_unauthorized_warehouse_staff_is_rejected(): void
    {
        $token = $this->warehouseStaff->createToken('test-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/ZTEGCRESELLER_A/reboot');

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Akses ditolak: Staf gudang tidak memiliki izin untuk mengelola jaringan TR-069.',
            ]);
    }

    /**
     * Requirement 1: Reseller A with permission WAN can create WAN configuration on own ONU.
     */
    public function test_reseller_a_with_wan_permission_can_configure_wan(): void
    {
        $this->grantPermission($this->resellerA, UserPermission::OnuConfigureWan->value);
        $token = $this->resellerA->createToken('test-token')->plainTextToken;

        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('resolveDeviceId')->andReturn('ZTEGCRESELLER_A');
        $wanParams = [
            '_id' => 'ZTEGCRESELLER_A',
            'InternetGatewayDevice' => [
                'DeviceInfo' => [
                    'Manufacturer' => ['_value' => 'ZTE'],
                ],
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true],
                                        'Username' => ['_value' => 'user_mitra_a'],
                                        'ConnectionType' => ['_value' => 'IP_Routed'],
                                        'Name' => ['_value' => '1_INTERNET_R_VID_200'],
                                        'X_ZTE-COM_VLANID' => ['_value' => 200],
                                    ]
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ];
        $driverMock->shouldReceive('getDeviceParameters')->with('ZTEGCRESELLER_A')->andReturn($wanParams);
        // ZTE WAN edits are dispatched through a GenieACS provision (declare) so a single rejected
        // leaf cannot roll back the whole batch; assert the generated script carries the new username.
        $driverMock->shouldReceive('upsertProvision')
            ->once()
            ->withArgs(function ($name, $script) {
                return str_contains((string) $script, 'user_mitra_a');
            })
            ->andReturn(true);
        $driverMock->shouldReceive('addProvisionTask')->andReturn(true);
        $driverMock->shouldReceive('summonDeviceResult')->andReturn(true);
        $driverMock->shouldReceive('refreshObject')->andReturn(true);

        $this->app->instance(GenieACSDriver::class, $driverMock);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/ZTEGCRESELLER_A/wan', [
                'wan_index' => 1,
                'connection_type' => 'PPPoE_Routed',
                'username' => 'user_mitra_a',
                'password' => 'secret_mitra',
                'vlan_id' => 200,
                'vlan_enabled' => true,
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);
    }

    /**
     * Requirement 2: Reseller A without permission WAN is rejected.
     */
    public function test_reseller_a_without_wan_permission_is_rejected(): void
    {
        // PermissionResolver mengevaluasi STRICT begitu user punya direct permissions.
        // Beri permission WIFI (bukan WAN) agar reseller ini benar-benar tidak memiliki
        // 'onu.configure.wan' (tanpa mengaktifkan fallback defaultResellerPermissions()).
        $this->grantPermission($this->resellerA, UserPermission::OnuConfigureWifi->value);

        $token = $this->resellerA->createToken('test-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/ZTEGCRESELLER_A/wan', [
                'wan_index' => 1,
                'username' => 'user_mitra_a',
            ]);

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => "Akses ditolak: Anda tidak memiliki permission untuk operasi 'wan'.",
            ]);
    }

    /**
     * Requirement 3: Reseller A cannot modify ONU belonging to Reseller B.
     */
    public function test_reseller_a_cannot_modify_onu_belonging_to_reseller_b(): void
    {
        $this->grantPermission($this->resellerA, UserPermission::OnuConfigureWan->value);
        $token = $this->resellerA->createToken('test-token')->plainTextToken;

        // Reseller A tries to configure Reseller B's device
        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/ZTEGCRESELLER_B/wan', [
                'wan_index' => 1,
                'username' => 'hijack_user',
            ]);

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Akses ditolak: Perangkat ini terdaftar pada pelanggan Mitra Reseller lain.',
            ]);
    }

    /**
     * Requirement 4: Reseller A cannot access other tenant/branch device.
     */
    public function test_reseller_a_cannot_access_other_branch_device(): void
    {
        $this->grantPermission($this->resellerA, UserPermission::OnuConfigureWifi->value);
        $token = $this->resellerA->createToken('test-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/ZTEGCBRANCH2/wifi', [
                'ssid' => 'CrossBranchWiFi',
            ]);

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Akses ditolak: Perangkat ini berada di luar cakupan kepemilikan akun Reseller Anda.',
            ]);
    }

    /**
     * Requirement 5: Reseller A can manage WiFi if permission available.
     */
    public function test_reseller_a_can_manage_wifi_with_permission(): void
    {
        $this->grantPermission($this->resellerA, UserPermission::OnuConfigureWifi->value);
        $token = $this->resellerA->createToken('test-token')->plainTextToken;

        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('resolveDeviceId')->andReturn('ZTEGCRESELLER_A');
        $driverMock->shouldReceive('getDeviceParameters')->with('ZTEGCRESELLER_A')->andReturn([
            'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID' => 'Old-SSID',
            'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.Enable' => true,
        ]);
        $driverMock->shouldReceive('setParameterValues')
            ->once()
            ->with('ZTEGCRESELLER_A', Mockery::on(function ($kv) {
                return isset($kv['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID'])
                    && $kv['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID'] === 'Mitra-WiFi-OK';
            }))
            ->andReturn(true);
        $driverMock->shouldReceive('refreshObject')->andReturn(true);

        $this->app->instance(GenieACSDriver::class, $driverMock);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/ZTEGCRESELLER_A/wifi', [
                'wlan_index' => 1,
                'ssid' => 'Mitra-WiFi-OK',
                'password' => 'secret12345',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);
    }

    /**
     * Requirement 6: Reseller A without admin permission cannot change ONU admin account.
     */
    public function test_reseller_a_without_admin_permission_cannot_change_onu_admin_account(): void
    {
        $token = $this->resellerA->createToken('test-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/ZTEGCRESELLER_A/admin-account', [
                'username' => 'superadmin',
                'password' => 'newpassword123',
            ]);

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => "Akses ditolak: Anda tidak memiliki permission untuk operasi 'admin'.",
            ]);
    }

    /**
     * Requirement 7: Reseller cannot delete task without permission.
     */
    public function test_reseller_cannot_delete_task_without_permission(): void
    {
        $token = $this->resellerA->createToken('test-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->deleteJson('/api/mobile/acs/devices/ZTEGCRESELLER_A/tasks/task-999');

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => "Akses ditolak: Anda tidak memiliki permission untuk operasi 'tasks.delete'.",
            ]);
    }

    /**
     * Requirement 8: Technician follows assignment and branch scope.
     */
    public function test_technician_cross_branch_access_is_blocked(): void
    {
        $this->grantPermission($this->technicianBranch1, UserPermission::OnuReboot->value);
        $token = $this->technicianBranch1->createToken('test-token')->plainTextToken;

        // Technician Branch 1 attempts to reboot device belonging to Branch 2
        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/ZTEGCBRANCH2/reboot');

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Akses ditolak: Perangkat ini terdaftar pada cabang/tenant lain.',
            ]);
    }

    /**
     * Requirement 8 (cont): Technician can manage device within own branch.
     */
    public function test_technician_can_manage_device_within_own_branch(): void
    {
        $this->grantPermission($this->technicianBranch1, UserPermission::OnuReboot->value);
        $token = $this->technicianBranch1->createToken('test-token')->plainTextToken;

        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('resolveDeviceId')->andReturn('ZTEGCRESELLER_A');
        $driverMock->shouldReceive('getDeviceParameters')->with('ZTEGCRESELLER_A')->andReturn(['_id' => 'ZTEGCRESELLER_A']);
        $driverMock->shouldReceive('rebootDevice')
            ->once()
            ->with('ZTEGCRESELLER_A')
            ->andReturn(true);

        $this->app->instance(GenieACSDriver::class, $driverMock);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/ZTEGCRESELLER_A/reboot');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Perintah restart berhasil dikirim ke perangkat.',
            ]);
    }

    /**
     * Requirement 9: Administrator has full access to all operations.
     */
    public function test_administrator_has_full_access_to_all_operations(): void
    {
        $token = $this->adminUser->createToken('test-token')->plainTextToken;

        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('resolveDeviceId')->andReturn('ZTEGCBRANCH2');
        $wanParamsBranch2 = [
            '_id' => 'ZTEGCBRANCH2',
            'InternetGatewayDevice' => [
                'DeviceInfo' => [
                    'Manufacturer' => ['_value' => 'ZTE'],
                ],
                'WANDevice' => [
                    '1' => [
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Enable' => ['_value' => true],
                                        'Username' => ['_value' => 'admin_wan'],
                                        'ConnectionType' => ['_value' => 'IP_Routed'],
                                        'Name' => ['_value' => '1_INTERNET_R_VID_200'],
                                    ]
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ];
        $driverMock->shouldReceive('getDeviceParameters')->with('ZTEGCBRANCH2')->andReturn($wanParamsBranch2);
        $driverMock->shouldReceive('upsertProvision')->andReturn(true);
        $driverMock->shouldReceive('addProvisionTask')->andReturn(true);
        $driverMock->shouldReceive('summonDeviceResult')->andReturn(true);
        $driverMock->shouldReceive('refreshObject')->andReturn(true);
        $this->app->instance(GenieACSDriver::class, $driverMock);

        // Administrator can configure WAN on any device without explicit direct permissions
        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/ZTEGCBRANCH2/wan', [
                'wan_index' => 1,
                'username' => 'admin_wan',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);
    }

    /**
     * Requirement 10: Device ID manipulation cannot bypass ownership validation.
     */
    public function test_device_id_manipulation_cannot_bypass_ownership(): void
    {
        $this->grantPermission($this->resellerA, UserPermission::OnuConfigureWifi->value);
        $token = $this->resellerA->createToken('test-token')->plainTextToken;

        // Case A: Wildcard 'ALL' is blocked
        $resAll = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/ALL/wifi', ['ssid' => 'Hacked']);
        $resAll->assertStatus(403);

        // Case B: Partial substring spoofing (e.g. 'ZTEGCRESELLER' prefix targeting non-existent or other device)
        $resPartial = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/ZTEGCRESELLER/wifi', ['ssid' => 'Hacked']);
        $resPartial->assertStatus(403);

        // Case C: Unregistered spoofed device ID is blocked
        $resFake = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/FAKE_DEVICE_ID_9999/wifi', ['ssid' => 'Hacked']);
        $resFake->assertStatus(403);
    }

    /**
     * Requirement 11: Reseller can summon own registered device without errors.
     */
    public function test_reseller_can_summon_own_device(): void
    {
        $token = $this->resellerA->createToken('test-token')->plainTextToken;

        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('summonDeviceResult')
            ->once()
            ->with('ZTEGCRESELLER_A')
            ->andReturn([
                'connection_request_success' => true,
                'task_queued' => true,
            ]);
        $this->app->instance(GenieACSDriver::class, $driverMock);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/ZTEGCRESELLER_A/summon');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Permintaan koneksi (Summon Live) berhasil dikirim ke perangkat.',
            ]);
    }

    /**
     * Requirement 12: Reseller can summon an unassigned device in GenieACS.
     */
    public function test_reseller_can_summon_unassigned_device(): void
    {
        $token = $this->resellerA->createToken('test-token')->plainTextToken;

        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('summonDeviceResult')
            ->once()
            ->with('202BC1-HG6821M-ZTEGC9999999')
            ->andReturn([
                'connection_request_success' => true,
                'task_queued' => true,
            ]);
        $this->app->instance(GenieACSDriver::class, $driverMock);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/202BC1-HG6821M-ZTEGC9999999/summon');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Permintaan koneksi (Summon Live) berhasil dikirim ke perangkat.',
            ]);
    }

    /**
     * Requirement 13: Reseller cannot summon a device owned by another reseller.
     */
    public function test_reseller_cannot_summon_other_reseller_device(): void
    {
        $token = $this->resellerA->createToken('test-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/ZTEGCRESELLER_B/summon');

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Akses ditolak: Perangkat ini terdaftar pada pelanggan Mitra Reseller lain.',
            ]);
    }

    /**
     * Requirement 14: Failed summon immediately transitions device and ONU state to offline.
     */
    public function test_summon_failure_marks_device_offline(): void
    {
        $token = $this->resellerA->createToken('test-token')->plainTextToken;

        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('summonDeviceResult')
            ->once()
            ->with('ZTEGCRESELLER_A')
            ->andReturn([
                'connection_request_success' => false,
                'task_queued' => true,
                'error' => 'Connection timeout on port 7547',
            ]);
        $this->app->instance(GenieACSDriver::class, $driverMock);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/ZTEGCRESELLER_A/summon');

        $response->assertStatus(200)
            ->assertJson([
                'success' => false,
                'is_online' => false,
            ]);

        // Assert database state transitions immediately
        $this->assertDatabaseHas('acs_devices', [
            'serial_number' => 'ZTEGCRESELLER_A',
            'status' => 'offline',
        ]);

        $this->assertDatabaseHas('onus', [
            'serial_number' => 'ZTEGCRESELLER_A',
            'status' => 'inactive',
        ]);
    }

    /**
     * Requirement 15: Branched staff summoning customer-linked device must not query missing company_id column.
     */
    public function test_staff_with_branch_id_can_summon_registered_customer_device_without_company_id_sql_error(): void
    {
        $token = $this->technicianBranch1->createToken('test-token')->plainTextToken;

        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('summonDeviceResult')
            ->once()
            ->with('ZTEGCRESELLER_A')
            ->andReturn([
                'connection_request_success' => true,
                'task_queued' => true,
            ]);
        $this->app->instance(GenieACSDriver::class, $driverMock);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mobile/acs/devices/ZTEGCRESELLER_A/summon');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'is_online' => true,
            ]);
    }

    /**
     * Requirement 16: Enabling secondary SSIDs (2, 3, 4) on Huawei ONT initializes missing SSID/BeaconType,
     * avoids 5GHz display_index collision, omits invalid root KeyPassphrase, and accepts masked ****** readback.
     */
    public function test_huawei_enable_secondary_ssids_2_3_4_avoids_fault_9005_and_5g_index_collision(): void
    {
        $this->grantPermission($this->resellerA, UserPermission::OnuConfigureWifi->value);
        $token = $this->resellerA->createToken('test-token')->plainTextToken;

        $onuHw = Onu::create([
            'code' => 'ONU-HUAWEI-A',
            'name' => 'Huawei HG8245H5 A',
            'serial_number' => 'HWTC12345678',
            'vendor' => 'Huawei',
            'branch_id' => $this->branch1->id,
            'created_by' => $this->resellerA->id,
        ]);
        $csA = CustomerService::where('reseller_id', $this->resellerA->id)->firstOrFail();
        $csHw = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $csA->customer_id,
            'contract_id' => $csA->contract_id,
            'service_id' => $csA->service_id,
            'username' => 'cs_huawei_a',
            'password' => 'secret_hw',
            'onu_id' => $onuHw->id,
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch1->id,
            'created_by' => $this->resellerA->id,
        ]);
        $acsHw = ACSDevice::create([
            'uuid' => '00259E-HG8245H5-HWTC12345678',
            'serial_number' => 'HWTC12345678',
            'manufacturer' => 'Huawei',
            'model_name' => 'HG8245H5',
            'customer_service_id' => $csHw->id,
            'onu_id' => $onuHw->id,
            'created_by' => $this->resellerA->id,
        ]);

        // Device has WLANConfiguration.1 (2.4GHz), WLANConfiguration.5 & .6 (5GHz), while 2.4GHz slot 2 is missing!
        // Also slot 3 exists with empty SSID & disabled state, and readback returns '******' for passphrase.
        $initialTree = [
            '_deviceId' => [
                '_Manufacturer' => 'Huawei Technologies Co., Ltd',
                '_OUI' => '00259E',
                '_ProductClass' => 'HG8245H5',
                '_SerialNumber' => 'HWTC12345678',
            ],
            'InternetGatewayDevice' => [
                'LANDevice' => [
                    1 => [
                        'X_HW_WlanEnable' => ['_value' => true],
                        'WLANConfiguration' => [
                            1 => [
                                'Enable' => ['_value' => true],
                                'SSID' => ['_value' => 'RumahHuawei'],
                                'BeaconType' => ['_value' => '11i'],
                                'PreSharedKey' => [1 => ['KeyPassphrase' => ['_value' => '******']]],
                            ],
                            3 => [
                                'Enable' => ['_value' => false],
                                'SSID' => ['_value' => ''],
                                'BeaconType' => ['_value' => 'Basic'],
                                'PreSharedKey' => [1 => ['KeyPassphrase' => ['_value' => '******']]],
                            ],
                            5 => [
                                'Enable' => ['_value' => true],
                                'SSID' => ['_value' => 'RumahHuawei_5G'],
                                'Channel' => ['_value' => 149],
                                'BeaconType' => ['_value' => '11i'],
                            ],
                            6 => [
                                'Enable' => ['_value' => false],
                                'SSID' => ['_value' => 'RumahHuawei_5G_2'],
                                'Channel' => ['_value' => 149],
                                'BeaconType' => ['_value' => '11i'],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $updatedTreeSlot3 = $initialTree;
        $updatedTreeSlot3['InternetGatewayDevice']['LANDevice'][1]['WLANConfiguration'][3] = [
            'Enable' => ['_value' => true],
            'SSID' => ['_value' => 'TamuHuawei3'],
            'BeaconType' => ['_value' => '11i'],
            'PreSharedKey' => [1 => ['KeyPassphrase' => ['_value' => '******']]],
        ];

        $driverMock = Mockery::mock(GenieACSDriver::class)->makePartial();
        $driverMock->shouldReceive('resolveDeviceId')->andReturn($acsHw->uuid);
        $driverMock->shouldReceive('getDeviceParameters')
            ->with($acsHw->uuid)
            ->andReturn($initialTree, $updatedTreeSlot3);
        $driverMock->shouldReceive('refreshObject')->andReturn(true);

        // Must target WLANConfiguration.3, enable X_HW_WlanEnable, use PreSharedKey.1.KeyPassphrase (NOT root KeyPassphrase)
        $driverMock->shouldReceive('setParameterValues')
            ->once()
            ->with($acsHw->uuid, Mockery::on(function ($kv) {
                return ($kv['InternetGatewayDevice.LANDevice.1.WLANConfiguration.3.Enable'] ?? null) === true
                    && ($kv['InternetGatewayDevice.LANDevice.1.WLANConfiguration.3.SSID'] ?? null) === 'TamuHuawei3'
                    && ($kv['InternetGatewayDevice.LANDevice.1.WLANConfiguration.3.PreSharedKey.1.KeyPassphrase'] ?? null) === 'sandihuawei3'
                    && ($kv['InternetGatewayDevice.LANDevice.1.X_HW_WlanEnable'] ?? null) === true
                    && !array_key_exists('InternetGatewayDevice.LANDevice.1.WLANConfiguration.3.KeyPassphrase', $kv)
                    && !array_key_exists('InternetGatewayDevice.LANDevice.1.WLANConfiguration.6.Enable', $kv);
            }))
            ->andReturn(true);

        $this->app->instance(GenieACSDriver::class, $driverMock);

        $response3 = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/mobile/acs/devices/{$acsHw->uuid}/wifi", [
                'wlan_index' => 3,
                'enabled' => true,
                'ssid' => 'TamuHuawei3',
                'password' => 'sandihuawei3',
                'security_mode' => 'WPA_WPA2',
            ]);

        $response3->assertStatus(200)
            ->assertJson([
                'success' => true,
                'status' => 'verified',
            ]);
    }

    public function test_huawei_enable_missing_slot_2_initializes_ssid_without_colliding_with_5g_slot_6(): void
    {
        $this->grantPermission($this->resellerA, UserPermission::OnuConfigureWifi->value);
        $token = $this->resellerA->createToken('test-token')->plainTextToken;

        $onuHw = Onu::create([
            'code' => 'ONU-HUAWEI-B',
            'name' => 'Huawei HG8245H5 B',
            'serial_number' => 'HWTC87654321',
            'vendor' => 'Huawei',
            'branch_id' => $this->branch1->id,
            'created_by' => $this->resellerA->id,
        ]);
        $csA = CustomerService::where('reseller_id', $this->resellerA->id)->firstOrFail();
        $csHw = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $csA->customer_id,
            'contract_id' => $csA->contract_id,
            'service_id' => $csA->service_id,
            'username' => 'cs_huawei_b',
            'password' => 'secret_hw_b',
            'onu_id' => $onuHw->id,
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch1->id,
            'created_by' => $this->resellerA->id,
        ]);
        $acsHw = ACSDevice::create([
            'uuid' => '00259E-HG8245H5-HWTC87654321',
            'serial_number' => 'HWTC87654321',
            'manufacturer' => 'Huawei',
            'model_name' => 'HG8245H5',
            'customer_service_id' => $csHw->id,
            'onu_id' => $onuHw->id,
            'created_by' => $this->resellerA->id,
        ]);

        $initialTree = [
            '_deviceId' => [
                '_Manufacturer' => 'Huawei Technologies Co., Ltd',
                '_OUI' => '00259E',
                '_ProductClass' => 'HG8245H5',
                '_SerialNumber' => 'HWTC87654321',
            ],
            'InternetGatewayDevice' => [
                'LANDevice' => [
                    1 => [
                        'X_HW_WlanEnable' => ['_value' => true],
                        'WLANConfiguration' => [
                            1 => [
                                'Enable' => ['_value' => true],
                                'SSID' => ['_value' => 'RumahHuawei'],
                                'BeaconType' => ['_value' => '11i'],
                            ],
                            5 => [
                                'Enable' => ['_value' => true],
                                'SSID' => ['_value' => 'RumahHuawei_5G'],
                                'Channel' => ['_value' => 149],
                                'BeaconType' => ['_value' => '11i'],
                            ],
                            6 => [
                                'Enable' => ['_value' => false],
                                'SSID' => ['_value' => 'RumahHuawei_5G_2'],
                                'Channel' => ['_value' => 149],
                                'BeaconType' => ['_value' => '11i'],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $captured = [];
        $driverMock2 = Mockery::mock(GenieACSDriver::class)->makePartial();
        $driverMock2->shouldReceive('resolveDeviceId')->andReturn($acsHw->uuid);
        $driverMock2->shouldReceive('getDeviceParameters')->with($acsHw->uuid)->andReturn($initialTree);
        $driverMock2->shouldReceive('addObject')
            ->once()
            ->with($acsHw->uuid, 'InternetGatewayDevice.LANDevice.1.WLANConfiguration')
            ->andReturn(['success' => true, 'data' => ['instanceName' => '2']]);
        $driverMock2->shouldReceive('refreshObject')->andReturn(true);
        $driverMock2->shouldReceive('setParameterValues')
            ->once()
            ->andReturnUsing(function ($devId, $kv) use (&$captured) {
                $captured = $kv;
                return true;
            });

        $this->app->instance(GenieACSDriver::class, $driverMock2);

        $response2 = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/mobile/acs/devices/{$acsHw->uuid}/wifi", [
                'wlan_index' => 2,
                'enabled' => true,
            ]);

        $response2->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);
        $this->assertTrue($captured['InternetGatewayDevice.LANDevice.1.WLANConfiguration.2.Enable'] ?? false);
        $this->assertSame('RumahHuawei-2', $captured['InternetGatewayDevice.LANDevice.1.WLANConfiguration.2.SSID'] ?? null);
        $this->assertSame('Basic', $captured['InternetGatewayDevice.LANDevice.1.WLANConfiguration.2.BeaconType'] ?? null);
        $this->assertSame('None', $captured['InternetGatewayDevice.LANDevice.1.WLANConfiguration.2.BasicEncryptionModes'] ?? null);
        $this->assertArrayNotHasKey('InternetGatewayDevice.LANDevice.1.WLANConfiguration.6.Enable', $captured);
    }

    /**
     * Requirement 17: Enabling FiberHome secondary SSID 4 retries core parameters cleanly if optional encryption params trigger Fault 9005.
     */
    public function test_fiberhome_enable_ssid_4_retries_core_params_on_fault_9005(): void
    {
        $this->grantPermission($this->resellerA, UserPermission::OnuConfigureWifi->value);
        $token = $this->resellerA->createToken('test-token')->plainTextToken;

        $onuFh = Onu::create([
            'code' => 'ONU-FIBERHOME-A',
            'name' => 'FiberHome HG6145F A',
            'serial_number' => 'FHTT12345678',
            'vendor' => 'FiberHome',
            'branch_id' => $this->branch1->id,
            'created_by' => $this->resellerA->id,
        ]);
        $csA = CustomerService::where('reseller_id', $this->resellerA->id)->firstOrFail();
        $csFh = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $csA->customer_id,
            'contract_id' => $csA->contract_id,
            'service_id' => $csA->service_id,
            'username' => 'cs_fh_a',
            'password' => 'secret_fh',
            'onu_id' => $onuFh->id,
            'reseller_id' => $this->resellerA->id,
            'branch_id' => $this->branch1->id,
            'created_by' => $this->resellerA->id,
        ]);
        $acsFh = ACSDevice::create([
            'uuid' => '000A17-HG6145F-FHTT12345678',
            'serial_number' => 'FHTT12345678',
            'manufacturer' => 'FiberHome',
            'model_name' => 'HG6145F',
            'customer_service_id' => $csFh->id,
            'onu_id' => $onuFh->id,
            'created_by' => $this->resellerA->id,
        ]);

        $fhParams = [
            '_deviceId' => [
                '_Manufacturer' => 'FiberHome',
                '_OUI' => '000A17',
                '_ProductClass' => 'HG6145F',
                '_SerialNumber' => 'FHTT12345678',
            ],
            'InternetGatewayDevice' => [
                'LANDevice' => [
                    1 => [
                        'WLANConfiguration' => [
                            1 => ['Enable' => ['_value' => true], 'SSID' => ['_value' => 'FH_Main']],
                            4 => [
                                'Enable' => ['_value' => false],
                                'SSID' => ['_value' => ''],
                                'PreSharedKey' => [1 => ['PreSharedKey' => ['_value' => '******']]],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $capturedPayloads = [];
        $driverMock = Mockery::mock(GenieACSDriver::class)->makePartial();
        $driverMock->shouldReceive('resolveDeviceId')->andReturn($acsFh->uuid);
        $driverMock->shouldReceive('getDeviceParameters')->with($acsFh->uuid)->andReturn($fhParams);
        $driverMock->shouldReceive('refreshObject')->andReturn(true);
        $driverMock->shouldReceive('setParameterValues')
            ->twice()
            ->andReturnUsing(function ($devId, $kv) use (&$capturedPayloads) {
                $capturedPayloads[] = $kv;
                if (count($capturedPayloads) === 1) {
                    throw new \RuntimeException('CWMP Fault 9005: Invalid parameter name');
                }
                return true;
            });

        $this->app->instance(GenieACSDriver::class, $driverMock);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/mobile/acs/devices/{$acsFh->uuid}/wifi", [
                'wlan_index' => 4,
                'enabled' => true,
                'password' => 'fhsecret44',
                'security_mode' => 'WPA_WPA2',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);
        $this->assertCount(2, $capturedPayloads);
        $this->assertTrue($capturedPayloads[0]['InternetGatewayDevice.LANDevice.1.WLANConfiguration.4.Enable'] ?? false);
        $this->assertSame('fhsecret44', $capturedPayloads[0]['InternetGatewayDevice.LANDevice.1.WLANConfiguration.4.PreSharedKey.1.PreSharedKey'] ?? null);
        $this->assertSame('11i', $capturedPayloads[1]['InternetGatewayDevice.LANDevice.1.WLANConfiguration.4.BeaconType'] ?? null);
        $this->assertSame('FH_Main-4', $capturedPayloads[1]['InternetGatewayDevice.LANDevice.1.WLANConfiguration.4.SSID'] ?? null);
        $this->assertArrayNotHasKey('InternetGatewayDevice.LANDevice.1.WLANConfiguration.4.WPAEncryptionModes', $capturedPayloads[1]);
    }
}
