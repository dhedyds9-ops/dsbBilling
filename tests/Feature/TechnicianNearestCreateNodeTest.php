<?php

namespace Tests\Feature;

use App\Livewire\Isp\Technician\Odp\Nearest;
use App\Models\ISP\Odc;
use App\Models\ISP\Odp;
use App\Models\Master\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * T3 — Penautan induk saat create node di Portal Teknisi.
 * Memastikan node dapat ditautkan ke induk (ODC untuk ODP) dan induk
 * di luar wilayah teknisi ditolak (isolasi cabang).
 */
class TechnicianNearestCreateNodeTest extends TestCase
{
    use RefreshDatabase;

    private function technician(?int $branchId = null): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'technician'],
            ['display_name' => 'Technician', 'guard_name' => 'web']
        );

        $user = User::factory()->create([
            'branch_id' => $branchId,
            'job_function' => 'TECHNICIAN',
        ]);
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user;
    }

    public function test_technician_create_odp_links_to_odc_and_syncs_branch(): void
    {
        $branch = Branch::create(['name' => 'Cabang Teknisi', 'code' => 'BR-TEK']);
        $user = $this->technician($branch->id);

        $odc = Odc::withoutGlobalScopes()->create([
            'name' => 'ODC Wilayah Teknisi',
            'code' => 'ODC-TEK-01',
            'branch_id' => $branch->id,
            'port_count' => 48,
            'latitude' => '-6.2000',
            'longitude' => '106.8000',
        ]);

        $this->actingAs($user);

        Livewire::test(Nearest::class)
            ->call('openCreateModal', -6.2050, 106.8050)
            ->assertSet('newNodeType', 'odp')
            ->set('newNodeCode', 'ODP-TEK-100')
            ->set('newNodeName', 'ODP Baru Teknisi')
            ->set('newNodeParentId', $odc->id)
            ->set('newNodePortCount', 8)
            ->call('saveNewNode')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('odps', [
            'code' => 'ODP-TEK-100',
            'odc_id' => $odc->id,
            'branch_id' => $branch->id,
        ]);
    }

    public function test_technician_create_node_rejects_parent_outside_scope(): void
    {
        $branchA = Branch::create(['name' => 'Cabang A', 'code' => 'BR-A']);
        $branchB = Branch::create(['name' => 'Cabang B', 'code' => 'BR-B']);
        $user = $this->technician($branchA->id);

        $foreignOdc = Odc::withoutGlobalScopes()->create([
            'name' => 'ODC Cabang Lain',
            'code' => 'ODC-B-01',
            'branch_id' => $branchB->id,
            'port_count' => 48,
            'latitude' => '-6.3000',
            'longitude' => '106.9000',
        ]);

        $this->actingAs($user);

        Livewire::test(Nearest::class)
            ->call('openCreateModal')
            ->set('newNodeCode', 'ODP-SCOPE-01')
            ->set('newNodeName', 'ODP Tanpa Izin')
            ->set('newNodeParentId', $foreignOdc->id)
            ->call('saveNewNode')
            ->assertHasErrors(['newNodeParentId']);

        $this->assertDatabaseMissing('odps', ['code' => 'ODP-SCOPE-01']);
    }

    public function test_technician_can_edit_odp_and_change_parent(): void
    {
        $branch = Branch::create(['name' => 'Cabang Teknisi 2', 'code' => 'BR-TEK2']);
        $user = $this->technician($branch->id);

        $odc = Odc::withoutGlobalScopes()->create([
            'name' => 'ODC Wilayah 2',
            'code' => 'ODC-TEK-02',
            'branch_id' => $branch->id,
            'port_count' => 48,
            'latitude' => '-6.2000',
            'longitude' => '106.8000',
        ]);

        $odp = Odp::withoutGlobalScopes()->create([
            'name' => 'ODP Lama',
            'code' => 'ODP-OLD-01',
            'branch_id' => $branch->id,
            'port_count' => 8,
            'latitude' => '-6.2050',
            'longitude' => '106.8050',
        ]);

        $this->actingAs($user);

        Livewire::test(Nearest::class)
            ->call('openEditModal', 'odp', $odp->id)
            ->assertSet('showEditModal', true)
            ->assertSet('editName', 'ODP Lama')
            ->set('editName', 'ODP Diperbarui')
            ->set('editParentId', $odc->id)
            ->set('editPortCount', 16)
            ->set('editStatus', 'inactive')
            ->call('saveEdit')
            ->assertHasNoErrors()
            ->assertSet('showEditModal', false);

        $this->assertDatabaseHas('odps', [
            'id' => $odp->id,
            'name' => 'ODP Diperbarui',
            'odc_id' => $odc->id,
            'port_count' => 16,
            'status' => 'inactive',
            'branch_id' => $branch->id,
        ]);
    }

    public function test_technician_edit_rejects_foreign_parent(): void
    {
        $branchA = Branch::create(['name' => 'Cabang Edit A', 'code' => 'BR-EA']);
        $branchB = Branch::create(['name' => 'Cabang Edit B', 'code' => 'BR-EB']);
        $user = $this->technician($branchA->id);

        $odp = Odp::withoutGlobalScopes()->create([
            'name' => 'ODP Wilayah A',
            'code' => 'ODP-EA-01',
            'branch_id' => $branchA->id,
            'port_count' => 8,
            'latitude' => '-6.2050',
            'longitude' => '106.8050',
        ]);

        $foreignOdc = Odc::withoutGlobalScopes()->create([
            'name' => 'ODC Wilayah B',
            'code' => 'ODC-EB-01',
            'branch_id' => $branchB->id,
            'port_count' => 48,
            'latitude' => '-6.3000',
            'longitude' => '106.9000',
        ]);

        $this->actingAs($user);

        Livewire::test(Nearest::class)
            ->call('openEditModal', 'odp', $odp->id)
            ->set('editParentId', $foreignOdc->id)
            ->call('saveEdit')
            ->assertHasErrors(['editParentId']);

        $this->assertDatabaseHas('odps', [
            'id' => $odp->id,
            'odc_id' => null,
        ]);
    }

    public function test_technician_photo_modal_is_branch_scoped(): void
    {
        $branchA = Branch::create(['name' => 'Cabang Foto A', 'code' => 'BR-FA']);
        $branchB = Branch::create(['name' => 'Cabang Foto B', 'code' => 'BR-FB']);
        $user = $this->technician($branchA->id);

        $ownOdp = Odp::withoutGlobalScopes()->create([
            'name' => 'ODP Milik',
            'code' => 'ODP-FA-01',
            'branch_id' => $branchA->id,
            'port_count' => 8,
            'latitude' => '-6.2050',
            'longitude' => '106.8050',
            'photos' => ['/storage/own.jpg'],
        ]);

        $foreignOdp = Odp::withoutGlobalScopes()->create([
            'name' => 'ODP Asing',
            'code' => 'ODP-FB-01',
            'branch_id' => $branchB->id,
            'port_count' => 8,
            'latitude' => '-6.3050',
            'longitude' => '106.9050',
            'photos' => ['/storage/foreign.jpg'],
        ]);

        $this->actingAs($user);

        // Node di luar wilayah tidak boleh terbaca — existingTargetPhoto tetap kosong.
        Livewire::test(Nearest::class)
            ->call('openUploadPhotoModal', 'odp', $foreignOdp->id, 'Asing')
            ->assertSet('existingTargetPhoto', null);

        // Node dalam wilayah terbaca normal.
        Livewire::test(Nearest::class)
            ->call('openUploadPhotoModal', 'odp', $ownOdp->id, 'Milik')
            ->assertSet('existingTargetPhoto', '/storage/own.jpg');
    }
}
