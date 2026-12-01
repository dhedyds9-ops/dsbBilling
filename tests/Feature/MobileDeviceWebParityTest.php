<?php

namespace Tests\Feature;

use App\Models\ACS\ACSDevice;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\Olt;
use App\Models\ISP\Onu;
use App\Models\ISP\PonPort;
use App\Models\Master\Branch;
use App\Models\User;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class MobileDeviceWebParityTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Cabang Cisarap',
            'code' => 'CSR',
            'is_active' => true,
        ]);

        $this->admin = User::factory()->create([
            'email' => 'admin_parity@test.local',
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $role = \App\Models\Role::firstOrCreate(['name' => 'administrator']);
        $this->admin->roles()->sync([$role->id]);
    }

    public function test_acs_devices_endpoint_separates_genieacs_from_pure_olt_onus_and_normalizes_hex_ascii(): void
    {
        $olt = Olt::create([
            'name' => 'CDATA-HOME',
            'code' => 'OLT-01',
            'ip_address' => '10.10.10.2',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $pon = PonPort::create([
            'olt_id' => $olt->id,
            'code' => 'PON-1',
            'port_number' => 1,
            'name' => 'PON 1',
            'status' => 'active',
        ]);

        $customer = Customer::create([
            'code' => 'CUST-001',
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        // ONU stored with HEX prefix in OLT table (46485454 = FHTT)
        $onuHex = Onu::create([
            'branch_id' => $this->branch->id,
            'olt_id' => $olt->id,
            'pon_port_id' => $pon->id,
            'name' => 'ONU Budi Santoso',
            'serial_number' => '46485454C165E3AC',
            'mac_address' => 'AA:BB:CC:DD:EE:01',
            'model' => 'HG6145D2',
            'status' => 'active',
            'rx_power_dbm' => -19.2,
            'tx_power_dbm' => 2.1,
            'last_seen_at' => now(),
        ]);

        CustomerService::create([
            'customer_id' => $customer->id,
            'onu_id' => $onuHex->id,
            'onu_serial' => '46485454C165E3AC',
            'username' => 'budi_pppoe',
            'status' => 'active',
            'branch_id' => $this->branch->id,
        ]);

        // Pure OLT ONU (NOT in GenieACS)
        Onu::create([
            'branch_id' => $this->branch->id,
            'olt_id' => $olt->id,
            'pon_port_id' => $pon->id,
            'name' => 'ONU OLT Only',
            'serial_number' => 'ZTEG99887766',
            'model' => 'F609',
            'status' => 'active',
            'rx_power_dbm' => -20.5,
            'last_seen_at' => now(),
        ]);

        // Stale offline ACSDevice record in DB for the SAME FiberHome ONT (ASCII FHTT)
        ACSDevice::create([
            'uuid' => '000AC2-HG6145D2-FHTTC165E3AC',
            'serial_number' => 'FHTTC165E3AC',
            'manufacturer' => 'FiberHome',
            'model' => 'HG6145D2',
            'status' => 'offline', // Stale DB offline status
            'last_inform' => now()->subHours(5),
            'onu_id' => $onuHex->id,
        ]);

        // Live GenieACS NBI reports fresh inform 2 minutes ago!
        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('listDevices')
            ->once()
            ->andReturn([
                [
                    '_id' => '000AC2-HG6145D2-FHTTC165E3AC',
                    '_deviceId' => [
                        '_Manufacturer' => 'FiberHome',
                        '_ProductClass' => 'HG6145D2',
                        '_SerialNumber' => 'FHTTC165E3AC',
                    ],
                    '_ip' => '192.168.200.236',
                    '_lastInform' => now()->subMinutes(2)->toISOString(),
                ],
            ]);
        $this->app->instance(GenieACSDriver::class, $driverMock);

        Sanctum::actingAs($this->admin, ['*']);

        $res = $this->getJson('/api/mobile/acs/devices');
        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('source', 'genieacs')
            ->assertJsonCount(1, 'data'); // Only GenieACS device, NO pure OLT ONU, NO HEX/ASCII duplicate!

        $dev = $res->json('data.0');
        $this->assertEquals('genieacs', $dev['data_source']);
        $this->assertEquals('FHTTC165E3AC', $dev['serial_number']);
        $this->assertTrue($dev['is_online'], 'Fresh live Inform <= 15m MUST be online despite stale DB offline status');
        $this->assertEquals('ONLINE', $dev['management_status']);
        $this->assertEquals('Budi Santoso', $dev['customer_name']);
        $this->assertEquals('budi_pppoe', $dev['pppoe_username']);
        $this->assertEquals('AA:BB:CC:DD:EE:01', $dev['mac_address']);
        $this->assertEquals('192.168.200.236', $dev['ip_address']);
        $this->assertEquals('CDATA-HOME / PON 1', $dev['olt_pon']);
        $this->assertEquals('Cabang Cisarap', $dev['branch_name']);
        $this->assertEquals($onuHex->id, $dev['onu_id']);
    }

    public function test_network_devices_olt_endpoint_excludes_soft_deleted_onus_and_eager_loads_customer(): void
    {
        $olt = Olt::create([
            'name' => 'OLT-UTAMA',
            'code' => 'OLT-02',
            'ip_address' => '10.10.10.3',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $customer = Customer::create([
            'code' => 'CUST-002',
            'name' => 'Siti Aminah',
            'phone' => '081298765432',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $activeOnu = Onu::create([
            'branch_id' => $this->branch->id,
            'olt_id' => $olt->id,
            'name' => 'ONU Siti Aminah',
            'serial_number' => 'HWTC11223344',
            'model' => 'EG8141H5',
            'status' => 'active',
            'rx_power_dbm' => -18.5,
            'last_seen_at' => now(),
        ]);

        CustomerService::create([
            'customer_id' => $customer->id,
            'onu_id' => $activeOnu->id,
            'onu_serial' => 'HWTC11223344',
            'username' => 'siti_home',
            'status' => 'active',
            'branch_id' => $this->branch->id,
        ]);

        // Soft-deleted ONU must NEVER appear!
        $deletedOnu = Onu::create([
            'branch_id' => $this->branch->id,
            'olt_id' => $olt->id,
            'name' => 'ONU Terhapus',
            'serial_number' => 'HWTCDELETED99',
            'status' => 'active',
            'last_seen_at' => now(),
        ]);
        $deletedOnu->delete();

        // ACS-only device must NOT appear when source=olt
        ACSDevice::create([
            'uuid' => 'ACS-ONLY-001',
            'serial_number' => 'ZTEGACSONLY1',
            'status' => 'online',
        ]);

        Sanctum::actingAs($this->admin, ['*']);

        $res = $this->getJson('/api/mobile/network/devices?source=olt');
        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data');

        $onu = $res->json('data.0');
        $this->assertEquals('olt', $onu['data_source']);
        $this->assertEquals('HWTC11223344', $onu['serial_number']);
        $this->assertEquals('Huawei', $onu['vendor']);
        $this->assertEquals('Siti Aminah', $onu['customer_name']);
        $this->assertEquals('siti_home', $onu['pppoe_username']);
        $this->assertEquals('Cabang Cisarap', $onu['branch_name']);
    }
}
