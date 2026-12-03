<?php

namespace Tests\Feature;

use App\Livewire\Isp\Onu\Show as IspOnuShow;
use App\Models\ACS\ACSDevice;
use App\Models\ISP\Onu;
use App\Models\Master\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class IspOnuShowLiveSyncTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Cabang Test ONU Show',
            'code' => 'BR-ONU-SHOW-01',
            'city' => 'Ciamis',
            'province' => 'Jawa Barat',
            'is_active' => true,
        ]);

        $adminRole = Role::firstOrCreate(
            ['name' => 'administrator'],
            ['display_name' => 'Administrator', 'guard_name' => 'web', 'is_system' => true]
        );
        $this->admin = User::factory()->create([
            'email' => 'admin_onu_show@test.local',
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $this->admin->roles()->sync([$adminRole->id]);
    }

    public function test_isp_onu_show_renders_refresh_button_clean_spinner_and_live_genieacs_ssid(): void
    {
        $onu = Onu::create([
            'branch_id' => $this->branch->id,
            'name' => 'ONT Niken',
            'serial_number' => 'FHTTC165E3AC',
            'wifi_ssid' => 'Stale_DB_SSID',
            'status' => 'active',
        ]);

        ACSDevice::create([
            'uuid' => '001122-HG6145D2-FHTTC165E3AC',
            'serial_number' => 'FHTTC165E3AC',
            'onu_id' => $onu->id,
            'status' => 'offline',
        ]);

        $geniePayload = [
            '_id' => '001122-HG6145D2-FHTTC165E3AC',
            '_lastInform' => now()->subMinute()->toIso8601String(),
            '_deviceId' => [
                '_Manufacturer' => 'FiberHome',
                '_ProductClass' => 'HG6145D2',
                '_SerialNumber' => 'FHTTC165E3AC',
            ],
            'VirtualParameters' => [
                'WlanSSID' => ['_value' => 'Stale_VP_SSID'],
            ],
            'InternetGatewayDevice' => [
                'LANDevice' => [
                    '1' => [
                        'WLANConfiguration' => [
                            '1' => [
                                'Enable' => ['_value' => true],
                                'SSID' => ['_value' => 'NIKEN DESTI'],
                            ],
                            '5' => [
                                'Enable' => ['_value' => true],
                                'SSID' => ['_value' => 'NIKEN_5G'],
                            ],
                        ],
                    ],
                ],
                'WANDevice' => [
                    '1' => [
                        'X_FH_GponInterfaceConfig' => [
                            'RXPower' => ['_value' => -18.82],
                            'TXPower' => ['_value' => 2.15],
                            'TransceiverTemperature' => ['_value' => 44.5],
                        ],
                    ],
                ],
            ],
        ];

        Http::fake([
            '*/devices*' => Http::response([$geniePayload], 200),
        ]);

        Livewire::actingAs($this->admin)
            ->test(IspOnuShow::class, ['id' => $onu->id])
            ->assertStatus(200)
            ->assertSee('Refresh')
            ->assertDontSee('Tarik Redaman Live')
            ->assertDontSee('progress_activity')
            ->assertSee('NIKEN DESTI')
            ->assertSee('NIKEN_5G')
            ->assertSet('liveWifiSsid', 'NIKEN DESTI')
            ->assertSet('liveWifiSsid5g', 'NIKEN_5G')
            ->call('openWifiModal')
            ->assertSet('wifiSsid', 'NIKEN DESTI')
            ->call('refreshLiveOpticalPower')
            ->assertDispatched('toast');

        $onu->refresh();
        $this->assertEquals('NIKEN DESTI', $onu->wifi_ssid);
        $this->assertEquals(-18.82, round((float) $onu->rx_power_dbm, 2));
        $this->assertEquals(2.15, round((float) $onu->tx_power_dbm, 2));
    }
}
