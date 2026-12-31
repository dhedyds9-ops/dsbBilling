<?php

namespace Tests\Feature;

use App\Livewire\ACS\Dashboard as AcsDashboard;
use App\Livewire\ACS\Device\Index as AcsDeviceIndex;
use App\Livewire\ACS\Device\Show as AcsDeviceShow;
use App\Models\ACS\ACSDevice;
use App\Models\ISP\Onu;
use App\Models\Master\Branch;
use App\Models\Role;
use App\Models\User;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class AcsOnlineStatusSyncTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->branch = Branch::create([
            'name' => 'Cabang Test Sync ACS',
            'code' => 'BR-ACS-SYNC-01',
            'city' => 'Ciamis',
            'province' => 'Jawa Barat',
            'is_active' => true,
        ]);

        $adminRole = Role::firstOrCreate(
            ['name' => 'administrator'],
            ['display_name' => 'Administrator', 'guard_name' => 'web', 'is_system' => true]
        );
        $this->admin = User::factory()->create([
            'email' => 'admin_acs_sync@test.local',
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $this->admin->roles()->sync([$adminRole->id]);
    }

    public function test_acs_dashboard_syncs_live_online_count_from_genieacs_even_when_db_was_offline(): void
    {
        $serials = ['FHTTC165E3AC', 'FHTTC160DC8F', 'HWTC0CD7059D', 'ZICGA577D0E1', 'ZTEGC85E2D31'];
        foreach ($serials as $idx => $sn) {
            ACSDevice::create([
                'uuid' => $idx === 0 ? (string) Str::uuid() : "001122-MODEM-{$sn}",
                'serial_number' => $sn,
                'status' => 'offline',
                'last_inform' => now()->subHours(3),
            ]);
        }

        $geniePayload = collect($serials)->map(fn ($sn) => [
            '_id' => "001122-MODEM-{$sn}",
            '_ip' => '192.168.200.10',
            '_lastInform' => now()->subSeconds(75)->toIso8601String(),
            '_deviceId' => ['_SerialNumber' => $sn],
        ])->all();

        Http::fake([
            '*/devices*' => Http::response($geniePayload, 200),
        ]);

        // Render awal harus sukses tanpa menyentuh NBI; sinkronisasi live dipicu
        // setelah render oleh wire:init="pollLiveStatus" (di test dipanggil manual).
        Livewire::actingAs($this->admin)
            ->test(AcsDashboard::class)
            ->assertStatus(200)
            ->call('pollLiveStatus')
            ->assertViewHas('stats', function ($stats) {
                return ($stats['online_devices'] ?? -1) === 5
                    && ($stats['offline_devices'] ?? -1) === 0;
            });
    }

    public function test_acs_device_index_and_dashboard_render_without_blocking_on_genieacs_nbi(): void
    {
        ACSDevice::create([
            'uuid' => (string) Str::uuid(),
            'serial_number' => 'FHTTC165E3AC',
            'status' => 'offline',
            'last_inform' => now()->subHours(3),
        ]);

        Http::fake();

        Livewire::actingAs($this->admin)
            ->test(AcsDeviceIndex::class)
            ->assertStatus(200);

        Livewire::actingAs($this->admin)
            ->test(AcsDashboard::class)
            ->assertStatus(200);

        // Render awal tidak boleh menyentuh GenieACS NBI (penyebab origin hang/520).
        Http::assertNothingSent();
    }

    public function test_poll_live_status_matches_serial_number_and_ignores_stale_inactive_onu_when_tr069_inform_is_fresh(): void
    {
        $onu = Onu::create([
            'branch_id' => $this->branch->id,
            'name' => 'ONT Inactive Stale',
            'serial_number' => 'FHTTC165E3AC',
            'status' => 'inactive',
            'rx_power_dbm' => -19.8,
        ]);

        $device = ACSDevice::create([
            'uuid' => (string) Str::uuid(), // UUID internal Laravel berbeda dengan _id GenieACS
            'serial_number' => 'FHTTC165E3AC',
            'onu_id' => $onu->id,
            'status' => 'offline',
            'last_inform' => now()->subHours(2),
        ]);

        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('listDevices')
            ->andReturn([
                [
                    '_id' => '000AC2-HG6145D2-FHTTC165E3AC',
                    '_ip' => '192.168.200.236',
                    '_lastInform' => now()->subSeconds(90)->toIso8601String(),
                    '_deviceId' => ['_SerialNumber' => 'FHTTC165E3AC'],
                ],
            ]);
        $this->app->instance(GenieACSDriver::class, $driverMock);

        $component = new AcsDeviceIndex();
        $component->pollLiveStatus();

        $this->assertEquals('online', $device->fresh()->status);
        $this->assertEquals('active', $onu->fresh()->status);
    }

    public function test_poll_live_status_respects_per_device_periodic_inform_interval(): void
    {
        $device = ACSDevice::create([
            'uuid' => '000AC2-HG6145D2-INTERVAL15',
            'serial_number' => 'INTERVAL15',
            'status' => 'offline',
            'last_inform' => now()->subMinutes(20),
        ]);

        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('listDevices')
            ->andReturn([
                [
                    '_id' => '000AC2-HG6145D2-INTERVAL15',
                    '_lastInform' => now()->subMinutes(20)->toIso8601String(),
                    '_deviceId' => ['_SerialNumber' => 'INTERVAL15'],
                    'InternetGatewayDevice' => [
                        'ManagementServer' => [
                            'PeriodicInformInterval' => ['_value' => 900], // 15 menit -> toleransi 32 menit
                        ],
                    ],
                ],
            ]);
        $this->app->instance(GenieACSDriver::class, $driverMock);

        $component = new AcsDeviceIndex();
        $component->pollLiveStatus();

        $this->assertEquals('online', $device->fresh()->status);
    }

    public function test_summon_does_not_overwrite_online_device_to_offline_when_nbi_times_out(): void
    {
        $device = ACSDevice::create([
            'uuid' => '000AC2-HG6145D2-NBITIMEOUT',
            'serial_number' => 'NBITIMEOUT',
            'status' => 'online',
            'last_inform' => now()->subMinutes(2),
        ]);

        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('summonDeviceResult')
            ->once()
            ->andReturn([
                'task_queued' => false,
                'connection_request_success' => false,
                'is_online' => false,
                'nbi_reachable' => false,
                'last_inform' => null,
                'last_inform_diff' => null,
                'error' => 'Timeout',
            ]);
        $this->app->instance(GenieACSDriver::class, $driverMock);

        $component = new AcsDeviceIndex();
        $component->summon($device->uuid);

        $this->assertEquals('online', $device->fresh()->status);
    }

    public function test_acs_show_recovers_online_status_when_device_parameters_have_fresh_last_inform(): void
    {
        $device = ACSDevice::create([
            'uuid' => '001122-HG6145D2-FHTTSHOW1',
            'device_id' => '001122-HG6145D2-FHTTSHOW1',
            'serial_number' => 'FHTTSHOW1',
            'status' => 'offline',
            'last_inform' => now()->subHours(4),
        ]);

        $payload = [
            '_id' => '001122-HG6145D2-FHTTSHOW1',
            '_lastInform' => now()->subSeconds(60)->toIso8601String(),
            '_deviceId' => [
                '_Manufacturer' => 'FiberHome',
                '_ProductClass' => 'HG6145D2',
                '_SerialNumber' => 'FHTTSHOW1',
            ],
        ];

        Http::fake([
            '*/devices*' => Http::response([$payload], 200),
        ]);

        Livewire::actingAs($this->admin)
            ->test(AcsDeviceShow::class, ['id' => $device->id])
            ->assertStatus(200);

        $this->assertEquals('online', $device->fresh()->status);
    }

    public function test_acs_evaluate_stale_devices_matches_by_serial_number_and_recovers_online(): void
    {
        $device = ACSDevice::create([
            'uuid' => (string) Str::uuid(),
            'serial_number' => 'FHTTC160DC8F',
            'status' => 'offline',
            'last_inform' => now()->subHours(2),
        ]);

        $driverMock = Mockery::mock(GenieACSDriver::class);
        $driverMock->shouldReceive('listDevices')
            ->andReturn([
                [
                    '_id' => '001122-HG6145D2-FHTTC160DC8F',
                    '_lastInform' => now()->subMinutes(2)->toIso8601String(),
                    '_deviceId' => ['_SerialNumber' => 'FHTTC160DC8F'],
                ],
            ]);
        $this->app->instance(GenieACSDriver::class, $driverMock);

        $this->artisan('acs:evaluate-stale-devices')
            ->assertSuccessful();

        $this->assertEquals('online', $device->fresh()->status);
    }
}
