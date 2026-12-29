<?php

namespace Tests\Feature\Console;

use App\Models\ISP\Odc;
use App\Models\ISP\Odp;
use App\Models\ISP\Splitter;
use App\Models\Master\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MergeNetworkNodeCommandTest extends TestCase
{
    use RefreshDatabase;

    private function branch(): Branch
    {
        return Branch::firstOrCreate(['code' => 'BR-UJI'], ['name' => 'Cabang Uji', 'is_active' => true]);
    }

    private function odc(string $code, array $extra = []): Odc
    {
        return Odc::create(array_merge([
            'branch_id' => $this->branch()->id,
            'code' => $code,
            'name' => 'ODC ' . $code,
            'status' => 'active',
        ], $extra));
    }

    private function odp(string $code, array $extra = []): Odp
    {
        return Odp::create(array_merge([
            'branch_id' => $this->branch()->id,
            'code' => $code,
            'name' => 'ODP ' . $code,
            'status' => 'active',
        ], $extra));
    }

    public function test_dry_run_does_not_modify_data(): void
    {
        $keep = $this->odc('ODC-KEEP');
        $merge = $this->odc('ODC-MERGE');
        $odp = $this->odp('ODP-A', ['odc_id' => $merge->id]);

        $this->artisan('isp:merge-network-node', ['type' => 'odc', 'keep' => $keep->id, 'merge' => $merge->id])
            ->assertSuccessful();

        // Tidak ada perubahan tanpa --apply.
        $this->assertSame($merge->id, (int) DB::table('odps')->where('id', $odp->id)->value('odc_id'));
        $this->assertNull(DB::table('odcs')->where('id', $merge->id)->value('deleted_at'));
        $this->assertSame('ODC-MERGE', DB::table('odcs')->where('id', $merge->id)->value('code'));
    }

    public function test_apply_moves_odp_to_keep_and_soft_deletes_merge(): void
    {
        $keep = $this->odc('ODC-KEEP');
        $merge = $this->odc('ODC-MERGE');
        $odp = $this->odp('ODP-A', ['odc_id' => $merge->id]);

        $this->artisan('isp:merge-network-node', ['type' => 'odc', 'keep' => $keep->id, 'merge' => $merge->id, '--apply' => true])
            ->assertSuccessful();

        // Referensi dialihkan ke record yang dipertahankan.
        $this->assertSame($keep->id, (int) DB::table('odps')->where('id', $odp->id)->value('odc_id'));

        // Record duplikat di-soft-delete & kodenya dibebaskan.
        $merged = DB::table('odcs')->where('id', $merge->id)->first();
        $this->assertNotNull($merged->deleted_at);
        $this->assertSame('ODC-MERGE-MERGED-' . $merge->id, $merged->code);
    }

    public function test_apply_moves_splitters_for_odp_merge(): void
    {
        $keep = $this->odp('ODP-KEEP');
        $merge = $this->odp('ODP-MERGE');
        $splitter = Splitter::create([
            'odp_id' => $merge->id,
            'code' => 'SPL-1',
            'name' => 'Splitter 1',
            'status' => 'active',
        ]);

        $this->artisan('isp:merge-network-node', ['type' => 'odp', 'keep' => $keep->id, 'merge' => $merge->id, '--apply' => true])
            ->assertSuccessful();

        $this->assertSame($keep->id, (int) DB::table('splitters')->where('id', $splitter->id)->value('odp_id'));
        $this->assertNotNull(DB::table('odps')->where('id', $merge->id)->value('deleted_at'));
    }

    public function test_keep_inherits_grandparent_when_keep_is_child_of_merge(): void
    {
        $grandParent = $this->odc('ODC-ROOT');
        $merge = $this->odc('ODC-MERGE', ['parent_odc_id' => $grandParent->id]);
        $keep = $this->odc('ODC-KEEP', ['parent_odc_id' => $merge->id]);

        $this->artisan('isp:merge-network-node', ['type' => 'odc', 'keep' => $keep->id, 'merge' => $merge->id, '--apply' => true])
            ->assertSuccessful();

        // keep tidak boleh menggantung ke record yang dihapus; mewarisi induk milik merge.
        $this->assertSame($grandParent->id, (int) DB::table('odcs')->where('id', $keep->id)->value('parent_odc_id'));
    }
}
