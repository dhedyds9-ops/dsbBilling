<?php

namespace Tests\Feature\Console;

use App\Models\ISP\Odc;
use App\Models\Master\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NormalizeNetworkNodesCommandTest extends TestCase
{
    use RefreshDatabase;

    private function branch(): Branch
    {
        return Branch::create(['name' => 'Cabang Uji', 'code' => 'BR-UJI', 'is_active' => true]);
    }

    public function test_audit_mode_does_not_modify_data(): void
    {
        $odc = Odc::create([
            'branch_id' => $this->branch()->id,
            'code' => 'odc-x1 ',
            'name' => '  ODC X  ',
            'status' => 'active',
        ]);

        $this->artisan('isp:normalize-network-nodes')->assertSuccessful();

        $this->assertDatabaseHas('odcs', ['id' => $odc->id, 'code' => 'odc-x1 ', 'name' => '  ODC X  ']);
    }

    public function test_apply_normalizes_whitespace_and_uppercases_code(): void
    {
        $odc = Odc::create([
            'branch_id' => $this->branch()->id,
            'code' => 'odc-x1 ',
            'name' => '  ODC X  ',
            'status' => 'active',
        ]);

        $this->artisan('isp:normalize-network-nodes', ['--apply' => true])->assertSuccessful();

        $odc->refresh();
        $this->assertSame('ODC-X1', $odc->code);
        $this->assertSame('ODC X', $odc->name);
    }

    public function test_apply_skips_code_that_would_collide_when_uppercased(): void
    {
        $branch = $this->branch();
        Odc::create(['branch_id' => $branch->id, 'code' => 'ODC-Z1', 'name' => 'A', 'status' => 'active']);
        $lower = Odc::create(['branch_id' => $branch->id, 'code' => 'odc-z1', 'name' => 'B', 'status' => 'active']);

        $this->artisan('isp:normalize-network-nodes', ['--apply' => true])->assertSuccessful();

        // Bentrok -> tidak diubah, dibiarkan untuk tinjauan manual.
        $this->assertSame('odc-z1', $lower->refresh()->code);
    }

    public function test_type_option_limits_scope(): void
    {
        $branch = $this->branch();
        $odc = Odc::create(['branch_id' => $branch->id, 'code' => 'odc-only', 'name' => 'ODC', 'status' => 'active']);

        $this->artisan('isp:normalize-network-nodes', ['--type' => 'odp', '--apply' => true])->assertSuccessful();

        // ODC tidak disentuh karena scope dibatasi ke odp.
        $this->assertSame('odc-only', $odc->refresh()->code);
    }
}
