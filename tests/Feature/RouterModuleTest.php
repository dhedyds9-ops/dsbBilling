<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RouterModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_router_index_page_loads(): void
    {
        $this->seed(\Database\Seeders\PermissionSeeder::class);
        $role = \App\Models\Role::firstOrCreate(
            ['name' => 'administrator'],
            ['display_name' => 'Super Admin', 'description' => 'Full access']
        );
        $user = User::factory()->create();
        $user->roles()->attach($role);
        $this->actingAs($user);

        $router = \App\Models\ISP\Router::create([
            'name' => 'Core MikroTik POP-1',
            'code' => 'RTR-POP-01',
            'ip_address' => '10.10.10.1',
            'api_port' => 8728,
            'status' => 'active',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $response = $this->get(route('isp.routers.index'));

        $response->assertStatus(200);
        $response->assertSee('Total Router');
        $response->assertSee('Router Aktif');
        $response->assertSee('Router Nonaktif');
        $response->assertSee('Sesi Berjalan');
        $response->assertSee('Semua Status');
        $response->assertSee('Core MikroTik POP-1');
    }

    public function test_router_create_page_loads(): void
    {
        $this->seed(\Database\Seeders\PermissionSeeder::class);
        $role = \App\Models\Role::firstOrCreate(
            ['name' => 'administrator'],
            ['display_name' => 'Super Admin', 'description' => 'Full access']
        );
        $user = User::factory()->create();
        $user->roles()->attach($role);
        $this->actingAs($user);

        $response = $this->get(route('isp.routers.create'));

        $response->assertStatus(200);
    }

    public function test_router_edit_page_loads(): void
    {
        $this->seed(\Database\Seeders\PermissionSeeder::class);
        $role = \App\Models\Role::firstOrCreate(
            ['name' => 'administrator'],
            ['display_name' => 'Super Admin', 'description' => 'Full access']
        );
        $user = User::factory()->create();
        $user->roles()->attach($role);
        $this->actingAs($user);

        $router = \App\Models\ISP\Router::create([
            'name' => 'Test Router',
            'code' => 'RTR-TEST-01',
            'ip_address' => '192.168.88.1',
            'api_port' => 8728,
            'status' => 'active',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $response = $this->get(route('isp.routers.edit', $router->id));

        $response->assertStatus(200);
    }

    public function test_router_vlan_tab_loads_and_syncs_vlans_from_mikrotik_driver(): void
    {
        $this->seed(\Database\Seeders\PermissionSeeder::class);
        $role = \App\Models\Role::firstOrCreate(
            ['name' => 'administrator'],
            ['display_name' => 'Super Admin', 'description' => 'Full access']
        );
        $user = User::factory()->create();
        $user->roles()->attach($role);
        $this->actingAs($user);

        $router = \App\Models\ISP\Router::create([
            'name' => 'Router-x86',
            'code' => 'RTR-X86-01',
            'ip_address' => '10.200.0.6',
            'api_port' => 8728,
            'status' => 'active',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $mockDriver = \Mockery::mock(\App\Services\Adapters\Monitoring\MikroTikDriver::class);
        $mockDriver->shouldReceive('getSystemInfo')->andReturn(['identity' => 'PC_Dedy', 'version' => '7.16']);
        $mockDriver->shouldReceive('ping')->andReturn(true);
        $mockDriver->shouldReceive('getVlans')->andReturn([
            ['name' => 'vlan-pppoe-100', 'vlan-id' => '100', 'interface' => 'ether2', 'mtu' => '1500', 'running' => 'true', 'disabled' => 'false', 'comment' => 'PPPoE Pelanggan'],
            ['name' => 'vlan-hotspot-200', 'vlan-id' => '200', 'interface' => 'ether2', 'mtu' => '1500', 'running' => 'true', 'disabled' => 'false', 'comment' => 'Hotspot'],
        ]);
        $mockDriver->shouldReceive('getPppServers')->andReturn([['interface' => 'vlan-pppoe-100']]);
        $mockDriver->shouldReceive('getHotspotServers')->andReturn([['interface' => 'vlan-hotspot-200']]);
        $this->app->instance(\App\Services\Adapters\Monitoring\MikroTikDriver::class, $mockDriver);

        \Livewire\Livewire::test(\App\Livewire\Isp\Router\Show::class, ['id' => $router->id])
            ->set('activeTab', 'vlan')
            ->call('loadData')
            ->assertSee('vlan-pppoe-100')
            ->assertSee('Tarik VLAN dari MikroTik')
            ->call('syncVlansFromRouter');

        $this->assertDatabaseHas('network_profiles', [
            'router_id' => $router->id,
            'vlan_id' => 100,
            'type' => 'pppoe',
        ]);
        $this->assertDatabaseHas('network_profiles', [
            'router_id' => $router->id,
            'vlan_id' => 200,
            'type' => 'hotspot',
        ]);
    }

    public function test_acs_device_allows_genieacs_id_longer_than_36_chars(): void
    {
        $longId = 'DISCOVERYSERVICE-DISCOVERYSERVICE-apdwBIcgrg';
        $this->assertGreaterThan(36, strlen($longId));

        $device = \App\Models\ACS\ACSDevice::create([
            'uuid' => $longId,
            'serial_number' => 'apdwBIcgrg',
            'model' => 'DISCOVERYSERVICE',
            'manufacturer' => 'DISCOVERYSERVICE',
            'oui' => 'DISCOVERYSERVICE',
            'status' => 'offline',
        ]);

        $this->assertDatabaseHas('acs_devices', [
            'id' => $device->id,
            'uuid' => $longId,
        ]);
    }
}
