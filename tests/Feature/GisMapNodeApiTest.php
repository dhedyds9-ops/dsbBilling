<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Catatan GIS — MapApiController case 'odp' kini menyimpan `parent_odp_id`
 * beserta guard anti-siklus (mirip case 'odc').
 */
class GisMapNodeApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => UserRole::Administrator->value], ['display_name' => 'Administrator']);
    }

    private function adminUser(): User
    {
        $user = User::factory()->create(['job_function' => null]);
        $user->attachRole(UserRole::Administrator->value);

        return $user;
    }

    public function test_gis_odp_node_stores_parent_odp_id(): void
    {
        $this->actingAs($this->adminUser());

        $root = $this->postJson(route('map.node.store', ['type' => 'odp']), [
            'name' => 'ODP Root',
            'code' => 'ODP-ROOT-1',
            'latitude' => '-6.2000',
            'longitude' => '106.8000',
            'port_count' => 8,
        ])->assertOk()->json('id');

        $child = $this->postJson(route('map.node.store', ['type' => 'odp']), [
            'name' => 'ODP Child',
            'code' => 'ODP-CHILD-1',
            'latitude' => '-6.2010',
            'longitude' => '106.8010',
            'port_count' => 8,
            'parent_odp_id' => $root,
        ])->assertOk()->json('id');

        $this->assertDatabaseHas('odps', ['id' => $child, 'parent_odp_id' => $root]);
    }

    public function test_gis_odp_node_rejects_cyclic_parent(): void
    {
        $this->actingAs($this->adminUser());

        $root = $this->postJson(route('map.node.store', ['type' => 'odp']), [
            'name' => 'ODP Root',
            'code' => 'ODP-ROOT-2',
            'latitude' => '-6.2000',
            'longitude' => '106.8000',
            'port_count' => 8,
        ])->json('id');

        $child = $this->postJson(route('map.node.store', ['type' => 'odp']), [
            'name' => 'ODP Child',
            'code' => 'ODP-CHILD-2',
            'latitude' => '-6.2010',
            'longitude' => '106.8010',
            'port_count' => 8,
            'parent_odp_id' => $root,
        ])->json('id');

        // Root tidak boleh menjadikan turunannya (child) sebagai induk → siklus.
        $this->putJson(route('map.node.update', ['type' => 'odp', 'id' => $root]), [
            'parent_odp_id' => $child,
        ])->assertStatus(422);

        $this->assertDatabaseHas('odps', ['id' => $root, 'parent_odp_id' => null]);
    }
}
