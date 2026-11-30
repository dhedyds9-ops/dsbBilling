<?php

namespace Tests\Unit;

use App\Models\ISP\Onu;
use App\Models\ACS\ACSDevice;
use App\Services\Network\CanonicalOnuDataService;
use Carbon\Carbon;
use Tests\TestCase;

class CanonicalOnuDataServiceTest extends TestCase
{
    protected CanonicalOnuDataService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new CanonicalOnuDataService();
    }

    public function test_vendor_and_model_resolution_from_serial_number_ouis(): void
    {
        // 1. Huawei SN prefix
        $onuHuawei = new Onu([
            'id' => 101,
            'serial_number' => 'HWTC12345678',
            'name' => 'Pak Ahmad Budi (Customer Name)',
        ]);
        $dataHw = $this->service->format($onuHuawei);
        $this->assertEquals('Huawei', $dataHw['vendor']);
        $this->assertNotEquals('Pak Ahmad Budi (Customer Name)', $dataHw['vendor']);

        // 2. ZTE SN prefix
        $onuZte = new Onu([
            'id' => 102,
            'serial_number' => 'ZTEGC9988776',
            'name' => 'Warung Kopi Bu Sri',
        ]);
        $dataZte = $this->service->format($onuZte);
        $this->assertEquals('ZTE', $dataZte['vendor']);
        $this->assertNotEquals('Warung Kopi Bu Sri', $dataZte['vendor']);

        // 3. FiberHome SN prefix
        $onuFh = new Onu([
            'id' => 103,
            'serial_number' => 'FHTT55667788',
        ]);
        $dataFh = $this->service->format($onuFh);
        $this->assertEquals('FiberHome', $dataFh['vendor']);

        // 4. V-SOL SN prefix
        $onuVsol = new Onu([
            'id' => 104,
            'serial_number' => 'VSOL11223344',
        ]);
        $dataVsol = $this->service->format($onuVsol);
        $this->assertEquals('V-SOL', $dataVsol['vendor']);
    }

    public function test_customer_name_is_never_used_as_vendor(): void
    {
        $onu = new Onu([
            'id' => 105,
            'serial_number' => 'ZTEG00011122',
            'name' => 'Budi Santoso',
        ]);
        $onu->customer_name = 'Budi Santoso';

        $canonical = $this->service->format($onu);

        $this->assertEquals('Budi Santoso', $canonical['customer_name']);
        $this->assertEquals('ZTE', $canonical['vendor']);
        $this->assertNotEquals('Budi Santoso', $canonical['vendor']);
    }

    public function test_status_accuracy_separates_pon_tr069_and_management(): void
    {
        // Case A: PON Online, TR-069 recent inform (Online)
        $onuOnline = new Onu([
            'id' => 201,
            'serial_number' => 'ZTEGAA112233',
            'status' => 'online',
            'rx_power_dbm' => -18.5,
        ]);
        $acsOnline = new ACSDevice([
            'device_id' => 'ZTEG-AA112233',
            'last_inform' => Carbon::now()->subMinutes(2),
        ]);
        $onuOnline->setRelation('acsDevice', $acsOnline);

        $dataA = $this->service->format($onuOnline);
        $this->assertEquals('online', $dataA['pon_status']);
        $this->assertEquals('online', $dataA['tr069_status']);
        $this->assertEquals('ONLINE', $dataA['management_status']);
        $this->assertTrue($dataA['is_online']);

        // Case B: PON Online, but TR-069 Inform stale (> 15 minutes)
        $onuStale = new Onu([
            'id' => 202,
            'serial_number' => 'ZTEGBB223344',
            'status' => 'online',
            'rx_power_dbm' => -20.1,
        ]);
        $acsStale = new ACSDevice([
            'device_id' => 'ZTEG-BB223344',
            'last_inform' => Carbon::now()->subMinutes(30),
        ]);
        $onuStale->setRelation('acsDevice', $acsStale);

        $dataB = $this->service->format($onuStale);
        $this->assertEquals('online', $dataB['pon_status']);
        $this->assertEquals('stale', $dataB['tr069_status']);
        $this->assertEquals('ONLINE', $dataB['management_status']); // PON is online, so device is operational!
        $this->assertTrue($dataB['is_online']);

        // Case C: PON Offline (LOS)
        $onuLos = new Onu([
            'id' => 203,
            'serial_number' => 'ZTEGCC334455',
            'status' => 'los',
            'rx_power_dbm' => -40.0,
        ]);
        $dataC = $this->service->format($onuLos);
        $this->assertEquals('los', $dataC['pon_status']);
        $this->assertEquals('LOS', $dataC['management_status']);
        $this->assertFalse($dataC['is_online']);
    }

    public function test_optical_diagnostics_without_placeholder_and_accurate_quality(): void
    {
        // 1. Excellent Power
        $onuGood = new Onu([
            'id' => 301,
            'serial_number' => 'ZTEG11223344',
            'rx_power_dbm' => -19.4,
            'status' => 'online',
        ]);
        $dataGood = $this->service->format($onuGood);
        $this->assertEquals(-19.4, $dataGood['rx_power']);
        $this->assertEquals('olt_ddm', $dataGood['rx_power_source']);
        $this->assertEquals('Optimal', $dataGood['optical_quality']);

        // 2. Critical Low RX Power
        $onuLow = new Onu([
            'id' => 302,
            'serial_number' => 'ZTEG55667788',
            'rx_power_dbm' => -28.5,
            'status' => 'online',
        ]);
        $dataLow = $this->service->format($onuLow);
        $this->assertEquals(-28.5, $dataLow['rx_power']);
        $this->assertEquals('Loss/Kritis', $dataLow['optical_quality']);
        $this->assertEquals('LOW_RX', $dataLow['management_status']);

        // 3. Null power - Must NOT inject fake -19.5 dBm
        $onuNoPower = new Onu([
            'id' => 303,
            'serial_number' => 'ZTEG99999999',
            'rx_power_dbm' => null,
            'status' => 'offline',
        ]);
        $dataNoPower = $this->service->format($onuNoPower);
        $this->assertNull($dataNoPower['rx_power']);
        $this->assertNotEquals(-19.5, $dataNoPower['rx_power']);
        $this->assertNull($dataNoPower['rx_power_source']);
    }

    public function test_multi_ssid_contract_structure(): void
    {
        $onu = new Onu([
            'id' => 401,
            'serial_number' => 'ZTEG88776655',
            'wifi_ssid' => 'Keluarga_Bahagia_2.4G',
        ]);
        $acsDevice = new ACSDevice([
            'device_id' => 'ZTEG-88776655',
        ]);
        $acsDevice->wlan_ssids = [
            ['index' => 1, 'ssid' => 'Keluarga_Bahagia_2.4G', 'band' => '2.4GHz', 'is_enabled' => true],
            ['index' => 2, 'ssid' => 'Keluarga_Bahagia_5G', 'band' => '5GHz', 'is_enabled' => true],
        ];
        $onu->setRelation('acsDevice', $acsDevice);

        $canonical = $this->service->format($onu);

        $this->assertEquals('Keluarga_Bahagia_2.4G', $canonical['primary_ssid']);
        $this->assertCount(2, $canonical['ssids']);
        $this->assertEquals('Keluarga_Bahagia_2.4G', $canonical['ssids'][0]['ssid']);
        $this->assertEquals('2.4GHz', $canonical['ssids'][0]['band']);
        $this->assertEquals('Keluarga_Bahagia_5G', $canonical['ssids'][1]['ssid']);
        $this->assertEquals('5GHz', $canonical['ssids'][1]['band']);
    }

    public function test_format_for_acs_proxy_backward_compatibility(): void
    {
        $onu = new Onu([
            'id' => 501,
            'serial_number' => 'ZTEG77665544',
            'name' => 'Pelanggan Sukses',
            'status' => 'online',
            'rx_power_dbm' => -21.2,
        ]);
        $onu->customer_name = 'Pelanggan Sukses';

        $canonical = $this->service->format($onu);
        $proxyItem = $this->service->formatForAcsProxy($canonical);

        $this->assertEquals('ZTE-ZTEG77665544', $proxyItem['_id']);
        $this->assertEquals('ZTEG77665544', $proxyItem['serial_number']);
        $this->assertEquals('ZTE', $proxyItem['_deviceId']['_Manufacturer']);
        $this->assertEquals('F609', $proxyItem['_deviceId']['_ProductClass']);
        $this->assertEquals('Pelanggan Sukses', $proxyItem['customer_name']);
        $this->assertEquals(-21.2, $proxyItem['rx_power']);
        $this->assertEquals('olt_ddm', $proxyItem['rx_power_source']);
        $this->assertEquals('online', $proxyItem['pon_status']);
        $this->assertEquals('ONLINE', $proxyItem['management_status']);
        $this->assertTrue($proxyItem['is_online']);
    }
}
