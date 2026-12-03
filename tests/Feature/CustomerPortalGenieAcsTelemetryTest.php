<?php

namespace Tests\Feature;

use App\Models\ACS\ACSDevice;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\Onu;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\Role;
use App\Models\User;
use App\Services\ACS\AcsTelemetryParser;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerPortalGenieAcsTelemetryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'customer'], ['display_name' => 'Pelanggan', 'guard_name' => 'web']);
    }

    public function test_zte_f663nv3a_tr098_telemetry_populates_dashboard_wifi_and_connected_devices(): void
    {
        Cache::flush();

        $custUser = User::factory()->create(['is_active' => true, 'customer_code' => '2026112701']);
        $role = Role::where('name', 'customer')->first();
        $custUser->roles()->attach($role->id);

        $customer = Customer::create([
            'user_id' => $custUser->id,
            'code' => '2026112701',
            'name' => 'Mamah Lela',
            'phone' => '081234567890',
            'status' => 'active',
        ]);

        $type = ServiceProfileType::firstOrCreate(['code' => 'PPPOE'], ['name' => 'PPPoE', 'status' => 'active']);
        $profile = ServiceProfile::create([
            'service_profile_type_id' => $type->id,
            'code' => 'HOME-10M',
            'name' => 'Home 10 Mbps',
            'service_type' => 'pppoe',
            'price' => 150000,
            'base_price' => 150000,
            'download_speed' => 10,
            'upload_speed' => 10,
            'billing_cycle' => 'monthly',
            'is_active' => true,
        ]);

        // ONU in DB initially only has -19.59 dBm RX power without model or SSID (matching user report)
        $onu = Onu::create([
            'name' => 'ONT Mamah Lela',
            'serial_number' => 'ZTEGD1234567',
            'model' => null,
            'rx_power_dbm' => -19.59,
            'wifi_ssid' => null,
            'status' => 'active',
        ]);

        $cs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'service_profile_id' => $profile->id,
            'onu_id' => $onu->id,
            'username' => 'mamahlela@isp',
            'password' => 'secret123',
            'status' => 'active',
        ]);

        PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_service_id' => $cs->id,
            'service_profile_id' => $profile->id,
            'username' => 'mamahlela@isp',
            'password' => 'secret123',
            'static_ip' => null,
            'status' => 'active',
        ]);

        ACSDevice::create([
            'uuid' => '28C01B-F663NV3A-ZTEGD1234567',
            'serial_number' => 'ZTEGD1234567',
            'customer_service_id' => $cs->id,
            'onu_id' => $onu->id,
            'connection_request_url' => 'http://103.55.66.77:7547/',
            'status' => 'online',
        ]);

        $ztePayload = [
            '_id' => '28C01B-F663NV3A-ZTEGD1234567',
            '_lastInform' => now()->subMinute()->toIso8601String(),
            '_deviceId' => [
                '_Manufacturer' => 'ZTE',
                '_OUI' => '28C01B',
                '_ProductClass' => 'F663NV3A',
                '_SerialNumber' => 'ZTEGD1234567',
            ],
            'InternetGatewayDevice' => [
                'DeviceInfo' => [
                    'Manufacturer' => ['_value' => 'ZTE'],
                    'ModelName' => ['_value' => 'F663NV3A'],
                ],
                'WANDevice' => [
                    '1' => [
                        'X_GponInterafceConfig' => [
                            'RXPower' => ['_value' => '-19.59'],
                            'TXPower' => ['_value' => '2.45'],
                        ],
                        'WANConnectionDevice' => [
                            '2' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Username' => ['_value' => 'mamahlela@isp'],
                                        'ExternalIPAddress' => ['_value' => '103.55.66.77'],
                                        'ConnectionType' => ['_value' => 'IP_Routed'],
                                        'NATEnabled' => ['_value' => '1'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'LANDevice' => [
                    '1' => [
                        'WLANConfiguration' => [
                            '1' => [
                                'Enable' => ['_value' => '1'],
                                'SSID' => ['_value' => 'Mamah_Lela_Home'],
                                'PreSharedKey' => [
                                    '1' => [
                                        'KeyPassphrase' => ['_value' => 'LelaWifi2026'],
                                    ],
                                ],
                                'BeaconType' => ['_value' => 'WPAand11i'],
                            ],
                        ],
                        'Hosts' => [
                            'HostNumberOfEntries' => ['_value' => '2'],
                            'Host' => [
                                '1' => [
                                    'HostName' => ['_value' => 'Galaxy-A54'],
                                    'IPAddress' => ['_value' => '192.168.1.10'],
                                    'MACAddress' => ['_value' => 'AA:BB:CC:DD:EE:01'],
                                    'InterfaceType' => ['_value' => '802.11'],
                                    'Active' => ['_value' => '1'],
                                ],
                                '2' => [
                                    'HostName' => ['_value' => 'SmartTV-Kamar'],
                                    'IPAddress' => ['_value' => '192.168.1.11'],
                                    'MACAddress' => ['_value' => 'AA:BB:CC:DD:EE:02'],
                                    'InterfaceType' => ['_value' => 'Ethernet'],
                                    'Active' => ['_value' => '1'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        Http::fake([
            '*' => Http::response([$ztePayload], 200),
        ]);

        // Direct parser check for PPPoE ExternalIPAddress matching ConnectionRequestURL IP
        $flat = AcsTelemetryParser::flatten($ztePayload);
        $optical = AcsTelemetryParser::parseOptical($flat);
        $this->assertSame(-19.59, $optical['rx_power']);
        $this->assertSame(2.45, $optical['tx_power']);

        $wan = AcsTelemetryParser::parsePppoeAndIp($flat, 'http://103.55.66.77:7547/');
        $this->assertSame('mamahlela@isp', $wan['pppoe_username']);
        $this->assertSame('103.55.66.77', $wan['pppoe_ip']);

        Sanctum::actingAs($custUser, ['customer']);

        // Dashboard must populate real model, PPPoE WAN IP, RX Power, live SSID, and device count
        $this->getJson('/api/customer/dashboard')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.connection.onu_model', 'F663NV3A')
            ->assertJsonPath('data.connection.ip_address', '103.55.66.77')
            ->assertJsonPath('data.connection.optical_power', '-19.59 dBm')
            ->assertJsonPath('data.connection.wifi_ssid', 'Mamah_Lela_Home')
            ->assertJsonPath('data.connection.connected_devices_count', 2);

        // /wifi must return live ZTE SSID, passphrase, and connected device count
        $this->getJson('/api/customer/wifi')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.model', 'F663NV3A')
            ->assertJsonPath('data.ssid', 'Mamah_Lela_Home')
            ->assertJsonPath('data.password', 'LelaWifi2026')
            ->assertJsonPath('data.connected_devices_count', 2);

        // /wifi/connected-devices must return live connected hosts from GenieACS
        $this->getJson('/api/customer/wifi/connected-devices')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('onu_info.model', 'F663NV3A')
            ->assertJsonPath('onu_info.ip_address', '103.55.66.77')
            ->assertJsonPath('onu_info.wifi_ssid', 'Mamah_Lela_Home')
            ->assertJsonPath('onu_info.host_number_of_entries', 2)
            ->assertJsonPath('total_devices', 2)
            ->assertJsonPath('data.0.hostname', 'Galaxy-A54')
            ->assertJsonPath('data.1.hostname', 'SmartTV-Kamar');
    }

    public function test_huawei_gpon_epon_dual_band_5ghz_and_flat_hosts_work_in_portal(): void
    {
        Cache::flush();

        // 1. Verify Huawei EPON & GPON temperature / RX / TX paths
        $eponFlat = AcsTelemetryParser::flatten([
            '_deviceId' => ['_Manufacturer' => 'Huawei', '_ProductClass' => 'HG8245H', '_SerialNumber' => 'HWTC99887766'],
            'InternetGatewayDevice' => [
                'WANDevice' => [
                    '1' => [
                        'X_HW_EponInterfaceConfig' => [
                            'RXPower' => ['_value' => '-2145'],
                            'TXPower' => ['_value' => '210'],
                            'TransceiverTemperature' => ['_value' => '45'],
                        ],
                    ],
                ],
            ],
        ]);
        $eponOpt = AcsTelemetryParser::parseOptical($eponFlat);
        $this->assertSame(-21.45, $eponOpt['rx_power']);
        $this->assertSame(2.1, $eponOpt['tx_power']);
        $this->assertStringContainsString('45', (string) $eponOpt['temperature']);

        // 2. Verify Customer API links via ACSDevice even if customer_services.onu_id is empty, supports SSID 5 (5GHz), and flat Host keys
        $custUser = User::factory()->create(['is_active' => true, 'customer_code' => 'HW-CUST-01']);
        $role = Role::where('name', 'customer')->first();
        $custUser->roles()->attach($role->id);

        $customer = Customer::create([
            'user_id' => $custUser->id,
            'code' => 'HW-CUST-01',
            'name' => 'Pak Hendra',
            'phone' => '081299001122',
            'status' => 'active',
        ]);

        $type = ServiceProfileType::firstOrCreate(['code' => 'PPPOE'], ['name' => 'PPPoE', 'status' => 'active']);
        $profile = ServiceProfile::create([
            'service_profile_type_id' => $type->id,
            'code' => 'HOME-50M',
            'name' => 'Home 50 Mbps',
            'service_type' => 'pppoe',
            'price' => 250000,
            'base_price' => 250000,
            'download_speed' => 50,
            'upload_speed' => 50,
            'billing_cycle' => 'monthly',
            'is_active' => true,
        ]);

        $onu = Onu::create([
            'name' => 'ONT Hendra',
            'serial_number' => 'HWTC11223344',
            'status' => 'active',
        ]);

        // Intentionally leave onu_id NULL on CustomerService to test auto-heal via ACSDevice
        $cs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'service_profile_id' => $profile->id,
            'onu_id' => null,
            'username' => 'hendra@isp',
            'password' => 'secret',
            'status' => 'active',
        ]);

        ACSDevice::create([
            'uuid' => '00259E-HG8245Q2-HWTC11223344',
            'serial_number' => 'HWTC11223344',
            'customer_service_id' => $cs->id,
            'onu_id' => $onu->id,
            'status' => 'online',
        ]);

        $huaweiPayload = [
            '_id' => '00259E-HG8245Q2-HWTC11223344',
            '_lastInform' => now()->subMinute()->toIso8601String(),
            '_deviceId' => [
                '_Manufacturer' => 'Huawei Technologies Co., Ltd',
                '_ProductClass' => 'HG8245Q2',
                '_SerialNumber' => 'HWTC11223344',
            ],
            'InternetGatewayDevice' => [
                'DeviceInfo' => [
                    'Manufacturer' => ['_value' => 'Huawei'],
                    'ModelName' => ['_value' => 'HG8245Q2'],
                ],
                'WANDevice' => [
                    '1' => [
                        'X_HW_GponInterfaceConfig' => [
                            'RXPower' => ['_value' => '-18.25'],
                            'TXPower' => ['_value' => '2.35'],
                            'TransceiverTemperature' => ['_value' => '42'],
                        ],
                        'WANConnectionDevice' => [
                            '1' => [
                                'WANPPPConnection' => [
                                    '1' => [
                                        'Username' => ['_value' => 'hendra@isp'],
                                        'ExternalIPAddress' => ['_value' => '10.200.5.44'],
                                        'ConnectionType' => ['_value' => 'IP_Routed'],
                                        'NATEnabled' => ['_value' => '1'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'LANDevice' => [
                    '1' => [
                        'WLANConfiguration' => [
                            '1' => [
                                'Enable' => ['_value' => '1'],
                                'SSID' => ['_value' => 'Hendra_2.4G'],
                                'PreSharedKey' => ['1' => ['KeyPassphrase' => ['_value' => 'Pass24Ghz']]],
                            ],
                            '5' => [
                                'Enable' => ['_value' => '1'],
                                'SSID' => ['_value' => 'Hendra_5G'],
                                'PreSharedKey' => ['1' => ['KeyPassphrase' => ['_value' => 'Pass5Ghz!']]],
                            ],
                        ],
                    ],
                ],
            ],
            // Simulate flat Hosts.Host entries returned by NBI projection
            'InternetGatewayDevice.LANDevice.1.Hosts.Host.1.HostName' => 'iPhone-15',
            'InternetGatewayDevice.LANDevice.1.Hosts.Host.1.IPAddress' => '192.168.100.25',
            'InternetGatewayDevice.LANDevice.1.Hosts.Host.1.MACAddress' => '11:22:33:44:55:66',
            'InternetGatewayDevice.LANDevice.1.Hosts.Host.1.Active' => '1',
            'InternetGatewayDevice.LANDevice.1.Hosts.Host.1.InterfaceType' => '802.11',
        ];

        Http::fake([
            '*' => Http::response([$huaweiPayload], 200),
        ]);

        // Direct flat host extraction check
        $hosts = app(GenieACSDriver::class)->extractConnectedDevicesFromParams($huaweiPayload);
        $this->assertCount(1, $hosts);
        $this->assertSame('iPhone-15', $hosts[0]['HostName']);

        Sanctum::actingAs($custUser, ['customer']);

        // Dashboard auto-heals onu_id link and returns real Huawei model, WAN IP, and RX power
        $this->getJson('/api/customer/dashboard')
            ->assertOk()
            ->assertJsonPath('data.connection.onu_model', 'HG8245Q2')
            ->assertJsonPath('data.connection.ip_address', '10.200.5.44')
            ->assertJsonPath('data.connection.optical_power', '-18.25 dBm');

        // WiFi endpoint reads 5GHz SSID index 5 cleanly
        $wifi5Res = $this->getJson('/api/customer/wifi?wlan_index=5')
            ->assertOk()
            ->assertJsonPath('data.wlan_index', 5)
            ->assertJsonPath('data.ssid', 'Hendra_5G')
            ->assertJsonPath('data.password', 'Pass5Ghz!');

        $availIndices = collect($wifi5Res->json('data.available_ssids'))->pluck('index')->all();
        $this->assertContains(5, $availIndices);

        // Connected devices returns flat host properly
        $this->getJson('/api/customer/wifi/connected-devices')
            ->assertOk()
            ->assertJsonPath('total_devices', 1)
            ->assertJsonPath('data.0.hostname', 'iPhone-15')
            ->assertJsonPath('data.0.ip', '192.168.100.25');
    }
}
