<?php

namespace Tests\Unit\Provisioning;

use App\Models\ISP\Olt;
use App\Models\Master\Branch;
use App\Services\Adapters\Provisioning\Drivers\CDataOltDriver;
use App\Services\Adapters\Provisioning\Support\SnmpClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use ReflectionClass;
use Tests\TestCase;

class CDataOltDriverTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected Olt $cdataEponOlt;
    protected Olt $cdataGponOlt;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create(['name' => 'Cabang Test', 'code' => 'TEST']);

        $this->cdataEponOlt = Olt::create([
            'name' => 'OLT CIPEDANG',
            'code' => 'OLT-P',
            'ip_address' => '192.168.167.100',
            'host' => '192.168.167.100',
            'port' => 23,
            'community' => 'public',
            'branch_id' => $this->branch->id,
            'status' => 'active',
            'type' => 'cdata',
            'model' => '1',
            'serial_number' => '128',
            'pon_type' => 'auto',
            'pon_port_count' => 2,
        ]);

        $this->cdataGponOlt = Olt::create([
            'name' => 'CDATA-KANTOR',
            'code' => 'OLT-C',
            'ip_address' => '192.168.100.2',
            'host' => '192.168.100.2',
            'port' => 23,
            'community' => 'public',
            'branch_id' => $this->branch->id,
            'status' => 'active',
            'type' => 'cdata',
            'model' => 'FD1608S GPON OLT',
            'pon_type' => 'gpon',
            'pon_port_count' => 8,
        ]);
    }

    public function test_snmp_client_parses_standard_types_correctly(): void
    {
        $ref = new ReflectionClass(SnmpClient::class);
        $m = $ref->getMethod('parseValue');
        $m->setAccessible(true);
        $client = $ref->newInstanceWithoutConstructor();

        // Standard string
        $strRes = $m->invoke($client, 'STRING: "FD1608S"');
        $this->assertEquals('FD1608S', $strRes);

        // Standard integer
        $intRes = $m->invoke($client, 'INTEGER: 1');
        $this->assertEquals('1', $intRes);

        // Hex-STRING with printable ASCII text
        $hexRes = $m->invoke($client, 'Hex-STRING: 46 44 31 36 30 38 53');
        $this->assertEquals('FD1608S', $hexRes);

        // Hex-STRING with 8-byte GPON Serial Number containing non-printable bytes
        $gponSn = $m->invoke($client, 'Hex-STRING: 48 57 54 43 39 9E 65 9B');
        $this->assertEquals('HWTC399E659B', $gponSn);

        // Hex-STRING with MAC Address
        $macRes = $m->invoke($client, 'Hex-STRING: 00 11 22 33 44 55');
        $this->assertEquals('00:11:22:33:44:55', $macRes);
    }

    public function test_cdata_driver_identifies_gpon_ports_for_cdata_pizza_box(): void
    {
        $driver = new CDataOltDriver($this->cdataGponOlt);

        $mockSnmp = Mockery::mock(SnmpClient::class);

        // Check temperature scalar (new branch)
        $mockSnmp->shouldReceive('get')
            ->with('.1.3.6.1.4.1.34592.1.3.100.1.8.6.0')
            ->andReturn('45');

        // sysUpTime
        $mockSnmp->shouldReceive('get')
            ->with('.1.3.6.1.2.1.1.3.0')
            ->andReturn('98765400');

        // sysName
        $mockSnmp->shouldReceive('get')
            ->with('.1.3.6.1.2.1.1.5.0')
            ->andReturn('CDATA-KANTOR');

        // sysDescr (contains model FD1608S GPON)
        $mockSnmp->shouldReceive('get')
            ->with('.1.3.6.1.2.1.1.1.0')
            ->andReturn('C-Data FD1608S GPON OLT Version V3.4.28_251209');

        // sysTemperature
        $mockSnmp->shouldReceive('get')
            ->with('.1.3.6.1.4.1.34592.1.3.100.1.8.6.0')
            ->andReturn('45');

        // Model & SN enterprise lookups
        $mockSnmp->shouldReceive('get')->with(Mockery::pattern('/\.34592\.1\./'))->andReturn(false);
        $mockSnmp->shouldReceive('get')->with(Mockery::pattern('/\.51810\./'))->andReturn(false);
        $mockSnmp->shouldReceive('get')->with('.1.3.6.1.2.1.47.1.1.1.1.11.1')->andReturn(false);

        // PON ports status table with 2 ports (1310721 & 1310722)
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.3.100.2.1.1.4')
            ->andReturn([
                '.1.3.6.1.4.1.34592.1.3.100.2.1.1.4.1310721' => '1',
                '.1.3.6.1.4.1.34592.1.3.100.2.1.1.4.1310722' => '1',
            ]);

        $ref = new ReflectionClass(CDataOltDriver::class);
        $snmpProp = $ref->getProperty('snmp');
        $snmpProp->setAccessible(true);
        $snmpProp->setValue($driver, $mockSnmp);

        // System info must identify GPON
        $sysInfo = $driver->getSystemInfo();
        $this->assertStringContainsString('FD1608S', $sysInfo['model']);
        $this->assertEquals('gpon', $sysInfo['pon_type']);
        $this->assertEquals('online', $sysInfo['status']);

        // Ports MUST BE GPON, never EPON!
        $ports = $driver->getPonPortsStatus();
        $this->assertCount(2, $ports);
        $this->assertEquals('GPON 0/0/1', $ports[0]['port_name']);
        $this->assertEquals(1310721, $ports[0]['port_index']);
        $this->assertEquals('up', $ports[0]['status']);
        $this->assertEquals('GPON 0/0/2', $ports[1]['port_name']);
        $this->assertEquals(1310722, $ports[1]['port_index']);
    }

    public function test_cdata_driver_identifies_epon_ports_and_system_info(): void
    {
        $driver = new CDataOltDriver($this->cdataEponOlt);

        $mockSnmp = Mockery::mock(SnmpClient::class);

        // Temperature scalar check (new branch)
        $mockSnmp->shouldReceive('get')
            ->with('.1.3.6.1.4.1.34592.1.3.100.1.8.6.0')
            ->andReturn('42');

        // sysUpTime
        $mockSnmp->shouldReceive('get')
            ->with('.1.3.6.1.2.1.1.3.0')
            ->andReturn('12345600');

        // sysName
        $mockSnmp->shouldReceive('get')
            ->with('.1.3.6.1.2.1.1.5.0')
            ->andReturn('OLT CIPEDANG');

        // sysDescr (contains model and firmware)
        $mockSnmp->shouldReceive('get')
            ->with('.1.3.6.1.2.1.1.1.0')
            ->andReturn('C-Data FD1202S EPON OLT Version V3.2.37_261028');

        // sysTemperature
        $mockSnmp->shouldReceive('get')
            ->with('.1.3.6.1.4.1.34592.1.3.100.1.8.6.0')
            ->andReturn('42');

        // Model & SN enterprise lookups
        $mockSnmp->shouldReceive('get')->with(Mockery::pattern('/\.34592\.1\./'))->andReturn(false);
        $mockSnmp->shouldReceive('get')->with(Mockery::pattern('/\.51810\./'))->andReturn(false);
        $mockSnmp->shouldReceive('get')->with('.1.3.6.1.2.1.47.1.1.1.1.11.1')->andReturn(false);

        // Check GPON tree (returns false so EPON detected)
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.1.1.4')
            ->andReturn([]);

        // PON ports status table
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.3.100.2.1.1.4')
            ->andReturn([
                '.1.3.6.1.4.1.34592.1.3.100.2.1.1.4.1310721' => '1',
                '.1.3.6.1.4.1.34592.1.3.100.2.1.1.4.1310722' => '1',
            ]);

        $ref = new ReflectionClass(CDataOltDriver::class);
        $snmpProp = $ref->getProperty('snmp');
        $snmpProp->setAccessible(true);
        $snmpProp->setValue($driver, $mockSnmp);

        // 1. Check System Info (cleans model "1" and dummy serial "128")
        $sysInfo = $driver->getSystemInfo();
        $this->assertEquals('FD1202S', $sysInfo['model']);
        $this->assertEquals('epon', $sysInfo['pon_type']);
        $this->assertNull($sysInfo['serial_number']);
        $this->assertEquals('online', $sysInfo['status']);

        // 2. Check PON Port names
        $ports = $driver->getPonPortsStatus();
        $this->assertCount(2, $ports);
        $this->assertEquals('EPON 0/0/1', $ports[0]['port_name']);
        $this->assertEquals(1310721, $ports[0]['port_index']);
        $this->assertEquals('up', $ports[0]['status']);
        $this->assertEquals('EPON 0/0/2', $ports[1]['port_name']);
        $this->assertEquals(1310722, $ports[1]['port_index']);
    }

    public function test_cdata_driver_scrapes_epon_onus_accurately(): void
    {
        $driver = new CDataOltDriver($this->cdataEponOlt);

        $mockSnmp = Mockery::mock(SnmpClient::class);

        // Return empty for GPON serials
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.1.1.4')
            ->andReturn([]);
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.10.1.1.2')
            ->andReturn([]);
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.3.100.9.2.1.3')
            ->andReturn([]);
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.3.100.12.2.1.1.4')
            ->andReturn([]);
        $mockSnmp->shouldReceive('walk')
            ->with(Mockery::pattern('/\.34592\.1\.5\.1\.1\.2\.18\.2\.1\.1\./'))
            ->andReturn([]);
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.51810.1.3.1.1.1.4')
            ->andReturn([]);
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.51810.1.3.1.1.1.2')
            ->andReturn([]);

        // EPON FD-ONU-MIB lookups for Port 1 (index 1310721, portNum 1)
        // OID suffix: <slot>.<port>.<onuId> -> e.g. 0.1.1 and 0.1.2
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.3.4.1.1.7') // onuBaseMac
            ->andReturn([
                '0.1.1' => '34:2C:C4:11:22:33',
                '0.1.2' => '34:2C:C4:44:55:66',
            ]);
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.3.4.1.1.3') // onuFactorySerial
            ->andReturn([]);

        // Status: ONU 1 is 3 (online), ONU 2 is 2 (offline)
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.3.4.1.1.11') // onuOnLineStatus
            ->andReturn([
                '0.1.1' => '3',
                '0.1.2' => '2',
            ]);

        // Optical Rx Power: ONU 1 has -19.45 dBm
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.3.4.1.1.36')
            ->andReturn([
                '0.1.1' => '-19.45',
                '0.1.2' => '0',
            ]);

        // Optical Tx Power
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.3.4.1.1.37')
            ->andReturn([
                '0.1.1' => '2.15',
                '0.1.2' => '0',
            ]);

        // Temperature
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.3.4.1.1.40')
            ->andReturn([
                '0.1.1' => '41',
                '0.1.2' => '0',
            ]);

        $ref = new ReflectionClass(CDataOltDriver::class);
        $snmpProp = $ref->getProperty('snmp');
        $snmpProp->setAccessible(true);
        $snmpProp->setValue($driver, $mockSnmp);

        $onus = $driver->getOnuRxPower(1310721);

        $this->assertCount(2, $onus);

        // ONU 1: Online, Rx -19.45 dBm, MAC 34:2C:C4:11:22:33
        $this->assertEquals('34:2C:C4:11:22:33', $onus[0]['serial_number']);
        $this->assertEquals('34:2C:C4:11:22:33', $onus[0]['mac_address']);
        $this->assertEquals('online', $onus[0]['status']);
        $this->assertEquals(-19.45, $onus[0]['rx_power_dbm']);
        $this->assertEquals(2.15, $onus[0]['tx_power_dbm']);

        // ONU 2: Offline
        $this->assertEquals('34:2C:C4:44:55:66', $onus[1]['serial_number']);
        $this->assertEquals('offline', $onus[1]['status']);
    }

    public function test_cdata_driver_scrapes_gpon_onus_using_run_state_and_optical_rx(): void
    {
        $driver = new CDataOltDriver($this->cdataGponOlt);

        $mockSnmp = Mockery::mock(SnmpClient::class);

        // GPON Serial Numbers (.18.1.1.4)
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.1.1.4')
            ->andReturn([
                '1.1.1.1' => 'CDTE11112222',
                '1.1.1.2' => 'CDTE33334444',
            ]);
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.10.1.1.2')
            ->andReturn([]);
        $mockSnmp->shouldReceive('walk')
            ->with(Mockery::pattern('/\.34592\.1\.5\.1\.1\.2\.18\.2\.1\.1\./'))
            ->andReturn([]);

        // GPON Run State (.18.1.1.8: 1=online, 2=offline)
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.1.1.8')
            ->andReturn([
                '1.1.1.1' => '1', // Online
                '1.1.1.2' => '2', // Offline
            ]);

        // GPON Bind Status (.18.10.1.1.4)
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.10.1.1.4')
            ->andReturn([]);

        // GPON Active (.18.1.1.7)
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.1.1.7')
            ->andReturn([]);

        // GPON Optical Rx (.18.6.1.4)
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.6.1.4')
            ->andReturn([
                '1.1.1.1' => '-20.15',
                '1.1.1.2' => '0',
            ]);

        // GPON Optical Tx (.18.6.1.3)
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.6.1.3')
            ->andReturn([
                '1.1.1.1' => '2.50',
                '1.1.1.2' => '0',
            ]);

        // GPON Temperature (.18.6.1.6)
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.6.1.6')
            ->andReturn([
                '1.1.1.1' => '44',
                '1.1.1.2' => '0',
            ]);

        $ref = new ReflectionClass(CDataOltDriver::class);
        $snmpProp = $ref->getProperty('snmp');
        $snmpProp->setAccessible(true);
        $snmpProp->setValue($driver, $mockSnmp);

        $onus = $driver->getOnuRxPower(1);

        $this->assertCount(2, $onus);

        // ONU 1: Online
        $this->assertEquals('CDTE11112222', $onus[0]['serial_number']);
        $this->assertEquals('online', $onus[0]['status']);
        $this->assertEquals(-20.15, $onus[0]['rx_power_dbm']);
        $this->assertEquals(2.50, $onus[0]['tx_power_dbm']);

        // ONU 2: Offline
        $this->assertEquals('CDTE33334444', $onus[1]['serial_number']);
        $this->assertEquals('offline', $onus[1]['status']);
    }

    public function test_cdata_driver_parses_raw_8byte_binary_gpon_serial_numbers_accurately(): void
    {
        $driver = new CDataOltDriver($this->cdataGponOlt);
        $mockSnmp = Mockery::mock(SnmpClient::class);

        // Raw 8-byte binary string like "HWTC" + 0x39 0x9E 0x65 0x9B
        $rawBinarySn = 'HWTC' . chr(0x39) . chr(0x9E) . chr(0x65) . chr(0x9B);

        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.1.1.4')
            ->andReturn([
                '1.1.1.1' => $rawBinarySn,
            ]);
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.10.1.1.2')
            ->andReturn([]);
        $mockSnmp->shouldReceive('walk')
            ->with(Mockery::pattern('/\.34592\.1\.5\.1\.1\.2\.18\.2\.1\.1\./'))
            ->andReturn([]);
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.1.1.8')
            ->andReturn([
                '1.1.1.1' => '1',
            ]);
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.10.1.1.4')
            ->andReturn([]);
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.1.1.7')
            ->andReturn([]);
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.6.1.4')
            ->andReturn([
                '1.1.1.1' => '-22.40',
            ]);
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.6.1.3')
            ->andReturn([
                '1.1.1.1' => '2.10',
            ]);
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.5.1.1.2.18.6.1.6')
            ->andReturn([
                '1.1.1.1' => '38',
            ]);

        $ref = new ReflectionClass(CDataOltDriver::class);
        $snmpProp = $ref->getProperty('snmp');
        $snmpProp->setAccessible(true);
        $snmpProp->setValue($driver, $mockSnmp);

        $onus = $driver->getOnuRxPower(1);

        $this->assertCount(1, $onus);
        $this->assertEquals('HWTC399E659B', $onus[0]['serial_number']);
        $this->assertEquals('online', $onus[0]['status']);
        $this->assertEquals(-22.40, $onus[0]['rx_power_dbm']);
    }

    public function test_cdata_driver_identifies_cdata_fd1602s_b1_gpon_model_and_ports_accurately(): void
    {
        $olt = new Olt([
            'id' => 8,
            'name' => 'OLT CIPEDANG',
            'ip_address' => '192.168.167.100',
            'snmp_community_read' => 'public',
            'snmp_port' => 161,
            'pon_type' => 'auto',
            'pon_port_count' => 2,
            'model' => 'C-Data FD1202S EPON', // Stale model in database
        ]);

        $driver = new CDataOltDriver($olt);
        $mockSnmp = Mockery::mock(SnmpClient::class);

        // sysUpTime
        $mockSnmp->shouldReceive('get')->with('.1.3.6.1.2.1.1.3.0')->andReturn('12345600');
        // sysName returns FD1602S-B1
        $mockSnmp->shouldReceive('get')->with('.1.3.6.1.2.1.1.5.0')->andReturn('FD1602S-B1');
        // sysDescr returns GPON OLT
        $mockSnmp->shouldReceive('get')->with('.1.3.6.1.2.1.1.1.0')->andReturn('C-Data FD1602S-B1 GPON OLT Version V3.2.37_261028');
        // Temperature
        $mockSnmp->shouldReceive('get')->with('.1.3.6.1.4.1.34592.1.3.100.1.8.6.0')->andReturn('45');
        // C-Data 51810 GPON sysModel & sysSN
        $mockSnmp->shouldReceive('get')->with('.1.3.6.1.4.1.51810.1.1.1.1.0')->andReturn('FD1602S-B1');
        $mockSnmp->shouldReceive('get')->with('.1.3.6.1.4.1.51810.1.1.1.4.0')->andReturn('DA71-2607001091');
        $mockSnmp->shouldReceive('get')->with('.1.3.6.1.4.1.51810.1.1.1.3.0')->andReturn('V3.2.37_261028');

        // Allow any other enterprise lookups to fallback gracefully
        $mockSnmp->shouldReceive('get')->with(Mockery::pattern('/\.34592\.1\./'))->andReturn(false);
        $mockSnmp->shouldReceive('get')->with(Mockery::pattern('/\.51810\./'))->andReturn(false);
        $mockSnmp->shouldReceive('get')->with('.1.3.6.1.2.1.47.1.1.1.1.11.1')->andReturn(false);

        // PON ports status table
        $mockSnmp->shouldReceive('walk')
            ->with('.1.3.6.1.4.1.34592.1.3.100.2.1.1.4')
            ->andReturn([
                '.1.3.6.1.4.1.34592.1.3.100.2.1.1.4.1310721' => '1',
                '.1.3.6.1.4.1.34592.1.3.100.2.1.1.4.1310722' => '1',
            ]);

        $ref = new ReflectionClass(CDataOltDriver::class);
        $snmpProp = $ref->getProperty('snmp');
        $snmpProp->setAccessible(true);
        $snmpProp->setValue($driver, $mockSnmp);

        // 1. Verify getSystemInfo heals model to FD1602S-B1 and pon_type to gpon
        $sysInfo = $driver->getSystemInfo();
        $this->assertEquals('FD1602S-B1', $sysInfo['model']);
        $this->assertEquals('gpon', $sysInfo['pon_type']);
        $this->assertEquals('DA71-2607001091', $sysInfo['serial_number']);
        $this->assertEquals('V3.2.37_261028', $sysInfo['firmware']);

        // 2. Verify PON ports are GPON ports
        $ports = $driver->getPonPortsStatus();
        $this->assertCount(2, $ports);
        $this->assertEquals('GPON 0/0/1', $ports[0]['port_name']);
        $this->assertEquals('GPON 0/0/2', $ports[1]['port_name']);
    }

    public function test_cdata_driver_short_circuits_repeated_cli_attempts_after_initial_failure(): void
    {
        $olt = Olt::create([
            'name' => 'CDATA-WAN',
            'code' => 'OLT-WAN',
            'ip_address' => '127.0.0.1',
            'host' => '127.0.0.1',
            'cli_port' => 65432,
            'community' => 'public',
            'branch_id' => $this->branch->id,
            'status' => 'active',
            'type' => 'cdata',
            'pon_type' => 'gpon',
            'pon_port_count' => 4,
        ]);

        $driver = new CDataOltDriver($olt);
        $ref = new ReflectionClass(CDataOltDriver::class);
        $initCli = $ref->getMethod('initializeCli');
        $initCli->setAccessible(true);
        $cliUnavailableProp = $ref->getProperty('cliUnavailable');
        $cliUnavailableProp->setAccessible(true);

        // Missing credentials immediately marks cliUnavailable=true
        try {
            $initCli->invoke($driver);
            $this->fail('Expected RuntimeException when CLI credentials are missing');
        } catch (\RuntimeException $e) {
            $this->assertTrue($cliUnavailableProp->getValue($driver));
        }

        // Subsequent call fails fast with cached unavailability message
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('tidak dapat dihubungi pada siklus polling ini');
        $initCli->invoke($driver);
    }
}
