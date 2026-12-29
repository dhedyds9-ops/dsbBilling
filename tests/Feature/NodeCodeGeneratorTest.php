<?php

namespace Tests\Feature;

use App\Models\ISP\Odp;
use App\Services\ISP\NodeCodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NodeCodeGeneratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_next_returns_sequential_code_and_avoids_deleted_gap(): void
    {
        Odp::create(['code' => 'ODP-001', 'name' => 'ODP A', 'status' => 'active']);
        Odp::create(['code' => 'ODP-002', 'name' => 'ODP B', 'status' => 'active']);

        // Hapus permanen ODP-001 → skema lama (count()+1) akan menghasilkan ODP-002 yang bentrok.
        Odp::withoutGlobalScopes()->where('code', 'ODP-001')->forceDelete();

        $this->assertSame('ODP-003', app(NodeCodeGenerator::class)->next('ODP', 'odps'));
    }

    public function test_unique_appends_suffix_when_base_code_already_taken(): void
    {
        Odp::create(['code' => 'ODP-500', 'name' => 'ODP A', 'status' => 'active']);

        $generator = app(NodeCodeGenerator::class);

        $this->assertSame('ODP-501', $generator->unique('odps', 'ODP-501'));
        $this->assertSame('ODP-500-1', $generator->unique('odps', 'ODP-500'));
    }

    public function test_unique_ignores_own_record_when_updating(): void
    {
        $odp = Odp::create(['code' => 'ODP-700', 'name' => 'ODP A', 'status' => 'active']);

        // Saat update record sendiri, kode tidak berubah.
        $this->assertSame('ODP-700', app(NodeCodeGenerator::class)->unique('odps', 'ODP-700', $odp->id));
    }
}
